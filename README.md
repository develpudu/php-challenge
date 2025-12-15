# Urbano Express API

API REST para la gestión de pedidos de Urbano Express, desarrollada en PHP con Slim Framework 4. Incluye frontend interactivo con HTMX y AlpineJS, containerización con Docker, y documentación completa con OpenAPI.

## 🚀 Características

- **API REST completa** con autenticación JWT
- **Frontend interactivo** con HTMX y AlpineJS
- **Containerización** con Docker y Docker Compose
- **Base de datos flexible** (SQLite por defecto, MySQL opcional)
- **Testing robusto** con pruebas unitarias y property-based testing
- **Documentación OpenAPI** con Swagger UI integrado
- **Logging completo** con diferentes niveles
- **CORS configurado** para integración frontend

## 📋 Requisitos

- PHP 8.3+
- Composer
- Docker y Docker Compose (recomendado)
- SQLite o MySQL

## 🛠️ Instalación

### Opción 1: Con Docker (Recomendado)

```bash
# Clonar el repositorio
git clone https://github.com/develpudu/php-challenge
cd php-challenge

# Configurar variables de entorno
cp .env.docker.example .env

# Construir y levantar los servicios
make setup

# O manualmente:
docker-compose build
docker-compose up -d
```

### Opción 2: Instalación Local

```bash
# Instalar dependencias
composer install

# Configurar variables de entorno
cp .env.example .env

# Ejecutar migraciones
php migrate.php

# Iniciar servidor de desarrollo
php -S localhost:8080 -t public/
```

## 🔧 Configuración

### Variables de Entorno

```bash
# Aplicación
APP_ENV=production
APP_DEBUG=false
APP_PORT=8080

# Base de datos (SQLite por defecto)
DB_TYPE=sqlite
DB_SQLITE_PATH=./data/database.sqlite

# Para MySQL
# DB_TYPE=mysql
# DB_HOST=localhost
# DB_PORT=3306
# DB_NAME=urbano_express
# DB_USER=root
# DB_PASS=password

# JWT
JWT_SECRET=your-secret-key
JWT_EXPIRATION=3600

# Logging
LOG_LEVEL=info
LOG_PATH=./logs/app.log
```

## 📚 Uso de la API

### Autenticación

```bash
# Obtener token
curl -X POST http://localhost:8080/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username": "admin", "password": "password123"}'
```

### Crear Pedido

```bash
curl -X POST http://localhost:8080/orders \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "customer_name": "Juan Pérez",
    "customer_email": "juan@email.com",
    "customer_phone": "+54 11 1234-5678",
    "delivery_address": "Av. Corrientes 1234, CABA",
    "items": [
      {
        "name": "Producto A",
        "quantity": 2,
        "price": 25.50,
        "sku": "PROD001"
      }
    ]
  }'
```

### Obtener Pedidos

```bash
# Todos los pedidos
curl -H "Authorization: Bearer YOUR_TOKEN" \
  http://localhost:8080/orders

# Pedido específico
curl -H "Authorization: Bearer YOUR_TOKEN" \
  http://localhost:8080/orders/1
```

## 🌐 Frontend

Accede al frontend en: `http://localhost:8080`

### Credenciales de Prueba

- **admin** / password123
- **user** / userpass  
- **demo** / demo123

## 📖 Documentación

- **API Documentation**: `http://localhost:8080/docs`
- **OpenAPI Spec**: `http://localhost:8080/docs/openapi.yaml`
- **Health Check**: `http://localhost:8080/health`

## 🧪 Testing

### Tests PHP (PHPUnit)

```bash
# Todos los tests
make test
# O: ./vendor/bin/phpunit

# Tests por tipo
make test-unit        # Tests unitarios
make test-property    # Property-based tests
make test-integration # Tests de integración

# Con Docker
make test
```

#### Cobertura de Tests PHP

- **102 tests** con **53,611 aserciones**
- Tests unitarios para modelos y servicios
- Property-based tests para validación de propiedades
- Tests de integración frontend-backend
- Tests de completitud de documentación

### Tests Node.js (API Testing)

```bash
# Navegar al directorio de pruebas
cd node-test

# Instalar dependencias
npm install

# Ejecutar todas las pruebas de API
npm test

# Tests específicos
npm run test:auth     # Solo autenticación
npm run test:orders   # Solo pedidos
```

#### Características del Testing Node.js

- **Pruebas automatizadas** de todos los endpoints
- **Datos de prueba** desde archivos JSON (`test-data.json`)
- **Autenticación automática** con JWT
- **Reportes detallados** con colores y estadísticas
- **Modos de ejecución** flexibles
- **25+ pruebas** incluyendo CRUD completo de pedidos

#### Ejemplo de Uso

