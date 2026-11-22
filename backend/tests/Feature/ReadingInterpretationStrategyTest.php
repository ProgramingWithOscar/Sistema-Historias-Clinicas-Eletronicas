<?php

namespace Tests\Feature;

use App\Models\ClinicalAlert;
use App\Models\DeviceReading;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Iot\Interpretation\AdultInterpretation;
use App\Support\Iot\Interpretation\ElderlyInterpretation;
use App\Support\Iot\Interpretation\InterpretationResolver;
use App\Support\Iot\Interpretation\PediatricInterpretation;
use App\Support\Iot\Interpretation\PregnancyInterpretation;
use App\Support\Iot\Interpretation\ReadingInterpretation;
use App\Support\Iot\Readings\BloodPressureReading;
use App\Support\Iot\Readings\GlucoseReading;
use App\Support\Iot\Readings\OxygenSaturationReading;
use App\Support\Iot\Readings\ReadingSeverity;
use App\Support\Records\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReadingInterpretationStrategyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->actingAs(User::factory()->create(['role' => UserRole::Medico]));
    }

    private function paciente(array $atributos = []): User
    {
        return User::factory()->create($atributos);
    }

    private function registrar(User $paciente, string $dispositivo, array $payload): array
    {
        return $this->postJson('/api/device-readings', [
            'device_type' => $dispositivo,
            'patient_id' => $paciente->id,
            'payload' => $payload,
        ])->assertCreated()->json('data');
    }

    // ── Estructura del patrón ──────────────────────────────────────────────

    #[Test]
    public function las_cuatro_estrategias_cumplen_el_mismo_contrato(): void
    {
        foreach ([new AdultInterpretation, new PregnancyInterpretation, new ElderlyInterpretation, new PediatricInterpretation] as $estrategia) {
            $this->assertInstanceOf(ReadingInterpretation::class, $estrategia);
            $this->assertCount(3, $estrategia->targets());
        }

        $this->assertCount(4, InterpretationResolver::catalog());
    }

    #[Test]
    public function el_mismo_producto_se_juzga_distinto_segun_la_estrategia(): void
    {
        // Lo que el patrón promete: el algoritmo cambia, el producto no.
        $glucosa = new GlucoseReading(100, fasting: true);

        $this->assertSame(ReadingSeverity::Normal, $glucosa->interpretWith(new AdultInterpretation));
        $this->assertSame(ReadingSeverity::Warning, $glucosa->interpretWith(new PregnancyInterpretation));
    }

    #[Test]
    public function la_estrategia_de_adulto_conserva_los_umbrales_de_siempre(): void
    {
        // severity() sin estrategia = adulto, como desde la semana 4.
        $casos = [
            [new GlucoseReading(50), ReadingSeverity::Critical],
            [new GlucoseReading(145, true), ReadingSeverity::Warning],
            [new BloodPressureReading(185, 100), ReadingSeverity::Critical],
            [new BloodPressureReading(145, 85), ReadingSeverity::Warning],
            [new OxygenSaturationReading(92), ReadingSeverity::Warning],
        ];

        foreach ($casos as [$lectura, $esperada]) {
            $this->assertSame($esperada, $lectura->severity());
            $this->assertSame($esperada, $lectura->interpretWith(new AdultInterpretation));
        }
    }

    #[Test]
    #[DataProvider('perfiles')]
    public function el_resolver_elige_la_estrategia_por_el_perfil(array $atributos, string $esperada): void
    {
        $this->assertSame($esperada, (new InterpretationResolver)->for($this->paciente($atributos))->key());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function perfiles(): array
    {
        return [
            'adulto' => [['birth_date' => now()->subYears(40)], 'adult'],
            'adulto mayor' => [['birth_date' => now()->subYears(70)], 'elderly'],
            'adolescente' => [['birth_date' => now()->subYears(15)], 'pediatric'],
            'gestante' => [['birth_date' => now()->subYears(28), 'is_pregnant' => true], 'pregnancy'],
            'gestante adolescente' => [['birth_date' => now()->subYears(16), 'is_pregnant' => true], 'pregnancy'],
        ];
    }

    #[Test]
    public function sin_paciente_se_usa_la_estrategia_de_adulto(): void
    {
        $this->assertSame('adult', (new InterpretationResolver)->for(null)->key());
    }

    // ── En uso real ─────────────────────────────────────────────────────────

    #[Test]
    #[DataProvider('mismaLectura')]
    public function la_misma_lectura_se_clasifica_segun_el_paciente(string $dispositivo, array $payload, array $atributos, string $severidad, string $criterio): void
    {
        $lectura = $this->registrar($this->paciente($atributos), $dispositivo, $payload);

        $this->assertSame($severidad, $lectura['severity']);
        $this->assertSame($criterio, $lectura['interpretation']);
    }

    /** @return array<string, array{string, array, array, string, string}> */
    public static function mismaLectura(): array
    {
        $adulto = ['birth_date' => now()->subYears(40)];
        $mayor = ['birth_date' => now()->subYears(75)];
        $gestante = ['birth_date' => now()->subYears(30), 'is_pregnant' => true];
        $adolescente = ['birth_date' => now()->subYears(15)];

        return [
            'glucosa 100 en ayunas · adulto' => ['glucometer', ['mg_dl' => 100, 'fasting' => true], $adulto, 'normal', 'adult'],
            'glucosa 100 en ayunas · gestante' => ['glucometer', ['mg_dl' => 100, 'fasting' => true], $gestante, 'warning', 'pregnancy'],
            'glucosa 65 · adulto' => ['glucometer', ['mg_dl' => 65], $adulto, 'warning', 'adult'],
            'glucosa 65 · adulto mayor' => ['glucometer', ['mg_dl' => 65], $mayor, 'critical', 'elderly'],
            'presión 145/85 · adulto' => ['sphygmomanometer', ['systolic' => 145, 'diastolic' => 85], $adulto, 'warning', 'adult'],
            'presión 145/85 · adulto mayor' => ['sphygmomanometer', ['systolic' => 145, 'diastolic' => 85], $mayor, 'normal', 'elderly'],
            'presión 165/100 · adulto' => ['sphygmomanometer', ['systolic' => 165, 'diastolic' => 100], $adulto, 'warning', 'adult'],
            'presión 165/100 · gestante' => ['sphygmomanometer', ['systolic' => 165, 'diastolic' => 100], $gestante, 'critical', 'pregnancy'],
            'presión 132/82 · adolescente' => ['sphygmomanometer', ['systolic' => 132, 'diastolic' => 82], $adolescente, 'warning', 'pediatric'],
        ];
    }

    #[Test]
    public function la_severidad_de_la_estrategia_es_la_que_llega_al_mediador(): void
    {
        // Strategy → Observer → Mediator: la presión 165/100 sólo es crítica
        // en la gestante, y sólo para ella se genera alerta.
        $this->registrar($this->paciente(['birth_date' => now()->subYears(40)]), 'sphygmomanometer', ['systolic' => 165, 'diastolic' => 100]);
        $this->assertSame(0, ClinicalAlert::count());

        $gestante = $this->paciente(['birth_date' => now()->subYears(30), 'is_pregnant' => true]);
        $this->registrar($gestante, 'sphygmomanometer', ['systolic' => 165, 'diastolic' => 100]);
        $this->assertSame($gestante->id, ClinicalAlert::sole()->patient_id);
    }

    #[Test]
    public function cambiar_el_perfil_cambia_la_estrategia_pero_no_reescribe_lo_ya_medido(): void
    {
        $paciente = $this->paciente(['birth_date' => now()->subYears(30)]);
        $antes = $this->registrar($paciente, 'glucometer', ['mg_dl' => 100, 'fasting' => true]);

        $this->patchJson("/api/patients/{$paciente->id}/profile", ['is_pregnant' => true])
            ->assertOk()
            ->assertJsonPath('data.interpretation', 'pregnancy');

        $despues = $this->registrar($paciente, 'glucometer', ['mg_dl' => 100, 'fasting' => true]);

        $this->assertSame('normal', $antes['severity']);
        $this->assertSame('warning', $despues['severity']);

        // La lectura de antes conserva el criterio con que se juzgó.
        $this->assertSame('adult', DeviceReading::find($antes['id'])->interpretation);
    }

    #[Test]
    public function el_catalogo_explica_que_criterio_tiene_cada_paciente(): void
    {
        $mayor = $this->paciente(['birth_date' => now()->subYears(80)]);

        $this->getJson("/api/reading-interpretations?patient_id={$mayor->id}")
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.selected', 'elderly')
            ->assertJsonPath('meta.patient.age', 80);
    }

    #[Test]
    public function solo_el_medico_registra_la_gestacion(): void
    {
        $paciente = $this->paciente();
        $this->actingAs(User::factory()->create(['role' => UserRole::Enfermero]));

        $this->patchJson("/api/patients/{$paciente->id}/profile", ['is_pregnant' => true])->assertForbidden();
    }

    #[Test]
    public function la_fabrica_no_conoce_ninguna_estrategia_concreta(): void
    {
        $codigo = file_get_contents(app_path('Support/Iot/DeviceReadingFactory.php'));

        foreach (['AdultInterpretation', 'PregnancyInterpretation', 'ElderlyInterpretation', 'PediatricInterpretation', 'is_pregnant'] as $nombre) {
            $this->assertStringNotContainsString($nombre, $codigo);
        }
    }
}
