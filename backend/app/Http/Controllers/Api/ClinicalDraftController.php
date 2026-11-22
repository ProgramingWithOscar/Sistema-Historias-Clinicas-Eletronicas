<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClinicalEncounterRequest;
use App\Models\ClinicalDraft;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Care\ClinicalCareFacade;
use App\Support\Drafts\DraftHistory;
use App\Support\Drafts\EncounterDraft;
use App\Support\Encounters\EncounterDirectorResolver;
use App\Support\Templates\TemplateLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Borradores de notas de atención (patrón Memento).
 *
 * El controlador hace de cliente: pide al originador que se fotografíe o se
 * restaure, y al cuidador que guarde o devuelva fotografías. No lee ni escribe
 * nunca el contenido de un memento.
 *
 * Cuando el borrador está listo, se entrega a la fachada de atención, que lo
 * pasa por el director y el builder. El borrador no salta ninguna validación:
 * si le falta contenido mínimo, no entra en la historia clínica.
 */
class ClinicalDraftController extends Controller
{
    /** Nombres legibles para las etiquetas automáticas de versión. */
    private const FIELD_LABELS = [
        'encounter_type' => 'tipo de atención',
        'patient_id' => 'paciente',
        'professional_license' => 'registro profesional',
        'chief_complaint' => 'motivo de consulta',
        'present_illness' => 'enfermedad actual',
        'history' => 'antecedentes',
        'physical_exam' => 'examen físico',
        'diagnoses' => 'diagnósticos',
        'treatment_plan' => 'plan de manejo',
        'prescriptions' => 'fórmula',
        'triage' => 'triaje',
        'service' => 'servicio',
        'consent' => 'consentimiento',
        'channel' => 'canal',
        'program' => 'programa',
        'follow_up_at' => 'control',
    ];

    public function __construct(
        private readonly ClinicalCareFacade $care,
    ) {}

    /** Mis borradores abiertos. */
    public function index(Request $request): JsonResponse
    {
        $borradores = ClinicalDraft::query()
            ->with('patient:id,name')
            ->withCount('versions')
            ->where('author_id', $request->user()->id)
            ->whereNull('finalized_at')
            ->latest('updated_at')
            ->get()
            ->map(fn (ClinicalDraft $d) => [
                'id' => $d->id,
                'encounter_type' => $d->encounter_type,
                'patient_id' => $d->patient_id,
                'patient_name' => $d->patient?->name,
                'chief_complaint' => $d->content['chief_complaint'] ?? null,
                'versions' => $d->versions_count,
                'updated_at' => $d->updated_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $borradores]);
    }

    public function store(Request $request): JsonResponse
    {
        $library = new TemplateLibrary;

        $datos = $request->validate([
            'encounter_type' => ['required', 'string', Rule::in(EncounterDirectorResolver::supportedTypes())],
            'patient_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'template' => ['sometimes', 'nullable', 'string', Rule::in($library->registry()->keys())],
            ...$this->contentRules(),
        ]);

        // PROTOTYPE: si se parte de una plantilla, su copia es la versión 1.
        $inicial = isset($datos['template'])
            ? [...$library->registry()->get($datos['template'])->toPayload(), ...$datos]
            : $datos;

        $originador = new EncounterDraft($inicial);

        $draft = ClinicalDraft::create([
            'author_id' => $request->user()->id,
            'patient_id' => $datos['patient_id'] ?? null,
            'encounter_type' => $datos['encounter_type'],
            'content' => $originador->content(),
        ]);

        $etiqueta = isset($datos['template'])
            ? "Borrador creado desde la plantilla «{$datos['template']}»"
            : 'Borrador creado';

        (new DraftHistory($draft))->push($originador->save($etiqueta, array_keys($originador->content())));

        $this->audit('hce.draft.created', $request, $draft, ['template' => $datos['template'] ?? null]);

        return response()->json(['data' => $this->present($draft)], 201);
    }

