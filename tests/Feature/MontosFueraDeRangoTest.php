<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * precio y monto_transaccion son decimal(15,2): sin tope, un cero de más llegaba a la base de
 * datos (en MySQL estricto, error 500 por valor fuera de rango; en SQLite, cifra redondeada).
 */
class MontosFueraDeRangoTest extends TestCase
{
    use RefreshDatabase;

    private function propiedad(string $precio): array
    {
        return [
            'direccion' => 'Calle 10 # 4-20, Centro', 'ciudad' => 'Cali', 'tipo' => 'casa', 'tamano' => '120',
            'numero_habitaciones' => 3, 'precio' => $precio, 'estado' => 'disponible',
        ];
    }

    public function test_rechaza_un_precio_que_no_cabe_en_la_columna(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('propiedades.store'), $this->propiedad('350.000.000.000.000.000'))
            ->assertSessionHasErrors('precio');

        $this->assertDatabaseCount('propiedades', 0);
    }

    public function test_acepta_el_precio_maximo_de_la_columna(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('propiedades.store'), $this->propiedad('9.999.999.999.999'))
            ->assertSessionHasNoErrors();

        $this->assertSame('9999999999999.00', Propiedad::sole()->precio);
    }

    public function test_rechaza_un_monto_que_no_cabe_en_la_columna(): void
    {
        $this->actingAs(User::factory()->create())->post(route('transacciones.store'), [
            'propiedad_id' => Propiedad::factory()->create()->id,
            'cliente_id' => Cliente::factory()->create()->id,
            'tipo_transaccion' => 'venta',
            'fecha_transaccion' => now()->toDateString(),
            'monto_transaccion' => '380.000.000.000.000.000',
        ])->assertSessionHasErrors('monto_transaccion');

        $this->assertDatabaseCount('transacciones', 0);
    }
}
