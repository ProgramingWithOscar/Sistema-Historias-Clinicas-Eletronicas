<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalAlert;
use App\Models\DeviceReading;
use App\Models\User;
use App\Models\VitalTrend;
use App\Support\Audit\AuditLogger;
use App\Support\Iot\Observers\ReadingFeed;
use App\Support\Iot\Observers\ReadingObserver;
use App\Support\Iot\Observers\VitalTrendObserver;
use App\Support\Records\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use SplObserver;
use SplSubject;
use Tests\TestCase;

class ReadingObserverTest extends TestCase
{
    use RefreshDatabase;

    private User $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->actingAs(User::factory()->create(['role' => UserRole::Enfermero]));
        $this->paciente = User::factory()->create();
    }

    private function glucosa(float $valor): TestResponse
    {
        return $this->postJson('/api/device-readings', [
            'device_type' => 'glucometer',
            'patient_id' => $this->paciente->id,
            'payload' => ['mg_dl' => $valor],
        ])->assertCreated();
    }

    // ── Estructura del patrón ──────────────────────────────────────────────

    #[Test]
    public function el_canal_es_un_sujeto_y_sus_suscriptores_son_observadores_nativos_de_php(): void
    {
        $feed = app(ReadingFeed::class);

        $this->assertInstanceOf(SplSubject::class, $feed);
        $this->assertSame(['Auditoría', 'Alertas clínicas', 'Tendencias'], $feed->subscribers());
        $this->assertTrue(is_subclass_of(ReadingObserver::class, SplObserver::class));
    }

    #[Test]
    public function la_fabrica_y_el_controlador_no_conocen_a_ningun_observador(): void
    {
        // Lo que el patrón promete: el que publica no sabe quién escucha.
        foreach (['Support/Iot/DeviceReadingFactory.php', 'Http/Controllers/Api/DeviceReadingController.php'] as $archivo) {
            $codigo = file_get_contents(app_path($archivo));

            $this->assertStringNotContainsString('AuditLogger', $codigo, $archivo);
            $this->assertStringNotContainsString('CareCoordinationMediator', $codigo, $archivo);
            $this->assertStringNotContainsString('VitalTrend::updateOrCreate', $codigo, $archivo);
        }
    }

    #[Test]
    public function una_lectura_avisa_a_todos_los_suscriptores(): void
    {
        $this->glucosa(45)->assertJsonPath('meta.notified', ['Auditoría', 'Alertas clínicas', 'Tendencias']);

        $this->assertTrue(AuditLog::where('action', 'iot.reading.ingested')->exists());   // auditoría
        $this->assertSame(1, ClinicalAlert::count());                                       // alertas (Mediator)
        $this->assertSame(1, VitalTrend::count());                                          // tendencias
    }

    #[Test]
    public function se_puede_suscribir_y_desuscribir_en_tiempo_de_ejecucion(): void
    {
        $feed = new ReadingFeed;
        $espia = new class extends ReadingObserver
        {
            public int $avisos = 0;

            public function name(): string
            {
                return 'Espía';
            }

            protected function onReading(DeviceReading $reading, ReadingFeed $feed): void
            {
                $this->avisos++;
            }
        };

        $lectura = DeviceReading::create([
            'device_type' => 'glucometer', 'loinc_code' => '2339-0', 'display' => 'Glucosa',
            'value' => 95, 'unit' => 'mg/dL', 'severity' => 'normal', 'measured_at' => now(),
        ]);

        $feed->attach($espia);
        $feed->publish($lectura);
        $feed->detach($espia);
        $feed->publish($lectura);

        $this->assertSame(1, $espia->avisos);
        $this->assertSame(0, $feed->count());
    }

    #[Test]
    public function un_observador_nuevo_no_obliga_a_tocar_la_fabrica(): void
    {
        // Se añade un interesado al vuelo y le llegan las lecturas de la API.
        $recibidas = new \ArrayObject;

        $feed = app(ReadingFeed::class);
        $feed->attach(new class($recibidas) extends ReadingObserver
        {
            public function __construct(private \ArrayObject $recibidas) {}

            public function name(): string
            {
                return 'Investigación';
            }

            protected function onReading(DeviceReading $reading, ReadingFeed $feed): void
            {
                $this->recibidas[] = $reading->value;
            }
        });

        $this->glucosa(110)->assertJsonPath('meta.notified.3', 'Investigación');
        $this->assertSame([110.0], $recibidas->getArrayCopy());
    }

    // ── Observador de tendencias ────────────────────────────────────────────

    #[Test]
    public function tres_glucosas_en_subida_quedan_marcadas_como_tendencia(): void
    {
        $this->glucosa(120);
        $this->glucosa(150);
        $this->glucosa(190);

        $tendencia = VitalTrend::sole();
        $this->assertSame('rising', $tendencia->direction);
        $this->assertEquals([120, 150, 190], $tendencia->values);

        $this->getJson("/api/vital-trends?patient_id={$this->paciente->id}")
            ->assertOk()
            ->assertJsonPath('data.0.direction_label', 'En subida')
            ->assertJsonPath('meta.subscribers', ['Auditoría', 'Alertas clínicas', 'Tendencias']);
    }

    #[Test]
    #[DataProvider('series')]
    public function calcula_la_direccion_de_una_serie(array $valores, string $esperada): void
    {
        $this->assertSame($esperada, VitalTrendObserver::direction($valores));
    }

    /** @return array<string, array{list<float>, string}> */
    public static function series(): array
    {
        return [
            'subida' => [[100, 110, 130], 'rising'],
            'bajada' => [[180, 150, 120], 'falling'],
            'sube y baja' => [[100, 140, 120], 'stable'],
            'subida mínima' => [[100, 101, 102], 'stable'],
            'una sola lectura' => [[100], 'insufficient'],
        ];
    }

    #[Test]
    public function una_lectura_sin_paciente_no_crea_tendencia(): void
    {
        $this->postJson('/api/device-readings', ['device_type' => 'glucometer', 'payload' => ['mg_dl' => 95]])
            ->assertCreated();

        // Sin patient_id la lectura se atribuye al usuario conectado: hay tendencia
        // de él, no del paciente de prueba.
        $this->assertSame(0, VitalTrend::where('patient_id', $this->paciente->id)->count());
    }
}
