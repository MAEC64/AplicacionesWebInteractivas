<?php
/**
 * Reporte PDF del dashboard de calificaciones, generado con DomPDF.
 *
 * Uso:
 *   GET  pdf.php                       → usa data.json de esta carpeta, sin filtros
 *   GET  pdf.php?grupo=Grupo%20B&umbral=80
 *   POST pdf.php (desde index.html)    → recibe filtros y, opcionalmente, el JSON cargado en pantalla
 *
 * Parámetros: grupo, genero, edad, umbral (0-100, por defecto 70), q (búsqueda),
 *             orden (columna), dir (asc|desc), ver=1 (mostrar en el navegador en vez de descargar),
 *             datos (JSON con la misma estructura que data.json; solo por POST).
 */
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

date_default_timezone_set('America/Mexico_City');
setlocale(LC_COLLATE, 'es_MX.UTF-8', 'es_ES.UTF-8', 'C.UTF-8');

use Dompdf\Dompdf;
use Dompdf\Options;

/* ---------- Colores (mismos que el dashboard en modo claro) ---------- */
const S1 = '#257de0';     // aprobados / valor principal
const S2 = '#f47230';     // por debajo del umbral
const TEXT1 = '#191919';
const TEXT2 = '#666666';
const GRID = '#e7e7e7';
const AXIS = '#c2c2c2';
const FONT = 'DejaVu Sans';

/* ---------- Utilidades ---------- */
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function num($v): ?float
{
    if (is_int($v) || is_float($v)) return is_finite((float) $v) ? (float) $v : null;
    if (is_string($v) && is_numeric(trim($v))) return (float) $v;
    return null;
}

function fmt(?float $v, int $d = 1): string
{
    if ($v === null || !is_finite($v)) return '—';
    $s = number_format($v, $d, '.', ',');
    return $d > 0 ? rtrim(rtrim($s, '0'), '.') : $s;
}

function pct(?float $v, int $d = 1): string { return $v === null ? '—' : fmt($v, $d) . '%'; }

function mean(array $a): ?float { return $a ? array_sum($a) / count($a) : null; }

function median(array $a): ?float
{
    if (!$a) return null;
    sort($a);
    $n = count($a); $m = intdiv($n, 2);
    return $n % 2 ? $a[$m] : ($a[$m - 1] + $a[$m]) / 2;
}

function fechaCorta(string $iso): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m)) return $iso;
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return $m[3] . ' ' . ($meses[(int) $m[2] - 1] ?? $m[2]) . ' ' . $m[1];
}

function sinAcentos(string $s): string
{
    $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    return strtolower($t === false ? $s : $t);
}

function fail(string $msg): never
{
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit($msg);
}

/* ---------- 1. Datos ---------- */
$raw = isset($_POST['datos']) && trim((string) $_POST['datos']) !== ''
    ? (string) $_POST['datos']
    : @file_get_contents(__DIR__ . '/data.json');
if ($raw === false) fail('No se encontró data.json junto a pdf.php.');

$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['puntos']) || !is_array($data['puntos'])) {
    fail('No se pudieron leer los datos: el JSON debe tener una lista "puntos".');
}

$titulo = (string) ($data['titulo'] ?? 'Dashboard de calificaciones');
$unidad = (string) ($data['unidad'] ?? '');
$todos = [];
foreach ($data['puntos'] as $i => $p) {
    if (!is_array($p) || num($p['total'] ?? null) === null) continue;
    $todos[] = [
        'etiqueta' => (string) ($p['etiqueta'] ?? 'Alumno ' . ($i + 1)),
        'categoria' => (string) ($p['categoria'] ?? 'Sin grupo'),
        'edad' => num($p['edad'] ?? null),
        'genero' => (string) ($p['genero'] ?? ''),
        'total' => num($p['total']),
        'asistencia' => num($p['asistencia'] ?? null),
        'faltas' => num($p['faltas'] ?? null),
        'tareas_entregadas' => num($p['tareas_entregadas'] ?? null) ?? 0.0,
        'tareas_totales' => num($p['tareas_totales'] ?? null) ?? 0.0,
        'fecha_registro' => (string) ($p['fecha_registro'] ?? ''),
    ];
}

/* ---------- 2. Filtros ---------- */
$req = $_POST + $_GET;
$f = [
    'grupo' => trim((string) ($req['grupo'] ?? '')),
    'genero' => trim((string) ($req['genero'] ?? '')),
    'edad' => trim((string) ($req['edad'] ?? '')),
    'q' => trim((string) ($req['q'] ?? '')),
];
$umbral = num($req['umbral'] ?? null);
$umbral = ($umbral === null || $umbral < 0 || $umbral > 100) ? 70.0 : $umbral;

