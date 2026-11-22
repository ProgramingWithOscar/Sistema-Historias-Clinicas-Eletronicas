<?php

namespace App\Support\Iot;

use App\Models\DeviceReading;
use App\Models\User;
use App\Support\Iot\Interpretation\InterpretationResolver;
use App\Support\Iot\Observers\ReadingFeed;
use App\Support\Iot\Readings\ClinicalReading;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * CREADOR del patrón Factory Method (GoF).
 *
 * Define el algoritmo completo de ingesta —validar, crear la lectura,
 * persistirla y auditarla— pero *no decide qué lectura concreta se crea*: esa
 * decisión se delega en el método fábrica `makeReading()`, que cada subclase
 * implementa para su dispositivo.
 *
 * El tipo de dispositivo sólo se conoce en tiempo de ejecución (llega en el
 * payload del equipo), así que la creación no puede resolverse con un `new`
 * fijo. Añadir un termómetro o una báscula es escribir una subclase nueva y
 * registrarla en el resolver: ni el controlador ni esta clase se modifican
 * (principio abierto/cerrado).
 */
abstract class DeviceReadingFactory
{
    /**
     * EL MÉTODO FÁBRICA.
     *
     * Es abstracto a propósito: la superclase sabe *que* necesita una lectura,
     * pero no *cuál*. Cada subclase traduce el payload crudo de su dispositivo
     * al producto que le corresponde.
     *
     * @param  array<string, mixed>  $payload
     */
    abstract protected function makeReading(array $payload): ClinicalReading;

    /** Identificador del dispositivo tal como llega en la petición. */
    abstract public function deviceType(): string;

    /**
     * Reglas de validación del payload crudo, propias de cada dispositivo.
     *
     * @return array<string, mixed>
     */
    abstract public function payloadRules(): array;

    /**
     * Plantilla del flujo de ingesta: es idéntico para todos los dispositivos y
     * por eso se declara `final`. Lo único que varía —el producto— ya se aisló
     * en `makeReading()`.
     *
     * @param  array<string, mixed>  $payload
     */
    final public function ingest(array $payload, ?int $patientId = null, ?Request $request = null): DeviceReading
    {
        $this->validate($payload);

        $reading = $this->makeReading($payload);   // ← delegación a la subclase

        // STRATEGY (semana 15): el criterio con que se juzga la lectura depende
        // del paciente —gestante, adulto mayor, adolescente—. La fábrica no lo
        // decide: pide la estrategia y se la entrega al producto.
        $criterio = app(InterpretationResolver::class)->for($patientId ? User::find($patientId) : null);

        $record = DeviceReading::create([
            'device_type' => $this->deviceType(),
            'loinc_code' => $reading->loincCode(),
            'display' => $reading->display(),
            'value' => $reading->value(),
            'unit' => $reading->unit(),
            'severity' => $reading->interpretWith($criterio),
            'interpretation' => $criterio->key(),
            'components' => $reading->components(),
            'patient_id' => $patientId,
            'measured_at' => $payload['measured_at'] ?? now(),
        ]);

        // OBSERVER (semana 14): la fábrica ya no llama a la auditoría ni a las
        // alertas. Publica la lectura en el canal y cada interesado suscrito
        // —auditoría, alertas, tendencias— reacciona por su cuenta.
        app(ReadingFeed::class)->publish($record, $request);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    private function validate(array $payload): void
    {
        validator($payload, $this->payloadRules())->validate();
    }
}
