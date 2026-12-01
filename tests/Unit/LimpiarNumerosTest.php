<?php

namespace Tests\Unit;

use App\Http\Requests\PropiedadRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LimpiarNumerosTest extends TestCase
{
    public static function montos(): array
    {
        return [
            'miles con punto' => ['350.000.000', '350000000'],
            'miles con coma' => ['$ 350,000,000', '350000000'],
            'centavos con coma' => ['$ 350.000.000,00', '350000000'],
            'arriendo con centavos' => ['2.500.000,00', '2500000'],
            'centavos se redondean' => ['1.250.000,50', '1250001'],
            'decimal anglosajón' => ['2500000.50', '2500001'],
            'mil doscientos cincuenta' => ['1.250', '1250'],
            'sin cifras' => ['abc', null],
            // Notación colombiana de millones con apóstrofo (antes "350'000.000" quedaba en 350)
            'millones con apóstrofo' => ["$ 350'000.000", '350000000'],
            'millones con apóstrofo tipográfico' => ['1’200.000', '1200000'],
            'apóstrofo y centavos' => ["2'500.000,50", '2500001'],
        ];
    }

    public static function medidas(): array
    {
        return [
            'punto decimal' => ['85.5', '85.5'],
            'coma decimal' => ['85,5', '85.5'],
            'con unidad' => [' 85.5 m2 ', '85.5'],
            'miles con punto' => ['1.200', '1200'],
            'miles y decimal colombianos' => ['1.200,5', '1200.5'],
            'miles y decimal anglosajones' => ['1,200.5', '1200.5'],
            'miles con unidad' => ['1.200 m²', '1200'],
            'miles con apóstrofo' => ["1'200,5 m²", '1200.5'],
        ];
    }

    #[DataProvider('montos')]
    public function test_limpiar_numero(string $entrada, ?string $esperado): void
    {
        $this->assertSame($esperado, PropiedadRequest::limpiarNumero($entrada));
    }

    #[DataProvider('medidas')]
    public function test_limpiar_decimal(string $entrada, string $esperado): void
    {
        $this->assertSame($esperado, PropiedadRequest::limpiarDecimal($entrada));
    }
}
