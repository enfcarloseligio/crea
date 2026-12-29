# 🧪 Plan de pruebas

> [!NOTE]
> Casilla marcada = comprobado hasta la 0.31.0, con WordPress 7.2 y PHP 8.4 en un sitio de prueba. Desde la 0.30.0, también en MariaDB 11.4.

## 🧱 Constructor

- [x] Se crea una base y aparece en «Mis Bases».
- [x] Se crea una variable y su columna en la tabla.
- [ ] Con registros guardados, el tipo y el identificador de la variable quedan bloqueados.
- [x] Con registros guardados, el modo de codificación no cambia y se puede seguir capturando.
- [x] El shortcode que copia el panel funciona.
- [x] Una instalación con las tablas de las primeras versiones se actualiza sola.
- [ ] Arrastrar cambia el orden y se conserva al recargar.
- [ ] Borrar una base o variable exige escribir `ELIMINAR`.
- [ ] Cada cambio aparece en la auditoría con el valor anterior y el nuevo.

## 📝 Captura y corrección

- [x] Un Colaborador guarda un registro.
- [x] Las comillas y los apóstrofos se guardan sin diagonales.
- [x] El cuadro de edición abre con los datos del registro.
- [x] El servidor rechaza cada tipo de dato inválido, aunque se salte el navegador, y conserva lo escrito.
- [x] Los vacíos se guardan como `NULL`, no como cero.
- [x] El historial muestra el valor anterior y el nuevo; sin cambios no se anota nada.
- [x] Si falla el historial, el registro no cambia.
- [x] Dos personas con el mismo registro abierto no se pisan.
- [x] Una opción retirada del catálogo se conserva si no se toca.
- [x] Corregir un registro que no existe muestra un aviso.
- [x] La relación conserva su valor al corregir, aunque ya no esté en el catálogo.
- [x] Si cambia el nombre en la base maestra, los registros ligados muestran el nuevo.
- [x] No se puede borrar una base ni una variable de la que depende otra.
- [x] Los códigos de las opciones coinciden con el catálogo.
- [ ] El editor HTML conserva negritas, colores, listas y tablas.

## 🔄 Importación

- [x] Un archivo real de 2,611 renglones y 28 columnas entra completo; cada celda coincide con el archivo o está explicada en una nota.
- [x] Revisar no guarda nada, y repetir con folio no duplica.
- [x] Deshacer conserva los registros corregidos y se bloquea si hay registros ligados.
- [x] Solo un administrador puede importar.
- [ ] Un archivo de más de 50,000 renglones.

## 📊 Tabla

- [x] Con 60 registros hay tres páginas y los botones cambian de página.
- [x] Búsqueda, orden y filtros: 41 comprobaciones contra un cálculo aparte.
- [x] Con 100,000 registros, cada consulta tarda menos de medio segundo.
- [ ] Elección de columnas.
- [ ] Zona horaria y pantalla completa.
- [x] Descarga en CSV, Excel, JSON y PDF con los filtros aplicados.
- [x] El CSV trae la fecha y el capturista como se ven en pantalla.
- [x] Pasar del límite de un formato muestra el aviso.

## 📊 Tableros

- [x] Cada cálculo coincide con uno hecho aparte: conteo, porcentaje, suma, promedio y mediana, con casillas, relaciones y registros sin dato.
- [x] Los filtros mueven todas las tarjetas; un valor inventado o un intento de inyección no devuelve nada.
- [x] Las fechas de captura se agrupan en la hora del sitio.
- [x] El mapa reconoce las 32 entidades y sus variantes, y avisa de las que no.
- [x] Con la protección, un grupo de tres y uno inexistente se ven igual, y su nombre no llega al navegador.
- [x] Solo lo ven las personas elegidas; la vista previa y el guardado son solo para administradores.
- [x] Guardar desde dos ventanas no pisa los cambios.
- [x] Con 100,000 registros, ocho tarjetas tardan cerca de medio segundo.
- [x] Imagen, CSV, tabla y teclado; 375, 768 y 1366 px.
- [ ] En un sitio completo, con su tema y sus demás plugins.

## 🔐 Seguridad

- [x] Sin sesión o como Suscriptor, los tres shortcodes solo muestran un aviso.
- [x] Un Colaborador captura, pero no consulta ni corrige.
- [x] El nonce de captura no sirve para corregir.
- [x] Con permisos propios, solo entran las personas y roles elegidos; un Editor ajeno a la lista no entra.
- [x] Los permisos de una base no afectan a otra, y sin permiso de descarga no aparecen los botones.
- [x] Código escrito en un campo de texto o en el editor HTML no se ejecuta al abrir el registro.
- [x] Los `iframe` de dominios no autorizados se eliminan.
- [x] Una celda que empieza con `=` se descarga como texto en el CSV.
- [x] Un Suscriptor no puede usar las acciones del panel.
- [x] Borrar una base con el identificador de otra solo borra la indicada.
- [x] No se aceptan identificadores reservados ni repetidos.
- [x] Exportar la auditoría sin nonce se rechaza.
- [x] Las consultas y descargas sin sesión, sin permiso o con columnas no permitidas se rechazan.

## 📱 Pantallas

- [ ] 375, 768 y 1440 px, y los bordes 767/768 y 1023/1024.

## 📦 Antes de publicar

- [ ] El número coincide en la cabecera, `CREA_VERSION`, el README y el CHANGELOG.
- [ ] `build.ps1` genera el ZIP y se instala en un sitio de pruebas.
- [ ] Commit con el número al final y etiqueta anotada.