$filas = array_values(array_filter($todos, fn($p) =>
    ($f['grupo'] === '' || $p['categoria'] === $f['grupo']) &&
    ($f['genero'] === '' || $p['genero'] === $f['genero']) &&
    ($f['edad'] === '' || (string) $p['edad'] === $f['edad'] || fmt($p['edad'], 0) === $f['edad'])
));
$filtrado = $f['grupo'] !== '' || $f['genero'] !== '' || $f['edad'] !== '';
$aprobado = fn(array $p): bool => $p['total'] >= $umbral;

/* ---------- 3. Estadísticas ---------- */
function stats(array $rows, callable $aprobado): array
{
    $tot = array_column($rows, 'total');
    $ent = array_sum(array_column($rows, 'tareas_entregadas'));
    $tt = array_sum(array_column($rows, 'tareas_totales'));
    $n = count($rows);
    $aprob = count(array_filter($rows, $aprobado));
    $max = $tot ? max($tot) : null;
    return [
        'n' => $n,
        'prom' => mean($tot),
        'med' => median($tot),
        'min' => $tot ? min($tot) : null,
        'max' => $max,
        'aprob' => $aprob,
        'aprobPct' => $n ? $aprob / $n * 100 : null,
        'asis' => mean(array_values(array_filter(array_column($rows, 'asistencia'), fn($v) => $v !== null))),
        'faltas' => mean(array_values(array_filter(array_column($rows, 'faltas'), fn($v) => $v !== null))),
        'tareasPct' => $tt ? $ent / $tt * 100 : null,
        'tareasProm' => $n ? $ent / $n : null,
        'tareasTot' => $n ? (int) round($tt / $n) : null,
        'mejores' => array_values(array_map(fn($p) => $p['etiqueta'], array_filter($rows, fn($p) => $p['total'] === $max))),
        'grupos' => count(array_unique(array_column($rows, 'categoria'))),
    ];
}

function porGrupo(array $rows, callable $aprobado): array
{
    $g = [];
    foreach ($rows as $p) $g[$p['categoria']][] = $p;
    uksort($g, fn($a, $b) => strcoll((string) $a, (string) $b));
    $out = [];
    foreach ($g as $name => $ps) $out[] = ['name' => (string) $name] + stats($ps, $aprobado);
    return $out;
}

$k = stats($filas, $aprobado);
$kAll = stats($todos, $aprobado);
$grupos = porGrupo($filas, $aprobado);

/* ---------- 4. Gráficas en SVG (DomPDF no ejecuta JavaScript) ---------- */
final class Svg
{
    private array $parts = [];
    public function __construct(public int $w, public int $h) {}
    private static function n(float $v): string { return sprintf('%.2F', $v); }
    public function line(float $x1, float $y1, float $x2, float $y2, string $c, float $sw = 1, float $op = 1): void
    {
        $this->parts[] = sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="%s" stroke-width="%s" stroke-opacity="%s"/>',
            self::n($x1), self::n($y1), self::n($x2), self::n($y2), $c, self::n($sw), self::n($op));
    }
    public function text(float $x, float $y, string $s, string $anchor = 'start', float $size = 9, string $c = TEXT2, bool $bold = false): void
    {
        $this->parts[] = sprintf('<text x="%s" y="%s" text-anchor="%s" font-family="%s" font-size="%s" font-weight="%s" fill="%s">%s</text>',
            self::n($x), self::n($y), $anchor, FONT, self::n($size), $bold ? 'bold' : 'normal', $c, htmlspecialchars($s, ENT_XML1, 'UTF-8'));
    }
    public function rect(float $x, float $y, float $w, float $h, string $fill): void
    {
        if ($w <= 0 || $h <= 0) return;
        $this->parts[] = sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s"/>', self::n($x), self::n($y), self::n($w), self::n($h), $fill);
    }
    public function path(string $d, string $fill): void
    {
        if ($d !== '') $this->parts[] = sprintf('<path d="%s" fill="%s"/>', $d, $fill);
    }
    public function circle(float $cx, float $cy, float $r, string $fill, string $stroke = '#ffffff', float $sw = 1.5): void
    {
        $this->parts[] = sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s" stroke="%s" stroke-width="%s"/>',
            self::n($cx), self::n($cy), self::n($r), $fill, $stroke, self::n($sw));
    }
    /** Columna con extremo superior redondeado (base recta). */
    public static function col(float $x, float $y, float $w, float $h, float $r = 3): string
    {
        if ($w <= 0 || $h <= 0) return '';
        $r = min($r, $w / 2, $h);
        $n = fn($v) => self::n($v);
        return "M{$n($x)},{$n($y + $h)}V{$n($y + $r)}Q{$n($x)},{$n($y)} {$n($x + $r)},{$n($y)}H{$n($x + $w - $r)}Q{$n($x + $w)},{$n($y)} {$n($x + $w)},{$n($y + $r)}V{$n($y + $h)}Z";
    }
    /** Barra horizontal con extremo derecho redondeado. */
    public static function row(float $x, float $y, float $w, float $h, float $r = 3): string
    {
        if ($w <= 0 || $h <= 0) return '';
        $r = min($r, $h / 2, $w);
        $n = fn($v) => self::n($v);
        return "M{$n($x)},{$n($y)}H{$n($x + $w - $r)}Q{$n($x + $w)},{$n($y)} {$n($x + $w)},{$n($y + $r)}V{$n($y + $h - $r)}Q{$n($x + $w)},{$n($y + $h)} {$n($x + $w - $r)},{$n($y + $h)}H{$n($x)}Z";
    }
    public function yGrid(array $ticks, callable $y, float $x0, float $x1, callable $label): void
    {
        foreach ($ticks as $i => $v) {
            $yy = $y($v);
            $this->line($x0, $yy, $x1, $yy, $i === 0 ? AXIS : GRID, 0.75);
            $this->text($x0 - 5, $yy + 3, $label($v), 'end', 8);
        }
    }
    public function empty(): void { $this->text($this->w / 2, $this->h / 2, 'Sin datos con los filtros actuales', 'middle', 10); }
    public function dataUri(): string
    {
        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">%s</svg>',
            $this->w, $this->h, $this->w, $this->h, implode('', $this->parts));
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}

