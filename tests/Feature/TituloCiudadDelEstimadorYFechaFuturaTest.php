<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\User;
use App\Services\IA\ProveedorIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TituloCiudadDelEstimadorYFechaFuturaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_cada_pagina_lleva_su_titulo_en_la_pestana(): void
    {
        // <x-app-layout title="..."> no llegaba a la vista: todas las pestañas decían solo el nombre de la app
        $app = config('app.name');
        $propiedad = Propiedad::factory()->create(['direccion' => 'Calle 5 # 38-25, San Fernando']);

        $this->actingAs($this->user)->get(route('propiedades.index'))
            ->assertOk()
            ->assertSee("<title>Propiedades · {$app}</title>", false);

        $this->actingAs($this->user)->get(route('propiedades.show', $propiedad))
            ->assertOk()
            ->assertSee("<title>Calle 5 # 38-25, San Fernando · {$app}</title>", false);

        // Sin título (perfil) sigue mostrando solo el nombre de la app
        $this->actingAs($this->user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee("<title>{$app}</title>", false);
    }

    public function test_el_estimador_reconoce_la_ciudad_sin_mayusculas_ni_tildes(): void
    {
        // Sin API key: estimación local con la mediana del precio por m²
        $this->app->instance(ProveedorIA::class, new ProveedorFalso(false));

        foreach (range(1, 3) as $i) {
            Propiedad::factory()->create(['tipo' => 'apartamento', 'ciudad' => 'Bogotá', 'tamano' => 100, 'precio' => 500_000_000]);
        }
        foreach (range(1, 5) as $i) {
            Propiedad::factory()->create(['tipo' => 'apartamento', 'ciudad' => 'Medellín', 'tamano' => 100, 'precio' => 1_000_000_000]);
        }

        // Antes "bogota" no coincidía con "Bogotá" y el rango salía de todas las ciudades (el doble)
        foreach (['Bogotá', 'bogotá', 'BOGOTÁ', 'Bogota'] as $ciudad) {
            $this->actingAs($this->user)->postJson(route('asistente.estimar'), [
                'tipo' => 'apartamento', 'ciudad' => $ciudad, 'tamano' => 100,
            ])->assertOk()
                ->assertJsonPath('comparables', 3)
                ->assertJsonPath('sugerido', 500_000_000)
                ->assertJsonPath('explicacion', fn ($texto) => str_contains($texto, 'apartamento en Bogotá'));
        }
    }

    public function test_una_fecha_futura_se_explica_en_espanol(): void
    {
        $propiedad = Propiedad::factory()->create();
        $cliente = Cliente::factory()->create();

        // La regla before_or_equal:today mostraba "anterior o igual a today"
        $this->actingAs($this->user)->from(route('transacciones.create'))->post(route('transacciones.store'), [
            'propiedad_id' => $propiedad->id,
            'cliente_id' => $cliente->id,
            'tipo_transaccion' => 'venta',
            'fecha_transaccion' => now()->addDay()->toDateString(),
            'monto_transaccion' => '350.000.000',
        ])->assertRedirect(route('transacciones.create'))
            ->assertSessionHasErrors(['fecha_transaccion' => 'El campo fecha debe ser una fecha anterior o igual a hoy.']);
    }
}
