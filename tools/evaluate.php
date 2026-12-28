<?php

/**
 * Mide el acierto del parser sobre nombres con la lectura correcta conocida.
 *
 *   php tools/evaluate.php                       resumen de todo (multilingual primero)
 *   php tools/evaluate.php --all                 tabla completa por patrón
 *   php tools/evaluate.php --diagnose            empates, frases con artículo y fallos a un punto o con confianza alta
 *   php tools/evaluate.php --save=base.jsonl     guarda el resultado fila a fila
 *   php tools/evaluate.php --compare=base.jsonl  compara fila a fila (--all muestra cada cambio)
 *   php tools/evaluate.php --misses=fallos.txt   fallos con lo esperado (.jsonl: formato de errors.jsonl)
 *   php tools/evaluate.php --ablate              efecto de desactivar cada señal (lento)
 *   php tools/evaluate.php --without=A+B         efecto de desactivar evidencias concretas (--all lista los cambios)
 *   php tools/evaluate.php --parser=multilingual (o es, default, all)
 *   php tools/evaluate.php --seed=7813462 --count=200
 *
 * Un acierto es exacto cuando la primera lectura coincide en nombre, segundo
 * nombre y apellido y, si la fila trae un reparto de apellidos, también en
 * ese reparto. El Top-2 y el Top-3 aplican el mismo criterio a cada lectura
 * en su posición real. Solo la primera cuenta como acierto.
 */

use Iliaal\NameParser\Calibration;
use Iliaal\NameParser\Interpretation;
use Iliaal\NameParser\Language\Spanish;
use Iliaal\NameParser\Parser;
use Iliaal\NameParser\Structure\Evidence;
use Iliaal\NameParser\Structure\Scorer;
use Iliaal\NameParser\Structure\ScoringWeights;
use Iliaal\NameParser\Structure\WordShape;
use Tests\Iliaal\NameParser\Fixtures\NameContrasts;
use Tests\Iliaal\NameParser\GeneratedNameTest;
use Tests\Iliaal\NameParser\NamePatterns;
use Tests\Iliaal\NameParser\NpiCorpusTest;
use Tests\Iliaal\NameParser\RankingDiagnostic;
use Tests\Iliaal\NameParser\SpanishParserTest;

require dirname(__DIR__) . '/tests/bootstrap.php';

const DEFAULT_SEED = 7813462;
const DEFAULT_COUNT = 200;

/** @var array<string, string> $kindLabels */
$kindLabels = [
    'split' => 'reparto de apellidos',
    'segmentation' => 'dónde corta nombre/apellido',
    'order' => 'orden nombre/apellido',
    'completeness' => 'falta o sobra una parte',
    'classification' => 'segundo nombre o linaje',
    'normalization' => 'mayúsculas o tildes',
    'generation' => 'la lectura correcta no se genera',
];

// ---------------------------------------------------------------- argumentos

/**
 * @param list<string> $args
 * @return array{seed: int, count: int, save: ?string, compare: ?string, misses: ?string, all: bool, diagnose: bool, ablate: bool, without: string, parser: string, help: bool}
 */
function readOptions(array $args): array
{
    $options = [
        'seed' => DEFAULT_SEED, 'count' => DEFAULT_COUNT, 'save' => null, 'compare' => null, 'misses' => null,
        'all' => false, 'diagnose' => false, 'ablate' => false, 'without' => '', 'parser' => 'all', 'help' => false,
    ];
    $positional = [];
    foreach ($args as $arg) {
        if (ctype_digit($arg)) {
            $positional[] = (int) $arg;
        } elseif ($arg === '--all') {
            $options['all'] = true;
        } elseif ($arg === '--diagnose') {
            $options['diagnose'] = true;
        } elseif ($arg === '--ablate') {
            $options['ablate'] = true;
        } elseif ($arg === '--help' || $arg === '-h') {
            $options['help'] = true;
        } elseif (preg_match('/\A--(seed|count|save|compare|misses|without|parser)=(.+)\z/', $arg, $m) === 1) {
            $options[$m[1]] = in_array($m[1], ['seed', 'count'], true) ? (int) $m[2] : $m[2];
        } elseif (in_array($arg, ['--structures', '--regressions', '--ambiguous'], true)) {
            // Se aceptan por compatibilidad: ahora se ejecuta todo siempre.
            continue;
        } else {
            fwrite(STDERR, "Opción desconocida: $arg\n");
            exit(2);
        }
    }
    if (isset($positional[0])) {
        $options['seed'] = $positional[0];
    }
    if (isset($positional[1])) {
        $options['count'] = $positional[1];
    }
    if (!in_array($options['parser'], ['all', 'multilingual', 'es', 'default'], true)) {
        fwrite(STDERR, "--parser debe ser multilingual, es, default o all\n");
        exit(2);
    }
    /** @var array{seed: int, count: int, save: ?string, compare: ?string, misses: ?string, all: bool, diagnose: bool, ablate: bool, without: string, parser: string, help: bool} $options */
    return $options;
}

// ------------------------------------------------------------------ colores

function paint(string $text, string $code): string
{
    static $on = null;
    $on ??= getenv('NO_COLOR') === false && function_exists('posix_isatty') && posix_isatty(STDOUT);

    return $on ? "\033[{$code}m{$text}\033[0m" : $text;
}

function pct(int $part, int $total): string
{
    return $total === 0 ? '   -  ' : sprintf('%5.1f%%', 100 * $part / $total);
}

function pad(string $text, int $width): string
{
    return mb_str_pad($text, $width);
}

// ------------------------------------------------------------------- datos

/**
 * @param iterable<array<int, mixed>> $rows
 * @return Generator<int, array<int, mixed>>
 */
function distinctRows(iterable $rows): Generator
{
    $seen = [];
    foreach ($rows as $row) {
        if (!isset($seen[$row[0]])) {
            $seen[$row[0]] = true;
            yield $row;
        }
    }
}

/**
 * @param array<string, list<string>> $lists
 * @param list<string> $pattern
 * @return Generator<int, array{string, string, string, string, list<string>}>
 */
