<?php

namespace Tests\Feature\Jornada;

use App\Models\AbonoCredito;
use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\CierreJornadaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CierreJornadaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Encargado', 'descripcion' => 'Encargado']);
        $permisos = collect(['abrir_jornada', 'cierre_jornada'])->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Jornada',
        ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'encargado',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Encargado',
            'activo' => true,
        ]);

        $this->jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);
    }

    private function comandaConPagos(): Comanda
    {
        $comanda = Comanda::create([
            'jornada_id' => $this->jornada->id,
            'usuario_id' => $this->user->id,
            'numero_correlativo' => 1,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cerrada',
            'tasa_bcv_aplicada' => 100,
            'subtotal_usd' => 50,
            'total_usd' => 50,
            'fecha_creacion' => now(),
        ]);

        Pago::create([
            'comanda_id' => $comanda->id,
            'metodo_pago' => 'efectivo',
            'monto_usd' => 20,
            'monto_ve' => 2000,
            'fecha_pago' => now(),
        ]);

        Pago::create([
            'comanda_id' => $comanda->id,
            'metodo_pago' => 'punto',
            'monto_usd' => 30,
            'monto_ve' => 3000,
            'fecha_pago' => now(),
        ]);

        return $comanda;
    }

    public function test_resumen_calcula_ventas_por_metodo_y_efectivo_esperado(): void
    {
        $comanda = $this->comandaConPagos();

        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '0412']);
        $credito = Credito::create([
            'comanda_id' => $comanda->id,
            'cliente_id' => $cliente->id,
            'monto_total_usd' => 10,
            'saldo_pendiente_usd' => 10,
            'estado' => 'pendiente',
            'fecha_emision' => now(),
        ]);
        AbonoCredito::create([
            'credito_id' => $credito->id,
            'metodo_pago' => 'efectivo',
            'monto_usd' => 10,
            'monto_ve' => 1000,
            'tasa_bcv_aplicada' => 100,
            'fecha_abono' => now(),
        ]);

        $resumen = app(CierreJornadaService::class)->resumen($this->jornada);

        $this->assertSame(50.0, $resumen['ventas_usd']);
        $this->assertSame(20.0, $resumen['por_metodo']['efectivo']['total']);
        $this->assertSame(30.0, $resumen['por_metodo']['punto']['total']);
        $this->assertSame(10.0, $resumen['abonos_usd']);
        $this->assertSame(130.0, $resumen['efectivo_esperado']);
    }

    public function test_cierre_guarda_resumen_y_marca_la_jornada_cerrada(): void
    {
        $this->comandaConPagos();

        $response = $this->actingAs($this->user)->postJson('/jornada/cerrar', ['monto_final' => 115]);

        $response->assertStatus(200)->assertJsonPath('success', true);

        $jornada = $this->jornada->fresh();
        $this->assertSame('cerrada', $jornada->estado);
        $this->assertEqualsWithDelta(115.0, (float) $jornada->monto_final, 0.001);
        $this->assertEqualsWithDelta(-5.0, (float) $jornada->resumen_cierre_json['diferencia'], 0.001);
        $this->assertEqualsWithDelta(120.0, (float) $jornada->resumen_cierre_json['efectivo_esperado'], 0.001);
    }

    public function test_no_se_puede_cerrar_sin_jornada_abierta(): void
    {
        app(CierreJornadaService::class)->cerrar($this->jornada, 100, 100);

        $this->actingAs($this->user)
            ->postJson('/jornada/cerrar', ['monto_final' => 100])
            ->assertStatus(404);
    }

    public function test_resumen_endpoint_devuelve_el_cuadre(): void
    {
        $this->comandaConPagos();

        $this->actingAs($this->user)
            ->getJson('/jornada/cierre/resumen')
            ->assertStatus(200)
            ->assertJsonPath('data.ventas_usd', 50)
            ->assertJsonPath('data.efectivo_esperado', 120);
    }

    public function test_la_vista_de_cierre_muestra_el_resumen(): void
    {
        $this->actingAs($this->user)
            ->get('/jornada/cierre')
            ->assertStatus(200)
            ->assertSee('Cuadre de caja')
            ->assertSee('Efectivo esperado');
    }

    public function test_apertura_no_permite_dos_jornadas_abiertas(): void
    {
        $this->actingAs($this->user)
            ->post('/jornada/abrir', ['tasa_bcv' => 100, 'monto_inicial' => 50])
            ->assertSessionHasErrors('jornada');

        $this->assertSame(1, Jornada::where('estado', 'abierta')->count());
    }

    public function test_cierre_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get('/jornada/cierre')->assertStatus(403);
        $this->actingAs($usuario)->postJson('/jornada/cerrar', ['monto_final' => 10])->assertStatus(403);
    }

    public function test_no_se_puede_cerrar_con_comandas_abiertas(): void
    {
        Comanda::create([
            'jornada_id' => $this->jornada->id,
            'usuario_id' => $this->user->id,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cobrar',
            'tasa_bcv_aplicada' => 100,
            'total_usd' => 10,
            'fecha_creacion' => now(),
        ]);

        $this->actingAs($this->user)
            ->postJson('/jornada/cerrar', ['monto_final' => 100])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada');

        $this->assertSame('abierta', $this->jornada->fresh()->estado);
    }

    public function test_las_comandas_anuladas_no_bloquean_el_cierre(): void
    {
        Comanda::create([
            'jornada_id' => $this->jornada->id,
            'usuario_id' => $this->user->id,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'anulada',
            'tasa_bcv_aplicada' => 100,
            'total_usd' => 10,
            'fecha_creacion' => now(),
        ]);

        $this->actingAs($this->user)
            ->postJson('/jornada/cerrar', ['monto_final' => 100])
            ->assertStatus(200);
    }

    public function test_la_apertura_actualiza_la_tasa_del_sistema(): void
    {
        $this->jornada->update(['estado' => 'cerrada']);

        $this->actingAs($this->user)
            ->post('/jornada/abrir', ['tasa_bcv' => 950, 'monto_inicial' => 20])
            ->assertRedirect('/dashboard');

        $this->assertSame('950', Configuracion::obtener('tasa_bcv'));
        $this->assertNotNull(Configuracion::obtener('tasa_bcv_actualizada_en'));
    }
}
