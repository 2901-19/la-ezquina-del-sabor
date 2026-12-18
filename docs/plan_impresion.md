# Plan de impresión — La Esquina del Sabor

> Estado: **decisiones cerradas con el negocio; pendiente autorizar la
> implementación**. Este documento **no describe un módulo en cero**: hay una
> base de impresión por navegador ya construida (§0). Es el plan normativo del
> módulo de impresión de comandas y tickets; sustituye la discusión verbal y
> antecede a cualquier implementación nueva.
>
> Jerarquía: `requisitos.md` > `plan_desarrollo.md` > `AGENTS.md` > este
> documento. Las excepciones a `requisitos.md` quedan documentadas en §2.13.

## 0. Estado actual del módulo (lo que ya existe)

Rama `fix/auditoria-ponytail`. **Bloques cerrados: P1, P2, P2b, P3, P4, P6, P7,
P8, P9, P10 y P11.** Queda P5 (worker residente), que sigue **opcional**: sin él
la cola se vacía a mano desde Sistema -> Impresora.

Commit de cada bloque: P2 9a6c5b8, P2b e8ac5fb, P4 bb7f75e y 570a757, navegador
fuera del canal 971d832, P6 3f18c01, P7 fb6a983, P8 ed3b48b, P9 9f6f6ef, P10
ba7142a (con 64fcf0e, que arregla el formulario de Ajustes que no dejaba guardar
nada) y P11, la matriz de pruebas con el RUNBOOK de Windows.

| Pieza | Realidad hoy |
| --- | --- |
| `DocumentoTicket` | Estructura tipada (`titulo`, `destacado`, `bloque`, `item`, `total`, `nota`, `sello`, `corte`) con `snapshot()` / `desdeSnapshot()`. Única fuente de verdad del contenido |
| `LayoutDocumento` | Medida del papel (32 o 42 columnas) compartida por los tres formatos |
| `RendererEscpos` | `App\Services\Impresion\RendererEscpos`: bytes ESC/POS con `ESC @`, `ESC t 2` (CP850), negrita, subrayado, centrado, `GS ! 0x11` para el número, avance de papel en el corte y **sin** `GS V` (la MPT-II no tiene cuchilla) |
| Vistas | `tickets/_documento.blade.php` recorre el mismo documento; `comanda.blade.php` y `venta.blade.php` son tres includes |
| Endpoints | `GET /comandas/{id}/ticket?formato=texto\|escpos`, `…/ticket/venta?formato=…`, `GET /sistema/configuracion/ticket-prueba?formato=escpos` |
| Cola | Tabla `impresiones` (snapshot inmutable, destino, transporte, estado, intentos, error, duplicado) + `ImpresionService`: encolar, reimprimir, reintentar, pendientes, historial, `bytes()`, `despachar()` |
| Transportes | `TransporteImpresion` (interface) con `ImpresoraCompartida` (`\\localhost\Nombre`), `RedImpresora` (TCP 9100), `PuertoSerie` (`\\.\COMn` o `/dev/rfcomm0`), `Registro` (tests) y `TransporteNulo`. `impresora_tipo` + `impresora_nombre` / `impresora_host` / `impresora_puerto` eligen el canal, y `ImpresionService::enviarAhora()` imprime dentro del request |
| `resources/js/impresora.js` | **Eliminado** (§12.1): el navegador dejó de ser canal de impresión y con él se fueron `@point-of-sale/webserial-receipt-printer` y `@point-of-sale/webbluetooth-receipt-printer` |
| Configuracion | `ancho_papel` (58), `impresora_tipo`, `impresora_nombre`, `impresora_equipo`, `impresora_host`, `impresora_puerto_red`, `impresora_puerto`. `impresora_activa` ya no existe |
| Disparo actual | **Hecho (P6, P7, P9):** `POST /comandas` imprime la comanda y avisa `Impresa en cocina` / `NO IMPRIMIÓ: motivo`; `PUT /comandas/{id}` saca el **ADICIONAL** con solo las líneas nuevas; `POST /comandas/{id}/cobrar` con `imprimir=true` saca el ticket de venta (o el recibo de **abono** si no salda) y sin ese flag no encola nada |
| Reimpresión | **Hecho (P8):** `POST /comandas/{id}/reimprimir` y `…/reimprimir-venta` crean una fila `duplicado = true` con el snapshot original y el sello `DUPLICADO HH:MM` bajo el número |
| Pantalla | **Hecho (P10):** `GET /sistema/impresora` (permiso `configurar`) con canal, contadores, ticket de prueba, cola en DataTables y acciones reintentar / cancelar / imprimir todas |
| Jornadas cerradas | **Hecho (P11):** `despachar()` marca `rezagado` el papel de una comanda cuya jornada ya cerró, en vez de imprimirlo |
| Hardware real | **Verificado (18/12/2026):** MPT-II imprimiendo comanda, adicional, duplicado, venta y prueba por **Bluetooth SPP** en Linux (`/dev/rfcomm0`), con el enlace y el grupo del puerto documentados en `docs/RUNBOOK.md` §4.4 |
| Sin | Worker/service de Windows (P5, opcional) y el alta del canal en la PC de caja con Windows (`docs/RUNBOOK.md` §4.2 y §4.8) |

