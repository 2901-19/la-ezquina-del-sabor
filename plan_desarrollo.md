Plan de Desarrollo — La Esquina del Sabor
Work Breakdown Structure (WBS) · Equipo de 3 desarrolladores · Estimación: ≈173 días-hombre / 16-17
semanas. Documento generado el 07/09/2026.
0. Estrategia de asignación del equipo
| Dev  Rol / Foco  | Áreas de propiedad  |     |     |
| ---------------- | ------------------- | --- | --- |
Dev  Backend y lógica  Servicios (Comanda, Pago, Stock, Credito, Punto), controladores, reglas de
1  de negocio  estados, endpoints, cálculos de precios/costos, validación, tests unitarios
de negocio.
Dev  Frontend / UI  Vistas Blade, componentes de layout, toma de pedido (carrito), kanban de
2  (Design System)  cocina, modales de cobro, DataTables, JS, adherencia estricta a DESIGN.md
y assets/app.css.
Dev  Datos, seguridad,  Migraciones de soporte, auth/permisos (middleware), auditoría, backups,
3  reportes e infra  impresión térmica, reportes/exportación, configuración global, despliegue,
QA/E2E.
Convenciones obligatorias para los 3: Pull Request por módulo con ramas feature/<modulo>,
formateo con Pint, pruebas PHPUnit en los servicios, tokens del DESIGN.md para cualquier
tarea de UI, y mantener los endpoints server-side de DataTables (*.data).
1. Cronograma maestro (visión de 16 semanas / ~4 meses)
| Semanas  Fase       | Dev 1                 | Dev 2  | Dev 3           |
| ------------------- | --------------------- | ------ | --------------- |
| 1-2  Fase 1 · Base  | Reglas de negocio de  | —      | Migraciones,    |
|                     | catálogo              |        | permisos infra  |
2-4  Fase 2 ·  Ingredientes/costo/combos  UI recetas y  Grid de permisos +
| Catálogo  | backend  | combos  | seeds  |
| --------- | -------- | ------- | ------ |
avanzado
3-9  Fase 3 · Núcleo  Estados, stock, cobro, crédito  Toma de pedido,  Impresión 80mm +
| comandas ⭐  | embed  | kanban, cobro UI  | auditoría  |
| ----------- | ------ | ----------------- | ---------- |
8-9  Fase 4 ·  Alertas y costos por tasa  Badges y alertas  Reporte mermas
| Inventario  |     | UI  | (datos)  |
| ----------- | --- | --- | -------- |
inteligente

9-10  Fase 5 · Clientes  Puntos, regla configurable  Detalle cliente,  Tarjetas de regalo
| y fidelización  |     | tarjetas UI  | backend  |
| --------------- | --- | ------------ | -------- |
Fase 6 · Créditos
| 10-11  | Abonos y seguimiento  | UI créditos  | —   |
| ------ | --------------------- | ------------ | --- |
(fiado)
11-12  Fase 7 · Cierre  Resumen y cuadre de caja  UI cierre  —
de jornada
| 12-14  Fase 8 ·  | —   | UI reportes  | Exportación  |
| ---------------- | --- | ------------ | ------------ |
Reportes  Excel/PDF
13-15  Fases 9-10 ·  Parámetros globales  UI configuración  Permisos,
Config +  auditoría, backup,
hardening  rendimiento
15-16  Fase 11 · QA  Tests de servicios  Tests E2E UI  UAT y concurrencia
integral
Fase 12 ·  Instalación en
| 16-17  | —   | —   |     |
| ------ | --- | --- | --- |
Despliegue  estación, runbook
Ruta crítica: Fase 1 → Fase 2 → Fase 3 (culminación) → Fase 6/7 → Fase 8 → QA →
Despliegue.
2. WBS detallado por fase
Columnas: ID · Tarea (nivel más bajo) · Cx (complejidad: A=Alta, M=Media, B=Baja) · dh (esfuerzo en días-
hombre) · Dev · Dep (dependencias) · Entregable.
Fase 1 · Base de datos, autenticación y permisos
| ID  Tarea  |     | Cx  dh  Dev  | Dep  Entregable  |
| ---------- | --- | ------------ | ---------------- |
F1- Auditoría del estado actual: confirmar migraciones  B  1  3  —  Repo estable y
T01  aplicadas y seeders ejecutables en PostgreSQL (limpiar  reproducible
package-lock pendiente, arreglar .env por dev)
F1- Estándares: Pint, ramas/PR, plantilla de commit,  B  1  3  F1- Guías del
| T02  README de contribución  |     |     | T01  equipo  |
| ---------------------------- | --- | --- | ------------ |

