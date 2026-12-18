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
| **Sin impresora** | — | La cola acumula; se imprime desde Sistema → Impresora |

### 4.2 Windows: canal compartido (la caja de producción)

1. Conectar la MPT-II por USB y encenderla.
2. **Panel de control → Dispositivos e impresoras → Agregar impresora** →
   elegir el puerto que creó el USB.
3. En el listado de controladores: fabricante **Generic**, modelo
   **Generic / Text Only**. Este driver manda los bytes sin reinterpretarlos; con
   un driver "de foto" el ticket sale como basura.
4. **Propiedades de la impresora → Compartir** → marcar *Compartir esta
   impresora* y escribir el nombre exacto: `MPT-II`.
5. **Propiedades → Seguridad**: que el usuario que corre PHP tenga permiso
   *Imprimir* (agregar `Everyone` si hace falta).
6. En el sistema: **Sistema → Configuración → Impresora** → Canal
   *Impresora de Windows (compartida)*, nombre `MPT-II`, ancho **58 mm** →
   Guardar.
7. **Sistema → Impresora → Imprimir prueba**. Sale el ticket de prueba con
   acentos y la línea de 32 caracteres alineada.

Comprobación desde PowerShell:

```powershell
Get-Printer | Format-Table Name, Driver, Shared
Get-Printer -Name "MPT-II" -ErrorAction SilentlyContinue   # debe aparecer
```

### 4.3 Windows: canal por puerto serie (Bluetooth)

1. **Configuración → Bluetooth → Agregar dispositivo** → `MPT-II`, PIN `0000`.
2. Panel de control → **Dispositivos e impresoras → Impresora MPT-II →
   Propiedades → Puertos**: activar *Enable legacy serial* / revisar en el
   Administrador de dispositivos el puerto **Standard Serial over Bluetooth link
   (COMx)**. Anotar ese `COMx`.
3. En el sistema: Canal *Puerto serie* → `COM5` (el que corresponda), ancho
   58 mm.

### 4.4 Linux (equipo de desarrollo)

```bash
bluetoothctl              # power on; scan on; pair <MAC>; trust <MAC>; exit
sudo rfcomm bind 0 <MAC>  # crea /dev/rfcomm0
sudo usermod -aG dialout $USER
```

Canal *Puerto serie* → `/dev/rfcomm0`. Para el canal compartido en Linux se
necesita la ruta `smb://equipo/impresora` (usa `smbclient`); si no, usar serie o
red.

### 4.5 Qué pasa cuando falla

- La operación (crear comanda, cobrar) **nunca** se revierte por la impresora:
  el trabajo queda en la tabla `impresiones` con `estado = error` y el motivo.
- **Sistema → Impresora** lista los pendientes del día y permite
  *Reintentar* / *Imprimir todas* / *Reimprimir (DUPLICADO)*.
- Ver el documento tal como lo recibirá el papel:
  `/comandas/{id}/ticket?formato=texto` (texto) o `?formato=escpos` (bytes).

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

## 6. Operación diaria

1. **Apertura**: iniciar sesión → Abrir jornada con tasa BCV y monto inicial.
2. **Pedidos**: tomar comanda (cliente, productos, tipo de entrega, notas) →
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

## 7. Lista de verificación (UAT) antes de operar

- [ ] Login con cada rol (admin, recepcionista, cocinero) y permisos correctos.
- [ ] Un usuario desactivado no puede iniciar sesión y conserva su historial.
- [ ] No se puede cerrar la jornada con una comanda abierta.
- [ ] Apertura de jornada con tasa del día.
- [ ] Comanda con líneas comer aquí, llevar y delivery (teléfono obligatorio).
- [ ] Impresión de comanda en la térmica (texto legible, 80 mm).
- [ ] Kanban de cocina actualiza estados; entrega parcial funciona.
- [ ] Cobro multi-método y cierre automático de la comanda.
- [ ] Venta a crédito y abono posterior reflejados en Créditos.
- [ ] Puntos acumulados e historial; emisión de tarjeta de regalo.
- [ ] Cierre de jornada con cuadre y diferencia visible.
- [ ] Reporte de ventas exportado a Excel y PDF.
- [ ] Respaldo manual descargado y restaurado en una base de prueba.

## 8. Problemas comunes

| Síntoma | Causa probable | Solución |
| --- | --- | --- |
| 419 Page Expired | Sesión expirada o `APP_KEY` cambiada | Recargar; verificar `SESSION_DRIVER` y `APP_KEY` |
| Página sin estilos | Assets sin compilar | `npm ci && npm run build` |
| Error de conexión a BD | Credenciales o servicio caído | `systemctl status postgresql`, revisar `.env` |
| Fechas corridas | Zona horaria | `APP_TIMEZONE=America/Caracas` + `config:clear` |
| Impresión con encabezados | Configuración del navegador | Desactivar encabezados/pies |
| Respaldo falla | `pg_dump` ausente o sin permisos | Instalar cliente PostgreSQL; revisar logs |
