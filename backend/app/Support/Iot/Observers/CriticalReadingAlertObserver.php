<?php

namespace App\Support\Iot\Observers;

use App\Models\DeviceReading;
use App\Support\Alerts\CareCoordinationMediator;

/**
 * CONCRETE OBSERVER: el puente hacia el mediador de alertas (semana 13).
 *
 * No decide nada: entrega la lectura al monitor de signos vitales, y a partir
 * de ahí el mediador aplica sus reglas. Es donde se ve la diferencia entre los
 * dos patrones: el Observer **difunde** («llegó una lectura»), el Mediator
 * **coordina** («si es crítica y toma glibenclamida, avisa también al médico»).
 */
final class CriticalReadingAlertObserver extends ReadingObserver
{
    public function __construct(
        private readonly CareCoordinationMediator $alerts,
    ) {}

    public function name(): string
    {
        return 'Alertas clínicas';
    }

    protected function onReading(DeviceReading $reading, ReadingFeed $feed): void
    {
        $this->alerts->vitalSigns()->observe($reading);
    }
}
