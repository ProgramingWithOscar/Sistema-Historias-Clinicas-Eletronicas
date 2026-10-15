<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Interactions\AllergyChecker;
use App\Support\Interactions\InteractionSeverity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AllergyCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $professional;

    private User $patient;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->professional = User::factory()->create();
        $this->patient = User::factory()->create(['allergies' => ['Penicilina', 'Ibuprofeno']]);

        $this->actingAs($this->professional);
    }

    #[Test]
    public function una_alergia_declarada_es_siempre_contraindicada(): void
    {
        // No es un riesgo a vigilar: es un fármaco que no debe administrarse.
        $hallazgos = (new AllergyChecker)->check($this->patient, ['Penicilina']);

        $this->assertCount(1, $hallazgos);
        $this->assertSame(InteractionSeverity::Contraindicada, $hallazgos[0]->severity);
        $this->assertStringContainsString('Penicilina', $hallazgos[0]->description);
    }

    #[Test]
    public function un_farmaco_que_no_es_alergeno_no_genera_hallazgo(): void
    {
        $this->assertSame([], (new AllergyChecker)->check($this->patient, ['Losartán']));
    }

    #[Test]
    public function un_paciente_sin_alergias_declaradas_no_genera_hallazgos(): void
    {
        $sinAlergias = User::factory()->create(['allergies' => null]);

        $this->assertSame([], (new AllergyChecker)->check($sinAlergias, ['Penicilina']));
    }

    #[Test]
    public function compara_sin_tildes_ni_mayusculas(): void
    {
        $paciente = User::factory()->create(['allergies' => ['Dipirona']]);

        $this->assertCount(1, (new AllergyChecker)->check($paciente, ['DIPIRONA']));
    }

    #[Test]
    public function la_atencion_alerta_si_se_receta_un_alergeno(): void
    {
        // Integración: la fachada contrasta la fórmula con las alergias.
        $response = $this->postJson('/api/clinical-care', [
            'encounter_type' => 'teleconsultation',
            'patient_id' => $this->patient->id,
            'consent' => true,
            'channel' => 'Videollamada institucional',
            'professional_license' => 'RM-12345',
            'chief_complaint' => 'Dolor lumbar',
            'present_illness' => 'Dolor lumbar de dos días de evolución, sin irradiación.',
            'diagnoses' => [['code' => 'M54.5', 'description' => 'Lumbago', 'primary' => true]],
            'treatment_plan' => 'Analgesia y reposo relativo.',
            'prescriptions' => [
                ['active_ingredient' => 'Ibuprofeno', 'dose' => '400 mg', 'frequency' => 'cada 8 horas', 'duration_days' => 5],
                ['active_ingredient' => 'Acetaminofén', 'dose' => '500 mg', 'frequency' => 'cada 8 horas', 'duration_days' => 5],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.has_warnings', true)
            ->assertJsonPath('data.interactions.most_severe', 'contraindicada');

        $this->assertContains(
            'alergias del paciente contrastadas con la fórmula',
            $response->json('data.steps'),
        );
    }

    #[Test]
    public function la_alerta_de_alergia_encabeza_sobre_las_interacciones(): void
    {
        // Contraindicada pesa más que cualquier interacción: debe ir primero.
        $response = $this->postJson('/api/clinical-care', [
            'encounter_type' => 'teleconsultation',
            'patient_id' => $this->patient->id,
            'consent' => true,
            'channel' => 'Videollamada institucional',
            'professional_license' => 'RM-12345',
            'chief_complaint' => 'Control',
            'present_illness' => 'Paciente estable, se ajusta manejo analgésico y antihipertensivo.',
            'diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión', 'primary' => true]],
            'treatment_plan' => 'Continuar antihipertensivo y analgesia.',
            'prescriptions' => [
                ['active_ingredient' => 'Losartán', 'dose' => '50 mg', 'frequency' => 'cada 24 horas', 'duration_days' => 30],
                ['active_ingredient' => 'Ibuprofeno', 'dose' => '400 mg', 'frequency' => 'cada 8 horas', 'duration_days' => 5],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.interactions.interactions.0.severity', 'contraindicada');

        // La interacción losartán + ibuprofeno sigue reportándose, debajo.
        $gravedades = array_column($response->json('data.interactions.interactions'), 'severity');
        $this->assertContains('moderada', $gravedades);
    }
}
