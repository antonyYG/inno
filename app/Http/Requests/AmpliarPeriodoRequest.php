<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AmpliarPeriodoRequest extends FormRequest
{
    /**
     * La autorización administrativa se refuerza en la ruta y en el servicio.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fecha_fin' => 'required|date_format:Y-m-d',
            'motivo' => 'required|string|max:500',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha_fin.required' => 'La nueva fecha de fin es obligatoria.',
            'fecha_fin.date_format' => 'La nueva fecha de fin debe tener el formato AAAA-MM-DD.',
            'motivo.required' => 'Debes indicar el motivo de la ampliación.',
            'motivo.max' => 'El motivo no puede superar los 500 caracteres.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('motivo')) {
            $this->merge(['motivo' => trim((string) $this->input('motivo'))]);
        }
    }
}
