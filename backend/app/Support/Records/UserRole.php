<?php

namespace App\Support\Records;

/**
 * Rol asistencial de quien consulta una historia clínica.
 *
 * Determina el **mínimo necesario**: el principio, exigido por la Ley 1581 de
 * 2012 y la ISO 27799, de que cada quien acceda únicamente a la información que
 * su función requiere. Un auxiliar administrativo necesita saber que hubo una
 * atención y cuándo; no necesita leer el diagnóstico.
 */
enum UserRole: string
{
    /** Profesional tratante: acceso completo al expediente. */
    case Medico = 'medico';

    /** Personal de enfermería: signos vitales y plan de manejo. */
    case Enfermero = 'enfermero';

    /** Personal administrativo: identificación y fechas, sin contenido clínico. */
    case Administrativo = 'administrativo';

    public function label(): string
    {
        return match ($this) {
            self::Medico => 'Médico',
            self::Enfermero => 'Enfermero',
            self::Administrativo => 'Administrativo',
        };
    }

    /** ¿Puede leer diagnósticos y notas completas? */
    public function canReadClinicalNotes(): bool
    {
        return $this === self::Medico;
    }

    /** ¿Puede ver los signos vitales y el plan de manejo? */
    public function canReadVitals(): bool
    {
        return $this !== self::Administrativo;
    }

    /** ¿Puede sacar la historia fuera de la institución? */
    public function canExport(): bool
    {
        return $this === self::Medico;
    }

    /** Qué ve este rol, en una frase, para mostrarlo en la interfaz. */
    public function scope(): string
    {
        return match ($this) {
            self::Medico => 'Expediente completo',
            self::Enfermero => 'Signos vitales y plan de manejo, sin diagnósticos',
            self::Administrativo => 'Identificación y fechas de atención, sin contenido clínico',
        };
    }
}
