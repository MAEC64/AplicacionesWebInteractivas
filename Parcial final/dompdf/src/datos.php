<?php
/**
 * Carga data.json y calcula todas las métricas del dashboard.
 */

const CALIFICACION_APROBATORIA = 70;
const ASISTENCIA_MINIMA = 70;

function cargarDatos(string $ruta): array
{
    if (!is_file($ruta)) {
        throw new RuntimeException("No se encontró el archivo de datos: $ruta");
    }
    $json = json_decode(file_get_contents($ruta), true);
    if (!is_array($json) || !isset($json['puntos'])) {
        throw new RuntimeException('data.json no tiene el formato esperado (falta "puntos").');
    }
    return $json;
}

function promedio(array $valores): float
{
    return count($valores) ? array_sum($valores) / count($valores) : 0.0;
}

function calcularMetricas(array $json): array
{
    $alumnos = $json['puntos'];
    $total   = count($alumnos);

    $calif      = array_column($alumnos, 'total');
    $asistencia = array_column($alumnos, 'asistencia');
    $entregadas = array_sum(array_column($alumnos, 'tareas_entregadas'));
    $totales    = array_sum(array_column($alumnos, 'tareas_totales'));
    $aprobados  = count(array_filter($calif, fn($c) => $c >= CALIFICACION_APROBATORIA));

    // --- Por grupo ---
    $grupos = [];
    foreach ($alumnos as $a) {
        $g = $a['categoria'];
        $grupos[$g]['calif'][]      = $a['total'];
        $grupos[$g]['asistencia'][] = $a['asistencia'];
        $grupos[$g]['tareas'][]     = $a['tareas_entregadas'] / max(1, $a['tareas_totales']) * 100;
    }
    ksort($grupos);
    $porGrupo = [];
    foreach ($grupos as $g => $v) {
        $porGrupo[$g] = [
            'alumnos'    => count($v['calif']),
            'promedio'   => promedio($v['calif']),
            'asistencia' => promedio($v['asistencia']),
            'tareas'     => promedio($v['tareas']),
            'aprobados'  => count(array_filter($v['calif'], fn($c) => $c >= CALIFICACION_APROBATORIA)),
        ];
    }

    // --- Distribución por rango de calificación ---
    $rangos = ['60–69' => 0, '70–79' => 0, '80–89' => 0, '90–100' => 0];
    foreach ($calif as $c) {
        if ($c < 70)      $rangos['60–69']++;
        elseif ($c < 80)  $rangos['70–79']++;
        elseif ($c < 90)  $rangos['80–89']++;
        else              $rangos['90–100']++;
    }

    // --- Por género ---
    $porGenero = [];
    foreach (['F' => 'Femenino', 'M' => 'Masculino'] as $clave => $nombre) {
        $sub = array_filter($alumnos, fn($a) => $a['genero'] === $clave);
        $porGenero[$nombre] = [
            'alumnos'    => count($sub),
            'promedio'   => promedio(array_column($sub, 'total')),
            'asistencia' => promedio(array_column($sub, 'asistencia')),
        ];
    }

    // --- Calificación promedio según nivel de asistencia ---
    $bandas = ['< 70 %' => [], '70–84 %' => [], '≥ 85 %' => []];
    foreach ($alumnos as $a) {
        if ($a['asistencia'] < 70)      $bandas['< 70 %'][]  = $a['total'];
        elseif ($a['asistencia'] < 85)  $bandas['70–84 %'][] = $a['total'];
        else                            $bandas['≥ 85 %'][]  = $a['total'];
    }
    $porAsistencia = [];
    foreach ($bandas as $b => $v) {
        $porAsistencia[$b] = ['alumnos' => count($v), 'promedio' => promedio($v)];
    }

    // --- Top 5 y alumnos en riesgo ---
    $ordenados = $alumnos;
    usort($ordenados, fn($x, $y) => $y['total'] <=> $x['total'] ?: $y['asistencia'] <=> $x['asistencia']);
    $top = array_slice($ordenados, 0, 5);

    $riesgo = array_values(array_filter(
        $alumnos,
        fn($a) => $a['total'] < CALIFICACION_APROBATORIA && $a['asistencia'] < ASISTENCIA_MINIMA
    ));
    usort($riesgo, fn($x, $y) => $x['total'] <=> $y['total']);

    return [
        'titulo' => $json['titulo'] ?? 'Dashboard',
        'unidad' => $json['unidad'] ?? '',
        'kpis' => [
            'alumnos'    => $total,
            'promedio'   => promedio($calif),
            'aprobados'  => $aprobados,
            'pctAprob'   => $total ? $aprobados / $total * 100 : 0,
            'asistencia' => promedio($asistencia),
            'tareas'     => $totales ? $entregadas / $totales * 100 : 0,
            'max'        => max($calif),
            'min'        => min($calif),
        ],
        'porGrupo'      => $porGrupo,
        'rangos'        => $rangos,
        'porGenero'     => $porGenero,
        'porAsistencia' => $porAsistencia,
        'top'           => $top,
        'riesgo'        => $riesgo,
        'alumnos'       => $alumnos,
    ];
}
