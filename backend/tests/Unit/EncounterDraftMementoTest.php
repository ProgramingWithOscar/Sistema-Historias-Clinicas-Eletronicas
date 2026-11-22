<?php

namespace Tests\Unit;

use App\Support\Drafts\DraftMemento;
use App\Support\Drafts\EncounterDraft;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class EncounterDraftMementoTest extends TestCase
{
    private function borrador(): EncounterDraft
    {
        return new EncounterDraft([
            'encounter_type' => 'outpatient_control',
            'chief_complaint' => 'Control de diabetes',
            'diagnoses' => [['code' => 'E11', 'description' => 'Diabetes mellitus tipo 2']],
        ]);
    }

    #[Test]
    public function restaurar_devuelve_el_estado_completo_del_momento_guardado(): void
    {
        $borrador = $this->borrador();
        $foto = $borrador->save('Antes de cambiar el diagnóstico');

        $borrador->edit([
            'chief_complaint' => 'Control de hipertensión',
            'diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión esencial']],
            'treatment_plan' => 'Iniciar losartán.',
        ]);

        $borrador->restore($foto);

        // Vuelve TODO, incluido que el plan de manejo no existía.
        $this->assertSame($this->borrador()->content(), $borrador->content());
        $this->assertArrayNotHasKey('treatment_plan', $borrador->content());
    }

    #[Test]
    public function el_memento_no_cambia_si_el_borrador_sigue_editandose(): void
    {
        $borrador = $this->borrador();
        $foto = $borrador->save('v1');

        $borrador->edit(['chief_complaint' => 'Otro motivo']);
        $borrador->edit(['chief_complaint' => 'Y otro más']);

        $otro = new EncounterDraft;
        $otro->restore($foto);

        $this->assertSame('Control de diabetes', $otro->content()['chief_complaint']);
    }

    #[Test]
    public function el_memento_no_expone_el_contenido_de_la_nota(): void
    {
        $foto = $this->borrador()->save('v1', ['chief_complaint']);

        // Interfaz estrecha: sólo metadatos.
        $publicos = array_map(
            fn (ReflectionMethod $m) => $m->getName(),
            (new ReflectionClass(DraftMemento::class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );
        sort($publicos);

        $this->assertSame(['__construct', 'changedFields', 'label', 'sealed', 'takenAt'], $publicos);

        // Y lo que se guarda es opaco: ni una palabra de la nota en claro.
        $this->assertStringNotContainsString('diabetes', strtolower($foto->sealed()));
        $this->assertStringNotContainsString('E11', $foto->sealed());

        $this->assertSame('v1', $foto->label());
        $this->assertSame(['chief_complaint'], $foto->changedFields());
        $this->assertInstanceOf(Carbon::class, $foto->takenAt());
    }

    #[Test]
    public function el_memento_es_inmutable(): void
    {
        foreach ((new ReflectionClass(DraftMemento::class))->getProperties() as $propiedad) {
            $this->assertTrue($propiedad->isReadOnly(), "{$propiedad->getName()} debería ser readonly.");
            $this->assertTrue($propiedad->isPrivate(), "{$propiedad->getName()} debería ser privada.");
        }

        $this->assertTrue((new ReflectionClass(DraftMemento::class))->isFinal());
    }

    #[Test]
    public function un_memento_falsificado_no_se_puede_restaurar(): void
    {
        // Alguien que no es el originador no puede fabricar un estado: no
        // sabe sellarlo.
        $falso = new DraftMemento(
            sealedState: base64_encode(json_encode(['chief_complaint' => 'inventado'])),
            label: 'falso',
            changedFields: [],
            takenAt: Carbon::now(),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->borrador()->restore($falso);
    }

    #[Test]
    public function editar_informa_solo_lo_que_cambio_de_verdad(): void
    {
        $borrador = $this->borrador();

        $this->assertSame([], $borrador->edit(['chief_complaint' => 'Control de diabetes']));
        $this->assertSame(['treatment_plan'], $borrador->edit(['treatment_plan' => 'Metformina.', 'chief_complaint' => 'Control de diabetes']));

        // Vaciar un campo es un cambio, y lo quita del borrador.
        $this->assertSame(['diagnoses'], $borrador->edit(['diagnoses' => []]));
        $this->assertArrayNotHasKey('diagnoses', $borrador->content());
    }

    #[Test]
    public function ignora_campos_que_no_pertenecen_a_una_nota(): void
    {
        $borrador = new EncounterDraft(['chief_complaint' => 'Dolor', 'is_admin' => true]);

        $this->assertSame([], $borrador->edit(['author_id' => 99]));
        $this->assertSame(['chief_complaint' => 'Dolor'], $borrador->content());
    }
}