    public function show(Request $request, int $draft): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($request, $draft))]);
    }

    /**
     * Edición: el cuidador guarda una fotografía DESPUÉS de cada cambio.
     *
     * Así cada versión es un estado completo y coherente del borrador, y
     * deshacer es tan simple como volver a la fotografía anterior.
     */
    public function update(Request $request, int $draft): JsonResponse
    {
        $borrador = $this->editable($request, $draft);

        $datos = $request->validate([
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'encounter_type' => ['sometimes', 'string', Rule::in(EncounterDirectorResolver::supportedTypes())],
            'patient_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            ...$this->contentRules(),
        ]);

        $originador = new EncounterDraft($borrador->content);
        $cambiados = $originador->edit($request->only(EncounterDraft::FIELDS));

        if ($cambiados === []) {
            return response()->json(['data' => $this->present($borrador), 'meta' => ['changed' => []]]);
        }

        $etiqueta = $datos['label'] ?? 'Editó '.implode(', ', array_map(
            fn (string $campo) => self::FIELD_LABELS[$campo] ?? $campo,
            $cambiados,
        ));

        (new DraftHistory($borrador))->push($originador->save($etiqueta, $cambiados));
        $this->persist($borrador, $originador);

        return response()->json(['data' => $this->present($borrador), 'meta' => ['changed' => $cambiados]]);
    }

    public function undo(Request $request, int $draft): JsonResponse
    {
        $borrador = $this->editable($request, $draft);

        $originador = new EncounterDraft($borrador->content);
        $originador->restore((new DraftHistory($borrador))->undo());
        $this->persist($borrador, $originador);

        $this->audit('hce.draft.undone', $request, $borrador);

        return response()->json(['data' => $this->present($borrador)]);
    }

    public function redo(Request $request, int $draft): JsonResponse
    {
        $borrador = $this->editable($request, $draft);

        $originador = new EncounterDraft($borrador->content);
        $originador->restore((new DraftHistory($borrador))->redo());
        $this->persist($borrador, $originador);

        $this->audit('hce.draft.redone', $request, $borrador);

        return response()->json(['data' => $this->present($borrador)]);
    }

    /**
     * Vuelve a cualquier versión, incluso una descartada.
     *
     * Restaurar no reescribe la historia: la versión recuperada se guarda
     * como una versión NUEVA, de modo que queda constancia de que se volvió
     * atrás y desde dónde.
     */
    public function restore(Request $request, int $draft, int $version): JsonResponse
    {
        $borrador = $this->editable($request, $draft);
        $historia = new DraftHistory($borrador);

        $originador = new EncounterDraft($borrador->content);
        $antes = $originador->content();
        $originador->restore($historia->version($version));

        $despues = $originador->content();
        $cambiados = array_values(array_filter(
            array_unique([...array_keys($antes), ...array_keys($despues)]),
            fn (string $campo) => ($antes[$campo] ?? null) !== ($despues[$campo] ?? null),
        ));

        $historia->push($originador->save("Restaurada desde la versión {$version}", $cambiados));
        $this->persist($borrador, $originador);

        $this->audit('hce.draft.restored', $request, $borrador, ['from_version' => $version]);

        return response()->json(['data' => $this->present($borrador)]);
    }

    /**
     * Pasa el borrador a la historia clínica.
     *
     * Se valida con LAS MISMAS reglas que una atención escrita de una vez, y se
     * entrega a la fachada, que lo lleva por el director y el builder. Si al
     * borrador le falta algo, la respuesta es 422 y el borrador sigue abierto.
     */
    public function finalize(Request $request, int $draft): JsonResponse
    {
        $borrador = $this->editable($request, $draft);

        $form = StoreClinicalEncounterRequest::create($request->url(), 'POST', $borrador->content);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->setUserResolver(fn () => $request->user());
        $form->validateResolved();

        $datos = $form->validated();

        $resultado = $this->care->attend(
            patient: isset($datos['patient_id']) ? User::findOrFail($datos['patient_id']) : $request->user(),
            professional: $request->user(),
            data: $datos,
            request: $request,
        );

        $borrador->update([
            'encounter_id' => $resultado->encounter->id,
            'finalized_at' => now(),
        ]);

        $this->audit('hce.draft.finalized', $request, $borrador, [
            'encounter_id' => $resultado->encounter->id,
            'versions' => $borrador->versions()->count(),
        ]);

        return response()->json([
            'data' => [
                'draft' => $this->present($borrador),
                'care' => $resultado->toArray(),
            ],
        ], 201);
    }

    /**
     * Reglas de forma, todas opcionales: un borrador puede estar a medias. El
     * contenido mínimo se exige al finalizar, no antes.
     *
     * @return array<string, mixed>
     */
    private function contentRules(): array
    {
        return [
            'professional_license' => ['sometimes', 'nullable', 'string', 'max:40'],
            'chief_complaint' => ['sometimes', 'nullable', 'string', 'max:500'],
            'present_illness' => ['sometimes', 'nullable', 'string'],
            'history' => ['sometimes', 'nullable', 'string'],
            'physical_exam' => ['sometimes', 'nullable', 'string'],
            'diagnoses' => ['sometimes', 'nullable', 'array'],
            'diagnoses.*.code' => ['required', 'string', 'max:10'],
            'diagnoses.*.description' => ['required', 'string', 'max:250'],
            'diagnoses.*.primary' => ['sometimes', 'boolean'],
            'treatment_plan' => ['sometimes', 'nullable', 'string'],
            'prescriptions' => ['sometimes', 'nullable', 'array'],
            'prescriptions.*.active_ingredient' => ['required', 'string', 'max:120'],
            'prescriptions.*.dose' => ['required', 'string', 'max:60'],
            'prescriptions.*.frequency' => ['required', 'string', 'max:60'],
            'prescriptions.*.duration_days' => ['required', 'integer', 'between:1,365'],
            'prescriptions.*.notes' => ['sometimes', 'nullable', 'string', 'max:250'],
            'triage' => ['sometimes', 'nullable', 'string', 'in:I,II,III,IV,V'],
            'service' => ['sometimes', 'nullable', 'string', 'max:120'],
            'consent' => ['sometimes', 'nullable', 'boolean'],
            'channel' => ['sometimes', 'nullable', 'string', 'max:60'],
            'program' => ['sometimes', 'nullable', 'string', 'max:120'],
            'follow_up_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /** Sólo el autor ve sus borradores: para cualquier otro, no existen. */
    private function find(Request $request, int $id): ClinicalDraft
    {
        return ClinicalDraft::query()
            ->where('author_id', $request->user()->id)
            ->findOrFail($id);
    }

    private function editable(Request $request, int $id): ClinicalDraft
    {
        $borrador = $this->find($request, $id);

        abort_if($borrador->isFinalized(), 409, 'El borrador ya se registró en la historia clínica y no se puede modificar.');

        return $borrador;
    }

    private function persist(ClinicalDraft $borrador, EncounterDraft $originador): void
    {
        $contenido = $originador->content();

        $borrador->update([
            'content' => $contenido,
            'patient_id' => $contenido['patient_id'] ?? null,
            'encounter_type' => $contenido['encounter_type'] ?? $borrador->encounter_type,
        ]);
    }

    private function present(ClinicalDraft $borrador): array
    {
        $historia = new DraftHistory($borrador);

        return [
            'id' => $borrador->id,
            'encounter_type' => $borrador->encounter_type,
            'patient_id' => $borrador->patient_id,
            'content' => $borrador->content,
            'finalized_at' => $borrador->finalized_at?->toIso8601String(),
            'encounter_id' => $borrador->encounter_id,
            'current_version' => $historia->currentNumber(),
            'can_undo' => ! $borrador->isFinalized() && $historia->canUndo(),
            'can_redo' => ! $borrador->isFinalized() && $historia->canRedo(),
            'versions' => $historia->versions(),
        ];
    }

    /** @param  array<string, mixed>  $metadata */
    private function audit(string $action, Request $request, ClinicalDraft $borrador, array $metadata = []): void
    {
        AuditLogger::getInstance()->record(
            action: $action,
            actorId: $request->user()->id,
            subjectType: ClinicalDraft::class,
            subjectId: $borrador->id,
            metadata: [
                'patient_id' => $borrador->patient_id,
                'version' => (new DraftHistory($borrador))->currentNumber(),
                ...$metadata,
            ],
            request: $request,
        );
    }
}
