<?php

namespace App\Support\Treatments\Contracts;

use App\Support\Treatments\Visitors\TreatmentVisitor;

/**
 * COMPONENT del patrón Composite (GoF).
 *
 * Es la interfaz que comparten las hojas y las ramas del plan de tratamiento,
 * y lo que permite al cliente preguntar lo mismo a un medicamento suelto, a una
 * fase completa o al protocolo entero sin distinguir unos de otros.
 *
 * Ahí está el valor: un protocolo clínico es un árbol —fases que contienen
 * pasos, y fases que contienen otras fases— y las preguntas que importan son
 * agregadas. ¿Cuánto dura el tratamiento completo? ¿Qué medicamentos lleva en
 * total? Sin este contrato común, cada respuesta exigiría recorrer el árbol a
 * mano, comprobando en cada nivel si lo que se tiene delante es un paso o un
 * grupo.
 *
 * Nótese que aquí NO hay `add()` ni `remove()`. Es la variante **segura** del
 * patrón: gestionar hijos sólo tiene sentido en un compuesto, y declararlo aquí
 * obligaría a cada hoja a implementar métodos que no puede cumplir salvo
 * lanzando excepciones. Se pierde algo de transparencia —el cliente debe saber
 * que trata con un compuesto para añadirle hijos— y se gana que el sistema de
 * tipos impida el error.
 */
interface TreatmentComponent
{
    /** Texto con el que el nodo se presenta en la historia clínica. */
    public function label(): string;

    /** Tipo de nodo, para que la interfaz sepa cómo dibujarlo. */
    public function kind(): string;

    /**
     * Duración en días.
     *
     * Cada compuesto decide CÓMO agrega: una fase devuelve el máximo de sus
     * hijos —sus pasos corren en paralelo—, mientras que el protocolo suma las
     * fases, porque éstas se ejecutan una después de otra. Dos compuestos, dos
     * reglas de agregación, la misma interfaz.
     */
    public function durationDays(): int;

    /**
     * Principios activos de este nodo y de todo lo que contenga.
     *
     * Es la operación que justifica el patrón: el riesgo de interacción no está
     * en ningún paso aislado, sino en la unión de todos. Sólo preguntándole al
     * árbol completo aparece que el fármaco de la fase 1 y el de la fase 2 no
     * deben ir juntos.
     *
     * @return list<string>
     */
    public function medications(): array;

    /**
     * Prescripciones de este nodo y de todo lo que contenga, con su pauta
     * completa: principio activo, dosis, frecuencia y duración.
     *
     * Es la hermana de `medications()`: aquélla responde «qué fármacos hay»
     * para la verificación de interacciones; ésta responde «cómo se recetan»
     * para poder volcarlos en una nota de atención.
     *
     * @return list<array<string, mixed>>
     */
    public function prescriptions(): array;

    /** Número de pasos concretos (hojas) que cuelgan de este nodo. */
    public function stepCount(): int;

    /**
     * ELEMENT del patrón Visitor (semana 14): recibe al visitante y le dice
     * QUÉ es llamando al método que le corresponde (`visitMedication`,
     * `visitPhase`…). Es la mitad del doble despacho: la operación la elige el
     * visitante, la variante la elige el nodo.
     */
    public function accept(TreatmentVisitor $visitor): mixed;

    /**
     * Representación del nodo y su descendencia.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
