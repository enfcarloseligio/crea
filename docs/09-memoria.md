# 🧠 Memoria — estado actual

**📅 Última actualización:** 2026-12-28

## 📍 Estado

- **Versión:** 0.27.0, en desarrollo.
- **Funciona:** constructor de bases y variables, auditoría de estructura, captura validada en el servidor, historial de registros, consulta, corrección, descargas y colores.
- **La 0.26.0** agregó permisos, limpieza de HTML y escapado de datos; **la 0.26.1** y **la 0.26.2** corrigieron lo que encontró una segunda auditoría. Las pruebas están en el [plan](07-plan-de-pruebas.md).
- La historia de Git se reorganizó por versión ([ADR-007](05-decisiones.md)) y se escribió esta documentación.

## ⚠️ Problemas conocidos

- Los permisos son iguales para todas las bases.
- Solo funciona una tabla por página: varios controles repiten su identificador.
- El shortcode `crea_table_a_ID` muestra un aviso de módulo pendiente.
- La tabla de consulta es lenta con muchos registros.

## ➡️ Siguiente paso

**T-000:** probar la 0.27.0 en un sitio completo y, si todo va bien, seguir con la 0.28.0: permisos por base y relaciones por clave. El plan está en [Tareas](08-tareas.md).
