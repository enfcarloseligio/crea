# 📋 Tareas

**Leyenda:** ⏳ en curso · 🔜 pendiente · Esfuerzo: `S` pequeño · `M` medio · `L` grande

## 🗺️ Ruta

| Versión | Tema | Estado |
|---|---|---|
| 0.1 a 0.30 | Constructor, captura validada, consulta, historial, permisos, relaciones, importación y motor de consultas | ✅ |
| 0.31 | Constructor de tableros | 🔜 |
| Después | Etapa 2: bases grandes, diseño y desinstalación | 🔜 |
| 1.0 | Primera versión para uso real | 🔜 |

## Antes de seguir

- [ ] **T-000** Probar la 0.30.0 en un sitio completo: filtros, descargas y editor HTML `S`

## Etapa 1 — Datos confiables

Cada función terminada sube el segundo número: 0.31.0, 0.32.0…

- [ ] **T-019** Crear las variables a partir del archivo que se importa `M`
- [ ] **T-021** Anotar en la auditoría quién descarga datos `S`
- [ ] **T-020** Permiso de importación por base, para que no dependa de un administrador `M`
- [ ] **T-004** Incluir las librerías en el plugin o fijar versión e integridad. Select2 necesita jQuery: donde el tema no lo carga, los filtros usan listas simples `M`
- [ ] **T-013** Avisar si falla la columna del código al crear una variable `S`

## Etapa 2 — Uso cotidiano

- [ ] **T-017** Convertir a clave las relaciones antiguas que guardan texto `M`
- [ ] **T-018** Registros con varios renglones: capturar un encabezado una vez y agregarle personas `L`
- [ ] **T-005** Desinstalación que pregunte si se borran los datos `S`
- [ ] **T-007** Permitir varias tablas en una misma página `M`
- [ ] **T-008** Pasar los cortes de pantalla a 768 y 1024 px `S`
- [ ] **T-016** Constructor de tableros: indicadores, gráficas, mapa y tabla cruzada con filtros comunes `L`
- [ ] **T-010** Módulo completo `crea_table_a_ID` `L`
- [ ] **T-011** Tablero inicial y ajustes generales `M`
- [ ] **T-012** Borrar los archivos vacíos que no se vayan a usar `S`

## Ideas

- API REST, GeoJSON y coordenadas.
- Exportar el diccionario de datos.
