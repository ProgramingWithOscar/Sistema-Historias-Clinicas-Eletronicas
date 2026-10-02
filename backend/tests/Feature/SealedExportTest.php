<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DeviceReading;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Iot\Readings\ReadingSeverity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SealedExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->user = User::factory()->create([
            'name' => 'Ana María Rodríguez Pérez',
            'document_type' => 'CC',
            'document_number' => '52847391',
            'birth_date' => '1985-04-12',
        ]);

        $this->actingAs($this->user);

        DeviceReading::create([
            'device_type' => 'sphygmomanometer',
            'loinc_code' => '85354-9',
            'display' => 'Presión arterial',
            'value' => 150,
            'unit' => 'mm[Hg]',
            'severity' => ReadingSeverity::Warning,
            'components' => ['diastolic' => 95],
            'patient_id' => $this->user->id,
            'measured_at' => now(),
        ]);
    }

    #[Test]
    public function sin_sellos_la_exportacion_es_la_de_siempre(): void
    {
        // Compatibilidad: el flujo anterior no cambia en nada.
        $this->postJson('/api/clinical-exports', ['standard' => 'fhir_r4'])
            ->assertCreated()
            ->assertJsonPath('data.seals', [])
            ->assertJsonPath('data.document.resourceType', 'Bundle')
            ->assertJsonPath('data.media_type', 'application/fhir+json');
    }

    #[Test]
    public function la_firma_envuelve_el_documento_y_lo_deja_verificable(): void
    {
        $response = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['sign'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.seals', ['sign'])
            ->assertJsonPath('data.document.payload.resourceType', 'Bundle')
            ->assertJsonPath('data.document.signature.algorithm', 'HMAC-SHA256')
            ->assertJsonPath('data.filename', fn ($n) => str_contains($n, '-firmado'));
    }

    #[Test]
    public function el_cifrado_oculta_los_datos_del_paciente(): void
    {
        $documento = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['encrypt'],
        ])->assertCreated()->json('data.document');

        $json = json_encode($documento, JSON_UNESCAPED_UNICODE);

        $this->assertTrue($documento['encrypted']);
        $this->assertStringNotContainsString('Rodríguez', $json);
        $this->assertStringNotContainsString('52847391', $json);
    }

    #[Test]
    public function la_pila_completa_se_puede_abrir_y_la_firma_sigue_siendo_valida(): void
    {
        $exportacion = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['sign', 'encrypt', 'compress'],
        ])->assertCreated()->json('data');

        $this->assertSame('hce-fhir-'.now()->format('Ymd').'-'.now()->format('His').'-firmado-cifrado.json.gz',
            $exportacion['filename']);

        $abierto = $this->postJson('/api/clinical-exports/open', [
            'document' => $exportacion['document'],
        ]);

        $abierto->assertOk()
            ->assertJsonPath('data.seals', ['sign', 'encrypt', 'compress'])
            ->assertJsonPath('data.signature_valid', true)
            ->assertJsonPath('data.document.resourceType', 'Bundle');
    }

    #[Test]
    public function abrir_un_documento_alterado_delata_la_manipulacion(): void
    {
        $exportacion = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['sign'],
        ])->assertCreated()->json('data');

        // Alguien cambia una cifra clínica después de firmada.
        $documento = $exportacion['document'];
        $documento['payload']['entry'][1]['resource']['valueQuantity']['value'] = 90;

        $this->postJson('/api/clinical-exports/open', ['document' => $documento])
            ->assertOk()
            ->assertJsonPath('data.signature_valid', false);
    }

    #[Test]
    public function el_orden_de_los_sellos_cambia_lo_que_queda_fuera(): void
    {
        $firmarLuegoCifrar = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['sign', 'encrypt'],
        ])->json('data.document');

        $cifrarLuegoFirmar = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['encrypt', 'sign'],
        ])->json('data.document');

        // Firmar y luego cifrar: la firma viaja protegida dentro del cifrado.
        $this->assertArrayHasKey('ciphertext', $firmarLuegoCifrar);
        $this->assertArrayNotHasKey('signature', $firmarLuegoCifrar);

        // Cifrar y luego firmar: la firma queda fuera, cubriendo sólo el bloque
        // cifrado — prueba el envío, no la autoría del contenido.
        $this->assertArrayHasKey('signature', $cifrarLuegoFirmar);
        $this->assertTrue($cifrarLuegoFirmar['payload']['encrypted']);
    }

    #[Test]
    public function los_sellos_valen_igual_para_las_tres_familias(): void
    {
        foreach (['fhir_r4', 'rda', 'anonymized'] as $estandar) {
            $this->postJson('/api/clinical-exports', [
                'standard' => $estandar,
                'seals' => ['sign'],
            ])
                ->assertCreated()
                ->assertJsonPath('data.document.signature.algorithm', 'HMAC-SHA256');
        }
    }

    #[Test]
    public function la_compresion_reduce_el_tamano(): void
    {
        $documento = $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['compress'],
        ])->assertCreated()->json('data.document');

        $this->assertTrue($documento['compressed']);
        $this->assertLessThan($documento['original_bytes'], $documento['compressed_bytes']);
    }

    #[Test]
    public function rechaza_un_sello_no_soportado(): void
    {
        $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['lacrar_con_cera'],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('seals.0');
    }

    #[Test]
    public function los_sellos_aplicados_quedan_auditados(): void
    {
        $this->postJson('/api/clinical-exports', [
            'standard' => 'fhir_r4',
            'seals' => ['sign', 'encrypt'],
        ])->assertCreated();

        $evento = AuditLog::where('action', 'hce.export.generated')->firstOrFail();

        $this->assertSame(['sign', 'encrypt'], $evento->metadata['seals']);
    }

    #[Test]
    public function lista_los_sellos_disponibles(): void
    {
        $this->getJson('/api/exchange-seals')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.seal', 'sign')
            ->assertJsonPath('data.1.seal', 'encrypt')
            ->assertJsonPath('data.2.seal', 'compress');
    }
}
