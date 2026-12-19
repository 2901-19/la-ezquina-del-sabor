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
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El ticket de venta es el único papel que ve el cliente: va en bolívares y sin
 * tasa (§6.4), y un cobro que no salda sale como recibo de abono (§6.5).
 */
class TicketVentaBolivaresTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $caja;

    private ImpresionService $cola;

    private TicketService $tickets;

    private Producto $arepa;

    private Producto $refresco;

    private string $puerto;

    protected function setUp(): void
    {
        parent::setUp();

        $rol = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $rol->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda', 'editar_comanda', 'cobrar'])->map(
            fn (string $codigo) => Permiso::create(['codigo' => $codigo, 'descripcion' => $codigo, 'modulo' => 'Comandas'])->id,
        )->all());

        $this->caja = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'caja1',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Caja 1',
            'activo' => true,
        ]);

        Jornada::create([
            'usuario_apertura_id' => $this->caja->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 800.00,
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

        $this->actingAs($this->caja);
        $this->cola = app(ImpresionService::class);
        $this->tickets = app(TicketService::class);

        $this->puerto = tempnam(sys_get_temp_dir(), 'mpt-venta');
        Configuracion::guardar('impresora_tipo', 'serie');
        Configuracion::guardar('impresora_puerto', $this->puerto);
    }

    protected function tearDown(): void
    {
        @unlink($this->puerto);

        parent::tearDown();
    }

    private function crear(): Comanda
    {
        $respuesta = $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'María Pérez',
            'lineas' => [
                ['producto_id' => $this->arepa->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
                ['producto_id' => $this->refresco->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar'],
            ],
        ])->assertStatus(200)->json();

        return Comanda::with('comandaDetalles', 'pagos')->findOrFail($respuesta['data']['id']);
    }

    /**
     * @param  list<float>  $montos
     */
    private function cobrar(Comanda $comanda, array $montos, ?bool $imprimir = true): array
    {
        $pagos = [];

        foreach ($montos as $monto) {
            $pagos[] = ['metodo_pago' => 'efectivo', 'monto_usd' => $monto];
        }

        $cuerpo = ['pagos' => $pagos];

        if ($imprimir !== null) {
            $cuerpo['imprimir'] = $imprimir;
        }

        return $this->postJson("/comandas/{$comanda->id}/cobrar", $cuerpo)->assertStatus(200)->json();
    }

    private function papel(): string
    {
        $bytes = (string) file_get_contents($this->puerto);
        $sinComandos = preg_replace('/\x1b[@Ea-]\x00|\x1b[@Ea-]\x01|\x1b[@Ea-]\x02|\x1b[@t-]\x00|\x1d![\x00\x11]/', '', $bytes);

        return mb_convert_encoding(str_replace("\n\r", "\n", $sinComandos), 'UTF-8', 'CP850');
    }

    public function test_el_ticket_no_imprime_dolares_ni_tasa(): void
    {
        $comanda = $this->crear();

        $this->cobrar($comanda, [(float) $comanda->total_usd]);

        $venta = Impresion::where('tipo', 'venta')->sole();
        $texto = $this->cola->texto($venta);

        $this->assertSame('caja', $venta->destino);
        $this->assertSame('impresa', $venta->estado);
        $this->assertStringContainsString('TOTAL Bs', $texto);
        $this->assertStringContainsString('María Pérez', $texto);

        foreach (['USD', 'Tasa', '$', 'BCV'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $texto, "el ticket no debe mostrar {$prohibido}");
        }
    }

    public function test_los_importes_usan_separadores_venezolanos(): void
    {
        $comanda = $this->crear();

        $this->cobrar($comanda, [(float) $comanda->total_usd]);

        $texto = $this->cola->texto(Impresion::where('tipo', 'venta')->sole());

        $total = (int) preg_match('/TOTAL Bs\s+\d{1,3}(\.\d{3})*,\d{2}/', $texto);

        $this->assertSame(1, $total, "total en formato 1.234,56: {$texto}");
    }

    public function test_las_lineas_suman_el_total_del_ticket(): void
    {
        $comanda = $this->crear();

        $this->cobrar($comanda, [(float) $comanda->total_usd]);

        $lineas = $this->cola->documento(Impresion::where('tipo', 'venta')->sole())->lineas();

        $suma = 0.0;
        $total = null;

        foreach ($lineas as $linea) {
            if (($linea['tipo'] ?? '') === 'item') {
                $suma = round($suma + (float) str_replace(['.', ','], ['', '.'], (string) $linea['monto']), 2);
            }

            if (($linea['tipo'] ?? '') === 'total' && ($linea['etiqueta'] ?? '') === 'TOTAL Bs') {
                $total = (float) str_replace(['.', ','], ['', '.'], (string) $linea['valor']);
            }
        }

        $this->assertNotNull($total);
        $this->assertSame($total, $suma, 'la suma de las líneas debe cerrar con el total impreso');
    }

    public function test_un_cobro_parcial_imprime_el_recibo_de_abono(): void
    {
        $comanda = $this->crear();
        $parcial = round((float) $comanda->total_usd / 2, 2);

        $this->cobrar($comanda, [$parcial]);

        $abono = Impresion::where('tipo', 'venta')->sole();
        $texto = $this->cola->texto($abono);

        $this->assertStringContainsString('ABONO Bs', $texto);
        $this->assertStringContainsString('SALDO PENDIENTE Bs', $texto);
        $this->assertStringContainsString('#'.$this->tickets->numero($comanda), $texto);

        // Un abono no repite el menú: la lista de productos no corresponde a lo
        // que se pagó ahora y cocina ya tiene su papel.
        $this->assertStringNotContainsString('Arepa', $texto);
        $this->assertStringNotContainsString('Refresco', $texto);
        $this->assertStringNotContainsString('TOTAL Bs', $texto);
        $this->assertStringNotContainsString('USD', $texto);
    }

    public function test_el_cierre_con_abonos_previos_muestra_abonos_y_pagado_ahora(): void
    {
        $comanda = $this->crear();
        $primero = round((float) $comanda->total_usd / 2, 2);

        $this->cobrar($comanda, [$primero]);
        $this->cobrar($comanda, [round((float) $comanda->total_usd - $primero, 2)]);

        $cierre = Impresion::where('tipo', 'venta')->latest('id')->firstOrFail();
        $texto = $this->cola->texto($cierre);

        $this->assertStringContainsString('TOTAL Bs', $texto);
        $this->assertStringContainsString('ABONOS Bs', $texto);
        $this->assertStringContainsString('PAGADO AHORA Bs', $texto);
        $this->assertStringNotContainsString('SALDO PENDIENTE', $texto);
        $this->assertStringContainsString('2x Arepa Reina Pepiada', $texto);
    }

    public function test_el_recibo_de_abono_incluye_los_datos_del_negocio(): void
    {
        Configuracion::guardar('nombre_negocio', 'Sabor del Centro');
        Configuracion::guardar('telefono_negocio', '0414-0000000');
        Configuracion::guardar('direccion_negocio', 'Calle 5');

        $comanda = $this->crear();
        $this->cobrar($comanda, [round((float) $comanda->total_usd / 2, 2)]);

        $texto = $this->cola->texto(Impresion::where('tipo', 'venta')->sole());

        $this->assertStringContainsString('Sabor del Centro', $texto);
        $this->assertStringContainsString('0414-0000000', $texto);
        $this->assertStringContainsString('Calle 5', $texto);
    }

    public function test_no_imprimir_no_encola_nada(): void
    {
        $comanda = $this->crear();

        $respuesta = $this->cobrar($comanda, [(float) $comanda->total_usd], false);

        $this->assertNull($respuesta['data']['impresion']);
        $this->assertSame(0, Impresion::where('tipo', 'venta')->count());

        // En el papel solo está la comanda de cocina, no un ticket de venta.
        $this->assertStringNotContainsString('TOTAL Bs', $this->papel());
    }

    public function test_un_cliente_que_no_envia_el_flag_no_imprime(): void
    {
        $comanda = $this->crear();

        $this->cobrar($comanda, [(float) $comanda->total_usd], null);

        $this->assertSame(0, Impresion::where('tipo', 'venta')->count());
    }

    public function test_sin_canal_el_cobro_se_completa_y_el_ticket_queda_pendiente(): void
    {
        Configuracion::guardar('impresora_tipo', 'ninguna');

        $comanda = $this->crear();

        $respuesta = $this->cobrar($comanda, [(float) $comanda->total_usd]);

        $venta = Impresion::where('tipo', 'venta')->sole();

        $this->assertSame('pendiente', $venta->estado);
        $this->assertSame('pendiente', $respuesta['data']['impresion']['estado']);
        $this->assertStringContainsString('pendiente', $respuesta['message']);
        $this->assertGreaterThan(0, $comanda->fresh()->pagos()->count());
    }

    public function test_el_ticket_sale_por_el_canal_configurado(): void
    {
        $comanda = $this->crear();

        $this->cobrar($comanda, [(float) $comanda->total_usd]);

        $papel = $this->papel();

        $this->assertStringContainsString('LA ESQUINA DEL SABOR', mb_strtoupper($papel));
        $this->assertStringContainsString('TOTAL Bs', $papel);
        $this->assertStringContainsString('¡Gracias por su compra!', $papel);
        $this->assertStringNotContainsString('USD', $papel);
    }
}