F1- Migración `jornadas`: agregar columnas `monto_inicial` B 0.5 3 F1- Migración
T03 y `monto_final` (hoy se validan pero no se guardan) T01 aplicada
F1- Migración tabla `auditoria` (usuario, acción, entidad, id, M 1.5 3 F1- Tabla + modelo
T04 datos_json, fecha) como base de trazabilidad T03 Auditoria
F1- Migración `configuracion`: claves nuevas (datos B 1 3 F1- Claves + seeder
T05 negocio, impresora, regla_puntos, params_precios) T03
F1- Catálogo completo de permisos por acción M 2 3 F1- Seeds de
T06 (crear/cobrar/entregar comanda, CRUD catálogo, T01 permisos
inventario, reportes, usuarios, cierre jornada…) → seeds
en permisos y permiso_rol
F1- Infraestructura de autorización: middleware/custom A 3 3 F1- Autorización
T07 Gate can:permiso + aplicación a rutas existentes T06 funcional
F1- Semilla/recálculo de recetas.costo_total_usd y M 1.5 1 F1- Servicio
T08 mecanismo de recálculo por servicio (preparación F2) T03 CostoReceta
F1- Suite de tests base: bootstrap PHPUnit, test humo M 2 3 F1- Tests verdes
T09 login + CRUD básico (regresión) T07
Fase 2 · Catálogo avanzado (Recetas/Ingredientes, Combos, Costos)
ID Tarea Cx dh Dev Dep Entregable
F2- Endpoints RecetaDetalle CRUD: agregar/quitar/editar M 1.5 1 F1-T08 API
T01 ingrediente con cantidad y unidad ingredientes
F2- Algoritmo costo de receta: Σ (cantidad × M 1.5 1 F2-T01 Costo
T02 costo_unitario_usd de materia prima) × tasa BCV automático
vigente → actualiza recetas.costo_total_usd
F2- Endpoints ComboDetalle: componentes del combo + M 2 1 F1-T01 API combos
T03 porcentaje_descuento + cálculo del precio del combo completa
sobre suma de componentes
F2- Endpoint productos: recalcular precio_usd por M 1.5 1 F2-T02 Precios
T04 margen si su receta cambió (o precio definido) consistentes

F2- UI Recetas: pantalla de detalle con tabla dinámica de M 2.5 2 F2- Vista recetas
T05 ingredientes (picker materia prima, cantidad, costo en T01,
vivo con par USD/Bs) F2-T02
F2- UI Combos: selector de productos componentes + A 3.5 2 F2-T03 Vista combos
T06 input de descuento + preview del precio calculado
F2- UI Productos: vincular receta y mostrar costo/margen B 1 2 F2- Vista
T07 actualizados; alerta si receta sin ingredientes T04, productos
F2-T05
Fase 3 · Núcleo operativo: Comandas (ruta crítica) ⭐
Bloque A — Toma de pedido
ID Tarea Cx dh Dev Dep Entregable
F3- Componente "Toma de pedido" (carrito): catálogo A 3.5 2 F2- Carrito
T01 clicable, líneas con cantidad, tipo de entrega por línea T07 funcional
(Aquí/Llevar/Delivery), nota por producto, cliente
(registrado o temporal), teléfono delivery
F3- Endpoint POST /comandas extendido: validar líneas A 3 1 F1- Store
T02 [producto_id, cantidad, tipo_entrega, nota] + headers T07, completo
(cliente, delivery, notas) + guardado atómico en F3-
transacción T01
F3- Mover creación a ComandaService (ya existente, hoy M 1.5 1 F3- Servicio
T03 sin uso) + calcularTotales() al cambiar líneas T02 integrado
F3- Correlativo robusto: reemplazar count()+1 por M 1.5 1 F3- Numeración
T04 contador real por jornada (índice único jornada_id + T02 estable
numero) tolerando borrados
F3- Modal/Form final de nueva comanda integrado al M 2 2 F3- UX de toma
T05 carrito (validación HTML + mensajes SweetAlert2) T01, de pedido
F3-
T02
Bloque B — Flujo de estados, cocina y entrega
ID Tarea Cx dh Dev Dep Entregable

