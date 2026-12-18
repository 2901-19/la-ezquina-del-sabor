**LA ESQUINA DEL SABOR**

**Comida Rápida**

**ESPECIFICACIÓN DE REQUISITOS**

Requisitos Funcionales y No Funcionales

Documento técnico para el diseño e implementación del sistema de gestión digital del negocio.

# 1. Introducción

La Esquina del Sabor es un negocio de comida rápida (perros calientes, hamburguesas, pepitos, jugos, refrescos y productos similares) ubicado en un local estilo garaje con mesas, en el municipio Aristides Bastidas del estado Yaracuy, Venezuela. Su personal está compuesto por cocineros (preparan productos), recepcionista (atención al cliente, toma y cobro de pedidos) y gerente/jefe.

El presente proyecto busca migrar el sistema de gestión manual a un sistema automatizado y digital que fortalezca los siguientes aspectos del negocio:

* Gestión de la materia prima comprada y su inventario.
* Control de recetas para la elaboración de productos.
* Manejo de precios según el gasto de materia prima por receta.
* Control de ventas mediante comandas e impresión de las mismas.
* Histórico de ventas y registro de clientes.
* Programa de puntos para asignación de tarjetas de regalo.
* Control de precios indexados al USD según la tasa del Banco Central de Venezuela (BCV).
* Gestión de usuarios con permisos granulados por acciones.
* Reportes estadísticos.
* Registro de mermas en mercancía o productos.
* Manejo de precios mediante margen de ganancia o precio definido.
* Manejo de combos con descuentos.
* Manejo correcto de créditos y su seguimiento.

## 1.1 Objetivo General

Automatizar y digitalizar la gestión integral del negocio, desde la toma y cobro de pedidos, control de inventario y recetas, hasta la generación de reportes estadísticos, garantizando un flujo operativo eficiente, ordenado y trazable.

## 1.2 Alcance

El sistema cubrirá la operación completa del negocio: apertura/cierre de jornada, gestión de usuarios y permisos, catálogo de productos, recetas, inventario de materia prima, clientes, comandas con impresión térmica, cobros, créditos, reportes y configuración (tasa BCV, impresora, etc.).

# 2. Requisitos Funcionales

## 2.1 Módulo de Autenticación y Usuarios

**FR-001 Inicio de sesión.** El sistema permitirá el acceso mediante usuario y contraseña. El inicio de sesión será obligatorio para toda operación del sistema.

**FR-002 Gestión de usuarios (CRUD).** El administrador podrá crear, consultar, editar y desactivar usuarios del sistema.

**FR-003 Roles del sistema.** El sistema contará con los roles: Administrador (gerente/jefe), Recepcionista y Cocinero.

**FR-004 Permisos granulados por acciones.** Cada rol tendrá permisos configurables por acción concreta (crear comanda, cobrar, ver reportes, gestionar usuarios, editar inventario, etc.). Un permiso podrá ser habilitado o deshabilitado individualmente para cada perfil.

## 2.2 Módulo de Comandas

**FR-005 Creación de comanda.** El recepcionista podrá crear una comanda capturando datos del cliente (nombre y descripción), los productos ordenados (cantidad, nombre y tipo de entrega por producto), notas opcionales y, en caso de entrega tipo delivery, el número telefónico del cliente.

**FR-006 Tipos de entrega por producto.** Cada producto de la comanda tendrá un tipo de entrega: 'Comer aquí', 'Llevar' o 'Delivery'. Cada línea del detalle puede tener un tipo de entrega distinto dentro de la misma comanda.

**FR-007 Número de comanda contador.** Cada comanda tendrá un número correlativo generado por un contador (no la ID de la base de datos). Este contador se reiniciará al cierre de cada jornada laboral.

**FR-008 Notas por producto.** El sistema permitirá agregar notas a productos específicos de la comanda para indicar excepciones a la receta (por ejemplo: 'sin cebolla').

**FR-009 Impresión de comanda.** El sistema permitirá imprimir la comanda en impresora térmica de cocina para que los cocineros lleven el orden de preparación. La impresión incluirá: nombre del cliente, descripción, número de comanda, y el detalle de productos (cantidad, nombre y tipo de entrega), notas y teléfono en caso de delivery.

> Aclaración (dic-2026, decisión del negocio documentada en
> `docs/plan_impresion.md` §2.13 y §12): el **teléfono no se imprime** en la
> comanda de cocina —el dato queda en pantalla y en la ficha de la comanda— y
> tampoco se imprimen precios ni totales, porque el papel de cocina es un
> instructivo de preparación, no una cuenta. El teléfono de contacto del negocio
> sigue configurable en Ajustes y se usa en pantalla y en los reportes; el ticket
> de venta imprime nombre y dirección del local (§6.4 del plan).

**FR-010 Estados de la comanda.** La comanda tendrá estados: 'Montar' (orden en preparación), 'Entrega' (en proceso de entrega) y 'Cobrar' (pendiente de cobro). La comanda podrá pasar por estos estados en el flujo definido por el negocio.

