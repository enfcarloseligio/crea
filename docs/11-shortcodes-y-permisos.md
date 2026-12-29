# 🧩 Shortcodes y permisos

## 🧩 Shortcodes

`ID` es el número de la base. El panel los muestra listos para copiar en **Mis Bases**.

| Shortcode | Perfil | Muestra | Permiso |
|---|---|---|---|
| `[crea_table_ar_ID]` | Capturista | Formulario para agregar registros | `edit_posts` (Colaborador o superior) |
| `[crea_table_vr_ID]` | Analista | Tabla con filtros y descargas | `edit_others_posts` (Editor o superior) |
| `[crea_table_er_ID]` | Editor de datos | La misma tabla, con el botón **Editar** | `edit_others_posts` (Editor o superior) |
| `[crea_tablero_ID]` | Quien elijas | Un [tablero](14-tableros.md) con resultados, sin registros | El de la base, o el propio del tablero |
| `[crea_table_a_ID]` | Administrador | Pendiente: muestra un aviso | — |

> [!TIP]
> Usa una página por shortcode. Dos tablas en la misma página se estorban.

Quien no tenga permiso ve un aviso para iniciar sesión, y el servidor también rechaza el envío.

## 🔐 Permisos por base

En **CREA Builder → Permisos**, elige la base y **Permisos propios de esta base**. Para cada acción (capturar, consultar, corregir, descargar) agrega personas, roles o ambos.

- Los administradores siempre tienen acceso.
- Las personas elegidas solo necesitan una cuenta, aunque sean Suscriptores.
- Una acción sin nadie elegido queda solo para administradores.
- Quien corrige también ve el historial.

> [!IMPORTANT]
> Para datos personales elige **personas**, no roles: quien reciba ese rol después entraría sin que nadie lo decida.

## 🧑‍💻 Cambiar los permisos generales

El filtro `crea_capacidad_requerida` recibe la capacidad, la acción (`capturar`, `consultar`, `editar` o `descargar`) y el número de la base. Ejemplo: que cualquier usuario con sesión capture en la base 5.

```php
add_filter( 'crea_capacidad_requerida', function ( $capacidad, $accion, $base_id ) {
    if ( 5 === $base_id && 'capturar' === $accion ) {
        return 'read';
    }
    return $capacidad;
}, 10, 3 );
```

Siempre se exige haber iniciado sesión, aunque el filtro devuelva una capacidad menor.

No se aplica a las bases con permisos propios. Para decidir en cualquier caso, `crea_puede` recibe el resultado, la acción y la base; no puede quitarle el acceso a un administrador.

## 🎬 Videos incrustados

El editor HTML solo conserva `iframe` por HTTPS de YouTube y Vimeo, y los muestra aislados. Para autorizar otro dominio:

```php
add_filter( 'crea_dominios_incrustados', function ( $dominios ) {
    $dominios[] = 'videos.ejemplo.org';
    return $dominios;
} );
```

Los dominios se comparan completos: un subdominio se agrega por separado. También afecta a los registros ya guardados, que se limpian al mostrarse.
