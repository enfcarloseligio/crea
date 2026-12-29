# 🏗️ Arquitectura

## 🔭 Resumen

Plugin clásico de WordPress en PHP, sin compilación ni dependencias instaladas. El panel administra la estructura; los shortcodes capturan y muestran los registros. Cada base tiene **su propia tabla**.

## 🛠️ Tecnologías

| Capa | Tecnología |
|---|---|
| Servidor | PHP 7.4 o posterior y WordPress |
| Datos | MySQL o MariaDB, con `$wpdb` y `dbDelta` |
| Panel | jQuery, jQuery UI Sortable, selector de color de WordPress, Select2 |
| Tabla y formulario | JavaScript sin framework, Select2, Jodit y jsPDF desde CDN; SheetJS incluida en el plugin |
| Tableros | JavaScript sin framework y D3, incluida en el plugin |

## 📁 Estructura

```text
crea/                      ← repositorio
├── build.ps1              ← genera el ZIP instalable
├── empaquetar.bat         ← lo mismo, con doble clic
├── builds/                ← los ZIP; no se suben
├── docs/
└── crea/                  ← plugin
    ├── crea.php           ← cabecera, constantes, activación y arranque
    ├── admin/
    │   ├── class-crea-admin.php       ← menú, acciones del panel, AJAX y auditoría
    │   ├── class-crea-tableros-admin.php ← lista y editor de tableros
    │   ├── assets/                    ← CSS y JavaScript del panel
    │   └── partials/
    │       ├── builder-tabs/          ← Mis Bases, Variables, Permisos, Importar y Auditoría
    │       └── settings-tabs/         ← General, Apariencia y Permisos
    ├── assets/                    ← tableros en la página, D3, SheetJS y mapa de entidades
    └── includes/
        ├── class-crea.php             ← carga el panel
        ├── class-crea-importador.php  ← importación por lotes y exportación
        ├── class-crea-permisos.php    ← quién puede hacer qué en cada base
        ├── class-crea-relaciones.php  ← ligas entre bases
        ├── class-crea-registros.php   ← validación, guardado e historial
        ├── class-crea-consultas.php   ← búsqueda, filtros, páginas, caché e índices
        ├── class-crea-tableros.php    ← tableros: configuración, permisos, caché y shortcode
        ├── class-crea-calculos.php    ← agrupa y calcula las tarjetas
        ├── class-crea-db.php          ← tablas maestras y comprobaciones de estructura
        └── shortcodes/
            ├── class-crea-shortcodes.php   ← permisos, guardado y limpieza de HTML
            └── views/                      ← formulario, tabla, sus renglones y tabla con edición
```

> [!NOTE]
> Estos archivos existen **vacíos**, reservados desde el inicio: `uninstall.php`, `api/class-crea-api.php`, `public/`, `includes/class-crea-{loader,i18n,schema}.php`, `admin/partials/crea-dashboard.php` y `admin/partials/tables/class-crea-list.php`. La pestaña General de Configuración solo muestra un texto.

## 🗄️ Datos

`{p}` es el prefijo de las tablas de WordPress.

| Tabla | Contenido |
|---|---|
| `{p}crea_forms` | Una fila por base: nombre, identificador, año, fecha de corte, fuente, comentarios y permisos (JSON; vacío = generales) |
| `{p}crea_fields` | Una fila por variable: nombre, identificador, tipo, obligatoria, ajustes (JSON) y orden |
| `{p}crea_audit_log` | Cambios de estructura, con una copia del usuario y del valor anterior y nuevo |
| `{p}crea_historial` | Cambios de los registros: valor anterior y nuevo, usuario y fecha |
| `{p}crea_lotes` | Importaciones: archivo, quién, cuándo y cuántos registros |
| `{p}crea_tableros` | Un tablero por fila: base, nombre, tarjetas y filtros (JSON) y permisos |
| `{p}crea_data_<base>` | Los registros de esa base: `id`, fechas y usuarios de creación y edición, y una columna por variable |

```mermaid
erDiagram
  crea_forms ||--o{ crea_fields : "define"
  crea_forms ||--|| crea_data_base : "genera"
  crea_forms ||--o{ crea_audit_log : "registra"
```

También usa las opciones `crea_admin_colors`, `crea_front_colors` y `crea_esquema` (versión que revisó las tablas), y el dato de usuario `crea_audit_timezone`.

## 🔄 Flujos clave

**Crear una variable:** formulario del panel → permiso y nonce → fila en `crea_fields` → columna en la tabla de la base → auditoría. Si las opciones se codifican, se agrega una segunda columna `id_<variable>`.

**Guardar un registro:** envío del formulario → `process_form_submission()` revisa nonce, permiso, existencia y versión → `CREA_Registros::preparar()` valida → `guardar()` escribe el registro y su historial en una misma transacción → regresa con un aviso. Con errores no redirige: responde 422 y muestra otra vez lo escrito.

**Consultar:** el shortcode revisa el permiso y la página pide cada parte por AJAX; `CREA_Consultas` busca, filtra, ordena y cuenta en la base de datos.

**Ver un tablero:** la página pide los datos con sus filtros → `ajax_datos()` revisa nonce y permiso → `CREA_Calculos` agrupa en la base de datos → el navegador dibuja los resultados. No viaja ningún registro.

## 📏 Reglas de arquitectura

1. Todo permiso se comprueba en el servidor, en el shortcode **y** al guardar.
2. Los nombres de tablas y columnas salen de identificadores ya limpios, nunca de lo que envía el visitante.
3. Las fechas se guardan en UTC y se convierten al mostrarlas.
4. Todo cambio de estructura deja registro en la auditoría.
5. Todo cambio en los registros llama a `CREA_Consultas::invalidar()`: de ahí dependen los filtros y los tableros.
6. Todo registro se valida y se guarda con `CREA_Registros`, venga del formulario o de otra vía.
