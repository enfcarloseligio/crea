<div align="center">

# 🗃️ CREA

**Constructor Relacional de Entornos Analíticos: diseña tus bases de datos en WordPress, captura registros y consúltalos sin escribir SQL.**

![Versión](https://img.shields.io/badge/versi%C3%B3n-0.31.0-0A66C2)
![Estado](https://img.shields.io/badge/estado-en%20desarrollo-F59E0B)
![Licencia](https://img.shields.io/badge/licencia-GPL--2.0--or--later-06B6D4)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4)

[✨ Características](#-características) · [📥 Instalación](#-instalación) · [🚀 Primera base](#-primera-base) · [🔐 Permisos](#-quién-puede-hacer-qué) · [🔧 Desarrollo](#-desarrollo) · [📚 Documentación](#-documentación)

</div>

> [!IMPORTANT]
> CREA está **en desarrollo** (`0.x`). Todavía no se recomienda para datos personales o de salud: antes, revisa los [riesgos conocidos](docs/06-seguridad.md#️-riesgos-conocidos).

## 🎯 ¿Qué es?

Un plugin de WordPress que nació para la salud digital y la enfermería informática. Defines una **base** y sus **variables** desde el panel; CREA construye la tabla en la base de datos y te da shortcodes para capturar, consultar y corregir los registros.

```mermaid
flowchart LR
  A["Administrador<br/>define la base"] --> D[("Tabla propia<br/>en WordPress")]
  C["Capturista<br/>llena el formulario"] --> D
  D --> T["Analista<br/>consulta y descarga"]
  E["Editor<br/>corrige registros"] --> D
```

## ✨ Características

- 🔹 **11 tipos de variable:** texto corto, texto largo, editor HTML, número discreto y continuo, fecha, hora, menú, opción única, casillas y relación con otra base.
- 🔹 **Códigos para el análisis:** las opciones se guardan con su texto y, si quieres, con un código numérico automático o asignado por ti.
- 🔹 **Tabla de consulta:** búsqueda, orden, paginación, elección de columnas, filtros, zona horaria y pantalla completa.
- 🔹 **Descargas** en CSV, Excel, JSON y PDF, con los filtros aplicados.
- 🔹 **Datos confiables:** el servidor revisa cada valor y cada registro guarda su historial.
- 🔹 **Importar Excel y CSV:** con revisión previa, errores por renglón y opción de deshacer.
- 🔹 **Bases conectadas:** un registro se liga con otro de una base maestra y muestra siempre su dato actual.
- 🔹 **Tableros:** cifras, gráficas, mapa por entidad y tablas cruzadas, sin programar y sin mostrar los registros.
- 🔹 **Auditoría de la estructura:** quién creó, editó o borró cada base y variable, con el valor anterior y el nuevo.
- 🔹 **Colores** del panel y de la tabla pública con vista previa.

## 📥 Instalación

**Paso 1 — Genera el paquete** (ver [Desarrollo](#-desarrollo)). Queda en `builds/crea-0.31.0.zip`.

**Paso 2 — Súbelo** en **Plugins → Añadir nuevo → Subir plugin** y actívalo.

**Paso 3 — Comprueba** que aparezca **CREA Builder** en el menú lateral.

Para actualizar, sube el ZIP nuevo y elige **Reemplazar el actual**. Detalle en [Instalación](docs/10-instalacion.md).

## 🚀 Primera base

**Paso 1 — Crea la base** en **CREA Builder → Mis Bases**.

**Paso 2 — Agrega sus variables** en la pestaña **Variables (Columnas)**.

**Paso 3 — Copia sus shortcodes** y pega cada uno en una página distinta:

| Shortcode | Para qué |
|---|---|
| `[crea_table_ar_ID]` | Capturar registros |
| `[crea_table_vr_ID]` | Consultar y descargar |
| `[crea_table_er_ID]` | Consultar y corregir |

Para ver resultados, crea un [tablero](docs/14-tableros.md) y usa `[crea_tablero_ID]`.

## 🔐 Quién puede hacer qué

| Acción | Desde el rol |
|---|---|
| Diseñar bases y variables, ver la auditoría | Administrador |
| Consultar y corregir registros | Editor |
| Capturar registros | Colaborador |

Son los permisos generales: cada base puede tener los suyos, por persona o por rol. Sin una cuenta autorizada, el shortcode solo muestra un aviso: [Shortcodes y permisos](docs/11-shortcodes-y-permisos.md).

## 🔧 Desarrollo

> [!IMPORTANT]
> El plugin vive en la carpeta anidada `crea/`, dentro del repositorio del mismo nombre.

**Paso 1 — Clona el repositorio:**

```powershell
git clone https://github.com/enfcarloseligio/crea.git
```

**Paso 2 — Entra a la carpeta:**

```powershell
cd crea
```

**Paso 3 — Genera el paquete instalable.** Haz doble clic en `empaquetar.bat`, o ejecuta:

```powershell
powershell -ExecutionPolicy Bypass -File .\build.ps1
```

Al terminar muestra la ruta del ZIP y cuántos archivos contiene. Si ya existe uno de esa versión, crea otro con `(1)` y no lo reemplaza. Se detiene si el número de la cabecera y el de `CREA_VERSION` no coinciden.

## 🧭 Hoja de ruta

| Versión | Tema | Estado |
|---|---|---|
| 0.1 a 0.29 | Constructor, captura validada, consulta, historial, permisos, relaciones e importación | ✅ |
| 0.30 y 0.31 | Consultas en el servidor y constructor de tableros | ✅ |
| 1.0 | Primera versión para uso real | 🔜 |

El plan completo está en [Tareas](docs/08-tareas.md) y los cambios de cada versión en el [CHANGELOG](CHANGELOG.md).

## 📚 Documentación

Empieza por el [índice de la documentación](docs/00-leeme.md).

## 👤 Autor

**Juan Carlos De La Cruz Eligio** · [@enfcarloseligio](https://github.com/enfcarloseligio)

Licencia [GPL-2.0-or-later](LICENSE).
