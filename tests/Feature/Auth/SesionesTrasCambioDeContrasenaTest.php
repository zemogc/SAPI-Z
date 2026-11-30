<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Cambiar o restablecer la contraseña no cerraba las demás sesiones: un equipo perdido o una
 * sesión robada seguía entrando mientras tuviera actividad. (La cookie "recordarme" ya la invalida
 * el guard de Laravel 12, que compara el hash de la contraseña guardado en ella.)
 */
class SesionesTrasCambioDeContrasenaTest extends TestCase
{
    use RefreshDatabase;

    /** Otro equipo: guard y sesión vacíos. */
    private function otroEquipo(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    public function test_la_sesion_abierta_en_otro_equipo_se_cierra_al_restablecer_la_contrasena(): void
    {
        $user = User::factory()->create();

        // Equipo B (perdido o con la sesión robada): inicia sesión y trabaja
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get(route('clientes.index'))->assertOk();
        $sesionEquipoB = session()->all();

        // Equipo A: la persona restablece su contraseña con el enlace del correo
        $this->otroEquipo();
        $this->post('/reset-password', [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        // El equipo B vuelve con su sesión de antes
        $this->otroEquipo();
        $this->withSession($sesionEquipoB)->get(route('clientes.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_la_sesion_abierta_en_otro_equipo_se_cierra_al_cambiar_la_contrasena_en_el_perfil(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get(route('clientes.index'))->assertOk();
        $sesionEquipoB = session()->all();

        $this->otroEquipo();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->from(route('profile.edit'))->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])->assertSessionHasNoErrors();

        $this->otroEquipo();
        $this->withSession($sesionEquipoB)->get(route('clientes.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_quien_cambia_su_contrasena_sigue_con_la_sesion_abierta(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('clientes.index'))->assertOk();

        $this->from(route('profile.edit'))->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'nueva-clave-segura',
            'password_confirmation' => 'nueva-clave-segura',
        ])->assertSessionHasNoErrors();

        $this->get(route('clientes.index'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }
}
