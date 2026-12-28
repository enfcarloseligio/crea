# 📜 Reglas de desarrollo

## 🧠 Antes de programar

- Leer [Arquitectura](02-arquitectura.md) y [Seguridad](06-seguridad.md).
- Buscar si ya existe algo que se pueda reutilizar.

## 💻 Código

- Código, comentarios y documentación en español.
- Cada archivo PHP abre con un bloque que indica su ruta y qué hace, y bloquea el acceso directo con `WPINC`.
- Los comentarios explican el **porqué**; no narran cambios ni versiones.
- Sin `!important` en el CSS.
- Dominio de texto: `crea`.

## 🔐 Seguridad

- Toda acción comprueba **nonce y permiso**. El nonce solo no basta.
- Toda consulta con datos variables usa `$wpdb->prepare()`.
- Lo que llega de `$_POST` pasa por `wp_unslash()` y por la función de limpieza de su tipo.
- Los datos capturados que van en un atributo usan `$attr_dato()` en `view-table-rows.php`, no `esc_attr()`: este último respeta las entidades ya escritas y el navegador las convierte en etiquetas.
- En JavaScript, un dato solo entra a `innerHTML` después de `escaparHTML()`. La única excepción es el editor HTML, que ya llega limpio del servidor.

## 🌿 Git y versiones

- Commits directos a `main`, con `feat:`, `fix:`, `refactor:`, `docs:` o `chore:`.
- `MAYOR.MENOR.PARCHE`: parche para correcciones, menor para funciones nuevas y mayor para un hito o un cambio que rompe lo anterior.
- El número se cambia en dos lugares de `crea/crea.php`: la cabecera `Version:` y `CREA_VERSION`.
- Cada versión lleva **un commit con su número al final**, una etiqueta anotada `vX.Y.Z` y su entrada en el [CHANGELOG](../CHANGELOG.md).
- Una versión publicada no se renumera: si algo salió mal, se publica la siguiente.

| Hito | Significa |
|---|---|
| `0.x` | Desarrollo, antes del primer uso real |
| `1.0.0` | Primera versión que cumple los [criterios de éxito](01-requisitos.md#-criterios-de-éxito-para-la-10) |

## 🔄 Por cada tarea

Leer → planear → programar → probar → revisar → documentar → confirmar.