F3- Endpoint transición de estado POST  A  2.5  1  F3- Máquina de
| T06  /comandas/{id}/estado con reglas:  |     | T03  estados  |
| --------------------------------------- | --- | ------------- |
montar→entrega→cobrar→cerrada; bloquear inválidas;
validar jornada abierta
F3- Consumo de stock por receta: al confirmar comanda,  F2- Descuento
|     | A  3  1  |     |
| --- | -------- | --- |
T07  descontar materia prima de cada producto vía  T02,  automático
| RecetaDetalle; stock insuficiente → advertencia  |     | F3- |
| ------------------------------------------------ | --- | --- |
T06
| F3- Kanban de cocina vivo: 3 columnas  | A  4  2  | F3- Cocina  |
| -------------------------------------- | -------- | ----------- |
T08  (Montar/Entrega/Cobrar) con tarjeta de comanda según  T06  operativa
DESIGN.md (número display, cliente, tiempos, líneas con
tipo de entrega, notas, carril 3px) + polling o WebSocket
| F3- Endpoint entrega parcial: POST  | M  1.5  1  | F3- Entrega  |
| ----------------------------------- | ---------- | ------------ |
T09  /comandas/{id}/lineas/{linea}/entregar (flag entregado  T06  granular
por línea)
F3- UI cocina: marcar línea entregada, mover comanda entre  F3- Operación
|                                 | M  2.5  2  |              |
| ------------------------------- | ---------- | ------------ |
| T10  columnas con confirmación  |            | T09  cocina  |
F3- Búsqueda/localización de comanda activa por número,  M  1.5  1  F3- Localizar
T11  nombre o descripción de cliente (endpoint +  T03  rápido
autocomplete)
F3- Pantalla "Entrega" para recepcionista: localizar y confirmar  M  2.5  2  F3- Entrega al
| T12  entrega de comanda  |     | T11,  cliente  |
| ------------------------ | --- | -------------- |
F3-
T10
Bloque C — Cobro y cierre de venta
| ID  Tarea  | Cx  dh  Dev  | Dep  Entregable  |
| ---------- | ------------ | ---------------- |
F3- Servicio PagoService: registrar Pago (método:  M  2  1  F3- Registro de
T13  efectivo/transferencia/punto/tarjeta/crédito), montos  T03  pagos
USD/Bs con tasa aplicada, redondeo controlado
F3- Endpoint POST /comandas/{id}/cobrar: aplica pagos,  A  3.5  1  F3- Comanda
T14  puntos/tarjeta de regalo, descuenta stock pendiente,  T13,  cerrada
| cierra comanda (regla FR-013: total entregado + cobrado)  |     | F3- |
| --------------------------------------------------------- | --- | --- |
T07

