<?php

namespace Tests\Feature\Reportes;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReporteTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Comanda $comanda;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permisos = collect(['ver_reportes', 'exportar_reportes'])->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Reportes',
        ]));
        $role->permisos()->sync($permisos->pluck('id'));

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);

        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 0,
            'estado' => 'abierta',
        ]);

        $categoria = Categoria::create(['nombre' => 'Comidas', 'activa' => true]);
        $this->producto = Producto::create([
            'categoria_id' => $categoria->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 10,
            'es_combo' => false,
            'activo' => true,
        ]);

        $cliente = Cliente::create(['nombre' => 'Ana Ríos', 'telefono' => '0412']);
        $this->comanda = Comanda::create([
            'jornada_id' => $jornada->id,
            'usuario_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'numero_correlativo' => 1,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cerrada',
            'tasa_bcv_aplicada' => 100,
            'subtotal_usd' => 20,
            'total_usd' => 20,
            'fecha_creacion' => now(),
        ]);

        $this->comanda->comandaDetalles()->create([
            'producto_id' => $this->producto->id,
            'cantidad' => 2,
            'precio_unitario_usd' => 10,
            'tipo_entrega' => 'llevar',
            'entregado' => true,
        ]);

        $mp = MateriaPrima::create([
            'nombre' => 'Carne',
            'unidad_medida' => 'kg',
            'stock_actual' => 5,
            'stock_minimo' => 10,
            'costo_unitario_usd' => 2,
        ]);
        MovimientoInventario::create([
            'materia_prima_id' => $mp->id,
            'fecha_movimiento' => now(),
            'costo_unitario' => 2,
            'cantidad_movimiento' => 3,
            'tipo_movimiento' => 'merma',
        ]);

        Credito::create([
            'comanda_id' => $this->comanda->id,
            'cliente_id' => $cliente->id,
            'monto_total_usd' => 15,
            'saldo_pendiente_usd' => 5,
            'estado' => 'parcial',
            'fecha_emision' => now(),
        ]);
    }

    private function rango(): string
    {
        return '?desde='.now()->subDays(5)->toDateString().'&hasta='.now()->toDateString();
    }

    public function test_endpoint_de_ventas_con_comparacion(): void
    {
        $this->actingAs($this->user)
            ->getJson('/reportes/ventas'.$this->rango())
            ->assertStatus(200)
            ->assertJsonPath('data.total_usd', 20)
            ->assertJsonPath('data.comandas', 1)
            ->assertJsonPath('comparacion.ventas_usd.actual', 20);
    }

    public function test_endpoint_de_productos_y_clientes(): void
    {
        $this->actingAs($this->user)
            ->getJson('/reportes/productos'.$this->rango())
            ->assertStatus(200)
            ->assertJsonPath('data.0.producto', 'Hamburguesa')
            ->assertJsonPath('data.0.cantidad', 2)
            ->assertJsonPath('clientes.0.cliente', 'Ana Ríos');
    }

    public function test_endpoint_de_creditos_del_periodo(): void
    {
        $this->actingAs($this->user)
            ->getJson('/reportes/creditos'.$this->rango())
            ->assertStatus(200)
            ->assertJsonPath('data.total_otorgado', 15)
            ->assertJsonPath('data.total_abonado', 10)
            ->assertJsonPath('data.total_pendiente', 5);
    }

    public function test_endpoint_de_inventario_valorizado(): void
    {
        $this->actingAs($this->user)
            ->getJson('/reportes/inventario')
            ->assertStatus(200)
            ->assertJsonPath('data.0.materia', 'Carne')
            ->assertJsonPath('data.0.valor_usd', 10)
            ->assertJsonPath('data.0.estado', 'critico');
    }

    public function test_exportacion_excel_es_real(): void
    {
        $response = $this->actingAs($this->user)
            ->get('/reportes/exportar/ventas'.$this->rango().'&formato=excel');

        $response->assertStatus(200);
        $this->assertStringContainsString('spreadsheet', $response->headers->get('content-type'));
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_exportacion_pdf_es_real(): void
    {
        $response = $this->actingAs($this->user)
            ->get('/reportes/exportar/mermas'.$this->rango().'&formato=pdf');

        $response->assertStatus(200);
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_reporte_desconocido_devuelve_404(): void
    {
        $this->actingAs($this->user)
            ->get('/reportes/exportar/inventario-fantasma')
            ->assertStatus(404);
    }

    public function test_rango_invalido_es_rechazado(): void
    {
        $this->actingAs($this->user)
            ->getJson('/reportes/ventas?desde=2026-05-10&hasta=2026-05-01')
            ->assertStatus(422);
    }

    public function test_reportes_requieren_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->getJson('/reportes/ventas')->assertStatus(403);
        $this->actingAs($usuario)->get('/reportes/exportar/ventas')->assertStatus(403);
    }
}
