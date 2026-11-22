<?php

namespace App\Support\Orders;

/**
 * COMMAND del patrón Command (GoF).
 *
 * Una decisión clínica convertida en objeto: «iniciar este protocolo»,
 * «suspender este tratamiento», «pedirle a enfermería que tome una muestra».
 * Al ser un objeto se puede guardar, ejecutar más tarde, encolar, registrar y
 * —lo más importante— **deshacer**.
 *
 * El comando no hace el trabajo: se lo pide a su RECEPTOR (el tratamiento, el
 * equipo de enfermería). Lo que sí sabe es cómo pedirlo y cómo revertirlo.
 */
interface ClinicalCommand
{
    /** Identificador del tipo, el que se guarda en la base de datos. */
    public static function type(): string;

    /** Etiqueta legible del tipo de orden. */
    public static function label(): string;

    /**
     * Reglas de los parámetros de la orden.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /** Descripción de ESTA orden concreta, con sus parámetros. */
    public function describe(): string;

    /**
     * Ejecuta la orden sobre su receptor.
     *
     * @return array<string, mixed> lo necesario para deshacerla después
     */
    public function execute(): array;

    /**
     * Revierte la orden a partir de lo que devolvió `execute()`.
     *
     * @param  array<string, mixed>  $result
     */
    public function undo(array $result, string $reason): void;
}
