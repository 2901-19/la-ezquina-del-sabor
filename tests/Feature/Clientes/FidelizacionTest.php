<?php

namespace Tests\Feature\Clientes;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\HistorialPunto;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\TarjetaRegalo;
use App\Models\Usuario;
use App\Services\PuntosService;
use App\Services\TarjetaRegaloService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FidelizacionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Cliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $codigos = ['ver_clientes', 'crear_clientes', 'editar_clientes', 'emitir_tarjetas', 'ver_canjes', 'cobrar', 'crear_comanda'];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Clientes',
        ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);

        Configuracion::guardar('regla_puntos', 2);
        Configuracion::guardar('puntos_valor_usd', 0.5);

        $this->cliente = Cliente::create(['nombre' => 'Ana Ríos', 'telefono' => '0424-5551234']);
    }

    public function test_acumula_puntos_segun_la_regla_y_registra_historial(): void
    {
        $puntos = app(PuntosService::class)->acumularPuntos($this->cliente, 10.50);

        $this->assertSame(21, $puntos);
        $this->assertSame(21, (int) $this->cliente->fresh()->puntos_acumulados);
        $this->assertDatabaseHas('historial_puntos', [
            'cliente_id' => $this->cliente->id,
            'puntos_variacion' => 21,
            'tipo_operacion' => 'acumulacion',
        ]);
    }

    public function test_canje_registra_historial_y_valida_saldo(): void
    {
        $service = app(PuntosService::class);
        $service->acumularPuntos($this->cliente, 10); // 20 puntos

        $this->assertTrue($service->canjearPuntos($this->cliente->fresh(), 5));
        $this->assertFalse($service->canjearPuntos($this->cliente->fresh(), 500));
        $this->assertSame(15, (int) $this->cliente->fresh()->puntos_acumulados);
        $this->assertDatabaseHas('historial_puntos', [
            'cliente_id' => $this->cliente->id,
            'puntos_variacion' => -5,
            'tipo_operacion' => 'canje',
        ]);
    }

    public function test_emite_tarjeta_canjeando_puntos(): void
    {
        $this->cliente->update(['puntos_acumulados' => 100]);

        $tarjeta = app(TarjetaRegaloService::class)->emitir($this->cliente->fresh(), 40);

        $this->assertSame('activa', $tarjeta->estado);
        $this->assertEqualsWithDelta(20.0, (float) $tarjeta->valor_usd, 0.001);
        $this->assertEqualsWithDelta(20.0, (float) $tarjeta->saldo_usd, 0.001);
        $this->assertSame(60, (int) $this->cliente->fresh()->puntos_acumulados);
        $this->assertStringStartsWith('TRG-', $tarjeta->codigo);
    }

    public function test_emitir_tarjeta_sin_puntos_falla(): void
    {
        $this->actingAs($this->user)
            ->postJson('/tarjetas', ['cliente_id' => $this->cliente->id, 'puntos' => 10])
            ->assertStatus(422);
    }

    public function test_endpoint_emite_tarjeta_y_consulta_saldo(): void
    {
        $this->cliente->update(['puntos_acumulados' => 100]);

        $response = $this->actingAs($this->user)->postJson('/tarjetas', [
            'cliente_id' => $this->cliente->id,
            'puntos' => 10,
        ])->assertStatus(200)->assertJsonPath('success', true);

        $codigo = $response->json('data.codigo');

        $this->actingAs($this->user)
            ->getJson('/tarjetas/consultar?codigo='.$codigo)
            ->assertStatus(200)
            ->assertJsonPath('data.codigo', $codigo)
            ->assertJsonPath('data.estado', 'activa');
    }

    public function test_consulta_marca_tarjeta_vencida(): void
    {
        $tarjeta = TarjetaRegalo::create([
            'cliente_id' => $this->cliente->id,
            'codigo' => 'TRG-VENCIDA',
            'valor_usd' => 5,
            'saldo_usd' => 5,
            'estado' => 'activa',
            'fecha_emision' => now()->subMonth()->toDateString(),
            'fecha_expiracion' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($this->user)
            ->getJson('/tarjetas/consultar?codigo='.$tarjeta->codigo)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'vencida');
    }

    public function test_ficha_de_cliente_devuelve_puntos_e_historial(): void
    {
        $this->cliente->update(['puntos_acumulados' => 30]);
        app(PuntosService::class)->acumularPuntos($this->cliente->fresh(), 5);

        $this->actingAs($this->user)
            ->getJson('/clientes/'.$this->cliente->id.'/ficha')
            ->assertStatus(200)
            ->assertJsonPath('data.cliente.id', $this->cliente->id)
            ->assertJsonPath('data.puntos', 40)
            ->assertJsonPath('data.valor_puntos_usd', 20);
    }

    public function test_pago_con_tarjeta_de_regalo_descuenta_saldo(): void
    {
        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 0,
            'estado' => 'abierta',
        ]);

        $producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 10,
            'es_combo' => false,
            'activo' => true,
        ]);

        $comanda = Comanda::create([
            'jornada_id' => $jornada->id,
            'usuario_id' => $this->user->id,
            'cliente_id' => $this->cliente->id,
            'numero_correlativo' => 1,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cobrar',
            'tasa_bcv_aplicada' => 100,
            'subtotal_usd' => 10,
            'total_usd' => 10,
            'fecha_creacion' => now(),
        ]);

        $comanda->comandaDetalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario_usd' => 10,
            'subtotal_usd' => 10,
            'tipo_entrega' => 'llevar',
            'entregado' => true,
        ]);

        $this->cliente->update(['puntos_acumulados' => 100]);
        $tarjeta = app(TarjetaRegaloService::class)->emitir($this->cliente->fresh(), 10); // $5

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/cobrar", [
                'pagos' => [
                    ['metodo_pago' => 'tarjeta', 'tarjeta_regalo_id' => $tarjeta->id, 'monto_usd' => 5],
                    ['metodo_pago' => 'efectivo', 'monto_usd' => 5],
                ],
            ])
            ->assertStatus(200);

        $this->assertSame('canjeada', $tarjeta->fresh()->estado);
        $this->assertEqualsWithDelta(0.0, (float) $tarjeta->fresh()->saldo_usd, 0.001);
        $this->assertSame('cerrada', $comanda->fresh()->estado_comanda);

        // Puntos solo por lo pagado sin tarjeta: 5 USD * 2 = 10 acumulados.
        $this->assertDatabaseHas('historial_puntos', [
            'cliente_id' => $this->cliente->id,
            'comanda_id' => $comanda->id,
            'puntos_variacion' => 10,
            'tipo_operacion' => 'acumulacion',
        ]);
    }

    public function test_la_vista_de_tarjetas_abre_sin_error(): void
    {
        $this->actingAs($this->user)
            ->get('/tarjetas')
            ->assertStatus(200)
            ->assertSee('Tarjetas de regalo')
            ->assertSee('topbar-title');
    }

    public function test_tarjetas_requieren_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->getJson('/tarjetas/data')->assertStatus(403);
        $this->actingAs($usuario)->postJson('/tarjetas', ['cliente_id' => $this->cliente->id, 'puntos' => 1])->assertStatus(403);
    }

    public function test_emision_de_tarjeta_es_atomica_si_falla_la_creacion(): void
    {
        $this->cliente->update(['puntos_acumulados' => 100]);

        TarjetaRegalo::creating(function () {
            throw new \RuntimeException('fallo simulado al crear la tarjeta');
        });

        try {
            app(TarjetaRegaloService::class)->emitir($this->cliente->fresh(), 40);
            $this->fail('La emisión debió fallar.');
        } catch (\RuntimeException $e) {
            $this->assertSame('fallo simulado al crear la tarjeta', $e->getMessage());
        }

        $this->assertSame(100, (int) $this->cliente->fresh()->puntos_acumulados);
        $this->assertSame(0, TarjetaRegalo::count());
        $this->assertSame(0, HistorialPunto::where('tipo_operacion', 'canje')->count());
    }
}
