<?php

namespace Tests\Feature\Comandas;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\DocumentoTicket;
use App\Services\Impresion\RendererEscpos;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El ESC/POS es el formato canónico del papel (plan de impresión §4): lleva el
 * énfasis que el texto plano no puede expresar. Aquí se verifican los bytes, no
 * lo que hace el navegador con ellos.
 */
class TicketEscposTest extends TestCase
{
    use RefreshDatabase;

    private const ESC = "\x1b";

    private const GS = "\x1d";

    private Usuario $user;

    private TicketService $tickets;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $role->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda', 'cobrar_comanda'])->map(
            fn (string $codigo) => Permiso::create(['codigo' => $codigo, 'descripcion' => $codigo, 'modulo' => 'Comandas'])->id,
        )->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'cocina',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $this->tickets = app(TicketService::class);
    }

    private function render(DocumentoTicket $documento): string
    {
        return (new RendererEscpos($this->tickets->ancho()))->render($documento);
    }

    private function comanda(): Comanda
    {
        static $creada = null;

        if ($creada !== null) {
            return $creada;
        }

        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $cliente = Cliente::create([
            'nombre' => 'Doña Manuela',
            'telefono' => '0414-1234567',
            'activo' => true,
        ]);

        $producto = Producto::create([
            'nombre' => 'Pabellón de la casa',
            'tipo_precio' => 'definido',
            'precio_usd' => 3.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user)->postJson('/comandas', [
            'cliente_id' => $cliente->id,
            'descripcion_cliente' => 'Salida de quince',
            'notas_generales' => 'Aviso cuando saquen el pedido',
            'lineas' => [
                ['producto_id' => $producto->id, 'cantidad' => 3, 'tipo_entrega' => 'comer_aqui', 'nota' => 'Sin ajo'],
                ['producto_id' => $producto->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar'],
            ],
        ])->assertStatus(200);

        return $creada = Comanda::firstOrFail();
    }

    public function test_inicializa_la_impresora_y_selecciona_cp850(): void
    {
        $bytes = $this->render((new DocumentoTicket)->texto('Hola'));

        $this->assertStringStartsWith(self::ESC.'@', $bytes);
        $this->assertStringStartsWith(self::ESC.'@'.self::ESC.'t'."\x02", $bytes);
    }

    public function test_el_numero_de_comanda_sale_en_doble_alto_y_negrita(): void
    {
        $bytes = $this->render($this->tickets->documentoCocina($this->comanda()));

        // negrita + centrado + GS ! 0x11 (ancho y altura x2) antes del número
        $cabecera = self::ESC.'E'."\x01".self::ESC.'-'."\x00".self::ESC.'a'."\x01".self::GS.'!'."\x11";

        $this->assertStringContainsString($cabecera.'COMANDA #001', $bytes);
    }

    public function test_la_cantidad_sale_en_negrita_y_el_nombre_no(): void
    {
        $bytes = $this->render($this->tickets->documentoCocina($this->comanda()));
        $normal = self::ESC.'E'."\x00".self::ESC.'-'."\x00".self::ESC.'a'."\x00".self::GS.'!'."\x00";

        $this->assertStringContainsString(
            $normal.self::ESC.'E'."\x01".'3x '.self::ESC.'E'."\x00".'Pabell',
            $bytes,
        );
    }

    public function test_las_tildes_y_la_enye_salen_en_cp850(): void
    {
        $bytes = $this->render($this->tickets->documentoCocina($this->comanda()));

        $este = fn (string $texto) => mb_convert_encoding($texto, 'CP850', 'UTF-8');

        $this->assertStringContainsString($este('Doña Manuela'), $bytes);
        $this->assertStringContainsString("\xa4", $bytes, 'La ñ de Doña debe salir en su código CP850');
        $this->assertStringNotContainsString("\xc3\xb1", $bytes, 'No deben llegar bytes UTF-8 a la impresora');
        $this->assertStringNotContainsString('?', $bytes, 'Un ? en el papel significa carácter sin tabla');
    }

    public function test_las_lineas_no_desbordan_el_papel(): void
    {
        foreach ([32, 42] as $ancho) {
            $documento = $this->tickets->documentoCocina($this->comanda())->ancho($ancho);
            $lineas = (new RendererEscpos($ancho))->lineas($documento);

            foreach ($lineas as $linea) {
                $texto = '';

                foreach ($linea['segmentos'] as $segmento) {
                    $texto .= $segmento['texto'];
                }

                $ocupa = mb_strlen($texto) * max(1, (int) $linea['tamano']);

                $this->assertLessThanOrEqual(
                    $ancho,
                    $ocupa,
                    "La línea «{$texto}» ocupa {$ocupa} columnas en papel de {$ancho}",
                );
            }
        }
    }

    public function test_la_comanda_no_pide_corte_porque_la_mpt_ii_no_tiene_cuchilla(): void
    {
        $bytes = $this->render($this->tickets->documentoCocina($this->comanda()));

        $this->assertStringNotContainsString(self::GS.'V', $bytes);

        $cierre = self::ESC.'E'."\x00".self::ESC.'-'."\x00".self::ESC.'a'."\x00".self::GS.'!'."\x00";

        $this->assertStringEndsWith(
            "\n\r\n\r\n\r".$cierre,
            $bytes,
            'El corte es avance de papel para romper a mano, y se deja la impresora en estilo normal',
        );
    }

    public function test_los_bloques_de_cocina_salen_en_negrita_y_subrayado(): void
    {
        $bytes = $this->render($this->tickets->documentoCocina($this->comanda()));

        $bloque = self::ESC.'E'."\x01".self::ESC.'-'."\x01".self::ESC.'a'."\x00".self::GS.'!'."\x00";

        $this->assertStringContainsString($bloque.'>>> LLEVAR', $bytes);
    }

    public function test_un_documento_vacio_no_envia_comandos_de_texto(): void
    {
        $bytes = $this->render((new DocumentoTicket)->ancho(32));

        $this->assertSame(self::ESC.'@'.self::ESC.'t'."\x02", $bytes);
    }
}
