<?php

namespace Tests\Unit;

use App\Support\Interop\ClinicalExchangeFactoryResolver;
use App\Support\Interop\Contracts\ExchangeEnvelope;
use App\Support\Interop\Decorators\CompressedEnvelope;
use App\Support\Interop\Decorators\EncryptedEnvelope;
use App\Support\Interop\Decorators\EnvelopeDecorator;
use App\Support\Interop\Decorators\EnvelopeSealer;
use App\Support\Interop\Decorators\SealedDocumentReader;
use App\Support\Interop\Decorators\SignedEnvelope;
use App\Support\Interop\Fhir\FhirBundleEnvelope;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class EnvelopeDecoratorTest extends TestCase
{
    private function momento(): Carbon
    {
        return Carbon::parse('2026-10-01 12:00:00');
    }

    /** @return array<string, mixed> */
    private function paciente(): array
    {
        return ['resourceType' => 'Patient', 'id' => '1', 'name' => [['text' => 'Ana María']]];
    }

    /** @return list<array<string, mixed>> */
    private function observaciones(): array
    {
        return [['resourceType' => 'Observation', 'id' => '1', 'valueQuantity' => ['value' => 150]]];
    }

    private function armar(ExchangeEnvelope $sobre): array
    {
        return $sobre->assemble($this->paciente(), $this->observaciones(), $this->momento());
    }

    #[Test]
    public function el_decorador_base_implementa_y_contiene_la_misma_interfaz(): void
    {
        // Las dos mitades del patrón: ES un sobre y TIENE un sobre. De la
        // primera sale que el cliente no cambie; de la segunda, que se apilen.
        $base = new ReflectionClass(EnvelopeDecorator::class);

        $this->assertTrue($base->isAbstract());
        $this->assertTrue($base->implementsInterface(ExchangeEnvelope::class));
        $this->assertSame(
            ExchangeEnvelope::class,
            $base->getConstructor()->getParameters()[0]->getType()->getName(),
        );
    }

    #[Test]
    #[DataProvider('sellos')]
    public function un_sobre_decorado_sigue_siendo_un_sobre(string $clase): void
    {
        $decorado = new $clase(new FhirBundleEnvelope);

        $this->assertInstanceOf(ExchangeEnvelope::class, $decorado);
        $this->assertNotEmpty($decorado->mediaType());
        $this->assertNotEmpty($decorado->filename($this->momento()));
    }

    /** @return array<string, array{string}> */
    public static function sellos(): array
    {
        return [
            'firma' => [SignedEnvelope::class],
            'cifrado' => [EncryptedEnvelope::class],
            'compresión' => [CompressedEnvelope::class],
        ];
    }

    #[Test]
    public function sin_sellos_el_documento_es_exactamente_el_de_siempre(): void
    {
        $pelado = $this->armar(new FhirBundleEnvelope);

        $this->assertSame('Bundle', $pelado['resourceType']);
        $this->assertArrayNotHasKey('signature', $pelado);
    }

    #[Test]
    public function la_firma_envuelve_el_documento_sin_tocarlo(): void
    {
        $firmado = $this->armar(new SignedEnvelope(new FhirBundleEnvelope));

        // El documento original queda intacto dentro de `payload`.
        $this->assertSame('Bundle', $firmado['payload']['resourceType']);
        $this->assertSame('HMAC-SHA256', $firmado['signature']['algorithm']);
        $this->assertNotEmpty($firmado['signature']['value']);
    }

    #[Test]
    public function la_firma_detecta_que_el_documento_fue_alterado(): void
    {
        $firmado = $this->armar(new SignedEnvelope(new FhirBundleEnvelope));

        $this->assertTrue(
            SignedEnvelope::verify($firmado['payload'], $firmado['signature']['value'])
        );

        // Alguien cambia una cifra clínica en tránsito.
        $alterado = $firmado['payload'];
        $alterado['entry'][1]['resource']['valueQuantity']['value'] = 90;

        $this->assertFalse(
            SignedEnvelope::verify($alterado, $firmado['signature']['value'])
        );
    }

    #[Test]
    public function el_cifrado_vuelve_ilegible_el_contenido_pero_no_la_cabecera(): void
    {
        $cifrado = $this->armar(new EncryptedEnvelope(new FhirBundleEnvelope));

        $this->assertTrue($cifrado['encrypted']);
        $this->assertNotEmpty($cifrado['ciphertext']);

        // El dato clínico no aparece en claro por ninguna parte.
        $json = json_encode($cifrado, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Ana María', $json);
        $this->assertStringNotContainsString('Patient', $json);

        // Pero el receptor sí sabe qué le llegó.
        $this->assertArrayHasKey('cipher', $cifrado);
    }

    #[Test]
    public function el_cifrado_cambia_el_media_type_y_los_demas_lo_delegan(): void
    {
        $base = new FhirBundleEnvelope;

        // Por omisión el decorador delega; sólo redefine quien de verdad cambia.
        $this->assertSame($base->mediaType(), (new SignedEnvelope($base))->mediaType());
        $this->assertSame($base->mediaType(), (new CompressedEnvelope($base))->mediaType());
        $this->assertSame('application/jose+json', (new EncryptedEnvelope($base))->mediaType());
    }

    #[Test]
    public function la_compresion_reduce_el_tamano_y_se_puede_revertir(): void
    {
        $comprimido = $this->armar(new CompressedEnvelope(new FhirBundleEnvelope));

        $this->assertTrue($comprimido['compressed']);
        $this->assertLessThan($comprimido['original_bytes'], $comprimido['compressed_bytes']);
        $this->assertSame('Bundle', CompressedEnvelope::decompress($comprimido['data'])['resourceType']);
    }

    #[Test]
    public function cada_sello_deja_su_huella_en_el_nombre_del_archivo(): void
    {
        $sobre = new CompressedEnvelope(
            new EncryptedEnvelope(
                new SignedEnvelope(new FhirBundleEnvelope)
            )
        );

        // El nombre deja ver la pila completa y en qué orden se aplicó.
        $this->assertSame(
            'hce-fhir-20261001-120000-firmado-cifrado.json.gz',
            $sobre->filename($this->momento()),
        );
    }

    #[Test]
    public function los_sellos_se_apilan_sin_destruir_informacion(): void
    {
        // La prueba del viaje de ida y vuelta: lo que sale del lector tiene que
        // ser byte por byte el documento original.
        //
        // Se usa un sobre determinista a propósito: el `Bundle` de FHIR genera
        // uuids nuevos en cada armado, y eso impediría comparar. Lo que se está
        // probando aquí son los decoradores, no el sobre.
        $base = $this->sobreDeterminista();
        $original = $this->armar($base);

        $sellado = $this->armar(
            new CompressedEnvelope(
                new EncryptedEnvelope(
                    new SignedEnvelope($base)
                )
            )
        );

        $abierto = (new SealedDocumentReader)->open($sellado);

        $this->assertSame(['sign', 'encrypt', 'compress'], $abierto['seals']);
        $this->assertTrue($abierto['signature_valid']);
        $this->assertSame($original, $abierto['document']);
    }

    /** Sobre de prueba con salida estable, para poder comparar armados. */
    private function sobreDeterminista(): ExchangeEnvelope
    {
        return new class implements ExchangeEnvelope
        {
            public function assemble(array $patient, array $observations, Carbon $generatedAt): array
            {
                return [
                    'documento' => 'prueba',
                    'paciente' => $patient,
                    'observaciones' => $observations,
                    'generado' => $generatedAt->toIso8601String(),
                ];
            }

            public function mediaType(): string
            {
                return 'application/json';
            }

            public function filename(Carbon $generatedAt): string
            {
                return 'prueba.json';
            }
        };
    }

    #[Test]
    public function el_orden_de_los_sellos_cambia_el_resultado(): void
    {
        // ÉSTE es el argumento de por qué el patrón no es decorativo.
        //
        // Firmar y luego cifrar: la firma cubre el contenido clínico y viaja
        // protegida dentro del bloque cifrado.
        $firmarLuegoCifrar = $this->armar(
            new EncryptedEnvelope(new SignedEnvelope(new FhirBundleEnvelope))
        );

        // Cifrar y luego firmar: la firma queda fuera y sólo cubre el bloque
        // cifrado, así que no ata a nadie al contenido que hay dentro.
        $cifrarLuegoFirmar = $this->armar(
            new SignedEnvelope(new EncryptedEnvelope(new FhirBundleEnvelope))
        );

        $this->assertArrayHasKey('ciphertext', $firmarLuegoCifrar);
        $this->assertArrayNotHasKey('signature', $firmarLuegoCifrar);

        $this->assertArrayHasKey('signature', $cifrarLuegoFirmar);
        $this->assertTrue($cifrarLuegoFirmar['payload']['encrypted']);
    }

    #[Test]
    public function el_sellador_arma_la_pila_en_el_orden_recibido(): void
    {
        $sobre = (new EnvelopeSealer)->seal(new FhirBundleEnvelope, ['sign', 'encrypt']);

        $this->assertInstanceOf(EncryptedEnvelope::class, $sobre);
        $this->assertSame('hce-fhir-20261001-120000-firmado-cifrado.json', $sobre->filename($this->momento()));
    }

    #[Test]
    public function el_sellador_sin_sellos_devuelve_el_sobre_tal_cual(): void
    {
        $base = new FhirBundleEnvelope;

        $this->assertSame($base, (new EnvelopeSealer)->seal($base, []));
    }

    #[Test]
    public function el_sellador_rechaza_un_sello_desconocido(): void
    {
        $this->expectException(ValidationException::class);

        (new EnvelopeSealer)->seal(new FhirBundleEnvelope, ['lacrar_con_cera']);
    }

    #[Test]
    public function el_mismo_sello_vale_para_las_tres_familias(): void
    {
        // Tres familias por tres sellos serían 24 clases con herencia. Aquí el
        // mismo decorador sirve para todas porque sólo conoce la interfaz.
        foreach (['fhir_r4', 'rda', 'anonymized'] as $estandar) {
            $fabrica = (new ClinicalExchangeFactoryResolver)->for($estandar);
            $sellado = $this->armar(new SignedEnvelope($fabrica->createEnvelope()));

            $this->assertArrayHasKey('signature', $sellado);
            $this->assertArrayHasKey('payload', $sellado);
        }
    }
}