Lo que cambia respecto a la versión inicial del plan: el navegador deja de
formatear. El §2.6 ("un solo motor") se cumple en el servidor, y el transporte
que P4 pedía para el worker es el mismo endpoint que consume el botón
Bluetooth, así que no hay dos caminos de impresión que mantener.

## 1. Objetivo y contexto operativo

El local **no tiene pantalla en cocina**: los cocineros no pueden entrar al
sistema. El papel es hoy el **único instructivo de preparación**, así que la
impresión de comandas no es una comodidad, es el canal operativo del negocio.
El ticket de venta es secundario (recibo para el cliente).

| Hecho | Consecuencia |
| --- | --- |
| Una sola caja, una sola impresora | No hay multi-destino ni colas por sala |
| Producción **Windows, 100 % local** (Laravel + PostgreSQL en la PC de caja) | El servidor puede hablar con la impresora sin navegador |
| Impresora **HPRT MPT-II** 58 mm (48 mm imprimibles, 32 caracteres, CP850, ESC/POS, Bluetooth SPP + USB, PIN 0000) | Ancho fijo de 32 columnas; Bluetooth clásico, **no BLE** |
| El cliente no factura | No hay NC/IFW, ni QR, ni logo, ni PDF de ticket |
| En el futuro habrá pantalla de cocina | El módulo `Comandas → Cocina` no se degrada ni se reescribe |

Principio rector: **una comanda no impresa es un pedido perdido**. Todo el
diseño deriva de esa frase.

## 2. Decisiones cerradas (normativas)

1. **Comanda de cocina se autoimprime** al confirmar su creación, sin diálogo,
   tanto desde el POS como desde `Comandas → Nueva comanda`.
2. **El ticket de venta se pregunta** al cobrar: `Imprimir` / `No imprimir`.
   La pregunta aparece siempre que se registra un cobro.
3. **Contenido de la comanda de cocina**: número de comanda, nombre o
   referencia del cliente, fecha/hora, y por línea **cantidad en negrita**,
   producto y tipo de consumo (`AQUÍ` / `LLEVAR` / `DELIVERY`); notas por ítem
   y nota general de la comanda.
4. **La comanda de cocina NO lleva**: teléfono del cliente, precios, totales,
   forma de pago, logo ni código QR. El teléfono distrae a cocina y no aporta a
   preparar el plato.
5. **Contenido del ticket de venta**: nombre del negocio, fecha, línea por
   producto (cantidad, nombre, **monto en Bs**), total en Bs y nota de
   agradecimiento. **Solo Bs**: sin USD, sin tasa BCV, sin desglose de pagos.
   El monto del ticket es **solo lo cobrado en ese cobro**, no el histórico de
   la comanda (§6.4).
6. **Un único motor de documentos**: `TicketService` deja de devolver texto y
   devuelve una estructura de documento; el ESC/POS y el HTML se generan desde
   esa estructura. **Prohibido** mantener dos implementaciones del mismo ticket
   (estado actual: `textoVenta()` y `tickets/venta.blade.php` duplicados).
7. **Impresión = cola en base de datos.** Tabla `impresiones` es el registro y
   la cola de trabajo. La impresión **nunca bloquea, retrasa ni revierte** la
   creación o el cobro de una comanda.
8. **Comanda editada = ticket ADICIONAL.** Al agregar líneas a una comanda ya
   impresa se imprime **solo lo nuevo** con cabecera `ADICIONAL — Comanda #N`
   (no se reimprime la comanda completa).
9. **Reimpresión = sello DUPLICADO.** Cualquier reimpresión lleva `DUPLICADO` y
   hora en cabecera, para que cocina no prepare dos veces el mismo plato. No
   requiere permiso ni motivo.
