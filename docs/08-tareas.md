# 📋 Tareas

**Leyenda:** ⏳ en curso · 🔜 pendiente · Esfuerzo: `S` pequeño · `M` medio · `L` grande

## 🗺️ Ruta

| Versión | Tema | Estado |
|---|---|---|
| 0.1 a 0.26 | Constructor, captura, consulta y permisos | ✅ |
| 0.27 en adelante | Etapa 1: validación en el servidor, historial de registros y pantalla de permisos | 🔜 |
| Después | Etapa 2: bases grandes, diseño y desinstalación | 🔜 |
| 1.0 | Primera versión para uso real | 🔜 |

## Antes de seguir

- [ ] **T-000** Probar la 0.26.1 en un sitio completo: filtros, descargas y editor HTML `S`

## Etapa 1 — Datos confiables

Cada función terminada sube el segundo número: 0.27.0, 0.28.0…

- [ ] **T-001** Validar en el servidor obligatorios, opciones, límites, fechas y números; guardar vacíos como `NULL` y los códigos de varias casillas como texto `M`
- [ ] **T-002** Guardar el historial de cada registro cuando la base lo tenga activado `M`
- [ ] **T-003** Pantalla de permisos por rol y por base `M`
- [ ] **T-004** Incluir las librerías en el plugin o fijar versión e integridad `M`
- [ ] **T-013** Una sola definición de las tablas maestras, probada en MySQL, y comprobar cada cambio de estructura antes de darlo por hecho `M`

## Etapa 2 — Uso cotidiano

- [ ] **T-005** Desinstalación que pregunte si se borran los datos `S`
- [ ] **T-006** Paginar, filtrar y exportar desde el servidor `L`
- [ ] **T-007** Permitir varias tablas en una misma página `M`
- [ ] **T-008** Pasar los cortes de pantalla a 768 y 1024 px `S`
- [ ] **T-009** Aplicar el formato de salida de las relaciones, que hoy se guarda pero no se usa `S`
- [ ] **T-010** Módulo completo `crea_table_a_ID` `L`
- [ ] **T-011** Tablero inicial y ajustes generales `M`
- [ ] **T-012** Borrar los archivos vacíos que no se vayan a usar `S`

## Ideas

- API REST, GeoJSON y coordenadas.
- Importar registros desde CSV o Excel.
- Exportar el diccionario de datos.
