<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Catalogo\ComboController;
use App\Http\Controllers\Catalogo\ProductoController;
use App\Http\Controllers\Catalogo\RecetaController;
use App\Http\Controllers\Clientes\ClienteController;
use App\Http\Controllers\Clientes\TarjetaRegaloController;
use App\Http\Controllers\ComandaController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CreditoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inventario\CompraController;
use App\Http\Controllers\Inventario\MateriaPrimaController;
use App\Http\Controllers\Inventario\MermaController;
use App\Http\Controllers\Inventario\MovimientoInventarioController;
use App\Http\Controllers\Jornada\AperturaController;
use App\Http\Controllers\Jornada\CierreController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\Sistema\AuditoriaController;
use App\Http\Controllers\Sistema\BackupController;
use App\Http\Controllers\Sistema\ImpresoraController;
use App\Http\Controllers\Sistema\PapeleraController;
use App\Http\Controllers\Sistema\PermisoController;
use App\Http\Controllers\Sistema\UsuarioController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/login'));

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Catálogo — lectura
    Route::middleware('permiso:ver_catalogo')->group(function () {
        Route::get('/catalogo/productos', [ProductoController::class, 'index'])->name('catalogo.productos.index');
        Route::get('/catalogo/productos/data', [ProductoController::class, 'data'])->name('catalogo.productos.data');
        Route::get('/catalogo/productos/{producto}', [ProductoController::class, 'show'])->name('catalogo.productos.show');
        Route::get('/catalogo/recetas', [RecetaController::class, 'index'])->name('catalogo.recetas.index');
        Route::get('/catalogo/recetas/data', [RecetaController::class, 'data'])->name('catalogo.recetas.data');
        Route::get('/catalogo/recetas/{receta}', [RecetaController::class, 'show'])->name('catalogo.recetas.show');
        Route::get('catalogo/combos', [ComboController::class, 'index'])->name('catalogo.combos.index');
        Route::get('catalogo/combos/data', [ComboController::class, 'data'])->name('catalogo.combos.data');
        Route::get('catalogo/combos/{combo}', [ComboController::class, 'show'])->name('catalogo.combos.show');
    });

    // Catálogo — escritura granular por acción
    Route::middleware('permiso:crear_catalogo')->group(function () {
        Route::post('catalogo/productos', [ProductoController::class, 'store'])->name('catalogo.productos.store');
        Route::post('catalogo/combos', [ComboController::class, 'store'])->name('catalogo.combos.store');
    });

    Route::middleware('permiso:editar_catalogo')->group(function () {
        Route::match(['put', 'patch'], 'catalogo/productos/{producto}', [ProductoController::class, 'update'])->name('catalogo.productos.update');
        Route::match(['put', 'patch'], 'catalogo/combos/{combo}', [ComboController::class, 'update'])->name('catalogo.combos.update');
    });

    Route::middleware('permiso:eliminar_catalogo')->group(function () {
        Route::delete('catalogo/productos/{producto}', [ProductoController::class, 'destroy'])->name('catalogo.productos.destroy');
        Route::delete('catalogo/combos/{combo}', [ComboController::class, 'destroy'])->name('catalogo.combos.destroy');
    });

    Route::middleware('permiso:editar_recetas')->group(function () {
        Route::post('catalogo/recetas', [RecetaController::class, 'store'])->name('catalogo.recetas.store');
        Route::match(['put', 'patch'], 'catalogo/recetas/{receta}', [RecetaController::class, 'update'])->name('catalogo.recetas.update');
        Route::delete('catalogo/recetas/{receta}', [RecetaController::class, 'destroy'])->name('catalogo.recetas.destroy');
    });

    // Inventario
    Route::middleware('permiso:ver_inventario')->group(function () {
        Route::get('/inventario/materias-primas', [MateriaPrimaController::class, 'index'])->name('inventario.materias-primas.index');
        Route::get('/inventario/materias-primas/data', [MateriaPrimaController::class, 'data'])->name('inventario.materias-primas.data');
        Route::get('/inventario/materias-primas/{materias_prima}', [MateriaPrimaController::class, 'show'])->name('inventario.materias-primas.show');
        Route::get('/inventario/compras/data', [CompraController::class, 'data'])->name('inventario.compras.data');
        Route::get('/inventario/compras/{compra}', [CompraController::class, 'show'])->name('inventario.compras.show');
        Route::get('/inventario/mermas/data', [MermaController::class, 'data'])->name('inventario.mermas.data');
        Route::get('/inventario/mermas/{movimiento_inventario}', [MermaController::class, 'show'])->name('inventario.mermas.show');
        Route::get('/inventario/movimientos/data', [MovimientoInventarioController::class, 'data'])->name('inventario.movimientos.data');
        Route::get('/inventario/alertas', [MateriaPrimaController::class, 'alertas'])->name('inventario.alertas');
    });

    Route::middleware('permiso:editar_inventario')->group(function () {
        Route::post('inventario/materias-primas', [MateriaPrimaController::class, 'store'])->name('inventario.materias-primas.store');
        Route::match(['put', 'patch'], 'inventario/materias-primas/{materias_prima}', [MateriaPrimaController::class, 'update'])->name('inventario.materias-primas.update');
        Route::delete('inventario/materias-primas/{materias_prima}', [MateriaPrimaController::class, 'destroy'])->name('inventario.materias-primas.destroy');
    });

    Route::middleware('permiso:comprar')->group(function () {
        Route::post('/inventario/compras', [CompraController::class, 'store'])->name('inventario.compras.store');
    });

    Route::middleware('permiso:registrar_merma')->group(function () {
        Route::post('/inventario/mermas', [MermaController::class, 'store'])->name('inventario.mermas.store');
    });

    // Clientes
    Route::middleware('permiso:ver_clientes')->group(function () {
        Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes.index');
        Route::get('/clientes/data', [ClienteController::class, 'data'])->name('clientes.data');
        Route::get('/clientes/opciones', [ClienteController::class, 'opciones'])->name('clientes.opciones');
        Route::get('/clientes/{cliente}', [ClienteController::class, 'show'])->name('clientes.show');
        Route::get('/clientes/{cliente}/ficha', [ClienteController::class, 'ficha'])->name('clientes.ficha');
        Route::get('/tarjetas', [TarjetaRegaloController::class, 'index'])->name('tarjetas.index');
        Route::get('/tarjetas/data', [TarjetaRegaloController::class, 'data'])->name('tarjetas.data');
        Route::get('/tarjetas/consultar', [TarjetaRegaloController::class, 'consultar'])->name('tarjetas.consultar');
    });

    Route::middleware('permiso:crear_clientes')->group(function () {
        Route::post('clientes', [ClienteController::class, 'store'])->name('clientes.store');
    });

    Route::middleware('permiso:editar_clientes')->group(function () {
        Route::match(['put', 'patch'], 'clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');
    });

    Route::middleware('permiso:emitir_tarjetas')->group(function () {
        Route::post('/tarjetas', [TarjetaRegaloController::class, 'store'])->name('tarjetas.store');
    });

    Route::middleware('permiso:eliminar_clientes')->group(function () {
        Route::delete('clientes/{cliente}', [ClienteController::class, 'destroy'])->name('clientes.destroy');
    });

    // Usuarios
    Route::middleware('permiso:ver_usuarios')->group(function () {
        Route::get('/sistema/usuarios', [UsuarioController::class, 'index'])->name('sistema.usuarios.index');
        Route::get('/sistema/usuarios/data', [UsuarioController::class, 'data'])->name('sistema.usuarios.data');
        Route::get('/sistema/usuarios/{usuario}', [UsuarioController::class, 'show'])->name('sistema.usuarios.show');
    });

    Route::middleware('permiso:gestionar_usuarios')->group(function () {
        Route::resource('sistema/usuarios', UsuarioController::class)
            ->except(['show', 'create', 'edit', 'index', 'destroy'])
            ->names('sistema.usuarios');

        Route::patch('/sistema/usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])
            ->name('sistema.usuarios.estado');
    });

    // Comandas
    Route::middleware('permiso:crear_comanda')->group(function () {
        Route::get('/comandas', [ComandaController::class, 'index'])->name('comandas.index');
        Route::post('/comandas', [ComandaController::class, 'store'])->name('comandas.store');
        Route::get('/comandas/pedidos', [ComandaController::class, 'pedidos'])->name('comandas.pedidos');
        Route::get('/comandas/data', [ComandaController::class, 'data'])->name('comandas.data');
        Route::get('/comandas/buscar', [ComandaController::class, 'buscar'])->name('comandas.buscar');
        Route::get('/comandas/{comanda}/show', [ComandaController::class, 'show'])->name('comandas.show');
    });

    Route::middleware('permiso:editar_comanda')->group(function () {
        Route::match(['put', 'patch'], '/comandas/{comanda}', [ComandaController::class, 'editar'])->name('comandas.update');
        Route::post('/comandas/{comanda}/estado', [ComandaController::class, 'cambiarEstado'])->name('comandas.estado');
    });

    Route::middleware('permiso:anular_comanda')->group(function () {
        Route::post('/comandas/{comanda}/anular', [ComandaController::class, 'anular'])->name('comandas.anular');
    });

    Route::middleware('permiso:imprimir_comanda')->group(function () {
        Route::get('/comandas/{comanda}/ticket', [TicketController::class, 'cocina'])->name('tickets.comanda');
        Route::get('/comandas/{comanda}/ticket/venta', [TicketController::class, 'venta'])->name('tickets.venta');
        Route::get('/impresiones/{impresion}', [ImpresoraController::class, 'ver'])->name('impresiones.ver');

        // Reimpresión: encola una copia DUPLICADO del documento original.
        Route::post('/comandas/{comanda}/reimprimir', [ImpresoraController::class, 'reimprimirCocina'])->name('impresiones.reimprimir-cocina');
        Route::post('/comandas/{comanda}/reimprimir-venta', [ImpresoraController::class, 'reimprimirVenta'])->name('impresiones.reimprimir-venta');
    });

    Route::middleware('permiso:cobrar')->group(function () {
        Route::post('/comandas/{comanda}/cobrar', [ComandaController::class, 'cobrar'])->name('comandas.cobrar');

        // Enlaces viejos o marcadores que abren el cobro por GET: se lleva al
        // listado que abre el modal en vez de responder 405.
        Route::get('/comandas/{comanda}/cobrar', fn ($comanda) => redirect()->route('comandas.pedidos', [
            'comanda' => $comanda,
            'cobrar' => 1,
        ]))->name('comandas.cobrar.get');
    });

    Route::middleware('permiso:marcar_entrega')->group(function () {
        Route::post('/comandas/{comanda}/lineas/{linea}/entregar', [ComandaController::class, 'entregarLinea'])->name('comandas.lineas.entregar');
        Route::get('/cocina', [ComandaController::class, 'cocina'])->name('cocina.index');
        Route::get('/cocina/data', [ComandaController::class, 'cocinaData'])->name('cocina.data');
    });

    // Créditos
    Route::middleware('permiso:gestionar_creditos')->group(function () {
        Route::get('/creditos', [CreditoController::class, 'index'])->name('creditos.index');
        Route::get('/creditos/data', [CreditoController::class, 'data'])->name('creditos.data');
        Route::get('/creditos/{credito}', [CreditoController::class, 'show'])->name('creditos.show');
        Route::post('/creditos/{credito}/abonos', [CreditoController::class, 'abonar'])->name('creditos.abonar');
    });

    // Jornada
    Route::middleware('permiso:abrir_jornada')->group(function () {
        Route::get('/jornada/apertura', [AperturaController::class, 'show'])->name('jornada.apertura');
        Route::post('/jornada/abrir', [AperturaController::class, 'abrir'])->name('jornada.abrir');
    });

    Route::middleware('permiso:cierre_jornada')->group(function () {
        Route::get('/jornada/cierre', [CierreController::class, 'show'])->name('jornada.cierre');
        Route::get('/jornada/cierre/resumen', [CierreController::class, 'resumen'])->name('jornada.cierre.resumen');
        Route::post('/jornada/cerrar', [CierreController::class, 'cerrar'])->name('jornada.cerrar');
    });

    // Reportes
    Route::middleware('permiso:ver_reportes')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/mermas', [ReporteController::class, 'mermas'])->name('reportes.mermas');
        Route::get('/reportes/ventas', [ReporteController::class, 'ventas'])->name('reportes.ventas');
        Route::get('/reportes/productos', [ReporteController::class, 'productos'])->name('reportes.productos');
        Route::get('/reportes/creditos', [ReporteController::class, 'creditos'])->name('reportes.creditos');
        Route::get('/reportes/inventario', [ReporteController::class, 'inventario'])->name('reportes.inventario');
    });

    Route::middleware('permiso:exportar_reportes')->group(function () {
        Route::get('/reportes/exportar/{tipo}', [ReporteController::class, 'exportar'])
            ->middleware('throttle:exportar')
            ->name('reportes.exportar');
    });

    // Sistema — permisos por rol
    Route::middleware('permiso:gestionar_permisos')->group(function () {
        Route::get('/sistema/permisos', [PermisoController::class, 'index'])->name('sistema.permisos.index');
        Route::put('/sistema/permisos/{rol}', [PermisoController::class, 'update'])->name('sistema.permisos.update');
    });

    Route::middleware('permiso:ver_papelera')->group(function () {
        Route::get('/sistema/papelera', [PapeleraController::class, 'index'])->name('sistema.papelera');
        Route::get('/sistema/papelera/{tipo}', [PapeleraController::class, 'data'])->name('sistema.papelera.data');
    });

    Route::middleware('permiso:restaurar_registro')->group(function () {
        Route::post('/sistema/papelera/{tipo}/{id}/restaurar', [PapeleraController::class, 'restaurar'])->name('sistema.papelera.restaurar');
    });

    Route::middleware('permiso:purgar_registro')->group(function () {
        Route::delete('/sistema/papelera/{tipo}/{id}', [PapeleraController::class, 'purgar'])->name('sistema.papelera.purgar');
    });

    Route::middleware('permiso:ver_auditoria')->group(function () {
        Route::get('/sistema/auditoria', [AuditoriaController::class, 'index'])->name('sistema.auditoria');
        Route::get('/sistema/auditoria/data', [AuditoriaController::class, 'data'])->name('sistema.auditoria.data');
    });

    // Configuración
    Route::middleware('permiso:configurar')->group(function () {
        Route::get('/sistema/configuracion', [ConfiguracionController::class, 'index'])->name('sistema.configuracion');
        Route::put('/sistema/configuracion/datos-negocio', [ConfiguracionController::class, 'actualizarDatosNegocio'])->name('sistema.configuracion.datos-negocio');
        Route::put('/sistema/configuracion/tasa', [ConfiguracionController::class, 'actualizarTasa'])->name('sistema.configuracion.tasa');
        Route::put('/sistema/configuracion/impresora', [ConfiguracionController::class, 'actualizarImpresora'])->name('sistema.configuracion.impresora');
        Route::put('/sistema/configuracion/precios', [ConfiguracionController::class, 'actualizarPrecios'])->name('sistema.configuracion.precios');
        Route::put('/sistema/configuracion/puntos', [ConfiguracionController::class, 'actualizarPuntos'])->name('sistema.configuracion.puntos');
        Route::get('/sistema/configuracion/ticket-prueba', [TicketController::class, 'prueba'])->name('sistema.configuracion.ticket-prueba');
        Route::get('/sistema/backup', [BackupController::class, 'descargar'])->name('sistema.backup');

        // Pantalla Sistema → Impresora y su cola
        Route::get('/sistema/impresora', [ImpresoraController::class, 'index'])->name('sistema.impresora');
        Route::get('/sistema/impresora/data', [ImpresoraController::class, 'data'])->name('sistema.impresora.data');
        Route::get('/sistema/impresora/estado', [ImpresoraController::class, 'estado'])->name('sistema.impresora.estado');
        Route::post('/sistema/impresora/prueba', [ImpresoraController::class, 'prueba'])->name('sistema.impresora.prueba');
        Route::post('/impresiones/{impresion}/reintentar', [ImpresoraController::class, 'reintentar'])->name('impresiones.reintentar');
        Route::post('/impresiones/{impresion}/cancelar', [ImpresoraController::class, 'cancelar'])->name('impresiones.cancelar');
        Route::post('/impresiones/pendientes/imprimir', [ImpresoraController::class, 'imprimirTodas'])->name('impresiones.imprimir-todas');
    });
});
