<?php

namespace Tests\Feature\Impresiones;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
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
 * El ADICIONAL (plan §5.2 y §6.2) es la diferencia entre lo que ya está en el
 * papel y lo que quedó en la pantalla: si se imprimiera la comanda completa otra
 * vez, cocina prepararía dos veces lo mismo.
 */
class AdicionalCocinaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Producto $arepa;

    private Producto $refresco;

    private ImpresionService $cola;

    private TicketService $tickets;

    private string $puerto;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $role->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda', 'editar_comanda', 'anular_comanda'])->map(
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

        $this->arepa = Producto::create([
            'nombre' => 'Arepa Reina Pepiada',
            'tipo_precio' => 'definido',
            'precio_usd' => 2.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->refresco = Producto::create([
            'nombre' => 'Refresco 350ml',
            'tipo_precio' => 'definido',
            'precio_usd' => 0.75,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user);
        $this->cola = app(ImpresionService::class);
        $this->tickets = app(TicketService::class);

        $this->puerto = tempnam(sys_get_temp_dir(), 'mpt-adicional');
        Configuracion::guardar('impresora_tipo', 'serie');
        Configuracion::guardar('impresora_puerto', $this->puerto);
    }

    protected function tearDown(): void
    {
        @unlink($this->puerto);

        parent::tearDown();
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function crear(array $lineas): Comanda
    {
        $respuesta = $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Mesa 5',
            'lineas' => $lineas,
        ])->assertStatus(200)->json();

        return Comanda::findOrFail($respuesta['data']['id']);
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function editar(Comanda $comanda, array $lineas, array $otros = []): array
    {
        return $this->putJson("/comandas/{$comanda->id}", $otros + ['lineas' => $lineas])
            ->assertStatus(200)
            ->json();
    }

    private function linea(ComandaDetalle $detalle): array
    {
        return [
            'id' => $detalle->id,
            'producto_id' => $detalle->producto_id,
            'cantidad' => (int) $detalle->cantidad,
            'tipo_entrega' => $detalle->tipo_entrega,
            'nota' => $detalle->nota_producto,
        ];
    }

    private function papel(): string
    {
        $bytes = (string) file_get_contents($this->puerto);
        $sinComandos = preg_replace('/\x1b[@Ea-]\x00|\x1b[@Ea-]\x01|\x1b[@Ea-]\x02|\x1b[@t-]\x00|\x1d![\x00\x11]/', '', $bytes);

        return mb_convert_encoding(str_replace("\n\r", "\n", $sinComandos), 'UTF-8', 'CP850');
    }

    public function test_agregar_un_producto_imprime_solo_la_linea_nueva(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $this->assertSame(1, Impresion::count());

        $respuesta = $this->editar($comanda->fresh(), [
            $this->linea($comanda->comandaDetalles()->first()),
            ['producto_id' => $this->refresco->id, 'cantidad' => 2, 'tipo_entrega' => 'llevar'],
        ]);

        $this->assertSame('impresa', $respuesta['data']['impresion']['estado']);
        $this->assertStringContainsString('Adicional enviado a cocina', $respuesta['message']);

        $adicional = Impresion::latest('id')->firstOrFail();

        $this->assertSame('adicional', $adicional->tipo);
        $this->assertSame('cocina', $adicional->destino);
        $this->assertSame($comanda->id, $adicional->comanda_id);

        $texto = $this->cola->texto($adicional);

        $this->assertStringContainsString('ADICIONAL · COMANDA #001', $texto);
        $this->assertStringContainsString('2x Refresco 350ml', $texto);
        $this->assertStringContainsString('>>> LLEVAR', $texto);
        $this->assertStringNotContainsString('Arepa', $texto, 'Lo que ya está en el papel no se repite');
        $this->assertStringContainsString('********************************', $texto);
    }

    public function test_una_edicion_sin_lineas_nuevas_no_saca_papel(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $antes = Impresion::count();

        $respuesta = $this->editar($comanda->fresh(), [
            $this->linea($comanda->comandaDetalles()->firstOrFail()),
        ], ['notas_generales' => 'Solo cambió la nota general']);

        $this->assertNull($respuesta['data']['impresion']);
        $this->assertSame($antes, Impresion::count());
        $this->assertStringContainsString('actualizada.', $respuesta['message']);
    }

    public function test_aumentar_la_cantidad_imprime_la_diferencia(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 2, 'tipo_entrega' => 'llevar'],
        ]);

        $detalle = $comanda->comandaDetalles()->firstOrFail();
        $linea = $this->linea($detalle);
        $linea['cantidad'] = 5;

        $this->editar($comanda, [$linea]);

        $adicional = Impresion::latest('id')->firstOrFail();

        $this->assertSame('adicional', $adicional->tipo);
        $this->assertStringContainsString('3x Arepa Reina Pepiada', $this->cola->texto($adicional));
    }

    public function test_bajar_la_cantidad_no_imprime_nada(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 4, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $linea = $this->linea($comanda->comandaDetalles()->firstOrFail());
        $linea['cantidad'] = 1;

        $respuesta = $this->editar($comanda, [$linea]);

        $this->assertNull($respuesta['data']['impresion']);
        $this->assertSame(1, Impresion::count());
    }

    public function test_cambiar_el_tipo_de_consumo_vuelve_a_imprimir_la_linea(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $linea = $this->linea($comanda->comandaDetalles()->firstOrFail());
        $linea['tipo_entrega'] = 'llevar';

        $this->editar($comanda, [$linea]);

        $adicional = Impresion::latest('id')->firstOrFail();
        $texto = $this->cola->texto($adicional);

        $this->assertStringContainsString('2x Arepa Reina Pepiada', $texto);
        $this->assertStringContainsString('>>> LLEVAR', $texto);
        $this->assertStringNotContainsString('>>> AQUI', $texto);
    }

    public function test_dos_ediciones_seguidas_no_repite_lo_ya_anotado(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $arepa = $this->linea($comanda->comandaDetalles()->firstOrFail());

        // Primera edición: llega un refresco.
        $this->editar($comanda, [$arepa, ['producto_id' => $this->refresco->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar']]);
        $this->assertSame(2, Impresion::count());

        $refresco = $comanda->fresh()->comandaDetalles->firstWhere('producto_id', $this->refresco->id);

        // Segunda edición: same lines again, nothing new -> no extra ticket.
        $respuesta = $this->editar($comanda->fresh(), [$arepa, $this->linea($refresco)]);

        $this->assertNull($respuesta['data']['impresion']);
        $this->assertSame(2, Impresion::count());
    }

    public function test_si_el_base_quedo_pendiente_el_adicional_lleva_lo_nuevo_igualmente(): void
    {
        Configuracion::guardar('impresora_puerto', '/dev/no-hay-impresora');

        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $this->assertSame('error', Impresion::oldest('id')->firstOrFail()->estado);

        $detalle = $comanda->comandaDetalles()->firstOrFail();

        $respuesta = $this->editar($comanda, [
            $this->linea($detalle),
            ['producto_id' => $this->refresco->id, 'cantidad' => 3, 'tipo_entrega' => 'delivery', 'nota' => 'Bien frío'],
        ]);

        $adicional = Impresion::latest('id')->firstOrFail();

        $this->assertSame('adicional', $adicional->tipo);
        $this->assertStringContainsString('3x Refresco 350ml', $this->cola->texto($adicional));
        $this->assertStringContainsString('no se pudo imprimir el adicional', $respuesta['message']);
    }

    public function test_el_adicional_no_lleva_precios_ni_telefono(): void
    {
        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $this->editar($comanda, [
            $this->linea($comanda->comandaDetalles()->firstOrFail()),
            ['producto_id' => $this->refresco->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar'],
        ]);

        $texto = $this->cola->texto(Impresion::latest('id')->firstOrFail());

        $this->assertStringNotContainsString('$', $texto);
        $this->assertStringNotContainsString('Bs', $texto);
        $this->assertStringNotContainsString('TOTAL', $texto);
    }

    public function test_una_comanda_anulada_no_genera_adicional(): void
    {
        // Impresora caída: el ticket base sigue vivo en la cola y la anulación
        // debe sacarlo de allí. Lo ya impreso no se puede desimprimir.
        Configuracion::guardar('impresora_puerto', '/dev/no-hay-impresora');

        $comanda = $this->crear([
            ['producto_id' => $this->arepa->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
        ]);

        $antes = Impresion::count();

        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(200);

        $linea = $this->linea($comanda->comandaDetalles()->firstOrFail());

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => [$linea]])->assertStatus(422);

        // La base quedó cancelada en la cola y no se generó ningún adicional.
        $this->assertSame($antes, Impresion::count());
        $this->assertSame(1, Impresion::where('estado', 'cancelada')->count());
        $this->assertSame(0, Impresion::whereIn('estado', ['pendiente', 'error', 'impresa'])->count());
    }
}
