<?php

namespace App\Support\Vocabulary;

use App\Support\Vocabulary\Contracts\ClinicalConcept;

/**
 * FLYWEIGHT FACTORY del patrón Flyweight (GoF).
 *
 * Mantiene el pool de conceptos vivos y garantiza la regla que sostiene todo:
 * **pedir dos veces el mismo código devuelve exactamente el mismo objeto**, no
 * dos objetos iguales.
 *
 * El pool es estático porque la identidad debe ser única en todo el proceso: si
 * cada instancia del catálogo tuviera el suyo, dos partes del sistema podrían
 * acabar con dos `I10` distintos y se perdería justo lo que el patrón aporta.
 *
 * Que la fábrica cree el concepto la primera vez y lo guarde para las
 * siguientes es el comportamiento clásico del patrón, no un atajo: el pool se
 * llena bajo demanda.
 */
abstract class ConceptFactory
{
    /**
     * Pool compartido, indexado por clase de catálogo y código.
     *
     * @var array<class-string, array<string, ClinicalConcept>>
     */
    private static array $pool = [];

    /**
     * Catálogo oficial cargado del archivo, indexado por código.
     *
     * @var array<class-string, array<string, array<string, string>>>
     */
    private static array $catalogo = [];

    /** Ruta del archivo con el vocabulario oficial. */
    abstract protected function source(): string;

    /** Construye el concepto a partir de una fila del catálogo. */
    abstract protected function fromRow(array $row): ClinicalConcept;

    /**
     * Construye un concepto para un código que no está en el catálogo.
     *
     * No se rechaza: un vocabulario real nunca está completo, y bloquear la
     * atención por un código que falta sería peor. Se marca como no catalogado
     * para que la auditoría lo detecte, y se comparte igual.
     */
    abstract protected function fromUnknown(string $code, ?string $display): ClinicalConcept;

    /** Campos por los que busca el autocompletado. */
    abstract protected function searchableFields(): array;

    /**
     * EL MÉTODO DEL PATRÓN.
     *
     * Devuelve el concepto compartido. Si ya está en el pool lo entrega tal
     * cual; si no, lo crea una vez y lo guarda.
     *
     * Nótese que `$display` sólo se usa cuando el código NO está catalogado:
     * si lo está, manda la descripción oficial y se ignora lo que venga de
     * fuera. Ahí es donde el patrón vuelve canónico el vocabulario.
     */
    public function get(string $code, ?string $display = null): ClinicalConcept
    {
        $code = $this->normalize($code);
        $clase = static::class;

        if (isset(self::$pool[$clase][$code])) {
            return self::$pool[$clase][$code];
        }

        $fila = $this->catalog()[$code] ?? null;

        $concepto = $fila !== null
            ? $this->fromRow($fila)
            : $this->fromUnknown($code, $display);

        return self::$pool[$clase][$code] = $concepto;
    }

    /** ¿El código existe en el vocabulario oficial? */
    public function has(string $code): bool
    {
        return isset($this->catalog()[$this->normalize($code)]);
    }

    /**
     * Búsqueda para el autocompletado: por código o por texto.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $term, int $limit = 15): array
    {
        $aguja = $this->normalize($term);

        if ($aguja === '') {
            return [];
        }

        $encontrados = [];

        foreach ($this->catalog() as $code => $fila) {
            foreach ($this->searchableFields() as $campo) {
                if (str_contains($this->normalize($fila[$campo] ?? ''), $aguja)) {
                    $encontrados[] = $this->get($code)->toArray();
                    break;
                }
            }

            if (count($encontrados) >= $limit) {
                break;
            }
        }

        return $encontrados;
    }

    /**
     * Cuántos conceptos distintos hay vivos en el pool.
     *
     * Sirve para demostrar el ahorro: mil diagnósticos de hipertensión
     * comparten un solo objeto.
     */
    public static function pooled(): int
    {
        return array_sum(array_map('count', self::$pool));
    }

    /**
     * Desglose del pool por catálogo.
     *
     * @return array<string, int>
     */
    public static function poolBreakdown(): array
    {
        $resumen = [];

        foreach (self::$pool as $clase => $conceptos) {
            $resumen[class_basename($clase)] = count($conceptos);
        }

        return $resumen;
    }

    /** Vacía el pool. Uso exclusivo de las pruebas. */
    public static function flushPool(): void
    {
        self::$pool = [];
    }

    /**
     * Compara sin tildes ni mayúsculas, para que «hipertension» encuentre
     * «Hipertensión».
     */
    protected function normalize(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto)), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
    }

    /**
     * El archivo se lee una sola vez por proceso, no una vez por consulta.
     *
     * @return array<string, array<string, string>>
     */
    private function catalog(): array
    {
        $clase = static::class;

        if (isset(self::$catalogo[$clase])) {
            return self::$catalogo[$clase];
        }

        $filas = [];
        $ruta = $this->source();

        if (is_readable($ruta)) {
            $manejador = fopen($ruta, 'r');
            $encabezados = fgetcsv($manejador);

            while (($fila = fgetcsv($manejador)) !== false) {
                if (count($fila) === count($encabezados)) {
                    $combinada = array_combine($encabezados, $fila);
                    $filas[$this->normalize($combinada['code'])] = $combinada;
                }
            }

            fclose($manejador);
        }

        return self::$catalogo[$clase] = $filas;
    }
}
