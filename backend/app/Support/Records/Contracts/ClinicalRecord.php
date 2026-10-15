<?php

namespace App\Support\Records\Contracts;

/**
 * SUBJECT del patrón Proxy (GoF).
 *
 * Es la interfaz que comparten la historia clínica real y el proxy que la
 * protege. Gracias a ella, quien consulta el expediente no sabe —ni necesita
 * saber— si está hablando con el registro verdadero o con un intermediario que
 * decide qué puede ver.
 *
 * Cada método es una **operación de lectura con un nivel de sensibilidad
 * distinto**, y eso es lo que permite al proxy aplicar el principio de mínimo
 * necesario: identificar a un paciente no es lo mismo que leer su diagnóstico,
 * y un auxiliar administrativo necesita lo primero pero no lo segundo.
 */
interface ClinicalRecord
{
    /** Identificación del paciente: quién es, sin nada clínico. */
    public function patient(): array;

    /** Conteos y fechas: cuántas atenciones hubo y cuándo. */
    public function summary(): array;

    /** Notas de atención completas: motivo, diagnósticos, plan. */
    public function encounters(): array;

    /** Signos vitales medidos por los dispositivos. */
    public function vitals(): array;

    /**
     * Documento de intercambio para enviar a otra institución.
     *
     * @param  list<string>  $seals
     */
    public function export(string $standard, array $seals = []): array;
}
