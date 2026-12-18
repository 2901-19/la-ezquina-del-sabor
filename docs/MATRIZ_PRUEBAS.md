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

## Impresión (plan_impresion, P1–P11)

Matriz de los 18 casos mínimos del §11 del plan. Todos corren en PostgreSQL y
**sin hardware**: los canales se prueban contra un archivo que hace de puerto, un
socket TCP local y el transporte `Registro`.

| # | Caso | Prueba automatizada | Resultado |
| --- | --- | --- | --- |
| 1 | Comanda con los 3 tipos de consumo agrupa y conserva 32 columnas | `Comandas/TicketDocumentoTest::test_ninguna_linea_desborda_el_ancho_del_papel`, `Impresiones/TransporteImpresionTest::test_escribe_los_bytes_completos_en_el_dispositivo` | ✅ |
| 2 | Cantidad en negrita y producto normal (bytes ESC/POS) | `Comandas/TicketEscposTest::test_la_cantidad_sale_en_negrita_y_el_nombre_no` | ✅ |
| 3 | Nota de ítem y nota general impresas; teléfono ausente | `Comandas/TicketTest::test_ticket_de_cocina_muestra_los_datos_requeridos`, `test_la_comanda_de_cocina_no_lleva_telefono_ni_precios` | ✅ |
| 4 | Comanda sin cliente registrado usa `nombre_cliente_temporal` | `Comandas/TicketDocumentoTest::test_sin_cliente_el_documento_usa_la_referencia_o_sin_cliente` | ✅ |
| 5 | Edición que agrega 2 líneas → `adicional` con esas 2 y nada más | `Impresiones/AdicionalCocinaTest::test_agregar_un_producto_imprime_solo_la_linea_nueva`, `test_aumentar_la_cantidad_imprime_la_diferencia` | ✅ |
| 6 | Edición que no agrega líneas → cero impresiones nuevas | `AdicionalCocinaTest::test_una_edicion_sin_lineas_nuevas_no_saca_papel`, `test_bajar_la_cantidad_no_imprime_nada`, `test_dos_ediciones_seguidas_no_repite_lo_ya_anotado` | ✅ |
| 7 | Reimpresión → `duplicado = true` y mismo snapshot aunque la comanda mutó | `Impresiones/ReimpresionCocinaUiTest::test_la_reimpresion_reproduce_el_papel_original_no_la_comanda_de_hoy`, `Impresiones/ImpresionColaTest::test_reimprimir_copia_el_documento_original_con_sello_duplicado` | ✅ |
| 8 | Impresión falla → comanda creada, fila en `error` con motivo, reintento | `AutoimpresionComandaTest::test_impresora_apagada_no_revierte_el_pedido`, `ImpresionColaTest::test_marcar_error_y_reintentar`, `PantallaImpresoraTest::test_reintentar_un_canal_roto_devuelve_422_con_el_motivo` | ✅ |
| 9 | Pendientes del día → *Imprimir todas* las saca en orden de creación | `PantallaImpresoraTest::test_imprimir_todas_vacia_la_cola_del_dia` | ✅ |
| 10 | Cobro: *Imprimir* encola `venta`, *No imprimir* no encola | `TicketVentaBolivaresTest::test_no_imprimir_no_encola_nada`, `test_un_cliente_que_no_envia_el_flag_no_imprime`, `test_el_ticket_sale_por_el_canal_configurado` | ✅ |
| 11 | Ticket de venta sin `USD` ni `Tasa`, total en Bs (`1.234,56`) | `TicketVentaBolivaresTest::test_el_ticket_no_imprime_dolares_ni_tasa`, `test_los_importes_usan_separadores_venezolanos`, `test_las_lineas_suman_el_total_del_ticket` | ✅ |
| 12 | Anulada → pendientes `cancelada`, no imprime ni reimprime | `ImpresionColaTest::test_cancelar_pendientes_deja_intactas_las_ya_impresas`, `AdicionalCocinaTest::test_una_comanda_anulada_no_genera_adicional`, `ReimpresionCocinaUiTest::test_una_comanda_anulada_no_se_reimprime` | ✅ |
| 13 | `prueba` respeta el ancho 58/80 configurado | `Sistema/ConfiguracionTest::test_el_ticket_de_prueba_respeta_el_ancho_de_58_mm`, `PantallaImpresoraTest::test_el_ticket_de_prueba_sale_por_el_canal` | ✅ |
| 14 | 403 en Sistema → Impresora sin permiso `configurar` | `PantallaImpresoraTest::test_sin_permiso_configurar_toda_la_pantalla_es_403` (7 rutas) | ✅ |
| 15 | Ñ, tildes y `$` sobreviven CP850 | `Comandas/TicketEscposTest::test_las_tildes_y_la_enye_salen_en_cp850` | ✅ |
| 16 | Cobro parcial → recibo de **abono**; cobro que salda → ticket completo | `TicketVentaBolivaresTest::test_un_cobro_parcial_imprime_el_recibo_de_abono`, `test_el_cierre_con_abonos_previos_muestra_abonos_y_pagado_ahora` | ✅ |
| 17 | Pendientes de jornada cerrada → `rezagado`, no imprimen | `PantallaImpresoraTest::test_un_papel_de_una_jornada_cerrada_queda_rezagado_y_no_imprime` | ✅ (camino manual; el worker opcional P5 sigue sin implementar) |
| 18 | Combo de 3 ítems → una sola línea con el nombre del combo | `Comandas/TicketDocumentoTest::test_un_combo_sale_como_una_sola_linea_con_su_nombre` | ✅ |

Canales de salida (P4): `Impresiones/TransporteImpresionTest` cubre puerto serie
(normaliza `COM3` → `\\.\COM3`, escribe en un archivo, falla con motivo legible
si el dispositivo no existe), impresora compartida de Windows (`copy` a
`\\localhost\MPT-II`, rechaza nombres inventados), red TCP 9100 (bytes reales
sobre un socket local y fallo rápido si está apagada), `Registro` y `TransporteNulo`.

**Pendiente en sitio (no se puede automatizar):** validar el enlace físico de la
MPT-II en la PC de caja (USB con puerto COM o Bluetooth SPP) y el comportamiento
del spooler de Windows con el driver *Generic / Text Only*. Pasos y criterios en
`docs/RUNBOOK.md` §4.2, §4.3 y §4.8.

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
