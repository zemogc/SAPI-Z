<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IA\ProveedorIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatConRespuestaVaciaTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    public array $respuestas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $prueba = $this;
        $this->app->instance(ProveedorIA::class, new class($prueba) implements ProveedorIA
        {
            public function __construct(private ChatConRespuestaVaciaTest $prueba) {}

            public function disponible(): bool
            {
                return true;
            }

            public function texto(string $instrucciones, array $mensajes, string $contexto = '', int $maxTokens = 4000): string
            {
                return array_shift($this->prueba->respuestas) ?? 'Respuesta.';
            }

            public function json(string $instrucciones, string $prompt, array $esquema, int $maxTokens = 4000): array
            {
                return [];
            }
        });
    }

    public function test_una_respuesta_vacia_es_un_error_y_el_chat_sigue_funcionando(): void
    {
        // El modelo agota max_tokens antes de escribir texto: el SDK no devuelve bloques de texto.
        $this->respuestas = ["  \n", 'Tienes 3 propiedades disponibles.'];
        $this->actingAs(User::factory()->create());

        $this->postJson(route('asistente.preguntar'), ['pregunta' => 'Resume la cartera'])
            ->assertStatus(503)
            ->assertJson(['message' => 'El asistente no devolvió una respuesta. Intenta de nuevo.']);

        // asistente.js marca ese mensaje como error y no lo reenvía: el historial lleva solo la pregunta.
        $historial = [['role' => 'user', 'content' => 'Resume la cartera']];

        $this->postJson(route('asistente.preguntar'), ['pregunta' => '¿Cuántas están disponibles?', 'historial' => $historial])
            ->assertOk()
            ->assertJsonPath('respuesta', 'Tienes 3 propiedades disponibles.');
    }
}