10. **El kanban de cocina no muestra estado de impresión.** La trazabilidad
    vive en la cola (§7) y en la pantalla de impresora.
11. **Transporte: PHP escribe en la impresora del sistema** (canal compartido
    de Windows con driver *Generic / Text Only*, puerto serie `COMn`/`rfcomm` o
    TCP 9100). El navegador **no imprime**: no hay Web Serial, ni Web Bluetooth,
    ni emparejamientos. El intento ocurre en el mismo request de la operación,
    con timeout corto; el worker residente queda opcional (P5).
12. **Ancho de papel configurable** (58 mm → 32 columnas por defecto; 80 mm →
    42) y aplicado por igual al texto plano y a la vista HTML.
13. **Excepción a FR-009**: `requisitos.md` pide teléfono en delivery dentro de
    la comanda impresa. Por decisión del negocio (§2.4) **se omite**; el
    teléfono sigue visible en la ficha de la comanda. Esta excepción es
    consciente y queda registrada.
14. **Idioma**: cabeceras y etiquetas en español. Caracteres con ñ y tildes
    válidos (codificación CP850); sin emojis ni glyphs que la MPT-II no tenga.
15. **Etiquetas de tipo de consumo**: `AQUI`, `LLEVAR`, `DELIVERY` (así las lee
    cocina hoy). No se traducen ni se abrevian.
16. **Número impreso**: `numero_correlativo_diario` (renueva cada jornada), no
    el correlativo global.
17. **Combos**: se imprimen como una sola línea con el nombre del combo; **no**
    se desglosan sus ítems ni su descuento.
18. **Abono**: un cobro parcial imprime un recibo de abono (sin líneas de
    producto) porque ningún plato quedó pagado por completo; ver §6.5. El cobro
    que salda imprime el ticket completo (§6.4), con `ABONOS Bs` y `PAGADO
    AHORA Bs` si existían pagos previos.

## 3. Modelo de datos

Nueva tabla `impresiones` (única migración del plan):

| Columna | Tipo | Notas |
| --- | --- | --- |
| `id` | bigint PK | |
| `tipo` | enum | `comanda`, `adicional`, `venta`, `prueba` |
| `comanda_id` | FK nullable | Nula en `prueba` |
| `documento` | jsonb | **Snapshot** del documento impreso (no se re-deriva del estado actual al reimprimir) |
| `destino` | enum | `cocina`, `caja` |
| `transporte` | enum | `compartida`, `red`, `serie` (los tres, PHP), `manual` (test/fake) y `nulo` |
| `estado` | enum | `pendiente`, `impresa`, `error`, `cancelada`, `rezagado` (§5.8) |
| `intentos` | smallint | Reinicios del worker |
| `ultimo_error` | text nullable | Motivo legible (puerto ocupado, sin respuesta, papel atascado) |
| `usuario_id` | FK | Quién originó o reimprimió |
| `duplicado` | boolean | Cabecera `DUPLICADO` |
| `impresa_at` | timestamp nullable | |
| `created_at` / `updated_at` | timestamp | |

Índices: `(estado, created_at)`, `(comanda_id, tipo)`, `(destino, estado)`.

Reglas:

- `comandas` **no** recibe columna nueva: "pendiente de impresión" se consulta
  desde `impresiones` (índice compuesto, sin costo).
- El `documento` es inmutable: si la comanda cambió después de imprimir, el
  papel viejo no se reescribe; lo nuevo sale como `ADICIONAL`.
- `anular` una comanda **cancela** sus `pendiente` y no genera impresión.

## 4. Arquitectura

```
Documento (TicketService)          →  estructura tipada, sin formato
  ├─ Renderer Escpos                 →  bytes: negrita, doble alto, corte, CP850
  ├─ Renderer Html                   →  vista térmica (window.print / respaldo)
  └─ (futuro) Renderer Pdf           →  fuera de alcance
Transporte (interface TransporteImpresion)
  ├─ ImpresoraCompartida (\\localhost\Nombre, driver Generic/Text Only)  ← principal
  ├─ RedImpresora        (TCP 9100, impresoras con LAN)
  ├─ PuertoSerie         (\\.\COMn o /dev/rfcomm0, MPT-II por serie/Bluetooth)
  └─ Registro            (tests: nunca abre hardware)
```

