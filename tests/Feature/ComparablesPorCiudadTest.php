<?php

namespace Tests\Feature;

use App\Models\Propiedad;
use App\Models\User;
use App\Services\IA\ProveedorIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComparablesPorCiudadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin IA: la estimación es la local, con los comparables del inventario
        $this->app->instance(ProveedorIA::class, new class implements ProveedorIA
        {
            public function disponible(): bool
            {
                return false;
            }

            public function texto(string $instrucciones, array $mensajes, string $contexto = '', int $maxTokens = 4000): string
            {
                return '';
            }

            public function json(string $instrucciones, string $prompt, array $esquema, int $maxTokens = 4000): array
            {
                return [];
            }
        });

        // Bogotá a 5.000.000/m² y Cali a 2.000.000/m²
        foreach ([80, 100, 120] as $tamano) {
            Propiedad::factory()->create(['tipo' => 'apartamento', 'ciudad' => 'Bogotá', 'tamano' => $tamano, 'precio' => $tamano * 5_000_000]);
            Propiedad::factory()->create(['tipo' => 'apartamento', 'ciudad' => 'Cali', 'tamano' => $tamano, 'precio' => $tamano * 2_000_000]);
        }
    }

    public function test_la_ciudad_escrita_en_minusculas_usa_los_comparables_de_esa_ciudad(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('asistente.estimar'), [
            'tipo' => 'apartamento', 'ciudad' => 'bogotá', 'tamano' => 100,
        ])->assertOk()->assertJson([
            'comparables' => 3,
            'precio_m2' => 5_000_000,
            'sugerido' => 500_000_000,
        ]);
    }

    public function test_la_ciudad_en_mayusculas_y_con_espacios_dobles_tambien_coincide(): void
    {
        Propiedad::factory()->count(3)->create(['tipo' => 'apartamento', 'ciudad' => 'Santa Marta', 'tamano' => 100, 'precio' => 300_000_000]);

        $this->actingAs(User::factory()->create())->postJson(route('asistente.estimar'), [
            'tipo' => 'apartamento', 'ciudad' => 'SANTA  MARTA', 'tamano' => 100,
        ])->assertOk()->assertJson(['comparables' => 3, 'precio_m2' => 3_000_000]);
    }

    public function test_sin_suficientes_comparables_en_la_ciudad_amplia_a_todo_el_tipo(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('asistente.estimar'), [
            'tipo' => 'apartamento', 'ciudad' => 'Pereira', 'tamano' => 100,
        ])->assertOk()->assertJson(['comparables' => 6]);
    }
}
