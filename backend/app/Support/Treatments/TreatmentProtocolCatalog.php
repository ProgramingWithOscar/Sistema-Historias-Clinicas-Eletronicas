<?php

namespace App\Support\Treatments;

use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de protocolos institucionales, definidos en código.
 *
 * Cada protocolo se arma componiendo objetos: fases que contienen pasos, y el
 * protocolo que contiene fases. La estructura del árbol se lee directamente en
 * la indentación del `add()`.
 */
final class TreatmentProtocolCatalog
{
    /** @var array<string, TreatmentProtocol>|null */
    private ?array $protocolos = null;

    /**
     * @throws ValidationException si el protocolo no existe
     */
    public function get(string $key): TreatmentProtocol
    {
        $protocolo = $this->todos()[$key] ?? null;

        if ($protocolo === null) {
            throw ValidationException::withMessages([
                'protocol' => "El protocolo «{$key}» no existe.",
            ]);
        }

        return $protocolo;
    }

    public function has(string $key): bool
    {
        return isset($this->todos()[$key]);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->todos());
    }

    /**
     * Fichas cortas para el listado, sin desplegar los árboles completos.
     *
     * @return list<array<string, mixed>>
     */
    public function summaries(): array
    {
        return array_values(array_map(
            fn (TreatmentProtocol $p) => $p->summary(),
            $this->todos(),
        ));
    }

    /**
     * @return array<string, TreatmentProtocol>
     */
    private function todos(): array
    {
        return $this->protocolos ??= [
            'hta_resistente' => $this->htaResistente(),
            'dm2_inicial' => $this->dm2Inicial(),
            'ira_ambulatoria' => $this->iraAmbulatoria(),
        ];
    }

    /**
     * Hipertensión arterial resistente.
     *
     * Ojo a la estructura: el losartán está en la fase 1 y la espironolactona en
     * la fase 2. Ninguna fase, mirada por separado, tiene problema. El árbol
     * completo sí: juntos son riesgo de hiperpotasemia grave.
     */
    private function htaResistente(): TreatmentProtocol
    {
        return (new TreatmentProtocol(
            key: 'hta_resistente',
            name: 'Hipertensión arterial resistente',
            indication: 'HTA sin meta terapéutica con dos antihipertensivos a dosis plena',
            evidence: 'Guía de práctica clínica de HTA — MinSalud',
        ))->add(
            (new TreatmentPhase('Fase 1 · Inducción', 'Alcanzar meta de presión arterial'))->add(
                new MedicationStep('Losartán', '50 mg', 'cada 24 horas', 30),
                new MedicationStep('Hidroclorotiazida', '25 mg', 'cada 24 horas', 30),
                new ProcedureStep('Control de presión arterial en consulta', onDay: 15),
                new EducationStep('Toma domiciliaria de presión arterial'),
            ),
            (new TreatmentPhase('Fase 2 · Ajuste', 'Añadir cuarto fármaco si persiste fuera de meta'))->add(
                new MedicationStep('Espironolactona', '25 mg', 'cada 24 horas', 60),
                new ProcedureStep('Potasio sérico y creatinina', onDay: 10),
                new ProcedureStep('Control de presión arterial', onDay: 30),
            ),
            (new TreatmentPhase('Fase 3 · Mantenimiento', 'Sostener la meta y vigilar adherencia'))->add(
                new ProcedureStep('Control trimestral de presión arterial', onDay: 90),
                new EducationStep('Dieta hiposódica y actividad física 150 min/semana'),
            ),
        );
    }

    /**
     * Diabetes mellitus tipo 2 de reciente diagnóstico.
     *
     * Mismo caso cruzado, con gravedad moderada: metformina en la fase 1,
     * glibenclamida en la fase 2 si no se alcanza la meta.
     */
    private function dm2Inicial(): TreatmentProtocol
    {
        return (new TreatmentProtocol(
            key: 'dm2_inicial',
            name: 'Diabetes mellitus tipo 2 — inicio de manejo',
            indication: 'DM2 de reciente diagnóstico sin complicaciones',
            evidence: 'Guía de práctica clínica de DM2 — MinSalud',
        ))->add(
            (new TreatmentPhase('Fase 1 · Monoterapia', 'Control glucémico con un solo fármaco'))->add(
                new MedicationStep('Metformina', '850 mg', 'cada 12 horas', 90, 'Tomar con las comidas'),
                new ProcedureStep('Hemoglobina glicosilada', onDay: 90),
                new EducationStep('Automonitoreo de glucemia capilar'),
                new EducationStep('Plan nutricional y conteo de carbohidratos'),
            ),
            (new TreatmentPhase('Fase 2 · Terapia dual', 'Añadir segundo oral si HbA1c > 7 %'))->add(
                new MedicationStep('Glibenclamida', '5 mg', 'cada 24 horas', 90),
                new ProcedureStep('Control de glucemia y peso', onDay: 30),
                new EducationStep('Reconocimiento de signos de hipoglucemia'),
            ),
        );
    }

    /**
     * Infección respiratoria aguda ambulatoria.
     *
     * Protocolo de una sola fase y sin interacciones de relevancia: sirve de
     * contraste para ver que la verificación no alerta cuando no hay motivo.
     */
    private function iraAmbulatoria(): TreatmentProtocol
    {
        return (new TreatmentProtocol(
            key: 'ira_ambulatoria',
            name: 'Infección respiratoria aguda — manejo ambulatorio',
            indication: 'IRA alta sin signos de alarma ni comorbilidad descompensada',
        ))->add(
            (new TreatmentPhase('Fase única · Manejo sintomático'))->add(
                new MedicationStep('Acetaminofén', '500 mg', 'cada 8 horas', 5, 'Si hay fiebre o dolor'),
                new MedicationStep('Ibuprofeno', '400 mg', 'cada 8 horas', 3, 'Si no cede con acetaminofén'),
                new EducationStep('Signos de alarma: disnea, fiebre persistente, cianosis'),
                new ProcedureStep('Control si no mejora', onDay: 3),
            ),
        );
    }
}
