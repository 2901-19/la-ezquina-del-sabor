# Plan de correcciones — La Esquina del Sabor

> Estado: **ejecutado (B0–B7)**. Última verificación: suite completa verde, `migrate:fresh --seed` reproducible. Este documento es el plan
> normativo de la iteración de correcciones. Se ejecuta vía `/goal` por bloques,
> un commit atómico por bloque, con `pint` + `php artisan test` + `npm run build`
> verdes en cada uno.

## 1. Objetivo

Corregir los bugs/mejoras relevados en la revisión de interfaz (dashboard,
comandas, productos, recetas, combos, inventario, clientes, tarjetas de regalo,
créditos) y aplicar las decisiones de diseño acordadas, sin regresiones.

## 2. Decisiones cerradas (normativas)

1. **Categorías**: se eliminan de todo el sistema (tabla, columna, modelo,
   rutas, requests, seeders, tests y chips del POS).
2. **Comanda — anular**: estado `anulada`; solo si no hay ningún cobro **y**
   ningún item entregado. No reutiliza número, no aparece en activas/cocina, no
   es reactivable; solo se ve en Historial.
3. **Comanda — editar**: ver reglas en §3.
4. **Cobrar al crear**: confirmación previa + botones "Solo enviar a cocina" /
   "Cobrar ahora".
5. **Borrado lógico**: general + vista de papelera/restaurar (alcance en §3).
6. **Lote/paquete**: equivalencia fija por materia prima, editable solo en el
   modal de editar MP (no por compra). Stock siempre en unidades.
7. **Combos**: descuento sobre el precio del combo (no por componente), con
   porcentaje **o** monto fijo (monto ≤ precio sin descuento).
8. **Layout**: topbar = título + acciones; segunda fila = tabs del módulo.

## 3. Reglas de negocio detalladas

### 3.1 Comanda — edición

- Se puede editar **sin restricción de cobro** para **agregar productos** y
  ajustar la **nota general**.
- Para **quitar** un item, **cambiar su cantidad**, **nota de producto** o
  **tipo de entrega**, el item debe estar **no entregado**.
- El **cliente no se puede editar**.
- Al agregar productos el total se recalcula y queda un **nuevo saldo**; ese
  saldo se cobra con un **nuevo cobro** (el modal de cobro muestra el saldo
  pendiente actual).
- Guardas:
  - Si la comanda está `cerrada` y se le agrega un item, pasa a `cobrar`
    (por el nuevo saldo).
  - Si al quitar/disminuir items el nuevo total quedara **por debajo de lo ya
    pagado**, se bloquea con mensaje (no se permite saldo negativo). Alternativa
    de negocio: registrar una nota de crédito — **queda pendiente de decisión**,
    por defecto se bloquea.

### 3.2 Comanda — anulación

- Solo si `estado_comanda != cerrada`, **sin pagos** y **todos los items sin
  entregar**.
- Pasa a `anulada`. Se audita. No consume stock (nunca se descontó porque el
  stock se descuenta al pasar a `entrega`).
- Visible únicamente en Historial (filtro por estado `anulada`).

### 3.3 Borrado lógico y papelera

- Entidades con soft-delete (`deleted_at` + `SoftDeletes`):
  `productos` (incluye combos), `recetas`, `clientes`, `materias_primas`,
  `compras`, `movimientos_inventario` (aquí viven las mermas).
- **Sin** soft-delete (quedan como están):
  - `usuarios` (ya usan `activo`), `roles`/`permisos` (no se borran).
  - `jornadas`, `comandas` (usa `anulada`), `pagos`, `abonos_credito`,
    `historial_puntos`, `creditos`, `tarjetas_regalo` (registros contables).
- Bloqueos por dependencia (borrado no permitido, mensaje claro):
  - `receta` referenciada por un producto activo.
  - `materia_prima` usada en una receta activa.
  - `cliente` con crédito pendiente (saldo > 0).
  - `producto`/`combo` con comandas activas → se permite soft-delete (queda
    histórico), **sin** bloqueo (es la razón de ser del borrado lógico).
- Vista **Papelera** (una por entidad o una sola con pestañas; se implementa
  como una vista con pestañas por tipo): listar borrados, **Restaurar** y
  **Purgar** (borrado definitivo). Permisos en §5.

### 3.4 Inventario — lote/paquete

- `materias_primas.unidades_por_paquete` (nullable): unidades que contiene un
  paquete/lote. Editable en el modal de editar MP.