- El worker toma `impresiones` en `pendiente`, las marca `enviando`, escribe, y
  actualiza `impresa` / `error`. Reintenta con backoff (30 s, 2 min, 10 min)
  hasta 10 intentos; después quedan en `error` a la vista del operador.
- El navegador **no espera** a la impresión: la petición de creación/cobro
  responde y el resultado de impresión se consulta por sondeo ligero.
- Endpoints previstos: `GET /sistema/impresora` (estado), `POST
  /sistema/impresora/prueba`, `POST /sistema/impresora/pendientes/imprimir`,
  `POST /impresiones/{impresion}/reintentar`, `GET
  /comandas/{comanda}/reimprimir` (devuelve ADICIONAL/DUPLICADO según caso).
- Permisos: reutilizar `configurar` (pantalla de impresora) y el existente de
  comandas para reimprimir; no se crean permisos nuevos.

## 5. Flujos de usuario

1. **Crear comanda** → se guarda → se encola `comanda/cocina` → confirmación
   "Comanda #12 enviada a impresión". Si el worker no responde, aviso sonoro y
   rojo en esa misma pantalla: `Comanda #12 sin imprimir — Reintentar`.
2. **Agregar productos a una comanda impresa** → se encola `adicional/cocina`
   solo con las líneas nuevas.
3. **Cobrar** → al confirmar el pago, diálogo `¿Imprimir ticket de venta?` con
   `Imprimir` / `No imprimir`. `Imprimir` encola `venta/caja`.
4. **Reimprimir** → botón en listado de pedidos, tarjeta del POS y ficha de
   comanda; encola el mismo `documento` con `duplicado = true`.
5. **Sistema → Impresora** → estado del worker (último latido), puerto,
   `Imprimir prueba`, **pendientes del día con `Imprimir todas`**, y últimas 25
   impresiones.
6. **Impresora apagada o sin papel** → la comanda se crea igual; los tickets
   salen solos cuando el equipo vuelve.
7. **Fin de turno** → si quedan pendientes, aviso antes de cerrar la jornada.
8. **Worker arranca con cola vieja** → imprime los pendientes **de la jornada
   abierta**; los de jornadas cerradas quedan marcados `rezagado` y exigen
   confirmación manual. Así la caja no escupe tickets de ayer al encender.

## 6. Layout de los documentos (32 columnas)

### 6.1 Comanda de cocina

```
================================
        COMANDA  #012
================================
Cliente : Maria Perez
Hora    : 16/12 21:40
--------------------------------
>>> LLEVAR
--------------------------------
[2] CHIZBURGER
    sin cebolla
[1] PAPAS CHICAS
--------------------------------
>>> AQUI
--------------------------------
[3] CAFE AMERICANO
--------------------------------
NOTA: pedido rapido
================================
```

Formato ESC/POS: `COMANDA #012` en negrita y **doble altura**; los bloques
`>>> LLEVAR / AQUI / DELIVERY` en negrita y subrayado; la cantidad en negrita;
el producto en normal; sangría de 4 para la nota de ítem; 3 líneas de avance y
corte al final. Agrupación por tipo de consumo (una comanda puede mezclarlos).

### 6.2 Adicional

```
********************************
   ADICIONAL  COMANDA #012
********************************
Hora : 16/12 21:52
--------------------------------
>>> LLEVAR
--------------------------------
3x REFRECO 350ML
```

Notas de implementación (P7, commit `fb6a983`): el marcador de cantidad es el
mismo de la comanda (`3x`, en negrita) y no `[3]`, para que cocina lea los dos
tickets con la misma costumbre; el marco de asteriscos sale de
`DocumentoTicket::separador('astros')`. La diferencia se calcula contra todas las
filas `comanda`/`adicional` de la comanda que no estén `cancelada`, comparando por
`detalle_id` (guardado como metadato en cada línea del snapshot, no se imprime),
de modo que una edición reiterada no repite lo ya anotado. Si el ticket base
todavía no salió (cola `pendiente` o `error`), el adicional lleva igual las líneas
nuevas: al encender la impresora salen los dos papeles y no se pierde pedido.

### 6.3 Reimpresión

`DUPLICADO 21:55` en la primera línea tras el número, en negrita.

### 6.4 Ticket de venta — cobro que salda la comanda

```
LA ESQUINA DEL SABOR
Av. Principal, Caracas
================================
Fecha  : 16/12/2026 21:45
Cliente: Maria Perez
--------------------------------
2 x CHIZBURGER            12,00
1 x PAPAS CHICAS           4,50
--------------------------------
TOTAL Bs                16,50
================================
   ¡Gracias por su compra!
================================
```

