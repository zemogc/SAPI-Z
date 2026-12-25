<?php

namespace Tests\Feature;

use App\Models\Propiedad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrecioM2PorCiudadTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_misma_ciudad_escrita_distinto_es_una_sola_barra(): void
    {
        Propiedad::factory()->create(['ciudad' => 'Bogotá', 'tamano' => 100, 'precio' => 500_000_000]);
        Propiedad::factory()->create(['ciudad' => 'Bogotá', 'tamano' => 50, 'precio' => 250_000_000]);
        Propiedad::factory()->create(['ciudad' => 'bogotá', 'tamano' => 100, 'precio' => 200_000_000]);
        Propiedad::factory()->create(['ciudad' => 'Cali', 'tamano' => 100, 'precio' => 300_000_000]);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('precioM2PorCiudad', fn ($ciudades) => $ciudades->all() === [
                'Bogotá' => 4_000_000.0,
                'Cali' => 3_000_000.0,
            ]);
    }
}
