<?php

namespace Tests\Feature\Impresiones;

use App\Models\Configuracion;
use App\Models\Impresion;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\DocumentoTicket;
use App\Services\Impresion\ImpresionFallo;
use App\Services\Impresion\ImpresoraCompartida;
use App\Services\Impresion\PuertoSerie;
use App\Services\Impresion\RedImpresora;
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

    public function test_el_canal_configurado_manda(): void
    {
        Configuracion::guardar('impresora_tipo', 'serie');
        Configuracion::guardar('impresora_puerto', 'COM3');

        $transporte = $this->cola->transporte();

        $this->assertInstanceOf(PuertoSerie::class, $transporte);
        $this->assertSame('COM3', $transporte->descripcion());
        $this->assertSame('serie', $transporte->identificador());

        Configuracion::guardar('impresora_tipo', 'compartida');
        Configuracion::guardar('impresora_nombre', 'MPT-II');

        $compartida = $this->cola->transporte();

        $this->assertInstanceOf(ImpresoraCompartida::class, $compartida);
        $this->assertSame('compartida', $compartida->identificador());

        Configuracion::guardar('impresora_tipo', 'red');
        Configuracion::guardar('impresora_host', '192.168.1.50');

        $this->assertSame('192.168.1.50:9100', $this->cola->transporte()->descripcion());

        Configuracion::guardar('impresora_tipo', 'ninguna');
        Configuracion::guardar('impresora_puerto', '');

        $this->assertInstanceOf(TransporteNulo::class, $this->cola->transporte());

        // `ninguna` es una decisión explícita del operador: apaga el canal incluso
        // si quedó un puerto de una configuración anterior.
        Configuracion::guardar('impresora_puerto', 'COM4');

        $this->assertInstanceOf(TransporteNulo::class, $this->cola->transporte());
    }

    public function test_sin_canal_definido_un_puerto_conocido_sigue_imprimiendo(): void
    {
        Configuracion::guardar('impresora_puerto', 'COM4');

        $this->assertInstanceOf(PuertoSerie::class, $this->cola->transporte());
    }

    public function test_la_impresora_compartida_apunta_al_recurso_de_windows(): void
    {
        // Nowdoc: las rutas UNC llevan backslash literales y el fijador de estilo no los toca.
        $local = <<<'TXT'
\\localhost\MPT-II
TXT;
        $remoto = <<<'TXT'
\\caja1\Ticket
TXT;
        $otro = <<<'TXT'
\\otro\ya
TXT;

        $this->assertSame($local, (new ImpresoraCompartida('MPT-II'))->recurso());
        $this->assertSame($remoto, (new ImpresoraCompartida('Ticket', 'caja1'))->recurso());
        $this->assertSame($otro, (new ImpresoraCompartida($otro))->recurso());
        $this->assertSame('smb://caja1/Ticket', (new ImpresoraCompartida('smb://caja1/Ticket'))->recurso());

        $comando = (new ImpresoraCompartida('smb://caja1/Ticket'))->comandoSmb('/tmp/ticket.bin');

        $this->assertSame(['smbclient', 'smb://caja1/Ticket', '-N', '-m', 'SMB2', '-c', 'print /tmp/ticket.bin'], $comando);
    }

    public function test_un_nombre_de_impresora_inventado_no_llega_al_spooler(): void
    {
        foreach (['', '   ', 'Mal\Nombre', 'con;comilla'] as $nombre) {
            try {
                (new ImpresoraCompartida($nombre))->recurso();
                $this->fail("Se esperaba un aviso para «{$nombre}»");
            } catch (ImpresionFallo $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_escribe_los_bytes_en_una_impresora_de_red_real(): void
    {
        $servidor = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $this->assertNotFalse($servidor, "No se pudo abrir el puerto de prueba: {$error}");

        $nombre = stream_socket_get_name($servidor, false);
        [, $puerto] = explode(':', $nombre);

        $impresion = $this->impresion();
        $esperado = $this->cola->bytes($impresion);

        (new RedImpresora('127.0.0.1', (int) $puerto))->enviar($esperado);

        $cliente = @stream_socket_accept($servidor, 3);
        fclose($servidor);

        $this->assertNotFalse($cliente, 'La impresora de prueba nunca aceptó la conexión');

        $recibido = '';

        while (! feof($cliente)) {
            $trozo = fread($cliente, 4096);

            if ($trozo === false || $trozo === '') {
                break;
            }

            $recibido .= $trozo;
        }

        fclose($cliente);

        $this->assertSame($esperado, $recibido);
        $this->assertStringContainsString(mb_convert_encoding('LA ESQUINA', 'CP850', 'UTF-8'), $recibido);
    }

    public function test_una_impresora_de_red_apagada_falla_rapido(): void
    {
        $servidor = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $nombre = stream_socket_get_name($servidor, false);
        fclose($servidor);
        [, $puerto] = explode(':', $nombre);

        $inicio = microtime(true);

        try {
            (new RedImpresora('127.0.0.1', (int) $puerto, 1.0))->enviar('@');
            $this->fail('Se esperaba un aviso de conexión');
        } catch (ImpresionFallo $e) {
            $this->assertStringContainsString('No se pudo conectar', $e->getMessage());
        }

        $this->assertLessThan(2.0, microtime(true) - $inicio, 'El cobro no puede quedar colgado de la impresora');
    }

    /**
     * La lista del modelo y el enum de la tabla son la misma verdad: si se
     * agrega un canal y se olvida la migración, la cola reventaría en producción.
     */
    public function test_canal_registered_is_a_real_column_value(): void
    {
        foreach (Impresion::TRANSPORTES as $canal) {
            $esta = $this->cola->marcarImpresa($this->impresion(), $canal);
            $this->assertSame($canal, $esta->fresh()->transporte);
        }
    }

    public function test_la_cola_registra_el_canal_que_uso(): void
    {
        Configuracion::guardar('impresora_tipo', 'compartida');
        Configuracion::guardar('impresora_nombre', 'MPT-II');
        $impresion = $this->impresion();

        $esta = $this->cola->marcarImpresa($impresion, $this->cola->transporte()->identificador());

        $this->assertSame('compartida', $esta->fresh()->transporte);
        $this->assertContains($esta->transporte, Impresion::TRANSPORTES);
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
