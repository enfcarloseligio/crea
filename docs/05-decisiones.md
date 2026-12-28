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

## ADR-007 — Historia de Git por versión

**Decisión:** el 2026-12-28 se reorganizó la historia en un commit y una etiqueta por versión.
También se renumeró: una función nueva sube el segundo número y una corrección, el tercero.
**Razón:** los mensajes no indicaban qué cambió, y todas las versiones eran `0.0.x` aunque casi todas agregaban funciones.
**Consecuencias:** los identificadores de los commits anteriores ya no existen; quien tenga una copia debe volver a clonar. En el código de cada versión solo cambió su número; la equivalencia está en el [CHANGELOG](../CHANGELOG.md).
