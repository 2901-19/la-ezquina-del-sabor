<?php

namespace Tests\Feature;

use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\CierreJornadaService;
use App\Services\ComandaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Flujo operativo completo (Fase 11): login → apertura → pedido → impresión →
 * cocina → entrega → cobro → cierre de jornada → reporte.
 */
class FlujoOperativoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $codigos = [
            'crear_comanda', 'editar_comanda', 'marcar_entrega', 'cobrar',
            'abrir_jornada', 'cierre_jornada', 'ver_reportes', 'imprimir_comanda',
            'ver_comandas',
        ];

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Operación',
        ]));
        $role->permisos()->sync($permisos->pluck('id'));

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $this->producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 8,
            'es_combo' => false,
            'activo' => true,
        ]);
    }

    public function test_flujo_operativo_de_punta_a_punta(): void
    {
        // 1. Login
        $this->post('/login', ['username' => 'recepcion', 'password' => '1234'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->user);

        // 2. Apertura de jornada
        $this->post('/jornada/abrir', ['tasa_bcv' => 818, 'monto_inicial' => 100])
            ->assertRedirect('/dashboard');

        $jornada = Jornada::where('estado', 'abierta')->firstOrFail();
        $this->assertSame(0, (int) $jornada->ultimo_numero_comanda);

        // 3. Tomar pedido
        $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Mesa 4',
            'descripcion_cliente' => 'Señora del vestido azul',
            'telefono_delivery' => '0414-1234567',
            'lineas' => [
                ['producto_id' => $this->producto->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
                ['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'delivery', 'nota' => 'sin cebolla'],
            ],
        ])->assertStatus(200);

        $comanda = Comanda::latest('id')->firstOrFail();
        $this->assertSame(1, (int) $comanda->numero_correlativo_diario);
        $this->assertSame('montar', $comanda->estado_comanda);
        $this->assertEqualsWithDelta(24.0, (float) $comanda->total_usd, 0.001);

        // 4. Impresión de la comanda de cocina
        $this->get("/comandas/{$comanda->id}/ticket")
            ->assertStatus(200)
            ->assertSee('Mesa 4')
            ->assertSee('Hamburguesa')
            ->assertSee('sin cebolla');

        // 5. Cocina: montar -> entrega
        $this->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega'])->assertStatus(200);

        // 6. Entrega parcial (primera línea)
        $primera = $comanda->comandaDetalles()->orderBy('id')->firstOrFail();
        $this->postJson("/comandas/{$comanda->id}/lineas/{$primera->id}/entregar")->assertStatus(200);
        $this->assertTrue($primera->fresh()->entregado);
        $this->assertSame('entrega', $comanda->fresh()->estado_comanda);

        // 7. Cobro con dos métodos
        $this->postJson("/comandas/{$comanda->id}/cobrar", [
            'pagos' => [
                ['metodo_pago' => 'efectivo', 'monto_usd' => 20],
                ['metodo_pago' => 'punto', 'monto_usd' => 4],
            ],
        ])->assertStatus(200);

        // 8. Entrega de la línea restante: la comanda cierra (entregada + pagada)
        $segunda = $comanda->comandaDetalles()->orderByDesc('id')->firstOrFail();
        $this->postJson("/comandas/{$comanda->id}/lineas/{$segunda->id}/entregar")->assertStatus(200);
        $this->assertSame('cerrada', $comanda->fresh()->estado_comanda);

        // 9. Ticket de venta
        $this->get("/comandas/{$comanda->id}/ticket/venta")
            ->assertStatus(200)
            ->assertSee('TOTAL');

        // 10. Cierre de jornada con cuadre
        $esperado = 100 + 20; // inicial + efectivo
        $this->postJson('/jornada/cerrar', ['monto_final' => $esperado])
            ->assertStatus(200);

        $jornada = $jornada->fresh();
        $this->assertSame('cerrada', $jornada->estado);
        $this->assertEqualsWithDelta(0.0, (float) $jornada->resumen_cierre_json['diferencia'], 0.001);

        // 11. Reporte del período
        $this->getJson('/reportes/ventas?desde='.now()->toDateString().'&hasta='.now()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('data.total_usd', 24);
    }

    public function test_el_correlativo_reinicia_en_la_siguiente_jornada(): void
    {
        $this->actingAs($this->user);

        $this->post('/jornada/abrir', ['tasa_bcv' => 818, 'monto_inicial' => 0]);

        foreach ([1, 2] as $esperado) {
            $this->postJson('/comandas', [
                'nombre_cliente_temporal' => 'Mesa '.$esperado,
                'lineas' => [['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar']],
            ])->assertStatus(200);

            $this->assertSame($esperado, (int) Comanda::latest('id')->firstOrFail()->numero_correlativo_diario);
        }

        // La jornada no se cierra con comandas abiertas: se anulan primero.
        foreach (Comanda::all() as $comanda) {
            app(ComandaService::class)->anular($comanda);
        }

        app(CierreJornadaService::class)->cerrar(Jornada::where('estado', 'abierta')->firstOrFail(), 0);

        $this->post('/jornada/abrir', ['tasa_bcv' => 900, 'monto_inicial' => 0]);

        $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Mesa nueva',
            'lineas' => [['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar']],
        ])->assertStatus(200);

        $this->assertSame(1, (int) Comanda::latest('id')->firstOrFail()->numero_correlativo_diario);
    }
}
