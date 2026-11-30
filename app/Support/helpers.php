<?php

if (! function_exists('cop')) {
    /**
     * Formatea un valor como pesos colombianos: 350000000 => "$ 350.000.000".
     */
    function cop(float|int|string|null $valor, bool $compacto = false): string
    {
        $valor = (float) $valor;

        if ($compacto) {
            // Un decimal por debajo de 100 M cuando no es exacto: 1.500.000 se mostraba "$ 2 M"
            $decimales = $valor < 100_000_000 && fmod(round($valor / 100_000), 10) != 0 ? 1 : 0;

            return match (true) {
                // Desde 999.500.000 los millones redondeados ya serian "1.000 M"
                $valor >= 999_500_000 => '$ '.number_format($valor / 1_000_000_000, 1, ',', '.').' mil M',
                $valor >= 1_000_000 => '$ '.number_format($valor / 1_000_000, $decimales, ',', '.').' M',
                default => '$ '.number_format($valor, 0, ',', '.'),
            };
        }

        return '$ '.number_format($valor, 0, ',', '.');
    }
}

if (! function_exists('patron_like')) {
    /**
     * Patrón "contiene" para LIKE ... ESCAPE '!': "%" y "_" escritos por el usuario se buscan
     * literalmente en vez de actuar como comodines ("50%" ya no coincide con todo).
     */
    function patron_like(string $texto): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $texto).'%';
    }
}

if (! function_exists('area_m2')) {
    /**
     * Área con separadores colombianos: 85.5 => "85,5 m²", 1200 => "1.200 m²". Con "(float)" se
     * mostraba "85.5 m²", que en Colombia se lee como 855.
     */
    function area_m2(float|int|string|null $valor): string
    {
        $texto = number_format((float) $valor, 2, ',', '.');

        return rtrim(rtrim($texto, '0'), ',').' m²';
    }
}