Producto y monto alineados a dos columnas (nombre a la izquierda, monto a la
derecha, truncado con el ancho real). `TOTAL Bs` en negrita y doble altura.
Este formato se usa cuando el cobro deja la comanda **sin saldo**.

Aritmética: la suma de las líneas siempre cuadra con `TOTAL Bs`. Si hubo abonos
previos, debajo se imprimen `ABONOS Bs` y `PAGADO AHORA Bs`; con un solo pago
(el caso normal) esas líneas no aparecen y el ticket es el bloque de arriba.

### 6.5 Ticket de venta — cobro parcial (abono)

```
LA ESQUINA DEL SABOR
================================
Fecha   : 16/12/2026 21:45
Cliente : Maria Perez
Comanda : #012
--------------------------------
ABONO Bs                10,00
SALDO PENDIENTE Bs       6,50
================================
   ¡Gracias por su compra!
================================
```

Sin líneas de producto: repetir la lista en cada abono confunde más de lo que
informa y el total no correspondería a lo pagado. `ABONO Bs` en negrita.

## 7. Bloques de ejecución

| # | Bloque | Alcance | Criterio de aceptación |
| --- | --- | --- | --- |
| **P1** | Motor de documentos | Estructura única + render ESC/POS y HTML; `TicketController` sirve documento | El texto y el HTML salen del mismo origen; tests de texto estable; misma salida visual que hoy en venta/comanda |
| **P2** | Comanda de cocina | Layout §6.1: número grande, bloques por tipo, cantidad en negrita, notas, sin teléfono ni precios, corte | Ticket impreso legible a 1 m; 32 columnas exactas; ñ/tildes correctas |
| **P3** | Cola `impresiones` | Migración, estados, snapshot, `documento` inmutable | Toda impresión queda registrada; una comanda puede tener 1 comanda + N adicionales + N duplicados |
| **P4** | Canales de impresión | `TransporteImpresion` + `ImpresoraCompartida` (`copy` a `\\localhost\Nombre`), `RedImpresora` (9100), `PuertoSerie`, `Registro`, `TransporteNulo`; Ajustes elige el canal | Escribe en un socket TCP real, en un archivo que hace de puerto y en el fake; sin dependencias nuevas de composer ni de npm |
| **P2b** | Bytes ESC/POS | `RendererEscpos` (CP850, negrita, doble alto, corte) + `?formato=escpos`; el navegador manda bytes crudos | Assert sobre los bytes del endpoint, no sobre el DOM |
| **P5** | *(opcional)* Reintento residente | Comando que vacía la cola + latido; servicio de Windows solo si se quiere sin intervención | Con la impresora apagada la cola acumula; `Imprimir todas` de P10 la vacía sin servicio; si se instala, el latido cae a rojo al morir el proceso |
| **P6** | Autoimpresión | ~~Encolar desde el navegador~~ → `ImpresionService::imprimirCocina()` dentro del request de creación y aviso en la respuesta | ✅ La creación nunca falla por la impresora; el aviso aparece en el POS y en Pedidos |
| **P7** | ADICIONAL | Diff de líneas al editar comanda ya impresa | Solo imprime lo nuevo; si no hay líneas nuevas, no imprime |
| **P8** | DUPLICADO | Reimpresión desde UI con snapshot original | Reimprime el contenido original + sello; no se confunde con un pedido nuevo |
| **P9** | Ticket de venta | Layout §6.4/§6.5 solo Bs + diálogo al cobrar | Nunca imprime USD/tasa; `No imprimir` no encola nada; cobro parcial sale como abono |
| **P10** | Pantalla Sistema → Impresora | Estado, prueba, pendientes, historial | 403 sin permiso `configurar`; `Imprimir todas` saca los pendientes del día |
| **P11** | Pruebas y documentación | Tests de layout/cola/flujos + `docs/RUNBOOK.md` (Windows) y matriz | `pint --test` limpio, `php artisan test` verde, `npm run build` OK, sin tocar hardware en tests |

Orden: P1 → P3 → P2 → P4 → P5 → P6 → P7 → P8 → P9 → P10 → P11. Cada bloque, un
commit atómico con Conventional Commits y su verificación (pint + tests + build).

## 8. Preparación de la PC de caja (Windows)

