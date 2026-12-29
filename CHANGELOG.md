# Changelog

Los cambios notables de este proyecto se documentan en este archivo.

El formato se basa en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y el número de versión en el [Versionado Semántico](https://semver.org/lang/es/). Las versiones anteriores a la 0.26.0 se documentaron y renumeraron el 2026-12-28: la 0.25.0 se instalaba como 0.0.86. La equivalencia completa está al final.

## [Sin publicar]

## [0.31.0] - 2026-12-28

### Añadido
- **Constructor de tableros**, en **CREA Builder → Tableros**: indicadores, barras, línea de tiempo, mapa por entidad y tabla cruzada, con vista previa. Se muestran con `[crea_tablero_ID]`.
- Cada tablero nuevo empieza con una propuesta según las variables de la base.
- Conteo, porcentaje, suma, promedio y mediana, calculados en el servidor y guardados en caché hasta que cambia un registro.
- Filtros de año, mes y hasta seis variables que mueven todas las tarjetas.
- **Protección de cifras pequeñas**, activada de fábrica en 5: oculta los grupos pequeños y redondea los conteos.
- Permiso propio por tablero: se pueden compartir resultados sin dar acceso a los registros.
- Cada gráfica se puede leer como tabla, recorrer con el teclado y descargar como imagen o CSV.
- D3 7.9.0 y el mapa de entidades (INEGI, Marco Geoestadístico 2025, simplificado) vienen incluidos en el plugin.
- Filtro `crea_puede_ver_tablero` y tres acciones nuevas en la auditoría.

## [0.30.0] - 2026-12-28

### Añadido
- **Motor de consultas en el servidor** (`CREA_Consultas`): la búsqueda, los filtros, el orden, las páginas y los conteos los hace la base de datos, y al navegador solo llega la página que se ve.
- **Índices** en la fecha de captura, las relaciones y las variables con filtro. Se ponen y se quitan solos al cambiar las variables.
- Los valores de los filtros se guardan en caché hasta que cambia un registro.
- La búsqueda encuentra fechas escritas como `dd/mm/aaaa`.
- Aviso de avance en las descargas.

### Cambiado
- **La tabla abre rápido con bases grandes:** con 100,000 registros, la página pesa unos 300 KB y cada consulta tarda menos de medio segundo en MariaDB. Antes se enviaban todos los registros: 16 MB con 2,611.
- Las descargas llegan por partes, con los mismos filtros. Los límites son 200,000 registros en CSV y JSON, 50,000 en Excel y 5,000 en PDF; antes eran 5,000 en todos.
- Se muestran 25, 50, 100 o 250 registros por página. Desaparece «Todos».
- Los filtros buscan el valor completo; las casillas ofrecen cada opción por separado.
- Las relaciones se ordenan por el texto que se ve, y los capturistas, por su nombre.

### Seguridad
- El motivo de «por revisar», el lote y los datos internos de un registro ya no llegan a quien solo consulta.

## [0.29.0] - 2026-12-28

### Añadido
- **Importar CSV y Excel**, en la pestaña **Importar y exportar**: propone a qué variable va cada columna, revisa sin guardar, muestra los errores por renglón y permite deshacer la importación completa.
- Los renglones con errores se pueden importar marcados **«por revisar»**: el dato dudoso queda vacío y su valor original, en una nota. Al corregir el registro, la marca se quita.
- Reconoce fechas `dd/mm/aaaa`, horas de 12 horas, números con miles, opciones sin acentos o con otras mayúsculas, y registros maestros por su nombre o su clave.
- Folio opcional para no duplicar al repetir una importación.
- **Descarga de la base completa y del diccionario de datos** en CSV, desde el servidor.
- Botón de permisos en «Mis Bases».

### Cambiado
- La librería de Excel viene incluida en el plugin (SheetJS 0.20.3); antes se cargaba de un CDN y sin versión fija.
- Los textos conservan los signos `<` y `>`: se perdía el correo en «Nombre <correo@sitio.mx>».

## [0.28.0] - 2026-12-28

### Añadido
- **Permisos por base**, en la pestaña **Permisos**: quién captura, consulta, corrige y descarga, por persona o por rol. Una base sin permisos propios sigue usando los generales. Cada cambio queda en la auditoría.
- **Relaciones por clave:** el registro queda ligado al de la base maestra; si allá se corrige el nombre, se actualiza en todas partes.
- Variable que distingue registros con el mismo nombre: «Escuela de Enfermería · 09PSU0001X».
- Sugerencias con las variables de la base maestra al definir una relación.
- Filtro `crea_puede`.

### Cambiado
- No se puede borrar una base o variable, ni cambiar su identificador, mientras otra base dependa de ella.
- Las relaciones que ya tenían registros conservan su copia de texto; las nuevas y las que no tienen registros usan la clave.
- El filtro `crea_opciones_relacion` recibe las opciones como valor guardado => texto visible.
- El campo «Formato de salida» de las relaciones, que no tenía efecto, se retiró.

## [0.27.0] - 2026-12-28

### Añadido
- **Validación en el servidor:** obligatorios, opciones del catálogo y de las relaciones, longitudes, dígitos, decimales, fechas y horas. Si algo falla no se guarda nada, se señala cada campo y se conserva lo escrito.
- **Historial de cada registro:** quién lo corrigió, cuándo, qué decía antes y qué dice ahora. Se abre con el botón **Historial** y solo lo ve quien puede corregir.
- Aviso si otra persona guardó el registro mientras estaba abierto, para no pisar sus cambios.
- Límite de caracteres visible en los textos largos.

### Cambiado
- Los datos vacíos se guardan como `NULL`; antes, en número, fecha u hora podían quedar en cero.
- Los códigos de las casillas se guardan como texto, porque varios no cabían en una columna numérica. Las bases existentes se ajustan solas.
- Corregir sin modificar nada no altera la fecha ni el historial.
- Un valor que hoy no cumple la regla se conserva mientras no se modifique.
- Borrar una base elimina también el historial de sus registros.

### Corregido
- El botón «Guardar Cambios» no se veía en la ventana de corrección.

## [0.26.2] - 2026-12-28

### Corregido
- El cuadro de shortcodes copiaba el número de la base con un cero (`crea_table_ar_01`), que no funciona.
- Las descargas incluían la fecha como número interno y el capturista como su identificador.
- La fecha de captura aparecía vacía en sitios con la zona horaria como desfase (`UTC-6`).
- Con registros guardados ya no se puede cambiar el modo de codificación, que impedía capturar.
- Se aceptan variables con nombres propios de SQL, como `order`, y opciones con el valor `0`.
- Los textos con comillas del panel se guardaban con diagonales.
- «Mis Bases» interpretaba las fechas en la zona equivocada y mostraba siempre 0 KB.
- Al editar una variable quedaban ajustes de la que se abrió antes.
- El editor HTML ya no borra frases que parecen código, como `conexion="..."`.

### Cambiado
- Si la base de datos rechaza un cambio de estructura, se avisa y no se guarda nada.
- Las tablas maestras tienen una sola definición y se revisan una vez por versión, no en cada página del panel.
- Límites de tamaño según MySQL y MariaDB para bases y variables.
- «Auditoría de Registros» se marca como próxima, porque todavía no guarda historial.
- El ordenamiento de variables solo afecta a su base, y las pestañas del panel siguen una lista fija.
- Empaquetador más completo, con `empaquetar.bat` para usarlo con doble clic.

## [0.26.1] - 2026-12-28

### Corregido
- Al corregir un registro, las variables de relación aparecían vacías y se perdía su valor al guardar.
- La tabla no mostraba los botones de página y marcaba un error en bases sin registros.
- No se podían editar las variables de texto corto y largo.

### Seguridad
- Borrar una base o una variable usa siempre los datos guardados, no los del formulario: ya no puede afectar a otra base.
- El editor HTML descarta clases e identificadores, que permitían imitar cuadros del plugin.
- Los videos incrustados se muestran aislados. Ya no se aceptan `iframe` del propio sitio.
- Las relaciones solo consultan bases y variables registradas, y el panel avisa quién verá sus valores.
- La auditoría exige un nonce para exportar y para guardar la zona horaria.
- El detalle de una variable se muestra siempre como texto en el panel.
- El encabezado de los CSV también neutraliza las fórmulas.

### Añadido
- Validación del identificador de las variables: formato, nombres reservados y repetidos.
- Filtro `crea_opciones_relacion`.
- Documentación completa en `docs/`, README nuevo, este historial y `build.ps1`, que genera el ZIP instalable.

## [0.26.0] - 2026-12-28

> [!IMPORTANT]
> Los shortcodes piden una cuenta con permiso: Colaborador para capturar y Editor para consultar y corregir.

### Seguridad
- Permiso por acción al mostrar cada módulo y al guardar, con nonce distinto para capturar y para corregir.
- Los datos capturados se muestran siempre como texto; el HTML del editor se limpia también al mostrarse.
- Solo se aceptan `iframe` de YouTube, Vimeo y del propio sitio.
- Las acciones del panel comprueban el permiso de administrador.
- Los CSV neutralizan el texto que una hoja de cálculo ejecutaría como fórmula.
- La tabla ya no muestra el nombre de acceso de los capturistas ni los errores de la base de datos.

### Añadido
- Filtros `crea_capacidad_requerida` y `crea_dominios_incrustados`.

### Corregido
- Las comillas y los apóstrofos se guardaban con diagonales.
- Corregir un registro inexistente se daba por bueno.

## [0.25.0] - 2026-09-28

### Añadido
- Limpieza del HTML que conserva los estilos y cuadros de edición y detalle rediseñados.

## [0.24.0] - 2026-05-08

### Añadido
- Ficha con el detalle de cada registro y vista del diseño HTML.

## [0.23.2] - 2026-05-08

### Cambiado
- Formulario de captura, con la validación y los editores por bloques.

## [0.23.1] - 2026-05-08

### Corregido
- Columna de acciones fija y desplazamiento del cuadro de edición.

## [0.23.0] - 2026-05-06

### Añadido
- Formulario de captura rediseñado con editor HTML.

## [0.22.0] - 2026-05-06

### Añadido
- Pantalla completa y exportación a CSV, JSON, XLSX y PDF.

## [0.21.0] - 2026-04-30

### Añadido
- Filtros avanzados, elección de columnas, formato de hora y formato de salida de las relaciones.

## [0.20.0] - 2026-04-30

### Añadido
- Corrección de registros desde la tabla.

## [0.19.0] - 2026-04-29

### Añadido
- Colores de la tabla pública con vista previa.

## [0.18.0] - 2026-04-29

### Añadido
- Tabla de consulta con búsqueda, orden, paginación y zona horaria.

## [0.17.0] - 2026-04-27

### Añadido
- Guardado de registros con los códigos de sus opciones y números de alta precisión.

## [0.16.0] - 2026-04-15

### Añadido
- Shortcodes por perfil y formulario de captura.

## [0.15.0] - 2026-04-15

### Añadido
- Detalle de cada ajuste en la auditoría de variables.

## [0.14.0] - 2026-04-15

### Añadido
- Orden de las variables arrastrando.

## [0.13.0] - 2026-04-15

### Añadido
- Edición completa de las variables.

## [0.12.0] - 2026-04-10

### Añadido
- Borrado de variables y su registro en la auditoría.

## [0.11.0] - 2026-04-10

### Añadido
- Guardado de variables y creación de su columna en la tabla de la base.

## [0.10.0] - 2026-04-08

### Añadido
- Diccionario de datos con los ajustes de cada tipo de variable.

## [0.9.0] - 2026-04-08

### Añadido
- Filtros, paginación y exportación a CSV y JSON de la auditoría.

## [0.8.0] - 2026-04-08

### Añadido
- Auditoría de bases eliminadas y de registros anteriores, y selectores con buscador.

## [0.7.0] - 2026-04-08

### Añadido
- Fechas en UTC y zona horaria por usuario en la auditoría.

## [0.6.0] - 2026-04-08

### Añadido
- Pestaña de auditoría con el valor anterior y el nuevo de cada cambio.

## [0.5.0] - 2026-04-08

### Añadido
- Configuración por pestañas, colores del panel con vista previa y perfiles de los shortcodes.

## [0.4.0] - 2026-04-06

### Añadido
- Registro de auditoría de las bases y ordenamiento de la tabla por columnas.

## [0.3.0] - 2026-04-06

### Añadido
- Alta, edición y borrado de bases, pestañas del constructor y cuadro de shortcodes.

## [0.2.0] - 2026-04-06

### Añadido
- Hoja de estilos y scripts propios del panel.

## [0.1.0] - 2026-04-06

### Añadido
- Menú de administración y tablas maestras de bases y campos.

## Equivalencia con la numeración original

| Original | Actual |
|---|---|
| 0.0.86 | 0.25.0 |
| 0.0.85 | 0.24.0 |
| 0.0.84 | 0.23.2 |
| 0.0.83 | 0.23.1 |
| 0.0.82 | 0.23.0 |
| 0.0.78 | 0.22.0 |
| 0.0.76 | 0.21.0 |
| 0.0.70 | 0.20.0 |
| 0.0.69 | 0.19.0 |
| 0.0.66 | 0.18.0 |
| 0.0.61 | 0.17.0 |
| 0.0.56 | 0.16.0 |
| 0.0.55 | 0.15.0 |
| 0.0.54 | 0.14.0 |
| 0.0.51 | 0.13.0 |
| 0.0.50 | 0.12.0 |
| 0.0.46 | 0.11.0 |
| 0.0.42 | 0.10.0 |
| 0.0.40 | 0.9.0 |
| 0.0.37 | 0.8.0 |
| 0.0.36 | 0.7.0 |
| 0.0.35 | 0.6.0 |
| 0.0.31 | 0.5.0 |
| 0.0.20 | 0.4.0 |
| 0.0.17 | 0.3.0 |
| 0.0.7 | 0.2.0 |
| 0.0.5 | 0.1.0 |
