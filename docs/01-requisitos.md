# 📘 Requisitos

> [!NOTE]
> Define **qué** construimos y **por qué**. El **cómo** está en [Arquitectura](02-arquitectura.md).

## 🧭 Producto

**CREA (Constructor Relacional de Entornos Analíticos)** — plugin de WordPress para diseñar bases de datos, capturar registros y consultarlos sin programar.

## 😣 Problema

En salud y enfermería muchos registros viven en hojas de cálculo sueltas: sin tipos de dato, sin catálogos comunes, sin saber quién cambió qué y con categorías que después hay que codificar a mano para analizarlas.

## 👥 Usuarios

| Perfil | Necesidad principal |
|---|---|
| Administrador | Diseñar la base y sus variables |
| Capturista | Registrar datos con un formulario claro |
| Editor de datos | Encontrar y corregir un registro |
| Analista | Filtrar y descargar datos listos para el análisis |

## 🧰 Funciones actuales

1. Crear, editar y borrar bases, con año, fecha de corte y fuente.
2. Definir variables de 11 tipos, ordenarlas y marcarlas como obligatorias o filtrables.
3. Codificar las opciones con números automáticos o asignados.
4. Capturar con validación, consultar, filtrar, corregir y descargar registros, con el historial de cada uno.
5. Auditar los cambios de estructura y exportar esa auditoría.
6. Personalizar los colores.
7. Armar tableros con cifras, gráficas, mapa y tablas cruzadas.

## 🚫 Fuera de alcance, por ahora

- API REST, exportar GeoJSON, coordenadas y carga de archivos. Versiones anteriores del README las anunciaban, pero no están programadas.
- Pruebas estadísticas dentro del plugin.
- Expediente clínico.

## 🏆 Criterios de éxito para la 1.0

1. Un administrador crea una base y publica su formulario sin ayuda.
2. Nadie ve ni modifica registros sin permiso.
3. El servidor rechaza todo dato que no cumpla la definición de su variable.
4. Lo descargado se abre en un programa estadístico sin limpieza previa.
