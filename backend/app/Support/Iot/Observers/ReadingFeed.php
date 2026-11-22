<?php

namespace App\Support\Iot\Observers;

use App\Models\DeviceReading;
use Illuminate\Http\Request;
use SplObjectStorage;
use SplObserver;
use SplSubject;

/**
 * SUBJECT del patrón Observer (GoF).
 *
 * El canal por el que entra cada lectura de un dispositivo. Mantiene la lista
 * de interesados y, cuando llega una lectura, les avisa a todos. No sabe qué
 * hace cada uno con ella: auditarla, alertar, calcular una tendencia… Eso es
 * asunto de cada observador.
 *
 * Usa las interfaces nativas de PHP `SplSubject` y `SplObserver`, que son
 * exactamente las del libro: `attach`, `detach`, `notify` y `update`.
 *
 * Modelo **pull**: `notify()` no empuja la lectura como argumento; cada
 * observador la pide al sujeto (`reading()`) con lo que necesite. Así la firma
 * de `update()` no cambia aunque el sujeto crezca.
 */
final class ReadingFeed implements SplSubject
{
    /** @var SplObjectStorage<SplObserver, null> */
    private SplObjectStorage $observers;

    private ?DeviceReading $reading = null;

    private ?Request $request = null;

    /** @var list<string> */
    private array $lastNotified = [];

    public function __construct()
    {
        $this->observers = new SplObjectStorage;
    }

    public function attach(SplObserver $observer): void
    {
        $this->observers->attach($observer);
    }

    public function detach(SplObserver $observer): void
    {
        $this->observers->detach($observer);
    }

    public function notify(): void
    {
        $this->lastNotified = [];

        foreach ($this->observers as $observer) {
            $observer->update($this);
            $this->lastNotified[] = $observer instanceof ReadingObserver ? $observer->name() : $observer::class;
        }
    }

    /**
     * Publica una lectura: cambia el estado del sujeto y avisa a todos.
     */
    public function publish(DeviceReading $reading, ?Request $request = null): void
    {
        $this->reading = $reading;
        $this->request = $request;

        $this->notify();
    }

    public function reading(): ?DeviceReading
    {
        return $this->reading;
    }

    public function request(): ?Request
    {
        return $this->request;
    }

    /** @return list<string> Nombres de los observadores avisados en la última publicación. */
    public function lastNotified(): array
    {
        return $this->lastNotified;
    }

    /** @return list<string> */
    public function subscribers(): array
    {
        $nombres = [];

        foreach ($this->observers as $observer) {
            $nombres[] = $observer instanceof ReadingObserver ? $observer->name() : $observer::class;
        }

        return $nombres;
    }

    public function count(): int
    {
        return $this->observers->count();
    }
}
