<?php

namespace Tests\Feature\Comandas;

use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Jornada;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Comanda $comanda;

    protected function setUp(): void
    {
        parent::setUp();

        Configuracion::guardar('nombre_negocio', 'La Esquina del Sabor');
        Configuracion::guardar('direccion_negocio', 'Av. Principal, Yaracuy');
        Configuracion::guardar('telefono_negocio', '0412-1234567');

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $codigos = ['crear_comanda', 'imprimir_comanda'];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Comandas',
        ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);
        $producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5.50,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user)->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Pedro Pérez',
            'es_delivery' => true,
            'telefono_delivery' => '0414-1234567',
            'notas_generales' => 'Entregar rápido',
            'lineas' => [
                ['producto_id' => $producto->id, 'cantidad' => 2, 'nota' => 'sin cebolla'],
            ],
        ])->assertStatus(200);

        $this->comanda = Comanda::firstOrFail();
    }

    public function test_ticket_de_cocina_muestra_los_datos_requeridos(): void
    {
        $this->actingAs($this->user)
            ->get("/comandas/{$this->comanda->id}/ticket")
            ->assertStatus(200)
            ->assertSee('COMANDA #001')
            ->assertSee('Pedro Pérez')
            ->assertSee('Hamburguesa')
            ->assertSee('sin cebolla')
            ->assertSee('Entregar rápido')
            ->assertSee('DELIVERY')
            ->assertSee('0414-1234567');
    }

    public function test_la_comanda_de_cocina_sin_delivery_no_lleva_telefono_ni_entrega(): void
    {
        $this->comanda->update(['es_delivery' => false, 'telefono_delivery' => null]);

        $texto = $this->actingAs($this->user)
            ->get("/comandas/{$this->comanda->id}/ticket?formato=texto")
            ->getContent();

        $this->assertStringNotContainsString('0414-1234567', $texto);
        $this->assertStringNotContainsString('DELIVERY', $texto);
        $this->assertStringNotContainsString('Telf:', $texto);
        $this->assertStringNotContainsString('$', $texto);
        $this->assertStringNotContainsString('TOTAL', $texto);
    }

    public function test_el_formato_escpos_devuelve_bytes_para_el_puerto(): void
    {
        $respuesta = $this->actingAs($this->user)
            ->get("/comandas/{$this->comanda->id}/ticket?formato=escpos");

        $respuesta->assertStatus(200)
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertDownload('comanda-001.bin');

        $bytes = $respuesta->getContent();

        $this->assertStringStartsWith("\x1b@\x1bt\x02", $bytes);
        $this->assertStringContainsString('COMANDA #001', $bytes);
        $this->assertStringContainsString("\x1d!\x11", $bytes, 'El número debe salir en doble alto');
    }

    public function test_el_ticket_de_prueba_sale_en_bytes_solo_con_permiso(): void
    {
        $this->actingAs($this->user)
            ->get('/sistema/configuracion/ticket-prueba?formato=escpos')
            ->assertStatus(403);

        $this->user->rol->permisos()->syncWithoutDetaching([
            Permiso::create(['codigo' => 'configurar', 'descripcion' => 'configurar', 'modulo' => 'Sistema'])->id,
        ]);

        $this->actingAs($this->user->fresh())
            ->get('/sistema/configuracion/ticket-prueba?formato=escpos')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/octet-stream');
    }

    public function test_ticket_de_cocina_en_texto_plano(): void
    {
        $response = $this->actingAs($this->user)
            ->get("/comandas/{$this->comanda->id}/ticket?formato=texto");

        $response->assertStatus(200);
        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type'));

        $texto = $response->getContent();
        $this->assertStringContainsString('COMANDA #001', $texto);
        $this->assertStringContainsString('Entrega: DELIVERY', $texto);
        $this->assertStringContainsString('Telf: 0414-1234567', $texto);
        $this->assertStringContainsString('2x Hamburguesa', $texto);
        $this->assertStringContainsString('> sin cebolla', $texto);
        $this->assertStringNotContainsString('>>>', $texto);

        foreach (explode("\n", trim($texto)) as $linea) {
            $this->assertLessThanOrEqual(app(TicketService::class)->ancho(), mb_strlen($linea));
        }
    }

    public function test_el_ticket_de_venta_no_imprime_dolares_ni_tasa(): void
    {
        Pago::create([
            'comanda_id' => $this->comanda->id,
            'metodo_pago' => 'efectivo',
            'monto_usd' => $this->comanda->total_usd,
            'monto_ve' => $this->comanda->total_ve,
        ]);

        $respuesta = $this->actingAs($this->user)
            ->get("/comandas/{$this->comanda->id}/ticket/venta");

        $respuesta->assertStatus(200)
            ->assertSee('La Esquina del Sabor')
            ->assertSee('Av. Principal, Yaracuy')
            ->assertSee('0412-1234567')
            ->assertSee('TOTAL Bs');

        $html = $respuesta->getContent();

        // El cliente paga en bolívares: el dolar y la tasa son números de
        // contaduría, no de mostrador.
        foreach (['USD', 'Tasa', '$'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $html);
        }
    }

    public function test_ticket_de_venta_en_texto_plano(): void
    {
        $respuesta = $this->actingAs($this->user)
            ->get("/comandas/{$this->comanda->id}/ticket/venta?formato=texto");

        $respuesta->assertStatus(200)->assertSee('TOTAL Bs');

        $texto = $respuesta->getContent();

        $this->assertStringNotContainsString('USD', $texto);
        $this->assertStringNotContainsString('Tasa', $texto);
        $this->assertStringNotContainsString('$', $texto);
    }

    public function test_imprimir_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin ticket', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get("/comandas/{$this->comanda->id}/ticket")->assertStatus(403);
        $this->actingAs($usuario)->get("/comandas/{$this->comanda->id}/ticket/venta")->assertStatus(403);
    }
}
