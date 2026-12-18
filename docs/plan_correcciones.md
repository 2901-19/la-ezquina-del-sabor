# Plan de correcciones (auditoría ponytail) — La Esquina del Sabor

> Estado: **ejecutado (B0–B7)**. Última verificación: `pint --test` limpio,
> `php artisan test` verde, `npm run build` OK y `migrate:fresh --seed`
> reproducible en PostgreSQL. Los 18 hallazgos de la auditoría ponytail quedaron
> cubiertos. Este documento es el plan normativo de la iteración de correcciones
> derivada de la auditoría ponytail; se ejecutó por bloques con un commit
> atómico por bloque.

## 1. Objetivo

Corregir los bugs y riesgos relevados por la auditoría ponytail (pérdida de
datos por borrados, descuadres de dinero/stock, seguridad de acceso, jornada,
fidelización, rendimiento y limpieza), sin regresiones y sin ampliar alcance.

## 2. Decisiones cerradas (normativas)

1. **Usuarios**: nunca se borran. La acción "eliminar" se reemplaza por
   **desactivar/activar** (`activo`), y el login exige `activo = true`.
2. **Purga de papelera**: `forceDelete` solo si el registro **no está
   referenciado** (mismas validaciones de dependencia que el borrado, más el
   histórico). Purgar un producto/cliente/MP/receta que ya tiene ventas,
   créditos, movimientos o recetas queda **bloqueado** con mensaje claro.
3. **Compras y mermas**: son registros contables/de inventario. Se **quitan de
   la papelera** (no se borran ni restauran desde la UI). Se elimina su uso de
   `SoftDeletes`; la columna `deleted_at` puede quedar pero sin efecto.
4. **Pagos**: un pago nunca excede el saldo pendiente. Se persiste el **monto
   aplicado** (`min(monto, saldo restante)`); el "cambio" en efectivo es solo
   informativo en la UI. Crédito con monto mayor al saldo → rechazado.
5. **Stock por línea**: `movimientos_inventario.comanda_detalle_id`; cada salida
   se asocia a su línea. `editar` reconcilia el delta (agregar/incrementar
   descuenta, quitar/disminuir revierte) **solo cuando el stock ya fue
   descontado** (comanda en `entrega`/`cobrar`/`cerrada`).
6. **Emisión de tarjeta de regalo**: canjear puntos y crear la tarjeta van en
   una sola `DB::transaction()` con `lockForUpdate()` sobre el cliente.
7. **Puntos**: se acumulan sobre el monto pagado **sin** la parte cubierta por
   tarjeta de regalo (no se genera cashback reciclado).
8. **Jornada**: no se puede cobrar/editar/anular/entregar sin jornada abierta;
   no se puede cerrar la jornada con comandas que no estén `cerrada`/`anulada`.
9. **Tasa de apertura**: al abrir la jornada se actualiza también la
   `Configuracion` (`tasa_bcv`), de modo que comandas y cierre usan la misma
   tasa (única fuente `TasaBcvService`).
10. **Margen por defecto**: `params_precios` se guarda como JSON
    `{"margen_default": N}` (no como número suelto); el servicio lo lee correcto.
11. **Fecha de negocio única**: dashboard, reportes y listado usan
    `fecha_creacion` (no `created_at`) para agrupar el día.
12. **Dashboard**: el KPI de dinero cuenta solo comandas `cerrada`; "pedidos del
    día" sigue contando todas las no anuladas.
13. **Login**: `throttle:login` aplicado a la ruta. Se eliminan los limitadores
    sin uso (`api`, `crear-comanda`, `reportes`, `catalogo`).
14. **Respaldo**: no se genera dentro de la petición web. Se ejecuta en
    background (Job en cola) con `Cache::lock` y se sirve el último archivo
    generado.
15. **Código muerto**: se elimina (`Auditable`, `actualizarDesdeApi`,
    `obtenerResumenJornada`, rama duplicada de `TicketController::prueba`,
    limitadores sin uso).

## 3. Reglas de negocio detalladas

### 3.1 Usuarios y login

- `UsuarioController::destroy` deja de existir como borrado físico. Se añade un
  toggle desactivar/activar (`activo = !activo`) con confirmación y auditoría.
- `LoginController` valida `activo => true` en `Auth::attempt` (o lo comprueba
  tras el intento y cierra sesión con mensaje).
- La grilla de usuarios muestra estado "Activo/Inactivo" y el botón cambia de
  etiqueta según el estado.

### 3.2 Papelera y purga segura

