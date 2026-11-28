# Dashboard de calificaciones + exportación con DomPDF

## Requisitos
- PHP 8.1 o superior con las extensiones `dom`, `mbstring` y `gd`
- Composer

## Instalación
```bash
cd dashboard-dompdf
composer install        # instala dompdf/dompdf
```

## Uso
```bash
php -S localhost:8000
```
- Dashboard: http://localhost:8000/index.php
- Botón **Exportar a PDF** → `exportar.php` descarga el PDF generado con DomPDF.

También desde consola: `php exportar.php` crea `dashboard.pdf` en la carpeta.

## Estructura
| Archivo | Función |
|---|---|
| `data.json` | Datos de origen |
| `src/datos.php` | Lee el JSON y calcula KPIs, promedios por grupo/género, distribución, top 5 y alumnos en riesgo |
| `src/plantilla.php` | HTML del dashboard (el mismo para pantalla y PDF) |
| `index.php` | Muestra el dashboard |
| `exportar.php` | Convierte el HTML a PDF con DomPDF |

## Notas sobre DomPDF
DomPDF no ejecuta JavaScript y no soporta flexbox ni grid, así que las gráficas
son barras hechas con HTML/CSS (divs con `width` en %) y el layout usa tablas.
Así lo que se ve en el navegador es lo mismo que sale en el PDF.

Umbrales configurables al inicio de `src/datos.php`:
`CALIFICACION_APROBATORIA` (70) y `ASISTENCIA_MINIMA` (70).
