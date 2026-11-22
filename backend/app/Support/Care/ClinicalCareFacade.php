<?php

namespace App\Support\Care;

use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Alerts\CareCoordinationMediator;
use App\Support\Audit\AuditLogger;
use App\Support\Encounters\EncounterDirectorResolver;
use App\Support\Encounters\Parts\Prescription;
use App\Support\Interactions\AllergyChecker;
use App\Support\Interactions\InteractionCheckerResolver;
use App\Support\Interactions\InteractionReport;
use App\Support\Interop\ClinicalExchangeFactoryResolver;
use App\Support\Interop\ClinicalRecordExporter;
use App\Support\Templates\TemplateLibrary;
use App\Support\Treatments\TreatmentProtocolCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * FACHADA del patrón Facade (GoF).
 *
 * Atender a un paciente de principio a fin exige coordinar seis subsistemas en
 * un orden concreto: copiar la plantilla, aplicar el protocolo, armar y validar
 * la nota, verificar la fórmula, exportar el documento y dejarlo todo trazado.
 *
 * Antes de esta clase ese orden no vivía en ningún sitio: estaba repartido
 * entre el controlador y el frontend, que tenía que encadenar hasta cinco
 * peticiones sabiendo cuál iba primero. Quien quisiera atender a un paciente
 * desde otro cliente —una app móvil, un proceso por lotes— tenía que volver a
 * aprenderse la secuencia entera.
 *
 * La fachada ofrece **un método** en lugar de seis resolvers.
 *
 * LA REGLA QUE LA MANTIENE HONESTA: aquí sólo se coordina, nunca se decide nada
 * clínico. No valida el contenido mínimo —eso es del Builder—, no interpreta
 * cifras —del Factory Method—, no sabe qué es una interacción grave —del
 * Adapter— ni cuál es la primera fase de un protocolo —del Composite—. En
 * cuanto una regla de negocio se cuele en esta clase, habrá dejado de ser una
 * fachada para convertirse en un objeto-Dios.
 *
 * Tampoco cierra ninguna puerta: los endpoints y los módulos individuales
 * siguen funcionando igual. Una fachada es un atajo cómodo, no un muro.
 */
final class ClinicalCareFacade
{
    public function __construct(
        private readonly EncounterDirectorResolver $directors,
        private readonly TemplateLibrary $templates,
        private readonly TreatmentProtocolCatalog $protocols,
        private readonly InteractionCheckerResolver $interactions,
        private readonly ClinicalExchangeFactoryResolver $exchange,
        private readonly CareCoordinationMediator $alerts,
    ) {}

    /**
     * Atiende a un paciente: documenta la consulta y hace todo lo que la
     * rodea.
     *
     * @param  array<string, mixed>  $data  motivo, diagnósticos, plan…
     * @param  string|null  $template  plantilla de la que partir
     * @param  string|null  $protocol  protocolo de tratamiento a aplicar
     * @param  string|null  $exportAs  estándar de exportación
     * @param  list<string>  $seals  sellos del documento exportado
     */
    public function attend(
        User $patient,
        User $professional,
        array $data,
        ?string $template = null,
        ?string $protocol = null,
        ?string $exportAs = null,
        array $seals = [],
        ?Request $request = null,
    ): CareResult {
        $steps = [];

        // 1. PROTOTYPE — partir de una copia de la plantilla, si se pidió.
        if ($template !== null) {
            $copia = $this->templates->registry()->get($template)->toPayload();
            // Lo que escribió el profesional siempre gana sobre la plantilla.
            $data = [...$copia, ...$data];
            $steps[] = "plantilla «{$template}» aplicada";
        }

        // 2. COMPOSITE — volcar la fase inicial del protocolo en la fórmula.
        $arbol = null;

        if ($protocol !== null) {
            $arbol = $this->protocols->get($protocol);
            $fase = $arbol->initialPhase();

            if ($fase !== null) {
                $data['prescriptions'] = [
                    ...($data['prescriptions'] ?? []),
                    ...$fase->prescriptions(),
                ];
            }

            $steps[] = "protocolo «{$protocol}» aplicado desde su fase inicial";
        }

        // 3. BUILDER — armar la nota y validar el contenido mínimo legal.
        $note = $this->directors
            ->for((string) $data['encounter_type'])
            ->construct($data, $patient, $professional);

        $encounter = ClinicalEncounter::fromNote($note);
        $steps[] = 'nota de atención construida y validada';

        // 4. ADAPTER — verificar la fórmula. Lo grave se informa al MEDIATOR.
        //
        // Se revisa la receta de hoy JUNTO CON el protocolo completo: el riesgo
        // puede estar entre lo que se entrega ahora y lo que vendrá en una fase
        // posterior, y eso conviene saberlo antes de empezar, no dentro de dos
        // meses.
        $principios = array_values(array_unique([
            ...array_map(fn (Prescription $p) => $p->activeIngredient, $note->prescriptions),
            ...($arbol?->medications() ?? []),
        ]));

        $report = null;

        if (count($principios) >= 2) {
            $report = $this->interactions->for()->check($principios);
            $steps[] = 'fórmula verificada contra la fuente de interacciones';
        }

        // Fármaco-alergia: se comprueba aunque haya un solo medicamento, porque
        // un único fármaco al que el paciente es alérgico ya es motivo de alerta.
        $alergias = (new AllergyChecker)->check($patient, $principios);

        if ($alergias !== []) {
            $report = new InteractionReport(
                interactions: [...$alergias, ...($report?->interactions ?? [])],
                checkedDrugs: $principios,
                source: $report?->source ?? 'historia_clinica',
                checkedAt: Carbon::now(),
            );
            $steps[] = 'alergias del paciente contrastadas con la fórmula';
        }
        $this->alerts->medications()->observe($report, $patient->id);

        // 5. ABSTRACT FACTORY + DECORATOR — generar el documento, si se pidió.
        $export = null;

        if ($exportAs !== null) {
            $export = (new ClinicalRecordExporter($this->exchange->for($exportAs), $seals))
                ->export(patient: $patient, request: $request);

            $steps[] = $seals === []
                ? "historia exportada en «{$exportAs}»"
                : "historia exportada en «{$exportAs}» con sellos: ".implode(', ', $seals);
        }

        // 6. SINGLETON — un evento que resume el acto asistencial completo.
        //
        // Cada subsistema ya dejó el suyo; éste permite reconstruir la atención
        // como una unidad y no como piezas sueltas.
        AuditLogger::getInstance()->record(
            action: 'hce.care.completed',
            actorId: $professional->id,
            subjectType: ClinicalEncounter::class,
            subjectId: $encounter->id,
            metadata: [
                'patient_id' => $patient->id,
                'template' => $template,
                'protocol' => $protocol,
                'exported_as' => $exportAs,
                'warning' => $report?->mostSevere()?->severity->value,
                'steps' => $steps,
            ],
            request: $request,
        );

        return new CareResult(
            encounter: $encounter,
            interactions: $report,
            protocol: $arbol?->summary(),
            export: $export,
            steps: $steps,
        );
    }
}
