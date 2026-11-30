<?php

namespace Tests\Feature;

use App\Models\Propiedad;
use App\Models\Transaccion;
use App\Models\User;
use App\Services\IA\ProveedorIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExportacionYAsistenteRobustosTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /**
     * Proveedor doble: nunca llama a la API y devuelve el JSON indicado tal cual.
     */
    private function proveedorConJson(array $json, bool $disponible = true): void
    {
        $this->app->instance(ProveedorIA::class, new class($json, $disponible) implements ProveedorIA
        {
            public function __construct(private array $json, private bool $disponible) {}

            public function disponible(): bool
            {
                return $this->disponible;
            }

            public function texto(string $instrucciones, array $mensajes, string $contexto = '', int $maxTokens = 4000): string
            {
                return 'Texto de prueba';
            }

            public function json(string $instrucciones, string $prompt, array $esquema, int $maxTokens = 4000): array
            {
                return $this->json;
            }
        });
    }

    private function crearComparables(): void
    {
        foreach ([80 => 400_000_000, 100 => 520_000_000, 120 => 600_000_000] as $tamano => $precio) {
            Propiedad::factory()->create(['tipo' => 'apartamento', 'ciudad' => 'Cali', 'tamano' => $tamano, 'precio' => $precio]);
        }
    }

    public function test_el_csv_no_se_descuadra_con_una_barra_invertida_antes_de_una_comilla(): void
    {
        $notas = 'Ver carpeta \"Escrituras\"; firmado';
        Transaccion::factory()->create(['notas' => $notas]);

        $csv = $this->actingAs($this->user)->get(route('transacciones.exportar'))->assertOk()->streamedContent();

        // Excel y los lectores RFC 4180 no tratan "\" como escape: solo "" es una comilla literal
        $filas = array_map(
            fn ($linea) => str_getcsv($linea, ';', '"', ''),
            preg_split('/\r?\n/', trim(substr($csv, 3)))
        );

        $this->assertCount(2, $filas);
        $this->assertCount(9, $filas[1]);
        $this->assertSame($notas, $filas[1][8]);
    }

    public static function respuestasFueraDelEsquema(): array
    {
        return [
            'objeto vacío' => [[]],
            'sin explicación' => [['minimo' => 480_000_000, 'sugerido' => 500_000_000, 'maximo' => 520_000_000]],
            'texto en vez de número' => [['minimo' => 'cuatrocientos', 'sugerido' => 500_000_000, 'maximo' => 520_000_000, 'explicacion' => 'x']],
            'cifra nula' => [['minimo' => 480_000_000, 'sugerido' => null, 'maximo' => 520_000_000, 'explicacion' => 'x']],
            'cifra desbordada' => [['minimo' => 480_000_000, 'sugerido' => 1e30, 'maximo' => 520_000_000, 'explicacion' => 'x']],
        ];
    }

    #[DataProvider('respuestasFueraDelEsquema')]
    public function test_una_estimacion_de_ia_fuera_del_esquema_es_un_aviso_y_no_un_500(array $respuesta): void
    {
        $this->proveedorConJson($respuesta);
        $this->crearComparables();

        $this->actingAs($this->user)->postJson(route('asistente.estimar'), [
            'tipo' => 'apartamento', 'ciudad' => 'Cali', 'tamano' => 100,
        ])->assertStatus(503)->assertJson(['message' => 'La respuesta del asistente no tuvo el formato esperado. Intenta de nuevo.']);
    }

    public function test_el_asistente_rechaza_un_area_mayor_que_la_del_formulario(): void
    {
        $this->proveedorConJson([], disponible: false);
        $this->crearComparables();

        foreach (['estimar', 'describir'] as $accion) {
            $this->actingAs($this->user)->postJson(route("asistente.{$accion}"), [
                'tipo' => 'apartamento', 'ciudad' => 'Cali', 'tamano' => '1e15',
            ])->assertUnprocessable()->assertJsonValidationErrors(['tamano']);
        }

        $this->actingAs($this->user)->postJson(route('asistente.estimar'), [
            'tipo' => 'apartamento', 'ciudad' => 'Cali', 'tamano' => 100000,
        ])->assertOk()->assertJsonPath('sugerido', 500_000_000_000);
    }
}
