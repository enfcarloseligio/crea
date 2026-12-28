# 📋 Tareas

**Leyenda:** ⏳ en curso · 🔜 pendiente · Esfuerzo: `S` pequeño · `M` medio · `L` grande

## 🗺️ Ruta

| Versión | Tema | Estado |
|---|---|---|
| 0.1 a 0.28 | Constructor, captura validada, consulta, historial, permisos por base y relaciones | ✅ |
| 0.29 | Importar y exportar | 🔜 |
| 0.30 | Motor de consultas en el servidor | 🔜 |
| 0.31 | Constructor de tableros | 🔜 |
| Después | Etapa 2: bases grandes, diseño y desinstalación | 🔜 |
| 1.0 | Primera versión para uso real | 🔜 |

## Antes de seguir

- [ ] **T-000** Probar la 0.28.0 en un sitio completo: filtros, descargas y editor HTML `S`

## Etapa 1 — Datos confiables

Cada función terminada sube el segundo número: 0.29.0, 0.30.0…

- [ ] **T-015** Importar CSV y Excel: emparejar columnas, vista previa con errores por fila, lotes y deshacer `L`
- [ ] **T-004** Incluir las librerías en el plugin o fijar versión e integridad `M`
- [ ] **T-013** Probar en MySQL o MariaDB la creación de tablas y los cambios de estructura, y avisar si falla la columna del código `S`

## Etapa 2 — Uso cotidiano

- [ ] **T-017** Convertir a clave las relaciones antiguas que guardan texto `M`
- [ ] **T-018** Registros con varios renglones: capturar un encabezado una vez y agregarle personas `L`
- [ ] **T-005** Desinstalación que pregunte si se borran los datos `S`
- [ ] **T-006** Paginar, filtrar y exportar desde el servidor `L`
- [ ] **T-007** Permitir varias tablas en una misma página `M`
- [ ] **T-008** Pasar los cortes de pantalla a 768 y 1024 px `S`
- [ ] **T-016** Constructor de tableros: indicadores, gráficas, mapa y tabla cruzada con filtros comunes `L`
- [ ] **T-010** Módulo completo `crea_table_a_ID` `L`
- [ ] **T-011** Tablero inicial y ajustes generales `M`
- [ ] **T-012** Borrar los archivos vacíos que no se vayan a usar `S`

## Ideas

- API REST, GeoJSON y coordenadas.
- Exportar el diccionario de datos.
