# Runbook de despliegue — La Esquina del Sabor

Guía para instalar, poner en marcha y mantener el sistema en la estación del
negocio (red local). PostgreSQL es obligatorio: no usar SQLite.

## 1. Requisitos del servidor

| Componente | Versión mínima |
| --- | --- |
| PHP | 8.3 (extensiones `pdo_pgsql`, `mbstring`, `xml`, `gd`, `zip`) |
| PostgreSQL | 17 |
| Node.js | 20 (solo para compilar assets) |
| Composer | 2.x |
| `pg_dump` | Incluido con PostgreSQL (respaldos) |

Hardware sugerido para la estación: mini PC o laptop con 8 GB de RAM, SSD y
conexión a la impresora térmica de 80 mm por USB.

## 2. Instalación

```bash
git clone <repo> la-esquina && cd la-esquina
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Editar `.env` con los datos reales:

```dotenv
APP_NAME="La Esquina del Sabor"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://192.168.1.10:8000
APP_TIMEZONE=America/Caracas

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=la_ezquina_del_sabor
DB_USERNAME=la_esquina
DB_PASSWORD=<clave-segura>
```

Crear la base y el usuario en PostgreSQL:

```sql
CREATE USER la_esquina WITH PASSWORD '<clave-segura>';
CREATE DATABASE la_ezquina_del_sabor OWNER la_esquina;
```

Migrar, sembrar permisos/roles y compilar:

```bash
php artisan migrate --force
php artisan db:seed --force
npm ci
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

> En instalaciones nuevas usar `migrate --seed`; en actualizaciones,
> `migrate --force` y luego los seeders de permisos si cambiaron.

## 3. Puesta en marcha en la red local

Opción simple (un solo equipo, sin Nginx):

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Para que sobreviva reinicios, crear un servicio systemd:

```ini
# /etc/systemd/system/la-esquina.service
[Unit]
Description=La Esquina del Sabor
After=network.target postgresql.service

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/la-esquina
ExecStart=/usr/bin/php artisan serve --host=0.0.0.0 --port=8000
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now la-esquina
```

Los demás equipos de la LAN abren `http://192.168.1.10:8000`. Verificar que el
firewall permita el puerto 8000 (`sudo ufw allow 8000/tcp`).

## 4. Impresión térmica (MPT-II)

**La impresora la maneja PHP en el servidor, no el navegador.** El sistema arma
los bytes ESC/POS (`RendererEscpos`) y los escribe en el canal elegido en
**Sistema → Configuración → Impresora → Canal de impresión**. No hace falta
Chrome, ni Web Bluetooth, ni emparejamientos para imprimir: funciona igual aunque
el sistema se abra desde otro equipo de la red.

La impresora del local es una **HPRT MPT-II** (58 mm de papel, 48 mm imprimibles,
32 caracteres por línea, CP850, sin cuchilla). Habla ESC/POS por **USB** o por
**Bluetooth clásico (SPP)** — no es BLE.

### 4.1 Canales

| Canal | Qué hay que poner | Cuándo usarlo |
| --- | --- | --- |
| **Impresora de Windows (compartida)** ← recomendado | Nombre compartido corto, sin espacios (p. ej. `MPT-II`), y el equipo (`localhost` si es la misma caja) | USB con driver de texto. Es el camino de `new_FactusEzperanzaVeliz` |
| **Puerto serie** | `COM3` (Windows) o `/dev/rfcomm0` (Linux) | Bluetooth SPP, o USB que exponga COM (CH340/CP210x) |
| **Impresora de red** | IP + puerto raw (9100) | Modelos con LAN/WiFi |
| **Sin impresora** | — | Apaga el canal aunque quede un puerto guardado: la cola acumula y se imprime desde Sistema → Impresora |

En Windows no existe `/dev/rfcomm0`: los canales válidos son **compartida** (el
recomendado, §4.2) y **serie** con el `COMn` que crea el Bluetooth (§4.3).

