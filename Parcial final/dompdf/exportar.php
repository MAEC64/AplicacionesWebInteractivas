<?php
/**
 * Exporta el dashboard a PDF usando DomPDF.
 *
 * Navegador:  http://localhost:8000/exportar.php
 * Consola:    php exportar.php            -> genera dashboard.pdf en esta carpeta
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/datos.php';
require __DIR__ . '/src/plantilla.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$metricas = calcularMetricas(cargarDatos(__DIR__ . '/data.json'));
$html     = renderDashboard($metricas, true);

$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');   // soporta acentos y ñ
$options->set('isRemoteEnabled', false);        // no se necesitan recursos externos
$options->set('isHtml5ParserEnabled', true);

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Número de página en el pie de cada hoja
$canvas = $dompdf->getCanvas();
$fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
$canvas->page_text(
    $canvas->get_width() - 110, $canvas->get_height() - 18,
    'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 8, [0.6, 0.6, 0.65]
);

$nombre = 'dashboard-calificaciones-' . date('Y-m-d') . '.pdf';

if (PHP_SAPI === 'cli') {
    file_put_contents(__DIR__ . '/dashboard.pdf', $dompdf->output());
    echo "PDF generado: " . __DIR__ . "/dashboard.pdf\n";
} else {
    // Attachment => true fuerza la descarga; false lo abre en el navegador
    $dompdf->stream($nombre, ['Attachment' => true]);
}
