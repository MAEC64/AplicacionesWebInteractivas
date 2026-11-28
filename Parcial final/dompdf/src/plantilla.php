<?php
/**
 * Genera el HTML del dashboard.
 *
 * El mismo HTML se usa en el navegador y en DomPDF, por eso solo usa
 * CSS que DomPDF entiende: tablas para el layout, divs con width % para
 * las barras, sin flexbox, grid ni JavaScript.
 */

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function num(float $v, int $dec = 1): string
{
    return number_format($v, $dec, '.', ',');
}

/** Gráfica de barras horizontales. $filas = [etiqueta => valor] */
function barras(array $filas, float $maximo, string $sufijo = '', int $dec = 1, string $clase = ''): string
{
    $html = '<table class="barras">';
    foreach ($filas as $etiqueta => $valor) {
        $ancho = $maximo > 0 ? max(1, min(100, $valor / $maximo * 100)) : 0;
        $html .= '<tr>'
            . '<td class="b-etq">' . e($etiqueta) . '</td>'
            . '<td class="b-pista"><div class="b-barra ' . $clase . '" style="width:' . num($ancho, 2) . '%"></div></td>'
            . '<td class="b-val">' . num($valor, $dec) . e($sufijo) . '</td>'
            . '</tr>';
    }
    return $html . '</table>';
}

