# AGENTS.md

Guía operativa para agentes (y humanos) que trabajen en **La Esquina del Sabor**.
El plan de trabajo normativo es `plan_desarrollo.md`; los requisitos son
`requisitos.md`; el sistema visual es `DESIGN.md`. Ante conflicto, gana
`requisitos.md` > `plan_desarrollo.md` > este archivo.

## 1. Stack y comandos

- PHP 8.3 + Laravel 13 + PostgreSQL 17, Blade + Bootstrap 5, Vite 6, DataTables
  server-side, SweetAlert2, Maatwebsite Excel, FPDF.
- Instalación: `composer install`, `cp .env.example .env`, `php artisan key:generate`,
  `npm install`, `npm run build`, `php artisan migrate:fresh --seed`.
- Desarrollo: `php artisan dev` (o `composer dev`), `npm run dev`.
- Pruebas: `php artisan test` (usa PostgreSQL `la_ezquina_del_sabor_test`).
  Nunca SQLite: los `ilike`, enums y JSON son específicos de PostgreSQL.
- Formato: `./vendor/bin/pint` (preset Laravel, sin `pint.json` custom).
- Datos demo: `php artisan migrate:fresh --seed`. Los seeders deben ser
  idempotentes cuando se ejecuten por separado.
- No se commitean `.env`, `phpunit.xml` (local) ni `vendor/`/`node_modules/`.
  `phpunit.xml.dist` es la plantilla versionada.

## 2. Arquitectura (obligatoria)

- **Controladores delgados**: validar en `app/Http/Requests`, reglas de negocio en
  `app/Services`, persistencia en modelos Eloquent. No duplicar lógica de negocio
  en controladores ni en Blade.
- **Servicios existentes** (reutilizar, no reescribir): `ComandaService`,
  `StockService`, `RecetaCostoService`, `PrecioService`, `CreditoService`,
  `PuntosService`, `ReporteService`, `AuditoriaService`, `TasaBcvService`.
- **DataTables**: cada listado usa endpoint `*.data` server-side con filtros y
  búsqueda; nada de cargar colecciones completas en la vista.
- **Rutas**: agrupadas por permiso con `middleware('permiso:<codigo>')`.
  Todo endpoint nuevo nace protegido. Permisos existentes en
  `database/seeders/PermisoSeeder.php` (agregar ahí y sincronizar roles en
  `PermisoRolSeeder`).
- **Transacciones**: cualquier operación que toque varias tablas (comanda +
  detalles + pagos + stock + puntos) va en `DB::transaction()` y con
  `lockForUpdate()` cuando haya correlativos o saldos.
- **Dinero**: importes en `decimal` (USD) y conversión a Bs con la tasa de la
  jornada/configuración. Redondear con `round($x, 2)` solo al persistir/mostrar.
  Nunca `float` para acumular saldos.
- **Idioma**: nombres de dominio, columnas, rutas y mensajes en español;
  código (clases/métodos) en español cuando siga el patrón existente.

## 3. UI / Design System

- `DESIGN.md` es normativo: usar sus tokens de color, tipografía, radios y
  sombras. Prohibido hardcodear colores nuevos o inventar componentes.
- Estilos en `resources/css/app.css` (clases existentes: `btn-primary-brand`,
  `card-kpi`, `panel`, `table-panel`, `filter-card`, `input-brand`, etc.).
- JS en `resources/js/`, sin CDNs. Para interactividad compleja (POS, kanban,
  modales de cobro) se permite Alpine.js solo si se agrega como dependencia
  npm y se documenta; por defecto usar JS vanilla como el resto del proyecto.
- Toda pantalla nueva debe ser usable en la estación de recepción, con foco en
  pocos clics y sin recargar la página para operaciones de mostrador.

## 4. Pruebas (Definition of Done)

Una tarea no está terminada si no cumple:

1. `./vendor/bin/pint --test` limpio en los archivos tocados.
2. `php artisan test` verde (agregar tests de la funcionalidad nueva).
3. `npm run build` sin errores si hubo cambios de frontend.
4. Permisos aplicados y probados (caso 403 incluido).
5. Sin `dd`, `dump`, `var_dump`, `console.log` ni TODOs sin issue.

Los tests de servicios deben cubrir: cálculo de costos/precios, consumo de stock,
estados de comanda, pagos/créditos y cierre de jornada.

## 5. Git y ramas

- Ramas desde `main` con prefijo: `feature/<modulo>`, `fix/<tema>`,
  `chore/<tema>`, `docs/<tema>`, `refactor/<tema>`, `test/<tema>`.
- Commits con Conventional Commits en español: `<tipo>(<ambito>): <descripcion>`
  (máx. 72 caracteres en el asunto), un commit por cambio lógico.
- Antes de commitear: `./vendor/bin/pint` sobre los archivos tocados y
  `php artisan test`.
- Line endings **LF** (`* text=auto eol=lf` en `.gitattributes`). No convertir
  archivos completos por CRLF: si aparece churn de fin de línea, renormalizar
  en un commit aparte.
- Un PR por tarea/funcionalidad. No push directo a `main`.

### Merge a main (IMPORTANTE)

- **Nunca** hacer merge a `main` sin autorización explícita del usuario.
- Al terminar el trabajo en una rama (fix, feature, etc.) y haber pasado las
  pruebas, presentarlo al usuario y esperar su visto bueno.
- Solo cuando el usuario confirme que el trabajo está terminado y probado, se
  crea el PR y se hace el merge.
- Flujo normal: trabajo en rama → pint aislado → `php artisan test` →
  `npm run build` → push → PR con `gh` → merge con
  `gh pr merge --merge --delete-branch`.

## 6. Flujo de trabajo por fases (agentes)

- Se ejecuta **una fase/bloque del `plan_desarrollo.md` a la vez**.
- Mientras haya un objetivo (goal) activo, el agente avanza **sin auditoría por
  bloque**: al cerrar cada bloque ejecuta pint + tests + build, commitea y sigue
  con el siguiente sin detenerse.
- La revisión del usuario se hace **al final del goal** (o cuando él la pida
  explícitamente). Si pide revisar un bloque, se frena en ese punto.
- Al cerrar cada bloque: 1) pint + tests + build, 2) commit atómico con
  Conventional Commits, 3) anotar pendientes/deuda en el reporte del goal.
- No ampliar alcance: si aparece trabajo fuera de la fase, anotarlo y proponerlo.
- Si el plan cambia (p. ej. rediseño del POS), documentar la decisión en este
  archivo o en el PR antes de implementar.

## 7. Estado del proyecto

- Fases 1 y 2 del plan implementadas en su mayoría; el núcleo operativo
  (Fase 3: comandas, cobro, impresión) es el siguiente bloque de trabajo.
- El POS se inspira en `CasitaDeRomila` (layout carrito + catálogo), adaptado a
  `DESIGN.md` y al flujo de comandas propio.