F3- Modal de cobro UI: métodos de pago, monto recibido,  A  3.5  2  F3- Cobro fluido
| T15  cálculo de cambio, par USD/Bs en display tabular  |     | T14  |
| ------------------------------------------------------ | --- | ---- |
F3- Refinar histórico de ventas (DataTable de comandas  F3- Histórico
|     | M  2.5  | 2   |
| --- | ------- | --- |
T16  cerradas) con filtros: fecha, método de pago, cliente,  T14  consultable
estado
Bloque D — Impresión térmica
| ID  Tarea  | Cx  dh  Dev  | Dep  Entregable  |
| ---------- | ------------ | ---------------- |
F3- Servicio de impresión 80mm (ESC/POS o FPDF) para  A  3.5  3  F3-T03,  Ticket
T17  comanda de cocina y ticket de venta (datos negocio,  F1-T05  térmico
n° comanda, líneas, tasas, totales)
F3- Botón único "Imprimir" en creación de comanda y en  B  1  2  F3-T17  Impresión 1-
T18  cocina; integración con configuración de impresora  click
(F9)
Fase 4 · Inventario inteligente
| ID  Tarea  | Cx  dh  | Dev  Dep  Entregable  |
| ---------- | ------- | --------------------- |
F4- Alertas de stock: endpoint de materias primas con  M  1.5  1  F3- Estados de
T01  estado bajo/crítico (reusar StockService::verificarStock)  T07  stock
F4- UI Inventario: badges stock bajo/crítico, tarjeta de  M  2  2  F4- Visibilidad de
T02  alertas en dashboard, aviso al registrar compra/merma  T01  stock
F4- Actualización de costos por tasa BCV: recalcular costo  M  1.5  1  F2- Costos al día
T03  de recetas y precios por margen cuando cambie la tasa  T02
F4- Datos backend de reporte de mermas por período  B  1  3  F1- Fuente de
| T04  (consulta agrupada)  |     | T01  reporte  |
| ------------------------- | --- | ------------- |
F4- Refinar vista compras/mermas: orden, filtros por rango  M  2  2  F4- Control de
| T05  de fecha, totales  |     | T02  mermas  |
| ----------------------- | --- | ------------ |
Fase 5 · Clientes y fidelización (puntos + tarjetas de regalo)

| ID  Tarea  | Cx  dh  Dev  | Dep  Entregable  |
| ---------- | ------------ | ---------------- |
F5- Regla de acumulación de puntos configurable  M  1.5  1  F1-T05  Puntos
T01  (configuracion.regla_puntos) + HistorialPunto al  parametrizables
acumular/canjear
F5- Registro de historial de puntos  B  1  1  F5-T01  Trazabilidad de
| T02  (acumulación/canje) en historial_puntos con  |     | puntos  |
| ------------------------------------------------- | --- | ------- |
motivo
F5- Backend tarjetas de regalo: emisión desde puntos,  A  3  3  F5-T01  Tarjetas
T03  saldo, canje, estado; hook de pago con tarjeta  funcionales
F5- UI detalle de cliente: historial de comandas,  A  3.5  2  F5- Ficha de cliente
| T04  créditos, puntos y tarjetas en una ficha  |     | T02,  |
| ---------------------------------------------- | --- | ----- |
F5-T03
F5- UI tarjetas de regalo: emitir, consultar saldo,  M  2.5  2  F5-T03  Gestión de
| T05  canjear  |     | tarjetas  |
| ------------- | --- | --------- |
F5- Aplicar puntos/tarjeta como medio de pago en el  M  1.5  1  F3- Pago con
| T06  modal de cobro (integra F3-T15)  |     | T14,  fidelización  |
| ------------------------------------- | --- | ------------------- |
F5-T03
Fase 6 · Créditos (venta fiada)
| ID  Tarea  | Cx  dh  | Dev  Dep  Entregable  |
| ---------- | ------- | --------------------- |
F6- Crear crédito desde el cobro: cuando método =  M  1.5  1  F3- Fiado al
T01  crédito, crear Credito con saldo pendiente (integrar  T14  cobrar
CreditoService::crearCredito)
F6- Endpoint abonos: POST /creditos/{id}/abonos con  M  1.5  1  F6- Abono
T02  método, monto, tasa aplicada; seed AbonoCredito  T01,  registrado
F1-
T04
| F6- Automatizar estados del crédito       | B  0.5  | 1  F6- Estados  |
| ----------------------------------------- | ------- | --------------- |
| T03  (pendiente→parcial→pagado) mediante  |         | T02  correctos  |
CreditoService::getEstadoCredito

