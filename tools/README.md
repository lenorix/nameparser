# Evaluación del analizador

Guarda una referencia antes de cambiar una regla. Después de cada cambio, compara
con la misma semilla y el mismo número de casos por patrón.

```sh
php tools/evaluate.php --diagnose --save=/tmp/nombres-base.jsonl
php tools/evaluate.php --diagnose --all --compare=/tmp/nombres-base.jsonl --save=/tmp/nombres-cambio.jsonl
```

La comparación informa de aciertos ganados y perdidos por grupo. Con `--all`
muestra cada entrada y sus dos resultados. El código de salida es 1 si se pierde
algún acierto, aunque mejore el total, y 2 si la referencia es incompatible.
Las entradas nuevas, eliminadas o con otra respuesta esperada se indican aparte.
El evaluador comprueba que la escritura de cada fila termine y rechaza con
código 2 las referencias cuyo número de filas difiera de la cabecera.
`errors.jsonl` conserva fallos históricos que pueden repetirse en la muestra
principal. Evita sumar ambos grupos.

## Cómo investigar un fallo

- `hit` exige acertar la primera lectura. `rank` es la posición real de la primera
  lectura correcta. Si se aporta `expsur`, cada apellido debe coincidir por separado.
  Una lista vacía exige que no haya apellidos. Un valor nulo deja el reparto sin evaluar.
- `gap` mide la ventaja de la primera lectura sobre la esperada. `delta` contiene
  las diferencias de puntos por señal. Un valor positivo favorece a la ganadora.
  Ambos son nulos si falta la lectura esperada. `margin` compara las dos primeras.
- `--diagnose` agrupa los fallos a un punto por sus señales y los de confianza alta
  por su grupo de calibración. Un mismo caso puede aparecer en ambas tablas.
- La calibración reserva un tercio de las entradas por texto. En cada partición
  cuenta una sola vez cada combinación de texto y respuesta esperada. En la reserva,
  `samples` indica el tamaño del grupo de referencia y `confidence` su acierto
  observado. El mínimo son 30 observaciones. Perder la estimación de confianza
  deja el fallo pendiente.

Para comprobar una mejora en otras combinaciones, repite ambas ejecuciones con
otra semilla, por ejemplo `--seed=61294207 --count=800`. Para muestras grandes
puedes ampliar la memoria de PHP con `php -d memory_limit=512M tools/evaluate.php`.
Las semillas del evaluador permiten comparar exactamente las mismas entradas y
son independientes de las ejecuciones aleatorias de Eris.

## Contrastes estructurales

`tests/Fixtures/NameContrasts.php` añade grupos fijos a la muestra principal
después de generar los casos aleatorios. Cruza los mismos finales con nombres
compuestos y con dos apellidos. También compara nombres con artículo y apellidos
con partícula, además de apellidos romanizados simples y compuestos.

Cada fila exige la primera lectura exacta. Por ejemplo, `Juan Martín Sanz` aparece
con dos etiquetas incompatibles. Cada una se evalúa en su propio grupo y ambas
quedan en la misma partición de calibración. Los contrastes miden errores de
estructura. Su proporción en la muestra depende de `--count` y no representa
la frecuencia de esos nombres en la población. Evita sumar las filas fijas
de distintas semillas. Al ampliar la muestra, consulta el cambio en las filas
comparables y el resultado por patrón con `--all`.

`--diagnose` cruza las marcas de la palabra intermedia y la final en los
contrastes de tres palabras. Cuenta como marca cualquiera de las cuatro señales
de `WordShape` que examinan la forma hispánica, la terminación patronímica,
la forma ibérica o un afijo o guion. Informa de los empates y de los aciertos
por separado para cada reparto esperado.

Para comprobar qué errores corrige una evidencia y cuáles introduce, ejecuta

```sh
php tools/evaluate.php --without=ArticleGiven+GivenPhrase+CompletePhrase --all
php tools/evaluate.php --without=Ending+Hiatus --all
php tools/evaluate.php --without=PostposedAdjective+DescentSuffix+FamilyAffix --all
php tools/evaluate.php --without=CompactFamilyHead+PairedZEndings+UnaccentedPlural --all
```

El evaluador desactiva cada evidencia por separado y después todas juntas.
`+` indica un acierto ganado al desactivar y `-` uno perdido. Se muestran
los dos recuentos aunque el saldo sea cero.

## Desempates entre nombre compuesto y dos apellidos

Las tres últimas evidencias del ejemplo aportan cero puntos. Solo ordenan
lecturas con la misma puntuación después de comparar contradicciones y antes
de recurrir a las mayúsculas. Se pueden consultar en `best->evidence` aunque
`difference()` no muestre diferencias de puntos. El margen sigue siendo cero
y la lectura alternativa permanece disponible.

Con tres palabras independientes y la primera terminada en `-a`, se examina
la palabra intermedia en contexto.

- `CompactFamilyHead` reconoce una forma corta con grupo consonántico en
  combinación con una terminación familiar en `-z` en la última palabra.
  El guion por sí solo resulta insuficiente.
- `PairedZEndings` combina una terminación intermedia en `-nz` con otra
  terminación compatible en `-z`.
- `UnaccentedPlural` admite una forma en `-as` con un grupo consonántico
  donde podría faltar una tilde. Se descarta si la primera palabra acaba
  en dos vocales. La grafía de entrada se conserva.

## Calibración de empates

`--diagnose` compara la estimación de cada grupo con su acierto en la reserva.
Cuando se discute si la palabra intermedia completa el nombre o inicia el
apellido, la clave usa `family-boundary` con independencia de cuál de estas
dos lecturas quede primera. Así los aciertos del desempate no se calibran
únicamente con otros ejemplos que activaron la misma preferencia débil.
El grupo depende de la forma de la palabra final. Se distingue
entre una forma sin marca (`plain-tail`), un afijo familiar (`affixed-tail`),
un guion tras una terminación patronímica (`patronymic-tail`) y otros guiones
(`hyphenated-tail`). En las entradas sin espacios, los cortes que coinciden
con un cambio de escritura tienen su propio grupo (`script-transition`).
Las lecturas incompletas apoyadas por
un artículo o contracción tienen un grupo propio (`given-phrase`). Dos variantes
de mayúsculas del mismo reparto cuentan como una sola división al valorar
cuántas alternativas cercanas compiten.

Si conservas recuentos de calibración anteriores, vuelve a generarlos con las
entradas etiquetadas de tu dominio. La biblioteca solo estima la confianza con
los recuentos aportados por quien la usa. El evaluador calcula los suyos en
cada ejecución.
