# 🧠 Memoria — estado actual

**📅 Última actualización:** 2026-12-28

## 📍 Estado

- **Versión:** 0.29.0, en desarrollo.
- **Funciona:** constructor de bases y variables, auditoría de estructura, captura validada en el servidor, historial de registros, consulta, corrección, descargas y colores.
- **La 0.26.0** agregó permisos, limpieza de HTML y escapado de datos; **la 0.26.1** y **la 0.26.2** corrigieron lo que encontró una segunda auditoría. Las pruebas están en el [plan](07-plan-de-pruebas.md).
- La historia de Git se reorganizó por versión ([ADR-007](05-decisiones.md)) y se escribió esta documentación.

## ⚠️ Problemas conocidos

- Las relaciones creadas antes de la 0.28.0 con registros siguen guardando texto (T-017).
- Solo funciona una tabla por página: varios controles repiten su identificador.
- El shortcode `crea_table_a_ID` muestra un aviso de módulo pendiente.
- La tabla de consulta es lenta con muchos registros: con 2,611 de 28 variables, la página pesa 16 MB (T-006).

## ➡️ Siguiente paso

**T-000:** probar la 0.29.0 en un sitio completo y, si todo va bien, seguir con la 0.30.0: filtros, páginas y descargas desde el servidor. El plan está en [Tareas](08-tareas.md).