1. **Decidir el enlace** con la prueba de la tabla siguiente, en este orden:

| Opción | Cómo se ve en Windows | Veredicto |
| --- | --- | --- |
| **USB** | Si aparece un **COM nuevo** (CH340/CP210x) → perfecto. Si aparece solo "USB Printing Support" (clase de impresión) → no hay puerto raw | Preferida si da COM: sin batería, sin emparejamiento, no se cae |
| **Bluetooth SPP** | Emparejar (PIN `0000`) → *Administrador de dispositivos → Puertos (COM y LPT) → agregar puerto saliente* | Válida y persistente entre reinicios; depende de batería y alcance |

   La MPT-II es a batería: si la apagan o se descarga, **la cola salva el
   turno** (§5.6), pero la operación pide costumbre de encenderla al abrir.

2. Instalar el driver USB del fabricante si Windows no lo resuelve solo.
3. Verificar el puerto con el ticket de prueba desde `Sistema → Impresora`.
4. Instalar el worker como **servicio de Windows** (NSSM o Task Scheduler en
   arranque) con la cuenta que tiene permiso sobre el COM.
5. Configuración de energía: la PC de caja **no debe suspenderse** en el turno;
   sin esto, el servicio muere y la cola se acumula.
6. No hace falta certificado TLS: el canal de impresión es del servidor, así
   que `http://192.168.1.10:8000` imprime igual desde cualquier equipo.

## 9. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
| --- | --- | --- |
| Windows expone la MPT-II como impresora USB sin puerto COM | No hay escritura raw por USB | Canal **compartida** con driver *Generic / Text Only* (§4.2 del RUNBOOK): no necesita COM |
| Impresora apagada / sin batería / sin papel | Comandas no llegan a cocina | Cola con reintentos + pendientes visibles + aviso sonoro |
| Worker detenido sin que nadie lo note | Cola silenciosa | Latido con umbral, rojo en topbar cuando hay pendientes sin procesar |
| Reimpresión interpretada como pedido nuevo | Cocina duplica platos | Sello `DUPLICADO` (§6.3) |
| Caracteres fuera de CP850 | Basura impresa | Codificación explícita y tests de acentos/ñ |
| Duplicación texto/HTML (estado actual) | El ticket cambia en un solo lado | P1 es obligatorio antes de tocar diseño |
| Pruebas dependientes de hardware | Tests imposibles de correr | Transporte `Registro` inyectable |
| Crecimiento: pantalla de cocina más adelante | Retrabajo | La cola y el documento son independientes del transporte; apagar la impresión no borra el kanban |

## 10. Fuera de alcance (explícito)

Documento fiscal (NC/IFW), QR, logo en cabezal, impresoras de red 9100,
impresión desde tableta/celular, múltiples impresoras o destinos, control de
reimpresiones con permiso/motivo, PDF de tickets, autoimpresión por estado de
entrega, cola por sala de cocina, y el cambio al kanban de cocina.

## 11. Casos de prueba mínimos

1. Comanda con líneas de los tres tipos → agrupa y conserva 32 columnas.
2. Cantidad en negrita y producto normal (assert sobre los bytes ESC/POS).
3. Nota de ítem y nota general presentes; teléfono **ausente**.
4. Comanda sin cliente registrado → usa `nombre_cliente_temporal`.
5. Edición que agrega 2 líneas → un `adicional` con esas 2 y nada más.
6. Edición que no agrega líneas → cero impresiones nuevas.
7. Reimpresión → `duplicado = true` y mismo snapshot (aunque la comanda mutó).
8. Impresión falla (transporte lanza excepción) → comanda creada, estado
   `error`, reintento con backoff, la UI lo reporta.
9. Pendientes del día → `Imprimir todas` los saca en orden de creación.
10. Cobro → pregunta; `Imprimir` encola `venta`, `No imprimir` no encola.
11. Ticket de venta → sin `USD`, sin `Tasa`, total en Bs con separadores
    venezolanos (`1.234,56`).
12. Anulada → pendientes en `cancelada`, no imprime.
13. `prueba` → respeta el ancho 58/80 configurado.
14. 403 en `Sistema → Impresora` sin permiso `configurar`.
15. Ñ, tildes y `$` sobreviven la codificación CP850.
16. Cobro parcial → `venta` en formato **abono** (sin líneas, con `ABONO Bs` y
    `SALDO PENDIENTE Bs`); cobro que salda → formato completo (§6.4).
