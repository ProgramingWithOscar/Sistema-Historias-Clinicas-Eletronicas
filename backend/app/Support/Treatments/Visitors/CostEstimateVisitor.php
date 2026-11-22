<?php

namespace App\Support\Treatments\Visitors;

use App\Support\Treatments\Steps\EducationStep;
use App\Support\Treatments\Steps\MedicationStep;
use App\Support\Treatments\Steps\ProcedureStep;
use App\Support\Treatments\TreatmentProtocol;
use Illuminate\Support\Str;

/**
 * CONCRETE VISITOR: costo estimado del protocolo para la EPS.
 *
 * Cada tipo de nodo se cobra distinto, y por eso el Visitor encaja:
 *
 * - **Medicamento**: precio por toma × tomas al día × días de tratamiento.
 * - **Procedimiento**: tarifa fija según el tipo (consulta, laboratorio…).
 * - **Educación**: una sesión educativa.
 *
 * Las tarifas son de REFERENCIA, en pesos colombianos, para fines académicos.
 * Un medicamento sin tarifa no se inventa: se marca y no suma.
 */
final class CostEstimateVisitor extends TreeWalkingVisitor
{
    /** Precio de referencia por toma, en COP. Clave: principio activo sin tildes. */
    private const DRUG_PRICES = [
        'losartan' => 250,
        'hidroclorotiazida' => 120,
        'espironolactona' => 450,
        'metformina' => 180,
        'glibenclamida' => 90,
        'acetaminofen' => 60,
        'ibuprofeno' => 110,
    ];

    /** Tarifas de procedimientos: la primera palabra clave que aparezca manda. */
    private const PROCEDURE_FEES = [
        'potasio' => ['Laboratorio clínico', 32000],
        'creatinina' => ['Laboratorio clínico', 32000],
        'hemoglobina' => ['Laboratorio clínico', 38000],
        'control' => ['Consulta de control', 48000],
    ];

    private const DEFAULT_PROCEDURE = ['Procedimiento', 40000];

    private const EDUCATION_FEE = 18000;

    /** @var list<array<string, mixed>> */
    private array $lines = [];

    private ?string $protocolName = null;

    public function visitProtocol(TreatmentProtocol $protocol): mixed
    {
        $this->protocolName = $protocol->label();

        return parent::visitProtocol($protocol);
    }

    public function visitMedication(MedicationStep $step): mixed
    {
        $clave = Str::of($step->activeIngredient())->ascii()->lower()->toString();
        $precio = self::DRUG_PRICES[$clave] ?? null;
        $tomas = $step->dosesPerDay() * $step->durationDays();

        $this->lines[] = [
            'phase' => $this->currentPhase(),
            'kind' => 'medication',
            'concept' => $step->label(),
            'detail' => "{$tomas} tomas ({$step->dosesPerDay()} al día × {$step->durationDays()} días)",
            'unit_price' => $precio,
            'quantity' => $tomas,
            'subtotal' => $precio === null ? 0 : $precio * $tomas,
            'priced' => $precio !== null,
        ];

        return null;
    }

    public function visitProcedure(ProcedureStep $step): mixed
    {
        [$tipo, $tarifa] = $this->procedureFee($step->label());

        $this->lines[] = [
            'phase' => $this->currentPhase(),
            'kind' => 'procedure',
            'concept' => $step->label(),
            'detail' => $tipo,
            'unit_price' => $tarifa,
            'quantity' => 1,
            'subtotal' => $tarifa,
            'priced' => true,
        ];

        return null;
    }

    public function visitEducation(EducationStep $step): mixed
    {
        $this->lines[] = [
            'phase' => $this->currentPhase(),
            'kind' => 'education',
            'concept' => $step->label(),
            'detail' => 'Sesión educativa',
            'unit_price' => self::EDUCATION_FEE,
            'quantity' => 1,
            'subtotal' => self::EDUCATION_FEE,
            'priced' => true,
        ];

        return null;
    }

    public function result(): array
    {
        $porFase = [];

        foreach ($this->lines as $linea) {
            $porFase[$linea['phase']] = ($porFase[$linea['phase']] ?? 0) + $linea['subtotal'];
        }

        return [
            'protocol' => $this->protocolName,
            'currency' => 'COP',
            'lines' => $this->lines,
            'by_phase' => array_map(
                fn (string $fase, int $total) => ['phase' => $fase, 'total' => $total],
                array_keys($porFase),
                array_values($porFase),
            ),
            'total' => array_sum(array_column($this->lines, 'subtotal')),
            'unpriced' => array_values(array_map(
                fn (array $l) => $l['concept'],
                array_filter($this->lines, fn (array $l) => ! $l['priced']),
            )),
            'note' => 'Tarifas de referencia con fines académicos; no constituyen una cotización.',
        ];
    }

    /** @return array{string, int} */
    private function procedureFee(string $descripcion): array
    {
        $texto = Str::of($descripcion)->ascii()->lower()->toString();

        foreach (self::PROCEDURE_FEES as $clave => $tarifa) {
            if (str_contains($texto, $clave)) {
                return $tarifa;
            }
        }

        return self::DEFAULT_PROCEDURE;
    }
}
