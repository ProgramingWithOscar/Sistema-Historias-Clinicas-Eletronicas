<?php

namespace Tests\Unit;

use App\Support\Treatments\Contracts\TreatmentGroup;
use App\Support\Treatments\Iterators\DailyScheduleIterator;
use App\Support\Treatments\Iterators\DepthFirstIterator;
use App\Support\Treatments\Iterators\StepKindIterator;
use App\Support\Treatments\Iterators\StepOccurrence;
use App\Support\Treatments\Iterators\TreatmentIterator;
use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentPhase;
use App\Support\Treatments\TreatmentProtocol;
use App\Support\Treatments\TreatmentProtocolCatalog;
use InvalidArgumentException;
use IteratorAggregate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TreatmentIteratorTest extends TestCase
{
    private TreatmentProtocol $hta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hta = (new TreatmentProtocolCatalog)->get('hta_resistente');
    }

    /** @return list<string> */
    private function labels(iterable $iterador): array
    {
        $etiquetas = [];

        foreach ($iterador as $paso) {
            $etiquetas[] = $paso->step->label();
        }

        return $etiquetas;
    }

    #[Test]
    public function los_compuestos_son_agregados_que_se_recorren_con_foreach(): void
    {
        $this->assertInstanceOf(IteratorAggregate::class, $this->hta);
        $this->assertInstanceOf(TreatmentGroup::class, $this->hta);
        $this->assertInstanceOf(TreatmentGroup::class, $this->hta->children()[0]);
        $this->assertInstanceOf(DepthFirstIterator::class, $this->hta->getIterator());
    }

    #[Test]
    public function el_recorrido_por_defecto_entrega_solo_hojas_en_orden_clinico(): void
    {
        $pasos = $this->hta->getIterator()->collect();

        // 9 pasos: los mismos que cuenta el Composite. Ninguna fase se entrega
        // como paso: son estructura, no algo que se le hace al paciente.
        $this->assertCount($this->hta->stepCount(), $pasos);
        $this->assertContainsOnlyInstancesOf(StepOccurrence::class, $pasos);
        $this->assertNotContains('phase', array_map(fn ($p) => $p->step->kind(), $pasos));

        $this->assertSame('Losartán 50 mg · cada 24 horas', $pasos[0]->step->label());
        $this->assertSame('Espironolactona 25 mg · cada 24 horas', $pasos[4]->step->label());
        $this->assertSame('Dieta hiposódica y actividad física 150 min/semana', $pasos[8]->step->label());
    }

    #[Test]
    public function cada_paso_sale_con_su_fase_y_su_ubicacion_en_el_calendario(): void
    {
        $pasos = $this->hta->getIterator()->collect();

        // Fase 1 dura 30 días (1-30); la fase 2 empieza el 31; la 3, el 91.
        $this->assertSame('Fase 1 · Inducción', $pasos[0]->phase());
        $this->assertSame([1, 30], [$pasos[0]->startsOnDay, $pasos[0]->endsOnDay]);

        $this->assertSame('Fase 2 · Ajuste', $pasos[4]->phase());
        $this->assertSame([31, 90], [$pasos[4]->startsOnDay, $pasos[4]->endsOnDay]);

        // El control de potasio es el día 10 DE SU FASE: día 40 del tratamiento.
        $this->assertSame('Potasio sérico y creatinina', $pasos[5]->step->label());
        $this->assertSame([40, 40], [$pasos[5]->startsOnDay, $pasos[5]->endsOnDay]);

        // La educación de la fase 3 se imparte en la consulta que la abre.
        $this->assertSame([91, 91], [$pasos[8]->startsOnDay, $pasos[8]->endsOnDay]);
    }

    #[Test]
    public function recorre_subfases_anidadas_sin_que_el_cliente_lo_note(): void
    {
        $protocolo = (new TreatmentProtocol('anidado', 'Anidado', 'Prueba'))->add(
            (new TreatmentPhase('Fase A'))->add(
                new MedicationStep('Uno', '1 mg', 'diaria', 10),
                (new TreatmentPhase('Subfase A.1'))->add(
                    new MedicationStep('Dos', '1 mg', 'diaria', 5),
                    (new TreatmentPhase('Subfase A.1.a'))->add(new EducationStep('Tres')),
                ),
                new ProcedureStep('Cuatro', onDay: 7),
            ),
            (new TreatmentPhase('Fase B'))->add(new MedicationStep('Cinco', '1 mg', 'diaria', 3)),
        );

        $pasos = $protocolo->getIterator()->collect();

        $this->assertSame(['Uno 1 mg · diaria', 'Dos 1 mg · diaria', 'Tres', 'Cuatro', 'Cinco 1 mg · diaria'], $this->labels($pasos));
        $this->assertSame(['Fase A', 'Subfase A.1', 'Subfase A.1.a'], $pasos[2]->path);
        $this->assertSame(3, $pasos[2]->depth());

        // Las subfases corren en paralelo con su fase: arrancan el mismo día.
        $this->assertSame(1, $pasos[1]->startsOnDay);
        // La fase B empieza cuando termina la A (10 días).
        $this->assertSame(11, $pasos[4]->startsOnDay);
    }

    #[Test]
    public function el_iterador_de_tipo_entrega_solo_los_medicamentos(): void
    {
        $this->assertSame(
            ['Losartán 50 mg · cada 24 horas', 'Hidroclorotiazida 25 mg · cada 24 horas', 'Espironolactona 25 mg · cada 24 horas'],
            $this->labels($this->hta->steps(kind: 'medication')),
        );

        $this->assertCount(4, $this->hta->steps(kind: 'procedure')->collect());
        $this->assertCount(2, $this->hta->steps(kind: 'education')->collect());
    }

    #[Test]
    public function el_iterador_diario_responde_que_le_toca_al_paciente_un_dia(): void
    {
        // Día 15: los dos fármacos de la fase 1 y el control de ese día.
        $this->assertSame(
            ['Losartán 50 mg · cada 24 horas', 'Hidroclorotiazida 25 mg · cada 24 horas', 'Control de presión arterial en consulta'],
            $this->labels($this->hta->steps(day: 15)),
        );

        // Día 40: ya en la fase 2, espironolactona y el control de potasio.
        $this->assertSame(
            ['Espironolactona 25 mg · cada 24 horas', 'Potasio sérico y creatinina'],
            $this->labels($this->hta->steps(day: 40)),
        );
    }

    #[Test]
    public function los_filtros_se_encadenan_sin_conocerse(): void
    {
        $iterador = $this->hta->steps(kind: 'medication', day: 40);

        $this->assertInstanceOf(DailyScheduleIterator::class, $iterador);
        $this->assertSame(['Espironolactona 25 mg · cada 24 horas'], $this->labels($iterador));

        // El mismo encadenamiento, a mano: cualquier iterador envuelve a otro.
        $manual = new StepKindIterator(new DailyScheduleIterator(new DepthFirstIterator($this->hta), 40), 'medication');
        $this->assertSame(['Espironolactona 25 mg · cada 24 horas'], $this->labels($manual));
    }

    #[Test]
    public function dos_iteradores_sobre_el_mismo_arbol_no_se_estorban(): void
    {
        // El estado del recorrido vive en el iterador, no en el árbol.
        $a = $this->hta->getIterator();
        $b = $this->hta->getIterator();

        $a->next();
        $a->next();
        $a->next();

        $this->assertSame(3, $a->key());
        $this->assertSame(0, $b->key());
        $this->assertSame('Losartán 50 mg · cada 24 horas', $b->current()->step->label());
    }

    #[Test]
    public function el_recorrido_es_perezoso_y_se_puede_reanudar(): void
    {
        $iterador = $this->hta->getIterator();

        // Se detiene después del primer paso y se reanuda: con una función
        // recursiva el «por dónde iba» se perdería al salir.
        $primero = $iterador->current()->step->label();
        $iterador->next();
        $segundo = $iterador->current()->step->label();

        $this->assertSame('Losartán 50 mg · cada 24 horas', $primero);
        $this->assertSame('Hidroclorotiazida 25 mg · cada 24 horas', $segundo);

        // rewind() vuelve al principio.
        $iterador->rewind();
        $this->assertSame($primero, $iterador->current()->step->label());
    }

    #[Test]
    public function todos_los_recorridos_cumplen_el_mismo_contrato(): void
    {
        foreach ([$this->hta->getIterator(), $this->hta->steps('medication'), $this->hta->steps(null, 15)] as $iterador) {
            $this->assertInstanceOf(TreatmentIterator::class, $iterador);
        }
    }

    #[Test]
    public function un_grupo_vacio_no_entrega_nada(): void
    {
        $vacio = new TreatmentProtocol('vacio', 'Vacío', 'Prueba');

        $this->assertFalse($vacio->getIterator()->valid());
        $this->assertSame([], $vacio->getIterator()->collect());
    }

    #[Test]
    public function rechaza_filtros_sin_sentido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->hta->steps(kind: 'cirugia');
    }

    #[Test]
    public function rechaza_un_dia_anterior_al_inicio(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->hta->steps(day: 0);
    }

    #[Test]
    public function el_iterador_no_usa_recursion(): void
    {
        // La pila explícita es lo que permite pausar el recorrido. Si alguien lo
        // reescribe con una función que se llama a sí misma, esta prueba avisa.
        $codigo = file_get_contents(app_path('Support/Treatments/Iterators/DepthFirstIterator.php'));

        $this->assertStringContainsString('private array $stack', $codigo);
        $this->assertDoesNotMatchRegularExpression('/function advance\(\).*\$this->advance\(\)/s', $codigo);
    }
}
