<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\ComandaService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Concurrencia y rendimiento del correlativo de comandas (Fase 11).
 */
class ConcurrenciaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permiso = Permiso::create(['codigo' => 'crear_comanda', 'descripcion' => 'Crear', 'modulo' => 'Comandas']);
        $role->permisos()->sync([$permiso->id]);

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
            'ultimo_numero_comanda' => 0,
        ]);

        $this->producto = Producto::create([
            'categoria_id' => Categoria::create(['nombre' => 'Comidas', 'activa' => true])->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5,
            'es_combo' => false,
            'activo' => true,
        ]);
    }

    public function test_los_correlativos_son_unicos_y_el_bloque_es_rapido(): void
    {
        $service = app(ComandaService::class);
        $total = 25;

        $inicio = microtime(true);

        for ($i = 0; $i < $total; $i++) {
            $service->crearComandaConLineas(
                ['usuario_id' => $this->user->id, 'nombre_cliente_temporal' => 'Mesa '.$i],
                [['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar']],
            );
        }

        $duracion = microtime(true) - $inicio;

        $correlativos = Comanda::orderBy('id')->pluck('numero_correlativo_diario')->all();

        $this->assertCount($total, $correlativos);
        $this->assertSame(range(1, $total), array_map('intval', $correlativos));
        $this->assertSame($total, (int) $this->jornada->fresh()->ultimo_numero_comanda);
        $this->assertLessThan(2.0, $duracion, 'Crear '.$total.' comandas tardó '.round($duracion, 2).' s.');
    }

    public function test_el_correlativo_no_se_reutiliza_al_eliminar(): void
    {
        $service = app(ComandaService::class);

        $data = ['usuario_id' => $this->user->id, 'nombre_cliente_temporal' => 'Mesa'];
        $lineas = [['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar']];

        $service->crearComandaConLineas($data, $lineas);
        $segunda = $service->crearComandaConLineas($data, $lineas);
        $segunda->delete();

        $tercera = $service->crearComandaConLineas($data, $lineas);

        $this->assertSame(3, (int) $tercera->numero_correlativo_diario);
    }

    public function test_el_indice_unico_impide_duplicar_el_correlativo_en_la_jornada(): void
    {
        $this->expectException(QueryException::class);

        foreach ([1, 1] as $numero) {
            Comanda::create([
                'jornada_id' => $this->jornada->id,
                'usuario_id' => $this->user->id,
                'numero_correlativo' => $numero,
                'numero_correlativo_diario' => $numero,
                'estado_comanda' => 'montar',
                'tasa_bcv_aplicada' => 100,
                'subtotal_usd' => 5,
                'total_usd' => 5,
                'fecha_creacion' => now(),
            ]);
        }
    }
}