- `PapeleraController::purgar` ejecuta, antes de `forceDelete`, las validaciones
  de dependencia y responde `409` si hay referencias:
  - `producto`: bloqueado si tiene `comandaDetalles` (ventas) o es componente de
    un combo (`combo_detalles`).
  - `cliente`: bloqueado si tiene `creditos` o `comandas`.
  - `materia_prima`: bloqueado si tiene `movimientos_inventario` o está en una
    receta (`receta_detalles`).
  - `receta`: bloqueado si está referenciada por un producto (`productos.receta_id`).
- `TIPOS` de la papelera queda solo con `productos`, `recetas`, `clientes`,
  `materias-primas`. Se eliminan `compras` y `mermas`.
- `Compra` y `MovimientoInventario` dejan de usar `SoftDeletes` (no se borran).
- La papelera se **pagina** (DataTables server-side o paginación con total), sin
  `limit(200)` silencioso.

### 3.3 Pagos (monto aplicado)

- En `ComandaService::cobrar` y/o `CobrarComandaRequest::withValidator`:
  - La suma de los `pagos` no puede superar el saldo pendiente.
  - Cada `monto_usd` se recorta al saldo restante en orden (`min(monto, saldo)`).
  - `metodo_pago = credito` con `monto_usd > saldo` → rechazado con mensaje.
- El cambio de efectivo se calcula en la UI y **no** se persiste como pago.

### 3.4 Stock por línea en edición de comanda

- `movimientos_inventario` gana `comanda_detalle_id` (nullable, FK → `set null`).
- `StockService::descontarPorComanda`: descuenta por línea (registra
  `comanda_detalle_id`) en lugar del guard "todo o nada" actual.
- `StockService::revertirPorComanda`: revierte por línea.
- `ComandaService::editar` (dentro de su transacción) reconcilia solo si el
  stock ya fue descontado:
  - agregar línea → descuenta su consumo;
  - incrementar cantidad → descuenta el delta;
  - quitar línea (no entregada) → revierte su consumo;
  - disminuir cantidad → revierte el delta.
- Si la comanda sigue en `montar` (stock aún no descontado), no hay nada que
  reconciliar: el descuento ocurre al pasar a `entrega`.

### 3.5 Fidelización

- `TarjetaRegaloService::emitir`: envolver canje de puntos + creación + auditoría
  en `DB::transaction()`; `lockForUpdate()` sobre el cliente antes de canjear.
- `ComandaService::cobrar`: la base de acumulación de puntos pasa a ser
  `total_usd − Σ(pagos con tarjeta_regalo_id)`, y solo si el resultado es > 0.

### 3.6 Jornada

- `CierreJornadaService::cerrar`: si existen comandas con estado distinto de
  `cerrada`/`anulada`, se rechaza el cierre con mensaje (listando cuántas).
- `ComandaService::cobrar`, `editar`, `anular` y `marcarLineaEntregada`: validar
  jornada abierta (misma regla que ya usa `cambiarEstado`).
- `Jornada/AperturaController`: además de guardar `tasa_bcv_apertura`, guarda
  `Configuracion['tasa_bcv'] = tasa` (y `tasa_bcv_actualizada_en`) para que la
  tasa de la jornada sea la que usan comandas y cierre.

### 3.7 Configuración y dashboard

- Vista `sistema/configuracion.blade.php`: el input del margen envía
  `params_precios` como JSON `{"margen_default": N}` (o se mueve a una clave
  propia); validación `0..100`.
- `DashboardController`: `ventasHoy` filtra `estado_comanda = 'cerrada'` y usa
  `fecha_creacion` (startOfDay) en vez de `created_at`.
- `ReporteService` y `ComandaController::data` ya usan `fecha_creacion`; se
  deja una nota de que es la fecha canónica.

### 3.8 Rendimiento, respaldo y limpieza

- `ClienteController::data`: `withCount('comandas')` y
  `withSum('creditos', 'saldo_pendiente_usd')` (solo `estado = 'pendiente'` se
  evalúa aparte si hace falta; por defecto se suma el saldo pendiente) en la
  consulta base, eliminando las dos consultas por fila.
- `BackupController::descargar`: dispara un Job en cola con `Cache::lock` (evita
  dos dumps concurrentes) y devuelve el último `.sql` existente; si no hay
  archivo y el job está corriendo, responde "generando, reintente".
- Eliminar: `app/Traits/Auditable.php`, `TasaBcvService::actualizarDesdeApi`,
  `ReporteService::obtenerResumenJornada`, la rama duplicada de
  `TicketController::prueba`, y los limitadores `api`, `crear-comanda`,
  `reportes`, `catalogo`.

