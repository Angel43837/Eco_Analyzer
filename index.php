<?php
session_start();

// Si no existe login todavía, comenta este bloque para probar la pantalla.
if (!isset($_SESSION['usuario'])) {
    header('Location: login.php');
    exit;
}

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'ecoanalyzer_db';

$conexion = new mysqli($host, $user, $pass, $db);

if ($conexion->connect_error) {
    die("<h2 style='color:white; background:red; padding:20px;'>Error: Activa MySQL en XAMPP</h2>");
}

$conexion->set_charset('utf8mb4');

$saludFile = __DIR__ . '/salud_openfood.php';
if (is_file($saludFile)) {
    require_once $saludFile;
}

if (!function_exists('fetchProductData')) {
    function fetchProductData(string $query): array
    {
        $query = trim($query);
        if ($query === '' || !function_exists('curl_init')) {
            return [];
        }

        $url = 'https://world.openfoodfacts.org/cgi/search.pl?search_terms='
            . urlencode($query)
            . '&search_simple=1&action=process&json=1&page_size=10';

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'EcoAnalyzer/1.0');

        $respuesta = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($respuesta === false || $respuesta === '' || $curlError) {
            return [];
        }

        $data = json_decode($respuesta, true);
        if (!is_array($data) || empty($data['products']) || !is_array($data['products'])) {
            return [];
        }

        $queryNormalizada = function_exists('mb_strtolower')
            ? mb_strtolower($query, 'UTF-8')
            : strtolower($query);

        $mejorProducto = [];
        $mejorScore = -1;

        foreach ($data['products'] as $producto) {
            $nombre = trim((string)($producto['product_name'] ?? ''));
            if ($nombre === '') {
                continue;
            }

            $nombreNormalizado = function_exists('mb_strtolower')
                ? mb_strtolower($nombre, 'UTF-8')
                : strtolower($nombre);

            $score = 0;

            if ($nombreNormalizado === $queryNormalizada) {
                $score += 100;
            }

            if (strpos($nombreNormalizado, $queryNormalizada) !== false) {
                $score += 40;
            }

            if (!empty($producto['nutriscore_grade'])) {
                $score += 20;
            }

            if (!empty($producto['image_url'])) {
                $score += 10;
            }

            if ($score > $mejorScore) {
                $mejorScore = $score;
                $mejorProducto = $producto;
            }
        }

        return is_array($mejorProducto) ? $mejorProducto : [];
    }
}


if (!function_exists('renderHealthCard')) {
    function renderHealthCard(array $saludProducto, $precioSaludProducto = null): string
    {
        if (empty($saludProducto)) {
            return '<p style="color:#cbd5e1;">No se encontró el producto en Open Food Facts.</p>';
           }

        $nombre = htmlspecialchars($saludProducto['product_name'] ?? 'Producto');
        $nutriscore = strtoupper(htmlspecialchars($saludProducto['nutriscore_grade'] ?? 'N/D'));
        $precio = $precioSaludProducto !== null ? '$' . number_format((float) $precioSaludProducto, 2) : 'Sin precio';

        return "
            <div class='health-card'>
                <div style='display:flex; gap:16px; align-items:center;'>
                    <div class='nutriscore-bubble'>{$nutriscore}</div>
                    <div>
                        <h4 style='margin:0 0 8px 0; color:#fff;'>{$nombre}</h4>
                        <p style='margin:0; color:#cbd5e1;'>Precio local: {$precio}</p>
                    </div>
                </div>
            </div>
        ";
    }
}

function  e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function obtenerNoticiasGNews(string $query, string $apiKey, ?string &$error = null): array
{
    $error = null;
    $url = 'https://gnews.io/api/v4/search?q=' . urlencode($query)
        . '&token=' . urlencode($apiKey)
        . '&lang=es&max=3&sortby=publishedAt';

    if (!function_exists('curl_init')) {
        $error = 'cURL no está disponible en el servidor.';
        return [];
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $respuesta = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($respuesta === false || $respuesta === '') {
        $error = $curlError ?: 'No hubo respuesta de la API de noticias.';
        return [];
    }

    $data = json_decode($respuesta, true);
    if (!is_array($data) || !isset($data['articles'])) {
        $error = 'Respuesta inválida de GNews.';
        return [];
    }

    $articulos = [];
    foreach ($data['articles'] as $item) {
        if (count($articulos) >= 3) {
            break;
        }

        if (empty($item['title']) || empty($item['url'])) {
            continue;
        }

        $articulos[] = [
            'title' => $item['title'],
            'description' => $item['description'] ?? '',
            'url' => $item['url'],
            'source' => $item['source']['name'] ?? '',
        ];
    }

    if (empty($articulos) && $error === null) {
        $error = 'No se encontraron noticias recientes.';
    }

    return $articulos;
}

$sql = 'SELECT id, nombre, icono, precio_actual, precio_anterior, unidad, categoria, variacion, mensaje, semaforo, nutriscore, product_image FROM productos ORDER BY categoria, nombre';
$res = $conexion->query($sql);

$productos = [];
$categorias = [];

if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $productos[] = [
            'id' => (int) $row['id'],
            'n' => $row['nombre'],
            'i' => $row['icono'],
            'pa' => (float) $row['precio_actual'],
            'pan' => (float) $row['precio_anterior'],
            'u' => $row['unidad'],
            'c' => $row['categoria'],
            'v' => (float) $row['variacion'],
            'm' => $row['mensaje'],
            's' => $row['semaforo'],
            'ns' => $row['nutriscore'],
            'img' => $row['product_image'],
        ];

        if (!in_array($row['categoria'], $categorias, true)) {
            $categorias[] = $row['categoria'];
        }
    }
}

