<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use App\Services\IA\ProveedorIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormatoYFiltrosDeVistasTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_el_panel_y_los_clientes_no_redondean_los_arriendos_al_millon(): void
    {
        $cliente = Cliente::factory()->create(['nombre' => 'Laura', 'tipo' => 'arrendatario']);
        Transaccion::factory()->create([
            'cliente_id' => $cliente->id,
            'tipo_transaccion' => 'arrendamiento',
            'monto_transaccion' => 1_500_000,
            'fecha_transaccion' => now(),
        ]);

        // Antes los dos mostraban "$ 2 M" para un canon de 1.500.000
        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->assertSee('$ 1,5 M')->assertDontSee('$ 2 M');
        $this->actingAs($this->user)->get(route('clientes.index'))->assertOk()->assertSee('$ 1,5 M')->assertDontSee('$ 2 M');
    }

    public function test_el_area_con_decimales_se_muestra_con_coma(): void
    {
        $propiedad = Propiedad::factory()->create(['tamano' => 85.5, 'tipo' => 'apartamento']);
        Propiedad::factory()->create(['tamano' => 1200, 'tipo' => 'apartamento']);

        // "85.5 m²" se lee en Colombia como ochocientos cincuenta y cinco
        $this->actingAs($this->user)->get(route('propiedades.index'))
            ->assertOk()->assertSee('85,5 m²')->assertSee('1.200 m²')->assertDontSee('85.5 m²');

        $this->actingAs($this->user)->get(route('propiedades.show', $propiedad))
            ->assertOk()->assertSee('85,5 m²')->assertSee('1.200 m²')->assertDontSee('85.5 m²');
    }

    public function test_la_descripcion_local_escribe_el_area_con_coma(): void
    {
        $this->app->instance(ProveedorIA::class, new ProveedorDePrueba(disponible: false));

        $this->actingAs($this->user)->postJson(route('asistente.describir'), [
            'tipo' => 'apartamento', 'ciudad' => 'Cali', 'tamano' => '85.5',
        ])->assertOk()
            ->assertJsonPath('descripcion', fn ($texto) => str_contains($texto, 'con 85,5 m² de área'));
    }

    public function test_buscar_con_enter_conserva_el_tipo_de_cliente_elegido(): void
    {
        $html = $this->actingAs($this->user)->get(route('clientes.index', ['tipo' => 'vendedor']))->assertOk()->getContent();

        // Enter en un campo de texto envía el formulario con su primer botón (el «botón por defecto»).
        // Antes era «Todos» (tipo vacío) y el filtro elegido se perdía al buscar.
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $buscador = (new \DOMXPath($dom))->query('//form[@method="GET"][.//input[@name="q"]]')->item(0);
        $this->assertNotNull($buscador);

        $primerBoton = (new \DOMXPath($dom))->query('.//button[not(@type) or @type="submit"]', $buscador)->item(0);
        $this->assertSame('tipo', $primerBoton->getAttribute('name'));
        $this->assertSame('vendedor', $primerBoton->getAttribute('value'));
    }

    public function test_una_respuesta_larga_del_asistente_no_bloquea_las_preguntas_siguientes(): void
    {
        $proveedor = new ProveedorDePrueba;
        $this->app->instance(ProveedorIA::class, $proveedor);

        // Una tabla de la cartera puede pasar de 8.000 caracteres; el chat la reenvía en el historial
        $respuestaLarga = str_repeat('| Calle 5 # 38-25 | Cali | $ 350.000.000 |'."\n", 250);
        $this->assertGreaterThan(8000, mb_strlen($respuestaLarga));

        $this->actingAs($this->user)->postJson(route('asistente.preguntar'), [
            'pregunta' => '¿Y cuál bajarías de precio?',
            'historial' => [
                ['role' => 'user', 'content' => 'Lista todas mis propiedades'],
                ['role' => 'assistant', 'content' => $respuestaLarga],
            ],
        ])->assertOk()->assertJsonPath('respuesta', 'Respuesta de prueba');

        $this->assertCount(3, $proveedor->mensajes);
        $this->assertSame(8000, mb_strlen($proveedor->mensajes[1]['content']));
    }
}

class ProveedorDePrueba implements ProveedorIA
{
    public array $mensajes = [];

    public function __construct(private bool $disponible = true) {}

    public function disponible(): bool
    {
        return $this->disponible;
    }

    public function texto(string $instrucciones, array $mensajes, string $contexto = '', int $maxTokens = 4000): string
    {
        $this->mensajes = $mensajes;

        return 'Respuesta de prueba';
    }

    public function json(string $instrucciones, string $prompt, array $esquema, int $maxTokens = 4000): array
    {
        return [];
    }
}
