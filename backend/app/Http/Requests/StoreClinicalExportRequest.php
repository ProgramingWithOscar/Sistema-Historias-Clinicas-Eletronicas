<?php

namespace App\Http\Requests;

use App\Support\Interop\ClinicalExchangeFactoryResolver;
use App\Support\Interop\Decorators\EnvelopeSealer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la solicitud de exportación: qué estándar y de qué paciente.
 *
 * El estándar es el dato en runtime que selecciona la familia completa de
 * serializadores (Abstract Factory).
 */
class StoreClinicalExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'standard' => ['required', 'string', Rule::in(ClinicalExchangeFactoryResolver::supportedStandards())],
            'patient_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],

            // Sellos opcionales (patrón Decorator). El ORDEN del arreglo es
            // significativo: firmar y luego cifrar no es lo mismo que al revés.
            'seals' => ['sometimes', 'array', 'max:3'],
            'seals.*' => ['string', Rule::in(EnvelopeSealer::supported())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'standard.required' => 'Debe indicarse el estándar de intercambio.',
            'standard.in' => 'El estándar indicado no está soportado.',
            'seals.*.in' => 'El sello indicado no está soportado.',
        ];
    }
}