function drawNames(array $lists, array $pattern, bool $inverted, string $separator, int $seed, int $count): Generator
{
    $random = new Random\Randomizer(new Random\Engine\Mt19937($seed));
    for ($i = 0; $i < $count; ++$i) {
        $parts = [];
        foreach ($pattern as $field) {
            $pool = $lists[$field];
            $parts[] = $pool[$random->getInt(0, count($pool) - 1)];
        }
        $first = array_shift($parts);
        if ($first === null) {
            throw new LogicException('Empty pattern');
        }
        $last = implode($separator, $parts);
        yield [$inverted ? "$last, $first" : trim("$first $last"), $first, '', $last, $parts];
    }
}

/**
 * Casos que alguien ha pedido con el reparto exacto que espera. Algunos se
 * contradicen entre sí (Cárdenas Brown separado, Santos Dumont unido), así que
 * al menos uno saldrá siempre como fallo.
 *
 * @return list<array{string, string, string, string, list<string>}>
 */
function requestedExamples(): array
{
    $rows = [
        ['José de la Cruz', 'José', ['de la Cruz']],
        ['José de la Cruz Gonzalez Martín', 'José de la Cruz', ['Gonzalez', 'Martín']],
        ['José de la Cruz de Sousa', 'José', ['de la Cruz', 'de Sousa']],
        ['José de Jesús de Sousa', 'José de Jesús', ['de Sousa']],
        ['María Teresa de Jesús', 'María Teresa de Jesús', []],
        ['María José Gómez', 'María José', ['Gómez']],
        ['José María Gil-Robles', 'José María', ['Gil-Robles']],
        ['Ana María López', 'Ana María', ['López']],
        ['Xiaoyu Díaz de la Guardia', 'Xiaoyu', ['Díaz de la Guardia']],
        ['Ana García de Vila', 'Ana', ['García', 'de Vila']],
        ['Lucía Martín Sanz', 'Lucía', ['Martín', 'Sanz']],
        ['Lucía Del Castillo', 'Lucía', ['Del Castillo']],
        ['Elena Cárdenas Brown', 'Elena', ['Cárdenas', 'Brown']],
        ['Elena Cardenas Brown', 'Elena', ['Cardenas', 'Brown']],
        ['Sofía Reyes Del Río', 'Sofía', ['Reyes', 'Del Río']],
        ['María Teresa Santos Dumont', 'María Teresa', ['Santos Dumont']],
        ['Rodrigo Santos Dumont', 'Rodrigo', ['Santos Dumont']],
        ['Daniela Castro Martínez-Bordiú', 'Daniela', ['Castro', 'Martínez-Bordiú']],
    ];

    return array_map(
        static fn(array $r): array => [$r[0], $r[1], '', implode(' ', $r[2]), $r[2]],
        $rows,
    );
}

/**
 * Casos que el parser falla y se conservan como prueba realista. Un JSON por
 * línea: input, given, middle, family y surnames (o null si no hay reparto).
 *
 * @return list<array<int, mixed>>
 */
