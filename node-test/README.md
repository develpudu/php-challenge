# Node.js API Testing Suite

Script de prueba automatizada para la API de Urbano Express desarrollado en Node.js. Permite probar todos los endpoints de la API de forma automatizada leyendo datos desde archivos JSON.

## 🚀 Características

- **Pruebas automatizadas** de todos los endpoints de la API
- **Datos de prueba** cargados desde archivos JSON
- **Autenticación automática** con JWT
- **Reportes detallados** con colores y estadísticas
- **Modos de ejecución** flexibles (completo, solo auth, solo pedidos)
- **Logging completo** con timestamps y códigos de estado

## 📋 Requisitos

- Node.js 16+
- npm o yarn
- API de Urbano Express ejecutándose (por defecto en `http://localhost:8080`)

## 🛠️ Instalación

```bash
# Navegar al directorio de pruebas
cd node-test

# Instalar dependencias
npm install

# O con yarn
yarn install
```

## 🔧 Configuración

### Variables de Entorno

```bash
# URL de la API (opcional, por defecto localhost:8080)
export API_URL=http://localhost:8080

# O crear archivo .env
echo "API_URL=http://localhost:8080" > .env
```

### Datos de Prueba

Los datos de prueba se encuentran en `test-data.json` y contienen:

- **5 pedidos de ejemplo** con diferentes productos
- **Información completa** de clientes (nombre, email, teléfono, dirección)
- **Items variados** con precios, cantidades y SKUs
- **Formato JSON válido** compatible con la API

## 📚 Uso

### Ejecución Completa

```bash
# Ejecutar todas las pruebas
npm test

# O directamente con node
node test-api.js
```

### Modos Específicos

```bash
# Solo pruebas de autenticación
npm run test:auth
# O: node test-api.js --auth-only

# Solo pruebas de pedidos
npm run test:orders
# O: node test-api.js --orders-only
```

### Ejemplo de Salida

```
[2025-12-15T10:30:00.000Z] ℹ️  Starting API tests...
[2025-12-15T10:30:00.001Z] ℹ️  Base URL: http://localhost:8080
[2025-12-15T10:30:00.002Z] ✅ Loaded test data with 5 orders
[2025-12-15T10:30:00.010Z] ℹ️  Testing health check endpoint...
[2025-12-15T10:30:00.025Z] ✅ Health check passed
[2025-12-15T10:30:00.026Z] ℹ️  Authenticating with API...
[2025-12-15T10:30:00.150Z] ✅ Authentication successful
[2025-12-15T10:30:00.151Z] ℹ️  Starting authentication tests...
[2025-12-15T10:30:00.200Z] ✅ Invalid credentials correctly rejected
[2025-12-15T10:30:00.201Z] ℹ️  Starting order tests...
[2025-12-15T10:30:00.350Z] ✅ Order created successfully: ID 8
[2025-12-15T10:30:00.450Z] ✅ Order created successfully: ID 9
...

==================================================
TEST RESULTS
==================================================
Total Tests: 25
Passed: 25
Failed: 0
Success Rate: 100.0%
==================================================
```

## 🧪 Pruebas Incluidas

### Pruebas de Salud
- ✅ Health check endpoint (`/health`)

### Pruebas de Autenticación
- ✅ Login con credenciales válidas
- ✅ Rechazo de credenciales inválidas
- ✅ Validación de token JWT

### Pruebas de Pedidos
- ✅ Creación de pedidos desde JSON
- ✅ Obtención de lista de pedidos
- ✅ Obtención de pedido específico
- ✅ Actualización de estado de pedidos
- ✅ Validación de estructura de respuesta

## 📊 Estructura de Datos

### Formato de Pedido en JSON

```json
{
  "customer_name": "Juan Pérez",
  "customer_email": "juan.perez@email.com",
  "customer_phone": "+54 11 1234-5678",
  "delivery_address": "Av. Corrientes 1234, CABA, Buenos Aires",
  "items": [
    {
      "name": "Producto A",
      "quantity": 2,
      "price": 25.50,
      "sku": "PROD001"
    }
  ]
}
```

### Estados de Pedido Válidos

- `pending` - Pendiente
- `processing` - En proceso
- `shipped` - Enviado
- `delivered` - Entregado
- `cancelled` - Cancelado

## 🔧 Personalización

### Agregar Nuevos Datos de Prueba

Edita `test-data.json` para agregar más pedidos:

```json
{
  "orders": [
    {
      "customer_name": "Nuevo Cliente",
      "customer_email": "nuevo@email.com",
      "customer_phone": "+54 11 0000-0000",
      "delivery_address": "Nueva Dirección",
      "items": [
        {
          "name": "Nuevo Producto",
          "quantity": 1,
          "price": 100.00,
          "sku": "NEW001"
        }
      ]
    }
  ]
}
```

### Modificar Credenciales

Edita `test-api.js` línea 45 para cambiar las credenciales:

```javascript
const response = await axios.post(`${this.baseURL}/auth/login`, {
    username: 'tu_usuario',
    password: 'tu_password'
});
```

### Agregar Nuevas Pruebas

Extiende la clase `ApiTester` con nuevos métodos:

```javascript
async testCustomEndpoint() {
    try {
        const response = await axios.get(`${this.baseURL}/custom`, {
            headers: { 'Authorization': `Bearer ${this.token}` }
        });
        this.log('Custom test passed', 'success');
        this.results.passed++;
    } catch (error) {
        this.log(`Custom test failed: ${error.message}`, 'error');
        this.results.failed++;
    }
    this.results.total++;
}
```

## 🐛 Troubleshooting

### Error de Conexión

```bash
# Verificar que la API esté ejecutándose
curl http://localhost:8080/health

# Verificar puerto correcto
export API_URL=http://localhost:8081
```

### Error de Autenticación

```bash
# Verificar credenciales en la base de datos
# Las credenciales por defecto son: admin/password123
```

### Dependencias Faltantes

```bash
# Reinstalar dependencias
rm -rf node_modules package-lock.json
npm install
```

## 📈 Integración Continua

### GitHub Actions

```yaml
name: API Tests
on: [push, pull_request]
jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v2
      - uses: actions/setup-node@v2
        with:
          node-version: '16'
      - run: cd node-test && npm install
      - run: cd node-test && npm test
```

### Docker

```dockerfile
FROM node:16-alpine
WORKDIR /app
COPY package*.json ./
RUN npm install
COPY . .
CMD ["npm", "test"]
```

## 📄 Licencia

MIT License - ver archivo LICENSE para detalles.