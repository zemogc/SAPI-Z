<?php

namespace Tests\Feature;

use App\Http\Requests\PropiedadRequest;
use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * limpiarNumero y limpiarDecimal quitaban el «-», así que "-2.500.000" se guardaba como 2500000
 * sin aviso. Además, /transacciones/create?propiedad[]=1 y /reset-password/{token}?email[]=…
 * daban 500 porque la vista convertía el arreglo a texto.
 */
class SignoNegativoYParametrosMalFormadosTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('es');
        $this->user = User::factory()->create();
    }

    private function propiedad(array $cambios = []): array
    {
        return [
            'direccion' => 'Calle 10 # 4-20, Centro', 'ciudad' => 'Cali', 'tipo' => 'casa', 'tamano' => '120',
            'numero_habitaciones' => 3, 'precio' => '350.000.000', 'estado' => 'disponible', ...$cambios,
        ];
    }

    private function transaccion(array $cambios = []): array
    {
        return [
            'propiedad_id' => Propiedad::factory()->create()->id,
            'cliente_id' => Cliente::factory()->create()->id,
            'tipo_transaccion' => 'venta',
            'fecha_transaccion' => now()->toDateString(),
            'monto_transaccion' => '380.000.000',
            ...$cambios,
        ];
    }

    public function test_la_limpieza_conserva_el_signo_negativo(): void
    {
        foreach (['-2.500.000', '- 2.500.000', '$ -2.500.000', '-$ 2.500.000', '−2.500.000', '-2.500.000,00'] as $valor) {
            $this->assertSame('-2500000', PropiedadRequest::limpiarNumero($valor), $valor);
        }

        $this->assertSame('-85.5', PropiedadRequest::limpiarDecimal('-85,5'));
        $this->assertSame('-85.5', PropiedadRequest::limpiarDecimal(' -85.5 m2 '));
    }

    public function test_un_guion_despues_de_la_cifra_no_la_vuelve_negativa(): void
    {
        $this->assertSame('2500000', PropiedadRequest::limpiarNumero('2.500.000 - negociable'));
        $this->assertSame('2500000', PropiedadRequest::limpiarNumero('$ 2.500.000'));
        $this->assertSame('85.5', PropiedadRequest::limpiarDecimal('85.5 m2'));
    }

    public function test_rechaza_un_precio_negativo_con_mensaje_en_espanol(): void
    {
        $this->actingAs($this->user)
            ->post(route('propiedades.store'), $this->propiedad(['precio' => '-2.500.000']))
            ->assertSessionHasErrors(['precio' => 'El campo precio debe ser al menos 1.']);

        $this->assertDatabaseCount('propiedades', 0);
    }

    public function test_al_editar_no_guarda_el_precio_negativo_como_positivo(): void
    {
        $propiedad = Propiedad::factory()->create(['precio' => 300_000_000]);

        $this->actingAs($this->user)
            ->put(route('propiedades.update', $propiedad), $this->propiedad(['precio' => '$ -2.500.000']))
            ->assertSessionHasErrors('precio');

        $this->assertEquals(300_000_000, (float) $propiedad->fresh()->precio);
    }

    public function test_rechaza_un_area_negativa(): void
    {
        $this->actingAs($this->user)
            ->post(route('propiedades.store'), $this->propiedad(['tamano' => '-85,5']))
            ->assertSessionHasErrors(['tamano' => 'El campo tamaño (m²) debe ser al menos 1.']);

        $this->assertDatabaseCount('propiedades', 0);
    }

    public function test_rechaza_un_monto_negativo_con_mensaje_en_espanol(): void
    {
        $this->actingAs($this->user)
            ->post(route('transacciones.store'), $this->transaccion(['monto_transaccion' => '-2.500.000']))
            ->assertSessionHasErrors(['monto_transaccion' => 'El campo monto debe ser al menos 1.']);

        $this->assertDatabaseCount('transacciones', 0);
    }

    public function test_al_editar_no_guarda_el_monto_negativo_como_positivo(): void
    {
        $transaccion = Transaccion::factory()->create(['monto_transaccion' => 200_000_000]);

        $this->actingAs($this->user)
            ->put(route('transacciones.update', $transaccion), [
                'propiedad_id' => $transaccion->propiedad_id,
                'cliente_id' => $transaccion->cliente_id,
                'tipo_transaccion' => $transaccion->tipo_transaccion,
                'fecha_transaccion' => $transaccion->fecha_transaccion->toDateString(),
                'monto_transaccion' => '-2.500.000',
            ])
            ->assertSessionHasErrors('monto_transaccion');

        $this->assertEquals(200_000_000, (float) $transaccion->fresh()->monto_transaccion);
    }

    public function test_el_asistente_rechaza_un_precio_negativo(): void
    {
        $this->actingAs($this->user)
            ->postJson(route('asistente.describir'), ['tipo' => 'casa', 'tamano' => 120, 'precio' => '-2.500.000'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['precio' => 'El campo precio debe ser al menos 0.']);
    }

    public function test_el_asistente_sigue_aceptando_precio_vacio_o_en_cero(): void
    {
        foreach (['', '0', null] as $precio) {
            $this->actingAs($this->user)
                ->postJson(route('asistente.describir'), ['tipo' => 'casa', 'tamano' => 120, 'precio' => $precio])
                ->assertOk();
        }
    }

    public function test_nueva_transaccion_ignora_propiedad_enviada_como_arreglo(): void
    {
        $propiedad = Propiedad::factory()->create();

        $this->actingAs($this->user)
            ->get('/transacciones/create?propiedad[]='.$propiedad->id)
            ->assertOk()
            ->assertDontSee('value="'.$propiedad->id.'" selected', false);
    }

    public function test_nueva_transaccion_sigue_preseleccionando_la_propiedad(): void
    {
        $propiedad = Propiedad::factory()->create();

        $this->actingAs($this->user)
            ->get(route('transacciones.create', ['propiedad' => $propiedad->id]))
            ->assertOk()
            ->assertSee('value="'.$propiedad->id.'" selected', false);
    }

    public function test_restablecer_contrasena_ignora_email_enviado_como_arreglo(): void
    {
        $this->get('/reset-password/token-de-prueba?email[]=ana@example.com')
            ->assertOk()
            ->assertDontSee('ana@example.com');
    }

    public function test_restablecer_contrasena_sigue_mostrando_el_email_del_enlace(): void
    {
        $this->get('/reset-password/token-de-prueba?email=ana@example.com')
            ->assertOk()
            ->assertSee('ana@example.com');
    }
}
