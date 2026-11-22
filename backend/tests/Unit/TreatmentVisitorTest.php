<?php

namespace Tests\Unit;

use App\Support\Treatments\Contracts\TreatmentComponent;
use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentPhase;
use App\Support\Treatments\TreatmentProtocol;
use App\Support\Treatments\TreatmentProtocolCatalog;
use App\Support\Treatments\Visitors\CostEstimateVisitor;
use App\Support\Treatments\Visitors\FhirCarePlanVisitor;
use App\Support\Treatments\Visitors\NursingChecklistVisitor;
use App\Support\Treatments\Visitors\TreatmentVisitor;
use App\Support\Treatments\Visitors\TreeWalkingVisitor;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class TreatmentVisitorTest extends TestCase
{
    private TreatmentProtocol $hta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hta = (new TreatmentProtocolCatalog)->get('hta_resistente');
    }

    #[Test]
    public function cada_nodo_llama_al_metodo_que_le_corresponde(): void
    {
        // Doble despacho: el nodo elige qué visit* se ejecuta.
        $registro = new class implements TreatmentVisitor
        {
            public array $llamadas = [];

            public function visitProtocol(TreatmentProtocol $p): mixed
            {
                return $this->llamadas[] = 'protocol';
            }

            public function visitPhase(TreatmentPhase $p): mixed
            {
                return $this->llamadas[] = 'phase';
            }

            public function visitMedication(MedicationStep $s): mixed
            {
                return $this->llamadas[] = 'medication';
            }

            public function visitProcedure(ProcedureStep $s): mixed
            {
                return $this->llamadas[] = 'procedure';
            }

            public function visitEducation(EducationStep $s): mixed
            {
                return $this->llamadas[] = 'education';
            }
        };

        $nodos = [
            $this->hta,
            new TreatmentPhase('F'),
            new MedicationStep('X', '1 mg', 'diaria', 1),
            new ProcedureStep('Y'),
            new EducationStep('Z'),
        ];

        foreach ($nodos as $nodo) {
            $nodo->accept($registro);
        }

        $this->assertSame(['protocol', 'phase', 'medication', 'procedure', 'education'], $registro->llamadas);
    }

    #[Test]
    public function el_contrato_comun_exige_accept_en_todos_los_nodos(): void
    {
        $this->assertTrue((new ReflectionClass(TreatmentComponent::class))->hasMethod('accept'));
    }

    #[Test]
    public function el_costo_suma_cada_tipo_de_nodo_con_su_propia_regla(): void
    {
        $costo = (new CostEstimateVisitor)->visit($this->hta);

        // Fase 1: losartán 250×30 + HCTZ 120×30 + control 48.000 + educación 18.000
        $this->assertSame(['phase' => 'Fase 1 · Inducción', 'total' => 77100], $costo['by_phase'][0]);
        $this->assertSame(250100, $costo['total']);
        $this->assertSame('COP', $costo['currency']);
        $this->assertSame([], $costo['unpriced']);
    }

    #[Test]
    public function el_costo_lee_las_tomas_diarias_de_la_frecuencia(): void
    {
        // Metformina cada 12 horas → 2 tomas al día × 90 días × 180.
        $costo = (new CostEstimateVisitor)->visit((new TreatmentProtocolCatalog)->get('dm2_inicial'));
        $metformina = collect($costo['lines'])->firstWhere('concept', 'Metformina 850 mg · cada 12 horas');

        $this->assertSame(180, $metformina['quantity']);
        $this->assertSame(32400, $metformina['subtotal']);
    }

    #[Test]
    public function un_medicamento_sin_tarifa_se_marca_y_no_se_inventa(): void
    {
        $protocolo = (new TreatmentProtocol('x', 'X', 'Prueba'))->add(
            (new TreatmentPhase('Única'))->add(new MedicationStep('Fármaco raro', '1 mg', 'cada 24 horas', 10)),
        );

        $costo = (new CostEstimateVisitor)->visit($protocolo);

        $this->assertSame(0, $costo['total']);
        $this->assertSame(['Fármaco raro 1 mg · cada 24 horas'], $costo['unpriced']);
    }

    #[Test]
    public function el_careplan_fhir_traduce_cada_nodo_a_su_tipo_de_actividad(): void
    {
        $plan = (new FhirCarePlanVisitor)->visit($this->hta);

        $this->assertSame('CarePlan', $plan['resourceType']);
        $this->assertSame('plan', $plan['intent']);
        $this->assertCount(9, $plan['activity']);

        $tipos = array_count_values(array_map(fn ($a) => $a['detail']['kind'], $plan['activity']));
        $this->assertSame(['MedicationRequest' => 3, 'ServiceRequest' => 4, 'CommunicationRequest' => 2], $tipos);

        $losartan = $plan['activity'][0]['detail'];
        $this->assertSame('Losartán', $losartan['productCodeableConcept']['text']);
        $this->assertSame(1, $losartan['scheduledTiming']['repeat']['frequency']);
        $this->assertSame(30, $losartan['scheduledTiming']['repeat']['boundsDuration']['value']);
    }

    #[Test]
    public function el_checklist_agrupa_por_fase_y_trata_distinto_cada_tipo(): void
    {
        $lista = (new NursingChecklistVisitor)->visit($this->hta);

        $this->assertSame(9, $lista['total']);
        $this->assertSame('Fase 1 · Inducción', $lista['phases'][0]['phase']);
        $this->assertSame('Verificar adherencia a Losartán (50 mg, cada 24 horas)', $lista['phases'][0]['items'][0]['text']);
        $this->assertStringStartsWith('Educar al paciente:', $lista['phases'][0]['items'][3]['text']);
    }

    #[Test]
    public function el_recorrido_entra_en_subfases_y_anota_la_ruta(): void
    {
        $protocolo = (new TreatmentProtocol('x', 'X', 'Prueba'))->add(
            (new TreatmentPhase('A'))->add((new TreatmentPhase('A.1'))->add(new EducationStep('Dieta'))),
        );

        $lista = (new NursingChecklistVisitor)->visit($protocolo);

        $this->assertSame('A › A.1', $lista['phases'][0]['phase']);
    }

    #[Test]
    public function un_visitante_nuevo_no_obliga_a_tocar_las_clases_del_arbol(): void
    {
        // Operación nueva en cinco líneas: contar medicamentos por fase.
        $contador = new class extends TreeWalkingVisitor
        {
            private array $cuenta = [];

            public function visitMedication(MedicationStep $s): mixed
            {
                $this->cuenta[$this->currentPhase()] = ($this->cuenta[$this->currentPhase()] ?? 0) + 1;

                return null;
            }

            public function result(): array
            {
                return $this->cuenta;
            }
        };

        $this->assertSame(['Fase 1 · Inducción' => 2, 'Fase 2 · Ajuste' => 1], $contador->visit($this->hta));
    }

    #[Test]
    public function los_visitantes_no_preguntan_por_el_tipo_del_nodo(): void
    {
        // Si un visitante usara instanceof, estaría deshaciendo el doble despacho.
        foreach (glob(app_path('Support/Treatments/Visitors/*Visitor.php')) as $archivo) {
            $this->assertStringNotContainsString('instanceof', file_get_contents($archivo), basename($archivo));
        }
    }
}
