<?php
// actualizar_precios.php
// Actualiza los precios desde SerpApi Google Shopping y guarda los cambios en la base de datos.

$host = "localhost";
$user = "root";
$pass = "";
$db = "ecoanalyzer_db";
$apiKey = "f7d0b95e6af1ab50e918c38bc0c4f86c17456b848ff8f5838bc97059e5f25a71";

$conexion = new mysqli($host, $user, $pass, $db);
if ($conexion->connect_error) {
    die("<h2 style='color:white; background:red; padding:20px;'>Error de conexión: " . $conexion->connect_error . "</h2>");
}
$conexion->set_charset('utf8mb4');

require_once 'salud_openfood.php';

function obtenerPrecioSerpApi(string $consulta, string $apiKey): ?float {
    $url = "https://serpapi.com/search.json?engine=google_shopping&q=" . urlencode($consulta) . "&api_key=" . urlencode($apiKey) . "&hl=es&gl=mx";

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $texto = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($texto === false || empty($texto)) {
        return null;
    }

    $data = json_decode($texto, true);
    if (!is_array($data)) {
        return null;
    }

    if (isset($data['shopping_results']) && is_array($data['shopping_results'])) {
        foreach ($data['shopping_results'] as $item) {
            if (!empty($item['price'])) {
                $precio = parsearPrecio($item['price']);
                if ($precio !== null) {
                    return $precio;
                }
            }
            if (!empty($item['retail_price'])) {
                $precio = parsearPrecio($item['retail_price']);
                if ($precio !== null) {
                    return $precio;
                }
            }
            if (!empty($item['shopping_result']['price'])) {
                $precio = parsearPrecio($item['shopping_result']['price']);
                if ($precio !== null) {
                    return $precio;
                }
            }
        }
    }

    if (isset($data['price']) && !empty($data['price'])) {
        return parsearPrecio($data['price']);
    }

    return null;
}

function parsearPrecio(string $texto): ?float {
    $limpio = str_replace(['$', 'USD', 'MXN', '€', 'EUR', '£', 'GBP', '¥', 'JPY', ' '], '', $texto);
    $limpio = str_replace(',', '.', $limpio);
    $limpio = preg_replace('/[^0-9\.]/', '', $limpio);
    if ($limpio === '' || !is_numeric($limpio)) {
        return null;
    }
    return round((float)$limpio, 2);
}

// Asegurarse de que exista la columna de semáforo
$columnCheck = $conexion->query("SHOW COLUMNS FROM productos LIKE 'semaforo'");
if ($columnCheck && $columnCheck->num_rows === 0) {
    $conexion->query("ALTER TABLE productos ADD COLUMN semaforo VARCHAR(20) NOT NULL DEFAULT 'verde' AFTER mensaje");
}

// Asegurarse de que exista la columna nutriscore
$columnCheckNutriscore = $conexion->query("SHOW COLUMNS FROM productos LIKE 'nutriscore'");
if ($columnCheckNutriscore && $columnCheckNutriscore->num_rows === 0) {
    $conexion->query("ALTER TABLE productos ADD COLUMN nutriscore VARCHAR(5) DEFAULT NULL AFTER semaforo");
}

// Asegurarse de que exista la columna product_image
$columnCheckImage = $conexion->query("SHOW COLUMNS FROM productos LIKE 'product_image'");
if ($columnCheckImage && $columnCheckImage->num_rows === 0) {
    $conexion->query("ALTER TABLE productos ADD COLUMN product_image TEXT DEFAULT NULL AFTER nutriscore");
}

$result = $conexion->query("SELECT id, nombre, precio_actual FROM productos ORDER BY nombre");
if (!$result) {
    die("<h2 style='color:white; background:red; padding:20px;'>Error: " . $conexion->error . "</h2>");
}

$actualizados = 0;
$noEncontrados = [];
$errores = [];

$stmt = $conexion->prepare("UPDATE productos SET precio_anterior = ?, precio_actual = ?, variacion = ?, mensaje = ?, semaforo = ?, nutriscore = ?, product_image = ? WHERE id = ?");
if (!$stmt) {
    die("<h2 style='color:white; background:red; padding:20px;'>Error preparando la consulta: " . $conexion->error . "</h2>");
}

while ($row = $result->fetch_assoc()) {
    $nombre = trim($row['nombre']);
    $precioGuardado = (float)$row['precio_actual'];
    $precioApi = obtenerPrecioSerpApi($nombre, $apiKey);

    if ($precioApi === null) {
        $noEncontrados[] = $nombre;
        continue;
    }

    $precioAnterior = $precioGuardado;
    $variacion = $precioAnterior > 0 ? round((($precioApi - $precioAnterior) / $precioAnterior) * 100, 1) : 0.0;
    $mensaje = $precioApi > $precioGuardado ? 'Caro' : ($precioApi < $precioGuardado ? 'Baja' : 'Estable');
    $semaforo = $precioApi > $precioGuardado ? 'rojo' : ($precioApi < $precioGuardado ? 'verde' : 'amarillo');

    // Obtener datos de salud
    $healthData = fetchProductData($nombre);
    $nutriscore = $healthData['success'] ? strtoupper($healthData['nutriscore']) : '';
    $productImage = $healthData['success'] ? $healthData['image_url'] : '';

    $stmt->bind_param('ddsssssi', $precioAnterior, $precioApi, $variacion, $mensaje, $semaforo, $nutriscore, $productImage, $row['id']);
    if ($stmt->execute()) {
        $actualizados++;
    } else {
        $errores[] = "{$nombre}: " . $stmt->error;
    }
}
$stmt->close();
$conexion->close();

?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Actualizar Precios | EcoAnalyzer</title>
    <style>
        body { font-family: Arial, sans-serif; background:#07101a; color:#eee; padding:30px; }
        .panel { background:#111827; border:1px solid #234; padding:20px; border-radius:16px; max-width:900px; margin:auto; }
        h1 { margin-top:0; color:#00d1ff; }
        .badge { display:inline-block; padding:8px 14px; border-radius:999px; margin:4px 4px 0 0; font-size:12px; }
        .success { background:#0f5132; color:#b8f6c7; }
        .warning { background:#7a5f0b; color:#fff5c2; }
        .error { background:#7f1d1d; color:#ffd6d6; }
        a { color:#57c7ff; text-decoration:none; }
    </style>
</head>
<body>
    <div class="panel">
        <h1>Actualización de precios completada</h1>
        <p>Productos actualizados: <strong><?php echo $actualizados; ?></strong></p>
        <?php if (!empty($noEncontrados)): ?>
            <div class="badge warning">No encontrados: <?php echo implode(', ', $noEncontrados); ?></div>
        <?php endif; ?>
        <?php if (!empty($errores)): ?>
            <div class="badge error">Errores: <?php echo implode(' | ', $errores); ?></div>
        <?php endif; ?>
        <p style="margin-top:20px;"><a href="index.php">Volver al dashboard</a></p>
    </div>
</body>
</html>
