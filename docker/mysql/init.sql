-- Urbano Express API - MySQL Initialization Script

-- Create database if not exists
CREATE DATABASE IF NOT EXISTS urbano_express CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Use the database
USE urbano_express;

-- Create orders table
CREATE TABLE IF NOT EXISTS orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_name VARCHAR(255) NOT NULL,
    customer_email VARCHAR(255) NOT NULL,
    customer_phone VARCHAR(20),
    delivery_address TEXT NOT NULL,
    items JSON NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'processing', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_status (status),
    INDEX idx_customer_email (customer_email),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create auth_tokens table
CREATE TABLE IF NOT EXISTS auth_tokens (
    id INT PRIMARY KEY AUTO_INCREMENT,
    token VARCHAR(255) UNIQUE NOT NULL,
    user_id VARCHAR(100) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_token (token),
    INDEX idx_user_id (user_id),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert sample data (optional)
INSERT IGNORE INTO orders (customer_name, customer_email, customer_phone, delivery_address, items, total_amount, status) VALUES
('Juan Pérez', 'juan@example.com', '+54 11 1234-5678', 'Av. Corrientes 1234, CABA', '[{"name": "Producto A", "quantity": 2, "price": 25.50, "sku": "PROD001"}]', 51.00, 'pending'),
('María García', 'maria@example.com', '+54 11 8765-4321', 'Calle Falsa 123, Buenos Aires', '[{"name": "Producto B", "quantity": 1, "price": 100.00, "sku": "PROD002"}]', 100.00, 'processing'),
('Carlos López', 'carlos@example.com', NULL, 'Av. Santa Fe 5678, CABA', '[{"name": "Producto C", "quantity": 3, "price": 15.75, "sku": "PROD003"}]', 47.25, 'shipped');

-- Create user for application
CREATE USER IF NOT EXISTS 'urbano'@'%' IDENTIFIED BY 'password';
GRANT ALL PRIVILEGES ON urbano_express.* TO 'urbano'@'%';
FLUSH PRIVILEGES;