```bash
# Configurar URL de la API (opcional)
export API_URL=http://localhost:8080

# Ejecutar pruebas completas
cd node-test && npm test

# Salida esperada:
# ✅ Health check passed
# ✅ Authentication successful  
# ✅ Order created successfully: ID 8
# ✅ Retrieved 7 orders
# Success Rate: 100.0%
```

## 🐳 Docker

### Comandos Útiles

```bash
# Levantar servicios
make up              # Solo app
make up-mysql        # Con MySQL
make up-full         # Todos los servicios

# Logs y debugging
make logs            # Ver logs
make shell           # Acceder al contenedor
make health          # Verificar salud

# Mantenimiento
make clean           # Limpiar recursos
make backup-db       # Backup de base de datos
```

### Servicios Disponibles

- **app**: Aplicación principal (PHP + Nginx)
- **mysql**: Base de datos MySQL (opcional)
- **redis**: Cache Redis (opcional)
- **nginx**: Proxy reverso (opcional)

## 🏗️ Arquitectura

```
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│   Frontend      │    │   API REST      │    │   Database      │
│   (HTMX +       │◄──►│   (Slim 4)      │◄──►│   (SQLite/      │
│   AlpineJS)     │    │                 │    │   MySQL)        │
└─────────────────┘    └─────────────────┘    └─────────────────┘
```

### Componentes

- **Controllers**: Manejo de requests HTTP
- **Services**: Lógica de negocio
- **Repositories**: Acceso a datos
- **Models**: Entidades de dominio
- **Middleware**: Autenticación, CORS, logging

## 🔒 Seguridad

- Autenticación JWT con expiración
- Validación de entrada estricta
- Sanitización de datos
- Headers de seguridad configurados
- Rate limiting (configurable)

## 📊 Logging

Los logs se almacenan en `./logs/` con diferentes niveles:

- **ERROR**: Errores críticos
- **WARNING**: Advertencias
- **INFO**: Información general
- **DEBUG**: Información de debugging

## 🚀 Despliegue

### Producción con Docker

```bash
# Usar configuración de producción
cp .env.docker.example .env
# Editar variables para producción

# Construir para producción
make prod-build
make prod-up
```

### Variables de Producción

```bash
APP_ENV=production
APP_DEBUG=false
JWT_SECRET=your-very-secure-secret-key
DB_TYPE=mysql
# ... otras configuraciones
```

## 🤝 Desarrollo

### Estructura del Proyecto

```
php-challenge/
├── src/                 # Código fuente
│   ├── Controllers/     # Controladores HTTP
│   ├── Services/        # Lógica de negocio
│   ├── Repositories/    # Acceso a datos
│   ├── Models/          # Modelos de dominio
│   ├── Middleware/      # Middleware HTTP
│   └── Config/          # Configuración
├── tests/               # Tests PHP (PHPUnit)
│   ├── Unit/           # Tests unitarios
│   ├── Property/       # Property-based tests
│   └── Integration/    # Tests de integración
├── node-test/          # Tests Node.js (API Testing)
│   ├── test-api.js     # Script principal de pruebas
│   ├── test-data.json  # Datos de prueba
│   ├── package.json    # Configuración Node.js
│   └── README.md       # Documentación de pruebas
├── public/             # Frontend y assets
├── docker/             # Configuración Docker
├── docs/               # Documentación
└── logs/               # Archivos de log
```

### Estándares de Código

```bash
# Análisis estático
composer phpstan

# Code style
composer cs-check
composer cs-fix
```

## 📝 Changelog

### v1.0.0 - 15-12-2025

- ✅ API REST completa con autenticación JWT
- ✅ Frontend interactivo con HTMX/AlpineJS
- ✅ Containerización con Docker
- ✅ Testing robusto (102 tests, 53k+ aserciones)
- ✅ Documentación OpenAPI completa
- ✅ Soporte SQLite y MySQL
- ✅ Logging y monitoreo

## 🐛 Troubleshooting

### Problemas Comunes

**Error de permisos en logs/**
```bash
chmod -R 777 logs/
chmod -R 777 data/
```

**Base de datos no inicializada**
```bash
php migrate.php
# O con Docker:
make migrate
```

**Puerto ocupado**
```bash
# Cambiar puerto en .env
APP_PORT=8081
```

## 📄 Licencia

MIT License - ver archivo LICENSE para detalles.

## 👥 Contribución

1. Fork el proyecto
2. Crear feature branch (`git checkout -b feature/nueva-funcionalidad`)
3. Commit cambios (`git commit -am 'Agregar nueva funcionalidad'`)
4. Push al branch (`git push origin feature/nueva-funcionalidad`)
5. Crear Pull Request

## 📞 Soporte

Para soporte técnico o preguntas:

- **Issues**: Crear issue en GitHub
- **Email**: api-support@urbanoexpress.com
- **Documentación**: `http://localhost:8080/docs`