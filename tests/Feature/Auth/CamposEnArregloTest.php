<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Contraseñas, token y correo enviados como arreglo (password[]=x) llegaban a password_verify()
 * o mb_strtolower() y daban 500; ahora son un error de validación y nada cambia.
 */
class CamposEnArregloTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmar_contrasena_con_arreglo_es_error_de_validacion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/confirm-password')
            ->post('/confirm-password', ['password' => ['password']])
            ->assertRedirect('/confirm-password')
            ->assertSessionHasErrors('password');

        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_cambiar_contrasena_con_la_actual_en_arreglo_es_error_de_validacion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => ['password'],
                'password' => 'nueva-clave-segura',
                'password_confirmation' => 'nueva-clave-segura',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_eliminar_la_cuenta_con_contrasena_en_arreglo_es_error_de_validacion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile', ['password' => ['password']])
            ->assertRedirect('/profile')
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotNull($user->fresh());
        $this->assertAuthenticatedAs($user);
    }

    public function test_restablecer_con_token_en_arreglo_es_error_de_validacion(): void
    {
        $user = User::factory()->create();
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email, 'token' => Hash::make('token-valido'), 'created_at' => now(),
        ]);

        $this->from('/reset-password/token-valido')
            ->post('/reset-password', [
                'token' => ['token-valido'],
                'email' => $user->email,
                'password' => 'nueva-clave-segura',
                'password_confirmation' => 'nueva-clave-segura',
            ])
            ->assertRedirect('/reset-password/token-valido')
            ->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_perfil_con_correo_en_arreglo_es_error_de_validacion(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->patch('/profile', ['name' => 'Otro nombre', 'email' => ['otro@example.com']])
            ->assertRedirect('/profile')
            ->assertSessionHasErrors('email');

        $this->assertSame($user->email, $user->refresh()->email);
    }

    public function test_registro_con_correo_en_arreglo_es_error_de_validacion(): void
    {
        $this->from('/register')
            ->post('/register', [
                'name' => 'Nueva persona',
                'email' => ['nueva@example.com'],
                'password' => 'nueva-clave-segura',
                'password_confirmation' => 'nueva-clave-segura',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
