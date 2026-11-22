<?php

namespace App\Support\Alerts\Contracts;

use App\Support\Alerts\Colleagues\AlertColleague;

/**
 * MEDIATOR del patrón Mediator (GoF).
 *
 * Es la única vía por la que los módulos de alertas se comunican entre sí. Un
 * colega no llama a otro colega: avisa al mediador de que algo ocurrió, y el
 * mediador decide quién más debe reaccionar y cómo.
 *
 * La interfaz es deliberadamente mínima —un solo método— porque lo que importa
 * no es la firma sino la dirección de las dependencias: todos los colegas
 * dependen de ESTO, y ninguno depende de otro colega.
 */
interface ClinicalAlertMediator
{
    /**
     * Un colega informa de un evento.
     *
     * @param  AlertColleague  $sender  quién lo informa, por si la reacción depende del emisor
     * @param  string  $event  qué ocurrió (reading.critical, interaction.severe, alert.acknowledged)
     * @param  array<string, mixed>  $data  los datos del evento
     */
    public function notify(AlertColleague $sender, string $event, array $data = []): void;
}
