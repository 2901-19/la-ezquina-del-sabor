# Matriz de pruebas — La Esquina del Sabor (Fase 11)

Correspondencia entre los requisitos funcionales (`requisitos.md`) y los casos
automatizados de `tests/`. Todos los casos corren con PostgreSQL.

## Autenticación, usuarios y permisos

| FR | Caso automatizado |
| --- | --- |
| FR-001 Inicio de sesión | `Feature/Auth/LoginTest` |
| FR-002 Gestión de usuarios | `Feature/Sistema/UsuarioCrudTest` |
| FR-003 Roles | `Feature/Sistema/PermisoGrillaTest` |
| FR-004 Permisos granulares | `Feature/Sistema/PermisoGrillaTest`, casos `403` en cada suite |

## Comandas y operación

| FR | Caso automatizado |
| --- | --- |
| FR-005 Creación de comanda | `Feature/Comandas/ComandaCrudTest`, `Feature/FlujoOperativoTest` |
| FR-006 Tipos de entrega | `Feature/Comandas/ComandaCrudTest` |
| FR-007 Número correlativo por jornada | `Feature/ConcurrenciaTest`, `Feature/FlujoOperativoTest` |
| FR-008 Notas por producto | `Feature/FlujoOperativoTest` |
| FR-009 Impresión de comanda | `Feature/Comandas/TicketTest` |
| FR-010 Estados | `Feature/Comandas/ComandaFlujoTest` |
| FR-011 Entrega parcial | `Feature/Comandas/ComandaFlujoTest`, `Feature/FlujoOperativoTest` |
| FR-012 Cobro en cualquier momento | `Feature/Comandas/ComandaCobroTest` |
| FR-013 Cierre (entregada + pagada) | `Feature/Comandas/ComandaCobroTest`, `Feature/FlujoOperativoTest` |
| FR-014 Búsqueda de comanda | `Feature/Comandas/ComandaCrudTest` |
| FR-015 Métodos de pago | `Feature/Comandas/ComandaCobroTest`, `Feature/Clientes/FidelizacionTest` |

## Catálogo, recetas y precios

| FR | Caso automatizado |
| --- | --- |
| FR-016 CRUD de productos | `Feature/Catalogo/ProductoCrudTest` |
| FR-017 Categorías | Eliminadas del sistema (commit `1d24786` del plan anterior) |
| FR-018 Precio indexado al USD | `Feature/Comandas/ComandaCrudTest` |
| FR-019 Tipo de precio | `Feature/Sistema/ConfiguracionTest` (margen por defecto y margen propio) |
| FR-020 Combos | `Feature/Catalogo/ComboCrudTest` |
| FR-021 CRUD de recetas | `Feature/Catalogo/RecetaCrudTest` |
| FR-022 Receta por ingredientes | `Feature/Catalogo/RecetaCrudTest` |
| FR-023 Cálculo de costo | `Feature/Catalogo/RecetaCrudTest` |
| FR-024 Vínculo producto-receta | `Feature/Catalogo/RecetaCrudTest` |

## Inventario

| FR | Caso automatizado |
| --- | --- |
| FR-025 Materia prima | `Feature/Inventario/MateriaPrimaCrudTest` |
| FR-026 Control de stock | `Feature/Inventario/CompraCrudTest`, `Feature/Inventario/MermaCrudTest` |
| FR-027 Consumo por receta | `Feature/Comandas/ComandaFlujoTest` (sub-recetas idempotentes) |
| FR-028 Registro de mermas | `Feature/Inventario/MermaCrudTest` |
| FR-029 Actualización por tasa BCV | `Feature/Inventario/InventarioInteligenteTest` |
| FR-030 Alertas de stock bajo | `Feature/Inventario/InventarioInteligenteTest` |

## Clientes y fidelización

| FR | Caso automatizado |
| --- | --- |
| FR-031 Registro de clientes | `Feature/Catalogo` + `Feature/Clientes/FidelizacionTest` (ficha) |
| FR-032 Historial del cliente | `Feature/Clientes/FidelizacionTest::test_ficha_de_cliente_devuelve_puntos_e_historial` |
| FR-033 Sistema de puntos | `Feature/Clientes/FidelizacionTest` (regla configurable e historial) |
| FR-034 Tarjetas de regalo | `Feature/Clientes/FidelizacionTest` (emisión, canje, vencimiento) |
| FR-035 Puntuación del cliente | `Feature/Clientes/FidelizacionTest` (acumulación al cobrar) |

## Ventas y créditos

| FR | Caso automatizado |
| --- | --- |
| FR-036 Registro de ventas | `Feature/Comandas/ComandaCobroTest` |
| FR-037 Histórico de ventas | `Feature/Comandas/ComandaCobroTest` (filtros de fecha) |
| FR-038 Detalle de venta | `Feature/Comandas/ComandaCrudTest` |
| FR-039 Total por venta | `Feature/Comandas/ComandaCobroTest` |
| FR-040 Venta a crédito | `Feature/Comandas/ComandaCobroTest` |
| FR-041 Seguimiento de deuda | `Feature/Creditos/CreditoTest` |
| FR-042 Abonos a deuda | `Feature/Creditos/CreditoTest` |
| FR-043 Reporte de créditos | `Feature/Reportes/ReporteTest` |

## Jornada y reportes

