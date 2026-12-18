<?php

namespace Tests\Feature\Comandas;

use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\ComboService;
use App\Services\DocumentoTicket;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El documento del ticket es la única fuente de verdad: el texto plano (ESC/POS)
 * y el HTML salen del mismo contenido (plan de impresión, P1).
 */
class TicketDocumentoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private TicketService $tickets;

    private Comanda $comanda;

    protected function setUp(): void
    {
        parent::setUp();

        Configuracion::guardar('nombre_negocio', 'La Esquina del Sabor');
        Configuracion::guardar('direccion_negocio', 'Av. Principal, Yaracuy');
        Configuracion::guardar('telefono_negocio', '0412-1234567');
        Configuracion::guardar('ancho_papel', '58');

        $this->tickets = app(TicketService::class);

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $codigos = ['crear_comanda', 'imprimir_comanda', 'editar_comanda'];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Comandas',
        ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion-doc',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $producto = Producto::create([
            'nombre' => 'Hamburguesa de pollo',
            'tipo_precio' => 'definido',
            'precio_usd' => 5.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user)->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Pedro Pérez',
            'notas_generales' => 'Sin ají',
            'lineas' => [
                ['producto_id' => $producto->id, 'cantidad' => 2, 'tipo_entrega' => 'llevar', 'nota' => 'sin cebolla'],
                ['producto_id' => $producto->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
            ],
        ])->assertStatus(200);

        $this->comanda = Comanda::firstOrFail();
    }

    public function test_un_combo_sale_como_una_sola_linea_con_su_nombre(): void
    {
        $nino = Producto::create([
            'nombre' => 'Hamburguesa infantil',
            'tipo_precio' => 'definido',
            'precio_usd' => 3.00,
            'es_combo' => false,
            'activo' => true,
        ]);
        $papas = Producto::create([
            'nombre' => 'Papas chicas',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.50,
            'es_combo' => false,
            'activo' => true,
        ]);
        $jugo = Producto::create([
            'nombre' => 'Jugo de parchita',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.00,
            'es_combo' => false,
            'activo' => true,
        ]);

        $combo = Producto::create([
            'nombre' => 'Combo Chamo',
            'tipo_precio' => 'definido',
            'precio_usd' => 5.00,
            'es_combo' => true,
            'activo' => true,
        ]);

        app(ComboService::class)->sincronizar($combo, [
            ['producto_id' => $nino->id, 'cantidad' => 1],
            ['producto_id' => $papas->id, 'cantidad' => 1],
            ['producto_id' => $jugo->id, 'cantidad' => 1],
        ], 'porcentaje', 10);

        $respuesta = $this->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Combo',
            'lineas' => [
                ['producto_id' => $combo->id, 'cantidad' => 2, 'tipo_entrega' => 'comer_aqui'],
            ],
        ])->assertStatus(200)->json();

        $texto = $this->tickets->textoDocumento(
            $this->tickets->documentoCocina(Comanda::findOrFail($respuesta['data']['id']))
        );

        $this->assertStringContainsString('2x Combo Chamo', $texto);

        // Cocina prepara el combo, no tres platos sueltos: los componentes no
        // aparecen en el papel.
        foreach (['Hamburguesa infantil', 'Papas chicas', 'Jugo de parchita'] as $componente) {
            $this->assertStringNotContainsString($componente, $texto);
        }
    }

    public function test_el_html_y_el_texto_contienen_lo_mismo(): void
    {
        $texto = $this->get("/comandas/{$this->comanda->id}/ticket?formato=texto")->getContent();
        $html = $this->get("/comandas/{$this->comanda->id}/ticket")->getContent();

        foreach ([
            'COMANDA #001',
            'Pedro Pérez',
            'Hamburguesa de pollo',
            'sin cebolla',
            'LLEVAR',
            'AQUI',
            'Sin ají',
        ] as $fragmento) {
            $this->assertStringContainsString($fragmento, $texto, "falta en el texto: {$fragmento}");
            $this->assertStringContainsString($fragmento, $html, "falta en el HTML: {$fragmento}");
        }
    }

    public function test_el_ticket_de_venta_tambien_sale_del_mismo_documento(): void
    {
        $texto = $this->get("/comandas/{$this->comanda->id}/ticket/venta?formato=texto")->getContent();
        $html = $this->get("/comandas/{$this->comanda->id}/ticket/venta")->getContent();

        foreach (['Ticket #001', 'TOTAL Bs', 'Hamburguesa de pollo', '¡Gracias por su compra!'] as $fragmento) {
            $this->assertStringContainsString($fragmento, $texto);
            $this->assertStringContainsString($fragmento, $html);
        }
    }

    public function test_ninguna_linea_desborda_el_ancho_del_papel(): void
    {
        $this->comanda->update([
            'descripcion_cliente' => 'Pedido de quince años con mucha mucha mucha gente esperando',
            'notas_generales' => 'Entregar antes de las ocho de la noche en la casa de la abuela',
        ]);

        $texto = $this->tickets->textoDocumento($this->tickets->documentoCocina($this->comanda->fresh()));

        foreach (explode("\n", $texto) as $linea) {
            $this->assertLessThanOrEqual($this->tickets->ancho(), mb_strlen($linea), "línea demasiado ancha: {$linea}");
        }

        $this->assertStringContainsString('Referencia: Pedido de quince', $texto);
        $this->assertStringContainsString('esperando', $texto);
        $this->assertStringContainsString('la abuela', $texto);
    }

    public function test_los_campos_vacios_no_producen_lineas(): void
    {
        $this->comanda->update(['notas_generales' => null, 'descripcion_cliente' => null]);

        $texto = $this->tickets->textoDocumento($this->tickets->documentoCocina($this->comanda->fresh()));
        $html = $this->get("/comandas/{$this->comanda->id}/ticket")->getContent();

        $this->assertStringNotContainsString('Nota', $texto);
        $this->assertStringNotContainsString('Referencia', $texto);
        $this->assertStringNotContainsString('Referencia', $html);
    }

    public function test_sin_cliente_el_documento_usa_la_referencia_o_sin_cliente(): void
    {
        $comanda = $this->comanda->fresh();
        $comanda->update(['nombre_cliente_temporal' => null]);

        $texto = $this->tickets->textoDocumento($this->tickets->documentoCocina($comanda));

        $this->assertStringContainsString('Cliente: Sin cliente', $texto);
    }

    public function test_un_bloque_se_renderiza_como_marca_de_seccion(): void
    {
        $documento = (new DocumentoTicket)
            ->separador()
            ->bloque('llevar')
            ->item('Cafecito', cantidad: 2)
            ->total('TOTAL Bs', '16,50', true)
            ->corte();

        $texto = $this->tickets->textoDocumento($documento);
        $lineas = explode("\n", $texto);
        $ancho = $this->tickets->ancho();

        $this->assertSame(str_repeat('-', $ancho), $lineas[0]);
        $this->assertSame('>>> LLEVAR', $lineas[1]);
        $this->assertSame('2x Cafecito', $lineas[2]);
        $this->assertSame('', $lineas[5]);
        $this->assertMatchesRegularExpression('/^TOTAL Bs\s+16,50$/', $lineas[3]);
        $this->assertLessThanOrEqual($ancho, mb_strlen($lineas[3]));
    }
}
