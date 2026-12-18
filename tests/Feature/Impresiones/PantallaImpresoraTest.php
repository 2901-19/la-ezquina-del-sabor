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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sistema → Impresora: la pantalla donde la caja se entera de que la impresora
 * está apagada y saca los papeles que quedaron en la cola.
 */
class PantallaImpresoraTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private ImpresionService $cola;

    private Comanda $comanda;

    private string $puerto;

    protected function setUp(): void
    {
        parent::setUp();

        $rol = Role::create(['nombre' => 'Administrador', 'descripcion' => 'Admin']);
        $rol->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda', 'configurar', 'ver_auditoria'])->map(
            fn (string $codigo) => Permiso::create(['codigo' => $codigo, 'descripcion' => $codigo, 'modulo' => 'Sistema'])->id,
        )->all());

        $this->admin = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Carlos Mendoza',
            'activo' => true,
        ]);

        Jornada::create([
            'usuario_apertura_id' => $this->admin->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 50,
            'estado' => 'abierta',
        ]);

        $producto = Producto::create([
            'nombre' => 'Arepa Reina Pepiada',
            'tipo_precio' => 'definido',
            'precio_usd' => 2.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $jornada = Jornada::where('estado', 'abierta')->firstOrFail();

        $this->comanda = Comanda::create([
            'jornada_id' => $jornada->id,
            'usuario_id' => $this->admin->id,
            'numero_correlativo_diario' => 1,
            'nombre_cliente_temporal' => 'Mesa 4',
            'estado_comanda' => 'montar',
            'tasa_bcv_aplicada' => 818,
            'total_usd' => 2.50,
            'total_ve' => 2045,
            'fecha_creacion' => now(),
        ]);

        $this->comanda->comandaDetalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'tipo_entrega' => 'comer_aqui',
            'precio_unitario_usd' => 2.50,
        ]);

        $this->puerto = tempnam(sys_get_temp_dir(), 'mpt-pantalla');

        $this->actingAs($this->admin);
        $this->cola = app(ImpresionService::class);
    }

    protected function tearDown(): void
    {
        @unlink($this->puerto);

        parent::tearDown();
    }

    private function canal(string $tipo = 'serie', ?string $puerto = null): void
    {
        Configuracion::guardar('impresora_tipo', $tipo);
        Configuracion::guardar('impresora_puerto', $puerto ?? $this->puerto);
    }

    public function test_la_pantalla_muestra_el_canal_y_los_contadores(): void
    {
        $this->canal();
        $this->cola->imprimirCocina($this->comanda);
        $this->canal('serie', '/dev/no-hay-nada');
        $this->cola->imprimirCocina($this->comanda->fresh());

        $this->get('/sistema/impresora')
            ->assertStatus(200)
            ->assertSee('Canal de impresión')
            ->assertSee('Puerto serie')
            ->assertSee('/dev/no-hay-nada')
            ->assertSee('Imprimir todas')
            ->assertSee('Ticket de prueba')
            ->assertSee('Impresora', false);
    }

    public function test_sin_canal_la_pantalla_lo_dice_y_enlaza_a_ajustes(): void
    {
        Configuracion::guardar('impresora_tipo', 'ninguna');
        Configuracion::guardar('impresora_puerto', '');

        $this->get('/sistema/impresora')
            ->assertStatus(200)
            ->assertSee('Sin impresora (solo pantalla)')
            ->assertSee('No hay canal de impresión')
            ->assertSee('sistema/configuracion#impresora');
    }

    public function test_la_cola_filtra_pendientes_por_tipo_y_estado(): void
    {
        $this->canal();
        $impresa = $this->cola->imprimirCocina($this->comanda);
        $pendiente = $this->cola->encolarCocina($this->comanda->fresh());

        $this->assertSame('impresa', $impresa->estado);
        $this->assertSame('pendiente', $pendiente->estado);

        $pendientes = $this->getJson('/sistema/impresora/data?pendientes=1')->assertStatus(200)->json('data');
        $this->assertCount(1, $pendientes);
        $this->assertSame('pendiente', $pendientes[0]['estado']);

        $historial = $this->getJson('/sistema/impresora/data?pendientes=0')->assertStatus(200)->json('data');
        $this->assertCount(2, $historial);

        $soloVenta = $this->getJson('/sistema/impresora/data?pendientes=0&tipo=venta')->assertStatus(200)->json('data');
        $this->assertCount(0, $soloVenta);

        $porEstado = $this->getJson('/sistema/impresora/data?pendientes=0&estado=impresa')->assertStatus(200)->json('data');
        $this->assertCount(1, $porEstado);
    }

    public function test_el_ticket_de_prueba_sale_por_el_canal(): void
    {
        $this->canal();

        $respuesta = $this->postJson('/sistema/impresora/prueba')->assertStatus(200);

        $respuesta->assertJsonPath('data.impresion.estado', 'impresa');
        $this->assertStringContainsString('salió por la impresora', $respuesta->json('message'));

        $prueba = Impresion::where('tipo', 'prueba')->sole();
        $this->assertSame('caja', $prueba->destino);
        $this->assertStringContainsString('LA ESQUINA', mb_strtoupper((string) file_get_contents($this->puerto)));
    }

    public function test_imprimir_todas_vacia_la_cola_del_dia(): void
    {
        $this->canal('serie', '/dev/no-hay-nada');

        $uno = $this->cola->imprimirCocina($this->comanda);
        $dos = $this->cola->encolarVenta($this->comanda);

        $this->assertSame('error', $uno->estado);
        $this->assertSame('pendiente', $dos->estado);

        $this->canal();

        $respuesta = $this->postJson('/impresiones/pendientes/imprimir')->assertStatus(200);

        $respuesta->assertJsonPath('data.impresa', 2)->assertJsonPath('data.fallidas', 0);

        $this->assertSame('impresa', $uno->fresh()->estado);
        $this->assertSame('impresa', $dos->fresh()->estado);
        $this->assertSame(0, Impresion::query()->pendientes()->count());
    }

    public function test_reintentar_una_pendiente_la_marca_impresa_y_no_deja_reintentarla(): void
    {
        $this->canal();

        $pendiente = $this->cola->encolarCocina($this->comanda);

        $this->postJson("/impresiones/{$pendiente->id}/reintentar")
            ->assertStatus(200)
            ->assertJsonPath('data.impresion.estado', 'impresa');

        $this->postJson("/impresiones/{$pendiente->id}/reintentar")
            ->assertStatus(422)
            ->assertJsonValidationErrors('impresion');
    }

    public function test_reintentar_un_canal_roto_devuelve_422_con_el_motivo(): void
    {
        $this->canal('serie', '/dev/no-hay-nada');

        $impresion = $this->cola->encolarCocina($this->comanda);

        $respuesta = $this->postJson("/impresiones/{$impresion->id}/reintentar")->assertStatus(422);

        $respuesta->assertJsonPath('data.impresion.estado', 'error');
        $this->assertStringContainsString('Sigue sin poder imprimir', $respuesta->json('message'));
    }

    public function test_cancelar_saca_el_trabajo_de_la_cola(): void
    {
        $this->canal();

        $impresion = $this->cola->encolarCocina($this->comanda);

        $this->postJson("/impresiones/{$impresion->id}/cancelar")
            ->assertStatus(200)
            ->assertJsonPath('message', 'Trabajo cancelado.');

        $this->assertSame('cancelada', $impresion->fresh()->estado);

        $this->postJson("/impresiones/{$impresion->id}/reintentar")->assertStatus(422);
    }

    public function test_sin_permiso_configurar_toda_la_pantalla_es_403(): void
    {
        $rol = Role::create(['nombre' => 'Cocina', 'descripcion' => 'Cocina']);
        $cocina = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'cocina1',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Ayudante',
            'activo' => true,
        ]);

        $this->canal();
        $impresion = $this->cola->encolarCocina($this->comanda);
        $this->actingAs($cocina);

        $this->get('/sistema/impresora')->assertStatus(403);
        $this->getJson('/sistema/impresora/data')->assertStatus(403);
        $this->getJson('/sistema/impresora/estado')->assertStatus(403);
        $this->postJson('/sistema/impresora/prueba')->assertStatus(403);
        $this->postJson('/impresiones/pendientes/imprimir')->assertStatus(403);
        $this->postJson("/impresiones/{$impresion->id}/reintentar")->assertStatus(403);
        $this->postJson("/impresiones/{$impresion->id}/cancelar")->assertStatus(403);

        $this->assertSame('pendiente', $impresion->fresh()->estado);
    }

    public function test_un_papel_de_una_jornada_cerrada_queda_rezagado_y_no_imprime(): void
    {
        $this->canal();

        $impresion = $this->cola->encolarCocina($this->comanda);
        $jornada = $this->comanda->jornada;
        $jornada->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);

        $esta = $this->cola->enviarAhora($impresion);

        $this->assertSame('rezagado', $esta->estado);
        $this->assertStringContainsString('quedó cerrada', (string) $esta->ultimo_error);
        $this->assertLessThanOrEqual(0, (int) $esta->intentos, 'no cuenta como intento: no se tocó el canal');
        $this->assertSame('', (string) file_get_contents($this->puerto));

        // Ya no está en la cola: "Imprimir todas" no lo va a intentar nunca.
        $this->postJson('/impresiones/pendientes/imprimir')
            ->assertStatus(200)
            ->assertJsonPath('data.impresa', 0);

        $this->assertSame('rezagado', $esta->fresh()->estado);
    }

    public function test_el_estado_json_refleja_lo_que_ve_la_pantalla(): void
    {
        $this->canal();
        $this->cola->imprimirCocina($this->comanda);
        $this->cola->encolarCocina($this->comanda->fresh());

        $estado = $this->getJson('/sistema/impresora/estado')->assertStatus(200)->json();

        $this->assertSame(1, $estado['pendientes']);
        $this->assertSame(1, $estado['impresasHoy']);
        $this->assertSame(2, $estado['totalHoy']);
        $this->assertTrue($estado['canal']['operativo']);
        $this->assertSame('serie', $estado['canal']['tipo']);
    }
}