## 4. Migraciones nuevas

1. **Usuarios**: ninguna (ya existe `activo`).
2. **Stock por línea**: `movimientos_inventario.comanda_detalle_id`
   (nullable, FK `comanda_detalles` `onDelete('set null')`, indexado).
3. **Papelera**: ninguna nueva; se elimina el uso de `SoftDeletes` en `Compra` y
   `MovimientoInventario` (código, no migración). La columna `deleted_at` puede
   permanecer sin uso o droppearse en una migración aparte — se decide en B2.

## 5. Permisos

- Sin permisos nuevos. Se reutiliza el permiso existente de usuarios
  (`gestionar_usuarios`) para el toggle desactivar/activar y `ver_papelera`/
  `purgar_registro` para la papelera. Si la grilla de usuarios usaba un permiso
  distinto para "eliminar", se conserva ese.

## 6. Bloques de trabajo (orden de ejecución)

### B0 — Acceso y seguridad

- Usuario: desactivar/activar en vez de borrar (`activo`), botón y mensaje
  dinámicos, auditoría; quitar el borrado físico.
- Login: exigir `activo = true`.
- Throttle: `->middleware('throttle:login')` en `POST /login`; borrar limitadores
  sin uso (`api`, `crear-comanda`, `reportes`, `catalogo`).
- Tests: usuario inactivo no entra, desactivar conserva comandas, ruta login
  limitada (o test de redirección de throttle si es viable).

### B1 — Dinero, configuración y dashboard

- Pagos: monto aplicado `min(monto, saldo)`, suma ≤ saldo, crédito ≤ saldo
  (request + service); cambio solo en UI.
- Margen: `params_precios` como JSON `{"margen_default": N}` en vista + request;
  validación `0..100`; test de que el margen guardado se aplica.
- Dashboard: `ventasHoy` solo `cerrada` + `fecha_creacion`; renombrar/etiquetar
  KPI si procede.
- Tests: sobrepago recortado, crédito mayor al saldo rechazado, margen aplicado,
  dashboard cuenta solo cerradas.

### B2 — Papelera y purga segura

- `PapeleraController::purgar` con validaciones de dependencia (§3.2).
- Quitar `compras` y `mermas` de `TIPOS`; quitar `SoftDeletes` de `Compra` y
  `MovimientoInventario`.
- Paginar la papelera (sin `limit(200)`).
- Tests: purgar producto con ventas bloqueado, cliente con crédito bloqueado,
  MP con movimientos bloqueada, papelera paginada.

### B3 — Stock por línea en edición de comanda

- Migración `comanda_detalle_id`.
- `StockService`: descuento/reversión por línea.
- `ComandaService::editar`: reconciliación de deltas (§3.4).
- Tests: agregar item tras `entrega` descuenta; quitar item no entregado
  revierte; incrementar/disminuir cantidad ajusta el delta; comanda en `montar`
  no descuenta hasta `entrega`.

### B4 — Fidelización

- `TarjetaRegaloService::emitir` en transacción + `lockForUpdate`.
- Puntos sobre base sin tarjeta de regalo.
- Tests: emisión atómica (fallo de insert revierte puntos), pago con tarjeta no
  acumula puntos por esa porción.

### B5 — Jornada

- Cierre bloqueado con comandas abiertas (§3.6).
- `cobrar`/`editar`/`anular`/`marcarLineaEntregada` exigen jornada abierta.
- Apertura actualiza `Configuracion['tasa_bcv']`.
- Tests: no cobrar sin jornada, no cerrar con comandas abiertas, apertura
  actualiza la tasa de config.

### B6 — Rendimiento, respaldo y limpieza

- `ClienteController::data`: `withCount`/`withSum` (§3.8).
- `BackupController`: Job en cola + `Cache::lock` + servir último archivo.
- Código muerto: borrar `Auditable`, `actualizarDesdeApi`,
  `obtenerResumenJornada`, rama duplicada de `TicketController::prueba`,
  limitadores sin uso.
- Tests: número de consultas del listado de clientes estable; respaldo no
  lanza dos dumps concurrentes; la limpieza no rompe la suite.

### B7 — Cierre y verificación

- `pint --test`, `php artisan test` (suite completa), `npm run build`.
- `migrate:fresh --seed` reproducible en PostgreSQL.
- Actualizar `docs/MATRIZ_PRUEBAS.md` y `docs/RUNBOOK.md` si cambian flujos
  (usuarios, papelera, respaldo, jornada).

## 7. Definición de hecho (por bloque)