$saludProducto = fetchProductData('mango');
$precioSaludProducto = null;
foreach ($productos as $p) {
    if (strtolower(trim($p['n'])) === 'mango') {
        $precioSaludProducto = $p['pa'];
        break;
    }
}

$productos_salud = array_values(array_filter($productos, fn($p) => !empty($p['ns'])));
$solo_frutas = array_values(array_filter($productos, fn($p) => $p['c'] === 'frutas'));
$solo_verduras = array_values(array_filter($productos, fn($p) => $p['c'] === 'verduras'));
$solo_legumbres = array_values(array_filter($productos, fn($p) => $p['c'] === 'legumbres'));

$semaforos = array_count_values(array_map(fn($p) => $p['s'], $productos));
$color = 'verde';
$txt = '¡Precios Estables!';
$sub = 'Los precios se mantienen normales.';

if (isset($semaforos['rojo']) && $semaforos['rojo'] > (count($productos) / 3)) {
    $color = 'rojo';
    $txt = '¡Precios Altos!';
    $sub = 'Muchos productos han subido.';
} elseif (isset($semaforos['verde']) && $semaforos['verde'] > (count($productos) / 3)) {
    $color = 'verde';
    $txt = '¡Precios Bajos!';
    $sub = 'Buen momento para comprar.';
} else {
    $color = 'amarillo';
    $txt = '¡Precios Mixtos!';
    $sub = 'Hay variación en diferentes productos.';
}

$gnewsApiKey = '1d8796c7e34af1ab7d2e3fe4a8ef7349';
$gnewsError = null;
$noticiasEconomicas = obtenerNoticiasGNews('canasta básica México', $gnewsApiKey, $gnewsError);

