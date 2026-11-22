<?php

namespace App\Support\Alerts\Colleagues;

use App\Models\DeviceReading;
use App\Support\Iot\Readings\ReadingSeverity;

/**
 * CONCRETE COLLEAGUE: vigila las lecturas de los dispositivos.
 *
 * Sabe una sola cosa —si una lectura es crítica— y la severidad ya la calculó
 * el producto del Factory Method, así que ni siquiera la recalcula. No sabe a
 * quién avisar, ni qué medicamentos toma el paciente, ni que existe un
 * expediente que marcar: eso lo resuelve el mediador.
 */
final class VitalSignsMonitor extends AlertColleague
{
    public function observe(DeviceReading $reading): void
    {
        if ($reading->patient_id === null || $reading->severity !== ReadingSeverity::Critical) {
            return;
        }

        $this->mediator->notify($this, 'reading.critical', ['reading' => $reading]);
    }
}
