<?php
// Archivo de prueba para verificar el funcionamiento
echo "<h1>🧪 Prueba del Sistema EcoAnalyzer</h1>";

// Conexión a BD
$host = "localhost";
$user = "root";
$pass = "";
$db = "ecoanalyzer_db";

$conexion = new mysqli($host, $user, $pass, $db);

if ($conexion->connect_error) {
    die("❌ Error de conexión: " . $conexion->connect_error);
}

echo "✅ Conexión a base de datos exitosa<br>";

// Verificar tabla productos
$result = $conexion->query("SHOW COLUMNS FROM productos LIKE 'precio_actual'");
if ($result->num_rows > 0) {
    echo "✅ Tabla productos actualizada correctamente<br>";
} else {
    echo "❌ Tabla productos no tiene columna precio_actual<br>";
}

// Contar productos
$result = $conexion->query("SELECT COUNT(*) as total FROM productos");
$row = $result->fetch_assoc();
echo "📊 Total de productos: " . $row['total'] . " (esperado: 30)<br>";

// Mostrar categorías
$result = $conexion->query("SELECT DISTINCT categoria FROM productos ORDER BY categoria");
echo "📂 Categorías encontradas: ";
$categorias = [];
while ($row = $result->fetch_assoc()) {
    $categorias[] = $row['categoria'];
}
echo implode(", ", $categorias) . "<br>";
echo "📊 Total esperado: 6 categorías (verduras, frutas, legumbres, lacteos, carnes, abarrotes)<br><br>";

// Mostrar algunos productos
echo "<h3>📋 Muestra de productos:</h3>";
$result = $conexion->query("SELECT nombre, precio_actual, precio_anterior, variacion, categoria FROM productos LIMIT 5");
while ($row = $result->fetch_assoc()) {
    echo "• {$row['nombre']} ({$row['categoria']}): \${$row['precio_actual']} (var: {$row['variacion']}%)<br>";
}

echo "<br><a href='index.php'>🏠 Ir al Dashboard</a> | <a href='login.php'>🔐 Ir al Login</a>";
?>