<?php

namespace App\Support\Records;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditOutcome;
use App\Support\Records\Contracts\ClinicalRecord;
use App\Support\Records\Exceptions\AccessDeniedException;
use Illuminate\Http\Request;

/**
 * PROXY DE PROTECCIÓN del patrón Proxy (GoF).
 *
 * Se interpone entre quien pide la historia clínica y la historia misma.
 * Implementa la misma interfaz que el registro real, así que el cliente no
 * nota la diferencia — y ésa es justamente la idea: no hay forma de «saltarse»
 * el proxy pidiendo otra cosa, porque el proxy es lo único que se entrega.
 *
 * Hace tres cosas que el registro real no debería hacer:
 *
 * 1. **Decide** si el rol puede ver cada parte del expediente (mínimo
 *    necesario, Ley 1581 de 2012 e ISO 27799).
 * 2. **Audita** todo acceso, incluidos los negados. Un auditor investigando una
 *    filtración necesita saber qué intentó alguien, no sólo qué consiguió.
 * 3. **Difiere la creación** del registro real: si el acceso se niega, el
 *    expediente nunca llega a construirse ni a consultarse en la base de datos.
 *
 * Esa tercera es la diferencia práctica con un Decorator, que se le parece
 * mucho estructuralmente: el decorador recibe el objeto ya construido y le
 * añade algo; el proxy gobierna si el objeto llega a existir.
 */
final class ProtectedClinicalRecord implements ClinicalRecord
{
    private ?ClinicalRecord $real = null;

    public function __construct(
        private readonly User $patient,
        private readonly User $requester,
        private readonly ?Request $request = null,
    ) {}

    /** Identificación: la necesita cualquier rol para hacer su trabajo. */
    public function patient(): array
    {
        $datos = $this->subject()->patient();

        // El personal administrativo no tiene por qué conocer las alergias.
        if (! $this->requester->role->canReadVitals()) {
            unset($datos['allergies']);
        }

        $this->audit('patient', AuditOutcome::Success);

        return $datos;
    }

    /** Conteos y fechas: tampoco revelan contenido clínico. */
    public function summary(): array
    {
        $resumen = $this->subject()->summary();
        $this->audit('summary', AuditOutcome::Success);

        return $resumen;
    }

    public function encounters(): array
    {
        $this->authorize(
            $this->requester->role->canReadClinicalNotes(),
            'encounters',
            'Las notas de atención sólo las consulta el profesional tratante.',
        );

        $notas = $this->subject()->encounters();
        $this->audit('encounters', AuditOutcome::Success, ['count' => count($notas)]);

        return $notas;
    }

    public function vitals(): array
    {
        $this->authorize(
            $this->requester->role->canReadVitals(),
            'vitals',
            'Los signos vitales no forman parte del acceso administrativo.',
        );

        $lecturas = $this->subject()->vitals();
        $this->audit('vitals', AuditOutcome::Success, ['count' => count($lecturas)]);

        return $lecturas;
    }

    public function export(string $standard, array $seals = []): array
    {
        $this->authorize(
            $this->requester->role->canExport(),
            'export',
            'Sacar la historia clínica de la institución requiere ser el profesional tratante.',
        );

        $documento = $this->subject()->export($standard, $seals);
        $this->audit('export', AuditOutcome::Success, ['standard' => $standard, 'seals' => $seals]);

        return $documento;
    }

    /** Qué puede ver este solicitante, para que la interfaz no ofrezca lo vedado. */
    public function permissions(): array
    {
        $rol = $this->requester->role;

        return [
            'role' => $rol->value,
            'role_label' => $rol->label(),
            'scope' => $rol->scope(),
            'can' => [
                'patient' => true,
                'summary' => true,
                'vitals' => $rol->canReadVitals(),
                'encounters' => $rol->canReadClinicalNotes(),
                'export' => $rol->canExport(),
            ],
        ];
    }

    /**
     * Carga diferida del registro real.
     *
     * Si todas las operaciones se niegan, la base de datos no se toca ni una
     * vez: el expediente no llega a existir.
     */
    private function subject(): ClinicalRecord
    {
        return $this->real ??= new RealClinicalRecord($this->patient);
    }

    /**
     * @throws AccessDeniedException
     */
    private function authorize(bool $permitido, string $operation, string $motivo): void
    {
        if ($permitido) {
            return;
        }

        // El intento denegado se traza ANTES de abortar: es el registro que
        // busca un auditor cuando investiga quién quiso ver qué.
        $this->audit($operation, AuditOutcome::Denied, ['reason' => $motivo]);

        throw new AccessDeniedException($this->requester->role, $operation, $motivo);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(string $operation, AuditOutcome $outcome, array $metadata = []): void
    {
        AuditLogger::getInstance()->record(
            action: "hce.record.{$operation}",
            outcome: $outcome,
            actorId: $this->requester->id,
            subjectType: User::class,
            subjectId: $this->patient->id,
            metadata: [
                'role' => $this->requester->role->value,
                ...$metadata,
            ],
            request: $this->request,
        );
    }
}
