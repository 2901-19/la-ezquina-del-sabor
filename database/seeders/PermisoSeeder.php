<?php

namespace Database\Seeders;

use App\Models\Permiso;
use Illuminate\Database\Seeder;

class PermisoSeeder extends Seeder
{
    public function run(): void
    {
        $permisos = [
            // Comandas
            ['codigo' => 'crear_comanda', 'descripcion' => 'Crear comanda', 'modulo' => 'Comandas'],
            ['codigo' => 'editar_comanda', 'descripcion' => 'Editar comanda', 'modulo' => 'Comandas'],
            ['codigo' => 'anular_comanda', 'descripcion' => 'Anular comanda', 'modulo' => 'Comandas'],
            ['codigo' => 'imprimir_comanda', 'descripcion' => 'Imprimir comanda', 'modulo' => 'Comandas'],
            ['codigo' => 'marcar_entrega', 'descripcion' => 'Marcar como entregado', 'modulo' => 'Comandas'],
            ['codigo' => 'cobrar', 'descripcion' => 'Procesar cobro', 'modulo' => 'Comandas'],

            // Catálogo
            ['codigo' => 'ver_catalogo', 'descripcion' => 'Ver catálogo', 'modulo' => 'Catálogo'],
            ['codigo' => 'crear_catalogo', 'descripcion' => 'Crear productos, categorías y combos', 'modulo' => 'Catálogo'],
            ['codigo' => 'editar_catalogo', 'descripcion' => 'Editar productos, categorías y combos', 'modulo' => 'Catálogo'],
            ['codigo' => 'eliminar_catalogo', 'descripcion' => 'Eliminar productos, categorías y combos', 'modulo' => 'Catálogo'],
            ['codigo' => 'editar_recetas', 'descripcion' => 'Gestionar recetas', 'modulo' => 'Catálogo'],

            // Inventario
            ['codigo' => 'ver_inventario', 'descripcion' => 'Ver inventario', 'modulo' => 'Inventario'],
            ['codigo' => 'editar_inventario', 'descripcion' => 'Gestionar materias primas', 'modulo' => 'Inventario'],
            ['codigo' => 'comprar', 'descripcion' => 'Registrar compras', 'modulo' => 'Inventario'],
            ['codigo' => 'registrar_merma', 'descripcion' => 'Registrar mermas', 'modulo' => 'Inventario'],

            // Clientes
            ['codigo' => 'ver_clientes', 'descripcion' => 'Ver clientes', 'modulo' => 'Clientes'],
            ['codigo' => 'crear_clientes', 'descripcion' => 'Crear clientes', 'modulo' => 'Clientes'],
            ['codigo' => 'editar_clientes', 'descripcion' => 'Editar clientes', 'modulo' => 'Clientes'],
            ['codigo' => 'eliminar_clientes', 'descripcion' => 'Eliminar clientes', 'modulo' => 'Clientes'],
            ['codigo' => 'ver_canjes', 'descripcion' => 'Ver canjes de puntos', 'modulo' => 'Clientes'],
            ['codigo' => 'emitir_tarjetas', 'descripcion' => 'Emitir tarjetas de regalo', 'modulo' => 'Clientes'],

            // Créditos
            ['codigo' => 'gestionar_creditos', 'descripcion' => 'Gestionar créditos', 'modulo' => 'Créditos'],

            // Jornada
            ['codigo' => 'abrir_jornada', 'descripcion' => 'Abrir jornada', 'modulo' => 'Jornada'],
            ['codigo' => 'cierre_jornada', 'descripcion' => 'Cerrar jornada', 'modulo' => 'Jornada'],

            // Reportes
            ['codigo' => 'ver_reportes', 'descripcion' => 'Ver reportes', 'modulo' => 'Reportes'],
            ['codigo' => 'exportar_reportes', 'descripcion' => 'Exportar reportes', 'modulo' => 'Reportes'],

            // Sistema
            ['codigo' => 'ver_usuarios', 'descripcion' => 'Ver usuarios', 'modulo' => 'Sistema'],
            ['codigo' => 'gestionar_usuarios', 'descripcion' => 'Gestionar usuarios', 'modulo' => 'Sistema'],
            ['codigo' => 'gestionar_permisos', 'descripcion' => 'Configurar permisos por rol', 'modulo' => 'Sistema'],
            ['codigo' => 'configurar', 'descripcion' => 'Configuración del sistema', 'modulo' => 'Sistema'],
            ['codigo' => 'ver_auditoria', 'descripcion' => 'Ver auditoría', 'modulo' => 'Sistema'],
            ['codigo' => 'ver_papelera', 'descripcion' => 'Ver papelera', 'modulo' => 'Sistema'],
            ['codigo' => 'restaurar_registro', 'descripcion' => 'Restaurar registros', 'modulo' => 'Sistema'],
            ['codigo' => 'purgar_registro', 'descripcion' => 'Purgar registros', 'modulo' => 'Sistema'],
        ];

        foreach ($permisos as $permiso) {
            Permiso::updateOrCreate(['codigo' => $permiso['codigo']], $permiso);
        }
    }
}