const CW = 340;   // ancho de cada gráfica (px)
const CH = 210;   // alto

function niceStep(float $range, int $count): float
{
    $raw = $range / $count;
    $p = 10 ** floor(log10($raw));
    $f = $raw / $p;
    return ($f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 2.5 ? 2.5 : ($f <= 5 ? 5 : 10)))) * $p;
}

// 1) Calificación promedio por grupo
function chartGrupos(array $G, ?float $general): Svg
{
    $s = new Svg(CW, CH);
    if (!$G) { $s->empty(); return $s; }
    $m = ['l' => 28, 'r' => 6, 't' => 16, 'b' => 20];
    $pw = CW - $m['l'] - $m['r']; $ph = CH - $m['t'] - $m['b'];
    $y = fn($v) => $m['t'] + $ph - ($v / 100) * $ph;
    $s->yGrid([0, 25, 50, 75, 100], $y, $m['l'], CW - $m['r'], fn($v) => (string) $v);
    if ($general !== null) $s->line($m['l'], $y($general), CW - $m['r'], $y($general), TEXT2, 0.75, 0.8);
    $band = $pw / count($G); $bw = min(20, $band * 0.55);
    foreach ($G as $i => $g) {
        $cx = $m['l'] + $band * $i + $band / 2; $top = $y($g['prom']);
        $s->path(Svg::col($cx - $bw / 2, $top, $bw, $y(0) - $top), S1);
        $label = fmt($g['prom']);
        $s->rect($cx - strlen($label) * 3 - 2, $top - 13, strlen($label) * 6 + 4, 10, '#ffffff');
        $s->text($cx, $top - 5, $label, 'middle', 8, TEXT1, true);
        $name = $band >= 48 ? $g['name'] : preg_replace('/^grupo\s+/i', '', $g['name']);
        $s->text($cx, CH - $m['b'] + 13, mb_strimwidth($name, 0, 12, '…'), 'middle', 8);
    }
    return $s;
}

