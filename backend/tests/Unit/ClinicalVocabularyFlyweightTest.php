<?php

namespace Tests\Unit;

use App\Support\Encounters\Parts\Diagnosis;
use App\Support\Vocabulary\Cie10Catalog;
use App\Support\Vocabulary\ConceptFactory;
use App\Support\Vocabulary\Contracts\ClinicalConcept;
use App\Support\Vocabulary\LoincCatalog;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class ClinicalVocabularyFlyweightTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ConceptFactory::flushPool();
    }

    #[Test]
    public function pedir_el_mismo_codigo_devuelve_el_mismo_objeto(): void
    {
        // LA PRUEBA DEL PATRÓN: identidad, no igualdad. Dos objetos iguales
        // seguirían ocupando memoria por separado y podrían divergir.
        $catalogo = new Cie10Catalog;

        $this->assertSame($catalogo->get('I10'), $catalogo->get('I10'));
    }

    #[Test]
    public function dos_catalogos_distintos_comparten_el_mismo_pool(): void
    {
        // El pool es del proceso, no de la instancia: si cada catálogo tuviera
        // el suyo, dos partes del sistema podrían acabar con dos «I10».
        $this->assertSame((new Cie10Catalog)->get('I10'), (new Cie10Catalog)->get('I10'));
    }

    #[Test]
    public function el_codigo_se_normaliza_antes_de_buscarlo(): void
    {
        $catalogo = new Cie10Catalog;

        $this->assertSame($catalogo->get('I10'), $catalogo->get('i10'));
        $this->assertSame($catalogo->get('I10'), $catalogo->get('  I10 '));
    }

    #[Test]
    public function mil_diagnosticos_comparten_un_solo_concepto(): void
    {
        // El ahorro, medido: mil referencias, un objeto.
        $diagnosticos = [];

        for ($i = 0; $i < 1000; $i++) {
            $diagnosticos[] = Diagnosis::of('I10', primary: $i === 0);
        }

        $this->assertCount(1000, $diagnosticos);
        $this->assertSame(1, ConceptFactory::pooled());

        // Todos apuntan al mismo concepto…
        $this->assertSame($diagnosticos[0]->concept, $diagnosticos[999]->concept);
        // …pero cada uno conserva su propio estado extrínseco.
        $this->assertTrue($diagnosticos[0]->primary);
        $this->assertFalse($diagnosticos[999]->primary);
    }

    #[Test]
    public function la_descripcion_oficial_manda_sobre_la_que_escriba_el_medico(): void
    {
        // El problema real que había en la base de datos: el mismo I10 con dos
        // descripciones distintas. Ahora no se puede.
        $uno = Diagnosis::of('I10', 'Hipertensión esencial');
        $otro = Diagnosis::of('I10', 'Hipertensión esencial (primaria)');

        $this->assertSame($uno->description(), $otro->description());
        $this->assertSame('Hipertensión esencial (primaria)', $uno->description());
        $this->assertSame($uno->concept, $otro->concept);
    }

    #[Test]
    public function un_codigo_fuera_del_catalogo_se_acepta_pero_queda_marcado(): void
    {
        // Un vocabulario real nunca está completo, y frenar la atención por un
        // código que falta sería peor. Se acepta, se comparte y se señala.
        $diagnostico = Diagnosis::of('Z99.9', 'Código inventado para la prueba');

        $this->assertFalse($diagnostico->concept->isCatalogued());
        $this->assertSame('Código inventado para la prueba', $diagnostico->description());
        $this->assertFalse($diagnostico->toArray()['catalogued']);

        // Aun sin catalogar, dos usos del mismo código comparten instancia.
        $this->assertSame($diagnostico->concept, Diagnosis::of('Z99.9')->concept);
    }

    #[Test]
    public function el_diagnostico_separa_lo_intrinseco_de_lo_extrinseco(): void
    {
        // El reparto del patrón, verificado por reflexión: lo compartido es una
        // referencia al concepto, y lo propio de este uso es un booleano.
        $clase = new ReflectionClass(Diagnosis::class);
        $propiedades = array_map(fn ($p) => $p->getName(), $clase->getProperties());

        $this->assertSame(['concept', 'primary'], $propiedades);

        // La descripción NO se guarda en el diagnóstico: se le pregunta al
        // concepto compartido.
        $this->assertNotContains('description', $propiedades);
    }

    #[Test]
    public function el_concepto_es_inmutable_y_solo_lo_crea_el_catalogo(): void
    {
        $concepto = (new Cie10Catalog)->get('I10');
        $clase = new ReflectionClass($concepto);

        $this->assertTrue($clase->isFinal());
        $this->assertTrue($clase->getConstructor()->isPrivate());

        foreach ($clase->getProperties() as $propiedad) {
            $this->assertTrue($propiedad->isReadOnly(), "{$propiedad->getName()} debería ser readonly");
        }
    }

    #[Test]
    public function el_catalogo_loinc_funciona_igual_con_la_misma_fabrica(): void
    {
        $loinc = new LoincCatalog;
        $concepto = $loinc->get('85354-9');

        $this->assertSame($concepto, $loinc->get('85354-9'));
        $this->assertSame('Presión arterial', $concepto->display());
        $this->assertSame('mm[Hg]', $concepto->unit());
        $this->assertSame('LOINC', $concepto->system());
        $this->assertInstanceOf(ClinicalConcept::class, $concepto);
    }

    #[Test]
    public function los_dos_vocabularios_no_se_pisan_en_el_pool(): void
    {
        (new Cie10Catalog)->get('I10');
        (new LoincCatalog)->get('85354-9');

        $this->assertSame(
            ['Cie10Catalog' => 1, 'LoincCatalog' => 1],
            ConceptFactory::poolBreakdown(),
        );
    }

    #[Test]
    public function la_busqueda_encuentra_por_codigo_y_por_texto(): void
    {
        $catalogo = new Cie10Catalog;

        $this->assertSame('I10', $catalogo->search('I10')[0]['code']);

        // Sin tildes y en minúsculas, como lo escribe cualquiera.
        $porTexto = $catalogo->search('hipertension');
        $this->assertNotEmpty($porTexto);
        $this->assertStringContainsString('ipertensi', $porTexto[0]['description']);
    }

    #[Test]
    public function la_busqueda_vacia_no_devuelve_el_catalogo_entero(): void
    {
        $this->assertSame([], (new Cie10Catalog)->search(''));
        $this->assertSame([], (new Cie10Catalog)->search('   '));
    }

    #[Test]
    public function el_pool_crece_solo_con_codigos_nuevos(): void
    {
        $catalogo = new Cie10Catalog;

        $catalogo->get('I10');
        $this->assertSame(1, ConceptFactory::pooled());

        $catalogo->get('I10');
        $catalogo->get('i10');
        $this->assertSame(1, ConceptFactory::pooled(), 'Repetir un código no debe crear otro objeto.');

        $catalogo->get('E11.9');
        $this->assertSame(2, ConceptFactory::pooled());
    }
}