- Registro de compra con dos modos:
  - **Por unidad**: `cantidad` + `costo_unitario` (comportamiento actual).
  - **Por paquete**: `cantidad_paquetes` + `precio_paquete`; el sistema calcula
    `unidades = cantidad_paquetes × unidades_por_paquete` y
    `costo_unitario = precio_paquete / unidades_por_paquete`.
- El stock se guarda y se muestra **en unidades**; se añade una columna/ayuda
  con el equivalente en paquetes (`unidades / unidades_por_paquete`).
- Si la MP no tiene `unidades_por_paquete`, el modo "por paquete" queda
  deshabilitado.

### 3.5 Combos — descuento

- El combo sigue siendo un `Producto` (`es_combo = true`).
- El descuento vive en `productos`: `tipo_descuento` (`porcentaje` | `monto`) y
  `valor_descuento`.
- `precio_usd` del combo = `suma(precio componentes × cantidad)` − descuento.
  - Porcentaje: `suma × (1 − valor/100)`.
  - Monto: `suma − valor`, con `valor ≤ suma` (validación).
- Se elimina `combo_detalles.porcentaje_descuento` (quedaba por componente).
- Al cambiar el precio de un componente, los combos que lo usan se recalculan
  (ya existe `recalcularCombosConComponente`).

### 3.6 POS sin categorías

- Se eliminan los chips de categoría. Queda **búsqueda + paginación** (scroll o
  paginado; se decide en implementación, preferiblemente scroll infinito/paginado
  simple del listado de productos).

## 4. Migraciones nuevas

1. **Drop categorías**: eliminar FK + columna `productos.categoria_id`; drop
   tabla `categorias`; ajustar seeders/tests.
2. **Soft deletes**: `deleted_at` en `productos`, `recetas`, `clientes`,
   `materias_primas`, `compras`, `movimientos_inventario`.
3. **Comanda `anulada`**: ampliar enum `estado_comanda` con `anulada`.
4. **Combos**: `productos.tipo_descuento` (enum nullable) + `valor_descuento`
   (decimal nullable); drop `combo_detalles.porcentaje_descuento`.
5. **Lote/paquete**: `materias_primas.unidades_por_paquete` (decimal nullable);
   en `compra_detalles`: `modo_cantidad` (enum `unidad|paquete`, default
   `unidad`), `cantidad_paquetes` (nullable), `precio_paquete` (nullable).

## 5. Permisos

- Renombrar `eliminar_comanda` → `anular_comanda` (seeders + rutas + views +
  tests).
- Añadir: `ver_papelera`, `restaurar_registro`, `purgar_registro`.
- Sincronizar en `PermisoSeeder` y `PermisoRolSeeder` (admin/encargado).

## 6. Bloques de trabajo (orden de ejecución)

### B0 — ✅ Fixes rápidos (bajo riesgo, alto impacto)

- `window.bootstrap = bootstrap` en `resources/js/app.js` (arregla ficha de
  cliente, créditos, tarjetas).
- `resources/views/clientes/tarjetas.blade.php`: `tienePermiso` →
  `@can('permiso', 'emitir_tarjetas')`.
- Reset central de modales: al abrir un modal cuyo form termina en `/store`,
  `form.reset()`, `_method=POST`, título "Nuevo …", limpiar sub-formularios
  (componentes/ingredientes). Aplicar en productos, recetas, combos, clientes,
  usuarios.
- Dashboard:
  - KPIs en una sola fila (rejilla de 5 o `row-cols`), alertas como tarjeta
    independiente.
  - Quitar paneles "Estado de jornada" y "Tasa BCV" (duplican topbar).
  - Topbar: chip de tasa clicable con icono de edición → `sistema/configuracion#tasa`.
  - Anclar `id="tasa"` al panel de tasa en `sistema/configuracion.blade.php`.
  - Fila de comanda activa → abre `comandas/pedidos?comanda={id}` y Pedidos abre
    `modalVerComanda`.
- Historial de comandas: `orderByDesc('fecha_creacion')`.
- Referencias muertas `numero_correlativo` → `numero_correlativo_diario`
  (Créditos, auditoría, ficha de cliente).
- Inventario: unificar unidades (`ud, kg, g, lb, lt, ml`) en seeder, select y
  validación `in:`; `notas`→`referencia` normalizado a **`nota`**; formatear
  fechas/monedas/enums en tablas y modales (sin valores crudos).
