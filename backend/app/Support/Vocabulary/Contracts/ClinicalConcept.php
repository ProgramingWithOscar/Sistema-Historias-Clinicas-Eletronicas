<?php

namespace App\Support\Vocabulary\Contracts;

/**
 * FLYWEIGHT del patrón Flyweight (GoF).
 *
 * Un concepto de un vocabulario clínico controlado: un código CIE-10, un código
 * LOINC. Todo lo que guarda es **estado intrínseco**, es decir, lo que vale
 * igual para cualquiera que lo use: el código, su descripción oficial y el
 * capítulo o categoría al que pertenece.
 *
 * Lo que cambia de un uso a otro —si el diagnóstico es principal o secundario,
 * de qué paciente, en qué consulta— es **estado extrínseco** y no vive aquí: se
 * queda en el objeto que referencia al concepto.
 *
 * Por eso el flyweight es inmutable y compartido: existe una sola instancia de
 * `I10` en todo el proceso, y la referencian todos los diagnósticos que la
 * usen. Eso ahorra memoria, pero sobre todo hace el vocabulario **canónico**:
 * como nadie tiene su propia copia, nadie puede tener su propia versión de qué
 * significa I10.
 */
interface ClinicalConcept
{
    /** Código en su vocabulario: `I10`, `85354-9`. */
    public function code(): string;

    /** Descripción oficial. Es la única válida, no la que alguien escriba. */
    public function display(): string;

    /** Vocabulario al que pertenece: `CIE-10`, `LOINC`. */
    public function system(): string;

    /** ¿El código existe en el catálogo oficial, o se registró sobre la marcha? */
    public function isCatalogued(): bool;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
