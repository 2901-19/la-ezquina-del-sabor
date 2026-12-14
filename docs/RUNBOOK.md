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

### Impresora móvil por Bluetooth

El sistema puede enviar el ticket directo a una impresora **ESC/POS por Bluetooth
Low Energy** (BLE) sin pasar por el diálogo del navegador.

Requisitos:

- Impresora térmica móvil con protocolo **ESC/POS por BLE** (58 mm u 80 mm).
  Las impresoras Bluetooth *Classic* (SPP, las que se emparejan como puerto
  serie) no son accesibles desde el navegador; para esas se usa la impresión
  del navegador o un puente local.
- Chrome o Edge en el equipo de caja, con la aplicación abierta en
  `http://localhost:8000` o por **HTTPS**. Web Bluetooth no funciona sobre
  `http://192.168.x.x`.
- Emparejar la impresora por Bluetooth en el sistema operativo no es necesario:
  la conexión la hace el navegador.

Configuración:

1. **Sistema → Configuración → Impresora**: elegir el ancho del papel
   (58 mm = 32 caracteres, 80 mm = 42).
2. En **Impresora Bluetooth**, pulsar **Conectar impresora** y elegir el
   dispositivo en el diálogo de Chrome (la primera vez).
3. **Imprimir prueba** debe sacar el ticket de prueba.
4. Con **Estado = Activada**, al abrir un ticket el sistema intenta imprimir
   por Bluetooth; si no hay impresora conectada, usa la impresión del navegador.

El navegador recuerda la impresora elegida; al recargar intenta reconectarse.
El ticket de cocina y el de venta también tienen el botón **Bluetooth** para
imprimir sin abrir el diálogo del navegador.

## 5. Respaldos

Manual: **Sistema → Configuración → Descargar respaldo**. La petición encola un
job (`GenerarRespaldo`) que ejecuta `pg_dump` con un lock para evitar dumps
simultáneos. Si todavía no hay archivo, la respuesta pide reintentar en unos
segundos. También por consola:

```bash
php artisan backup:crear
```

Los archivos quedan en `storage/app/backups/` y se conservan 30 días.

> El respaldo manual requiere un worker de colas. Con `QUEUE_CONNECTION=database`
> (valor por defecto de `.env.example`), mantener corriendo:
>
> ```bash
> php artisan queue:work --tries=1 --timeout=300
> ```
>
> o crear un servicio systemd análogo a `la-esquina.service` con
> `ExecStart=/usr/bin/php artisan queue:work --tries=1 --timeout=300`.
> Si se usa `QUEUE_CONNECTION=sync`, el job corre dentro de la petición (bloquea
> hasta terminar el dump) y el lock igual evita duplicados.

Automático: programar el scheduler en el cron del servidor:

```cron
* * * * * cd /var/www/la-esquina && php artisan schedule:run >> /dev/null 2>&1
```

El scheduler ejecuta `backup:crear` todos los días a las 23:00.

Restaurar un respaldo:

```bash
psql -U la_esquina -d la_ezquina_del_sabor -f storage/app/backups/backup-AAAAMMDD-HHMMSS.sql
```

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
