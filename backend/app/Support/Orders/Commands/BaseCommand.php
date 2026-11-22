<?php

namespace App\Support\Orders\Commands;

use App\Models\User;
use App\Support\Orders\ClinicalCommand;

/**
 * Lo común a todos los comandos: a quién va dirigida la orden, quién la dio y
 * con qué parámetros. Es exactamente lo que se guarda en `clinical_orders`, y
 * por eso cualquier comando se puede reconstruir desde la base de datos.
 */
abstract class BaseCommand implements ClinicalCommand
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        protected readonly User $patient,
        protected readonly User $orderer,
        protected readonly array $payload,
    ) {}
}
