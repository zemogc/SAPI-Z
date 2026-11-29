<?php

namespace App\Http\Requests;

use App\Models\Propiedad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PropiedadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tipo' => $this->tipo ? mb_strtolower($this->tipo) : null,
            'precio' => static::limpiarNumero($this->precio),
            'tamano' => static::limpiarDecimal($this->tamano),
        ]);
    }

    public function rules(): array
    {
        return [
            'direccion' => ['required', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:120'],
            'tipo' => ['required', Rule::in(Propiedad::TIPOS)],
            'tamano' => ['required', 'numeric', 'min:1', 'max:100000'],
            'numero_habitaciones' => ['required', 'integer', 'min:0', 'max:50'],
            'banos' => ['nullable', 'integer', 'min:0', 'max:30'],
            'precio' => ['required', 'numeric', 'min:1'],
            'estado' => ['required', Rule::in(Propiedad::ESTADOS)],
            'descripcion' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'direccion' => 'dirección',
            'tamano' => 'tamaño (m²)',
            'numero_habitaciones' => 'número de habitaciones',
            'banos' => 'baños',
            'descripcion' => 'descripción',
        ];
    }

    /**
     * Acepta montos escritos como "350.000.000" o "$ 350,000,000".
     */
    public static function limpiarNumero(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $limpio = preg_replace('/[^0-9]/', '', $valor);

        return $limpio === '' ? null : $limpio;
    }

    /**
     * Normaliza medidas con decimales: "85.5", "85,5" o " 85.5 m2 " -> "85.5".
     * A diferencia de limpiarNumero, conserva el separador decimal (antes 85.5 se
     * guardaba como 855).
     */
    public static function limpiarDecimal(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $limpio = str_replace(',', '.', preg_replace('/[^0-9.,]/', '', $valor));

        return $limpio === '' ? null : $limpio;
    }
}