17. Worker arranca con pendientes de una **jornada cerrada** → quedan
    `rezagado`, no imprime; con jornada abierta → imprime.
18. Combo de 3 ítems → una sola línea impresa con el nombre del combo.

## 12. Decisiones confirmadas por el negocio

| Punto | Decisión |
| --- | --- |
| Uso de la impresora | Comandas a cocina (canal crítico) y ticket de venta opcional |
| Autoimpresión | Sí, al confirmar la creación de la comanda, sin diálogo |
| Ticket de venta | Se pregunta al cobrar, **siempre** |
| Moneda del ticket | Solo Bs |
| Teléfono en comanda | No se imprime |
| Notas | Nota por ítem + nota general, ambas impresas |
| Comanda editada | Ticket `ADICIONAL` referenciado a la comanda ya impresa |
| Estado de impresión en el kanban | No se muestra |
| Etiquetas | `AQUI` / `LLEVAR` / `DELIVERY` |
| Cobro parcial | Recibo de **abono** (§6.5) |
| Combos | Una línea con el nombre del combo |
| Servicio en la caja | Se instala en el despliegue, con el usuario presente (§8.4) |

### 12.1 Impresión sin navegador (revisión del §2, confirmada por el negocio)

| Punto | Decisión |
| --- | --- |
| Quién imprime | **PHP, desde el servidor local.** El navegador deja de ser el canal de impresión |
| Canales | `compartida` (impresora de Windows con driver `Generic / Text Only`, `\\localhost\Nombre`), `serie` (`COMn` o `/dev/rfcomm0`), `red` (TCP 9100), `ninguna` |
| Cuándo | Al confirmar la operación: se encola y **se intenta en el mismo request**, con timeout corto |
| Si falla | La venta/comanda **no se pierde**: la fila queda en `error` con el motivo y se reimprime desde Sistema → Impresora |
| Servicio residente | Pasa a **opcional** (P5). Solo hace falta si se quiere reintentar sin tocar la pantalla |
| Web Serial / BLE | **Eliminados**: `impresora.js` y sus dos paquetes npm fuera del proyecto; `impresora_activa` deja de existir |
| Modelo de referencia | `new_FactusEzperanzaVeliz`: `PrinterService` + `WindowsPrintConnector`/`NetworkPrintConnector` y su RUNBOOK de driver compartido |

No se adoptó `mike42/escpos-php`: este proyecto ya produce los bytes con
`RendererEscpos`, y a los conectores se llega con `copy()` a la ruta compartida,
`fsockopen()` al puerto 9100 y `fopen()` al COM — sin dependencias nuevas.

### 12.2 Pendiente de confirmar en sitio

1. **Enlace físico** (§8.1): USB con puerto COM o Bluetooth SPP. Se resuelve con
   la impresora en la mano; no cambia el plan, solo la configuración.
2. **Régimen de encendido de la PC**: si se apaga entre turnos, la regla de
   §5.8 (no reimprimir pendientes de jornadas cerradas) entra en vigor y el
   latido debe tratar el arranque como caso normal.

## 13. Fuera de este plan pero relacionado

- El POS hoy abre el ticket en una pestaña nueva al crear la comanda; con P6
  ese enlace pasa a ser opcional (secundario frente a la autoimpresión).
- ~~`impresora_nombre` e `impresora_activa`~~: `impresora_activa` se eliminó con
  el canal del navegador; `impresora_nombre` ahora es el nombre de la impresora
  compartida de Windows, y `impresora_tipo` define el canal.

## 14. Cierre del módulo (P11): verificación, pendientes y deuda

### 14.1 Verificación ejecutada

| Comprobación | Resultado |
| --- | --- |
| `php artisan test` | **366 pruebas / 1.595 aserciones**, todas verdes (PostgreSQL `la_ezquina_del_sabor_test`) |
| Pruebas del módulo de impresión | 69 en `tests/Feature/Impresiones/` + 14 en `tests/Feature/Comandas/Ticket*.php` |
| `./vendor/bin/pint --test` | limpio |
| `npm run build` | sin errores |
| `php artisan migrate:fresh --seed` y `php artisan db:seed` | reproducibles y **idempotentes** (contadores idénticos al re-sembrar) |
| Higiene en los archivos tocados | sin `dd(`, `dump(`, `var_dump`, `console.log` ni `TODO`/`FIXME` |
| Pantalla en Chrome | Sistema → Impresora, Pedidos y Cocina sin errores de consola; acciones probadas una por una (prueba, reintentar, imprimir todas, cancelar, reimprimir) |
| Papeles reales en desarrollo | comanda, adicional, duplicado, venta y abono generados contra un archivo que hace de puerto y leídos en CP850 |

