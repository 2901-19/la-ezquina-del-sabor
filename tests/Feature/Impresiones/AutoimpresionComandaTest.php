<?php

namespace Tests\Feature\Impresiones;

use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Impresion;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\ImpresionService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La comanda de cocina se imprime sola al confirmarse, desde el servidor y en el
 * mismo request (plan de impresión, decisión 1 y §12.1). Si el papel no sale, el
 * pedido sigue vivo y el aviso llega al recepcionista.
 */
class AutoimpresionComandaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private TicketService $tickets;

    private ImpresionService $cola;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $role->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda'])->map(
            fn (string $codigo) => Permiso::create(['codigo' => $codigo, 'descripcion' => $codigo, 'modulo' => 'Comandas'])->id,
        )->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'caja1',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Caja 1',
            'activo' => true,
        ]);

        Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $this->producto = Producto::create([
            'nombre' => 'Arepa Reina Pepiada',
            'tipo_precio' => 'definido',
            'precio_usd' => 2.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user);
        $this->tickets = app(TicketService::class);
        $this->cola = app(ImpresionService::class);
    }

    /**
     * El papel como lo vería el cocinero: sin comandos de estilo, en UTF-8.
     */
    private function papel(string $bytes): string
    {
        $sinComandos = preg_replace('/\x1b[@Ea-]\x00|\x1b[@Ea-]\x01|\x1b[@Ea-]\x02|\x1d!\x00|\x1d!\x11/', '', $bytes);

        return mb_convert_encoding(str_replace("\n\r", "\n", $sinComandos), 'UTF-8', 'CP850');
    }

    private function crear(string $tipoEntrega = 'comer_aqui'): array
    {
        return $this->postJson('/comandas', array_filter([
            'nombre_cliente_temporal' => 'Mesa 6',
            'telefono_delivery' => $tipoEntrega === 'delivery' ? '0414-1234567' : null,
            'lineas' => [
                ['producto_id' => $this->producto->id, 'cantidad' => 2, 'tipo_entrega' => $tipoEntrega],
            ],
        ]))->assertStatus(200)->json();
    }

    private function canal(string $tipo, array $valores = []): void
    {
        Configuracion::guardar('impresora_tipo', $tipo);

        foreach ($valores as $clave => $valor) {
            Configuracion::guardar($clave, $valor);
        }
    }

    public function test_crear_la_comanda_la_imprime_en_cocina(): void
    {
        $puerto = tempnam(sys_get_temp_dir(), 'mpt-ii');

        try {
            $this->canal('serie', ['impresora_puerto' => $puerto]);

            $respuesta = $this->crear();

            $this->assertSame('impresa', $respuesta['data']['impresion']['estado']);
            $this->assertStringContainsString('Enviada a la impresora', $respuesta['message']);

            $impresion = Impresion::sole()->fresh();

            $this->assertSame('comanda', $impresion->tipo);
            $this->assertSame('cocina', $impresion->destino);
            $this->assertSame('serie', $impresion->transporte);
            $this->assertSame(0, $impresion->intentos);
            $this->assertNotNull($impresion->impresa_at);

            $papel = $this->papel((string) file_get_contents($puerto));

            $this->assertStringContainsString('COMANDA #001', $papel);
            $this->assertStringContainsString('2x Arepa Reina Pepiada', $papel);
            $this->assertStringContainsString('>>> AQUI', $papel);
        } finally {
            @unlink($puerto);
        }
    }

    public function test_sin_canal_el_pedido_se_crea_y_queda_pendiente(): void
    {
        $this->canal('ninguna');

        $respuesta = $this->crear();

        $this->assertTrue($respuesta['success']);
        $this->assertSame('pendiente', $respuesta['data']['impresion']['estado']);
        $this->assertSame('Sin canal de impresión configurado.', $respuesta['data']['impresion']['motivo']);
        $this->assertStringContainsString('Pendiente: no hay canal', $respuesta['message']);
        $this->assertDatabaseHas('comandas', ['id' => $respuesta['data']['id']]);
        $this->assertSame('pendiente', Impresion::sole()->estado);
    }

    public function test_impresora_apagada_no_revierte_el_pedido(): void
    {
        $this->canal('serie', ['impresora_puerto' => '/dev/la-mpt-ii-no-esta-conectada']);

        $respuesta = $this->crear('llevar');

        $this->assertSame(200, $respuesta['success'] ? 200 : 500);
        $this->assertSame('error', $respuesta['data']['impresion']['estado']);
        $this->assertStringContainsString('no se pudo imprimir', $respuesta['message']);
        $this->assertStringContainsString('No se pudo abrir', $respuesta['data']['impresion']['motivo']);

        $comanda = Comanda::sole();
        $impresion = Impresion::sole();

        $this->assertCount(1, $comanda->comandaDetalles);
        $this->assertSame('error', $impresion->estado);
        $this->assertSame(1, $impresion->intentos);
        $this->assertTrue($impresion->esPendiente(), 'Debe poder reintentarse desde la pantalla');
    }

    public function test_cada_comanda_crea_su_propio_documento(): void
    {
        $puerto = tempnam(sys_get_temp_dir(), 'mpt-ii');

        try {
            $this->canal('serie', ['impresora_puerto' => $puerto]);

            $primera = $this->crear()['data']['id'];
            $segunda = $this->crear()['data']['id'];

            $this->assertSame(2, Impresion::count());
            $this->assertSame(1, Impresion::where('comanda_id', $primera)->count());
            $this->assertSame(1, Impresion::where('comanda_id', $segunda)->count());

            $numeros = Impresion::orderBy('id')->pluck('documento')
                ->map(fn (array $d) => $d['lineas'][0]['texto'])->all();

            $this->assertSame(['COMANDA #001', 'COMANDA #002'], $numeros);
            $this->assertNotSame($primera, $segunda);
        } finally {
            @unlink($puerto);
        }
    }

    public function test_al_crear_no_se_encola_ningun_ticket_de_venta(): void
    {
        $this->canal('ninguna');

        $respuesta = $this->crear();

        $this->assertSame(['comanda'], Impresion::pluck('tipo')->all());
        $this->assertSame($respuesta['data']['id'], Impresion::sole()->comanda_id);
    }

    public function test_el_documento_impreso_es_el_de_cocina_sin_precios(): void
    {
        $this->canal('ninguna');

        $this->crear('delivery');

        $texto = $this->tickets->textoDocumento($this->cola->documento(Impresion::sole()));

        $this->assertStringContainsString('>>> DELIVERY', $texto);
        $this->assertStringNotContainsString('Bs', $texto);
        $this->assertStringNotContainsString('$', $texto);
        $this->assertStringNotContainsString('TOTAL', $texto);
    }
}
