<?php

namespace App\Http\Requests;

use App\Support\Encounters\EncounterDirectorResolver;
use App\Support\Interop\ClinicalExchangeFactoryResolver;
use App\Support\Interop\Decorators\EnvelopeSealer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida una atención completa.
 *
 * Reúne lo que antes se repartía entre varias peticiones: los datos de la
 * consulta, de qué plantilla partir, qué protocolo aplicar y si hay que
 * exportar la historia al terminar.
 *
 * Las reglas propias de cada tipo de atención las sigue aportando el director
 * correspondiente: la fachada coordina, no duplica validaciones.
 */
class StoreClinicalCareRequest extends FormRequest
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
        $comunes = [
            'encounter_type' => ['required', 'string', Rule::in(EncounterDirectorResolver::supportedTypes())],
            'patient_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'professional_license' => ['required', 'string', 'max:40'],

            'chief_complaint' => ['sometimes', 'string', 'min:3', 'max:500'],
            'present_illness' => ['required', 'string', 'min:10'],
            'history' => ['sometimes', 'nullable', 'string'],

            'diagnoses' => ['sometimes', 'array'],
            'diagnoses.*.code' => ['required', 'string', 'regex:/^[A-Z]\d{2}(\.?[0-9X])?$/'],
            'diagnoses.*.description' => ['required', 'string', 'max:250'],
            'diagnoses.*.primary' => ['sometimes', 'boolean'],

            'treatment_plan' => ['sometimes', 'string', 'min:10'],

            'prescriptions' => ['sometimes', 'array'],
            'prescriptions.*.active_ingredient' => ['required', 'string', 'max:120'],
            'prescriptions.*.dose' => ['required', 'string', 'max:60'],
            'prescriptions.*.frequency' => ['required', 'string', 'max:60'],
            'prescriptions.*.duration_days' => ['required', 'integer', 'between:1,365'],

            // Lo que coordina la fachada, todo opcional.
            'template' => ['sometimes', 'nullable', 'string', 'max:60'],
            'protocol' => ['sometimes', 'nullable', 'string', 'max:60'],
            'export_as' => ['sometimes', 'nullable', 'string', Rule::in(ClinicalExchangeFactoryResolver::supportedStandards())],
            'seals' => ['sometimes', 'array', 'max:3'],
            'seals.*' => ['string', Rule::in(EnvelopeSealer::supported())],
        ];

        $tipo = (string) $this->input('encounter_type');

        if (! in_array($tipo, EncounterDirectorResolver::supportedTypes(), true)) {
            return $comunes;
        }

        return [...$comunes, ...(new EncounterDirectorResolver)->for($tipo)->payloadRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'encounter_type.required' => 'Debe indicarse el tipo de atención.',
            'export_as.in' => 'El estándar de exportación indicado no está soportado.',
            'diagnoses.*.code.regex' => 'El diagnóstico debe usar un código CIE-10 válido (por ejemplo I10).',
        ];
    }
}
