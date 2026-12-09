<?php

namespace Tests\Feature\Comandas;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComandaCrudTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    private Producto $hamburguesa;

    private Producto $refresco;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $permiso = Permiso::create(['codigo' => 'crear_comanda', 'descripcion' => 'Crear comanda', 'modulo' => 'Comandas']);
        $role->permisos()->sync([$permiso->id]);

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $this->jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $categoria = Categoria::create(['nombre' => 'Comidas', 'activa' => true]);

        $this->hamburguesa = Producto::create([
            'categoria_id' => $categoria->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->refresco = Producto::create([
            'categoria_id' => $categoria->id,
            'nombre' => 'Refresco',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.25,
            'es_combo' => false,
            'activo' => true,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nombre_cliente_temporal' => 'Cliente de paso',
            'lineas' => [
                ['producto_id' => $this->hamburguesa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui', 'nota' => 'sin cebolla'],
                ['producto_id' => $this->refresco->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar'],
            ],
        ], $overrides);
    }

    public function test_crear_comanda_con_lineas_calcula_totales_y_correlativo(): void
    {
        $response = $this->actingAs($this->user)->postJson('/comandas', $this->payload());

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.numero', 1);

        $comanda = Comanda::with('comandaDetalles')->firstOrFail();

        $this->assertSame('montar', $comanda->estado_comanda);
        $this->assertSame(1, $comanda->numero_correlativo_diario);
        $this->assertSame($this->jornada->id, $comanda->jornada_id);
        $this->assertSame($this->user->id, $comanda->usuario_id);
        // 2 * 5.50 + 1 * 1.25 = 12.25
        $this->assertSame('12.25', $comanda->total_usd);
        $this->assertSame('10020.50', $comanda->total_ve);
        $this->assertSame(2, $comanda->comandaDetalles->count());
        $this->assertTrue(
            $comanda->comandaDetalles->contains(fn ($detalle) => $detalle->tipo_entrega === 'comer_aqui' && $detalle->nota_producto === 'sin cebolla')
        );
    }

    public function test_correlativo_es_incremental_y_no_se_reutiliza_al_borrar(): void
    {
        $this->actingAs($this->user)->postJson('/comandas', $this->payload())->assertStatus(200);
        $this->actingAs($this->user)->postJson('/comandas', $this->payload())->assertStatus(200);

        $segunda = Comanda::where('numero_correlativo_diario', 2)->firstOrFail();
        $segunda->delete();

        $this->actingAs($this->user)->postJson('/comandas', $this->payload())
            ->assertStatus(200)
            ->assertJsonPath('data.numero', 3);
    }

    public function test_correlativo_se_reinicia_en_cada_jornada(): void
    {
        $this->actingAs($this->user)->postJson('/comandas', $this->payload())->assertStatus(200);

        $this->jornada->update(['estado' => 'cerrada']);

        Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $this->actingAs($this->user)->postJson('/comandas', $this->payload())
            ->assertStatus(200)
            ->assertJsonPath('data.numero', 1);
    }

    public function test_no_crea_comanda_sin_jornada_abierta(): void
    {
        $this->jornada->update(['estado' => 'cerrada']);

        $this->actingAs($this->user)
            ->postJson('/comandas', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada');
    }

    public function test_requiere_al_menos_una_linea(): void
    {
        $this->actingAs($this->user)
            ->postJson('/comandas', $this->payload(['lineas' => []]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('lineas');
    }

    public function test_requiere_cliente_registrado_o_nombre_temporal(): void
    {
        $this->actingAs($this->user)
            ->postJson('/comandas', $this->payload(['nombre_cliente_temporal' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('nombre_cliente_temporal');
    }

    public function test_acepta_cliente_registrado(): void
    {
        $cliente = Cliente::create(['nombre' => 'Ana Ríos', 'telefono' => '0424-5551234']);

        $this->actingAs($this->user)
            ->postJson('/comandas', $this->payload([
                'nombre_cliente_temporal' => null,
                'cliente_id' => $cliente->id,
            ]))
            ->assertStatus(200);

        $this->assertSame($cliente->id, Comanda::firstOrFail()->cliente_id);
    }

    public function test_delivery_exige_telefono(): void
    {
        $payload = $this->payload();
        $payload['lineas'][1]['tipo_entrega'] = 'delivery';

        $this->actingAs($this->user)
            ->postJson('/comandas', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('telefono_delivery');
    }

    public function test_delivery_con_telefono_se_guarda(): void
    {
        $payload = $this->payload(['telefono_delivery' => '0414-1234567']);
        $payload['lineas'][1]['tipo_entrega'] = 'delivery';

        $this->actingAs($this->user)->postJson('/comandas', $payload)->assertStatus(200);

        $this->assertSame('0414-1234567', Comanda::firstOrFail()->telefono_delivery);
    }

    public function test_tipo_de_entrega_invalido_falla(): void
    {
        $payload = $this->payload();
        $payload['lineas'][0]['tipo_entrega'] = 'para_llevar';

        $this->actingAs($this->user)
            ->postJson('/comandas', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('lineas.0.tipo_entrega');
    }

    public function test_producto_inexistente_falla(): void
    {
        $payload = $this->payload();
        $payload['lineas'][0]['producto_id'] = 9999;

        $this->actingAs($this->user)
            ->postJson('/comandas', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('lineas.0.producto_id');
    }

    public function test_requiere_permiso_para_crear_comanda(): void
    {
        $role = Role::create(['nombre' => 'Cocinero', 'descripcion' => 'Cocina']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'cocina',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Cocina',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->postJson('/comandas', $this->payload())->assertStatus(403);
    }

    public function test_data_filtra_por_estado(): void
    {
        $this->actingAs($this->user)->postJson('/comandas', $this->payload())->assertStatus(200);
        Comanda::create([
            'jornada_id' => $this->jornada->id,
            'usuario_id' => $this->user->id,
            'tasa_bcv_aplicada' => 818,
            'numero_correlativo_diario' => 2,
            'nombre_cliente_temporal' => 'Cerrada',
            'estado_comanda' => 'cerrada',
            'total_usd' => 0,
            'total_ve' => 0,
        ]);

        $this->actingAs($this->user)
            ->getJson('/comandas/data?estado=cerrada')
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.estado_comanda', 'cerrada');
    }

    public function test_pos_carga_con_catalogo_y_carrito(): void
    {
        $this->actingAs($this->user)
            ->get('/comandas')
            ->assertStatus(200)
            ->assertSee('Nueva comanda')
            ->assertSee('Carrito')
            ->assertSee('Hamburguesa')
            ->assertSee('Crear comanda');
    }

    public function test_listado_de_pedidos_carga(): void
    {
        $this->actingAs($this->user)->get('/comandas/pedidos')->assertStatus(200);
    }
}