La matriz caso por caso está en `docs/MATRIZ_PRUEBAS.md` (sección
*Impresión (plan_impresion, P1–P11)*), con los 18 casos del §11 y su prueba.

### 14.2 Pendientes

1. **Alta en la PC de caja (Windows)**, que es donde se opera: `docs/RUNBOOK.md`
   §4.2 (canal compartido con driver *Generic / Text Only*) o §4.3 (`COMn` por
   Bluetooth SPP). **El enlace Bluetooth sí quedó verificado con la impresora
   real**, pero en Linux: comandas, ADICIONAL, DUPLICADO, venta y prueba salieron
   por `/dev/rfcomm0` el 18/12/2026. Lo que falta es la parte de Windows y el
   pre-vuelo de §4.8 en el local.
   **Estilo del ticket:** hay un par de ajustes de layout pedidos después de ver
   el papel; se trabajan en su propia rama desde `main` (§6 no cambia, solo
   espaciado, orden y énfasis).
2. **P5, worker residente — opcional y sin implementar.** Sin él la cola no se
   sola: alguien tiene que entrar a Sistema → Impresora y pulsar *Imprimir todas*.
   Si se quiere, el camino es un comando `impresiones:intentar` con latido
   (30-60 s) instalado como servicio de Windows (NSSM o Task Scheduler en
   arranque) y un contador rojo en el topbar cuando haya pendientes viejas.
3. **Aviso de pendientes fuera de la pantalla.** Hoy el operador debe abrir
   Sistema → Impresora para enterarse de que la impresora está apagada; no hay
   latido en el topbar. Depende de P5 para ser útil de verdad.
4. **El POS no reimprime ni cobra**: el cobro con la pregunta *Imprimir / No
   imprimir* y la reimprisión viven en Comandas → Pedidos, que es donde se cierra
   la venta. El enlace "Ver comanda" del POS sigue abriendo el documento.
5. **Abonos desde Créditos no imprimen recibo.** El recibo de abono (§6.5) sale
   al cobrar una comanda a medias; el abono de crédito registrado en la ficha del
   cliente no encola nada.
6. **Menor:** `sistema/auditoria.blade.php` usa `preXhr` para sus filtros, que no
   se aplican en el primer `draw` (queda invisible porque arranca sin filtros).
   La pantalla de impresora ya usa `ajax.data`.
7. **`requisitos.md` FR-009 dice que la comanda imprime "teléfono en caso de
   delivery"; el sistema no lo imprime (§2.13 y §12, decisión del negocio).** No
   se toca `requisitos.md`: es el documento de máxima jerarquía y cambiarlo
   requiere autorización del dueño. Queda pendiente su aclaración, y mientras
   tanto la excepción vive aquí y en `docs/RUNBOOK.md` §4.7.

### 14.3 Deuda técnica asumida

- `ImpresionService` concentra encolar, despachar, reintentar, diff de adicionales,
  resumen y mensajes. Funciona y está cubierta por pruebas; si entra P5 conviene
  separar *cola* de *despacho*.
- `despachar()` suma `intentos` pero no los limita: no hay "dejar de intentar"
  automático. Es correcto mientras el reintento sea humano, y habría que fijar un
  tope si se instala el worker.
- `PuertoSerie` abre el dispositivo con `fopen` y escribe sin poner timeout de
  puerto, y `ImpresoraCompartida` delega en `copy()`. En Windows un COM colgado o
  un spooler atascado puede estirar el request de crear la comanda hasta lo que
  decida el sistema operativo; solo `RedImpresora` se acota (3 s de conexión).
  Si en sitio se ve el mostrador congelado, la corrección es mover el despacho a
  P5 o envolver la escritura con `set_time_limit(3)` en el servicio.
- `RendererEscpos` convierte a CP850: los caracteres fuera de esa tabla (emojis,
  algunos símbolos) se sustituyen en silencio. Es el comportamiento esperado de la
  impresora, no un bug, pero conviene saberlo al escribir notas de producto.
- El estado `rezagado` no se re-intenta nunca por diseño: si una comanda queda con
  papel rezagado y el negocio lo quiere imprimir, se reimprime desde Pedidos
  (sale con sello `DUPLICADO`).
