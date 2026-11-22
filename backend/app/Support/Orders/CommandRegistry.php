<?php

namespace App\Support\Orders;

use App\Models\ClinicalOrder;
use App\Models\User;
use App\Support\Orders\Commands\NursingTaskCommand;
use App\Support\Orders\Commands\StartTreatmentCommand;
use App\Support\Orders\Commands\SuspendTreatmentCommand;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de comandos: convierte un tipo guardado en la base de datos en el
 * objeto comando correspondiente.
 *
 * Es lo que permite que un comando viaje como datos —a la base de datos, a la
 * cola de Redis— y vuelva a ser un objeto ejecutable al otro lado.
 */
final class CommandRegistry
{
    /** @var list<class-string<ClinicalCommand>> */
    private const COMMANDS = [
        StartTreatmentCommand::class,
        SuspendTreatmentCommand::class,
        NursingTaskCommand::class,
    ];

    /** @return class-string<ClinicalCommand> */
    public function classFor(string $type): string
    {
        foreach (self::COMMANDS as $clase) {
            if ($clase::type() === $type) {
                return $clase;
            }
        }

        throw ValidationException::withMessages(['type' => "El tipo de orden «{$type}» no existe."]);
    }

    /** @param  array<string, mixed>  $payload */
    public function make(string $type, User $patient, User $orderer, array $payload): ClinicalCommand
    {
        $clase = $this->classFor($type);

        return new $clase($patient, $orderer, $payload);
    }

    /** Reconstruye el comando de una orden guardada. */
    public function fromOrder(ClinicalOrder $order): ClinicalCommand
    {
        return $this->make($order->type, $order->patient, $order->orderer, $order->payload);
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_map(fn (string $c) => $c::type(), self::COMMANDS);
    }

    /** @return list<array{type: string, label: string}> */
    public function catalog(): array
    {
        return array_map(fn (string $c) => ['type' => $c::type(), 'label' => $c::label()], self::COMMANDS);
    }
}