$preciosFrutas = array_map(fn($p) => $p['pa'], $solo_frutas);
$promedioFrutas = count($preciosFrutas) > 0 ? array_sum($preciosFrutas) / count($preciosFrutas) : 0;
$maximoFrutas = count($preciosFrutas) > 0 ? max($preciosFrutas) : 0;
$minimoFrutas = count($preciosFrutas) > 0 ? min($preciosFrutas) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>EcoAnalyzer | Maravatío</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root { --f:#0a0b10; --t:#161a23; --az:#009dff; --ve:#00ff88; --ro:#ff4d4d; --am:#ffcc00; --txt:#fff; }
        * { box-sizing: border-box; }
        body { background: var(--f); color: var(--txt); font-family: 'Outfit', sans-serif; margin: 0; display: flex; }
        .sidebar { width: 240px; background: var(--t); padding: 30px; position: fixed; top: 0; bottom: 0; overflow-y: auto; border-right: 1px solid #222; }
        .nav-item { display: block; width: 100%; text-align: left; padding: 12px; border-radius: 10px; margin-bottom: 5px; cursor: pointer; color: #888; border: none; background: transparent; transition: 0.3s; font-family: inherit; }
        .nav-item:hover { background: rgba(255,255,255,0.05); color: #fff; }
        .nav-item.active { background: rgba(0,157,255,0.1); color: var(--az); font-weight: bold; }
        .main { margin-left: 240px; padding: 40px; width: calc(100% - 240px); }
        .panel { background: var(--t); border-radius: 20px; padding: 25px; margin-bottom: 20px; border: 1px solid #222; width: 100%; }
        .seccion { display: none; width: 100%; animation: fadeIn 0.4s; }
        .seccion.activa { display: block; }
        @keyframes fadeIn { from { opacity:0; transform: translateY(10px); } to { opacity:1; transform: translateY(0); } }
        .luz { width: 80px; height: 80px; border-radius: 50%; margin: 0 auto 15px; border: 4px solid #000; background: var(--<?= $color === 'verde' ? 've' : ($color === 'rojo' ? 'ro' : 'am'); ?>); box-shadow: 0 0 30px var(--<?= $color === 'verde' ? 've' : ($color === 'rojo' ? 'ro' : 'am'); ?>); }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; color: var(--az); padding: 12px; border-bottom: 1px solid var(--az); font-size: 12px; }
        td { padding: 12px; border-bottom: 1px solid #222; font-size: 14px; }
        .status-pill { padding: 4px 8px; border-radius: 4px; font-size: 11px; background: rgba(255,255,255,0.05); }
        .health-card { background: #111827; border: 1px solid #234; border-radius: 20px; padding: 20px; }
        .nutriscore-bubble { width: 64px; height: 64px; border-radius: 50%; background: #00ff88; color: #0a0b10; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: 700; box-shadow: 0 0 18px rgba(0,255,136,0.3); }
        .news-panel { background: #111827; border: 1px solid #1f2937; border-radius: 24px; padding: 24px; }
        .news-card { background: #131a2b; border: 1px solid rgba(0,255,136,0.14); border-radius: 18px; padding: 18px; }
        .news-card h4 { margin: 0 0 10px; color: #00ff88; font-size: 1rem; }
        .news-card p { margin: 0; color: #cbd5e1; line-height: 1.6; }
        .news-card a { color: #00ff88; text-decoration: none; }
        .news-card a:hover { text-decoration: underline; }
        .news-meta { color: #94a3b8; font-size: 12px; margin-top: 10px; }
        .nutriscore-a { background: #038141; box-shadow: 0 0 18px rgba(3,129,65,0.3); }
        .nutriscore-b { background: #85bb2f; box-shadow: 0 0 18px rgba(133,187,47,0.3); }
        .nutriscore-c { background: #fecb02; color: #000; box-shadow: 0 0 18px rgba(254,203,2,0.3); }
        .nutriscore-d { background: #ee8100; box-shadow: 0 0 18px rgba(238,129,0,0.3); }
        .nutriscore-e { background: #e63e11; box-shadow: 0 0 18px rgba(230,62,17,0.3); }
        @media (max-width: 900px) {
            body { display: block; }
            .sidebar { position: relative; width: 100%; border-right: 0; border-bottom: 1px solid #222; }
            .main { margin-left: 0; width: 100%; padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2 style="color:var(--az); margin-bottom:20px;">ECOANALYZER</h2>
        <button class="nav-item active" onclick="ver('inicio', this)">🏠 Inicio</button>

        <p style="font-size:10px; color:#555; margin:20px 0 10px 10px;">🍽️ PLATO DEL BUEN COMER</p>
        <button class="nav-item" onclick="ver('verduras_frutas_sec', this)" style="color:var(--ve)">🥒 Verduras & Frutas</button>
        <button class="nav-item" onclick="ver('cereales_legumbres_sec', this)" style="color:var(--am)">🌽 Cereales & Legumbres</button>
        <button class="nav-item" onclick="ver('proteinas_sec', this)" style="color:var(--ro)">🥩 Proteínas</button>

        <p style="font-size:10px; color:#555; margin:20px 0 10px 10px;">DETALLE</p>
        <button class="nav-item" onclick="ver('verduras_sec', this)">🥬 Solo Verduras</button>
        <button class="nav-item" onclick="ver('frutas_sec', this)">🍎 Solo Frutas</button>
        <button class="nav-item" onclick="ver('legumbres_sec', this)">🫘 Solo Legumbres</button>

        <p style="font-size:10px; color:#555; margin:20px 0 10px 10px;">SALUD</p>
        <button class="nav-item" onclick="ver('salud_sec', this)" style="color:#00ff88">💚 Salud</button>

        <p style="font-size:10px; color:#555; margin:20px 0 10px 10px;">SISTEMA</p>
        <button class="nav-item" onclick="ver('config_sec', this)">⚙️ Configuración</button>
        <button class="nav-item" onclick="location.href='logout.php'">🚪 Salir</button>
    </div>

    <div class="main">
        <div id="inicio" class="seccion activa">
            <h1 style="margin:0;">Resumen del Día</h1>
            <div style="display:grid; grid-template-columns:1fr 2fr; gap:20px; margin-top:20px;">
                <div class="panel" style="text-align:center">
                    <div class="luz"></div>
                    <h2 style="color:var(--<?= $color === 'verde' ? 've' : ($color === 'rojo' ? 'ro' : 'am'); ?>)"><?= e($txt); ?></h2>
                    <p style="color:#888; font-size:14px;"><?= e($sub); ?></p>
                </div>
                <div class="panel">
                    <h4 style="margin:0 0 15px 0; color:var(--az)">PRODUCTOS DESTACADOS</h4>
                    <?php foreach (array_slice($productos, 0, 4) as $p): ?>
                        <div style="display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #222;">
                            <span><?= e($p['i'] . ' ' . $p['n']); ?></span>
                            <span style="font-weight:bold; color:var(--az)">$<?= number_format($p['pa'], 2); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="panel">
                <h3 style="color:var(--az); margin-top:0">💚 Salud de la canasta básica</h3>
                <?= renderHealthCard($saludProducto, $precioSaludProducto); ?>
            </div>

            <div class="panel">
                <h3 style="color:var(--az); margin-top:0">📋 Tabla general de inicio</h3>
                <div style="overflow-x:auto">
                    <table>
                        <thead>
                            <tr>
                                <th>Categoria</th>
                                <th>Producto</th>
                                <th>Precio</th>
                                <th>Variación</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($productos, 0, 6) as $p): ?>
                                <tr>
                                    <td style="text-transform:capitalize"><?= e($p['c']); ?></td>
                                    <td><?= e($p['i'] . ' ' . $p['n']); ?></td>
                                    <td>$<?= number_format($p['pa'], 2); ?></td>
                                    <td style="color:<?= $p['v'] > 0 ? 'var(--ro)' : 'var(--ve)'; ?>;"><?= ($p['v'] > 0 ? '+' : '') . e($p['v']); ?>%</td>
                                    <td><span class="status-pill"><?= e($p['m']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel news-panel">
                <h3 style="margin-top:0; color:#00ff88">📈 Tendencias y Noticias Económicas</h3>
                <?php if (!empty($gnewsError)): ?>
                    <p style="color:#c1c7d0; margin:0 0 12px 0;">No fue posible cargar noticias: <?= e($gnewsError); ?></p>
                <?php endif; ?>

                <?php if (empty($noticiasEconomicas)): ?>
                    <p style="color:#c1c7d0; margin:0;">Sin noticias disponibles en este momento. Intenta recargar la página más tarde.</p>
                <?php else: ?>
                    <div style="display:grid; gap:14px;">
                        <?php foreach ($noticiasEconomicas as $noticia): ?>
                            <article class="news-card">
                                <h4><a href="<?= e($noticia['url']); ?>" target="_blank" rel="noopener noreferrer"><?= e($noticia['title']); ?></a></h4>
                                <p><?= e($noticia['description']); ?></p>
                                <?php if (!empty($noticia['source'])): ?>
                                    <p class="news-meta">Fuente: <?= e($noticia['source']); ?></p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="verduras_frutas_sec" class="seccion">
            <h1 style="color:var(--ve); margin:0 0 20px 0">🥒 Verduras & Frutas - Energía y Protección</h1>

            <div class="panel" style="background:rgba(0,255,136,0.05); border-left:3px solid var(--ve)">
                <h3 style="margin-top:0; color:var(--ve)">ℹ️ ¿Por qué son importantes?</h3>
                <p>Las verduras y frutas son <strong>ricas en vitaminas, minerales y fibra</strong>. Previenen enfermedades, fortalecen el sistema inmunológico y ayudan a la digestión. Se recomienda consumir <strong>3 frutas y 2 verduras diarias</strong>.</p>
                <ul style="color:#ccc;">
                    <li><strong>Vitaminas:</strong> A, C, E (antioxidantes)</li>
                    <li><strong>Minerales:</strong> Potasio, magnesio, calcio</li>
                    <li><strong>Fibra:</strong> Para digestión y saciedad</li>
                    <li><strong>Bajo en calorías:</strong> Perfectas para mantener peso</li>
                </ul>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px;">
                <div class="panel" style="border-top:3px solid var(--ve)">
                    <h3 style="color:var(--ve); margin-top:0">🥬 Verduras (Verdes)</h3>
                    <div style="display:grid; gap:10px;">
                        <div style="background:rgba(0,255,136,0.1); padding:10px; border-radius:5px;">
                            <p style="margin:0; color:#ccc; font-size:13px">Ofrecen: Fibra, vitaminas, minerales bajos en calorías</p>
                        </div>
                        <?php foreach (array_slice($solo_verduras, 0, 6) as $v): ?>
                            <div style="display:flex; justify-content:space-between; padding:8px; background:rgba(0,255,136,0.05); border-radius:5px;">
                                <span><?= e($v['i'] . ' ' . $v['n']); ?></span>
                                <span style="color:var(--ve); font-weight:bold">$<?= number_format($v['pa'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="panel" style="border-top:3px solid #ff6b9d">
                    <h3 style="color:#ff6b9d; margin-top:0">🍎 Frutas (Rojas/Naranjas)</h3>
                    <div style="display:grid; gap:10px;">
                        <div style="background:rgba(255,107,157,0.1); padding:10px; border-radius:5px;">
                            <p style="margin:0; color:#ccc; font-size:13px">Ofrecen: Vitamina C, azúcares naturales, saciedad</p>
                        </div>
                        <?php foreach (array_slice($solo_frutas, 0, 6) as $f): ?>
                            <div style="display:flex; justify-content:space-between; padding:8px; background:rgba(255,107,157,0.05); border-radius:5px;">
                                <span><?= e($f['i'] . ' ' . $f['n']); ?></span>
                                <span style="color:#ff6b9d; font-weight:bold">$<?= number_format($f['pa'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h3 style="color:var(--ve)">📌 Resumen de selección</h3>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
                    <div style="background:rgba(0,255,136,0.05); padding:15px; border-radius:12px;">
                        <h4 style="color:var(--ve); margin-top:0">Verduras destacadas</h4>
                        <?php foreach (array_slice($solo_verduras, 0, 4) as $v): ?>
                            <div style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid #222;">
                                <span><?= e($v['i'] . ' ' . $v['n']); ?></span>
                                <span style="color:var(--az);">$<?= number_format($v['pa'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div style="background:rgba(255,107,157,0.05); padding:15px; border-radius:12px;">
                        <h4 style="color:#ff6b9d; margin-top:0">Frutas destacadas</h4>
                        <?php foreach (array_slice($solo_frutas, 0, 4) as $f): ?>
                            <div style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid #222;">
                                <span><?= e($f['i'] . ' ' . $f['n']); ?></span>
                                <span style="color:var(--az);">$<?= number_format($f['pa'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="panel" style="background:rgba(0,255,136,0.05)">
                <h3 style="color:var(--ve); margin-top:0">💡 Consejos de Compra</h3>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
                    <div style="background:rgba(0,255,136,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ve); font-weight:bold; margin:0 0 5px 0">✓ Variedad de colores</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Cada color tiene diferentes nutrientes</p>
                    </div>
                    <div style="background:rgba(0,255,136,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ve); font-weight:bold; margin:0 0 5px 0">✓ De temporada</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Más baratas y con mejor sabor</p>
                    </div>
                    <div style="background:rgba(0,255,136,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ve); font-weight:bold; margin:0 0 5px 0">✓ Locales</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Apoyas a productores de Maravatío</p>
                    </div>
                    <div style="background:rgba(0,255,136,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ve); font-weight:bold; margin:0 0 5px 0">✓ Cocina en casa</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Más saludable que los procesados</p>
                    </div>
                </div>
            </div>
        </div>

        <div id="cereales_legumbres_sec" class="seccion">
            <h1 style="color:var(--am); margin:0 0 20px 0">🌽 Cereales & Legumbres - Energía Sostenida</h1>

            <div class="panel" style="background:rgba(255,204,0,0.05); border-left:3px solid var(--am)">
                <h3 style="margin-top:0; color:var(--am)">ℹ️ ¿Por qué son importantes?</h3>
                <p>Cereales y legumbres proporcionan <strong>carbohidratos complejos y proteína vegetal</strong>. Mantienen la energía durante todo el día, ayudan a la saciedad y son económicos. Se recomienda <strong>6 porciones diarias</strong> (repartidas).</p>
                <ul style="color:#ccc;">
                    <li><strong>Carbohidratos:</strong> Energía para el cuerpo y cerebro</li>
                    <li><strong>Proteína vegetal:</strong> Para músculos y tejidos (legumbres)</li>
                    <li><strong>Fibra:</strong> Mantiene saciedad</li>
                    <li><strong>Económicos:</strong> Rendimiento por precio</li>
                </ul>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px;">
                <div class="panel" style="border-top:3px solid #ffa500">
                    <h3 style="color:#ffa500; margin-top:0">🌽 Cereales (Naranjas)</h3>
                    <div style="display:grid; gap:10px;">
                        <div style="background:rgba(255,165,0,0.1); padding:10px; border-radius:5px;">
                            <p style="margin:0; color:#ccc; font-size:13px">Incluyen: Arroz, maíz, pan, pasta, avena</p>
                        </div>
                        <div style="background:rgba(255,165,0,0.1); padding:10px; border-radius:5px;">
                            <p style="margin:0; color:var(--am); font-weight:bold; font-size:12px">Arroz integral: Mejor que blanco</p>
                        </div>
                        <div style="background:rgba(255,165,0,0.1); padding:10px; border-radius:5px;">
                            <p style="margin:0; color:#ccc; font-size:13px"><strong>Panes:</strong> Integrales son más nutritivos</p>
                        </div>
                    </div>
                </div>

                <div class="panel" style="border-top:3px solid var(--am)">
                    <h3 style="color:var(--am); margin-top:0">🫘 Legumbres (Amarillas)</h3>
                    <div style="display:grid; gap:10px;">
                        <div style="background:rgba(255,204,0,0.1); padding:10px; border-radius:5px;">
                            <p style="margin:0; color:#ccc; font-size:13px">Incluyen: Frijoles, lentejas, garbanzos, habas</p>
                        </div>
                        <?php foreach ($solo_legumbres as $l): ?>
                            <div style="display:flex; justify-content:space-between; padding:8px; background:rgba(255,204,0,0.05); border-radius:5px;">
                                <span><?= e($l['i'] . ' ' . $l['n']); ?></span>
                                <span style="color:var(--am); font-weight:bold">$<?= number_format($l['pa'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="panel" style="background:rgba(255,204,0,0.05)">
                <h3 style="color:var(--am); margin-top:0">⚡ Proteína Completa = Cereales + Legumbres</h3>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; padding:15px; text-align:center;">
                    <div>
                        <p style="margin:0; font-size:24px">🌽</p>
                        <p style="color:#ccc; margin:5px 0 0 0">Cereal</p>
                        <p style="color:var(--am); font-weight:bold; margin:3px 0">Arroz, maíz</p>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:center;">
                        <p style="color:var(--am); font-weight:bold; font-size:20px">+</p>
                    </div>
                    <div>
                        <p style="margin:0; font-size:24px">🫘</p>
                        <p style="color:#ccc; margin:5px 0 0 0">Legumbre</p>
                        <p style="color:var(--am); font-weight:bold; margin:3px 0">Frijoles, lentejas</p>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:center;">
                        <p style="color:var(--am); font-weight:bold; font-size:20px">=</p>
                    </div>
                    <div style="grid-column:1/-1; background:rgba(255,204,0,0.2); padding:10px; border-radius:5px;">
                        <p style="color:var(--am); font-weight:bold; margin:0">🔥 PROTEÍNA COMPLETA</p>
                        <p style="color:#ccc; font-size:12px; margin:5px 0 0 0">Todos los aminoácidos que tu cuerpo necesita</p>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h3 style="color:var(--am)">📝 Legumbres destacadas</h3>
                <div style="display:grid; gap:12px;">
                    <?php foreach ($solo_legumbres as $l): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; padding:12px; border-radius:16px; background:rgba(255,204,0,0.05);">
                            <div>
                                <div style="font-size:16px"><?= e($l['i'] . ' ' . $l['n']); ?></div>
                                <div style="color:#888; font-size:12px"><?= e($l['m']); ?></div>
                            </div>
                            <div style="text-align:right">
                                <div style="font-weight:bold; color:var(--az);">$<?= number_format($l['pa'], 2); ?></div>
                                <div style="color:<?= $l['v'] > 0 ? 'var(--ro)' : 'var(--ve)'; ?>; font-size:12px;"><?= ($l['v'] > 0 ? '+' : '') . e($l['v']); ?>%</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="panel" style="background:rgba(255,204,0,0.05)">
                <h3 style="color:var(--am); margin-top:0">💡 Recetas Prácticas</h3>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:15px;">
                    <div style="background:rgba(255,204,0,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--am); font-weight:bold; margin:0 0 5px 0">🍲 Arroz con Frijoles</p>
                        <p style="font-size:12px; color:#ccc; margin:0">Plato mexicano clásico, completo y económico</p>
                    </div>
                    <div style="background:rgba(255,204,0,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--am); font-weight:bold; margin:0 0 5px 0">🥘 Lentejas Guisadas</p>
                        <p style="font-size:12px; color:#ccc; margin:0">Rica en proteína, lista en 30 minutos</p>
                    </div>
                    <div style="background:rgba(255,204,0,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--am); font-weight:bold; margin:0 0 5px 0">🌯 Tacos de Maíz</p>
                        <p style="font-size:12px; color:#ccc; margin:0">Con frijoles refritos, comida completa</p>
                    </div>
                    <div style="background:rgba(255,204,0,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--am); font-weight:bold; margin:0 0 5px 0">🥙 Garbanzos Tostados</p>
                        <p style="font-size:12px; color:#ccc; margin:0">Snack proteico, económico y sabroso</p>
                    </div>
                </div>
            </div>
        </div>

        <div id="proteinas_sec" class="seccion">
            <h1 style="color:var(--ro); margin:0 0 20px 0">🥩 Proteínas - Construye tu Cuerpo</h1>

            <div class="panel" style="background:rgba(255,77,77,0.05); border-left:3px solid var(--ro)">
                <h3 style="margin-top:0; color:var(--ro)">ℹ️ ¿Por qué son importantes?</h3>
                <p>Las proteínas son <strong>esenciales para crecer, reparar músculos y producir enzimas</strong>. Vienen de carnes, huevos, productos lácteos, legumbres y frutos secos. Se recomienda <strong>2 a 3 porciones diarias</strong>.</p>
                <ul style="color:#ccc;">
                    <li><strong>Crecimiento:</strong> Especialmente en niños y adolescentes</li>
                    <li><strong>Reparación:</strong> De músculos dañados por ejercicio</li>
                    <li><strong>Saciedad:</strong> Mantiene lleno por más tiempo</li>
                    <li><strong>Inmunidad:</strong> Fortalece defensas</li>
                </ul>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:15px; margin-bottom:20px;">
                <div class="panel" style="border-top:3px solid var(--ro)">
                    <h3 style="color:var(--ro); margin-top:0">🥩 Carnes (Rojas)</h3>
                    <div style="background:rgba(255,77,77,0.1); padding:10px; border-radius:5px; margin-bottom:10px;">
                        <p style="margin:0; color:#ccc; font-size:13px"><strong>Res, cerdo, pollo, pavo</strong> - Altas en proteína y hierro</p>
                    </div>
                    <ul style="color:#ccc; font-size:12px; padding-left:15px;">
                        <li>Pollo: Más bajo en grasa</li>
                        <li>Res: Rica en hierro</li>
                        <li>Pavo: Proteína magra</li>
                    </ul>
                </div>

                <div class="panel" style="border-top:3px solid #ffcc00">
                    <h3 style="color:#ffcc00; margin-top:0">🥚 Huevos (Amarillos)</h3>
                    <div style="background:rgba(255,204,0,0.1); padding:10px; border-radius:5px; margin-bottom:10px;">
                        <p style="margin:0; color:#ccc; font-size:13px"><strong>Proteína completa</strong> - Económicos y versátiles</p>
                    </div>
                    <ul style="color:#ccc; font-size:12px; padding-left:15px;">
                        <li>Clara: Sin grasa</li>
                        <li>Yema: Vitaminas y grasas buenas</li>
                        <li>Precio muy competitivo</li>
                    </ul>
                </div>

                <div class="panel" style="border-top:3px solid #87ceeb">
                    <h3 style="color:#87ceeb; margin-top:0">🐟 Pescados (Azules)</h3>
                    <div style="background:rgba(135,206,235,0.1); padding:10px; border-radius:5px; margin-bottom:10px;">
                        <p style="margin:0; color:#ccc; font-size:13px"><strong>Omega-3</strong> - Para corazón y cerebro</p>
                    </div>
                    <ul style="color:#ccc; font-size:12px; padding-left:15px;">
                        <li>Atún: Rico en proteína</li>
                        <li>Sardinas: Calcio en las espinas</li>
                        <li>Ayuda al corazón</li>
                    </ul>
                </div>

                <div class="panel" style="border-top:3px solid #f0ad4e">
                    <h3 style="color:#f0ad4e; margin-top:0">🧀 Lácteos (Blancos)</h3>
                    <div style="background:rgba(240,173,78,0.1); padding:10px; border-radius:5px; margin-bottom:10px;">
                        <p style="margin:0; color:#ccc; font-size:13px"><strong>Calcio</strong> - Para huesos y dientes</p>
                    </div>
                    <ul style="color:#ccc; font-size:12px; padding-left:15px;">
                        <li>Leche: Base de proteína</li>
                        <li>Queso: Más concentrado</li>
                        <li>Yogurt: Probióticos</li>
                    </ul>
                </div>

                <div class="panel" style="border-top:3px solid var(--am)">
                    <h3 style="color:var(--am); margin-top:0">🥜 Frutos Secos (Amarillos)</h3>
                    <div style="background:rgba(255,204,0,0.1); padding:10px; border-radius:5px; margin-bottom:10px;">
                        <p style="margin:0; color:#ccc; font-size:13px"><strong>Proteína + grasas buenas</strong> - Snack saludable</p>
                    </div>
                    <ul style="color:#ccc; font-size:12px; padding-left:15px;">
                        <li>Cacahuates: Proteína vegetal</li>
                        <li>Almendras: Grasas buenas</li>
                        <li>Nueces: Omega-3</li>
                    </ul>
                </div>
            </div>

            <div class="panel">
                <h3 style="color:var(--ro)">📊 Proteína por Porción (aprox.)</h3>
                <table style="font-size:12px;">
                    <thead>
                        <tr><th>Alimento</th><th>Porción</th><th>Proteína</th><th>Precio</th><th>Relación</th></tr>
                    </thead>
                    <tbody>
                        <tr style="background:rgba(255,77,77,0.05)"><td>Pollo</td><td>100g</td><td style="font-weight:bold">31g</td><td>Medio</td><td style="color:var(--ve)">★★★★★</td></tr>
                        <tr style="background:rgba(255,204,0,0.05)"><td>Huevo</td><td>1 unidad</td><td style="font-weight:bold">6g</td><td style="color:var(--ve)">Bajo</td><td style="color:var(--ve)">★★★★★</td></tr>
                        <tr style="background:rgba(255,77,77,0.05)"><td>Carne de res</td><td>100g</td><td style="font-weight:bold">26g</td><td>Alto</td><td style="color:var(--ro)">★★★</td></tr>
                        <tr style="background:rgba(135,206,235,0.05)"><td>Atún (enlatado)</td><td>100g</td><td style="font-weight:bold">22g</td><td>Medio</td><td style="color:var(--ve)">★★★★</td></tr>
                        <tr style="background:rgba(240,173,78,0.05)"><td>Leche</td><td>200ml</td><td style="font-weight:bold">6.4g</td><td style="color:var(--ve)">Bajo</td><td style="color:var(--ve)">★★★★★</td></tr>
                        <tr style="background:rgba(255,204,0,0.05)"><td>Frijoles</td><td>100g</td><td style="font-weight:bold">8g</td><td style="color:var(--ve)">Muy bajo</td><td style="color:var(--ve)">★★★★★</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="panel" style="background:rgba(255,77,77,0.05)">
                <h3 style="color:var(--ro); margin-top:0">💡 Consejos Nutricionales</h3>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:15px;">
                    <div style="background:rgba(255,77,77,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ro); font-weight:bold; margin:0 0 5px 0">✓ Variedad</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Alterna entre carnes, huevos, pescado y legumbres</p>
                    </div>
                    <div style="background:rgba(255,77,77,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ro); font-weight:bold; margin:0 0 5px 0">✓ Porciones Moderadas</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Tamaño de la palma de tu mano por comida</p>
                    </div>
                    <div style="background:rgba(255,77,77,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ro); font-weight:bold; margin:0 0 5px 0">✓ Cocina en Casa</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Controlas ingredientes, menos sal</p>
                    </div>
                    <div style="background:rgba(255,77,77,0.1); padding:12px; border-radius:8px;">
                        <p style="color:var(--ro); font-weight:bold; margin:0 0 5px 0">✓ Combina Con V&F</p>
                        <p style="font-size:13px; color:#ccc; margin:0">Proteína + verduras = comida balanceada</p>
                    </div>
                </div>
            </div>
        </div>

        <div id="verduras_sec" class="seccion">
            <div class="panel">
                <h2 style="color:var(--az)">🥬 Solo Verduras</h2>
                <div style="display:grid; gap:12px;">
                    <?php foreach ($solo_verduras as $v): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; padding:12px; border-radius:16px; background:rgba(0,157,255,0.05);">
                            <div>
                                <div style="font-size:16px"><?= e($v['i'] . ' ' . $v['n']); ?></div>
                                <div style="color:#888; font-size:12px"><?= e($v['m']); ?></div>
                            </div>
                            <div style="text-align:right">
                                <div style="font-weight:bold; color:var(--az);">$<?= number_format($v['pa'], 2); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div id="frutas_sec" class="seccion">
            <?php if (empty($solo_frutas)): ?>
                <div class="panel">
                    <p style="color:#cbd5e1; padding:20px; text-align:center;">No hay productos en esta categoría</p>
                </div>
            <?php else: ?>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:15px; margin-bottom:20px;">
                    <div class="panel" style="text-align:center">
                        <p style="color:#888; font-size:12px; margin:0">PRECIO PROMEDIO</p>
                        <h3 style="color:var(--az); margin:5px 0">$<?= number_format($promedioFrutas, 2); ?></h3>
                    </div>
                    <div class="panel" style="text-align:center">
                        <p style="color:#888; font-size:12px; margin:0">MÁS CARO</p>
                        <h3 style="color:var(--ro); margin:5px 0">$<?= number_format($maximoFrutas, 2); ?></h3>
                    </div>
                    <div class="panel" style="text-align:center">
                        <p style="color:#888; font-size:12px; margin:0">MÁS BARATO</p>
                        <h3 style="color:var(--ve); margin:5px 0">$<?= number_format($minimoFrutas, 2); ?></h3>
                    </div>
                </div>

                <div class="panel">
                    <h3 style="color:var(--az); margin-top:0">📈 Distribución de Precios</h3>
                    <div style="height:300px;">
                        <canvas id="frutasChart"></canvas>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div id="salud_sec" class="seccion">
            <div class="panel">
                <h2 style="color:#00ff88;">💚 Salud y Nutrición</h2>
                <div style="display:grid; gap:14px;">
                    <?php if (empty($productos_salud)): ?>
                        <p style="color:#888;">No hay datos de salud disponibles.</p>
                    <?php else: ?>
                        <?php foreach ($productos_salud as $s): ?>
                            <div style="display:flex; align-items:center; gap:16px; padding:16px; border-radius:18px; background:rgba(17,24,39,0.95); border:1px solid rgba(34,197,94,0.2);">
                                <div class="nutriscore-bubble nutriscore-<?= strtolower(e($s['ns'])); ?>">
                                    <?= strtoupper(e($s['ns'])); ?>
                                </div>
                                <div>
                                    <div style="font-size:16px; font-weight:bold;"><?= e($s['i'] . ' ' . $s['n']); ?></div>
                                    <div style="color:#888; font-size:12px;">Categoría: <?= e(ucfirst($s['c'])); ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="legumbres_sec" class="seccion">
            <div class="panel">
                <h2 style="color:var(--az)">🫘 Solo Legumbres</h2>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px;">
                    <?php if (empty($solo_legumbres)): ?>
                        <p style="color:#888;">No hay legumbres registradas.</p>
                    <?php else: ?>
                        <?php foreach ($solo_legumbres as $l): ?>
                            <div style="padding:16px; border-radius:16px; background:rgba(255,204,0,0.05); border:1px solid rgba(255,204,0,0.15); display:flex; justify-content:space-between; align-items:center;">
                                <div>
                                    <div style="font-size:16px; font-weight:700; color:var(--az);"><?= e($l['i'] . ' ' . $l['n']); ?></div>
                                    <div style="color:#888; font-size:12px;"><?= e($l['m']); ?></div>
                                </div>
                                <div style="text-align:right;">
                                    <div style="font-weight:bold; color:var(--az);">$<?= number_format($l['pa'], 2); ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="config_sec" class="seccion">
            <div class="panel">
                <h2 style="color:var(--az)">⚙️ Ajustes del Sistema</h2>
                <div style="display:grid; gap:18px;">
                    <div style="padding:20px; border:1px solid #334; border-radius:12px; background:rgba(0,157,255,0.05);">
                        <p style="margin:0 0 8px 0; color:#ccc; font-size:13px">Esta sección no usa tablas</p>
                        <p style="margin:0; font-size:16px; color:var(--ve);">Sincronización MySQL: Conectado</p>
                    </div>
                    <div style="padding:20px; border:1px solid #334; border-radius:12px; background:rgba(0,157,255,0.05);">
                        <p style="margin:0 0 8px 0; color:#ccc; font-size:13px">Ubicación</p>
                        <p style="margin:0; font-size:16px; color:#fff;">Maravatío, Mich.</p>
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px;">
                        <div style="padding:16px; border:1px solid #334; border-radius:12px; background:rgba(0,157,255,0.05);">
                            <p style="margin:0 0 6px 0; color:#ccc; font-size:13px">Modo ahorro</p>
                            <p style="margin:0; color:#fff; font-size:14px;">Reducir animaciones</p>
                        </div>
                        <div style="padding:16px; border:1px solid #334; border-radius:12px; background:rgba(0,157,255,0.05);">
                            <p style="margin:0 0 6px 0; color:#ccc; font-size:13px">Notificaciones</p>
                            <p style="margin:0; color:#fff; font-size:14px;">Activadas</p>
                        </div>
                    </div>
                    <a href="actualizar_precios.php" style="display:inline-block; background:var(--az); color:white; text-decoration:none; padding:12px 20px; border-radius:12px;">Actualizar Precios Manualmente</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        function ver(id, el) {
            document.querySelectorAll('.seccion').forEach((s) => {
                s.style.display = 'none';
                s.classList.remove('activa');
            });

            const seccionActiva = document.getElementById(id);
            if (seccionActiva) {
                seccionActiva.style.display = 'block';
                setTimeout(() => seccionActiva.classList.add('activa'), 10);
            }

            document.querySelectorAll('.nav-item').forEach((btn) => btn.classList.remove('active'));
            if (el) {
                el.classList.add('active');
            }

            if (id === 'inicio' || id === 'frutas_sec') {
                setTimeout(dibujarGraficoFrutas, 100);
            }
        }

        function dibujarGraficoFrutas() {
            const ctx = document.getElementById('frutasChart');
            if (!ctx) return;

            if (window.frutasChartInstance instanceof Chart) {
                window.frutasChartInstance.destroy();
            }

            const frutas = <?= json_encode($solo_frutas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            if (frutas.length === 0) return;

            const nombres = frutas.map((f) => f.n);
            const precios = frutas.map((f) => f.pa);
            const variaciones = frutas.map((f) => f.v);
            const colores = variaciones.map((v) => v >= 5 ? '#ff4d4d' : (v <= -5 ? '#00ff88' : '#ffcc00'));

            window.frutasChartInstance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: nombres,
                    datasets: [{
                        label: 'Precio Actual ($)',
                        data: precios,
                        backgroundColor: colores,
                        borderRadius: 8,
                        borderSkipped: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(255,255,255,0.05)' },
                            ticks: { color: '#888' }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: '#888' }
                        }
                    }
                }
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            setTimeout(dibujarGraficoFrutas, 500);
        });
    </script>
</body>
</html> 