| FR | Caso automatizado |
| --- | --- |
| FR-044 Apertura de jornada | `Feature/Jornada/CierreJornadaTest`, `Feature/FlujoOperativoTest` |
| FR-045 Cierre de jornada | `Feature/Jornada/CierreJornadaTest` |
| FR-046 Resumen del día | `Feature/Jornada/CierreJornadaTest` |
| FR-047 Cuadre de caja | `Feature/Jornada/CierreJornadaTest` |
| FR-048 Reporte de ventas | `Feature/Reportes/ReporteTest` |
| FR-049 Productos más vendidos | `Feature/Reportes/ReporteTest` |
| FR-050 Reporte de mermas | `Feature/Reportes/ReporteTest`, `Feature/Inventario/InventarioInteligenteTest` |
| FR-051 Reporte de créditos | `Feature/Reportes/ReporteTest` |
| FR-052 Comparación de períodos | `Feature/Reportes/ReporteTest` |
| FR-053 Exportación Excel/PDF | `Feature/Reportes/ReporteTest` (contenido real) |

## Configuración y no funcionales

| FR | Caso automatizado |
| --- | --- |
| FR-054 Tasa BCV | `Unit/Services/TasaBcvServiceTest`, `Feature/Sistema/ConfiguracionTest` |
| FR-055 Configuración de precios | `Feature/Sistema/ConfiguracionTest` |
| FR-056 Configuración de impresora | `Feature/Sistema/ConfiguracionTest` (ticket de prueba) |
| FR-057 Datos del negocio | `Feature/Sistema/ConfiguracionTest`, `Feature/Comandas/TicketTest` |
| Auditoría | `Feature/Sistema/AuditoriaTest` |
| Respaldos | `Feature/Sistema/BackupTest` |

## Correcciones de interfaz y operación (plan_correcciones)

| Tema | Caso automatizado |
| --- | --- |
| Editar comanda (agregar siempre; quitar/editar solo no entregado; cliente fijo; total ≥ pagado) | `Feature/Comandas/ComandaEdicionAnulacionTest` |
| Anular comanda (sin pagos ni entregas; devuelve stock; número no reutilizable) | `Feature/Comandas/ComandaEdicionAnulacionTest` |
| Confirmación y "cobrar ahora" al crear | `Feature/FlujoOperativoTest` (flujo) |
| Categorías fuera del sistema | Suite completa (sin `categorias`) + seed reproducible |
| Borrado lógico + papelera + bloqueos | `Feature/Sistema/PapeleraTest` |
| Restaurar / purgar desde papelera | `Feature/Sistema/PapeleraTest` |
| Compras por paquete (equivalencia, cálculo, validaciones) | `Feature/Inventario/CompraLoteTest` |
| Equivalencia editable en materia prima y columna paquetes | `Feature/Inventario/CompraLoteTest` |
| Descuento de combo por porcentaje o monto fijo | `Feature/Catalogo/ComboCrudTest` |
| Permisos nuevos (`anular_comanda`, papelera) | `Feature/Sistema/PapeleraTest`, `Feature/Comandas/ComandaEdicionAnulacionTest` |

## Correcciones de auditoría (plan_correcciones B0–B7)

| Tema | Caso automatizado |
| --- | --- |
| Usuarios: desactivar en vez de borrar; inactivo no inicia sesión; throttle de login | `Feature/Sistema/UsuarioCrudTest`, `Feature/Auth/LoginTest` |
| Pagos aplicados al saldo (sin sobrepago) y crédito ≤ saldo | `Feature/Comandas/ComandaCobroTest` |
| Margen por defecto guardado como JSON y aplicado | `Feature/Sistema/ConfiguracionTest` |
| Dashboard: solo comandas cerradas de hoy por `fecha_creacion` | `Feature/DashboardTest` |
| Purga bloqueada con histórico (ventas, combos, créditos, movimientos, recetas) | `Feature/Sistema/PapeleraTest` |
| Compras y mermas fuera de la papelera (sin borrado lógico) | `Feature/Inventario/CompraCrudTest`, `Feature/Sistema/PapeleraTest` |
| Papelera paginada (25 por página, total visible) | `Feature/Sistema/PapeleraTest` |
| Stock por línea: agregar/disminuir/quitar al editar comanda | `Feature/Comandas/ComandaEdicionAnulacionTest` |
| Emisión de tarjeta atómica (rollback de puntos) | `Feature/Clientes/FidelizacionTest` |
| Puntos sin la porción pagada con tarjeta de regalo | `Feature/Clientes/FidelizacionTest` |
| Cierre bloqueado con comandas abiertas; operaciones exigen jornada abierta; apertura fija la tasa | `Feature/Jornada/CierreJornadaTest`, `Feature/Comandas/ComandaEdicionAnulacionTest` |
| Listado de clientes sin N+1 | `Feature/Clientes/ClienteListadoTest` |
| Respaldo en cola con lock (sin `pg_dump` en la petición) | `Feature/Sistema/BackupTest` |

## Flujo de punta a punta

`Feature/FlujoOperativoTest::test_flujo_operativo_de_punta_a_punta` recorre:

1. Login con usuario y contraseña.
2. Apertura de jornada con tasa y monto inicial.
3. Toma de pedido con líneas comer aquí + delivery con nota.
4. Impresión de la comanda de cocina (80 mm).
5. Cambio de estado y entrega parcial por producto.
6. Cobro con dos métodos de pago.
7. Cierre automático al entregar la última línea (FR-013).
8. Ticket de venta.
9. Cierre de jornada con cuadre sin diferencia.
10. Reporte de ventas del día.

## Concurrencia

`Feature/ConcurrenciaTest` valida:

- 25 comandas consecutivas generan correlativos `1..25` sin huecos ni duplicados
  en menos de 2 segundos.
- El correlativo no se reutiliza al eliminar una comanda.
- El índice único impide duplicar el correlativo dentro de la jornada.
