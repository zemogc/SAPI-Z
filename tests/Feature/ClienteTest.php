<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Transaccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_crud_completo_de_clientes(): void
    {
        $user = User::factory()->create();
        $datos = [
            'nombre' => 'Laura',
            'apellido' => 'Restrepo',
            'telefono' => '+57 315 555 1234',
            'email' => 'laura@correo.com',
            'tipo' => 'comprador',
        ];

        $this->actingAs($user)->post(route('clientes.store'), $datos)->assertRedirect(route('clientes.index'));
        $cliente = Cliente::sole();

        $this->actingAs($user)->get(route('clientes.index', ['q' => 'Restrepo']))->assertOk()->assertSee('Laura Restrepo');

        $this->actingAs($user)->patch(route('clientes.update', $cliente), [...$datos, 'tipo' => 'vendedor'])->assertRedirect();
        $this->assertSame('vendedor', $cliente->fresh()->tipo);

        $this->actingAs($user)->delete(route('clientes.destroy', $cliente))->assertRedirect(route('clientes.index'));
        $this->assertModelMissing($cliente);
    }

    public function test_la_busqueda_de_clientes_no_usa_comodines_del_usuario(): void
    {
        Cliente::factory()->create(['nombre' => 'Laura', 'apellido' => 'Restrepo', 'email' => 'laura_r@correo.com']);
        Cliente::factory()->create(['nombre' => 'Andrés', 'apellido' => 'Gómez', 'email' => 'andres@correo.com']);

        $this->assertSame(['Laura'], Cliente::buscar('_')->pluck('nombre')->all());
        $this->assertSame([], Cliente::buscar('%')->pluck('nombre')->all());
        $this->assertSame(['Andrés'], Cliente::buscar('andres@')->pluck('nombre')->all());
    }

    public function test_rechaza_datos_invalidos(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('clientes.store'), ['email' => 'no-es-correo', 'telefono' => 'abc', 'tipo' => 'otro'])
            ->assertSessionHasErrors(['nombre', 'apellido', 'email', 'telefono', 'tipo']);
    }

    public function test_no_elimina_cliente_con_transacciones(): void
    {
        $transaccion = Transaccion::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('clientes.destroy', $transaccion->cliente))
            ->assertSessionHas('error');

        $this->assertModelExists($transaccion->cliente);
    }

    public function test_el_listado_ordena_por_nombre_completo_y_no_repite_entre_paginas(): void
    {
        // 13 clientes con el mismo nombre (más de una página de 12). Con solo ORDER BY nombre el
        // orden entre empates no está definido: MySQL puede repetir o saltarse filas entre páginas.
        $apellidos = ['Zapata', 'Vélez', 'Torres', 'Salazar', 'Ríos', 'Quintero', 'Pérez', 'Ospina', 'Muñoz', 'López', 'Gómez', 'Díaz', 'Arango'];
        foreach ($apellidos as $apellido) {
            Cliente::factory()->create(['nombre' => 'Juan', 'apellido' => $apellido]);
        }

        $user = User::factory()->create();
        $pagina = fn (int $n) => $this->actingAs($user)->get(route('clientes.index', ['page' => $n]))
            ->assertOk()
            ->viewData('clientes')
            ->pluck('apellido')
            ->all();

        $esperado = collect($apellidos)->sort(fn ($a, $b) => strcmp($a, $b))->values()->all();
        $this->assertSame($esperado, [...$pagina(1), ...$pagina(2)]);
    }
}
