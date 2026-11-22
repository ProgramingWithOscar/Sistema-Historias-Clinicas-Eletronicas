<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalDraft;
use App\Models\ClinicalDraftVersion;
use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Records\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClinicalDraftTest extends TestCase
{
    use RefreshDatabase;

    private User $medico;

    private User $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        AuditLogger::resetInstance();

        $this->medico = User::factory()->create(['role' => UserRole::Medico]);
        $this->paciente = User::factory()->create();
        $this->actingAs($this->medico);
    }

    private function crear(array $extra = []): int
    {
        return $this->postJson('/api/clinical-drafts', [
            'encounter_type' => 'outpatient_control',
            'patient_id' => $this->paciente->id,
            'chief_complaint' => 'Control de diabetes',
            ...$extra,
        ])->assertCreated()->json('data.id');
    }

    private function editar(int $id, array $cambios): array
    {
        return $this->patchJson("/api/clinical-drafts/{$id}", $cambios)->assertOk()->json('data');
    }

    #[Test]
    public function crear_un_borrador_guarda_la_version_inicial(): void
    {
        $id = $this->crear();

        $this->getJson("/api/clinical-drafts/{$id}")
            ->assertOk()
            ->assertJsonPath('data.current_version', 1)
            ->assertJsonPath('data.versions.0.label', 'Borrador creado')
            ->assertJsonPath('data.can_undo', false)
            ->assertJsonPath('data.can_redo', false)
            ->assertJsonPath('data.content.chief_complaint', 'Control de diabetes');
    }

    #[Test]
    public function cada_edicion_es_una_version_con_etiqueta_legible(): void
    {
        $id = $this->crear();

        $data = $this->editar($id, [
            'present_illness' => 'Glucometrías en ayunas entre 140 y 160.',
            'treatment_plan' => 'Ajustar metformina.',
        ]);

        $this->assertSame(2, $data['current_version']);
        $this->assertSame('Editó enfermedad actual, plan de manejo', $data['versions'][1]['label']);
        $this->assertSame(['present_illness', 'treatment_plan'], $data['versions'][1]['changed_fields']);
    }

    #[Test]
    public function una_edicion_que_no_cambia_nada_no_crea_version(): void
    {
        $id = $this->crear();

        $this->patchJson("/api/clinical-drafts/{$id}", ['chief_complaint' => 'Control de diabetes'])
            ->assertOk()
            ->assertJsonPath('meta.changed', []);

        $this->assertSame(1, ClinicalDraftVersion::count());
    }

    #[Test]
    public function deshacer_y_rehacer_recorren_las_versiones(): void
    {
        $id = $this->crear();
        $this->editar($id, ['diagnoses' => [['code' => 'E11', 'description' => 'Diabetes tipo 2']]]);
        $this->editar($id, ['diagnoses' => [['code' => 'I10', 'description' => 'Hipertensión esencial']]]);

        // Deshacer: vuelve el diagnóstico anterior.
        $this->postJson("/api/clinical-drafts/{$id}/undo")
            ->assertOk()
            ->assertJsonPath('data.content.diagnoses.0.code', 'E11')
            ->assertJsonPath('data.current_version', 2)
            ->assertJsonPath('data.can_redo', true);

        // Otra vez: el borrador ya no tenía diagnóstico.
        $data = $this->postJson("/api/clinical-drafts/{$id}/undo")->assertOk()->json('data');
        $this->assertArrayNotHasKey('diagnoses', $data['content']);

        // Rehacer avanza en orden: primero E11, después I10.
        $this->postJson("/api/clinical-drafts/{$id}/redo")->assertJsonPath('data.content.diagnoses.0.code', 'E11');
        $this->postJson("/api/clinical-drafts/{$id}/redo")->assertJsonPath('data.content.diagnoses.0.code', 'I10');
        $this->postJson("/api/clinical-drafts/{$id}/redo")->assertUnprocessable();
    }

    #[Test]
    public function no_se_deshace_mas_alla_de_la_version_inicial(): void
    {
        $id = $this->crear();

        $this->postJson("/api/clinical-drafts/{$id}/undo")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('history');
    }

    #[Test]
    public function deshacer_no_borra_nada_y_una_edicion_nueva_descarta_lo_deshecho(): void
    {
        $id = $this->crear();
        $this->editar($id, ['treatment_plan' => 'Plan A con metformina.']);
        $this->postJson("/api/clinical-drafts/{$id}/undo")->assertOk();

        $this->assertSame(
            ClinicalDraftVersion::UNDONE,
            ClinicalDraftVersion::where('number', 2)->value('status'),
        );

        // Se escribe encima: lo deshecho ya no se puede rehacer…
        $data = $this->editar($id, ['treatment_plan' => 'Plan B con insulina.']);
        $this->assertFalse($data['can_redo']);

        // …pero sigue existiendo (Res. 1995 de 1999: nada desaparece).
        $estados = collect($data['versions'])->pluck('status', 'number')->all();
        $this->assertSame([1 => 'active', 2 => 'discarded', 3 => 'active'], $estados);
    }

    #[Test]
    public function se_puede_volver_a_cualquier_version_incluso_a_una_descartada(): void
    {
        $id = $this->crear();
        $this->editar($id, ['treatment_plan' => 'Plan A con metformina.']);
        $this->postJson("/api/clinical-drafts/{$id}/undo");
        $this->editar($id, ['treatment_plan' => 'Plan B con insulina.']);

        // La versión 2 fue descartada. Se recupera igual.
        $data = $this->postJson("/api/clinical-drafts/{$id}/versions/2/restore")->assertOk()->json('data');

        $this->assertSame('Plan A con metformina.', $data['content']['treatment_plan']);

        // Restaurar no reescribe la historia: deja constancia en una versión nueva.
        $this->assertSame(4, $data['current_version']);
        $this->assertSame('Restaurada desde la versión 2', $data['versions'][3]['label']);
        $this->assertSame(['treatment_plan'], $data['versions'][3]['changed_fields']);

        $this->postJson("/api/clinical-drafts/{$id}/versions/99/restore")->assertUnprocessable();
    }

    #[Test]
    public function las_versiones_se_guardan_selladas_en_la_base_de_datos(): void
    {
        $id = $this->crear(['present_illness' => 'Paciente refiere poliuria y polidipsia.']);

        $fila = DB::table('clinical_draft_versions')->where('clinical_draft_id', $id)->first();

        // El cuidador guarda la fotografía, pero no puede leerla.
        $this->assertStringNotContainsString('poliuria', $fila->sealed_state);
        $this->assertStringNotContainsString('diabetes', strtolower($fila->sealed_state));

        // Y la lista de versiones que ve el cliente tampoco trae contenido.
        $version = $this->getJson("/api/clinical-drafts/{$id}")->json('data.versions.0');
        $this->assertArrayNotHasKey('sealed_state', $version);
        $this->assertArrayNotHasKey('content', $version);
    }

    #[Test]
    public function partir_de_una_plantilla_copia_el_prototipo_en_la_version_1(): void
    {
        $id = $this->postJson('/api/clinical-drafts', [
            'encounter_type' => 'outpatient_control',
            'patient_id' => $this->paciente->id,
            'template' => 'hta_control',
        ])->assertCreated()->json('data.id');

        $data = $this->getJson("/api/clinical-drafts/{$id}")->json('data');

        $this->assertSame('Borrador creado desde la plantilla «hta_control»', $data['versions'][0]['label']);
        $this->assertNotEmpty($data['content']['diagnoses']);
    }

    #[Test]
    public function finalizar_lleva_el_borrador_a_la_historia_por_el_flujo_normal(): void
    {
        $id = $this->crear([
            'professional_license' => 'RM-12345',
            'present_illness' => 'Glucometrías en ayunas entre 140 y 160.',
            'history' => 'DM2 diagnosticada hace 3 años.',
            'diagnoses' => [['code' => 'E11', 'description' => 'Diabetes mellitus tipo 2']],
            'treatment_plan' => 'Ajustar metformina a 850 mg cada 12 horas.',
            'follow_up_at' => now()->addMonth()->toDateString(),
        ]);

        $response = $this->postJson("/api/clinical-drafts/{$id}/finalize")
            ->assertCreated()
            ->assertJsonPath('data.draft.can_undo', false);

        $encuentro = ClinicalEncounter::sole();
        $this->assertSame($this->paciente->id, $encuentro->patient_id);
        $this->assertSame('Control de diabetes', $encuentro->chief_complaint);
        $this->assertSame($encuentro->id, $response->json('data.draft.encounter_id'));

        // Un borrador registrado ya no se toca.
        $this->patchJson("/api/clinical-drafts/{$id}", ['chief_complaint' => 'Otro'])->assertConflict();
        $this->postJson("/api/clinical-drafts/{$id}/undo")->assertConflict();

        $this->assertTrue(AuditLog::where('action', 'hce.draft.finalized')->exists());
    }

    #[Test]
    public function un_borrador_incompleto_no_entra_en_la_historia(): void
    {
        $id = $this->crear();   // sólo el motivo de consulta

        $this->postJson("/api/clinical-drafts/{$id}/finalize")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['professional_license', 'present_illness', 'diagnoses', 'treatment_plan']);

        $this->assertSame(0, ClinicalEncounter::count());
        $this->assertNull(ClinicalDraft::find($id)->finalized_at);
    }

    #[Test]
    public function un_borrador_solo_lo_ve_su_autor(): void
    {
        $id = $this->crear();

        $this->actingAs(User::factory()->create(['role' => UserRole::Medico]));

        $this->getJson("/api/clinical-drafts/{$id}")->assertNotFound();
        $this->patchJson("/api/clinical-drafts/{$id}", ['chief_complaint' => 'Intruso'])->assertNotFound();
        $this->getJson('/api/clinical-drafts')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function el_controlador_nunca_lee_el_contenido_de_un_memento(): void
    {
        $codigo = file_get_contents(app_path('Http/Controllers/Api/ClinicalDraftController.php'));

        $this->assertStringNotContainsString('->sealed()', $codigo);
        $this->assertStringNotContainsString('Crypt::', $codigo);
        $this->assertStringNotContainsString('sealed_state', $codigo);
    }
}
