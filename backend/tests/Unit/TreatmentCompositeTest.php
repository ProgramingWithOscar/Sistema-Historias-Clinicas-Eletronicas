<?php

namespace Tests\Unit;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentPhase;
use App\Support\Treatments\TreatmentProtocol;
use App\Support\Treatments\TreatmentProtocolCatalog;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class TreatmentCompositeTest extends TestCase
{
    #[Test]
    #[DataProvider('nodos')]
    public function hojas_y_ramas_cumplen_el_mismo_contrato(TreatmentComponent $nodo): void
    {
        // La premisa del patrón: el cliente no distingue un paso de una fase.
        $this->assertInstanceOf(TreatmentComponent::class, $nodo);
        $this->assertNotEmpty($nodo->label());
        $this->assertNotEmpty($nodo->kind());
        $this->assertGreaterThanOrEqual(0, $nodo->durationDays());
        $this->assertGreaterThanOrEqual(1, $nodo->stepCount());
    }

    /** @return array<string, array{TreatmentComponent}> */
    public static function nodos(): array
    {
        return [
            'hoja medicamento' => [new MedicationStep('Losartán', '50 mg', 'cada 24 h', 30)],
            'hoja procedimiento' => [new ProcedureStep('Control de presión', onDay: 15)],
            'hoja educación' => [new EducationStep('Dieta hiposódica')],
            'rama fase' => [(new TreatmentPhase('Fase 1'))->add(new EducationStep('Algo'))],
            'rama protocolo' => [
                (new TreatmentProtocol('p', 'Protocolo', 'Indicación'))
                    ->add((new TreatmentPhase('Fase 1'))->add(new EducationStep('Algo'))),
            ],
        ];
    }

    #[Test]
    public function la_interfaz_comun_no_expone_gestion_de_hijos(): void
    {
        // Variante SEGURA del patrón: `add()` vive sólo en los compuestos, así
        // que una hoja no puede recibir hijos ni siquiera por error.
        $contrato = new ReflectionClass(TreatmentComponent::class);
        $metodos = array_map(fn ($m) => $m->getName(), $contrato->getMethods());

        $this->assertNotContains('add', $metodos);
        $this->assertNotContains('remove', $metodos);

        $this->assertTrue((new ReflectionClass(TreatmentPhase::class))->hasMethod('add'));
        $this->assertFalse((new ReflectionClass(MedicationStep::class))->hasMethod('add'));
    }

    #[Test]
    public function una_fase_agrega_por_maximo_porque_sus_pasos_van_en_paralelo(): void
    {
        $fase = (new TreatmentPhase('Inducción'))->add(
            new MedicationStep('Losartán', '50 mg', 'cada 24 h', 30),
            new MedicationStep('Hidroclorotiazida', '25 mg', 'cada 24 h', 30),
            new ProcedureStep('Control', onDay: 15),
        );

        // 30, no 75: el paciente toma los dos fármacos a la vez.
        $this->assertSame(30, $fase->durationDays());
        $this->assertSame(3, $fase->stepCount());
    }

    #[Test]
    public function el_protocolo_agrega_por_suma_porque_sus_fases_van_en_secuencia(): void
    {
        $protocolo = (new TreatmentProtocol('p', 'Protocolo', 'Indicación'))->add(
            (new TreatmentPhase('Fase 1'))->add(new MedicationStep('A', '1', 'x', 30)),
            (new TreatmentPhase('Fase 2'))->add(new MedicationStep('B', '1', 'x', 60)),
        );

        // 90: primero se induce, después se ajusta.
        $this->assertSame(90, $protocolo->durationDays());
    }

    #[Test]
    public function dos_compuestos_con_la_misma_interfaz_agregan_distinto(): void
    {
        // Es el punto fino del diseño: la regla de agregación la decide cada
        // compuesto, y el cliente no tiene que saber cuál usa.
        $hijos = [
            new MedicationStep('A', '1', 'x', 10),
            new MedicationStep('B', '1', 'x', 20),
        ];

        $fase = (new TreatmentPhase('Paralelo'))->add(...$hijos);
        $protocolo = (new TreatmentProtocol('p', 'Secuencial', 'i'))->add(...$hijos);

        $this->assertSame(20, $fase->durationDays());
        $this->assertSame(30, $protocolo->durationDays());
    }

    #[Test]
    public function los_medicamentos_se_recolectan_de_todo_el_arbol(): void
    {
        // LA OPERACIÓN QUE JUSTIFICA EL PATRÓN: cada fármaco está en una fase
        // distinta y aun así aparecen todos juntos al preguntar a la raíz.
        $protocolo = (new TreatmentProtocol('p', 'Protocolo', 'i'))->add(
            (new TreatmentPhase('Fase 1'))->add(
                new MedicationStep('Losartán', '50 mg', 'cada 24 h', 30),
                new EducationStep('Educación'),
            ),
            (new TreatmentPhase('Fase 2'))->add(
                new MedicationStep('Espironolactona', '25 mg', 'cada 24 h', 60),
                new ProcedureStep('Potasio sérico'),
            ),
        );

        $this->assertSame(['Losartán', 'Espironolactona'], $protocolo->medications());
    }

    #[Test]
    public function una_fase_dentro_de_otra_fase_tambien_se_recorre(): void
    {
        // Profundidad arbitraria: la recursión no está escrita en ningún sitio,
        // sale de que la subfase responde al mismo método que la hoja.
        $protocolo = (new TreatmentProtocol('p', 'Protocolo', 'i'))->add(
            (new TreatmentPhase('Fase externa'))->add(
                new MedicationStep('Warfarina', '5 mg', 'cada 24 h', 90),
                (new TreatmentPhase('Subfase anidada'))->add(
                    new MedicationStep('Ácido acetilsalicílico', '100 mg', 'cada 24 h', 30),
                    (new TreatmentPhase('Sub-subfase'))->add(
                        new MedicationStep('Omeprazol', '20 mg', 'cada 24 h', 30),
                    ),
                ),
            ),
        );

        $this->assertSame(
            ['Warfarina', 'Ácido acetilsalicílico', 'Omeprazol'],
            $protocolo->medications(),
        );
        $this->assertSame(3, $protocolo->stepCount());
    }

    #[Test]
    public function un_protocolo_puede_colgarse_dentro_de_otro(): void
    {
        // La raíz es también un componente, así que un plan completo encaja como
        // hijo de una fase de otro plan.
        $anticoagulacion = (new TreatmentProtocol('anticoag', 'Anticoagulación', 'i'))->add(
            (new TreatmentPhase('Inicio'))->add(new MedicationStep('Warfarina', '5 mg', 'cada 24 h', 90)),
        );

        $arritmia = (new TreatmentProtocol('fa', 'Fibrilación auricular', 'i'))->add(
            (new TreatmentPhase('Control de frecuencia'))->add(
                new MedicationStep('Amiodarona', '200 mg', 'cada 24 h', 90),
                $anticoagulacion,
            ),
        );

        $this->assertSame(['Amiodarona', 'Warfarina'], $arritmia->medications());
        $this->assertSame(2, $arritmia->stepCount());
    }

    #[Test]
    public function las_hojas_sin_medicamento_no_aportan_nada(): void
    {
        $fase = (new TreatmentPhase('Sólo educación y controles'))->add(
            new EducationStep('Dieta'),
            new ProcedureStep('Control'),
        );

        $this->assertSame([], $fase->medications());
    }

    #[Test]
    public function un_medicamento_repetido_en_dos_fases_se_reporta_una_vez(): void
    {
        $protocolo = (new TreatmentProtocol('p', 'Protocolo', 'i'))->add(
            (new TreatmentPhase('Fase 1'))->add(new MedicationStep('Losartán', '50 mg', 'cada 24 h', 30)),
            (new TreatmentPhase('Fase 2'))->add(new MedicationStep('Losartán', '100 mg', 'cada 24 h', 60)),
        );

        $this->assertSame(['Losartán'], $protocolo->medications());
    }

    #[Test]
    public function un_compuesto_vacio_no_revienta(): void
    {
        $fase = new TreatmentPhase('Fase sin pasos');

        $this->assertSame(0, $fase->durationDays());
        $this->assertSame(0, $fase->stepCount());
        $this->assertSame([], $fase->medications());
    }

    #[Test]
    public function el_arbol_se_serializa_con_su_descendencia(): void
    {
        $arbol = (new TreatmentProtocolCatalog)->get('hta_resistente')->toArray();

        $this->assertSame('protocol', $arbol['kind']);
        $this->assertCount(3, $arbol['children']);
        $this->assertSame('phase', $arbol['children'][0]['kind']);
        $this->assertSame('medication', $arbol['children'][0]['children'][0]['kind']);
    }

    #[Test]
    public function el_catalogo_trae_los_protocolos_institucionales(): void
    {
        $catalogo = new TreatmentProtocolCatalog;

        $this->assertContains('hta_resistente', $catalogo->keys());
        $this->assertContains('dm2_inicial', $catalogo->keys());
        $this->assertContains('ira_ambulatoria', $catalogo->keys());
    }

    #[Test]
    public function el_catalogo_rechaza_un_protocolo_inexistente(): void
    {
        $this->expectException(ValidationException::class);

        (new TreatmentProtocolCatalog)->get('protocolo_inventado');
    }

    #[Test]
    public function los_indicadores_del_catalogo_salen_del_arbol_y_no_de_campos_digitados(): void
    {
        $protocolo = (new TreatmentProtocolCatalog)->get('hta_resistente');
        $ficha = $protocolo->summary();

        // Fase 1: máx(30, 30, 15, 0) = 30 · Fase 2: máx(60, 10, 30) = 60
        // Fase 3: máx(90, 0) = 90 · Protocolo: 30 + 60 + 90 = 180
        $this->assertSame(180, $ficha['duration_days']);
        $this->assertSame(9, $ficha['step_count']);
        $this->assertSame(3, $ficha['phase_count']);
        $this->assertSame(['Losartán', 'Hidroclorotiazida', 'Espironolactona'], $ficha['medications']);
    }
}
