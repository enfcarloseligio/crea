# 🔐 Seguridad

## 🎯 Principio

Nadie ve ni modifica registros sin una cuenta con permiso, y lo que alguien captura nunca se ejecuta como código en la pantalla de otra persona.

## ✅ Controles actuales

| Control | Dónde |
|---|---|
| Permiso por acción (capturar, consultar, corregir) | `CREA_Shortcodes::puede()` |
| Nonce distinto para capturar y para corregir | `process_form_submission()` |
| Panel, auditoría y AJAX solo para administradores | `class-crea-admin.php` |
| Consultas preparadas e identificadores limpios | Todo el plugin |
| HTML con etiquetas, estilos y dominios permitidos | `sanitize_rich_html()` |
| Datos escapados en atributos y en los cuadros | `view-table.php` |
| Fórmulas neutralizadas en los CSV | Tabla y auditoría |
| Videos aislados (`sandbox`) y sin clases ni identificadores en el HTML | `limpiar_html()` |
| Borrado de bases y variables a partir de los datos guardados | `class-crea-admin.php` |
| Páginas con registros fuera de la caché | `DONOTCACHEPAGE` |
| Errores de la base de datos solo en el registro del servidor | `process_form_submission()` |

## ⚠️ Riesgos conocidos

| # | Riesgo | Mitigación prevista |
|:---:|---|---|
| 1 | El servidor no comprueba los campos obligatorios, las opciones del catálogo ni los límites: solo lo hace el navegador | [T-001](08-tareas.md) |
| 2 | Corregir un registro no deja historial, aunque la base tenga activada la «Auditoría de Registros» | [T-002](08-tareas.md) |
| 3 | Los permisos son iguales para todas las bases, salvo que se use el filtro | [T-003](08-tareas.md) |
| 4 | Las librerías externas se cargan de un CDN sin verificar su integridad, y SheetJS sin fijar versión | [T-004](08-tareas.md) |
| 5 | Desinstalar no borra las tablas: hay que quitarlas a mano | [T-005](08-tareas.md) |
| 6 | La página entrega todos los registros de la base, con sus columnas internas, a quien puede consultarla | [T-006](08-tareas.md) |
| 7 | Quien captura ve los valores de la variable que usa una relación, aunque no pueda consultar la base maestra | El panel lo avisa; el filtro `crea_opciones_relacion` permite limitarlo |
| 8 | Al codificar o quitar el código de una variable, un fallo en su segunda columna puede no avisarse | [T-013](08-tareas.md) |

> [!WARNING]
> Mientras sigan abiertos los riesgos 1 a 3, no uses CREA para datos personales sensibles, como los de salud.

## 🌐 Conexiones externas

| Servicio | Qué carga | Dónde |
|---|---|---|
| jsDelivr | Select2, SheetJS | Panel, formulario y tabla |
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