Un registro sin `impresora_tipo` (instalación anterior a este módulo) queda en
`auto`: usa el puerto serie si hay uno definido. Elegir **Sin impresora** sí lo
desactiva, aunque el puerto siga escrito.

### 4.2 Windows: canal compartido (la caja de producción)

Es el canal recomendado en la caja: Windows ve la MPT-II como impresora normal
y PHP le tira los bytes ESC/POS por la ruta compartida `\\localhost\MPT-II`,
igual que hace `WindowsPrintConnector`. No necesita puerto COM ni driver del
fabricante.

1. Conectar la MPT-II por **USB-C** y encenderla.
2. **Configuración → Bluetooth y dispositivos → Impresoras y escáneres → Agregar
   dispositivo**. Si Windows la detecta como *USB Printing Support* y crea una
   cola, borrar esa cola: viene con driver gráfico y sale basura.
3. Si no creó una cola útil: **Agregar dispositivo → Lo que busco no está
   configurado → Agregar una impresora local o de red con configuración
   manual** → elegir el puerto USB/`VIRTUAL: Printing` que aparezca.
4. En la lista de controladores: fabricante **Generic**, modelo
   **Generic / Text Only** (si no aparece: *¿Falto el controlador?* → *Center de
   actualización de Windows*). Este driver manda
   los bytes sin reinterpretarlos; con un driver "de foto" el ticket sale como
   basura.
5. **Panel de control → Dispositivos e impresoras → MPT-II → Propiedades de
   impresora → Compartir**: marcar *Compartir esta impresora* y escribir el
   nombre exacto, **sin espacios**: `MPT-II`. Ese nombre es el que va en el
   sistema.
6. **Propiedades → Seguridad**: que el usuario con el que corre PHP tenga
   permiso *Imprimir* (agregar `Everyone` si hace falta). Si el sistema corre
   como servicio, usar la cuenta de un usuario real en vez de `Local System`
   (`services.msc → Iniciar sesión`).
7. En el sistema: **Sistema → Configuración → Impresora → Canal de impresión** =
   *Impresora de Windows (compartida)*, nombre `MPT-II`, equipo `localhost`,
   ancho **58 mm** → Guardar configuración.
8. **Sistema → Impresora → Ticket de prueba**. Debe salir alineado, con tildes y
   la ñ legibles, y la fila queda marcada *impresa* en la grilla.

Comprobación desde PowerShell (como el usuario que corre PHP). El camino de
Linux con la misma impresora sí está verificado con hardware (§4.4); el de
Windows falta probarlo en la caja.

```powershell
Get-Printer | Format-Table Name, Driver, Shared, PrintProcessor
Get-Printer -Name "MPT-II"                                  # debe aparecer
Get-PrintConfiguration -PrinterName "MPT-II" | Format-List  # DATAGRAM/DUPLEX off

# escribir bytes crudos sin pasar por la aplicación
Set-Content -Path .\prueba.bin -Value ([byte[]](0x1b,0x40,0x48,0x4f,0x4C,0x41,0x0D,0x0A,0x0A)) -Encoding Byte
copy /b prueba.bin \\localhost\MPT-II
```

Si `copy` responde *Access is denied* o *El sistema no puede encontrar la ruta*:
el nombre compartido está mal escrito, falta el permiso del paso 6, o el
servicio **Server** (`LanmanServer`) está detenido. `net view \\localhost` debe
listar la cola compartida.

### 4.3 Windows: canal por puerto serie (Bluetooth)

Segunda opción, útil si no se quiere compartir la impresora o si el spooler
estorba (tarda más en escupir el papel).

1. **Configuración → Bluetooth y dispositivos → Agregar dispositivo** →
   `MPT-II`, PIN `0000`.
2. Crear el puerto saliente: **Panel de control → Dispositivos e impresoras →
   Impresora MPT-II (o el dispositivo Bluetooth) → Propiedades → Puertos de COM**
   → *Agregar puerto* → **Saliente (Outgoing)** → dispositivo `MPT-II` →
   aceptar; Windows asigna el `COMn` libre más bajo. Anotarlo.
