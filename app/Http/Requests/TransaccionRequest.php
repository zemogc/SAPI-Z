<?php

namespace App\Http\Requests;

use App\Models\Transaccion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransaccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'monto_transaccion' => PropiedadRequest::limpiarNumero($this->monto_transaccion),
        ]);
    }

    public function rules(): array
    {
        return [
            'propiedad_id' => ['required', 'integer', 'exists:propiedades,id'],
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'tipo_transaccion' => ['required', Rule::in(Transaccion::TIPOS)],
            // Piso de 1900: al teclear el año en el selector, "202" quedaba como 0202 y la venta pasaba a
            // ser la más antigua, así que el estado de la propiedad no cambiaba
            'fecha_transaccion' => ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            // La columna es decimal(15,2): un valor mayor da 500 en MySQL estricto
            'monto_transaccion' => ['required', 'numeric', 'min:1', 'max:9999999999999'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['monto_transaccion.max' => 'El monto no puede superar $ 9.999.999.999.999.'];
    }

    public function attributes(): array
    {
        return [
            'propiedad_id' => 'propiedad',
            'cliente_id' => 'cliente',
            'tipo_transaccion' => 'tipo de transacción',
            'fecha_transaccion' => 'fecha',
            'monto_transaccion' => 'monto',
        ];
    }
}
