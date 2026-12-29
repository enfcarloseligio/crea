# ⚖️ Decisiones

## ADR-001 — Una tabla por base

**Decisión:** cada base tiene su propia tabla, con una columna por variable.
**Razón:** los datos quedan con su tipo real y se pueden consultar o exportar sin transformarlos.
**Consecuencias:** cambiar una variable modifica la estructura; por eso su tipo e identificador se bloquean cuando ya hay registros.

## ADR-002 — Códigos en una columna aparte

**Decisión:** las opciones guardan su texto y, si se elige, su código en `id_<variable>`.
**Razón:** el texto sirve para leer y el código para analizar.
**Consecuencias:** esa columna la administra el sistema; no se edita a mano.

## ADR-003 — Fechas en UTC

**Decisión:** se guardan en UTC y se muestran en la zona elegida.
**Razón:** evita horas ambiguas entre equipos y horarios de verano.

## ADR-004 — Auditoría con copia de los datos

**Decisión:** cada evento guarda el nombre del usuario y de la base en ese momento.
**Razón:** el historial se entiende aunque después se borren.

## ADR-005 — Filtros y descargas en el navegador

> Sustituida por la ADR-014 en la 0.30.0.

**Decisión:** la tabla recibe todos los registros y el navegador busca, filtra y exporta.
**Razón:** respuesta inmediata y menos consultas.
**Consecuencias:** no sirve para bases grandes; la descarga se limita a 5,000 registros. Se revisará en la [T-006](08-tareas.md).

## ADR-006 — Acceso solo con cuenta

**Decisión:** capturar exige `edit_posts`; consultar y corregir, `edit_others_posts`. Un filtro permite cambiarlo.
**Razón:** hasta la 0.25.0 los shortcodes no comprobaban quién los abría.
**Consecuencias:** no hay captura anónima, y los suscriptores no ven los módulos salvo que se les autorice.

## ADR-008 — Un valor sin cambios no se vuelve a validar

**Decisión:** al corregir, solo se revisan los datos que la persona modificó; los obligatorios vacíos sí se exigen.
**Razón:** los catálogos y límites cambian, y un registro antiguo quedaría imposible de corregir.
**Consecuencias:** pueden quedar valores que hoy no se aceptarían, hasta que alguien los modifique.

## ADR-009 — El registro y su historial se guardan juntos

**Decisión:** van en la misma transacción: si falla uno, no se guarda ninguno.
**Razón:** un historial con huecos no sirve como evidencia.
**Consecuencias:** requiere tablas InnoDB. La captura se anota sin copiar los valores, para no duplicar datos personales.

## ADR-010 — Permisos por base, con los generales como respaldo

**Decisión:** cada base puede tener permisos propios por persona o rol; sin ellos se exigen las capacidades generales. El administrador siempre tiene acceso.
**Razón:** distintos equipos comparten el sitio y no deben ver los datos de los demás.
**Consecuencias:** en una base con permisos propios, un Editor que no esté en la lista no entra. Si los permisos guardados se dañan, la base se cierra para todos menos los administradores.

## ADR-011 — Las relaciones guardan la clave

**Decisión:** se guarda el identificador del registro maestro y el texto se consulta al mostrarlo. El historial sí guarda el texto de ese momento.
**Razón:** una copia queda desactualizada y no permite cruzar bases.
**Consecuencias:** la base maestra no se puede borrar mientras se use, y su liga no cambia cuando ya hay registros.

## ADR-012 — El navegador lee el archivo que se importa

**Decisión:** el archivo se abre en el navegador y los renglones se envían por partes; el servidor valida cada uno con las mismas reglas del formulario.
**Razón:** así no queda una copia con datos personales en el servidor, y una base grande no agota el tiempo de PHP.
**Consecuencias:** hay que dejar la página abierta. Si se interrumpe, lo guardado aparece como un lote que se puede deshacer.

## ADR-013 — Los errores no impiden importar

**Decisión:** un renglón con errores puede entrar marcado «por revisar», sin el dato dudoso y con su valor en una nota.
**Razón:** los archivos reales traen errores, y corregirlos dentro deja historial.
**Consecuencias:** un registro puede tener vacío un dato obligatorio hasta que alguien lo corrija.

## ADR-014 — Las consultas se hacen en el servidor

**Decisión:** la base de datos busca, filtra, ordena y cuenta; el navegador recibe una página, ya escapada.
**Razón:** enviar todos los registros no servía para bases grandes y mostraba más datos de los necesarios.
**Consecuencias:** cada filtro es una consulta. Los nombres de columna salen de las variables registradas, nunca de la petición. Todo cambio en los registros debe llamar a `CREA_Consultas::invalidar()`. El constructor de tableros usa este motor.

## ADR-015 — Las cifras pequeñas se ocultan y las demás se redondean

**Decisión:** un tablero nuevo oculta las cifras menores de 5, sin distinguirlas de cero, y redondea los conteos a múltiplos de 5. El administrador puede cambiar el mínimo o quitarlo.
**Razón:** solo ocultar no basta: con totales exactos y filtros, lo oculto se obtiene restando.
**Consecuencias:** los totales pueden no coincidir con la suma de sus partes, y el tablero lo explica. No hay sumas de variables numéricas mientras la protección esté activa.

## ADR-016 — Los tableros identifican las variables por su número

**Decisión:** la configuración guarda el identificador numérico de cada variable, no su nombre.
**Razón:** renombrar una variable no debe romper los tableros.
**Consecuencias:** al borrar una variable, la tarjeta avisa que falta; no impide borrarla.

## ADR-007 — Historia de Git por versión

**Decisión:** el 2026-12-28 se reorganizó la historia en un commit y una etiqueta por versión.
También se renumeró: una función nueva sube el segundo número y una corrección, el tercero.
**Razón:** los mensajes no indicaban qué cambió, y todas las versiones eran `0.0.x` aunque casi todas agregaban funciones.
**Consecuencias:** los identificadores de los commits anteriores ya no existen; quien tenga una copia debe volver a clonar. En el código de cada versión solo cambió su número; la equivalencia está en el [CHANGELOG](../CHANGELOG.md).
