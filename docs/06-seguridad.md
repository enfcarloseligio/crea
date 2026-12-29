# 🔐 Seguridad

## 🎯 Principio

Nadie ve ni modifica registros sin una cuenta con permiso, y lo que alguien captura nunca se ejecuta como código en la pantalla de otra persona.

## ✅ Controles actuales

| Control | Dónde |
|---|---|
| Permiso por acción y por base (capturar, consultar, corregir, descargar) | `CREA_Permisos::puede()` |
| Nonce distinto para capturar y para corregir | `process_form_submission()` |
| Panel, auditoría y AJAX solo para administradores | `class-crea-admin.php` |
| Consultas preparadas e identificadores limpios | Todo el plugin |
| HTML con etiquetas, estilos y dominios permitidos | `sanitize_rich_html()` |
| Datos escapados en atributos y en los cuadros | `view-table-rows.php` y `view-table.php` |
| Consultas y descargas con sesión, nonce y permiso; columnas solo de las variables registradas | `peticion_de_consulta()` y `CREA_Consultas` |
| Fórmulas neutralizadas en los CSV | Tabla y auditoría |
| Videos aislados (`sandbox`) y sin clases ni identificadores en el HTML | `limpiar_html()` |
| Borrado de bases y variables a partir de los datos guardados | `class-crea-admin.php` |
| Páginas con registros fuera de la caché | `DONOTCACHEPAGE` |
| Tableros sin registros, con sesión, nonce y permiso; cifras pequeñas protegidas | `CREA_Tableros` y `CREA_Calculos` |
| Validación de cada dato en el servidor | `CREA_Registros::preparar()` |
| Historial visible solo para quien puede corregir | `ajax_historial()` |
| Errores de la base de datos solo en el registro del servidor | `process_form_submission()` |

## ⚠️ Riesgos conocidos

| # | Riesgo | Mitigación prevista |
|:---:|---|---|
| 3 | Quien consulta la tabla ve los datos en su pantalla y puede copiarlos, aunque no tenga permiso de descarga | Dar la consulta solo a quien la necesita; para lo demás, un tablero |
| 4 | Select2, Jodit y jsPDF se cargan de un CDN sin verificar su integridad | [T-004](08-tareas.md) |
| 5 | Desinstalar no borra las tablas: hay que quitarlas a mano | [T-005](08-tareas.md) |
| 6 | Un tablero puede revelar un dato si todos los casos de un grupo lo comparten, o si se agrupa por una variable que identifica | La protección de cifras pequeñas reduce el riesgo; revisar cada tablero antes de compartirlo |
| 7 | Quien captura ve los valores de la variable que usa una relación, aunque no pueda consultar la base maestra | El panel lo avisa; el filtro `crea_opciones_relacion` permite limitarlo |
| 8 | Al codificar o quitar el código de una variable, un fallo en su segunda columna puede no avisarse | [T-013](08-tareas.md) |

> [!WARNING]
> Antes de guardar datos personales, asigna **permisos propios** a la base, por persona, y comprueba con una cuenta ajena que no entra. El historial también guarda datos personales: inclúyelo en los plazos de conservación.

## 🌐 Conexiones externas

| Servicio | Qué carga | Dónde |
|---|---|---|
| jsDelivr | Select2 | Panel, formulario y tabla |
| cdnjs | Jodit, jsPDF y su complemento de tablas | Formulario y tabla |
| Google Fonts | Tipografías del editor | Formulario |

Estos servicios reciben la dirección IP de quien abre la página; menciónalos en el aviso de privacidad del sitio.

## 📋 Requisitos para todo cambio

- Nonce **y** permiso en cada acción.
- Validar en el servidor, aunque el navegador ya lo haga.
- Probar los casos de [Seguridad del plan de pruebas](07-plan-de-pruebas.md#-seguridad).
- Documentar toda conexión nueva.

## 📣 Reportar un problema

Escribe al autor en privado antes de publicarlo en un *issue*.
