<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class CopHelperTest extends TestCase
{
    public function test_formatea_pesos_completos(): void
    {
        $this->assertSame('$ 350.000.000', cop(350000000));
        $this->assertSame('$ 0', cop(null));
        $this->assertSame('$ 1.250', cop('1250'));
    }

    public function test_formato_compacto(): void
    {
        $this->assertSame('$ 85.000', cop(85000, true));
        $this->assertSame('$ 350 M', cop(350000000, true));
        $this->assertSame('$ 1,3 mil M', cop(1250000000, true));
    }

    public function test_compacto_no_muestra_mil_millones_como_millones(): void
    {
        $this->assertSame('$ 1,0 mil M', cop(999600000, true));
        $this->assertSame('$ 999 M', cop(999400000, true));
    }

    public function test_compacto_conserva_el_decimal_de_los_millones_pequenos(): void
    {
        // Antes 1.500.000 se mostraba "$ 2 M" (33 % más) y 2.500.000 "$ 3 M"
        $this->assertSame('$ 1,5 M', cop(1_500_000, true));
        $this->assertSame('$ 2,5 M', cop(2_500_000, true));
        $this->assertSame('$ 12,5 M', cop(12_500_000, true));
        $this->assertSame('$ 3 M', cop(3_000_000, true));
        $this->assertSame('$ 100 M', cop(99_960_000, true));
        $this->assertSame('$ 351 M', cop(350_600_000, true));
    }

    public function test_area_con_separadores_colombianos(): void
    {
        $this->assertSame('85,5 m²', area_m2('85.50'));
        $this->assertSame('1.200 m²', area_m2(1200));
        $this->assertSame('120,25 m²', area_m2(120.25));
        $this->assertSame('100 m²', area_m2('100.00'));
    }
}