function renderDashboard(array $m, bool $paraPdf = false): string
{
    $k = $m['kpis'];
    $fecha = date('d/m/Y H:i');

    ob_start(); ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?= e($m['titulo']) ?></title>
<style>
    @page { margin: 22px 26px; }
    * { box-sizing: border-box; }
    body {
        font-family: "DejaVu Sans", Arial, Helvetica, sans-serif;
        font-size: 11px; color: #1f2933; margin: 0;
        background: <?= $paraPdf ? '#ffffff' : '#f3f5f8' ?>;
    }
    .contenedor { <?= $paraPdf ? '' : 'max-width: 1000px; margin: 24px auto; padding: 0 16px;' ?> }

    .encabezado { border-bottom: 3px solid #2563eb; padding-bottom: 8px; margin-bottom: 12px; }
    .encabezado h1 { font-size: 19px; margin: 0 0 3px 0; }
    .sub { color: #667085; font-size: 10px; }
    .btn {
        float: right; background: #2563eb; color: #fff; text-decoration: none;
        padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: bold;
    }
    .btn:hover { background: #1d4ed8; }

    /* Layout con tablas (compatible con DomPDF) */
    table.rejilla { width: 100%; border-collapse: separate; border-spacing: 8px; margin: 0 -8px; }
    table.rejilla > tbody > tr > td, table.rejilla > tr > td { vertical-align: top; }

    .kpi { background: #fff; border: 1px solid #e4e7ec; border-radius: 6px; padding: 10px 12px; }
    .kpi .etq { color: #667085; font-size: 9.5px; text-transform: uppercase; letter-spacing: .4px; }
    .kpi .valor { font-size: 22px; font-weight: bold; margin-top: 3px; }
    .kpi .nota { color: #667085; font-size: 9.5px; margin-top: 2px; }

    .panel { background: #fff; border: 1px solid #e4e7ec; border-radius: 6px; padding: 10px 12px; }
    .panel h2 { font-size: 12.5px; margin: 0 0 8px 0; }
    .panel .desc { color: #667085; font-size: 9.5px; margin: -5px 0 8px 0; }

    table.barras { width: 100%; border-collapse: collapse; }
    table.barras td { padding: 3px 0; vertical-align: middle; }
    .b-etq { width: 24%; white-space: nowrap; padding-right: 6px !important; }
    .b-pista { background: #eef1f5; }
    .b-barra { height: 13px; background: #2563eb; }
    .b-barra.verde { background: #16a34a; }
    .b-barra.ambar { background: #d97706; }
    .b-barra.gris  { background: #64748b; }
    .b-val { width: 15%; text-align: right; font-weight: bold; padding-left: 6px !important; white-space: nowrap; }

    table.datos { width: 100%; border-collapse: collapse; font-size: 10px; }
    table.datos th { background: #f1f4f8; text-align: left; padding: 5px 6px; border-bottom: 1px solid #d0d5dd; font-size: 9.5px; }
    table.datos td { padding: 4px 6px; border-bottom: 1px solid #eef0f3; }
    table.datos tr:nth-child(even) td { background: #fafbfc; }
    .der { text-align: right; }
    .rojo { color: #b42318; font-weight: bold; }
    .verdetxt { color: #15803d; font-weight: bold; }

    .salto { page-break-before: always; }
    .pie { color: #98a2b3; font-size: 9px; text-align: center; margin-top: 10px; }
</style>
</head>
<body>
<div class="contenedor">

    <div class="encabezado">
        <?php if (!$paraPdf): ?>
            <a class="btn" href="exportar.php">Exportar a PDF</a>
        <?php endif; ?>
        <h1><?= e($m['titulo']) ?></h1>
        <div class="sub">Unidad: <?= e($m['unidad']) ?> · Aprobatoria: <?= CALIFICACION_APROBATORIA ?> · Generado el <?= $fecha ?></div>
    </div>

    <!-- KPIs -->
    <table class="rejilla">
        <tr>
            <td style="width:25%"><div class="kpi">
                <div class="etq">Alumnos</div>
                <div class="valor"><?= $k['alumnos'] ?></div>
                <div class="nota"><?= count($m['porGrupo']) ?> grupos</div>
            </div></td>
            <td style="width:25%"><div class="kpi">
                <div class="etq">Promedio general</div>
                <div class="valor"><?= num($k['promedio']) ?></div>
                <div class="nota">Mín. <?= $k['min'] ?> · Máx. <?= $k['max'] ?></div>
            </div></td>
            <td style="width:25%"><div class="kpi">
                <div class="etq">Aprobados</div>
                <div class="valor"><?= num($k['pctAprob']) ?>%</div>
                <div class="nota"><?= $k['aprobados'] ?> de <?= $k['alumnos'] ?> alumnos</div>
            </div></td>
            <td style="width:25%"><div class="kpi">
                <div class="etq">Asistencia promedio</div>
                <div class="valor"><?= num($k['asistencia']) ?>%</div>
                <div class="nota">Tareas entregadas: <?= num($k['tareas']) ?>%</div>
            </div></td>
        </tr>
    </table>

    <!-- Gráficas -->
    <table class="rejilla">
        <tr>
            <td style="width:50%"><div class="panel">
                <h2>Calificación promedio por grupo</h2>
                <?= barras(array_map(fn($g) => $g['promedio'], $m['porGrupo']), 100) ?>
            </div></td>
            <td style="width:50%"><div class="panel">
                <h2>Distribución de calificaciones</h2>
                <?= barras($m['rangos'], max($m['rangos']), ' alumnos', 0, 'gris') ?>
            </div></td>
        </tr>
        <tr>
            <td><div class="panel">
                <h2>Calificación promedio según asistencia</h2>
                <div class="desc">Entre paréntesis: número de alumnos en cada nivel</div>
                <?php
                $filas = [];
                foreach ($m['porAsistencia'] as $b => $v) {
                    $filas[$b . ' (' . $v['alumnos'] . ')'] = $v['promedio'];
                }
                echo barras($filas, 100, '', 1, 'verde');
                ?>
            </div></td>
            <td><div class="panel">
                <h2>Asistencia promedio por grupo</h2>
                <?= barras(array_map(fn($g) => $g['asistencia'], $m['porGrupo']), 100, '%', 1, 'ambar') ?>
            </div></td>
        </tr>
    </table>

    <!-- Tablas resumen -->
    <table class="rejilla">
        <tr>
            <td style="width:58%"><div class="panel">
                <h2>Resumen por grupo</h2>
                <table class="datos">
                    <tr><th>Grupo</th><th class="der">Alumnos</th><th class="der">Promedio</th><th class="der">Aprobados</th><th class="der">Asistencia</th><th class="der">Tareas</th></tr>
                    <?php foreach ($m['porGrupo'] as $g => $v): ?>
                    <tr>
                        <td><?= e($g) ?></td>
                        <td class="der"><?= $v['alumnos'] ?></td>
                        <td class="der"><?= num($v['promedio']) ?></td>
                        <td class="der"><?= $v['aprobados'] ?></td>
                        <td class="der"><?= num($v['asistencia']) ?>%</td>
                        <td class="der"><?= num($v['tareas']) ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <h2 style="margin-top:12px">Por género</h2>
                <table class="datos">
                    <tr><th>Género</th><th class="der">Alumnos</th><th class="der">Promedio</th><th class="der">Asistencia</th></tr>
                    <?php foreach ($m['porGenero'] as $g => $v): ?>
                    <tr>
                        <td><?= e($g) ?></td>
                        <td class="der"><?= $v['alumnos'] ?></td>
                        <td class="der"><?= num($v['promedio']) ?></td>
                        <td class="der"><?= num($v['asistencia']) ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div></td>
            <td style="width:42%"><div class="panel">
                <h2>Top 5 calificaciones</h2>
                <table class="datos">
                    <tr><th>Alumno</th><th>Grupo</th><th class="der">Calif.</th></tr>
                    <?php foreach ($m['top'] as $a): ?>
                    <tr><td><?= e($a['etiqueta']) ?></td><td><?= e($a['categoria']) ?></td><td class="der verdetxt"><?= $a['total'] ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <h2 style="margin-top:12px">Alumnos en riesgo (<?= count($m['riesgo']) ?>)</h2>
                <div class="desc">Calificación &lt; <?= CALIFICACION_APROBATORIA ?> y asistencia &lt; <?= ASISTENCIA_MINIMA ?>%</div>
                <table class="datos">
                    <tr><th>Alumno</th><th class="der">Calif.</th><th class="der">Asist.</th></tr>
                    <?php foreach ($m['riesgo'] as $a): ?>
                    <tr><td><?= e($a['etiqueta']) ?></td><td class="der rojo"><?= $a['total'] ?></td><td class="der"><?= $a['asistencia'] ?>%</td></tr>
                    <?php endforeach; ?>
                </table>
            </div></td>
        </tr>
    </table>

    <!-- Detalle completo (en el PDF empieza en página nueva) -->
    <div class="salto panel" style="margin-top:8px">
        <h2>Detalle de alumnos</h2>
        <table class="datos">
            <thead>
                <tr><th>#</th><th>Alumno</th><th>Grupo</th><th class="der">Edad</th><th>Género</th><th class="der">Calif.</th><th class="der">Asistencia</th><th class="der">Faltas</th><th class="der">Tareas</th><th>Registro</th></tr>
            </thead>
            <tbody>
            <?php foreach ($m['alumnos'] as $i => $a): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= e($a['etiqueta']) ?></td>
                    <td><?= e($a['categoria']) ?></td>
                    <td class="der"><?= $a['edad'] ?></td>
                    <td><?= e($a['genero']) ?></td>
                    <td class="der <?= $a['total'] < CALIFICACION_APROBATORIA ? 'rojo' : '' ?>"><?= $a['total'] ?></td>
                    <td class="der"><?= $a['asistencia'] ?>%</td>
                    <td class="der"><?= $a['faltas'] ?></td>
                    <td class="der"><?= $a['tareas_entregadas'] ?>/<?= $a['tareas_totales'] ?></td>
                    <td><?= e(date('d/m/Y', strtotime($a['fecha_registro']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="pie">Fuente: data.json · <?= $k['alumnos'] ?> registros</div>
</div>
</body>
</html>
<?php
    return ob_get_clean();
}
