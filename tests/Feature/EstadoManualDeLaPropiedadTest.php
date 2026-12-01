<?php

namespace Tests\Feature;

use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstadoManualDeLaPropiedadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Termina el arriendo: el usuario marca la propiedad como disponible desde su formulario.
     */
    private function liberarAMano(Propiedad $propiedad): void
    {
        $this->patch(route('propiedades.update', $propiedad), [
            'direccion' => $propiedad->direccion,
            'ciudad' => $propiedad->ciudad,
            'tipo' => $propiedad->tipo,
            'tamano' => (string) (float) $propiedad->tamano,
            'numero_habitaciones' => $propiedad->numero_habitaciones,
            'banos' => $propiedad->banos,
            'precio' => (string) (int) $propiedad->precio,
            'estado' => 'disponible',
        ])->assertRedirect(route('propiedades.show', $propiedad));

        $this->assertSame('disponible', $propiedad->fresh()->estado);
    }

    private function datosDe(Transaccion $transaccion, array $cambios = []): array
    {
        return [
            'propiedad_id' => $transaccion->propiedad_id,
            'cliente_id' => $transaccion->cliente_id,
            'tipo_transaccion' => $transaccion->tipo_transaccion,
            'fecha_transaccion' => $transaccion->fecha_transaccion->toDateString(),
            'monto_transaccion' => (string) (int) $transaccion->monto_transaccion,
            ...$cambios,
        ];
    }

    public function test_corregir_las_notas_de_un_arriendo_no_pisa_el_estado_puesto_a_mano(): void
    {
        $arriendo = Transaccion::factory()->create(['tipo_transaccion' => 'arrendamiento', 'monto_transaccion' => 2_500_000]);
        $propiedad = $arriendo->propiedad;
        $this->assertSame('arrendada', $propiedad->fresh()->estado);

        $this->actingAs(User::factory()->create());
        $this->liberarAMano($propiedad);

        $this->put(route('transacciones.update', $arriendo), $this->datosDe($arriendo, [
            'monto_transaccion' => '2.600.000',
            'notas' => 'Contrato terminado y entregado en buen estado.',
        ]))->assertRedirect(route('transacciones.index'));

        $this->assertSame('disponible', $propiedad->fresh()->estado);
        $this->assertSame('Contrato terminado y entregado en buen estado.', $arriendo->fresh()->notas);
    }

    public function test_cambiar_el_tipo_o_la_fecha_si_recalcula_el_estado(): void
    {
        $arriendo = Transaccion::factory()->create(['tipo_transaccion' => 'arrendamiento']);
        $propiedad = $arriendo->propiedad;

        $this->actingAs(User::factory()->create());
        $this->liberarAMano($propiedad);

        $this->put(route('transacciones.update', $arriendo), $this->datosDe($arriendo, ['tipo_transaccion' => 'venta']))
            ->assertRedirect(route('transacciones.index'));

        $this->assertSame('vendida', $propiedad->fresh()->estado);

        // Una venta anterior y un arriendo posterior: mover el arriendo antes de la venta deja vendida.
        $arriendo->refresh();
        $nuevo = Transaccion::factory()->create([
            'propiedad_id' => $propiedad->id,
            'tipo_transaccion' => 'arrendamiento',
            'fecha_transaccion' => now()->toDateString(),
        ]);
        $this->assertSame('arrendada', $propiedad->fresh()->estado);

        $this->put(route('transacciones.update', $nuevo), $this->datosDe($nuevo, [
            'fecha_transaccion' => $arriendo->fecha_transaccion->copy()->subDay()->toDateString(),
        ]))->assertRedirect(route('transacciones.index'));

        $this->assertSame('vendida', $propiedad->fresh()->estado);
    }
}
