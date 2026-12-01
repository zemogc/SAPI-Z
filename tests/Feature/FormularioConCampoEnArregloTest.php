<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un POST con un campo escalar enviado como arreglo (email[]=x) fallaba la validación y dejaba
 * el arreglo en el old input: al volver al formulario, old('email') era un arreglo y la vista
 * daba 500 al escaparlo. Ahora el formulario se muestra con el error de validación normal.
 */
class FormularioConCampoEnArregloTest extends TestCase
{
    use RefreshDatabase;

    private function assertFormularioMuestraError(string $formulario, string $metodo, string $accion, array $datos, string $campo, string $error): void
    {
        $this->from($formulario)->{$metodo}($accion, $datos)
            ->assertRedirect($formulario)
            ->assertSessionHasErrors($campo);

        $this->get($formulario)->assertOk()->assertSee($error);
    }

    public function test_login_con_email_en_arreglo_muestra_el_error(): void
    {
        $this->assertFormularioMuestraError('/login', 'post', '/login',
            ['email' => ['ana@correo.com'], 'password' => 'secreto'],
            'email', 'El campo correo electrónico debe ser texto.');
    }

    public function test_registro_con_nombre_en_arreglo_muestra_el_error(): void
    {
        $this->assertFormularioMuestraError('/register', 'post', '/register',
            ['name' => ['Ana'], 'email' => 'ana@correo.com', 'password' => 'password', 'password_confirmation' => 'password'],
            'name', 'El campo nombre debe ser texto.');
    }

    public function test_olvido_y_restablecimiento_de_contrasena_con_email_en_arreglo_muestran_el_error(): void
    {
        $this->assertFormularioMuestraError('/forgot-password', 'post', '/forgot-password',
            ['email' => ['ana@correo.com']],
            'email', 'El campo correo electrónico debe ser un correo electrónico válido.');

        $this->assertFormularioMuestraError('/reset-password/token-de-prueba', 'post', '/reset-password',
            ['token' => 'token-de-prueba', 'email' => ['ana@correo.com'], 'password' => 'password', 'password_confirmation' => 'password'],
            'email', 'El campo correo electrónico debe ser un correo electrónico válido.');
    }

    public function test_perfil_con_nombre_en_arreglo_muestra_el_error(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertFormularioMuestraError('/profile', 'patch', '/profile',
            ['name' => ['Ana'], 'email' => 'ana@correo.com'],
            'name', 'El campo nombre debe ser texto.');
    }

    public function test_propiedad_con_direccion_en_arreglo_muestra_el_error(): void
    {
        $this->actingAs(User::factory()->create());
        $datos = ['direccion' => ['Calle 5'], 'ciudad' => ['Cali'], 'tipo' => 'casa', 'tamano' => '85', 'numero_habitaciones' => 3, 'precio' => '350.000.000', 'estado' => 'disponible'];

        $this->assertFormularioMuestraError(route('propiedades.create'), 'post', route('propiedades.store'),
            $datos, 'direccion', 'El campo dirección debe ser texto.');

        $propiedad = Propiedad::factory()->create();
        $this->assertFormularioMuestraError(route('propiedades.edit', $propiedad), 'put', route('propiedades.update', $propiedad),
            [...$datos, 'direccion' => 'Calle 5'], 'ciudad', 'El campo ciudad debe ser texto.');
    }

    public function test_cliente_con_nombre_en_arreglo_muestra_el_error(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertFormularioMuestraError(route('clientes.create'), 'post', route('clientes.store'),
            ['nombre' => ['Laura'], 'apellido' => 'Restrepo', 'telefono' => '3155551234', 'email' => ['laura@correo.com'], 'tipo' => ['comprador']],
            'nombre', 'El campo nombre debe ser texto.');
    }

    public function test_transaccion_con_campos_en_arreglo_muestra_el_error(): void
    {
        $this->actingAs(User::factory()->create());
        $propiedad = Propiedad::factory()->create();
        $cliente = Cliente::factory()->create();

        $this->assertFormularioMuestraError(route('transacciones.create'), 'post', route('transacciones.store'),
            ['propiedad_id' => [$propiedad->id], 'cliente_id' => [$cliente->id], 'tipo_transaccion' => 'venta', 'fecha_transaccion' => [now()->toDateString()], 'monto_transaccion' => ['350.000.000'], 'notas' => ['x']],
            'monto_transaccion', 'El campo monto debe ser un número.');

        // exists acepta arreglos: propiedad_id[]=<id válido> pasaba la validación y daba 500 al guardar
        $this->assertFormularioMuestraError(route('transacciones.create'), 'post', route('transacciones.store'),
            ['propiedad_id' => [$propiedad->id], 'cliente_id' => [$cliente->id], 'tipo_transaccion' => 'venta', 'fecha_transaccion' => now()->toDateString(), 'monto_transaccion' => '350.000.000'],
            'propiedad_id', 'El campo propiedad debe ser un número entero.');
        $this->assertSame(0, Transaccion::count());
    }

    public function test_asistente_sin_json_con_campo_en_arreglo_vuelve_al_formulario_con_el_error(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertFormularioMuestraError(route('propiedades.create'), 'post', route('asistente.describir'),
            ['tipo' => 'casa', 'direccion' => ['Calle 5']],
            'direccion', 'debe ser texto.');
    }

    public function test_los_campos_escalares_validos_se_conservan_en_el_formulario(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from(route('clientes.create'))->post(route('clientes.store'), [
            'nombre' => 'Laura', 'apellido' => ['Restrepo'], 'telefono' => '3155551234', 'email' => 'laura@correo.com', 'tipo' => 'comprador',
        ])->assertSessionHasErrors('apellido');

        $this->get(route('clientes.create'))->assertOk()
            ->assertSee('value="Laura"', false)
            ->assertSee('value="laura@correo.com"', false)
            ->assertSee('El campo apellido debe ser texto.');
    }
}
