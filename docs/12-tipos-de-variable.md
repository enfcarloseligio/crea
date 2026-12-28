# 🔢 Tipos de variable

| Tipo | Clave | Columna | Ajustes |
|---|---|---|---|
| Texto corto | `text_short` | `VARCHAR(255)` | Máximo de caracteres |
| Texto largo | `text_long` | `TEXT` | — |
| Editor HTML | `text_html` | `TEXT` | — |
| Numérico discreto | `num_discrete` | `DECIMAL(20,0)` | Dígitos |
| Numérico continuo | `num_continuous` | `DECIMAL(28,8)` | Enteros y decimales |
| Fecha | `date` | `DATE` | — |
| Hora | `time` | `TIME` | Zona horaria y formato de 12 o 24 h |
| Menú desplegable | `select` | `VARCHAR(255)` | Opciones, valor inicial y código |
| Botones de radio | `radio` | `VARCHAR(255)` | Opciones, valor inicial y código |
| Casillas | `checkbox` | `TEXT`, separadas por comas | Opciones, valores iniciales y código |
| Relación | `relation` | `BIGINT`, el identificador | Base, variable, distintivo y condición |

Los tamaños son los iniciales; cambian con los ajustes. Toda variable puede ser **obligatoria** y **filtrable**.

## 🔢 Códigos de las opciones

| Modo | Qué guarda en `id_<variable>` |
|---|---|
| Sin código | No crea la columna |
| Automático | La posición de la opción: 1, 2, 3… |
| Manual | El código que asignes a cada opción |

> [!WARNING]
> El código automático depende del **orden**. Si reordenas o quitas opciones con registros guardados, los nuevos usarán otros números y los anteriores no se recalculan. Agrega las opciones nuevas al final o usa el modo manual.

> [!NOTE]
> En las casillas, las opciones se separan con comas: evita opciones que contengan una.

## 🔗 Relaciones

Una relación liga cada registro con uno de otra base, la **maestra**. Se definen:

1. **Base maestra**, por ejemplo Escuelas.
2. **Variable a extraer:** lo que se muestra, como el nombre.
3. **Variable que la distingue**, opcional: aparece al lado, como la clave. Evita confundir registros con el mismo nombre.
4. **Condición**, opcional: qué registros se ofrecen, por ejemplo solo los vigentes.

Se guarda el identificador del registro maestro y se muestra **su dato actual**. Un registro ya ligado se sigue leyendo aunque deje de cumplir la condición.

Las relaciones anteriores a la 0.28.0 que ya tenían registros guardan una copia del texto, que no se actualiza.

> [!IMPORTANT]
> Quien captura ve **todos** los valores de la variable elegida, aunque no pueda consultar la base maestra. No relaciones variables con datos personales; para limitarlas usa el filtro `crea_opciones_relacion`.

## ✏️ Cambios con registros guardados

Cuando la base ya tiene registros, el tipo y el identificador de la variable quedan bloqueados. Se pueden cambiar el nombre, la obligatoriedad, el orden y los ajustes, pero la columna no cambia de tamaño.
