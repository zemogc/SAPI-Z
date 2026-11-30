<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use App\Services\IA\ClaudeProveedor;
use App\Services\IA\ProveedorIA;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\TransporteFalso;

// ProveedorFalso y TransporteFalso viven en esos archivos; se cargan aquí para poder correr esta prueba sola.
require_once __DIR__.'/AsistenteTest.php';
require_once __DIR__.'/../Unit/ClaudeProveedorTest.php';

/**
 * Texto que no es UTF-8 válido ("Cal\xED", Latin-1) se guardaba tal cual. Con un solo registro
 * así, el JSON de las gráficas del panel quedaba vacío (json_encode devolvía false) y cada
 * pregunta al asistente de IA daba 500 (el SDK codifica la cartera con JSON_THROW_ON_ERROR).
 */
class TextoNoUtf8Test extends TestCase
{
    use RefreshDatabase;

    private const LATIN1 = "Cal\xED";

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_crear_propiedad_con_texto_no_utf8_es_error_de_validacion(): void
    {
        $this->actingAs($this->user)
            ->from(route('propiedades.create'))
            ->post(route('propiedades.store'), [
                'direccion' => 'Calle 5 # 10-20', 'ciudad' => self::LATIN1, 'tipo' => 'casa', 'tamano' => '120',
                'numero_habitaciones' => 3, 'precio' => '450.000.000', 'estado' => 'disponible',
            ])
            ->assertRedirect(route('propiedades.create'))
            ->assertSessionHasErrors('ciudad');

        $this->assertSame(0, Propiedad::count());
    }

    public function test_editar_cliente_o_transaccion_con_texto_no_utf8_es_error_de_validacion(): void
    {
        $cliente = Cliente::factory()->create(['nombre' => 'Ana']);
        $transaccion = Transaccion::factory()->create(['notas' => 'Pago de contado']);

        $this->actingAs($this->user)
            ->put(route('clientes.update', $cliente), [
                'nombre' => "Mar\xEDa", 'apellido' => 'Pérez', 'telefono' => '3001234567', 'email' => 'maria@example.com', 'tipo' => 'comprador',
            ])
            ->assertSessionHasErrors('nombre');

        $this->actingAs($this->user)
            ->put(route('transacciones.update', $transaccion), [
                'propiedad_id' => $transaccion->propiedad_id, 'cliente_id' => $transaccion->cliente_id, 'tipo_transaccion' => 'venta',
                'fecha_transaccion' => '2026-01-15', 'monto_transaccion' => '100.000.000', 'notas' => "Se pag\xF3 en efectivo",
            ])
            ->assertSessionHasErrors('notas');

        $this->assertSame('Ana', $cliente->refresh()->nombre);
        $this->assertSame('Pago de contado', $transaccion->refresh()->notas);
    }

    public function test_el_asistente_responde_422_con_texto_no_utf8(): void
    {
        $this->app->instance(ProveedorIA::class, new ProveedorFalso(disponible: false));

        // Por formulario (en JSON esos bytes ni siquiera se decodifican)
        $this->actingAs($this->user)
            ->post(route('asistente.preguntar'), ['pregunta' => '¿Cuántas casas hay en '.self::LATIN1.'?'], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pregunta');

        $this->actingAs($this->user)
            ->post(route('asistente.describir'), [
                'tipo' => 'casa', 'tamano' => '120', 'ciudad' => self::LATIN1,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ciudad');
    }

    public function test_un_registro_antiguo_no_utf8_no_vacia_los_datos_de_las_graficas(): void
    {
        // Guardado antes de la validación (o por otra vía): no debe romper el panel
        Propiedad::factory()->create(['ciudad' => self::LATIN1, 'tamano' => 100, 'precio' => 300_000_000]);

        $html = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();

        preg_match('#<script type="application/json" id="dashboard-data">(.*?)</script>#s', $html, $bloque);
        $datos = json_decode(trim($bloque[1] ?? ''), true);

        $this->assertIsArray($datos, 'El JSON de las gráficas quedó vacío o inválido');
        $this->assertSame(["Cal\u{FFFD}" => 3_000_000.0], array_map('floatval', $datos['precioM2']));
    }

    public function test_un_registro_antiguo_no_utf8_no_rompe_el_chat_con_ia(): void
    {
        Propiedad::factory()->create(['ciudad' => self::LATIN1]);

        $transporte = new TransporteFalso(new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => 'Hay una casa.']],
            'stop_reason' => 'end_turn', 'stop_sequence' => null, 'stop_details' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])));
        $cliente = new Client(apiKey: 'clave-de-prueba', requestOptions: ['transporter' => $transporte, 'maxRetries' => 0]);
        $this->app->instance(ProveedorIA::class, new ClaudeProveedor('clave-de-prueba', 'claude-opus-5-5', 'low', $cliente));

        $this->actingAs($this->user)
            ->postJson(route('asistente.preguntar'), ['pregunta' => '¿Cuántas casas hay?'])
            ->assertOk()
            ->assertJsonPath('respuesta', 'Hay una casa.');

        $cuerpo = json_decode((string) $transporte->peticion->getBody(), true);
        $this->assertStringContainsString(mb_scrub(self::LATIN1, 'UTF-8'), $cuerpo['system'][1]['text']);
    }
}