- Tests de regresión para cada fix.

### B1 — ✅ Layout global

- Secciones en `layouts/app.blade.php`: `@section('page_title')`,
  `@section('page_actions')`, `@section('page_tabs')`.
- Topbar renderiza título + acciones; segunda fila renderiza tabs.
- Migrar todas las vistas (dashboard, comandas, cocina, catálogo, inventario,
  clientes, tarjetas, créditos, jornada, reportes, sistema) quitando `page-head`
  y `_tabs` duplicados.
- Verificación visual móvil/escritorio.

### B2 — ✅ Comandas

- Crear: modal de confirmación (resumen + cliente + total) y, tras crear,
  botones "Solo enviar a cocina" / "Cobrar ahora" (abre modal de cobro con
  saldo).
- Editar: endpoint + modal con reglas de §3.1 (quitar/editar solo no entregado;
  agregar siempre; cliente bloqueado; total recalculado; guarda de saldo
  negativo).
- Anular: acción con confirmación y validaciones de §3.2; estado `anulada` en
  enum + permisos + auditoría.
- Historial: orden descendente, filtro por `anulada`, mostrar jornada/fecha.
- Tickets: comanda cocina primario, venta secundario (mantener ambos).

### B3 — ✅ Fuera categorías

- Migración drop categorías.
- Eliminar `Categoria` (modelo/controlador/rutas/requests/seeder/tests).
- Quitar `categoria_id` de productos y combos (requests, vistas, seeders, POS).
- POS: solo búsqueda + paginación.

### B4 — ✅ Borrado lógico + papelera

- Migraciones `deleted_at`.
- `SoftDeletes` en los 6 modelos + scope `solo activos` en listados y POS.
- Bloqueos por dependencia (receta↔producto, MP↔receta, cliente↔crédito).
- Vista **Papelera** con pestañas: listar, restaurar, purgar; permisos nuevos.
- Tests de bloqueo, restauración y purga.

### B5 — ✅ Compras por lote/paquete

- Migración equivalencia + campos de compra.
- `CompraController`/`CompraService`: cálculo de unidades y costo unitario según
  modo; guardado consistente.
- UI: toggle "por unidad / por paquete", campos dinámicos; edición de
  `unidades_por_paquete` en modal de MP; visualización unidades/paquetes en
  tablas y modales.
- Tests de cálculo (unidad y paquete), redondeo y equivalencia.

### B6 — ✅ Descuento de combos

- Migración de columnas + drop `combo_detalles.porcentaje_descuento`.
- `ComboService`: descuento %/monto sobre el precio del combo; validación monto
  ≤ suma; recálculo al cambiar componentes.
- UI de combos: selector tipo (porcentaje/monto) + valor; precio resultante.
- Tests de porcentaje, monto, monto > precio (rechazo) y recálculo por componente.

### B7 — ✅ Cierre

- `pint --test`, `php artisan test` (suite completa), `npm run build`.
- `migrate:fresh --seed` reproducible en PostgreSQL.
- Actualizar `docs/MATRIZ_PRUEBAS.md` y `docs/RUNBOOK.md` si cambian flujos.

## 7. Definición de hecho (por bloque)

1. `./vendor/bin/pint --test` limpio en archivos tocados.
2. `php artisan test` verde (incluye tests nuevos del bloque).
3. `npm run build` sin errores si hubo frontend.
4. Permisos aplicados y probados (caso 403 incluido).
5. Sin `dd`/`dump`/`var_dump`/`console.log` ni TODOs sin issue.
6. Commit atómico por bloque (Conventional Commits en español), push a la rama.

## 8. Supuestos asumidos (revisar antes/if contradice)

- **Saldo negativo por edición**: por defecto se **bloquea** bajar el total por
  debajo de lo pagado. Si se quiere nota de crédito, decidirlo en B2.
- **Añadir items a comanda `cerrada`** la reabre a `cobrar` por el nuevo saldo.
- **Anular** no libera ni reutiliza el número.
- **Papelera** es una vista con pestañas por tipo de entidad (no N vistas).
- **Compra por paquete**: si `unidades_por_paquete` es null, el modo paquete
  queda deshabilitado para esa MP.
- **Descuento de combo**: `valor_descuento` en monto se expresa en USD.
- El ticket de **venta** se mantiene como opción secundaria (no se elimina).
