# 🔄 Importar y exportar

En **CREA Builder → Importar y exportar**. Solo para administradores.

> [!NOTE]
> El archivo se lee en tu navegador y se envía por partes. **No se guarda en el servidor.**

## 📥 Importar

**Paso 1 — Prepara la base.** Crea antes sus variables. La primera fila del archivo debe tener los nombres de las columnas.

**Paso 2 — Elige el archivo** (`.csv`, `.xlsx` o `.xls`) y revisa a qué variable va cada columna.

**Paso 3 — Elige un folio**, si el archivo tiene uno. Los renglones cuyo folio ya está en la base se omiten.

**Paso 4 — Pulsa «Revisar sin guardar»** y lee los errores.

**Paso 5 — Pulsa «Importar».**

### Renglones con errores

| Opción | Qué pasa |
|---|---|
| Sin marcar | No se importan. Puedes descargarlos, corregirlos y repetir |
| **Importar marcados «por revisar»** | El dato con error queda vacío y su valor original se guarda en una nota del registro |

En la tabla de corrección, **Solo por revisar** los filtra. Al guardar la corrección, la marca se quita y queda en el historial.

### Qué reconoce

| Dato | Ejemplos |
|---|---|
| Fecha | `05/11/2026` (día primero), `2026-11-05` |
| Hora | `01:55 PM`, `13:55` |
| Número | `1,234.50`, `$1,234`. `1,5` se marca como error, porque es ambiguo |
| Opciones | `tecnico` se toma como `Técnico` |
| Casillas | Separadas por coma, punto y coma o barra |
| Relación | El nombre o la clave del registro maestro. Si hay dos iguales, queda por revisar |

### Deshacer

Elimina los registros de esa importación. Conserva los que alguien ya corrigió, y no se permite si registros de otras bases ya están ligados a ellos.

## 📤 Exportar

- **Base completa (CSV):** todos los registros, con sus códigos.
- **Diccionario de datos (CSV):** variables, tipos, opciones, códigos y límites.

Los textos que una hoja de cálculo ejecutaría como fórmula llevan un apóstrofo al inicio.
