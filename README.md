# La Esquina del Sabor

Sistema de punto de venta para un negocio de comida rápida en Venezuela:
inventario de materia prima, recetas con costo automático, combos, comandas con
impresión térmica, cobro, créditos, clientes con puntos y tarjetas de regalo,
cierre de jornada y reportes. Los precios se manejan en USD y se convierten a
bolívares con la tasa BCV configurada.

- Requisitos del negocio: [`requisitos.md`](requisitos.md)
- Plan de desarrollo: [`plan_desarrollo.md`](plan_desarrollo.md)
- Sistema de diseño (normativo para UI): [`DESIGN.md`](DESIGN.md)
- Guía de contribución: [`CONTRIBUTING.md`](CONTRIBUTING.md)
- Reglas para agentes: [`AGENTS.md`](AGENTS.md)

## Stack

| Capa | Tecnología |
|------|------------|
| Backend | PHP 8.3 · Laravel 13 |
| Base de datos | PostgreSQL 17 |
| Frontend | Blade · Bootstrap 5 · Vite 6 · DataTables (server-side) · SweetAlert2 |
| Reportes | Maatwebsite Excel · FPDF |

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate:fresh --seed
```

Configura la conexión PostgreSQL en `.env` (`DB_CONNECTION=pgsql`, host, puerto,
base de datos, usuario y contraseña) antes de migrar.

### Usuarios de demo

| Usuario | Contraseña | Rol |
|---------|-----------|-----|
| `admin` | `1234` | Administrador |
| `recepcion` | `1234` | Recepcionista |
| `cocina` | `1234` | Cocinero |

> Datos solo para desarrollo/demostración. Cámbialos antes de operar.

## Comandos de trabajo

```bash
php artisan dev        # servidor + Vite (o: composer dev)
npm run dev            # solo Vite
npm run build          # build de producción de assets

php artisan test       # suite PHPUnit (PostgreSQL de pruebas)
./vendor/bin/pint      # formato de código (Laravel Pint)
./vendor/bin/pint --test
```

La suite de pruebas usa la conexión definida en `phpunit.xml.dist`
(por defecto PostgreSQL `la_ezquina_del_sabor_test`). Copia ese archivo a
`phpunit.xml` y ajusta las credenciales de tu entorno; `phpunit.xml` no se
versiona.

## Estructura

```
app/
├── Http/
│   ├── Controllers/   # Controladores delgados por módulo
│   ├── Middleware/    # Autorización por permiso (permiso:<codigo>)
│   └── Requests/      # Validación y autorización de formularios
├── Models/            # Modelos Eloquent
├── Services/          # Reglas de negocio (Comanda, Stock, RecetaCosto, ...)
├── Observers/         # Recálculo de costos al cambiar materia prima/receta
└── Traits/            # Comportamientos reutilizables (Auditable)

database/
├── migrations/        # Esquema
└── seeders/           # Datos de catálogo y demo (idempotentes)
```

## Flujo de ramas

`main` es la rama estable. Todo cambio va en una rama desde `main`
(`feature/…`, `fix/…`, `chore/…`, `docs/…`, `refactor/…`, `test/…`) y se integra
por Pull Request con commits en formato
[Conventional Commits](https://www.conventionalcommits.org/):

```
feat(comanda): agregar nota por producto
fix(jornada): guardar monto_inicial al abrir jornada
test(stock): cubrir descuento por receta
```

Antes de abrir el PR: `./vendor/bin/pint`, `php artisan test` y `npm run build`.
Ver [`CONTRIBUTING.md`](CONTRIBUTING.md) para el detalle.

## Despliegue

Ver `docs/RUNBOOK.md` para instalación en la estación, red local, impresión térmica, respaldos y UAT.
