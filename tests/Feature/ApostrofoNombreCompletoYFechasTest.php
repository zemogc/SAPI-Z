<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApostrofoNombreCompletoYFechasTest extends TestCase
{
    use RefreshDatabase;

    /** En Colombia los millones se separan con apóstrofo: $ 350'000.000 (antes se guardaba $ 350). */
    public function test_precio_y_monto_con_apostrofo_de_millones_se_guardan_completos(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('propiedades.store'), [
            'direccion' => 'Calle 5 # 38-25, San Fernando', 'ciudad' => 'Cali', 'tipo' => 'casa',
            'tamano' => '120', 'numero_habitaciones' => 3, 'precio' => "$ 350'000.000", 'estado' => 'disponible',
        ])->assertSessionHasNoErrors();

        $propiedad = Propiedad::sole();
        $this->assertSame(350000000.0, (float) $propiedad->precio);

        $this->actingAs($user)->post(route('transacciones.store'), [
            'propiedad_id' => $propiedad->id, 'cliente_id' => Cliente::factory()->create()->id,
            'tipo_transaccion' => 'arrendamiento', 'fecha_transaccion' => '2026-11-02',
            // Apóstrofo tipográfico (’), el que pone el teclado del celular
            'monto_transaccion' => '1’200.000',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1200000.0, (float) Transaccion::sole()->monto_transaccion);
    }

    /** El listado muestra «Juan Pablo Gómez»; buscar ese mismo texto no encontraba a nadie. */
    public function test_busqueda_de_clientes_por_nombre_completo(): void
    {
        Cliente::factory()->create(['nombre' => 'Juan Pablo', 'apellido' => 'Gómez']);
        Cliente::factory()->create(['nombre' => 'Juan Pablo', 'apellido' => 'Restrepo']);
        Cliente::factory()->create(['nombre' => 'Laura', 'apellido' => 'Gómez']);

        $this->assertSame(['Gómez'], Cliente::buscar('Juan Pablo Gómez')->pluck('apellido')->all());
        $this->assertSame(['Juan Pablo'], Cliente::buscar('  pablo   restrepo ')->pluck('nombre')->all());

        $this->actingAs(User::factory()->create())
            ->get(route('clientes.index', ['q' => 'Laura Gómez']))
            ->assertOk()
            ->assertSee('Laura Gómez')
            ->assertDontSee('Juan Pablo Gómez');
    }

    /** "2026-1-5" pasaba la regla date pero SQLite lo comparaba como texto: el filtro quitaba enero. */
    public function test_filtro_de_fechas_rechaza_formatos_que_la_consulta_compara_mal(): void
    {
        Transaccion::factory()->create(['fecha_transaccion' => '2026-01-10', 'monto_transaccion' => 5_000_000]);
        $user = User::factory()->create();

        foreach (['2026-1-5', '05/01/2026', '2026-01-05 10:00'] as $fecha) {
            $this->actingAs($user)->get(route('transacciones.index', ['desde' => $fecha]))->assertSessionHasErrors('desde');
            $this->actingAs($user)->get(route('transacciones.exportar', ['hasta' => $fecha]))->assertSessionHasErrors('hasta');
        }

        $this->actingAs($user)->get(route('transacciones.index', ['desde' => '2026-01-05', 'hasta' => '2026-01-10']))
            ->assertOk()
            ->assertViewHas('total', fn ($total) => (float) $total === 5000000.0);
    }

    /**
     * Al teclear el año en el selector de fecha, "202" queda como 0202: la venta se guardaba como
     * la más antigua y la propiedad seguía «arrendada».
     */
    public function test_fecha_con_anio_imposible_se_rechaza(): void
    {
        $propiedad = Propiedad::factory()->create();
        Transaccion::factory()->create(['propiedad_id' => $propiedad->id, 'tipo_transaccion' => 'arrendamiento', 'fecha_transaccion' => '2025-01-10']);

        $this->actingAs(User::factory()->create())->post(route('transacciones.store'), [
            'propiedad_id' => $propiedad->id, 'cliente_id' => Cliente::factory()->create()->id,
            'tipo_transaccion' => 'venta', 'fecha_transaccion' => '0202-11-30', 'monto_transaccion' => '300.000.000',
        ])->assertSessionHasErrors(['fecha_transaccion' => 'El campo fecha debe ser una fecha posterior o igual a 1900-01-01.']);

        $this->assertSame(1, Transaccion::count());
        $this->assertSame('arrendada', $propiedad->fresh()->estado);
    }
}
