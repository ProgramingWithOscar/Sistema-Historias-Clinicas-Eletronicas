<?php

namespace App\Support\Iot\Observers;

use App\Models\DeviceReading;
use App\Models\VitalTrend;

/**
 * CONCRETE OBSERVER: calcula la tendencia de cada signo vital del paciente.
 *
 * Una lectura aislada dice poco: 150 mg/dL puede ser un mal día o el tercer
 * valor seguido en subida. Este observador mira las últimas lecturas del mismo
 * código LOINC y guarda si van en **subida**, **bajada** o están **estables**.
 *
 * Es un interesado que no existía antes de esta semana, y para añadirlo no hubo
 * que tocar ni la fábrica ni el controlador: sólo suscribirlo al canal.
 */
final class VitalTrendObserver extends ReadingObserver
{
    /** Cuántas lecturas se miran para decidir la tendencia. */
    public const WINDOW = 3;

    /** Variación relativa mínima entre la primera y la última para no ser «estable». */
    public const THRESHOLD = 0.05;

    public function name(): string
    {
        return 'Tendencias';
    }

    protected function onReading(DeviceReading $reading, ReadingFeed $feed): void
    {
        if ($reading->patient_id === null) {
            return;
        }

        $valores = DeviceReading::query()
            ->where('patient_id', $reading->patient_id)
            ->where('loinc_code', $reading->loinc_code)
            ->latest('measured_at')
            ->latest('id')
            ->limit(self::WINDOW)
            ->pluck('value')
            ->reverse()
            ->values()
            ->map(fn ($v) => (float) $v)
            ->all();

        VitalTrend::updateOrCreate(
            ['patient_id' => $reading->patient_id, 'loinc_code' => $reading->loinc_code],
            [
                'display' => $reading->display,
                'unit' => $reading->unit,
                'direction' => self::direction($valores),
                'values' => $valores,
                'last_reading_id' => $reading->id,
            ],
        );
    }

    /**
     * Subida si TODOS los pasos suben y el cambio total supera el umbral;
     * bajada, al revés; estable en cualquier otro caso.
     *
     * @param  list<float>  $valores  en orden cronológico
     */
    public static function direction(array $valores): string
    {
        if (count($valores) < 2) {
            return 'insufficient';
        }

        $primero = $valores[0];
        $ultimo = $valores[array_key_last($valores)];
        $cambio = $primero == 0.0 ? 0.0 : ($ultimo - $primero) / abs($primero);

        $sube = $baja = true;

        for ($i = 1; $i < count($valores); $i++) {
            $sube = $sube && $valores[$i] > $valores[$i - 1];
            $baja = $baja && $valores[$i] < $valores[$i - 1];
        }

        return match (true) {
            $sube && $cambio >= self::THRESHOLD => 'rising',
            $baja && -$cambio >= self::THRESHOLD => 'falling',
            default => 'stable',
        };
    }
}