// 2) Distribución de calificaciones (apilada: aprobados / por debajo)
function chartHist(array $rows, float $u, callable $aprobado): Svg
{
    $s = new Svg(CW, CH);
    if (!$rows) { $s->empty(); return $s; }
    $minV = min(min(array_column($rows, 'total')), $u);
    $start = (int) max(0, min(95, floor($minV / 5) * 5));
    $bins = [];
    for ($b = $start; $b < 100; $b += 5) $bins[] = ['lo' => $b, 'hi' => $b + 5, 'pass' => 0, 'fail' => 0];
    foreach ($rows as $p) {
        $i = (int) max(0, min(count($bins) - 1, floor((min($p['total'], 99.999) - $start) / 5)));
        $aprobado($p) ? $bins[$i]['pass']++ : $bins[$i]['fail']++;
    }
    $maxC = max(1, max(array_map(fn($b) => $b['pass'] + $b['fail'], $bins)));
    $step = max(1, niceStep($maxC, 4)); $top = ceil($maxC / $step) * $step;
    $ticks = []; for ($v = 0; $v <= $top + 1e-9; $v += $step) $ticks[] = $v;
    $m = ['l' => 26, 'r' => 6, 't' => 24, 'b' => 20];
    $pw = CW - $m['l'] - $m['r']; $ph = CH - $m['t'] - $m['b'];
    $x = fn($v) => $m['l'] + (($v - $start) / (100 - $start)) * $pw;
    $y = fn($v) => $m['t'] + $ph - ($v / $top) * $ph;
    $s->yGrid($ticks, $y, $m['l'], CW - $m['r'], fn($v) => fmt((float) $v, 0));
    $band = $pw / count($bins);
    foreach ($bins as $i => $b) {
        $x0 = $x($b['lo']) + 1; $w = $x($b['hi']) - $x($b['lo']) - 2;
        $segs = array_values(array_filter([[$b['pass'], S1], [$b['fail'], S2]], fn($sg) => $sg[0] > 0));
        $cur = $y(0);
        foreach ($segs as $j => [$n, $c]) {
            $hgt = ($n / $top) * $ph - ($j > 0 ? 1.5 : 0);
            $yTop = $cur - ($j > 0 ? 1.5 : 0) - $hgt;
            $s->path(Svg::col($x0, $yTop, $w, $hgt, $j === count($segs) - 1 ? 3 : 0), $c);
            $cur = $yTop;
        }
        $total = $b['pass'] + $b['fail'];
        if ($total) $s->text($x0 + $w / 2, $cur - 4, (string) $total, 'middle', 8, TEXT1, true);
        $label = $b['hi'] === 100 ? "{$b['lo']}–100" : $b['lo'] . '–' . ($b['hi'] - 1);
        if ($band >= 36) $s->text($x0 + $w / 2, CH - $m['b'] + 13, $label, 'middle', 7.5);
        elseif ($i % 2 === 0) $s->text($x0 + $w / 2, CH - $m['b'] + 13, (string) $b['lo'], 'middle', 7.5);
    }
    if ($u > $start && $u < 100) {
        $ux = $x($u);
        $s->line($ux, $m['t'] - 4, $ux, $y(0), TEXT2, 0.75);
        $right = $ux > CW - 70;
        $s->text($right ? $ux - 3 : $ux + 3, $m['t'] - 12, 'Umbral ' . fmt($u), $right ? 'end' : 'start', 8);
    }
    return $s;
}

// 3) Asistencia vs. calificación
function chartScatter(array $rows, float $u, callable $aprobado, ?float &$r): Svg
{
    $s = new Svg(CW, CH);
    $pts = array_values(array_filter($rows, fn($p) => $p['asistencia'] !== null));
    $r = null; $a = $b = 0.0;
    if (count($pts) > 2) {
        $xs = array_column($pts, 'asistencia'); $ys = array_column($pts, 'total');
        $mx = mean($xs); $my = mean($ys); $sxy = $sxx = $syy = 0.0;
        foreach ($pts as $p) {
            $sxy += ($p['asistencia'] - $mx) * ($p['total'] - $my);
            $sxx += ($p['asistencia'] - $mx) ** 2;
            $syy += ($p['total'] - $my) ** 2;
        }
        if ($sxx > 0 && $syy > 0) { $r = $sxy / sqrt($sxx * $syy); $b = $sxy / $sxx; $a = $my - $b * $mx; }
    }
    if (!$pts) { $s->empty(); return $s; }
    $xs = array_column($pts, 'asistencia'); $ys = array_column($pts, 'total');
    $x0 = max(0, floor(min($xs) / 10) * 10); $x1 = max(100, ceil(max($xs) / 10) * 10);
    $y0 = max(0, floor(min(min($ys), $u) / 10) * 10); $y1 = max(100, ceil(max($ys) / 10) * 10);
    $m = ['l' => 34, 'r' => 10, 't' => 20, 'b' => 30];
    $pw = CW - $m['l'] - $m['r']; $ph = CH - $m['t'] - $m['b'];
    $X = fn($v) => $m['l'] + (($v - $x0) / (($x1 - $x0) ?: 1)) * $pw;
    $Y = fn($v) => $m['t'] + $ph - (($v - $y0) / (($y1 - $y0) ?: 1)) * $ph;
    $yt = []; for ($v = $y0; $v <= $y1; $v += 10) $yt[] = $v;
    $s->yGrid($yt, $Y, $m['l'], CW - $m['r'], fn($v) => fmt((float) $v, 0));
    for ($v = $x0; $v <= $x1; $v += 10) $s->text($X($v), CH - $m['b'] + 12, fmt((float) $v, 0) . '%', 'middle', 7.5);
    $s->text($m['l'] + $pw / 2, CH - 3, 'Asistencia', 'middle', 8);
    $s->text(2, 8, 'Calificación', 'start', 7.5);
    if ($u > $y0 && $u < $y1) {
        $s->line($m['l'], $Y($u), CW - $m['r'], $Y($u), TEXT2, 0.75, 0.8);
    }
    if ($r !== null) {
        $xa = min($xs); $xb = max($xs);
        $s->line($X($xa), $Y($a + $b * $xa), $X($xb), $Y($a + $b * $xb), TEXT1, 1.2, 0.45);
    }
    usort($pts, fn($p, $q) => (int) $aprobado($q) <=> (int) $aprobado($p));   // por debajo del umbral, encima
    foreach ($pts as $p) $s->circle($X($p['asistencia']), $Y($p['total']), 3.2, $aprobado($p) ? S1 : S2);
    if ($u > $y0 && $u < $y1) {
        $s->rect(CW - $m['r'] - 52, $Y($u) - 11, 52, 9, '#ffffff');
        $s->text(CW - $m['r'] - 1, $Y($u) - 4, 'Umbral ' . fmt($u), 'end', 7.5);
    }
    return $s;
}