3. Verificar en el **Administrador de dispositivos**: aparece *Standard Serial
   over Bluetooth link (COM5)* bajo **Puertos (COM y LPT)**.
4. Prueba cruda desde PowerShell (el sistema escribe exactamente esto, pero con
   sus bytes ESC/POS):

```powershell
$p = New-Object IO.Ports.SerialPort 'COM5',9600,None,8,Simple
$p.Open(); $p.Write("`e@SOLO BLUETOOTH`r`n`r`n`r`n"); $p.Close()
```

5. En el sistema: **Sistema → Configuración → Impresora** → Canal *Puerto serie*
   → `COM5` (el que corresponda), ancho **58 mm** → Guardar →
   **Sistema → Impresora → Ticket de prueba**.

El sistema normaliza `COM5` a `\\.\COM5` para no depender de que el puerto
exista como archivo del DOS. Si aparece *Puerto no reconocido*, el campo tiene
algo que no es `COMn` ni una ruta de dispositivo.

El enlace Bluetooth **se cae al reiniciar o al dormir la PC**: el COM vuelve a
existir solo después de reconectar el dispositivo. Si en la caja se ve
`No se pudo abrir \\.\COM5`, reconectar la impresora desde Configuración →
Bluetooth o usar el canal compartido (§4.2), que no depende del enlace.

### 4.4 Linux (equipo de desarrollo)

**Atajo:** `sudo ./scripts/mpt2-linux.sh` hace los cuatro pasos de abajo de una
vez (grupo del puerto, `rfcomm bind`, servicio que lo rehace al arrancar y una
línea de prueba). Después hay que cerrar la sesión y volver a entrar. Los pasos
manuales, por si hace falta ver qué hizo:

Pasos en orden, con la impresora **encendida** y cerca del equipo:

```bash
# 1. Emparejar una sola vez
bluetoothctl
  power on
  scan on                 # aparece  DC:0D:51:80:ED:B1 MPT-II
  pair   DC:0D:51:80:ED:B1     # PIN 0000
  trust  DC:0D:51:80:ED:B1
  exit

# 2. Averiguar el canal SPP (suele ser 1)
sdptool browse DC:0D:51:80:ED:B1 | grep -iA3 'Serial Port'

# 3. Crear el puerto serie
sudo rfcomm bind 0 DC:0D:51:80:ED:B1 1
rfcomm                        # debe decir: rfcomm0: DC:0D:51:80:ED:B1 channel 1 clean
ls -l /dev/rfcomm0            # crw-rw---- root uucp (Arch) o root dialout (Debian)

# 4. DAR PERMISO AL USUARIO QUE CORRE PHP  <- el error más común
sudo usermod -aG uucp $USER      # en Debian/Ubuntu: sudo usermod -aG dialout $USER
getent group uucp                # debe salir $USER al final de la lista
```

**El grupo solo se aplica al iniciar sesión de nuevo**: cerrar la sesión (o
reiniciar) y volver. Si se prueba en la misma terminal vieja, `id` no muestra el
grupo y el sistema sigue dando *Permission denied*.

Verificación cruda, sin pasar por la aplicación (imprime una línea y avanza
papel):

```bash
printf '\x1b@PRUEBA DESDE LA SHELL\r\n\n\n' > /dev/rfcomm0
```

Si eso imprime, el enlace está bien y en el sistema basta con elegir canal
*Puerto serie* → `/dev/rfcomm0`. Si `fopen` falla, **Sistema → Impresora** ahora
dice el motivo y la salida (`Permission denied`, `No such device or address`,
`Device or resource busy`), en vez de «sin más detalles».

| Mensaje | Qué hacer |
| --- | --- |
| `Permission denied` | Falta el grupo del paso 4, o la sesión no se reinició |
| `No such device or address` | El Bluetooth está caído o la impresora apagada: repetir el paso 3 con la impresora encendida |
| `Device or resource busy` | Otro proceso tiene el puerto (`cat`, `minicom`, una petición colgada) |
| No imprime pero no hay error | Papel al revés, o `rfcomm bind` apunta a otra MAC |

El enlace `rfcomm bind` **no sobrevive al reinicio**. Para no rehacerlo a mano:

```bash
sudo tee /etc/systemd/system/mpt2-rfcomm.service > /dev/null <<'EOF'
[Unit]
Description=Puerto serie Bluetooth para la MPT-II
After=bluetooth.target