function knownErrors(): array
{
    $rows = [];
    foreach (file(__DIR__ . '/errors.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        /** @var array{input: string, given: string, middle: ?string, family: string, surnames: ?list<string>} $case */
        $case = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $row = [$case['input'], $case['given'], $case['middle'], $case['family']];
        if ($case['surnames'] !== null) {
            $row[] = $case['surnames'];
        }
        $rows[] = $row;
    }

    return $rows;
}

/**
 * @return list<array{parser: string, label: string, group: string, rows: iterable<array<int, mixed>>}>
 */
function populations(int $seed, int $count, string $only): array
{
    $lists = NamePatterns::lists();
    $generated = $structures = $regressions = $unmarked = [];
    foreach (GeneratedNameTest::cases() as $label => $case) {
        if ($case !== []) {
            [$pattern, $inverted, $separator] = $case;
            $generated[$label] = drawNames($lists, $pattern, $inverted, $separator, $seed, $count);
        }
    }
    foreach (NamePatterns::all() as $label => $pattern) {
        $structures[$label] = $pattern->draw($seed, $count);
    }
    foreach (NamePatterns::regressions() as $label => $pattern) {
        $regressions[$label] = $pattern->draw($seed, $count);
    }
    // Lecturas históricas que la cadena no determina: se miden aparte.
    $unmarked['lecturas históricas sin marca'] = [
        ['田中強', '強', '', '田中', ['田中']],
        ['선우솔', '솔', '', '선우', ['선우']],
        ['霞 钟离', '霞', '', '钟离', ['钟离']],
        ['João Paulo', 'João Paulo', '', '', []],
    ];
    foreach (NamePatterns::unlinked() as $label => $pattern) {
        $unmarked[$label] = $pattern->draw($seed, $count);
    }

    $list = [];
    $add = static function (string $parser, string $group, array $sets) use (&$list, $only): void {
        if ($only !== 'all' && $only !== $parser) {
            return;
        }
        foreach ($sets as $label => $rows) {
            $list[] = ['parser' => $parser, 'label' => (string) $label, 'group' => $group, 'rows' => $rows];
        }
    };
    $add('multilingual', 'principal', $generated);
    foreach ($structures as $label => $rows) {
        $add('multilingual', 'principal', ["estructura: $label" => $rows]);
    }
    foreach ($regressions as $label => $rows) {
        $add('multilingual', 'principal', ["regresión: $label" => $rows]);
    }
    foreach (NameContrasts::groups() as $label => $rows) {
        $add('multilingual', 'principal', ["contraste: $label" => $rows]);
    }
    $add('multilingual', 'errores', ['errores conocidos (tools/errors.jsonl)' => knownErrors()]);
    $add('multilingual', 'ambiguo', $unmarked);
    $add('multilingual', 'pedidos', ['casos pedidos' => requestedExamples()]);

    // Los generadores se agotan al leerse: se vuelven a crear para el parser Spanish.
    $latinSpanish = [];
    foreach (GeneratedNameTest::cases() as $label => $case) {
        if ($case === []) {
            continue;
        }
        [$pattern, $inverted, $separator] = $case;
        $latinSpanish[$label] = (static function () use ($lists, $pattern, $inverted, $separator, $seed, $count): Generator {
            foreach (drawNames($lists, $pattern, $inverted, $separator, $seed, $count) as $row) {
                if (preg_match('/\A[\p{Latin}\p{M}\s.\',-]+\z/u', $row[0]) === 1) {
                    yield $row;
                }
            }
        })();
    }
    $add('es', 'secundario', array_combine(
        array_map(static fn(string $l): string => "latino: $l", array_keys($latinSpanish)),
        array_values($latinSpanish),
    ));
    $add('es', 'secundario', ['casos españoles' => array_map(
        static fn(array $row): array => [$row[0], $row[2], $row[3], $row[4]],
        SpanishParserTest::names(),
    )]);
    $add('default', 'secundario', ['NPI (nombre y apellido)' => array_map(
        static fn(array $row): array => [$row[0], $row[1], null, $row[2]],
        NpiCorpusTest::provider(),
    )]);

    return $list;
}

function makeParser(string $name): Parser
{
    return match ($name) {
        'multilingual' => Parser::multilingual(),
        'es' => new Parser([new Spanish()]),
        default => new Parser(),
    };
}

// ---------------------------------------------------------------- medición

/**
 * @param array<int, mixed> $row
 * @return array<string, mixed>
 */
function evaluateRow(Parser $parser, string $parserName, string $label, array $row): array
{
    [$input, $given, $middle, $family] = $row;
    /** @var list<string>|null $expectedSurnames */
    $expectedSurnames = $row[4] ?? null;
    $analysis = $parser->analyze($input);
    $best = $analysis->best;
    $diagnostic = new RankingDiagnostic($analysis, $given, $middle, $family, $expectedSurnames);

    return [
        'p' => $parserName, 'pop' => $label, 'in' => $input,
        'exp' => [$given, $middle, $family], 'expsur' => $expectedSurnames,
        'got' => [$best->name->getFirstname(), $best->name->getMiddlename(), $best->name->getLastname()],
        'gotsur' => $best->surnames,
        'rank' => $diagnostic->rank, 'hit' => $diagnostic->rank === 1,
        'field' => $diagnostic->given && $diagnostic->middle && $diagnostic->family,
        'kind' => $diagnostic->rank === null && $diagnostic->component !== 'split' ? 'generation' : $diagnostic->component,
        'gap' => $diagnostic->gap, 'delta' => $diagnostic->difference,
        'margin' => match (true) {
            $analysis->scoreGap === null => 'sin alternativa',
            $analysis->scoreGap === 0 => 'empate',
            $analysis->scoreGap <= 2 => 'cercano',
            default => 'claro',
        },
        'confidence' => null,
    ];
}

function scriptOf(string $text): string
{
    $kinds = [
        'Japonés (kana)' => '[\p{Hiragana}\p{Katakana}]', 'Chino (han)' => '\p{Han}', 'Coreano' => '\p{Hangul}',
        'Árabe y persa' => '\p{Arabic}', 'Hebreo' => '\p{Hebrew}', 'Devanagari' => '\p{Devanagari}',
        'Cirílico' => '\p{Cyrillic}', 'Latino' => '\p{Latin}',
    ];
    $found = [];
    foreach ($kinds as $label => $re) {
        if (preg_match("/$re/u", $text) === 1) {
            $found[] = $label;
        }
    }
    if (in_array('Japonés (kana)', $found, true)) {
        $found = array_values(array_diff($found, ['Chino (han)']));
    }

    return match (count($found)) {
        0 => 'Otra',
        1 => $found[0],
        default => 'Mezcla de escrituras',
    };
}

/**
 * @param array<string, mixed> $record
 */
function labelledInput(array $record): string
{
    return serialize([$record['in'], $record['exp'], $record['expsur']]);
}

/**
 * La misma entrada puede aparecer en varios patrones. Se reserva por texto y
 * se cuenta una vez por respuesta esperada, incluso si hay etiquetas en conflicto.
 * La exportación conserva la estimación en cada copia de la fila.
 *
 * @param list<array<string, mixed>> $records
 * @return array{list<array<string, mixed>>, list<array<string, mixed>>} Todas las filas y la reserva sin repeticiones.
 */
function calibrate(array $records, Parser $parser): array
{
    $calibration = new Calibration();
    $seen = $held = $reserved = [];
    foreach ($records as $i => $record) {
        $key = labelledInput($record);
        if (crc32((string) $record['in']) % 3 === 0) {
            $held[$key][] = $i;
        } elseif (!isset($seen[$key])) {
            $seen[$key] = true;
            $calibration->observe($parser->analyze((string) $record['in']), (bool) $record['hit']);
        }
    }
    $counts = $calibration->counts();
    foreach ($held as $indices) {
        $analysis = $parser->analyze((string) $records[$indices[0]]['in']);
        $key = $analysis->calibrationKey();
        $estimate = $calibration->estimate($analysis);
        foreach ($indices as $i) {
            $records[$i]['calibration'] = $key;
            $records[$i]['samples'] = $counts[$key]['total'] ?? 0;
            $records[$i]['confidence'] = $estimate['probability'] ?? null;
        }
        $reserved[] = $records[$indices[0]];
    }

    return [$records, $reserved];
}

// ----------------------------------------------------------------- informe

/**
 * @param list<array<string, mixed>> $records
 * @param array<string, string> $kindLabels
 */
function summarise(string $title, array $records, array $kindLabels): void
{
    $n = count($records);
    $hits = count(array_filter($records, static fn(array $r): bool => $r['hit']));
    $fields = count(array_filter($records, static fn(array $r): bool => $r['field']));
    $top = static fn(int $k): int => count(array_filter($records, static fn(array $r): bool => $r['rank'] !== null && $r['rank'] <= $k));

    echo paint($title, '1') . "\n";
    printf("  %-44s %7d\n", 'Nombres', $n);
    printf("  %-44s %7d  %s\n", 'Primera sugerencia exacta', $hits, paint(pct($hits, $n), $hits === $n ? '32' : '1'));
    printf("  %-44s %7d  %s\n", 'Primera sugerencia, solo nombre y apellido', $fields, pct($fields, $n));
    printf("  %-44s %7d  %s\n", 'Exacta entre las 2 primeras', $top(2), pct($top(2), $n));
    printf("  %-44s %7d  %s\n", 'Exacta entre las 3 primeras', $top(3), pct($top(3), $n));
    echo "  Acierto según el margen entre la 1ª y la 2ª lectura:\n";
    foreach (['claro' => 'margen de 3 o más', 'cercano' => 'margen de 1 o 2', 'empate' => 'empate', 'sin alternativa' => 'sin alternativa'] as $key => $text) {
        $in = array_filter($records, static fn(array $r): bool => $r['margin'] === $key);
        if ($in !== []) {
            printf("    %-42s %7d  %s\n", $text, count($in), pct(count(array_filter($in, static fn(array $r): bool => $r['hit'])), count($in)));
        }
    }
    $kinds = [];
    foreach ($records as $r) {
        if (!$r['hit']) {
            $kinds[$r['kind']] = ($kinds[$r['kind']] ?? 0) + 1;
        }
    }
    arsort($kinds);
    if ($kinds !== []) {
        echo "  Fallos por tipo:\n";
        foreach ($kinds as $kind => $count) {
            printf("    %5d  %s\n", $count, $kindLabels[$kind] ?? $kind);
        }
    }
    echo "\n";
}

/**
 * @param list<array<string, mixed>> $records
 */
function byScript(array $records): void
{
    $groups = [];
    foreach ($records as $r) {
        $script = scriptOf((string) $r['in']);
        $groups[$script]['n'] = ($groups[$script]['n'] ?? 0) + 1;
        $groups[$script]['hit'] = ($groups[$script]['hit'] ?? 0) + (int) $r['hit'];
    }
    uasort($groups, static fn(array $a, array $b): int => $b['n'] <=> $a['n']);
    echo paint('Por escritura', '1') . "\n";
    foreach ($groups as $script => $g) {
        printf("  %s %6d  %s  (%d fallos)\n", pad($script, 24), $g['n'], pct($g['hit'], $g['n']), $g['n'] - $g['hit']);
    }
    echo "\n";
}

/**
 * @param list<array<string, mixed>> $records
 */
function reliability(array $records): void
{
    $bins = [[0.0, 0.5, '< 50 %'], [0.5, 0.7, '50 a 70 %'], [0.7, 0.9, '70 a 90 %'], [0.9, 0.95, '90 a 95 %'], [0.95, 1.01, '>= 95 %']];
    $rows = array_filter($records, static fn(array $r): bool => $r['confidence'] !== null);
    $brier = $confidentErrors = $confident = 0;
    foreach ($rows as $r) {
        $brier += ($r['confidence'] - (int) $r['hit']) ** 2;
    }
    echo paint('Confianza estimada frente a acierto real (reserva sin repeticiones)', '1') . "\n";
    printf("  %d casos reservados, %d sin estimación.\n", count($records), count($records) - count($rows));
    printf("  %s %7s  %s\n", pad('Confianza estimada', 20), 'Filas', 'Acierto real');
    foreach ($bins as [$low, $high, $label]) {
        $in = array_filter($rows, static fn(array $r): bool => $r['confidence'] >= $low && $r['confidence'] < $high);
        $ok = count(array_filter($in, static fn(array $r): bool => $r['hit']));
        printf("  %s %7d  %s\n", pad($label, 20), count($in), pct($ok, count($in)));
        if ($low >= 0.9) {
            $confident += count($in);
            $confidentErrors += count($in) - $ok;
        }
    }
    printf("  Brier %.4f sobre %d filas; errores con confianza >= 90 %%: %d de %d\n\n", count($rows) ? $brier / count($rows) : 0, count($rows), $confidentErrors, $confident);
}

/**
 * Compara las dos etiquetas de tres palabras con las mismas marcas observables.
 * La etiqueta solo selecciona la columna, nunca decide si hay marca.
 *
 * @param list<array<string, mixed>> $records
 */
function diagnoseContrasts(array $records): void
{
    $marked = static fn(string $word): bool => WordShape::hispanicSurnameShape($word)
        || WordShape::patronymicEnding($word) || WordShape::iberianFamilyHead($word) || WordShape::markedFamily($word);
    $groups = $labels = [];
    foreach ($records as $r) {
        if (!str_starts_with($r['pop'], 'contraste: ')) {
            continue;
        }
        $labels[$r['in']][labelledInput($r)] = true;
        if (!in_array($r['pop'], ['contraste: compound given + surname', 'contraste: given + two surnames'], true)) {
            continue;
        }
        [, $middle, $last] = explode(' ', mb_strtolower($r['in']));
        $mask = (int) $marked($middle) + 2 * (int) $marked($last);
        $n = count($r['expsur']);
        $groups[$mask][$n] ??= ['total' => 0, 'hits' => 0, 'ties' => 0];
        ++$groups[$mask][$n]['total'];
        $groups[$mask][$n]['hits'] += (int) $r['hit'];
        $groups[$mask][$n]['ties'] += (int) ($r['margin'] === 'empate');
    }
    echo paint('Contrastes de tres palabras por morfología de los posibles apellidos', '1') . "\n";
    echo "  Marca                 Nombre compuesto + uno        Nombre + dos apellidos\n";
    echo "                         Aciertos/total Empates       Aciertos/total Empates\n";
    foreach (['Ninguna', 'Solo intermedia', 'Solo final', 'Ambas'] as $mask => $title) {
        echo '  ' . pad($title, 18);
        foreach ([1, 2] as $n) {
            $g = $groups[$mask][$n] ?? null;
            printf("         %5d/%-5d %7d", $g['hits'] ?? 0, $g['total'] ?? 0, $g['ties'] ?? 0);
        }
        echo "\n";
    }
    $conflicts = count(array_filter($labels, static fn(array $set): bool => count($set) > 1));
    printf("  En todos los contrastes, %d textos tienen varias respuestas esperadas.\n\n", $conflicts);
}

/**
 * La distancia se mide contra la lectura esperada, aunque no sea la segunda.
 * La confianza es la frecuencia de acierto del grupo de calibración completo.
 *
 * @param list<array<string, mixed>> $records
 * @param list<array<string, mixed>> $reserved
 */
function diagnose(array $records, array $reserved): void
{
    diagnoseContrasts($records);
    $signals = $groups = $competition = [];
    $overlap = $absent = 0;
    foreach ($records as $r) {
        $absent += (int) ($r['rank'] === null);
        if ($r['gap'] !== 1) {
            continue;
        }
        $delta = $r['delta'];
        ksort($delta);
        $parts = [];
        foreach ($delta as $name => $points) {
            $parts[] = sprintf('%+d %s', $points, $name);
        }
        $signature = implode(' ', $parts);
        $signals[$signature] = ($signals[$signature] ?? 0) + 1;
    }
    foreach ($reserved as $r) {
        $key = $r['calibration'];
        if ($r['margin'] === 'empate' || str_ends_with($key, '/given-phrase')) {
            $competition[$key] ??= ['n' => 0, 'hits' => 0, 'estimate' => $r['confidence'], 'samples' => $r['samples']];
            ++$competition[$key]['n'];
            $competition[$key]['hits'] += (int) $r['hit'];
        }
        if ($r['confidence'] === null || $r['confidence'] < 0.9) {
            continue;
        }
        $groups[$key] ??= ['n' => 0, 'errors' => 0, 'estimate' => $r['confidence'], 'samples' => $r['samples']];
        ++$groups[$key]['n'];
        $groups[$key]['errors'] += (int) !$r['hit'];
        $overlap += (int) ($r['gap'] === 1);
    }

    uasort($competition, static fn(array $a, array $b): int => $b['n'] <=> $a['n']);
    echo paint('Calibración de empates y nombres con artículo', '1') . "\n";
    echo "  Muestra   Est.  Reserva   Real  Grupo\n";
    foreach ($competition as $key => $g) {
        $estimate = $g['estimate'] === null ? '     -' : sprintf('%5.1f%%', 100 * $g['estimate']);
        printf("  %7d %s %7d %s  %s\n", $g['samples'], $estimate, $g['n'], pct($g['hits'], $g['n']), $key);
    }
    echo "\n";
    arsort($signals);
    printf("Lecturas esperadas que no se generan: %d\n", $absent);
    echo paint('Fallos a un punto de la lectura esperada (' . array_sum($signals) . ')', '1') . "\n";
    echo "  Diferencias de puntuación de la ganadora menos la esperada\n";
    foreach ($signals as $signature => $count) {
        printf("  %5d  %s\n", $count, $signature);
    }
    uasort($groups, static fn(array $a, array $b): int => $b['errors'] <=> $a['errors']);
    echo paint("\nFallos con confianza >= 90 % por grupo de calibración", '1') . "\n";
    echo "  Fallos Reserva  Real    Est.  Muestra  Grupo\n";
    foreach ($groups as $key => $g) {
        if ($g['errors'] > 0) {
            printf("  %6d %7d %s %5.1f%% %7d  %s\n", $g['errors'], $g['n'], pct($g['n'] - $g['errors'], $g['n']), 100 * $g['estimate'], $g['samples'], $key);
        }
    }
    printf("  De estos fallos, %d también pierden por un punto.\n\n", $overlap);
}

/**
 * @param list<array<string, mixed>> $records
 */
function patternTable(array $records, bool $all): void
{
    $groups = [];
    foreach ($records as $r) {
        $g = &$groups[$r['pop']];
        $g['n'] = ($g['n'] ?? 0) + 1;
        $g['hit'] = ($g['hit'] ?? 0) + (int) $r['hit'];
        $g['t3'] = ($g['t3'] ?? 0) + (int) ($r['rank'] !== null && $r['rank'] <= 3);
        unset($g);
    }
    $perfect = count(array_filter($groups, static fn(array $g): bool => $g['hit'] === $g['n']));
    $shown = array_filter($groups, static fn(array $g): bool => $all || $g['hit'] < $g['n']);
    uasort($shown, static fn(array $a, array $b): int => ($b['n'] - $b['hit']) <=> ($a['n'] - $a['hit']));
    echo paint('Patrones' . ($all ? '' : ' con fallos'), '1') . "\n";
    printf("  %s %6s %7s %7s %7s\n", pad('Patrón', 46), 'Filas', 'Exacto', 'Top-3', 'Fallos');
    foreach ($shown as $label => $g) {
        $miss = $g['n'] - $g['hit'];
        printf("  %s %6d %s %s %s\n", pad((string) $label, 46), $g['n'], pct($g['hit'], $g['n']), pct($g['t3'], $g['n']), $miss === 0 ? ' ' . paint('    0', '32') : paint(sprintf('%6d', $miss), '31'));
    }
    if (!$all) {
        printf("  (%d patrones sin ningún fallo; --all los muestra)\n", $perfect);
    }
    echo "\n";
}

/**
 * Cierra el informe: una tabla corta con la puntería de la primera sugerencia
 * y, con --compare, su variación frente a la base en las mismas filas.
 *
 * @param array<string, list<array<string, mixed>>> $byGroup
 * @param array{groups?: array<string, array<string, int>>, lost?: int, won?: int} $comparison
 */
function finalSummary(array $byGroup, array $comparison, ?string $baseline): void
{
    $names = [
        'multilingual/principal' => 'MULTILINGÜE (cifra a vigilar)',
        'multilingual/errores' => 'Errores conocidos',
        'multilingual/pedidos' => 'Casos pedidos',
        'multilingual/ambiguo' => 'Lecturas ambiguas',
        'es/secundario' => 'Solo Spanish',
        'default/secundario' => 'Parser por defecto (NPI)',
    ];
    $line = str_repeat('=', 86);
    $compare = $comparison !== [];
    $bar = static function (int $part, int $total): string {
        $filled = $total === 0 ? 0 : (int) floor(20 * $part / $total);

        return str_repeat('█', $filled) . str_repeat('░', 20 - $filled);
    };
    echo paint($line, '1') . "\n" . paint('RESUMEN: ¿acierta la primera sugerencia?', '1') . "\n\n";
    printf('  %s %7s %7s %8s  %s %8s', pad('', 30), 'Filas', 'Fallos', 'Exacta', pad('', 20), 'Top-3');
    echo $compare ? sprintf("  %8s %10s %10s\n", 'Antes', 'Cambio', 'Cambio top3') : "\n";
    $first = true;
    foreach ($names as $key => $name) {
        if (!isset($byGroup[$key])) {
            continue;
        }
        $records = $byGroup[$key];
        $n = count($records);
        $hits = count(array_filter($records, static fn(array $r): bool => $r['hit']));
        $top3 = count(array_filter($records, static fn(array $r): bool => $r['rank'] !== null && $r['rank'] <= 3));
        $text = sprintf('  %s %7d %7d %s  %s %s', pad($name, 30), $n, $n - $hits, pct($hits, $n), $bar($hits, $n), pct($top3, $n));
        $g = $comparison['groups'][$key] ?? null;
        if ($g !== null && $g['n'] > 0) {
            $delta = 100 * ($g['now'] - $g['before']) / $g['n'];
            $delta3 = 100 * ($g['now3'] - $g['before3']) / $g['n'];
            $color = static fn(float $d, string $t): string => paint($t, $d > 0.0004 ? '32;1' : ($d < -0.0004 ? '31;1' : '2'));
            $text .= sprintf('  %s %s %s', pct($g['before'], $g['n']), $color($delta, sprintf('%+7.2f pp', $delta)), $color($delta3, sprintf('%+8.2f pp', $delta3)));
        } elseif ($compare) {
            $text .= '  ' . paint('sin filas comparables', '2');
        }
        echo $first ? paint($text, '1') . "\n  " . str_repeat('-', 84) . "\n" : $text . "\n";
        $first = false;
    }
    echo "\n  Exacta: nombre, apellido y reparto de apellidos coinciden con lo esperado.\n";
    echo "  Top-3:  la lectura correcta está entre las tres primeras sugerencias.\n";
    if (!$compare) {
        echo $baseline === null ? "\n  Para saber si mejora: guarda una base con --save=base.jsonl y compara con --compare=base.jsonl.\n" : '';
        echo paint($line, '1') . "\n";

        return;
    }
    echo "  Antes y Cambio usan solo filas comparables. Exacta y Top-3 incluyen las filas nuevas.\n";
    $lost = $comparison['lost'] ?? 0;
    $won = $comparison['won'] ?? 0;
    $verdict = match (true) {
        $lost > 0 && $won > $lost => paint('MEJORA NETA CON REGRESIONES', '33;1'),
        $lost > 0 => paint('EMPEORA', '31;1'),
        $won > 0 => paint('MEJORA', '32;1'),
        default => paint('SIN CAMBIOS', '1'),
    };
    printf("\n  Dejan de acertar: %d   Pasan a acertar: %d   Neto: %+d\n", $lost, $won, $won - $lost);
    echo '  VEREDICTO: ' . $verdict . "\n" . paint($line, '1') . "\n";
}

// ---------------------------------------------------------- guardar / comparar

/**
 * @param array<string, array<string, mixed>> $rows clave => registro
 */
function saveRun(string $file, int $seed, int $count, array $rows): void
{
    $output = new SplFileObject($file, 'w');
    $write = static function (array $row) use ($output, $file): void {
        $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        if ($output->fwrite($line) !== strlen($line)) {
            throw new RuntimeException("Escritura incompleta en $file. Descarta esta referencia.");
        }
    };
    $write(['type' => 'header', 'seed' => $seed, 'count' => $count, 'rows' => count($rows)]);
    foreach ($rows as $row) {
        $write($row);
    }
    printf("Guardado %s (%d filas).\n", $file, count($rows));
}

/**
 * @param array<string, array<string, mixed>> $rows
 */
function compareRun(string $file, int $seed, int $count, array $rows, bool $all, array &$summary): int
{
    if (!is_file($file)) {
        fwrite(STDERR, "No existe $file\n");
        return 2;
    }
    $input = new SplFileObject($file);
    $header = json_decode($input->fgets(), true, 512, JSON_THROW_ON_ERROR);
    if (($header['type'] ?? null) !== 'header' || $header['seed'] !== $seed || $header['count'] !== $count) {
        fwrite(STDERR, sprintf("%s se guardó con seed %s y count %s; esta ejecución usa %d y %d. Vuelve a guardarla o pásalos igual.\n", $file, $header['seed'] ?? '?', $header['count'] ?? '?', $seed, $count));
        return 2;
    }
    $changes = $groups = $confidentErrors = [];
    $onlyBefore = $changedTarget = $matched = $lost = 0;
    while (!$input->eof()) {
        $line = trim($input->fgets());
        if ($line === '') {
            continue;
        }
        $before = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $key = $before['p'] . '|' . $before['pop'] . '|' . $before['in'];
        if (!isset($rows[$key])) {
            ++$onlyBefore;
            continue;
        }
        $row = $rows[$key];
        ++$matched;
        if ($before['exp'] !== $row['exp'] || $before['expsur'] !== $row['expsur']) {
            ++$changedTarget;
            continue;
        }
        // El histórico puede repetir filas de la muestra principal.
        $group = $row['p'] . '/' . $row['group'];
        $groups[$group] ??= ['n' => 0, 'lost' => 0, 'won' => 0, 'now' => 0, 'before' => 0, 'now3' => 0, 'before3' => 0];
        ++$groups[$group]['n'];
        $groups[$group]['now'] += (int) $row['hit'];
        $groups[$group]['before'] += (int) $before['hit'];
        $groups[$group]['now3'] += (int) ($row['rank'] !== null && $row['rank'] <= 3);
        $groups[$group]['before3'] += (int) (($before['rank'] ?? null) !== null && $before['rank'] <= 3);
        if (!$before['hit'] && ($before['confidence'] ?? 0) >= 0.9) {
            $confidentErrors[labelledInput($row)] = match (true) {
                $row['hit'] => 'fixed',
                $row['confidence'] === null => 'unknown',
                $row['confidence'] < 0.9 => 'lower',
                default => 'high',
            };
        }
        if ($before['hit'] !== $row['hit']) {
            ++$groups[$group][$row['hit'] ? 'won' : 'lost'];
            $lost += (int) !$row['hit'];
            $changes[(int) $row['hit']][] = [$before, $row];
        }
    }
    if (isset($header['rows']) && $header['rows'] !== $matched + $onlyBefore) {
        fwrite(STDERR, "El número de filas de $file no coincide con su cabecera. Vuelve a generar la referencia.\n");
        return 2;
    }
    echo paint('Comparación con ' . $file, '1') . "\n";
    printf("  %-26s %11s %10s %10s\n", 'Grupo', 'Comparables', 'Ganados', 'Perdidos');
    foreach ($groups as $group => $g) {
        printf("  %-26s %11d %10d %10d\n", $group, $g['n'], $g['won'], $g['lost']);
    }
    if ($confidentErrors !== []) {
        $counts = array_count_values($confidentErrors);
        printf(
            "  Errores previos con confianza >= 90 %% (%d) | Correcciones %d | Siguen con confianza alta %d | Bajo el umbral %d | Sin estimación %d\n",
            count($confidentErrors),
            $counts['fixed'] ?? 0,
            $counts['high'] ?? 0,
            $counts['lower'] ?? 0,
            $counts['unknown'] ?? 0,
        );
    }
    $onlyNow = count($rows) - $matched;
    if ($onlyBefore || $onlyNow || $changedTarget) {
        printf("  Excluidas de la comparación: %d solo antes, %d solo ahora, %d con otra respuesta esperada.\n", $onlyBefore, $onlyNow, $changedTarget);
    }
    if ($groups === []) {
        fwrite(STDERR, "No hay filas comparables.\n");
        return 2;
    }

    $describe = static fn(array $r): string => json_encode([...$r['got'], $r['gotsur']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    foreach (['NUEVOS FALLOS (regresiones)', 'ARREGLADOS'] as $hit => $title) {
        $list = $changes[$hit] ?? [];
        if ($list === []) {
            continue;
        }
        echo "\n" . paint($title, $hit ? '32;1' : '31;1') . "\n";
        $limit = $all ? count($list) : ($hit ? 15 : 40);
        foreach (array_slice($list, 0, $limit) as [$before, $row]) {
            printf("  %s | %s | %s\n      antes %s\n      ahora %s\n", $row['in'], $row['p'], $row['pop'], $describe($before), $describe($row));
        }
        if (count($list) > $limit) {
            printf("  ... y %d más (--all para ver todos)\n", count($list) - $limit);
        }
    }
    $summary = ['groups' => $groups, 'lost' => $lost, 'won' => count($changes[1] ?? [])];
    echo $lost === 0 ? paint("Sin regresiones en las filas comparables.\n", '32;1') : paint("Hay regresiones.\n", '31;1');

    return $lost === 0 ? 0 : 1;
}

/**
 * @param array<string, array<string, mixed>> $rows
 * @param array<string, string> $kindLabels
 */
function writeMisses(string $file, array $rows, array $kindLabels): void
{
    $misses = array_filter($rows, static fn(array $r): bool => !$r['hit'] && $r['p'] === 'multilingual');
    if (str_ends_with($file, '.jsonl')) {
        $lines = [];
        foreach ($misses as $r) {
            $lines[$r['in']] = json_encode(['input' => $r['in'], 'given' => $r['exp'][0], 'middle' => $r['exp'][1], 'family' => $r['exp'][2], 'surnames' => $r['expsur']], JSON_UNESCAPED_UNICODE);
        }
        file_put_contents($file, implode("\n", $lines) . "\n");
        printf("Escritos %d fallos en %s.\n", count($lines), $file);
        return;
    }
    $out = ['# Fallos de Parser::multilingual() (' . count($misses) . ')', '# espera: nombre | apellido  surnames=[...]', ''];
    $byKind = [];
    foreach ($misses as $r) {
        $byKind[$r['kind']][] = $r;
    }
    uasort($byKind, static fn(array $a, array $b): int => count($b) <=> count($a));
    foreach ($byKind as $kind => $list) {
        $out[] = sprintf('## %s (%d)', $kindLabels[$kind] ?? $kind, count($list));
        foreach ($list as $r) {
            $exp = sprintf('%s | %s', $r['exp'][0], $r['exp'][2]) . ($r['expsur'] !== null ? '  surnames=' . json_encode($r['expsur'], JSON_UNESCAPED_UNICODE) : '');
            $got = sprintf('%s | %s', $r['got'][0], $r['got'][2]) . ($r['expsur'] !== null ? '  surnames=' . json_encode($r['gotsur'], JSON_UNESCAPED_UNICODE) : '');
            $out[] = "{$r['in']}\n  espera: $exp\n  da:     $got";
        }
        $out[] = '';
    }
    file_put_contents($file, implode("\n", $out) . "\n");
    printf("Escritos %d fallos en %s.\n", count($misses), $file);
}

// ---------------------------------------------------------------- ablación

/**
 * Vuelve a puntuar cada fila sin una señal o sin evidencias concretas.
 *
 * @param list<array{parser: string, label: string, group: string, rows: iterable<array<int, mixed>>}> $populations
 */
function ablate(array $populations, string $without, bool $all): void
{
    $variants = [];
    foreach (Scorer::signals() as $signal) {
        $variants[(new ReflectionClass($signal))->getShortName()] = new ScoringWeights([$signal::class]);
    }
    if ($without !== '') {
        $variants = $facts = [];
        $byName = array_column(Evidence::cases(), null, 'name');
        foreach (explode('+', $without) as $key) {
            $facts[] = $byName[$key] ?? throw new InvalidArgumentException($key);
            $variants[$key] = new ScoringWeights([], [$byName[$key]]);
        }
        $variants[$without] = new ScoringWeights([], $facts);
    }
    $parser = Parser::multilingual();
    printf("%s %7s %7s  %s\n", pad('Población', 46), 'Filas', 'Exacto', 'Cambio al desactivar (campos/exacto, ganados y perdidos)');
    foreach ($populations as $population) {
        if ($population['parser'] !== 'multilingual' || $population['group'] !== 'principal') {
            continue;
        }
        $fields = $won = $lost = array_fill_keys(array_keys($variants), 0);
        $total = $complete = 0;
        foreach (distinctRows($population['rows']) as $row) {
            [$input, $given, $middle, $family] = $row;
            $matches = static function (Interpretation $best) use ($given, $middle, $family, $row): array {
                $name = $best->name;
                $hit = $name->getFirstname() === $given && $name->getLastname() === $family
                    && ($middle === null || $name->getMiddlename() === $middle);
                return [(int) $hit, (int) ($hit && (!isset($row[4]) || $row[4] === $best->surnames))];
            };
            [$hit, $full] = $matches($parser->analyze($input)->best);
            ++$total;
            $complete += $full;
            foreach ($variants as $key => $weights) {
                [$changed, $strict] = $matches($parser->analyze($input, $weights)->best);
                $fields[$key] += $changed - $hit;
                if ($strict !== $full) {
                    $won[$key] += $strict;
                    $lost[$key] += $full;
                    if ($all) {
                        printf("  %s %s | %s | %s\n", $strict ? '+' : '-', $key, $population['label'], $input);
                    }
                }
            }
        }
        printf('%s %7d %7d ', pad($population['label'], 46), $total, $complete);
        foreach ($fields as $key => $change) {
            if ($change || $won[$key] || $lost[$key]) {
                printf(' %s %+d/%+d (+%d -%d)', $key, $change, $won[$key] - $lost[$key], $won[$key], $lost[$key]);
            }
        }
        echo "\n";
    }
}

// ------------------------------------------------------------------- main

$options = readOptions(array_slice($argv ?? [], 1));
if ($options['help']) {
    echo substr(explode('*/', (string) file_get_contents(__FILE__), 2)[0], 6) . "*/\n";
    exit(0);
}
$populations = populations($options['seed'], $options['count'], $options['parser']);
if ($options['ablate'] || $options['without'] !== '') {
    ablate($populations, $options['without'], $options['all']);
    exit(0);
}

$started = hrtime(true);
printf("Seed %d, %d filas por patrón.\n\n", $options['seed'], $options['count']);
/** @var array<string, array<string, mixed>> $all */
$all = [];
/** @var array<string, list<array<string, mixed>>> $byGroup */
$byGroup = [];
$parsers = [];
foreach ($populations as $population) {
    $parserName = $population['parser'];
    $parsers[$parserName] ??= makeParser($parserName);
    foreach (distinctRows($population['rows']) as $row) {
        $record = evaluateRow($parsers[$parserName], $parserName, $population['label'], $row);
        $record['group'] = $population['group'];
        $byGroup[$parserName . '/' . $population['group']][] = $record;
    }
}

$titles = [
    'multilingual/principal' => 'Parser::multilingual(): patrones generados, estructuras, regresiones y contrastes (cifra principal)',
    'multilingual/errores' => 'Parser::multilingual(): errores conocidos de tools/errors.jsonl (sube al arreglarlos)',
    'multilingual/ambiguo' => 'Parser::multilingual(): lecturas que la cadena no determina (aparte)',
    'multilingual/pedidos' => 'Parser::multilingual(): casos pedidos con su reparto exacto (aparte)',
    'es/secundario' => 'Parser solo Spanish: para comparar entre ejecuciones (los patrones no se generaron para él)',
    'default/secundario' => 'new Parser(): corpus NPI',
];
foreach ($titles as $key => $title) {
    if (!isset($byGroup[$key])) {
        continue;
    }
    if ($key === 'multilingual/principal') {
        [$byGroup[$key], $reserved] = calibrate($byGroup[$key], $parsers['multilingual']);
    }
    foreach ($byGroup[$key] as $record) {
        $all[$record['p'] . '|' . $record['pop'] . '|' . $record['in']] = $record;
    }
    summarise($title, $byGroup[$key], $kindLabels);
    if ($key === 'multilingual/principal') {
        byScript($byGroup[$key]);
        reliability($reserved);
        if ($options['diagnose']) {
            diagnose($byGroup[$key], $reserved);
        }
        patternTable($byGroup[$key], $options['all']);
    } elseif ($key === 'multilingual/pedidos') {
        foreach ($byGroup[$key] as $r) {
            if (!$r['hit']) {
                printf("  %s %s\n      da %s %s | espera %s %s\n", paint('FALLA', '31'), $r['in'], $r['got'][0], json_encode($r['gotsur'], JSON_UNESCAPED_UNICODE), $r['exp'][0], json_encode($r['expsur'], JSON_UNESCAPED_UNICODE));
            }
        }
        echo "\n";
    }
}

$status = 0;
/** @var array{groups?: array<string, array<string, int>>, lost?: int, won?: int} $comparison */
$comparison = [];
if ($options['misses'] !== null) {
    writeMisses($options['misses'], $all, $kindLabels);
}
if ($options['compare'] !== null) {
    $status = compareRun($options['compare'], $options['seed'], $options['count'], $all, $options['all'], $comparison);
}
if ($options['save'] !== null) {
    saveRun($options['save'], $options['seed'], $options['count'], $all);
}
finalSummary($byGroup, $comparison, $options['compare']);
printf("Tiempo %.1f s, memoria máxima %.1f MiB.\n", (hrtime(true) - $started) / 1e9, memory_get_peak_usage(true) / 1048576);
exit($status);
