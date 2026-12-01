<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IA\ProveedorIA;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErroresDelAsistenteEnEspanolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ProveedorIA::class, new class implements ProveedorIA
        {
            public function disponible(): bool
            {
                return true;
            }

            public function texto(string $instrucciones, array $mensajes, string $contexto = '', int $maxTokens = 4000): string
            {
                return 'Hola.';
            }

            public function json(string $instrucciones, string $prompt, array $esquema, int $maxTokens = 4000): array
            {
                return [];
            }
        });
    }

    public function test_la_sesion_vencida_responde_419_en_espanol(): void
    {
        // En pruebas Laravel omite la verificación CSRF; aquí se activa como en producción.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->actingAs(User::factory()->create())
            ->postJson(route('asistente.preguntar'), ['pregunta' => 'Hola'])
            ->assertStatus(419)
            ->assertExactJson(['message' => 'Tu sesión expiró. Recarga la página e intenta de nuevo.']);
    }

    public function test_el_limite_del_asistente_responde_429_en_espanol(): void
    {
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < 15; $i++) {
            $this->postJson(route('asistente.preguntar'), ['pregunta' => 'Hola'])->assertOk();
        }

        $respuesta = $this->postJson(route('asistente.preguntar'), ['pregunta' => 'Hola'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertMatchesRegularExpression(
            '/^Hiciste demasiadas solicitudes seguidas\. Espera \d+ segundos e intenta de nuevo\.$/',
            $respuesta->json('message')
        );
    }

    public function test_las_paginas_html_conservan_su_respuesta_normal(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/ruta-que-no-existe')
            ->assertNotFound();

        $this->getJson('/ruta-que-no-existe')
            ->assertNotFound()
            ->assertJsonMissing(['message' => 'Tu sesión expiró. Recarga la página e intenta de nuevo.']);
    }
}