F6- UI créditos completo: detalle de deuda, historial de  A  3  2  F6- Seguimiento
T04  abonos, botón "Registrar abono", saldo por cliente  T02  de fiado
F6- Integrar saldo/estado del crédito en ficha del cliente  F6-
|                                                | B  1  | 2     | Vista unificada  |
| ---------------------------------------------- | ----- | ----- | ---------------- |
| T05  (F5-T04) y alertas de clientes con deuda  |       | T03,  |                  |
F5-
T04
Fase 7 · Cierre de jornada y cuadre de caja
| ID  Tarea  | Cx  dh  | Dev  Dep  | Entregable  |
| ---------- | ------- | --------- | ----------- |
F7- Endpoint POST /jornadas/{id}/cerrar: validar política  M  1.5  1  F3-T14  Cierre
T01  (aviso de comandas sin cobrar o forzar), fecha_cierre,  funcional
tasa_bcv_cierre, monto_final, estado cerrada
F7- Resumen del día: agrupación por método de pago,  A  2.5  1  F7-T01  Resumen
T02  totales USD/Bs, créditos emitidos, puntos, mermas →  completo
resumen_cierre_json
F7- Cuadre de caja: comparar ventas por método de pago  M  2  1  F7-T02  Cuadre
T03  contra lo registrado (esperado vs. real) y diferencia  certero
F7- Verificar reset de correlativo en la nueva jornada  B  0.5  1  F3- Contador
| T04  (contador por jornada)  |     | T04,  | reiniciado  |
| ---------------------------- | --- | ----- | ----------- |
F7-T01
F7- UI cierre de jornada con resumen detallado (según  A  3  2  F7- Cierre
T05  prototipo Vistas-del-sistema): sección por método,  T03,  presentable
| comparativo, imprimible  |     | F3-T17  |     |
| ------------------------ | --- | ------- | --- |
F7- Guard de jornada cerrada: bloquear toma/cobro de  M  1.5  2  F7-T01  Operación
T06  pedidos si no hay jornada abierta (UX clara)  protegida
Fase 8 · Reportes y estadísticas + exportación
| ID  Tarea  | Cx  dh  Dev  | Dep  | Entregable  |
| ---------- | ------------ | ---- | ----------- |
F8- Reporte de ventas diario/semanal/mensual con  M  2  3  F3-T16  Ventas por
T01  filtros (fecha, método pago, cliente) — extender  período
ReporteService

F8- Reporte de productos más vendidos por período  M  2  3  F3-T16  Top productos
T02  (por líneas de comanda_detalles)
| F8- Reporte de mermas por período (consumir F4- |       |            | Mermas por  |
| ----------------------------------------------- | ----- | ---------- | ----------- |
|                                                 | B  1  | 3  F4-T04  |             |
| T03  T04)                                       |       |            | período     |
F8- Reporte de créditos generados y pendientes de  B  1  3  F6-T03  Créditos del
| T04  cobro (listado + totales)  |     |     | período  |
| ------------------------------- | --- | --- | -------- |
F8- Comparación entre períodos (hoy vs. ayer, mes vs.  M  2  3  F8-T01  Reporte
| T05  mes anterior) con % de variación  |     |     | comparativo  |
| -------------------------------------- | --- | --- | ------------ |
F8- Exportación de reportes: Excel (Maatwebsite) y  A  4  3  F8- Export real
T06  PDF (FPDF) por reporte; reemplazar el stub roto  T01…T05
ReporteController::exportar
F8- UI Reportes: pestañas por reporte, filtros, tablas  M  2.5  2  F8-T01,  Panel de
| T07  resumen y botones exportar/imprimir  |       | F8-T06     | reportes      |
| ----------------------------------------- | ----- | ---------- | ------------- |
| F8-                                       |       |            | Impresión de  |
| Impresión vía navegador de cada reporte   | B  1  | 2  F8-T07  |               |
| T08                                       |       |            | reportes      |
Fase 9 · Configuración global
| ID  Tarea  | Cx  dh  Dev  | Dep  | Entregable  |
| ---------- | ------------ | ---- | ----------- |
F9- Parámetros globales de precios (margen por  M  1.5  1  F1-T05  Precios globales
T01  defecto, redondeo) leídos por PrecioService
F9- Configuración de impresora: tipo, conexión,  M  2  3  F3-T17, F1- Impresora
| T02  ancho 80mm + test de impresión  |     | T05  | configurable  |
| ------------------------------------ | --- | ---- | ------------- |
F9- Datos del negocio (nombre, dirección, RIF,  B  1  3  F3-T17, F1- Tickets con
T03  teléfono) mostrados en tickets y reportes  T05  identidad
F9- UI Configuración con secciones (Tasa, Precios,  M  2.5  2  F9- Panel de
T04  Impresora, Negocio) tipo formulario por  T01…T03  configuración
pestañas
F9- Actualización manual de tasa durante jornada  B  1  1  F1-T05  Tasa actualizable
T05  con registro de fecha/hora del cambio