**FR-011 Entrega parcial por producto.** El sistema permitirá marcar la entrega de productos de forma parcial e individual dentro de la comanda (ej: entregar los primeros dos productos 'Comer aquí' y dejar pendiente el de 'Llevar' para el final).

**FR-012 Cobro en cualquier momento.** El pago de una comanda se podrá registrar en cualquier momento del flujo: al montar la orden o al completar la entrega total, según lo decida el recepcionista.

**FR-013 Cierre de comanda y venta.** Una venta/comanda se considerará cerrada cuando se hayan entregado la totalidad de sus productos Y haya sido cobrada.

**FR-014 Identificación del cliente en entrega.** El sistema permitirá localizar una comanda activa por su número, nombre o descripción del cliente para gestionar su entrega.

**FR-015 Métodos de pago.** La comanda registrará el método de pago: efectivo, transferencia, punto de venta, tarjeta o crédito.

## 2.3 Módulo de Catálogo de Productos

**FR-016 CRUD de productos.** El sistema permitirá crear, consultar, editar y desactivar productos del menú (perros, hamburguesas, pepitos, jugos, refrescos, etc.).

**FR-017 Categorías de productos.** Los productos podrán organizarse en categorías para facilitar su búsqueda y navegación en la toma de pedidos.

**FR-018 Precio indexado al USD.** Los precios se gestionarán en dólares (USD) indexados a la tasa del BCV. El sistema calculará el precio en bolívares según la tasa configurada del día.

**FR-019 Tipo de precio.** El precio de un producto podrá definirse de dos formas: por margen de ganancia sobre el costo de la receta, o por un precio definido manualmente (fijo).

**FR-020 Combos.** El sistema permitirá crear combos conformados por varios productos, asignando al combo un tipo de descuento sobre la suma de sus componentes.

## 2.4 Módulo de Recetas

**FR-021 CRUD de recetas.** El sistema permitirá crear, consultar, editar y eliminar recetas para cada producto.

**FR-022 Receta por ingredientes.** Una receta estará compuesta por ingredientes y sus cantidades (ej: hamburguesa = 2 panes + 200g carne + lechuga + tomate + salsa).

**FR-023 Cálculo de costo.** El sistema calculará el costo de la receta automáticamente en base a los precios vigentes de los ingredientes (materia prima), considerando la tasa BCV del día.

**FR-024 Vínculo producto-receta.** Cada producto del catálogo podrá estar vinculado a una receta para el cálculo de costos y manejo de precios por margen.

## 2.5 Módulo de Materia Prima e Inventario

**FR-025 Registro de materia prima.** El sistema permitirá registrar la materia prima comprada (ingredientes) con sus cantidades, unidades de medida y precio.

**FR-026 Control de stock.** El sistema mantendrá un control de existencias de cada materia prima, permitiendo consultar el inventario disponible en todo momento.

**FR-027 Consumo por receta.** Al registrarse una venta, el sistema descontará automáticamente el consumo de materia prima según las recetas de los productos vendidos.

**FR-028 Registro de mermas.** El sistema permitirá registrar mermas en la mercancía o en productos (desperdicio, deterioro, caducidad, error de preparación), afectando el inventario.

**FR-029 Actualización por tasa BCV.** Los costos de materia prima se actualizarán de acuerdo a la variación de la tasa cambiaria, permitiendo revisar los precios del día.

**FR-030 Alertas de stock bajo.** El sistema alertará cuando una materia prima alcance un nivel mínimo definido, para gestionar la reposición.

## 2.6 Módulo de Clientes

**FR-031 Registro de clientes.** El sistema permitirá registrar clientes (nombre, teléfono, dirección en caso de delivery). Un cliente frecuente podrá ser seleccionado al crear una comanda.

**FR-032 Historial del cliente.** El sistema mantendrá el historial de compras y comandas de cada cliente.

**FR-033 Sistema de puntos.** El cliente acumulará puntos por sus compras según una regla de acumulación configurable.

**FR-034 Tarjetas de regalo.** El sistema permitirá el canje de puntos del cliente por tarjetas de regalo, y la gestión de estas tarjetas (emisión, saldo/valor, canje).

**FR-035 Puntuación del cliente.** El sistema mostrará la puntuación (saldo de puntos) actual de cada cliente para la asignación de tarjetas de regalo.

## 2.7 Módulo de Ventas e Histórico

**FR-036 Registro de ventas.** Cada venta será registrada con toda la información: cliente, detalle de pedido, método de pago, total, impresiones y estado.

**FR-037 Histórico de ventas.** El sistema mantendrá un histórico completo de ventas consultable con filtros por rango de fecha, método de pago, cliente, etc.

**FR-038 Detalle de venta.** El sistema permitirá consultar el detalle de cada venta individual con sus líneas de productos, entregas y cobros.

**FR-039 Total por venta.** El sistema calculará el total en USD y en bolívares (según tasa BCV del día) de cada venta.

## 2.8 Módulo de Créditos