// 4) Aprobados por grupo (barras 100% apiladas)
function chartAprob(array $G): Svg
{
    $H = (int) max(120, min(CH, 30 + count($G) * 30));
    $s = new Svg(CW, $H);
    if (!$G) { $s->empty(); return $s; }
    $m = ['l' => 50, 'r' => 34, 't' => 4, 'b' => 18];
    $pw = CW - $m['l'] - $m['r']; $ph = $H - $m['t'] - $m['b'];
    $x = fn($v) => $m['l'] + ($v / 100) * $pw;
    foreach ([0, 25, 50, 75, 100] as $v) {
        $s->line($x($v), $m['t'], $x($v), $m['t'] + $ph, $v === 0 ? AXIS : GRID, 0.75);
        $s->text($x($v), $H - $m['b'] + 12, $v . '%', 'middle', 7.5);
    }
    $band = $ph / count($G); $bh = min(16, $band * 0.6);
    foreach ($G as $i => $g) {
        $yy = $m['t'] + $band * $i + ($band - $bh) / 2;
        $fail = $g['n'] - $g['aprob']; $pPass = $g['aprob'] / $g['n'] * 100;
        $both = $g['aprob'] > 0 && $fail > 0;
        $s->text($m['l'] - 6, $yy + $bh / 2 + 3, mb_strimwidth($g['name'], 0, 11, '…'), 'end', 8);
        if ($g['aprob']) {
            $w = $x($pPass) - $m['l'] - ($both ? 0.75 : 0);
            $s->path($both ? Svg::row($m['l'], $yy, $w, $bh, 0) : Svg::row($m['l'], $yy, $w, $bh), S1);
            if ($w >= 20) $s->text($m['l'] + 4, $yy + $bh / 2 + 3, (string) $g['aprob'], 'start', 8, '#ffffff', true);
        }
        if ($fail) {
            $xs = $x($pPass) + ($both ? 0.75 : 0); $w = $x(100) - $xs;
            $s->path(Svg::row($xs, $yy, $w, $bh), S2);
            if ($w >= 20) $s->text($xs + 4, $yy + $bh / 2 + 3, (string) $fail, 'start', 8, '#ffffff', true);
        }
        $s->text($x(100) + 4, $yy + $bh / 2 + 3, fmt($pPass, 0) . '%', 'start', 8, TEXT1, true);
    }
    return $s;
}

$r = null;
$svgGrupos = chartGrupos($grupos, mean(array_column($todos, 'total')));
$svgHist = chartHist($filas, $umbral, $aprobado);
$svgScatter = chartScatter($filas, $umbral, $aprobado, $r);
$svgAprob = chartAprob($grupos);
$fuerza = $r === null ? '' : (abs($r) < 0.3 ? 'débil' : (abs($r) < 0.7 ? 'moderada' : 'fuerte'));

/* ---------- 5. Tabla de alumnos (búsqueda y orden iguales a la pantalla) ---------- */
$alumnos = $filas;
if ($f['q'] !== '') {
    $q = sinAcentos($f['q']);
    $alumnos = array_values(array_filter($alumnos, fn($p) =>
        str_contains(sinAcentos($p['etiqueta']), $q) || str_contains(sinAcentos($p['categoria']), $q)));
}
$ordenables = ['etiqueta', 'categoria', 'edad', 'genero', 'total', 'asistencia', 'faltas', 'tareas', 'fecha_registro', 'estado'];
$orden = in_array($req['orden'] ?? '', $ordenables, true) ? $req['orden'] : 'total';
$dir = ($req['dir'] ?? 'desc') === 'asc' ? 1 : -1;
$valor = fn(array $p) => match ($orden) {
    'tareas' => $p['tareas_totales'] ? $p['tareas_entregadas'] / $p['tareas_totales'] : 0,
    'estado' => $aprobado($p) ? 1 : 0,
    default => $p[$orden],
};
usort($alumnos, function ($a, $b) use ($valor, $dir) {
    $va = $valor($a); $vb = $valor($b);
    $c = is_string($va) || is_string($vb) ? strcoll((string) $va, (string) $vb) : ($va <=> $vb);
    return $c * $dir ?: strcoll($a['etiqueta'], $b['etiqueta']);
});