Fase 10 · No funcionales, seguridad y auditoría
| ID  Tarea  | Cx  dh  | Dev  Dep  | Entregable  |
| ---------- | ------- | --------- | ----------- |
F10- Auditoría de acciones sensibles (cobro, crédito,  A  3  3  F1- Trazabilidad
T01  inventario, cierre, cambios de precios): escritura en  T04  completa
auditoria vía middleware/log
F10- Backup automático de PostgreSQL (cron/tarea  M  2  3  F1- Respaldos
T02  programada + backup manual descargable)  T01  garantizados
F10- Revisión y aplicación de permisos granulares a todas  M  2  3  F1- Rutas
| T03  las rutas (pasada final)  |     | T07  | autorizadas  |
| ------------------------------ | --- | ---- | ------------ |
F10- Optimización: índices en comanda_detalles, pagos,  M  2.5  1  F3- Rendimiento ok
| T04  creditos, movimientos_inventario; eliminar N+1 en  |     | T16  |     |
| ------------------------------------------------------- | --- | ---- | --- |
DataTables
F10- Manejo de errores y logging consistente (excepciones  B  1  3  —  Logs
| T05  en cobro/cierre/créditos)  |     |     | accionables  |
| ------------------------------- | --- | --- | ------------ |
F10- Garantizar operación en red local (sin internet salvo  M  1.5  3  F1- POS tolerante a
| T06  tasa, con fallback documentado 42.50)  |     | T01  | cortes  |
| ------------------------------------------- | --- | ---- | ------- |
Fase 11 · Pruebas integrales y QA
| ID  Tarea  | Cx  dh  Dev  | Dep  | Entregable  |
| ---------- | ------------ | ---- | ----------- |
F11- Plan de pruebas: matriz FR→caso, datos de prueba  Matriz de
|     | M  1.5  3  | F1-T01  |     |
| --- | ---------- | ------- | --- |
T01  realistas (catálogo canónico: Hamb. Esquina $5,50,  pruebas
Perro $3,00, etc.)
F11- Tests unitarios/integración: Comanda, Stock,  A  4  1  Fase 3-7  Suite de
T02  Credito, Punto, Pago, Jornada, Reporte (jornada  negocio
completa simulada: 6 comandas $111,25 / Bs
4.728,13)
F11- Tests E2E del flujo operativo completo: login →  M  3  2  Fase 3-7  Flujo
T03  apertura → tomar pedido → imprimir → cocinar →  verificado
entregar → cobrar → crédito → cierre

F11- Pruebas de concurrencia (3 puestos) y validación de  M  2  3  F10-T04  RNF
| T04  respuesta < 2 s (RNF)  |     |     | cumplidos  |
| --------------------------- | --- | --- | ---------- |
F11- UAT con datos de demo + corrección de bugs  F11- Producto
|                    | M  3  | 3        |           |
| ------------------ | ----- | -------- | --------- |
| T05  descubiertos  |       | T01…T04  | aceptado  |
Fase 12 · Despliegue
| ID  Tarea  | Cx  dh  Dev  | Dep  Entregable  |     |
| ---------- | ------------ | ---------------- | --- |
F12- Build de producción (npm run build, migraciones  M  2  3  Fase  Build reproducible
| T01  y seeders controlados, APP_DEBUG=false)     |          | 11             |     |
| ------------------------------------------------ | -------- | -------------- | --- |
| F12- Runbook de instalación y operación (set up  |          | F12-           |     |
|                                                  | M  2  3  | Documentación  |     |
| T02  PostgreSQL, LAN, impresora, backup)         |          | T01            |     |
F12- Puesta en marcha en la estación del negocio  M  2  3  F12- Sistema en
| T03  (recepcionista + cocina + gerencia)  |     | T02  producción  |     |
| ----------------------------------------- | --- | ---------------- | --- |
F12- Habilitar backups automáticos y monitoreo post- B  1  3  F12- Operación estable
| T04  arranque (1-2 semanas de soporte)  |     | T03  |     |
| --------------------------------------- | --- | ---- | --- |
3. Dependencias clave (bloqueantes)
Bloqueantes duros (no se puede empezar sin esto):
•  F1-T01 → todo: sin el repo estable y migraciones aplicadas no hay base.
•  F1-T07 (permisos) → F3-T02 y todos los endpoints nuevos: cada endpoint se crea
ya protegido por permiso.
•  F2-T02 (costo de recetas) → F3-T07 (consumo de stock): el descuento de stock
depende de que las recetas tengan ingredientes.
•  F3-T03 (ComandaService + totales) → F3-T06/F3-T13: máquina de estados y
cobro operan sobre el modelo serviciado.
F3-T14 (cobrar) → F6-T01 (crédito) → F6-T02 (abonos) → F7 (cierre): la cadena
•
moneda/fiado/cierre es secuencial.
•  F7-T03 (cuadre) → F8-T01 (reportes ventas): comparten agrupaciones por
método de pago.
•  F3-T17 (impresión) → F9-T02 (config impresora) y F9-T03 (datos negocio): el
ticket no se configura sin esto.
Caminos paralelos:

• Dev 2 puede construir la UI de cocina (F3-T08) sobre la promesa de contratos
(acuerdo de API con Dev 1) mientras Dev 1 termina F3-T06, si se define previamente
el JSON de la tarjeta de comanda.
• Dev 3 puede hacer impresión (F3-T17) y auditoría (F10-T01) en paralelo al
backend de cobro, testando con SQL fijo.
• Fase 2 (Dev1+Dev2) no bloquea Fase 3 si el catálogo inicial sembrado (canónico)
sirve para las pruebas; pero F3-T07 sí exige F2-T02.
4. Matriz de paralelización (distribución por oleadas)
Oleada Dev 1 (backend) Dev 2 (frontend) Dev 3 (datos/infra)
O1 (S1-2) F1-T08 — F1-T01..T07, F1-T09
O2 (S2-4) F2-T01..T04 F2-T05..T07 F1-T06 seeds + F1-T07 permisos
O3 (S3-6) F3-T02..T07, F3-T09, F3-T01, T05, T08, T10, F3-T17 impresión + F1-T04
T11 T12 auditoría
O4 (S6-9) F3-T13, T14 + F6 F3-T15, T16, T18 F5-T03 tarjetas + F10-T02 backup
O5 (S8-10) F4-T01, T03; F5-T01, F4-T02, T05; F5-T04, T05 F4-T04; F8-T01..T06
T02
O6 (S10- F7-T01..T04; F9-T01, F7-T05, T06; F8-T07, T08 F8-T05, T06; F9-T02, T03
12) T05
O7 (S12- F10-T04 F9-T04; F6-T04, T05 F10-T01, T03, T05, T06
14)
O8 (S14- F11-T02 F11-T03 F11-T01, T04, T05
15)
O9 (S16- — — F12-T01..T04
17)
5. Notas y riesgos a considerar
• Estimación: ≈173 días-hombre totales. Con 3 desarrolladores y solapamiento
realista (efectividad ~75%), el proyecto completo se estima en 16-17 semanas. El

módulo de comandas (Fase 3) es ~26% del esfuerzo: protegerlo de cambios de
alcance.
• Deuda técnica a arreglar como parte del plan: stub de
ReporteController::exportar, CierreController sin lógica, ComandaService huérfano,
correlativo por count(), monto_inicial no persistido.
• Tasa BCV inconsistente hoy: seeds en 818.00, fallback en 42.50. Decidir el valor
canónico en F1 (recomendado: leer siempre de configuracion y eliminar duplicados).
• Comunicación de contratos: en oleadas O3/O4, Dev 1 y Dev 3 deben congelar el
contrato JSON del flujo de comanda/cobro al inicio de la semana para que Dev 2
construya la UI sin esperar reglas finales.
• DESIGN.md es normativo: toda tarea de UI (columnas Dev 2) debe usarlo;
cualquier desviación se revisa en PR.
— Fin del documento —
