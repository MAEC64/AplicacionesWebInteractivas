# Dashboard de calificaciones + PDF con DomPDF

## Archivos

| Archivo | Qué hace |
|---|---|
| `index.html` | Dashboard interactivo (métricas, gráficas, tablas, filtros, exportar CSV/JSON/PNG). |
| `pdf.php` | Genera el reporte PDF con **DomPDF** usando los filtros del dashboard. |
| `data.json` | Los datos. Si lo reemplazas, el dashboard y el PDF usan el nuevo archivo. |
| `composer.json` | Declara la dependencia `dompdf/dompdf`. |

## Instalación

Requisitos: PHP 8.1 o superior con las extensiones `dom` y `mbstring` (recomendado `gd` y `iconv`), y Composer.

```bash
cd dashboard-calificaciones
composer install
php -S localhost:8000
```

Abre <http://localhost:8000/index.html> y pulsa **Descargar PDF**.

En Apache o Nginx con PHP (XAMPP, Laragon, etc.), copia la carpeta en el directorio web, ejecuta `composer install` dentro de ella y abre `index.html`.

## Cómo funciona el PDF

- El botón **Descargar PDF** envía por POST a `pdf.php` los filtros actuales: grupo, género, edad, calificación aprobatoria, búsqueda y orden de la tabla.
- Si cargaste otro JSON con el botón **Cargar otro JSON…**, también envía esos datos, para que el PDF coincida con lo que ves en pantalla.
- DomPDF no ejecuta JavaScript. Por eso `pdf.php` calcula todo en PHP y dibuja las gráficas como SVG.
- El reporte tiene la página 1 con métricas y 4 gráficas, después el resumen por grupo y la lista de alumnos. Los encabezados de tabla se repiten en cada página y cada página lleva su número.

También puedes llamarlo directamente:

```
pdf.php                         → todos los alumnos, aprobatoria 70
pdf.php?grupo=Grupo%20B&umbral=80
pdf.php?genero=F&edad=16&ver=1  → ver=1 lo muestra en el navegador en vez de descargarlo
```

Si abres `index.html` con doble clic (`file://`), el dashboard funciona, pero el PDF necesita el servidor PHP.
