<?php

namespace App\Jobs;

use App\Models\ClinicalOrder;
use App\Support\Orders\ClinicalOrderBook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ejecuta una orden clínica programada desde la cola (patrón Command).
 *
 * Por la cola sólo viaja el id de la orden: el comando se reconstruye a partir
 * de lo guardado. Si la orden se canceló mientras esperaba, el invocador no la
 * ejecuta.
 */
class ExecuteClinicalOrder implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $orderId,
    ) {}

    public function handle(ClinicalOrderBook $book): void
    {
        $order = ClinicalOrder::find($this->orderId);

        if ($order !== null) {
            $book->run($order);
        }
    }
}
