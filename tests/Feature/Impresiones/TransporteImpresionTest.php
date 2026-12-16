<?php

namespace Tests\Feature\Impresiones;

use App\Models\Configuracion;
use App\Models\Impresion;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\DocumentoTicket;
use App\Services\Impresion\ImpresionFallo;
use App\Services\Impresion\PuertoSerie;
use App\Services\Impresion\Registro;
use App\Services\Impresion\TransporteNulo;
use App\Services\ImpresionService;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El transporte va detrás del renderer: si el canal falla, la fila queda en
 * error con el motivo y la operación del local sigue viva (plan §2.8).
 */
class TransporteImpresionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private ImpresionService $cola;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Administrador', 'descripcion' => 'Admin']);
        $role->permisos()->sync(collect(['crear_comanda', 'imprimir_comanda', 'configurar'])->map(
            fn (string $codigo) => Permiso::create(['codigo' => $codigo, 'descripcion' => $codigo, 'modulo' => 'Sistema'])->id,
        )->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'caja',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Caja',
            'activo' => true,
        ]);

        $this->actingAs($this->user);
        $this->cola = app(ImpresionService::class);
    }

    private function impresion(): Impresion
    {
        return $this->cola->encolarDocumento(
            (new DocumentoTicket)->ancho(app(TicketService::class)->ancho())->titulo('LA ESQUINA')->corte(),
            'prueba',
            null,
            'caja',
            $this->user->id,
        );
    }

    public function test_el_registro_captura_los_bytes_y_marca_la_impresion(): void
    {
        $transporte = new Registro;
        $impresion = $this->impresion();

        $esta = $this->cola->despachar($impresion, $transporte);

        $this->assertCount(1, $transporte->enviados);
        $this->assertSame('impresa', $esta->estado);
        $this->assertSame('manual', $esta->transporte);
        $this->assertNotNull($esta->impresa_at);
        $this->assertStringContainsString('LA ESQUINA', $transporte->ultimoTexto());
        $this->assertStringStartsWith("\x1b@", $transporte->enviados[0]);
    }

    public function test_un_fallo_del_canal_deja_el_motivo_en_la_fila_sin_lanzar(): void
    {
        $impresion = $this->cola->despachar($this->impresion(), new Registro('Papel atascado'));

        $this->assertSame('error', $impresion->estado);
        $this->assertSame('Papel atascado', $impresion->ultimo_error);
        $this->assertSame(1, $impresion->intentos);
        $this->assertTrue($impresion->esPendiente());
    }

    public function test_sin_configuracion_no_hay_canal_y_no_se_escribe_nada(): void
    {
        $this->assertInstanceOf(TransporteNulo::class, $this->cola->transporte());

        $impresion = $this->cola->despachar($this->impresion(), $this->cola->transporte());

        $this->assertSame('error', $impresion->estado);
        $this->assertStringContainsString('No hay impresora configurada', $impresion->ultimo_error);
    }

    public function test_el_puerto_configurado_es_el_canal_del_worker(): void
    {
        Configuracion::guardar('impresora_puerto', 'COM3');

        $transporte = $this->cola->transporte();

        $this->assertInstanceOf(PuertoSerie::class, $transporte);
        $this->assertSame('COM3', $transporte->descripcion());
        $this->assertSame('serie', $transporte->identificador());
    }

    public function test_los_nombres_de_puerto_se_normalizan_para_windows(): void
    {
        $this->assertSame('\\\\.\\COM3', PuertoSerie::normalizar('COM3'));
        $this->assertSame('\\\\.\\COM12', PuertoSerie::normalizar('com12'));
        $this->assertSame('\\\\.\\COM3', PuertoSerie::normalizar('\\\\.\\COM3'));
        $this->assertSame('/dev/rfcomm0', PuertoSerie::normalizar('/dev/rfcomm0'));
    }

    public function test_un_puerto_imposible_avisa_antes_de_intentar_escribir(): void
    {
        foreach (['', 'LPT1', 'COM99', 'paralelo'] as $puerto) {
            try {
                PuertoSerie::normalizar($puerto);
                $this->fail("Se esperaba un aviso para el puerto «{$puerto}»");
            } catch (ImpresionFallo $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_escribe_los_bytes_completos_en_el_dispositivo(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'impresora-test-');
        $impresion = $this->impresion();

        try {
            // Un archivo hace de puerto raw: misma ruta de código que `\\.\COM3`.
            $transporte = new PuertoSerie($ruta);
            $transporte->enviar($this->cola->bytes($impresion));

            $bytes = (string) file_get_contents($ruta);

            $this->assertSame($this->cola->bytes($impresion), $bytes);
            $this->assertStringContainsString(mb_convert_encoding('LA ESQUINA', 'CP850', 'UTF-8'), $bytes);
            $this->assertGreaterThan(40, strlen($bytes), 'Un ticket de una línea ya ocupa más que un comando suelto');
        } finally {
            @unlink($ruta);
        }
    }

    public function test_escribir_en_un_puerto_que_no_existe_falla_con_motivo_legible(): void
    {
        $transporte = new PuertoSerie('/dev/no-hay-impresora-aqui');

        $this->expectException(ImpresionFallo::class);
        $this->expectExceptionMessageMatches('/No se pudo abrir/');

        $transporte->enviar("\x1b@");
    }

    public function test_un_bytes_vacio_no_abre_el_puerto(): void
    {
        $transporte = new PuertoSerie('/dev/tampoco-existe-pero-no-se-usa');
        $transporte->enviar('');

        $this->addToAssertionCount(1);
    }
}
