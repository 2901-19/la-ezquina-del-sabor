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
use App\Services\DocumentoTicket;
use App\Services\ImpresionService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La cola de impresión guarda el documento tal como se imprimió: los reintentos
 * y las reimpresiones no dependen del estado actual de la comanda.
 */
class ImpresionColaTest extends TestCase
{
    use RefreshDatabase;

    private ImpresionService $cola;

    private TicketService $tickets;

    private Comanda $comanda;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        Configuracion::guardar('nombre_negocio', 'La Esquina del Sabor');
        Configuracion::guardar('ancho_papel', '58');

        $this->tickets = app(TicketService::class);
        $this->cola = app(ImpresionService::class);

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $permisos = collect(['crear_comanda', 'imprimir_comanda', 'editar_comanda'])
            ->map(fn (string $codigo) => Permiso::create([
                'codigo' => $codigo,
                'descripcion' => $codigo,
                'modulo' => 'Comandas',
            ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion-cola',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        Jornada::create([
            'usuario_apertura_id' => $usuario->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $this->actingAs($usuario);

        $this->producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Pedro Pérez',
            'lineas' => [
                ['producto_id' => $this->producto->id, 'cantidad' => 2, 'tipo_entrega' => 'llevar'],
            ],
        ])->assertStatus(200);

        $this->comanda = Comanda::firstOrFail();
    }

    public function test_encolar_la_comanda_deja_una_pendiente_de_cocina(): void
    {
        $impresion = $this->cola->encolarCocina($this->comanda);

        $this->assertNotNull($impresion);
        $this->assertSame('comanda', $impresion->tipo);
        $this->assertSame('cocina', $impresion->destino);
        $this->assertSame('pendiente', $impresion->estado);
        $this->assertFalse($impresion->duplicado);
        $this->assertSame($this->comanda->id, $impresion->comanda_id);
        $this->assertNotEmpty($impresion->documento['lineas']);
    }

    public function test_la_venta_se_encola_para_caja(): void
    {
        $impresion = $this->cola->encolarVenta($this->comanda);

        $this->assertSame('venta', $impresion->tipo);
        $this->assertSame('caja', $impresion->destino);
        $this->assertStringContainsString('TOTAL Bs', $this->cola->texto($impresion));
    }

    public function test_el_snapshot_conserva_el_ancho_del_papel(): void
    {
        $impresion = $this->cola->encolarCocina($this->comanda);

        // El negocio pasa a papel de 80 mm: lo encolado antes sigue a 32.
        Configuracion::guardar('ancho_papel', '80');

        $this->assertSame(42, $this->tickets->ancho());
        $this->assertSame(32, $impresion->documento['ancho']);

        foreach (explode("\n", $this->cola->texto($impresion)) as $linea) {
            $this->assertLessThanOrEqual(32, mb_strlen($linea), "línea fuera de ancho: {$linea}");
        }
    }

    public function test_reimprimir_copia_el_documento_original_con_sello_duplicado(): void
    {
        $original = $this->cola->encolarCocina($this->comanda);

        $this->producto->update(['nombre' => 'Hamburguesa especial de la casa']);
        $this->comanda->comandaDetalles()->create([
            'producto_id' => $this->producto->id,
            'cantidad' => 1,
            'tipo_entrega' => 'comer_aqui',
            'precio_unitario_usd' => 9.99,
        ]);

        $duplicado = $this->cola->reimprimir($original);

        $this->assertNotNull($duplicado);
        $this->assertTrue($duplicado->duplicado);
        $this->assertSame('pendiente', $duplicado->estado);
        $lineas = $duplicado->documento['lineas'];
        $sello = 0;

        foreach ($lineas as $i => $linea) {
            if (($linea['tipo'] ?? '') === 'sello') {
                $sello = $i;
            }
        }

        // El sello va tras el encabezado: el número sigue siendo lo primero que
        // lee cocina, y sin el sello el documento es idéntico al original.
        $this->assertSame(2, $sello);
        $this->assertSame('destacado', $lineas[0]['tipo']);
        $this->assertMatchesRegularExpression('/^DUPLICADO \d{2}:\d{2}$/', $lineas[$sello]['texto']);
        $this->assertSame($original->documento['lineas'], array_merge(array_slice($lineas, 0, $sello), array_slice($lineas, $sello + 1)));

        $texto = $this->cola->texto($duplicado);
        $this->assertStringContainsString('DUPLICADO', $texto);
        $this->assertStringContainsString('2x Hamburguesa', $texto);
        $this->assertStringNotContainsString('especial de la casa', $texto);
    }

    public function test_marcar_error_y_reintentar(): void
    {
        $impresion = $this->cola->encolarCocina($this->comanda);

        $this->cola->marcarError($impresion, 'La impresora no responde');

        $impresion->refresh();
        $this->assertSame('error', $impresion->estado);
        $this->assertSame(1, $impresion->intentos);
        $this->assertSame('La impresora no responde', $impresion->ultimo_error);

        $this->cola->reintentar($impresion);
        $this->assertSame('pendiente', $impresion->refresh()->estado);
        $this->assertNull($impresion->ultimo_error);

        $this->cola->marcarImpresa($impresion, 'serie');
        $impresion->refresh();
        $this->assertSame('impresa', $impresion->estado);
        $this->assertSame('serie', $impresion->transporte);
        $this->assertNotNull($impresion->impresa_at);
        $this->assertFalse($impresion->esPendiente());
    }

    public function test_pendientes_incluyen_las_que_fallaron(): void
    {
        $ok = $this->cola->encolarCocina($this->comanda);
        $fallback = $this->cola->encolarVenta($this->comanda);
        $this->cola->marcarError($fallback, 'Papel atascado');

        $otra = $this->cola->encolarPrueba();
        $this->cola->marcarImpresa($otra, 'red');

        $pendientes = $this->cola->pendientes()->pluck('id')->all();

        $this->assertContains($ok->id, $pendientes);
        $this->assertContains($fallback->id, $pendientes);
        $this->assertNotContains($otra->id, $pendientes);
    }

    public function test_cancelar_pendientes_deja_intactas_las_ya_impresas(): void
    {
        $pendiente = $this->cola->encolarCocina($this->comanda);
        $impresa = $this->cola->encolarVenta($this->comanda);
        $this->cola->marcarImpresa($impresa, 'serie');

        $canceladas = $this->cola->cancelarPendientes($this->comanda);

        $this->assertSame('cancelada', $pendiente->refresh()->estado);
        $this->assertSame('impresa', $impresa->refresh()->estado);
        $this->assertGreaterThanOrEqual(1, $canceladas);
        $this->assertSame(0, Impresion::query()->where('comanda_id', $this->comanda->id)
            ->whereIn('estado', ['pendiente', 'error'])->count());
    }

    public function test_la_cola_nunca_interrumpe_la_operacion(): void
    {
        $documento = (new DocumentoTicket)->titulo('Prueba')->ancho(32);

        // Un valor fuera del check de la base de datos no debe lanzar: devuelve
        // null y deja constancia en el log.
        $this->assertNull($this->cola->encolarDocumento($documento, 'no_existe', null, 'caja', null));
    }
}