1. `./vendor/bin/pint --test` limpio en archivos tocados.
2. `php artisan test` verde (incluye tests nuevos del bloque).
3. `npm run build` sin errores si hubo frontend.
4. Permisos aplicados y probados (caso 403 incluido cuando aplique).
5. Sin `dd`/`dump`/`var_dump`/`console.log` ni TODOs sin issue.
6. Commit atómico por bloque (Conventional Commits en español), push a la rama.

## 8. Supuestos asumidos (revisar antes/if contradice)

- **Pago en exceso**: se recorta a lo aplicable y el cambio es solo informativo;
  no se generan saldos a favor.
- **Purga**: el borrado definitivo de un registro con histórico queda
  **bloqueado** (no se ofrece "forzar"). Si en el futuro se quiere purgar con
  histórico, se haría con un proceso de archivado aparte.
- **Compras/mermas**: al no ser borrables, la integridad stock-ledger se
  preserva por diseño (no hay que revertir stock en restaurar/purgar).
- **Stock por línea**: el descuento sigue ocurriendo al pasar a `entrega`; la
  edición posterior solo reconcilia deltas. En `montar` no hay nada que
  reconciliar.
- **Puntos con tarjeta**: la base de puntos es `total − tarjeta_regalo`; si el
  resto se paga con crédito sigue acumulando (como hoy), salvo decisión en B4.
- **Respaldo**: asume `QUEUE_CONNECTION` disponible (jobs table ya migra). Si no
  hay worker en producción, el Job corre con `sync` y el lock evita duplicados.
- **Fecha canónica**: `fecha_creacion` para el día de negocio; `created_at` se
  conserva como marca técnica pero no se usa para agrupar ventas.

## 9. Trazabilidad de los 18 hallazgos de la auditoría

| # | Hallazgo | Bloque | Evidencia |
| --- | --- | --- | --- |
| 1 | Borrar un usuario borraba sus ventas (CASCADE) | B0 | `UsuarioController::cambiarEstado`; `LoginTest`, `UsuarioCrudTest` |
| 2 | Purgar la papelera borraba historial por CASCADE | B2 | `PapeleraController::motivoNoPurgable`; `PapeleraTest` |
| 3 | Purgar compras/mermas desincronizaba el stock | B2 | Compras y mermas fuera de la papelera y sin `SoftDeletes`; `CompraCrudTest`, `PapeleraTest` |
| 4 | Un pago podía superar la venta (efectivo y crédito) | B1 | `ComandaService::cobrar` + `CobrarComandaRequest`; `ComandaCobroTest` |
| 5 | Editar comanda no descontaba el stock de lo agregado | B3 | `StockService` por línea + reconciliación en `ComandaService::editar`; `ComandaEdicionAnulacionTest` |
| 6 | Emisión de tarjeta no era atómica | B4 | `TarjetaRegaloService::emitir` con transacción y lock; `FidelizacionTest` |
| 7 | Un usuario desactivado podía iniciar sesión | B0 | `LoginController` exige `activo`; `LoginTest` |
| 8 | El rate limit de login estaba definido pero sin usar | B0 | `throttle:login` en la ruta; limitadores muertos eliminados |
| 9 | Se cerraba la jornada con comandas abiertas / se cobraba en una cerrada | B5 | Guardas en `CierreJornadaService` y `ComandaService`; `CierreJornadaTest`, `ComandaEdicionAnulacionTest` |
| 10 | La tasa de apertura no se usaba | B5 | `AperturaController` sincroniza `Configuracion['tasa_bcv']`; `CierreJornadaTest` |
| 11 | El margen por defecto se guardaba mal y nunca aplicaba | B1 | `margen_default` → JSON en `ConfiguracionController`; `ConfiguracionTest` |
| 12 | El dashboard contaba pedidos impagos como ventas | B1 | `DashboardController` filtra `cerrada`; `DashboardTest` |
| 13 | Dashboard y reportes usaban fechas distintas | B1 | Ambos usan `fecha_creacion`; `DashboardTest` |
| 14 | El listado de clientes hacía N+1 | B6 | `withCount`/`withSum`; `ClienteListadoTest` |
| 15 | Pagar con tarjeta de regalo generaba puntos | B4 | Base de puntos sin tarjeta; `FidelizacionTest` |
| 16 | El respaldo corría dentro de la petición web | B6 | `GenerarRespaldo` con `Cache::lock`; `BackupTest` |
| 17 | Código muerto (trait, API de tasa, resumen, rama duplicada, limitadores) | B0/B6 | Eliminado; suite completa |
| 18 | La papelera mostraba solo 200 registros en silencio | B2 | Paginación con total; `PapeleraTest` |
