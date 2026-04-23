<?php
// salud_openfood.php
// Funciones modulares para obtener datos de salud de Open Food Facts.

function fetchProductData(string $query): array {
    $query = trim($query);
    if ($query === '') {
        return ['success' => false, 'error' => 'Consulta vacía para Open Food Facts.'];
    }

    if (preg_match('/^\d{6,}$/', $query)) {
        return fetchProductDataByCode($query);
    }

    $code = findOpenFoodFactsCode($query);
    if (!$code) {
        return ['success' => false, 'error' => 'No se encontró el producto en Open Food Facts.'];
    }

    return fetchProductDataByCode($code);
}

function fetchProductDataByCode(string $code): array {
    $url = "https://world.openfoodfacts.org/api/v2/product/" . urlencode($code) . ".json";

    if (!function_exists('curl_init')) {
        return ['success' => false, 'error' => 'cURL no está disponible en el servidor.'];
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || empty($response)) {
        return ['success' => false, 'error' => $curlError ?: 'No hubo respuesta de Open Food Facts.'];
    }

    $data = json_decode($response, true);
    if (!is_array($data) || !isset($data['product']) || empty($data['product'])) {
        return ['success' => false, 'error' => 'Producto no encontrado o respuesta inválida de Open Food Facts.'];
    }

    $product = $data['product'];
    $nutriments = $product['nutriments'] ?? [];

    return [
        'success' => true,
        'code' => $code,
        'product_name' => $product['product_name'] ?? ($product['generic_name'] ?? ''),
        'nutriscore' => strtoupper($product['nutriscore_grade'] ?? $product['nutriscore'] ?? ''),
        'nova_group' => $product['nova_group'] ?? null,
        'image_url' => $product['image_front_url'] ?? $product['image_url'] ?? $product['image_small_url'] ?? null,
        'nutriments' => [
            'energy-kcal' => getNutrimentValue($nutriments, ['energy-kcal_100g', 'energy-kcal', 'energy_100g']),
            'sugars' => getNutrimentValue($nutriments, ['sugars_100g', 'sugars']),
            'sodium' => getNutrimentValue($nutriments, ['sodium_100g', 'salt_100g', 'sodium', 'salt']),
        ],
    ];
}

function getNutrimentValue(array $nutriments, array $keys): ?float {
    foreach ($keys as $key) {
        if (isset($nutriments[$key]) && $nutriments[$key] !== '') {
            return round((float)$nutriments[$key], 2);
        }
    }
    return null;
}

function findOpenFoodFactsCode(string $name): ?string {
    $url = "https://world.openfoodfacts.org/cgi/search.pl?search_terms=" . urlencode($name) . "&search_simple=1&action=process&json=1&page_size=1";

    if (!function_exists('curl_init')) {
        return null;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $response = curl_exec($ch);
    curl_close($ch);

    if ($response === false || empty($response)) {
        return null;
    }

    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['products']) || !isset($data['products'][0]['code'])) {
        return null;
    }

    return $data['products'][0]['code'];
}

function generateEcoAdvice(array $data): string {
    if (empty($data['success']) || $data['success'] === false) {
        return 'No se puede analizar este producto en este momento.';
    }

    $nutriscore = strtoupper($data['nutriscore'] ?? '');
    $sugars = $data['nutriments']['sugars'] ?? null;

    if ($sugars !== null && $sugars > 15) {
        return 'Peligro: Contenido de azúcar muy elevado.';
    }

    if (in_array($nutriscore, ['A', 'B'], true)) {
        return '✅ Opción Saludable: Este producto es ideal para una dieta balanceada en Maravatío.';
    }

    if (in_array($nutriscore, ['D', 'E'], true)) {
        return '⚠️ Alerta de Salud: Alto en procesos industriales. Busca alternativas con menos sellos.';
    }

    return 'Mantén este alimento dentro de una alimentación balanceada.';
}

function renderHealthCard(array $data, ?float $price = null): string {
    if (empty($data['success']) || $data['success'] === false) {
        $error = htmlspecialchars($data['error'] ?? 'No se pudo cargar la información de salud.');
        return "<div class='health-card'><p style='color:#cbd5e1; margin:0;'>" . $error . "</p></div>";
    }

    $nutriscore = htmlspecialchars(strtoupper($data['nutriscore'] ?? 'N/A'));
    $novaGroup = htmlspecialchars($data['nova_group'] ?? 'N/D');
    $imageUrl = htmlspecialchars($data['image_url'] ?? '');
    $advice = htmlspecialchars(generateEcoAdvice($data));
    $energy = $data['nutriments']['energy-kcal'] !== null ? number_format($data['nutriments']['energy-kcal'], 0) . ' kcal' : 'N/A';
    $sugars = $data['nutriments']['sugars'] !== null ? number_format($data['nutriments']['sugars'], 1) . ' g' : 'N/A';
    $sodium = $data['nutriments']['sodium'] !== null ? number_format($data['nutriments']['sodium'], 2) . ' g' : 'N/A';
    $precioHtml = $price !== null ? "<p style='margin:8px 0 0 0; color:#cbd5e1;'>Precio del producto: <strong>$" . number_format($price, 2) . "</strong></p>" : '';
    $imageBlock = $imageUrl ? "<img src='" . $imageUrl . "' alt='Producto' style='width:90px; height:90px; object-fit:cover; border-radius:18px; border:1px solid rgba(0,255,136,0.18);' />" : '';

    return "<div class='health-card'>
        <div style='display:flex; align-items:center; gap:18px; flex-wrap:wrap;'>
            " . $imageBlock . "
            <div style='display:flex; align-items:center; gap:18px; flex:1; min-width:260px;'>
                <div class='nutriscore-bubble'>" . ($nutriscore ?: 'N/A') . "</div>
                <div style='flex:1;'>
                    <p style='margin:0 0 8px 0; color:#cbd5e1; font-size:14px;'>NutriScore: <strong>" . ($nutriscore ?: 'N/A') . "</strong> · NOVA: <strong>" . $novaGroup . "</strong></p>
                    <p style='margin:0 0 8px 0; color:#cbd5e1; font-size:13px;'>Energía: " . $energy . " · Azúcar: " . $sugars . " · Sodio: " . $sodium . "</p>
                    <p style='margin:0; color:#00ff88; font-size:14px; line-height:1.5;'>" . $advice . "</p>
                    " . $precioHtml . "
                </div>
            </div>
        </div>
    </div>";
}

function obtenerConsejoSalud(string $nombreProducto): ?string {
    $data = fetchProductData($nombreProducto);
    if (!$data['success']) {
        return null;
    }
    return strtoupper($data['nutriscore'] ?? '');
}