[Service]
Type=oneshot
RemainAfterExit=yes
ExecStart=/usr/bin/rfcomm bind 0 DC:0D:51:80:ED:B1 1
ExecStop=/usr/bin/rfcomm release 0

[Install]
WantedBy=multi-user.target
EOF
sudo systemctl enable mpt2-rfcomm.service
```

Para el canal compartido en Linux se necesita la ruta `smb://equipo/impresora`
(usando `smbclient`); si no, usar serie o red. **En la PC de caja con Windows no
existe `/dev/rfcomm0`**: ahí se usa el canal compartido (§4.2) o el `COMn` que
crea el Bluetooth (§4.3).

### 4.5 Qué pasa cuando falla

- La operación (crear comanda, cobrar) **nunca** se revierte por la impresora:
  el pedido se guarda y el trabajo queda en la tabla `impresiones` con
  `estado = error` (canal roto) o `pendiente` (canal apagado) y el motivo.
- El POS y la pantalla de Pedidos lo avisan en el mismo momento:
  *"NO IMPRIMIÓ: …"*, *"Adicional pendiente"*, *"ticket sin imprimir"*.
- **Sistema → Impresora** (permiso `configurar`) es la pantalla del operador:
  arriba dice qué canal está activo y a dónde escribe; los botones
  *Ticket de prueba* e *Imprimir todas* actúan sobre la cola; la grilla lista
  las pendientes del día o el historial completo, y cada fila permite
  *Ver el papel*, *Reintentar*, *Cancelar* y *Reimprimir (DUPLICADO)*.
- Un papel cuya jornada ya está cerrada queda `rezagado`: no se imprime, porque
  sería un pedido de otro día.
- El documento guardado en la fila es inmutable: se puede revisar cómo salió,
  aunque la comanda haya cambiado después (`/impresiones/{id}`,
  `?formato=texto` o `?formato=escpos`).

### 4.6 Solución de problemas

| Síntoma | Causa | Solución |
| --- | --- | --- |
| Imprime caracteres sueltos o símbolos | Driver "de foto" en vez de texto | Reinstalar con **Generic / Text Only** (§4.2 paso 3) |
| Imprime en blanco | Papel al revés o rollo agotado | La cara térmica va contra el cabezal |
| Tardísimo, letra por letra | Spool activo | Propiedades → Avanzado → *Imprimir directamente* |
| `No se pudo enviar a \\localhost\MPT-II` | Nombre compartido mal escrito o sin permiso | Comparar con `Get-Printer`; repetir §4.2 paso 5 |
| `No se pudo abrir COM5` | Bluetooth caído o puerto secuestrado | Reemparejar, o usar el canal compartido por USB |
| Acentos raros | Impresora en otra tabla de códigos | El sistema fija CP850 (`ESC t 2`); probar `?formato=texto` para descartar el papel |
| No corta | La MPT-II no tiene cuchilla | El ticket termina con 3 líneas en blanco para romper a mano |

### 4.7 Qué papel sale y cuándo