**FR-040 Ventas a crédito (fiado).** El sistema permitirá registrar una venta a crédito cuando el cliente no paga inmediatamente (fiado).

**FR-041 Seguimiento de deuda.** El sistema mantendrá el seguimiento de la deuda de cada cliente, mostrando saldo pendiente.

**FR-042 Registro de Pago por deuda.** El sistema permitirá registrar pagos por deudas separadas o un total de la sumatoria de estas mismas.

**FR-043 Reporte de créditos.** El sistema permitirá consultar el estado de todos los créditos generados y los pendientes de cobro.

## 2.9 Módulo de Jornada Laboral y Cierre

**FR-044 Apertura de jornada.** El sistema permitirá iniciar la jornada laboral, estableciendo la tasa cambiaria del día y reseteando el contador de comandas.

**FR-045 Cierre de jornada.** El sistema permitirá cerrar la jornada y mostrar un resumen del día.

**FR-046 Resumen del día.** El cierre mostrará el detalle del día tanto de forma total general como por método de pago, incluyendo los créditos generados.

**FR-047 Cuadre de caja.** El sistema facilitará el cuadre de caja comparando ventas por método de pago con lo registrado.

## 2.10 Módulo de Reportes y Estadísticas

**FR-048 Reportes de ventas.** El sistema generará reportes de ventas diarios, semanales y mensuales, con totales generales y por método de pago.

**FR-049 Productos más vendidos.** El sistema generará reportes de los productos más vendidos por período.

**FR-050 Reporte de mermas.** El sistema permitirá consultar las mermas registradas por período.

**FR-051 Reporte de créditos.** El sistema generará reporte de créditos generados y pendientes de cobro.

**FR-052 Comparación de períodos.** El sistema permitirá comparar resultados entre períodos (ej: día vs día anterior, mes vs mes anterior).

**FR-053 Exportación de reportes.** El sistema permitirá exportar los reportes (impresión o archivo) para su revisión.

## 2.11 Módulo de Configuración

**FR-054 Tasa BCV.** El sistema permitirá configurar la tasa del Banco Central de Venezuela para la conversión de precios. Podrá actualizarse manualmente al inicio y durante la jornada.

**FR-055 Configuración de precios.** El sistema permitirá definir parámetros globales de precios (margen por defecto, redondeo, etc.).

**FR-056 Configuración de impresora.** El sistema permitirá configurar la impresora térmica de cocina para la impresión de comandas.

**FR-057 Datos del negocio.** El sistema permitirá configurar los datos del negocio (nombre, dirección, teléfono, etc.) que aparecen en comandas y reportes.

# 3. Requisitos No Funcionales

## 3.1 Rendimiento

* El sistema responderá a las operaciones de comanda y cobro en menos de 2 segundos en condiciones normales de red local.
* El sistema soportará el uso concurrente de los distintos puestos (recepcionista, cocina, gerencia) sin degradación perceptible.
* La impresión de comandas se realizará sin demoras perceptibles para el flujo operativo.

## 3.2 Disponibilidad

* El sistema deberá estar disponible durante toda la jornada laboral del negocio.
* El sistema deberá tolerar cortes de conectividad a internet, manteniendo operativa la toma y cobro de pedidos (funcionamiento local).

## 3.3 Seguridad

* El acceso al sistema estará protegido por autenticación de usuario y contraseña.
* Las contraseñas se almacenarán de forma segura (hash).
* Los permisos granulados por acciones impedirán que un usuario realice acciones no autorizadas según su rol.
* Las acciones sensibles (cobros, créditos, cambios de inventario, cierre de caja) quedarán registradas con trazabilidad (auditoría).
* Los datos del negocio contarán con respaldos periódicos para evitar su pérdida.

## 3.4 Usabilidad

* La interfaz será minimalista, bien ordenada y de fácil lectura.
* La paleta de colores estará basada en naranja y blanco.
* Se utilizará una tipografía de fácil lectura.
* La toma de pedidos deberá ser rápida y con pocos pasos para agilizar la atención al cliente.
* La impresión de la comanda se realizará con una sola acción.

## 3.5 Mantenibilidad y Escalabilidad

* El código del sistema estará modularizado por módulos funcionales para facilitar su mantenimiento y evolución.
* El sistema deberá permitir la incorporación de nuevos productos, recetas y módulos sin reestructuraciones mayores.
* El sistema deberá poder escalar para soportar mayor volumen de ventas y posibles sucursales futuras.

## 3.6 Compatibilidad

* El sistema será compatible con impresora térmica de cocina (formato 80mm).
* La interfaz se adaptará a los dispositivos del negocio (estación de recepción y otros).

## 3.7 Respaldo de Datos

* El sistema realizará respaldos automáticos de la información y permitirá respaldos manuales.
* Los respaldos permitirán recuperar la información ante fallos del sistema.

## 3.8 Estándares y Conformidad

* El manejo de precios en USD y su conversión a bolívares se realizará de forma coherente con la tasa BCV configurada.
* Los valores monetarios se manejarán con precisión para evitar errores de redondeo en cobros y reportes.
