# 📥 Instalación

## 📋 Requisitos

- WordPress con cuenta de administrador.
- PHP 7.4 o posterior. Probado con PHP 8.4 y WordPress 7.2.
- MySQL o MariaDB, con permiso para crear y modificar tablas.

## 🚀 Instalar

**Paso 1 — Genera el paquete.** Haz doble clic en `empaquetar.bat`, o ejecuta desde la raíz del repositorio:

```powershell
powershell -ExecutionPolicy Bypass -File .\build.ps1
```

**Paso 2 — Sube el ZIP** de `builds/` en **Plugins → Añadir nuevo → Subir plugin**.

**Paso 3 — Actívalo.** Se crean las tablas maestras y aparece **CREA Builder** en el menú.

## 🔁 Actualizar

**Paso 1 — Respalda** la base de datos del sitio.

**Paso 2 — Sube el ZIP nuevo** y elige **Reemplazar el actual**. Las bases y los registros se conservan.

**Paso 3 — Vacía la caché** del sitio y revisa el formulario y la tabla.

> [!IMPORTANT]
> Desde la 0.26.0 los shortcodes piden una cuenta con permiso. Si antes capturabas sin iniciar sesión o con cuentas de Suscriptor, lee [Shortcodes y permisos](11-shortcodes-y-permisos.md).

## 🗑️ Quitar

Desactivar o borrar el plugin **no elimina los datos**. Para quitarlos, borra primero cada base desde **Mis Bases**; después de desinstalar quedan las tablas `crea_forms`, `crea_fields` y `crea_audit_log`, que se eliminan desde el administrador de la base de datos.