/* ---------- 6. Métricas ---------- */
$delta = function (?float $d, bool $subirEsBueno, string $unidad = '', int $dec = 1) use ($filtrado): string {
    if (!$filtrado || $d === null) return '';
    if (abs($d) < 0.05) return '<div class="delta flat">= igual que el total</div>';
    $bueno = ($d > 0) === $subirEsBueno;
    return sprintf('<div class="delta %s">%s %s%s vs. total</div>', $bueno ? 'good' : 'bad', $d > 0 ? '▲' : '▼', fmt(abs($d), $dec), $unidad);
};
$d = fn(?float $a, ?float $b) => ($a === null || $b === null) ? null : $a - $b;
$mejores = count($k['mejores']) > 1 ? $k['mejores'][0] . ' y ' . (count($k['mejores']) - 1) . ' más' : ($k['mejores'][0] ?? '—');

$filtrosTxt = [];
if ($f['grupo'] !== '') $filtrosTxt[] = $f['grupo'];
if ($f['genero'] !== '') $filtrosTxt[] = ['F' => 'Femenino', 'M' => 'Masculino'][$f['genero']] ?? $f['genero'];
if ($f['edad'] !== '') $filtrosTxt[] = $f['edad'] . ' años';
$filtrosTxt[] = 'aprobatoria ≥ ' . fmt($umbral);
if ($f['q'] !== '') $filtrosTxt[] = 'búsqueda "' . $f['q'] . '"';

$fechas = array_filter(array_column($todos, 'fecha_registro'));
sort($fechas);
$nG = count(array_unique(array_column($todos, 'categoria')));
$sub = [count($todos) . (count($todos) === 1 ? ' alumno' : ' alumnos'), $nG . ($nG === 1 ? ' grupo' : ' grupos')];
if ($unidad !== '') $sub[] = 'Unidad: ' . $unidad;
if ($fechas) $sub[] = 'Registros del ' . fechaCorta(reset($fechas)) . ' al ' . fechaCorta(end($fechas));

$legend = fn(bool $dots = false) => sprintf(
    '<div class="legend"><span class="sw%1$s" style="background:%2$s"></span>Aprobados (≥ %4$s) &nbsp;&nbsp; <span class="sw%1$s" style="background:%3$s"></span>Por debajo de %4$s</div>',
    $dots ? ' dot' : '', S1, S2, fmt($umbral));

