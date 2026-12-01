<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * El registro y el perfil exigen el correo en minúsculas, pero SQLite compara texto distinguiendo
 * mayúsculas: "Ana@Correo.co" no encontraba a "ana@correo.co" al entrar ni al pedir el enlace.
 */
class CorreoSinDistinguirMayusculasTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicia_sesion_con_el_correo_escrito_con_mayusculas(): void
    {
        $user = User::factory()->create(['email' => 'ana@correo.co']);

        $this->post('/login', ['email' => ' Ana@Correo.CO ', 'password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_pide_el_enlace_de_recuperacion_con_el_correo_en_mayusculas(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@correo.co']);

        $this->post('/forgot-password', ['email' => 'Ana@Correo.co'])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
    }
}
