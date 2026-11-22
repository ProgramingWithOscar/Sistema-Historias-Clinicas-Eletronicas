<?php

namespace App\Support\Iot\Observers;

use App\Models\DeviceReading;
use App\Support\Audit\AuditLogger;

/**
 * CONCRETE OBSERVER: deja la lectura en la auditoría.
 *
 * Antes esta llamada estaba escrita dentro de la fábrica. Ahora la fábrica sólo
 * publica, y auditar es un interesado más.
 */
final class ReadingAuditObserver extends ReadingObserver
{
    public function name(): string
    {
        return 'Auditoría';
    }

    protected function onReading(DeviceReading $reading, ReadingFeed $feed): void
    {
        AuditLogger::getInstance()->record(
            action: 'iot.reading.ingested',
            subjectType: DeviceReading::class,
            subjectId: $reading->id,
            metadata: [
                'device_type' => $reading->device_type,
                'loinc_code' => $reading->loinc_code,
                'severity' => $reading->severity->value,
            ],
            request: $feed->request(),
        );
    }
}