/* ---------- 7. HTML para DomPDF (tablas, sin flex/grid ni JavaScript) ---------- */
ob_start();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?= h($titulo) ?></title>
<style>
  @page { margin: 14mm 12mm 16mm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: <?= TEXT1 ?>; }
  h1 { font-size: 16pt; margin: 0 0 2pt; }
  h2 { font-size: 10.5pt; margin: 0; }
  .sub, .note, .chart-sub, .muted { color: <?= TEXT2 ?>; }
  .sub { font-size: 8.5pt; margin: 0 0 2pt; }
  .filters { font-size: 8pt; color: <?= TEXT2 ?>; margin: 0 0 10pt; }
  table.grid { width: 100%; border-collapse: separate; border-spacing: 6pt; margin: 0 -6pt; }
  .card { border: 0.75pt solid #dcdcdc; border-radius: 6pt; padding: 8pt 9pt; vertical-align: top; }
  .label { font-size: 7.5pt; color: <?= TEXT2 ?>; }
  .value { font-size: 15pt; font-weight: bold; margin-top: 1pt; }
  .value small { font-size: 8pt; font-weight: normal; color: <?= TEXT2 ?>; }
  .hero .value { font-size: 34pt; margin: 4pt 0 2pt; }
  .note, .delta { font-size: 7.5pt; }
  .delta.good { color: #006c10; } .delta.bad { color: #b42a2b; } .delta.flat { color: <?= TEXT2 ?>; }
  .chart-sub { font-size: 7.5pt; margin: 1pt 0 0; }
  .legend { font-size: 7.5pt; color: <?= TEXT2 ?>; margin: 5pt 0 2pt; }
  .sw { display: inline-block; width: 7pt; height: 7pt; border-radius: 1.5pt; margin-right: 3pt; }
  .sw.dot { border-radius: 3.5pt; }
  .chart img { width: 100%; margin-top: 4pt; }
  table.data { width: 100%; border-collapse: collapse; font-size: 8pt; }
  table.data th { text-align: left; font-size: 7.5pt; color: <?= TEXT2 ?>; border-bottom: 0.75pt solid <?= AXIS ?>; padding: 4pt 5pt; }
  table.data td { border-bottom: 0.5pt solid <?= GRID ?>; padding: 3.5pt 5pt; }
  table.data .num { text-align: right; }
  table.data tfoot td { font-weight: bold; border-top: 0.75pt solid <?= AXIS ?>; border-bottom: none; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  .ok, .no { display: inline-block; width: 8pt; height: 8pt; border-radius: 4pt; color: #fff; font-size: 6pt; text-align: center; line-height: 8pt; margin-right: 3pt; }
  .ok { background: #0aac23; } .no { background: #dc3c3d; }
  .section { margin-top: 10pt; }
  .page-break { page-break-before: always; }
</style>
</head>
<body>
  <h1><?= h($titulo) ?></h1>
  <p class="sub"><?= h(implode(' · ', $sub)) ?></p>
  <p class="filters">Filtros: <?= h($filtrado ? implode(' · ', $filtrosTxt) : 'ninguno · ' . implode(' · ', $filtrosTxt)) ?></p>

  <!-- Métricas -->
  <table class="grid">
    <tr>
      <td class="card hero" rowspan="2" style="width:28%; vertical-align:middle">
        <div class="label">Calificación promedio</div>
        <div class="value"><?= fmt($k['prom']) ?> <small>/ 100</small></div>
        <?= $delta($d($k['prom'], $kAll['prom']), true, ' pts') ?>
        <div class="note"><?= $k['n'] ? 'Mediana ' . fmt($k['med']) . ' · rango ' . fmt($k['min']) . '–' . fmt($k['max']) : 'Sin alumnos con estos filtros' ?></div>
      </td>
      <td class="card" style="width:24%">
        <div class="label">Alumnos</div>
        <div class="value"><?= fmt((float) $k['n'], 0) ?></div>
        <div class="note"><?= $filtrado ? 'de ' . $kAll['n'] . ' en total' : 'en ' . $k['grupos'] . ($k['grupos'] === 1 ? ' grupo' : ' grupos') ?></div>
      </td>
      <td class="card" style="width:24%">
        <div class="label">Aprobados (≥ <?= fmt($umbral) ?>)</div>
        <div class="value"><?= pct($k['aprobPct'], 0) ?></div>
        <?= $delta($d($k['aprobPct'], $kAll['aprobPct']), true, ' pts', 0) ?>
        <div class="note"><?= $k['aprob'] ?> de <?= $k['n'] ?> alumnos</div>
      </td>
      <td class="card" style="width:24%">
        <div class="label">Asistencia promedio</div>
        <div class="value"><?= pct($k['asis']) ?></div>
        <?= $delta($d($k['asis'], $kAll['asis']), true, ' pts') ?>
      </td>
    </tr>
    <tr>
      <td class="card">
        <div class="label">Entrega de tareas</div>
        <div class="value"><?= pct($k['tareasPct']) ?></div>
        <?= $delta($d($k['tareasPct'], $kAll['tareasPct']), true, ' pts') ?>
        <div class="note"><?= $k['n'] ? fmt($k['tareasProm']) . ' de ' . $k['tareasTot'] . ' por alumno' : '' ?></div>
      </td>
      <td class="card">
        <div class="label">Faltas promedio</div>
        <div class="value"><?= fmt($k['faltas']) ?></div>
        <?= $delta($d($k['faltas'], $kAll['faltas']), false) ?>
        <div class="note">por alumno</div>
      </td>
      <td class="card">
        <div class="label">Calificación más alta</div>
        <div class="value"><?= fmt($k['max']) ?></div>
        <div class="note"><?= h($mejores) ?></div>
      </td>
    </tr>
  </table>

  <!-- Gráficas -->
  <table class="grid">
    <tr>
      <td class="card chart" style="width:50%">
        <h2>Calificación promedio por grupo</h2>
        <p class="chart-sub">Escala 0–100 · la línea gris marca el promedio general (<?= fmt($kAll['prom']) ?>)</p>
        <img src="<?= $svgGrupos->dataUri() ?>" alt="">
      </td>
      <td class="card chart" style="width:50%">
        <h2>Distribución de calificaciones</h2>
        <p class="chart-sub">Número de alumnos por rango de 5 puntos</p>
        <?= $legend() ?>
        <img src="<?= $svgHist->dataUri() ?>" alt="">
      </td>
    </tr>
    <tr>
      <td class="card chart">
        <h2>Asistencia vs. calificación</h2>
        <p class="chart-sub">Cada punto es un alumno<?= $r !== null ? ' · correlación ' . $fuerza . ' (r = ' . fmt($r, 2) . ')' : '' ?></p>
        <?= $legend(true) ?>
        <img src="<?= $svgScatter->dataUri() ?>" alt="">
      </td>
      <td class="card chart">
        <h2>Aprobados por grupo</h2>
        <p class="chart-sub">Alumnos por grupo · a la derecha, % de aprobados</p>
        <?= $legend() ?>
        <img src="<?= $svgAprob->dataUri() ?>" alt="">
      </td>
    </tr>
  </table>

  <!-- Resumen por grupo -->
  <div class="page-break"></div>
  <h2>Resumen por grupo</h2>
  <p class="chart-sub" style="margin-bottom:6pt">Promedios de los alumnos filtrados</p>
  <table class="data">
    <thead><tr>
      <th>Grupo</th><th class="num">Alumnos</th><th class="num">Promedio</th><th class="num">Mínimo</th><th class="num">Máximo</th>
      <th class="num">Asistencia</th><th class="num">Tareas</th><th class="num">Faltas prom.</th><th class="num">Aprobados</th>
    </tr></thead>
    <tbody>
    <?php if (!$grupos): ?>
      <tr><td colspan="9" class="muted">Sin datos con los filtros actuales</td></tr>
    <?php endif; foreach ($grupos as $g): ?>
      <tr>
        <td><?= h($g['name']) ?></td><td class="num"><?= $g['n'] ?></td><td class="num"><?= fmt($g['prom']) ?></td>
        <td class="num"><?= fmt($g['min']) ?></td><td class="num"><?= fmt($g['max']) ?></td><td class="num"><?= pct($g['asis']) ?></td>
        <td class="num"><?= pct($g['tareasPct']) ?></td><td class="num"><?= fmt($g['faltas']) ?></td>
        <td class="num"><?= $g['aprob'] ?> (<?= pct($g['aprobPct'], 0) ?>)</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <?php if (count($grupos) > 1): ?>
    <tfoot><tr>
      <td>Total</td><td class="num"><?= $k['n'] ?></td><td class="num"><?= fmt($k['prom']) ?></td><td class="num"><?= fmt($k['min']) ?></td>
      <td class="num"><?= fmt($k['max']) ?></td><td class="num"><?= pct($k['asis']) ?></td><td class="num"><?= pct($k['tareasPct']) ?></td>
      <td class="num"><?= fmt($k['faltas']) ?></td><td class="num"><?= $k['aprob'] ?> (<?= pct($k['aprobPct'], 0) ?>)</td>
    </tr></tfoot>
    <?php endif; ?>
  </table>

  <!-- Alumnos -->
  <div class="section">
    <h2>Alumnos</h2>
    <p class="chart-sub" style="margin-bottom:6pt"><?= count($alumnos) ?> de <?= count($todos) ?> alumnos</p>
    <table class="data">
      <thead><tr>
        <th>Alumno</th><th>Grupo</th><th class="num">Edad</th><th>Género</th><th class="num">Calificación</th>
        <th class="num">Asistencia</th><th class="num">Faltas</th><th class="num">Tareas</th><th>Registro</th><th>Estado</th>
      </tr></thead>
      <tbody>
      <?php if (!$alumnos): ?>
        <tr><td colspan="10" class="muted">No hay alumnos que coincidan</td></tr>
      <?php endif; foreach ($alumnos as $p): $ok = $aprobado($p); ?>
        <tr>
          <td><?= h($p['etiqueta']) ?></td><td><?= h($p['categoria']) ?></td><td class="num"><?= fmt($p['edad'], 0) ?></td>
          <td><?= h($p['genero']) ?></td><td class="num"><?= fmt($p['total']) ?></td><td class="num"><?= pct($p['asistencia'], 0) ?></td>
          <td class="num"><?= fmt($p['faltas'], 0) ?></td>
          <td class="num"><?= fmt($p['tareas_entregadas'], 0) ?>/<?= fmt($p['tareas_totales'], 0) ?></td>
          <td><?= h(fechaCorta($p['fecha_registro'])) ?></td>
          <td><span class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? '✓' : '!' ?></span><?= $ok ? 'Aprobado' : 'No aprobado' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</body>
</html>
<?php
$html = (string) ob_get_clean();

/* ---------- 8. Render con DomPDF ---------- */
$options = new Options();
$options->set('defaultFont', FONT);
$options->set('isRemoteEnabled', false);      // no descarga recursos externos
$options->set('isHtml5ParserEnabled', true);
$options->setChroot(__DIR__);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Pie de página: título a la izquierda, número de página a la derecha
$canvas = $dompdf->getCanvas();
$font = $dompdf->getFontMetrics()->getFont(FONT);
$pie = mb_strimwidth($titulo, 0, 70, '…') . ' · generado el ' . date('d/m/Y H:i');
$canvas->page_text(34, $canvas->get_height() - 28, $pie, $font, 7, [0.4, 0.4, 0.4]);
$canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 28, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

$sufijo = implode('_', array_filter([$f['grupo'], $f['genero'], $f['edad'] !== '' ? $f['edad'] . 'anios' : '']));
$sufijo = $sufijo !== '' ? '_' . trim((string) preg_replace('/[^a-z0-9]+/', '-', sinAcentos($sufijo)), '-') : '';
$dompdf->stream("reporte_calificaciones{$sufijo}.pdf", ['Attachment' => empty($req['ver'])]);
