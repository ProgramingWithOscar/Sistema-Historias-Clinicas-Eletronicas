<?php

namespace App\Support\Reports;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Records\UserRole;
use Illuminate\Support\Carbon;

/**
 * ABSTRACT CLASS del patrón Template Method (GoF).
 *
 * `generate()` es el MÉTODO PLANTILLA: fija los pasos de cualquier reporte
 * institucional y su orden, y es `final` para que ningún reporte se salte uno.
 *
 *   1. autorizar        → ¿puede este rol ver el reporte?
 *   2. reunir los datos  → PASO ABSTRACTO: cada reporte consulta lo suyo
 *   3. anonimizar        → GANCHO: sólo si el reporte lo pide para este rol
 *   4. resumir           → GANCHO: por defecto, el total de filas
 *   5. auditar           → siempre, con la misma acción
 *
 * Hay dos tipos de pasos variables, y la diferencia es la que enseña el patrón:
 *
 * - **Operaciones abstractas** (`collect`, `columns`, `title`): la subclase
 *   DEBE implementarlas.
 * - **Ganchos** (`allowedRoles`, `requiresAnonymization`, `summarize`): tienen
 *   un comportamiento por defecto y la subclase PUEDE redefinirlos.
 *
 * Antecedentes en el proyecto: `DeviceReadingFactory::ingest()` (semana 4) y
 * `EncounterDirector::construct()` (semana 6) ya eran métodos plantilla `final`.
 */
abstract class ClinicalReport
{
    // ── El método plantilla ─────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    final public function generate(User $requester, array $filters = []): array
    {
        $this->authorize($requester);                                   // 1

        $filas = $this->collect($filters);                              // 2

        $anonimizado = $this->requiresAnonymization($requester);        // 3
        if ($anonimizado) {
            $filas = $this->anonymize($filas);
        }

        $resumen = $this->summarize($filas);                            // 4

        AuditLogger::getInstance()->record(                             // 5
            action: 'hce.report.generated',
            actorId: $requester->id,
            metadata: [
                'report' => $this->key(),
                'rows' => count($filas),
                'anonymized' => $anonimizado,
                'filters' => $filters,
            ],
        );

        return [
            'key' => $this->key(),
            'title' => $this->title(),
            'description' => $this->description(),
            'columns' => $this->columns(),
            'rows' => $filas,
            'summary' => $resumen,
            'anonymized' => $anonimizado,
            'filters' => $filters,
            'generated_at' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Otra operación concreta y `final`: el CSV se arma igual para todos.
     *
     * @param  array<string, mixed>  $report
     */
    final public static function toCsv(array $report): string
    {
        $salida = fopen('php://temp', 'r+');
        fputcsv($salida, array_values($report['columns']), escape: '\\');

        foreach ($report['rows'] as $fila) {
            fputcsv($salida, array_map(
                fn (string $columna) => is_array($fila[$columna] ?? null) ? json_encode($fila[$columna]) : ($fila[$columna] ?? ''),
                array_keys($report['columns']),
            ), escape: '\\');
        }

        rewind($salida);

        return (string) stream_get_contents($salida);
    }

    // ── Operaciones abstractas: la subclase DEBE implementarlas ──────────────

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** @return array<string, string> clave de la fila => encabezado */
    abstract public function columns(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    abstract protected function collect(array $filters): array;

    // ── Ganchos: la subclase PUEDE redefinirlos ──────────────────────────────

    /** @return list<UserRole> Por defecto, cualquier rol. */
    public function allowedRoles(): array
    {
        return UserRole::cases();
    }

    /** Por defecto, no se anonimiza. */
    protected function requiresAnonymization(User $requester): bool
    {
        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    protected function summarize(array $rows): array
    {
        return ['total' => count($rows)];
    }

    // ── Pasos comunes ────────────────────────────────────────────────────────

    private function authorize(User $requester): void
    {
        abort_unless(
            in_array($requester->role, $this->allowedRoles(), true),
            403,
            "El reporte «{$this->title()}» no está disponible para el rol {$requester->role?->label()}.",
        );
    }

    /**
     * Reemplaza la identidad por un seudónimo estable: el mismo paciente da el
     * mismo seudónimo en todo el reporte, pero no se puede revertir.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function anonymize(array $rows): array
    {
        return array_map(function (array $fila) {
            if (isset($fila['patient'])) {
                $fila['patient'] = 'PAC-'.substr(hash_hmac('sha256', (string) ($fila['patient_id'] ?? $fila['patient']), (string) config('app.key')), 0, 8);
            }

            unset($fila['patient_id']);

            return $fila;
        }, $rows);
    }
}
