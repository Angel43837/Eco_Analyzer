# EcoAnalyzer - Sistema de Apoyo Familiar

Un dashboard moderno para el análisis de precios de productos básicos en Maravatío, Michoacán.

## 🚀 Características Principales

### 📊 Precios Reales
- **Precios actuales** de productos en tiempo real
- **Comparación** con precios anteriores
- **Variaciones porcentuales** objetivas
- **Unidades de medida** específicas (kg, pieza, litro)

### 📂 Categorías Organizadas
- **🥬 Verduras**: Lechuga, tomate, zanahoria, cebolla, papa, brócoli
- **🍎 Frutas**: Manzana, plátano, naranja, pera, uva, sandía
- **🫘 Legumbres**: Frijol, maíz, arroz, lentejas
- **🥛 Lácteos**: Leche, quesos, yogurt
- **🥩 Carnes**: Carne de res, pollo, chicharrón, pescado, huevos
- **🛒 Abarrotes**: Pan, mantequilla, café, azúcar, pasta

### 📈 Gráficas Interactivas
- **Tendencias por categoría** (barras apiladas)
- **Top productos** con mayor variación
- **Estadísticas en tiempo real**

### 💰 Cálculos de Presupuesto
- **Gastos semanales** basados en precios reales
- **Presupuesto mensual** familiar
- **Alertas de saldo** disponible

## 🛠️ Instalación

1. **XAMPP**: Asegúrate de tener Apache y MySQL corriendo
2. **Base de datos**: El sistema se auto-configura al primer uso
3. **Archivos**: Coloca todos los archivos en `C:\xampp\htdocs\EcoAnalyzer_Project\`
4. **Acceso**: Ve a `http://localhost/EcoAnalyzer_Project/login.php`

## 🔐 Sistema de Login

- **Usuario**: `admin`
- **Contraseña**: `admin`
- **Sesiones seguras** con PHP

## 📁 Estructura de Archivos

```
EcoAnalyzer_Project/
├── index.php          # Dashboard principal
├── login.php          # Página de login
├── logout.php         # Cierre de sesión
├── logo.svg           # Logo del sistema
├── test.php           # Archivo de pruebas
└── setup_db.php       # Configuración inicial (opcional)
```

## 🗄️ Base de Datos

### Tabla: `productos`
- `id` - Identificador único
- `icono` - Emoji del producto
- `nombre` - Nombre del producto
- `precio_actual` - Precio actual (decimal)
- `precio_anterior` - Precio anterior (decimal)
- `unidad` - Unidad de medida
- `categoria` - Categoría del producto
- `variacion` - Variación porcentual
- `mensaje` - Estado (Subió/Bajó/Estable)

### Tabla: `historial_precios`
- `id` - Identificador único
- `producto_id` - ID del producto
- `precio` - Precio histórico
- `fecha` - Fecha del registro

## 🎯 Semáforo Inteligente

El semáforo se basa en **datos objetivos**:
- **🟢 Verde**: Más productos bajaron de precio
- **🟡 Amarillo**: Variaciones mixtas
- **🔴 Rojo**: Más productos subieron de precio

## 📱 Navegación

### 🏠 Inicio
- Resumen general y semáforo inteligente
- Monitor de mercado con productos destacados

### 📊 Categorías de Productos
- **🥬 Verduras**: Precios detallados de verduras frescas
- **🍎 Frutas**: Precios detallados de frutas de temporada
- **🫘 Legumbres**: Precios de legumbres y granos
- **🥛 Lácteos**: Precios de productos lácteos
- **🥩 Carnes**: Precios de carnes, pollo y pescados
- **🛒 Abarrotes**: Precios de productos de despensa

### 🛠️ Herramientas
- **⚖️ Comparador**: Compara precios entre productos similares
- **📝 Lista de Compras**: Lista inteligente optimizada por precios
- **📊 Tendencias**: Análisis de tendencias y pronósticos

### 📈 Análisis
- **🚨 Alertas**: Notificaciones inteligentes basadas en precios
- **💡 Recomendaciones**: Sugerencias personalizadas de compra
- **📈 Estadísticas**: Gráficas interactivas y métricas
- **💰 Presupuesto**: Calculadora familiar de gastos

### ⚙️ Sistema
- **🕒 Historial**: Registro de actualizaciones
- **⚙️ Configuración**: Panel completo de administración del sistema

## 🔧 Personalización

### Agregar Productos
```sql
INSERT INTO productos (icono, nombre, precio_actual, precio_anterior, unidad, categoria)
VALUES ('🍅', 'Tomate cherry', 35.50, 32.00, 'kg', 'verduras');
```

### Cambiar Credenciales
Edita `login.php`:
```php
if ($usuario === 'tu_usuario' && $password === 'tu_password') {
```

### Modificar Categorías
Actualiza el array `$categorias` en `index.php`

## 📊 Datos de Ejemplo

El sistema incluye datos realistas de precios en Maravatío:

| Categoría | Producto | Precio Actual | Variación |
|-----------|----------|---------------|-----------|
| Verduras | Lechuga romana | $25.50 | -2.3% |
| Frutas | Manzana roja | $28.90 | +13.8% |
| Legumbres | Frijol negro | $38.90 | -4.9% |
| Lácteos | Queso fresco | $85.00 | +5.6% |
| Carnes | Carne de res | $145.00 | +2.1% |
| Abarrotes | Café soluble | $180.00 | +2.9% |

## 🐛 Solución de Problemas

### Error de conexión
- Verifica que XAMPP esté ejecutándose
- Confirma que MySQL esté activo
- Revisa las credenciales en `index.php`

### Gráficas no cargan
- Verifica conexión a internet (Chart.js se carga desde CDN)
- Revisa consola del navegador (F12)

### Precios no actualizan
- Ejecuta `test.php` para verificar la base de datos
- Revisa que la tabla `productos` tenga las columnas correctas

## 🤝 Contribuir

Para mejorar EcoAnalyzer:
1. Agrega nuevos productos con precios reales
2. Implementa más categorías
3. Mejora las gráficas y visualizaciones
4. Agrega funcionalidades de exportación

## 📄 Licencia

Este proyecto es de uso familiar y educativo.

---

**Desarrollado con ❤️ para la comunidad de Maravatío**