| Papel | Cuándo sale | Qué lleva |
| --- | --- | --- |
| **COMANDA #NNN** | Al confirmar la comanda nueva | Número en doble alto, cliente/referencia, si es delivery: `Entrega: DELIVERY` y `Telf:`, ítems y cantidades en negrita con notas. Sin precios |
| **ADICIONAL · COMANDA #NNN** | Al editar una comanda ya impresa, **solo** si hay líneas nuevas | Marco de asteriscos, datos del cliente y delivery si aplica, e ítems en negrita con lo que falta en el papel (línea nueva, aumento de cantidad o cambio de nota) |
| **DUPLICADO HH:MM** | Al pulsar *Reimprimir* | Copia exacta del papel que ya salió, con el sello bajo el número |
| **Ticket #NNN (venta)** | Al cobrar, si se acepta *Imprimir* | Negocio, fecha, cliente, líneas en Bs y `TOTAL Bs`. Nunca dólar ni tasa |
| **ABONO Bs / SALDO PENDIENTE Bs** | Al cobrar una parte | Recibo corto sin lista de productos |
| **Ticket de prueba** | Desde Sistema → Impresora o Ajustes | Sirve para validar ancho, acentos y canal |

En la pantalla de cobro siempre se pregunta **Imprimir / No imprimir**: si se
elige *No imprimir* (o se cierra el aviso) no se encola nada y la venta queda
cobrada igual.

### 4.8 Pre-vuelo de la impresora el primer día

1. Papel 58 mm con la cara térmica hacia el cabezal (rayar el papel: la marca
   queda en la cara que imprime).
2. USB conectado y encendida; anotar qué hace Windows:
   - ¿apareció un **COM** nuevo? → canal *Puerto serie* con ese `COMn`.
   - ¿solo "USB Printing Support"? → canal **compartido** con driver
     *Generic / Text Only* (§4.2).
   - ¿ni una ni otra? → emparejar por Bluetooth (PIN `0000`) y crear el puerto
     COM saliente (§4.3).
3. **Sistema → Configuración → Impresora**: canal, datos y ancho **58 mm** →
   Guardar.
4. **Sistema → Impresora → Ticket de prueba**: debe salir alineado, con tildes
   y la ñ legibles.
5. Crear una comanda de prueba y verla en **Cocina**; reimprimirla y comprobar
   que el segundo papel dice `DUPLICADO`.
6. Apagar la impresora y crear otra comanda: el sistema **no** debe fallar y la
   fila debe quedar en `error`. Encender y pulsar *Imprimir todas*.
7. Dejar la PC de caja sin suspensión (§3) y la impresora encendida al abrir.

## 5. Operación diaria

1. **Apertura**: iniciar sesión → Abrir jornada con tasa BCV y monto inicial.
2. **Pedidos**: tomar comanda (cliente, productos, notas; delivery global con teléfono) →
   imprimir comanda de cocina.
3. **Cocina**: kanban con polling; avanzar montar → entrega; entregar productos
   parcialmente cuando salgan.
4. **Cobro**: efectivo, punto, transferencia, tarjeta, tarjeta de regalo o
   crédito (requiere cliente registrado). Se permiten abonos parciales.
5. **Cierre**: Jornada → Cierre, revisar cobros por método, contar caja y
   registrar el monto final (el sistema guarda la diferencia).
6. **Reportes**: ventas, productos, mermas, créditos e inventario con
   exportación a Excel/PDF.

### Anulaciones y papelera

- Una comanda se puede **anular** solo si no tiene cobros ni productos
  entregados; el número queda reservado (no se reutiliza) y la comanda solo se
  ve en el Historial.
- Los registros con borrado lógico (**productos, recetas, clientes y materias
  primas**) se pueden **restaurar** o **purgar** desde **Sistema → Papelera**.
  Compras y mermas ya no se borran: son registros contables/de inventario.
- El sistema **bloquea** el borrado cuando hay dependencias: receta vinculada a
  un producto, materia prima dentro de una receta o con movimientos/compras, o
  cliente con crédito o comandas.
- La **purga** (borrado definitivo) solo se permite si el registro nunca se usó;
  con histórico responde 409 y se conserva.
- La papelera muestra 25 registros por página con el total, para no ocultar
  registros viejos.

### Usuarios

- Un usuario no se elimina: se **desactiva** desde **Sistema → Usuarios**. Al
  desactivarlo no puede iniciar sesión, pero conserva sus ventas e historial.
