# 📊 Tableros

Un tablero muestra **resultados** de una base: cifras, gráficas, un mapa y tablas cruzadas. Quien lo ve no recibe los registros.

## 🚀 Crear uno

1. En **CREA Builder → Tableros**, elige la base y pulsa **Crear tablero**. Aparece una propuesta según sus variables.
2. Ajusta las tarjetas; la vista previa cambia al momento.
3. **Guarda**, copia el shortcode `[crea_tablero_ID]` y pégalo en una página.

Cambiar el nombre de una variable no rompe el tablero. Si la borras, su tarjeta avisa que falta.

## 🧩 Tarjetas

| Tipo | Para qué | Necesita |
|---|---|---|
| Indicador | Una cifra; puede contar solo los registros con cierto valor | — |
| Barras | Comparar grupos | Una variable de opciones, texto corto, número entero, relación o fecha |
| Línea de tiempo | Ver cambios por mes o año | Una fecha |
| Mapa por entidad | Distribución en México | Una variable con el nombre o la clave de INEGI de la entidad |
| Tabla cruzada | Relacionar dos variables | Dos variables |

**Cálculos:** contar, porcentaje, suma, promedio y mediana. Los tres últimos usan una variable numérica.

- El porcentaje se calcula sobre los registros **con dato**; en la tabla cruzada es el de cada renglón.
- Los registros sin dato no se incluyen y se avisa cuántos son.
- En las casillas, un registro cuenta en cada opción que tenga: los porcentajes pueden sumar más de 100.
- El mapa reconoce nombres como «CDMX», «Distrito Federal» o «Edo. de México», y avisa cuántos registros no pudo ubicar.

Cada gráfica tiene **Ver tabla** y, si lo permites, descarga como imagen y CSV. Los filtros cambian todas las tarjetas a la vez.

## 🛡️ Cifras pequeñas

Un grupo de una o dos personas puede identificarlas. Por eso un tablero nuevo trae la protección en **5**:

- Las cifras menores no se muestran ni se distinguen de cero. Se leen «< 5».
- Los conteos se redondean a múltiplos de 5, para que nadie deduzca lo oculto restando totales o combinando filtros.
- Los grupos pequeños no se nombran, tampoco en los filtros.
- No se permiten sumas, que pueden revelar el dato de una persona.

Se aplica a todos, también a los administradores. Se puede cambiar a 3 o 10, o quitar.

> [!IMPORTANT]
> Reduce el riesgo, no lo elimina. Si todos los casos de un grupo comparten un dato, el tablero lo muestra. No agrupes ni filtres por nombre, CURP u otra variable que identifique, y revisa el tablero antes de compartirlo.

## 🔐 Quién lo ve

- **Quien puede consultar la base**, al inicio.
- **Solo las personas y los roles que elijas:** ven los resultados aunque no puedan abrir los registros.

Siempre se necesita una cuenta. Solo los administradores crean y editan tableros, y cada cambio queda en la auditoría de la base.

Para decidir con código, el filtro `crea_puede_ver_tablero` recibe el resultado, el tablero y la base.

## 📏 Límites

24 tarjetas y 6 filtros por tablero, 50 barras o renglones, 15 columnas y 240 periodos. Un tablero usa una sola base.
