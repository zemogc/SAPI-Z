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
            'tipo' => is_string($this->tipo) && $this->tipo !== '' ? mb_strtolower($this->tipo) : $this->tipo,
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
            // La columna es decimal(15,2): un valor mayor da 500 en MySQL estricto
            'precio' => ['required', 'numeric', 'min:1', 'max:9999999999999'],
            'estado' => ['required', Rule::in(Propiedad::ESTADOS)],
            'descripcion' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return ['precio.max' => 'El precio no puede superar $ 9.999.999.999.999.'];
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
     * Montos en pesos: "350.000.000", "$ 350,000,000" o "$ 350.000.000,00". Los centavos se
     * redondean al peso (antes se pegaban al entero: "2.500.000,00" se guardaba como 250000000).
     * El signo se conserva ("-2.500.000" => "-2500000") para que min:1 lo rechace.
     */
    public static function limpiarNumero(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $numero = static::aNumero($valor);
        if ($numero === null) {
            return null;
        }

        $entero = number_format((float) $numero, 0, '', '');

        return $entero === '-0' ? '0' : $entero;
    }

    /**
     * Medidas con decimales: "85.5", "85,5", " 85.5 m2 ", "1.200" o "1.200,5" (antes 85.5 se
     * guardaba como 855).
     */
    public static function limpiarDecimal(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        return static::aNumero($valor);
    }

    /**
     * Interpreta separadores colombianos y anglosajones. Con "." y "," a la vez, el último es el
     * decimal. Con un solo tipo de separador, es de miles si se repite o si lo siguen exactamente
     * tres dígitos ("1.200", "350.000.000"); si no, es el decimal ("85.5", "2500000.50").
     * Un guion antes de la cifra la hace negativa ("-2.500.000", "$ -2.500.000", "-$ 2.500.000");
     * antes se descartaba y el monto se guardaba positivo sin aviso.
     */
    protected static function aNumero(string $valor): ?string
    {
        // Apóstrofo de millones ("$ 350'000.000", "1’200.000"): antes cortaba la cifra y quedaba $ 350
        $valor = preg_replace('/(?<=\d)[\'\x{2019}\x{00B4}](?=\d)/u', '', $valor) ?? $valor;

        // Solo la primera cifra escrita: "85.5 m2" no debe sumar el "2" de la unidad
        if (! preg_match('/\d[\d.,\s]*/u', $valor, $coincidencia, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        // Guion, signo menos (U+2212) o raya corta (U+2013, la autocorrección del teclado)
        $signo = preg_match('/[-\x{2212}\x{2013}]/u', substr($valor, 0, $coincidencia[0][1])) ? '-' : '';
        $texto = rtrim(preg_replace('/\s+/', '', $coincidencia[0][0]), '.,');

        $punto = strrpos($texto, '.');
        $coma = strrpos($texto, ',');
        if ($punto !== false && $coma !== false) {
            $decimal = max($punto, $coma);
        } elseif ($punto !== false || $coma !== false) {
            $separador = $punto !== false ? '.' : ',';
            $posicion = strrpos($texto, $separador);
            $tresDigitos = strlen($texto) - $posicion - 1 === 3;
            $decimal = substr_count($texto, $separador) === 1 && ! $tresDigitos ? $posicion : null;
        } else {
            $decimal = null;
        }

        if ($decimal === null) {
            return $signo.preg_replace('/[^0-9]/', '', $texto);
        }

        $enteros = preg_replace('/[^0-9]/', '', substr($texto, 0, $decimal));
        $fraccion = preg_replace('/[^0-9]/', '', substr($texto, $decimal + 1));

        return $signo.($enteros === '' ? '0' : $enteros).($fraccion === '' ? '' : '.'.$fraccion);
    }
}
