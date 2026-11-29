<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParametrosArrayTest extends TestCase
{
    use RefreshDatabase;

    public function test_busqueda_de_propiedades_con_q_array_no_da_500(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/propiedades?q[]=cali')
            ->assertSessionHasErrors();  // validacion (302), no 500
    }

    public function test_busqueda_de_clientes_con_q_array_no_da_500(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/clientes?q[]=ana')
            ->assertSessionHasErrors();  // validacion (302), no 500
    }

    public function test_crear_propiedad_con_tipo_array_responde_422_no_500(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('propiedades.store'), [
                'direccion' => 'Calle 1', 'tipo' => ['casa'], 'tamano' => '80',
                'numero_habitaciones' => 3, 'precio' => '300.000.000', 'estado' => 'disponible',
            ])
            ->assertStatus(422);
    }

    public function test_asistente_con_tipo_array_responde_422_no_500(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('asistente.describir'), ['tipo' => ['casa']])
            ->assertStatus(422);
    }

    public function test_filtro_de_transacciones_con_desde_array_no_da_500(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/transacciones?desde[]=2026-01-01')
            ->assertSessionHasErrors();  // validacion (302), no 500
    }
}
