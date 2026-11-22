<?php

namespace App\Support\Alerts\Colleagues;

use App\Support\Alerts\Contracts\ClinicalAlertMediator;

/**
 * COLLEAGUE del patrón Mediator (GoF).
 *
 * Cada colega conoce al mediador y a NADIE MÁS. Ésa es toda la regla: si un
 * colega necesita que otro haga algo, se lo dice al mediador. Así se puede
 * añadir, quitar o cambiar un colega sin tocar a los demás.
 */
abstract class AlertColleague
{
    public function __construct(
        protected readonly ClinicalAlertMediator $mediator,
    ) {}
}