- No es posible desactivar el propio usuario; otro administrador debe hacerlo.
- El login tiene límite de 5 intentos por minuto por usuario/IP.

### Jornada y cobros

- No se puede cobrar, editar, anular ni entregar sin una **jornada abierta**.
- La jornada **no se cierra** si quedan comandas en estado distinto de
  `cerrada`/`anulada`; el sistema indica cuántas faltan.
- La tasa escrita al **abrir** la jornada se guarda también en la configuración:
  es la tasa que usan comandas, tickets y cierre.
- Si un pago en efectivo supera el saldo, se registra solo lo aplicado y el
  cambio se entrega en caja; el crédito nunca puede superar el saldo pendiente.

### Compras por paquete

- En la materia prima se configura **unidades por paquete** (ej. 1 caja = 12 ud).
- Al registrar una compra se elige **por unidad** o **por paquete**; en el
  segundo caso se indica la cantidad de paquetes y el precio del paquete, y el
  sistema calcula unidades y costo unitario.

### Combos

- El descuento se define **a nivel de combo**, por **porcentaje** o **monto
  fijo** (nunca mayor al precio del combo) y se aplica sobre la suma de los
  componentes.

## 6. Lista de verificación (UAT) antes de operar

- [ ] Login con cada rol (admin, recepcionista, cocinero) y permisos correctos.
- [ ] Un usuario desactivado no puede iniciar sesión y conserva su historial.
- [ ] No se puede cerrar la jornada con una comanda abierta.
- [ ] Apertura de jornada con tasa del día.
- [ ] Comanda con notas por producto; delivery global con teléfono obligatorio y visible en el ticket de cocina.
- [ ] Comanda impresa en la MPT-II (58 mm, 32 columnas, legible a 1 m) y aviso
      en pantalla si la impresora estaba apagada.
- [ ] Edición de una comanda impresa saca solo el **ADICIONAL**; reimprimir saca
      el **DUPLICADO**.
- [ ] Cobro con *Imprimir* (ticket en Bs) y con *No imprimir* (sin fila en cola).
- [ ] **Sistema → Impresora** sin permiso `configurar` responde 403.
- [ ] Kanban de cocina actualiza estados; entrega parcial funciona.
- [ ] Cobro multi-método y cierre automático de la comanda.
- [ ] Venta a crédito y abono posterior reflejados en Créditos.
- [ ] Puntos acumulados e historial; emisión de tarjeta de regalo.
- [ ] Cierre de jornada con cuadre y diferencia visible.
- [ ] Reporte de ventas exportado a Excel y PDF.
- [ ] Respaldo manual descargado y restaurado en una base de prueba.

## 7. Problemas comunes

| Síntoma | Causa probable | Solución |
| --- | --- | --- |
| 419 Page Expired | Sesión expirada o `APP_KEY` cambiada | Recargar; verificar `SESSION_DRIVER` y `APP_KEY` |
| Página sin estilos | Assets sin compilar | `npm ci && npm run build` |
| Error de conexión a BD | Credenciales o servicio caído | `systemctl status postgresql`, revisar `.env` |
| Fechas corridas | Zona horaria | `APP_TIMEZONE=America/Caracas` + `config:clear` |
| Sale un ticket de más al editar | Es el **ADICIONAL** con las líneas nuevas | Es correcto: cocina no tenía ese papel |
| Imprime lo mismo dos veces | Se pulsó *Reimprimir* | El segundo papel sale con sello `DUPLICADO` |
| *Imprimir todas* no hace nada | Las filas están `rezagado` (jornada cerrada) o `cancelada` | Ver Sistema → Impresora con el filtro Historial |
| No sale ticket de venta | Se eligió *No imprimir* al cobrar | Volver a cobrar o usar *Reimprimir* desde Pedidos |
| Respaldo falla | `pg_dump` ausente o sin permisos | Instalar cliente PostgreSQL; revisar logs |
