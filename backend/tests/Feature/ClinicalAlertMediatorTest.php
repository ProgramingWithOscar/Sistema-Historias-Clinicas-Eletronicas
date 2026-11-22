<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalAlert;
use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Alerts\CareCoordinationMediator;
use App\Support\Alerts\Colleagues\AlertColleague;
use App\Support\Alerts\Colleagues\CareTeamNotifier;
use App\Support\Alerts\Colleagues\MedicationMonitor;
use App\Support\Alerts\Colleagues\RecordFlagger;
use App\Support\Alerts\Colleagues\VitalSignsMonitor;
use App\Support\Alerts\Contracts\ClinicalAlertMediator;
use App\Support\Audit\AuditLogger;
use App\Support\Encounters\EncounterType;
use App\Support\Records\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClinicalAlertMediatorTest extends TestCase
{
    use RefreshDatabase;

    private User $medico;

    private User $enfermero;

    private User $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->medico = User::factory()->create(['role' => UserRole::Medico]);
        $this->enfermero = User::factory()->create(['role' => UserRole::Enfermero]);
        $this->paciente = User::factory()->create(['name' => 'Jorge Ramírez']);
    }

    private function prescribir(string $farmaco, int $dias = 90): void
    {
        ClinicalEncounter::create([
            'type' => EncounterType::OutpatientControl,
            'patient_id' => $this->paciente->id,
            'professional_id' => $this->medico->id,
            'professional_license' => 'RM-1',
            'attended_at' => now()->subDays(5),
            'chief_complaint' => 'Control',
            'present_illness' => 'Control de rutina.',
            'diagnoses' => [['code' => 'E11', 'description' => 'Diabetes tipo 2', 'primary' => true]],
            'treatment_plan' => 'Continuar manejo.',
            'prescriptions' => [['active_ingredient' => $farmaco, 'dose' => '5 mg', 'frequency' => 'diaria', 'duration_days' => $dias]],
        ]);
    }

    private function glucosa(float $valor): void
    {
        $this->actingAs($this->enfermero)->postJson('/api/device-readings', [
            'device_type' => 'glucometer',
            'patient_id' => $this->paciente->id,
            'payload' => ['mg_dl' => $valor],
        ])->assertCreated();
    }

    // ── Estructura del patrón ──────────────────────────────────────────────

    #[Test]
    public function los_colegas_solo_conocen_al_mediador(): void
    {
        $colegas = [VitalSignsMonitor::class, MedicationMonitor::class, CareTeamNotifier::class, RecordFlagger::class];
        $nombres = array_map(fn ($c) => class_basename($c), $colegas);

        foreach ($colegas as $colega) {
            $this->assertTrue(is_subclass_of($colega, AlertColleague::class));

            $codigo = file_get_contents((new \ReflectionClass($colega))->getFileName());

            // Ningún colega menciona a otro colega: si lo hiciera, la red de
            // dependencias que el patrón evita volvería a aparecer.
            foreach ($nombres as $otro) {
                if ($otro !== class_basename($colega)) {
                    $this->assertStringNotContainsString($otro, $codigo, class_basename($colega)." conoce a {$otro}.");
                }
            }
        }
    }

    #[Test]
    public function el_mediador_se_resuelve_por_su_interfaz_y_es_uno_por_peticion(): void
    {
        $this->assertInstanceOf(CareCoordinationMediator::class, app(ClinicalAlertMediator::class));
        $this->assertSame(app(CareCoordinationMediator::class), app(ClinicalAlertMediator::class));
    }

    #[Test]
    public function rechaza_eventos_desconocidos(): void
    {
        $mediador = app(CareCoordinationMediator::class);

        $this->expectException(InvalidArgumentException::class);
        $mediador->notify($mediador->careTeam(), 'evento.inventado');
    }

    // ── Regla 1: lectura crítica ────────────────────────────────────────────

    #[Test]
    public function una_lectura_critica_alerta_a_enfermeria_y_marca_el_expediente(): void
    {
        $this->glucosa(45);

        $alertas = ClinicalAlert::all();
        $this->assertCount(1, $alertas);
        $this->assertSame(UserRole::Enfermero, $alertas[0]->target_role);
        $this->assertSame('urgente', $alertas[0]->priority);
        $this->assertStringContainsString('45 mg/dL', $alertas[0]->title);

        $this->assertNotNull($this->paciente->fresh()->review_required_at);
    }

    #[Test]
    public function si_el_paciente_toma_un_farmaco_relacionado_se_escala_al_medico(): void
    {
        // ESTA es la regla que justifica el mediador: el monitor de signos
        // vitales no sabe qué toma el paciente, y el de medicación no sabe de
        // glucómetros. Sólo el mediador cruza las dos cosas.
        $this->prescribir('Glibenclamida');

        $this->glucosa(45);

        $roles = ClinicalAlert::pluck('target_role')->map->value->sort()->values()->all();
        $this->assertSame(['enfermero', 'medico'], $roles);

        $alMedico = ClinicalAlert::where('target_role', UserRole::Medico)->first();
        $this->assertTrue($alMedico->detail['escalated']);
        $this->assertSame(['Glibenclamida'], $alMedico->detail['related_medications']);
        $this->assertStringContainsString('Glibenclamida', $alMedico->title);
    }

    #[Test]
    public function una_prescripcion_vencida_no_escala(): void
    {
        $this->prescribir('Glibenclamida', dias: 2);   // terminó hace 3 días

        $this->glucosa(45);

        $this->assertSame(1, ClinicalAlert::count());
        $this->assertSame(UserRole::Enfermero, ClinicalAlert::first()->target_role);
    }

    #[Test]
    public function un_farmaco_que_no_explica_la_lectura_no_escala(): void
    {
        $this->prescribir('Losartán');   // antihipertensivo: no explica una glucosa baja

        $this->glucosa(45);

        $this->assertSame(1, ClinicalAlert::count());
    }

    #[Test]
    #[DataProvider('lecturasNoCriticas')]
    public function las_lecturas_que_no_son_criticas_no_generan_alertas(float $valor): void
    {
        $this->glucosa($valor);

        $this->assertSame(0, ClinicalAlert::count());
        $this->assertNull($this->paciente->fresh()->review_required_at);
    }

    /** @return array<string, array{float}> */
    public static function lecturasNoCriticas(): array
    {
        return [
            'normal' => [95],
            'alerta, no crítica' => [65],
        ];
    }

    // ── Regla 2: interacción grave ──────────────────────────────────────────

    #[Test]
    public function una_interaccion_grave_para_un_paciente_alerta_al_medico(): void
    {
        $this->actingAs($this->medico)->postJson('/api/interaction-checks', [
            'drugs' => ['Losartán', 'Espironolactona'],
            'patient_id' => $this->paciente->id,
        ])->assertOk();

        $alerta = ClinicalAlert::sole();
        $this->assertSame(UserRole::Medico, $alerta->target_role);
        $this->assertSame('medications', $alerta->source);
        $this->assertNotNull($this->paciente->fresh()->review_required_at);
    }

    #[Test]
    public function una_verificacion_sin_paciente_no_marca_ningun_expediente(): void
    {
        $this->actingAs($this->medico)->postJson('/api/interaction-checks', [
            'drugs' => ['Losartán', 'Espironolactona'],
        ])->assertOk();

        $this->assertSame(0, ClinicalAlert::count());
    }

    #[Test]
    public function una_interaccion_leve_no_alerta(): void
    {
        $this->actingAs($this->medico)->postJson('/api/interaction-checks', [
            'drugs' => ['Acetaminofén', 'Ibuprofeno'],
            'patient_id' => $this->paciente->id,
        ])->assertOk();

        $this->assertSame(0, ClinicalAlert::count());
    }

    // ── Regla 3: atender alertas ────────────────────────────────────────────

    #[Test]
    public function cada_rol_ve_solo_sus_alertas(): void
    {
        $this->prescribir('Glibenclamida');
        $this->glucosa(45);

        $this->actingAs($this->enfermero)->getJson('/api/clinical-alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.target_role', 'enfermero')
            ->assertJsonPath('data.0.patient_name', 'Jorge Ramírez')
            ->assertJsonPath('meta.pending', 1);

        $this->actingAs($this->medico)->getJson('/api/clinical-alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.escalated', true);
    }

    #[Test]
    public function la_marca_se_retira_solo_cuando_se_atiende_la_ultima_alerta(): void
    {
        $this->prescribir('Glibenclamida');
        $this->glucosa(45);

        $deEnfermeria = ClinicalAlert::where('target_role', UserRole::Enfermero)->first();
        $delMedico = ClinicalAlert::where('target_role', UserRole::Medico)->first();

        $this->actingAs($this->enfermero)
            ->postJson("/api/clinical-alerts/{$deEnfermeria->id}/acknowledge")
            ->assertOk();

        // Queda la del médico: el expediente sigue marcado.
        $this->assertNotNull($this->paciente->fresh()->review_required_at);

        $this->actingAs($this->medico)
            ->postJson("/api/clinical-alerts/{$delMedico->id}/acknowledge")
            ->assertOk()
            ->assertJsonPath('data.acknowledged_by', $this->medico->name);

        // Era la última: el mediador ordena quitar la marca.
        $this->assertNull($this->paciente->fresh()->review_required_at);

        $evento = AuditLog::where('action', 'hce.alert.acknowledged')->latest('id')->first();
        $this->assertTrue($evento->metadata['record_cleared']);
    }

    #[Test]
    public function una_alerta_no_la_atiende_otro_rol_ni_dos_veces(): void
    {
        $this->glucosa(45);
        $alerta = ClinicalAlert::sole();

        $this->actingAs($this->medico)
            ->postJson("/api/clinical-alerts/{$alerta->id}/acknowledge")
            ->assertForbidden();

        $this->actingAs($this->enfermero)->postJson("/api/clinical-alerts/{$alerta->id}/acknowledge")->assertOk();
        $this->actingAs($this->enfermero)->postJson("/api/clinical-alerts/{$alerta->id}/acknowledge")->assertConflict();
    }

    #[Test]
    public function la_lista_de_pacientes_muestra_la_marca_sin_revelar_el_motivo(): void
    {
        $this->glucosa(45);

        $fila = collect($this->actingAs($this->medico)->getJson('/api/patients')->json('data'))
            ->firstWhere('id', $this->paciente->id);

        $this->assertTrue($fila['review_required']);
        $this->assertArrayNotHasKey('review_reason', $fila);
    }

    #[Test]
    public function todo_lo_que_coordina_el_mediador_queda_auditado(): void
    {
        $this->prescribir('Glibenclamida');
        $this->glucosa(45);

        $evento = AuditLog::where('action', 'hce.alert.raised')->sole();

        $this->assertSame($this->paciente->id, $evento->subject_id);
        $this->assertTrue($evento->metadata['escalated']);
        $this->assertEqualsCanonicalizing(['enfermero', 'medico'], $evento->metadata['roles']);
    }

    #[Test]
    public function la_atencion_completa_tambien_informa_al_mediador(): void
    {
        $this->actingAs($this->medico)->postJson('/api/clinical-care', [
            'encounter_type' => 'outpatient_control',
            'patient_id' => $this->paciente->id,
            'professional_license' => 'RM-1',
            'chief_complaint' => 'Control de hipertensión',
            'present_illness' => 'Cifras tensionales fuera de meta.',
            'history' => 'HTA de 5 años de evolución.',
            'follow_up_at' => now()->addMonth()->toDateString(),
            'diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión esencial']],
            'treatment_plan' => 'Ajuste de antihipertensivos.',
            'prescriptions' => [
                ['active_ingredient' => 'Losartán', 'dose' => '50 mg', 'frequency' => 'diaria', 'duration_days' => 30],
                ['active_ingredient' => 'Espironolactona', 'dose' => '25 mg', 'frequency' => 'diaria', 'duration_days' => 30],
            ],
        ])->assertCreated();

        $this->assertSame(UserRole::Medico, ClinicalAlert::sole()->target_role);
    }
}
