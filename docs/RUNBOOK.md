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

## 4. Impresión térmica 80 mm

1. Instalar el driver de la impresora (ESC/POS, 80 mm) y dejarla como
   predeterminada del sistema.
2. En el navegador de la estación, desactivar encabezados/pies de página al
   imprimir.
3. Probar desde **Sistema → Configuración → Probar impresión**: abre el ticket
   de prueba en 80 mm con los datos del negocio.
4. Comandas: botón de impresora en Pedidos/Cocina (`/comandas/{id}/ticket`).
5. Ticket de venta: disponible al cerrar la comanda (`/comandas/{id}/ticket/venta`).

### Impresora móvil por Bluetooth (MPT-II)

La impresora del local es una **HPRT MPT-II** (58 mm, 48 mm de ancho de
impresión, 32 caracteres por línea, juego CP850). Usa **Bluetooth clásico
(SPP)**, no Bluetooth Low Energy: el navegador no puede abrirla directamente
por Web Bluetooth; se usa el **puerto serie virtual** que crea el sistema
operativo al emparejarla (Web Serial de Chrome/Edge).

Requisitos:

- Chrome o Edge en el equipo de caja, con el sistema abierto en
  `http://localhost:8000` o por HTTPS. Web Serial no funciona en navegadores
  móviles de Android ni en Safari.
- Impresora emparejada en el sistema operativo (nombre `0000`, PIN `0000`;
  MAC de ejemplo `DC:0D:51:80:ED:B1`).

Emparejar y crear el puerto:

- **Linux (BlueZ)**:
  ```bash
  bluetoothctl
  # power on; scan on; pair 00:00:00:00:00:00 (PIN 0000); trust <MAC>; exit
  sudo rfcomm bind 0 <MAC>
  ```
  Queda `/dev/rfcomm0`. El usuario que corre Chrome debe tener permiso de
  lectura/escritura sobre ese dispositivo (grupo `dialout`).
- **Windows**: emparejar desde Configuración → Bluetooth. El sistema crea
  "Standard Serial over Bluetooth link (COMx)". Anotar ese COM.

Configuración en el sistema:

1. **Sistema → Configuración → Impresora**: ancho del papel **58 mm** (32
   caracteres; es el valor por defecto).
2. En **Impresora Bluetooth**, pulsar **Conectar puerto serie** y elegir el
   puerto (`/dev/rfcomm0` o el `COMx`) en el diálogo de Chrome.
3. **Imprimir prueba** debe sacar el ticket de prueba.
4. Con **Estado = Activada**, al abrir un ticket el sistema intenta imprimir
   directo; si no hay impresora conectada, usa la impresión del navegador.

El ticket de cocina y el de venta también tienen el botón **Bluetooth**, que
pide el puerto si hace falta y luego imprime.

El botón **Conectar Bluetooth (BLE)** queda para impresoras que sí expongan
Bluetooth Low Energy; la MPT-II no aparece en ese diálogo.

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
