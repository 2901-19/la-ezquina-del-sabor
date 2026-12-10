<?php

namespace Tests\Feature\Sistema;

use App\Models\Auditoria;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\CierreJornadaService;
use App\Services\ComandaService;
use App\Services\CreditoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permisos = collect(['ver_auditoria', 'configurar', 'cobrar', 'crear_comanda'])
            ->map(fn (string $codigo) => Permiso::create([
                'codigo' => $codigo,
                'descripcion' => $codigo,
                'modulo' => 'Sistema',
            ]));
        $role->permisos()->sync($permisos->pluck('id'));

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);

        $this->actingAs($this->user);

        $this->jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 0,
            'estado' => 'abierta',
        ]);
    }

    private function comanda(float $total = 10): Comanda
    {
        $producto = Producto::create([
            'categoria_id' => Categoria::create(['nombre' => 'Comidas', 'activa' => true])->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => $total,
            'es_combo' => false,
            'activo' => true,
        ]);

        $comanda = Comanda::create([
            'jornada_id' => $this->jornada->id,
            'usuario_id' => $this->user->id,
            'numero_correlativo' => 1,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cobrar',
            'tasa_bcv_aplicada' => 100,
            'subtotal_usd' => $total,
            'total_usd' => $total,
            'fecha_creacion' => now(),
        ]);

        $comanda->comandaDetalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario_usd' => $total,
            'tipo_entrega' => 'llevar',
            'entregado' => true,
        ]);

        return $comanda;
    }

    public function test_cobrar_registra_auditoria(): void
    {
        $comanda = $this->comanda(10);

        app(ComandaService::class)->cobrar($comanda, [
            ['metodo_pago' => 'efectivo', 'monto_usd' => 10],
        ]);

        $this->assertDatabaseHas('auditoria', [
            'usuario_id' => $this->user->id,
            'accion' => 'cobrar_comanda',
            'entidad' => 'Comanda',
            'entidad_id' => $comanda->id,
        ]);
    }

    public function test_cerrar_jornada_registra_auditoria(): void
    {
        app(CierreJornadaService::class)->cerrar($this->jornada, 0, 100);

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'cerrar_jornada',
            'entidad' => 'Jornada',
            'entidad_id' => $this->jornada->id,
        ]);
    }

    public function test_abono_de_credito_registra_auditoria(): void
    {
        $comanda = $this->comanda(10);
        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '0412']);
        $credito = Credito::create([
            'comanda_id' => $comanda->id,
            'cliente_id' => $cliente->id,
            'monto_total_usd' => 10,
            'saldo_pendiente_usd' => 10,
            'estado' => 'pendiente',
            'fecha_emision' => now(),
        ]);

        app(CreditoService::class)->registrarAbono($credito, 4, 'efectivo', 100);

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'abonar_credito',
            'entidad' => 'Credito',
            'entidad_id' => $credito->id,
        ]);
    }

    public function test_actualizar_configuracion_registra_auditoria(): void
    {
        Configuracion::guardar('tasa_bcv', 100);

        $this->postJson('/sistema/configuracion', [
            'tasa_bcv' => 120,
            'nombre_negocio' => 'La Esquina',
            'telefono_negocio' => '0412',
            'direccion_negocio' => 'Calle',
            'logo_path' => '',
            'impresora_activa' => '0',
            'impresora_nombre' => '',
            'regla_puntos' => 1,
            'puntos_valor_usd' => 0.1,
            'params_precios' => '{"margen_default":30}',
        ])->assertStatus(200);

        $this->assertDatabaseHas('auditoria', ['accion' => 'actualizar_configuracion']);
    }

    public function test_endpoint_de_auditoria_filtra_y_requiere_permiso(): void
    {
        Auditoria::create([
            'usuario_id' => $this->user->id,
            'accion' => 'cobrar_comanda',
            'entidad' => 'Comanda',
            'entidad_id' => 1,
            'datos_json' => ['total' => 10],
            'fecha' => now(),
        ]);

        $this->getJson('/sistema/auditoria/data?accion=cobrar_comanda')
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.usuario_nombre', 'Admin');

        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get('/sistema/auditoria')->assertStatus(403);
        $this->actingAs($usuario)->getJson('/sistema/auditoria/data')->assertStatus(403);
    }
}
