# 📋 Tareas

**Leyenda:** ⏳ en curso · 🔜 pendiente · Esfuerzo: `S` pequeño · `M` medio · `L` grande

## 🗺️ Ruta

| Versión | Tema | Estado |
|---|---|---|
| 0.1 a 0.27 | Constructor, captura validada, consulta, permisos e historial | ✅ |
| 0.28 | Permisos por base y relaciones por clave | 🔜 |
| 0.29 | Importar y exportar | 🔜 |
| 0.30 | Motor de consultas en el servidor | 🔜 |
| 0.31 | Constructor de tableros | 🔜 |
| Después | Etapa 2: bases grandes, diseño y desinstalación | 🔜 |
| 1.0 | Primera versión para uso real | 🔜 |

## Antes de seguir

- [ ] **T-000** Probar la 0.27.0 en un sitio completo: filtros, descargas y editor HTML `S`

## Etapa 1 — Datos confiables

Cada función terminada sube el segundo número: 0.28.0, 0.29.0…

- [ ] **T-003** Pantalla de permisos por rol y por base `M`
- [ ] **T-014** Relaciones por clave: guardar el identificador del registro y no una copia del texto `M`
- [ ] **T-015** Importar CSV y Excel: emparejar columnas, vista previa con errores por fila, lotes y deshacer `L`
- [ ] **T-004** Incluir las librerías en el plugin o fijar versión e integridad `M`
- [ ] **T-013** Probar en MySQL o MariaDB la creación de tablas y los cambios de estructura, y avisar si falla la columna del código `S`

## Etapa 2 — Uso cotidiano

- [ ] **T-005** Desinstalación que pregunte si se borran los datos `S`
- [ ] **T-006** Paginar, filtrar y exportar desde el servidor `L`
- [ ] **T-007** Permitir varias tablas en una misma página `M`
- [ ] **T-008** Pasar los cortes de pantalla a 768 y 1024 px `S`
- [ ] **T-009** Aplicar el formato de salida de las relaciones, que hoy se guarda pero no se usa `S`
- [ ] **T-016** Constructor de tableros: indicadores, gráficas, mapa y tabla cruzada con filtros comunes `L`
- [ ] **T-010** Módulo completo `crea_table_a_ID` `L`
- [ ] **T-011** Tablero inicial y ajustes generales `M`
- [ ] **T-012** Borrar los archivos vacíos que no se vayan a usar `S`

## Ideas

- API REST, GeoJSON y coordenadas.
- Exportar el diccionario de datos.
