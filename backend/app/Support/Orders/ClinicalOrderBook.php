<?php

namespace App\Support\Orders;

use App\Jobs\ExecuteClinicalOrder;
use App\Models\ClinicalOrder;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * INVOKER del patrón Command (GoF).
 *
 * El libro de órdenes. Recibe comandos, decide CUÁNDO ejecutarlos (ya o más
 * tarde, por la cola), lleva el historial y permite deshacerlos. No sabe qué
 * hace cada comando: sólo llama a `execute()` y a `undo()`.
 *
 * Reglas propias del invocador, que ningún comando tiene que repetir:
 *
 * - Una orden se puede **anular** durante `UNDO_WINDOW_HOURS` horas. Pasado ese
 *   plazo, revertirla ya no es «anular un error», es una decisión clínica
 *   nueva que debe ordenarse como tal.
 * - Una orden **programada** que aún no se ejecutó se cancela sin deshacer
 *   nada: todavía no pasó.
 * - Una orden que falla al ejecutarse queda como `failed` con el error, y no
 *   tumba al resto.
 */
final class ClinicalOrderBook
{
    public const UNDO_WINDOW_HOURS = 24;

    public function __construct(
        private readonly CommandRegistry $registry,
    ) {}

    /**
     * Registra una orden y la ejecuta ahora o la deja programada.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submit(string $type, User $patient, User $orderer, array $payload, ?Carbon $executeAt = null): ClinicalOrder
    {
        // Construir el comando antes de guardar: si el tipo no existe, falla aquí.
        $this->registry->make($type, $patient, $orderer, $payload);

        $order = ClinicalOrder::create([
            'patient_id' => $patient->id,
            'ordered_by' => $orderer->id,
            'type' => $type,
            'payload' => $payload,
            'status' => ClinicalOrder::SCHEDULED,
            'execute_at' => $executeAt,
        ]);

        if ($executeAt !== null && $executeAt->isFuture()) {
            // El comando viaja como DATOS (el id de la orden) por la cola de
            // Redis, y el contenedor `queue` lo ejecuta cuando toca.
            ExecuteClinicalOrder::dispatch($order->id)->delay($executeAt);
            $this->audit('hce.order.scheduled', $order, $orderer);

            return $order;
        }

        return $this->run($order);
    }

    /** Ejecuta una orden programada. La llama el job de la cola o `submit()`. */
    public function run(ClinicalOrder $order): ClinicalOrder
    {
        if ($order->status !== ClinicalOrder::SCHEDULED) {
            return $order;   // ya se ejecutó o se canceló: la cola puede repetir
        }

        try {
            $resultado = $this->registry->fromOrder($order)->execute();

            $order->update([
                'status' => ClinicalOrder::EXECUTED,
                'executed_at' => Carbon::now(),
                'result' => $resultado,
            ]);

            $this->audit('hce.order.executed', $order, $order->orderer);
        } catch (Throwable $e) {
            $order->update(['status' => ClinicalOrder::FAILED, 'error' => mb_substr($e->getMessage(), 0, 250)]);
            $this->audit('hce.order.failed', $order, $order->orderer, ['error' => $e->getMessage()]);
        }

        return $order;
    }

    /**
     * Anula una orden: la deshace si ya se ejecutó, o la cancela si sigue
     * programada.
     *
     * @throws OrderCannotBeUndoneException
     */
    public function undo(ClinicalOrder $order, User $by, string $reason): ClinicalOrder
    {
        if ($order->status === ClinicalOrder::SCHEDULED) {
            $order->update([
                'status' => ClinicalOrder::CANCELLED,
                'undone_at' => Carbon::now(),
                'undone_by' => $by->id,
                'undo_reason' => $reason,
            ]);
            $this->audit('hce.order.cancelled', $order, $by, ['reason' => $reason]);

            return $order;
        }

        if ($order->status !== ClinicalOrder::EXECUTED) {
            throw new OrderCannotBeUndoneException('Sólo se anula una orden ejecutada o programada.');
        }

        if (! $this->withinWindow($order)) {
            throw new OrderCannotBeUndoneException(sprintf(
                'Pasaron más de %d horas desde la orden: revertirla es una decisión clínica nueva, no una anulación.',
                self::UNDO_WINDOW_HOURS,
            ));
        }

        $this->registry->fromOrder($order)->undo($order->result ?? [], $reason);

        $order->update([
            'status' => ClinicalOrder::UNDONE,
            'undone_at' => Carbon::now(),
            'undone_by' => $by->id,
            'undo_reason' => $reason,
        ]);

        $this->audit('hce.order.undone', $order, $by, ['reason' => $reason]);

        return $order;
    }

    public function canUndo(ClinicalOrder $order): bool
    {
        return $order->status === ClinicalOrder::SCHEDULED
            || ($order->status === ClinicalOrder::EXECUTED && $this->withinWindow($order));
    }

    public function describe(ClinicalOrder $order): string
    {
        return $this->registry->fromOrder($order)->describe();
    }

    private function withinWindow(ClinicalOrder $order): bool
    {
        return $order->executed_at !== null
            && $order->executed_at->greaterThan(Carbon::now()->subHours(self::UNDO_WINDOW_HOURS));
    }

    /** @param  array<string, mixed>  $extra */
    private function audit(string $action, ClinicalOrder $order, ?User $actor, array $extra = []): void
    {
        AuditLogger::getInstance()->record(
            action: $action,
            actorId: $actor?->id,
            subjectType: ClinicalOrder::class,
            subjectId: $order->id,
            metadata: ['type' => $order->type, 'patient_id' => $order->patient_id, ...$extra],
        );
    }
}
