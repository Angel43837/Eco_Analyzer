<?php
// Script para actualizar la base de datos
$host = "localhost";
$user = "root";
$pass = "";
$db = "ecoanalyzer_db";

$conexion = new mysqli($host, $user, $pass, $db);

if ($conexion->connect_error) {
    die("Error de conexión: " . $conexion->connect_error);
}

// Actualizar tabla productos con nuevas columnas
$sql = "ALTER TABLE productos
        ADD COLUMN precio_actual DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        ADD COLUMN precio_anterior DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        ADD COLUMN unidad VARCHAR(20) NOT NULL DEFAULT 'kg',
        ADD COLUMN categoria VARCHAR(50) NOT NULL DEFAULT 'general',
        ADD COLUMN fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";

if ($conexion->query($sql) === TRUE) {
    echo "✅ Tabla productos actualizada correctamente<br>";
} else {
    echo "❌ Error actualizando tabla productos: " . $conexion->error . "<br>";
}

// Crear tabla de historial de precios
$sql_historial = "CREATE TABLE IF NOT EXISTS historial_precios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    producto_id INT NOT NULL,
    precio DECIMAL(10,2) NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
)";

if ($conexion->query($sql_historial) === TRUE) {
    echo "✅ Tabla historial_precios creada correctamente<br>";
} else {
    echo "❌ Error creando tabla historial_precios: " . $conexion->error . "<br>";
}

// Insertar datos de ejemplo con precios reales
$productos_ejemplo = [
    ['🥬', 'Lechuga romana', 25.50, 24.80, 'pieza', 'verduras'],
    ['🍅', 'Tomate rojo', 18.90, 19.50, 'kg', 'verduras'],
    ['🥕', 'Zanahoria', 12.30, 11.80, 'kg', 'verduras'],
    ['🧅', 'Cebolla blanca', 15.20, 16.00, 'kg', 'verduras'],
    ['🥔', 'Papa blanca', 14.50, 13.90, 'kg', 'verduras'],
    ['🍎', 'Manzana roja', 28.90, 30.00, 'kg', 'frutas'],
    ['🍌', 'Plátano chiapas', 22.40, 21.80, 'kg', 'frutas'],
    ['🍊', 'Naranja valencia', 16.70, 17.20, 'kg', 'frutas'],
    ['🍐', 'Pera', 32.50, 31.90, 'kg', 'frutas'],
    ['🍇', 'Uva roja', 45.80, 47.00, 'kg', 'frutas'],
    ['🫘', 'Frijol negro', 38.90, 37.50, 'kg', 'legumbres'],
    ['🌽', 'Maíz', 8.50, 8.20, 'kg', 'legumbres'],
    ['🍛', 'Arroz', 26.30, 25.80, 'kg', 'legumbres'],
    ['🥛', 'Leche entera', 24.50, 24.00, 'litro', 'lacteos'],
    ['🧀', 'Queso fresco', 85.00, 82.50, 'kg', 'lacteos']
];

// Limpiar tabla y insertar datos
$conexion->query("TRUNCATE TABLE productos");

$stmt = $conexion->prepare("INSERT INTO productos (icono, nombre, precio_actual, precio_anterior, unidad, categoria, variacion, mensaje) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

foreach ($productos_ejemplo as $prod) {
    $variacion = round((($prod[2] - $prod[3]) / $prod[3]) * 100, 1);
    $mensaje = $variacion > 0 ? 'Subió' : ($variacion < 0 ? 'Bajó' : 'Estable');

    $stmt->bind_param("ssddssss", $prod[0], $prod[1], $prod[2], $prod[3], $prod[4], $prod[5], $variacion, $mensaje);
    $stmt->execute();
}

echo "✅ Datos de ejemplo insertados correctamente<br>";
echo "🎉 Base de datos actualizada exitosamente!<br>";
echo "<a href='index.php'>Ir al dashboard</a>";
?>