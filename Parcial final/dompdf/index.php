<?php
require __DIR__ . '/src/datos.php';
require __DIR__ . '/src/plantilla.php';

$metricas = calcularMetricas(cargarDatos(__DIR__ . '/data.json'));

echo renderDashboard($metricas, false);
