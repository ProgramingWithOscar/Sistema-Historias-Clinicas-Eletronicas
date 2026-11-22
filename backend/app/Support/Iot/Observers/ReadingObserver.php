<?php

namespace App\Support\Iot\Observers;

use App\Models\DeviceReading;
use SplObserver;
use SplSubject;

/**
 * OBSERVER del patrón Observer (GoF), especializado en lecturas.
 *
 * Implementa `update()` una sola vez: comprueba que el aviso venga del canal de
 * lecturas, toma la lectura del sujeto (modelo pull) y se la pasa a
 * `onReading()`, que es lo único que escribe cada observador concreto.
 */
abstract class ReadingObserver implements SplObserver
{
    /** Nombre legible, para mostrar a quién se avisó. */
    abstract public function name(): string;

    abstract protected function onReading(DeviceReading $reading, ReadingFeed $feed): void;

    public function update(SplSubject $subject): void
    {
        if (! $subject instanceof ReadingFeed || $subject->reading() === null) {
            return;
        }

        $this->onReading($subject->reading(), $subject);
    }
}
