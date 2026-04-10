CREATE DATABASE IF NOT EXISTS salao_flow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE salao_flow;

CREATE TABLE themes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    key_name VARCHAR(80) NOT NULL UNIQUE,
    palette JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE users (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'manager', 'reception', 'professional') NOT NULL DEFAULT 'admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE clients (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    cpf VARCHAR(20) NOT NULL,
    email VARCHAR(150) NULL,
    customer_credit DECIMAL(10,2) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE professionals (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    document VARCHAR(20) NOT NULL,
    role VARCHAR(80) NOT NULL,
    commission_enabled TINYINT(1) NOT NULL DEFAULT 1,
    commission_service_percent DECIMAL(5,2) DEFAULT 0,
    commission_product_percent DECIMAL(5,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE employees (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    cpf VARCHAR(20) NULL,
    role VARCHAR(80) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE suppliers (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    company_name VARCHAR(160) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    cnpj VARCHAR(20) NOT NULL,
    email VARCHAR(150) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE products (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    sku VARCHAR(80) NOT NULL UNIQUE,
    unit_cost DECIMAL(10,2) NOT NULL,
    sale_price DECIMAL(10,2) NOT NULL,
    stock_quantity INT NOT NULL DEFAULT 0,
    minimum_stock INT NOT NULL DEFAULT 0,
    commission_type ENUM('none', 'fixed', 'percent') NOT NULL DEFAULT 'none',
    commission_value DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE services (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    duration_minutes INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    commission_type ENUM('none', 'fixed', 'percent') NOT NULL DEFAULT 'percent',
    commission_value DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE appointments (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    client_id BIGINT NOT NULL,
    professional_id BIGINT NOT NULL,
    service_id BIGINT NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('scheduled', 'confirmed', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    resource_name VARCHAR(120) NULL,
    notification_channels JSON NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id),
    FOREIGN KEY (professional_id) REFERENCES professionals(id),
    FOREIGN KEY (service_id) REFERENCES services(id)
);

CREATE TABLE cashboxes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    opened_at DATETIME NOT NULL,
    closed_at DATETIME NULL,
    opening_amount DECIMAL(10,2) NOT NULL,
    closing_amount DECIMAL(10,2) NULL,
    status ENUM('open', 'closed') NOT NULL DEFAULT 'open'
);

CREATE TABLE tabs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    client_id BIGINT NOT NULL,
    professional_id BIGINT NULL,
    status ENUM('open', 'closed', 'paid') NOT NULL DEFAULT 'open',
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id),
    FOREIGN KEY (professional_id) REFERENCES professionals(id)
);

CREATE TABLE tab_items (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tab_id BIGINT NOT NULL,
    item_type ENUM('product', 'service') NOT NULL,
    reference_id BIGINT NOT NULL,
    professional_id BIGINT NULL,
    description VARCHAR(160) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (tab_id) REFERENCES tabs(id),
    FOREIGN KEY (professional_id) REFERENCES professionals(id)
);

CREATE TABLE sales (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tab_id BIGINT NOT NULL,
    client_id BIGINT NOT NULL,
    subtotal_amount DECIMAL(10,2) NOT NULL,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    paid_amount DECIMAL(10,2) NOT NULL,
    status ENUM('open', 'paid', 'partially_paid') NOT NULL DEFAULT 'paid',
    paid_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tab_id) REFERENCES tabs(id),
    FOREIGN KEY (client_id) REFERENCES clients(id)
);

CREATE TABLE sale_payments (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    sale_id BIGINT NOT NULL,
    method ENUM('pix', 'credit_card', 'debit_card', 'cash', 'store_credit') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sale_id) REFERENCES sales(id)
);

CREATE TABLE commissions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    sale_id BIGINT NOT NULL,
    professional_id BIGINT NOT NULL,
    tab_item_id BIGINT NOT NULL,
    commission_type ENUM('product', 'service') NOT NULL,
    base_amount DECIMAL(10,2) NOT NULL,
    commission_amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sale_id) REFERENCES sales(id),
    FOREIGN KEY (professional_id) REFERENCES professionals(id),
    FOREIGN KEY (tab_item_id) REFERENCES tab_items(id)
);

CREATE TABLE audit_logs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NULL,
    user_name VARCHAR(150) NULL,
    user_role VARCHAR(80) NULL,
    action VARCHAR(80) NOT NULL,
    resource VARCHAR(80) NOT NULL,
    resource_id BIGINT NULL,
    details JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_resource (resource, resource_id),
    INDEX idx_audit_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE accounts_payable (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    supplier_id BIGINT NULL,
    description VARCHAR(180) NOT NULL,
    due_date DATE NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'paid', 'overdue') NOT NULL DEFAULT 'pending',
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
);

CREATE TABLE accounts_receivable (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    client_id BIGINT NULL,
    description VARCHAR(180) NOT NULL,
    due_date DATE NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'received', 'overdue') NOT NULL DEFAULT 'pending',
    FOREIGN KEY (client_id) REFERENCES clients(id)
);

INSERT INTO themes (name, key_name, palette) VALUES
('Padrao', 'default', JSON_OBJECT('primary', '#7c3aed', 'surface', '#111827')),
('Barbearia Classica', 'classic-barbershop', JSON_OBJECT('primary', '#c89b3c', 'surface', '#1f1a17')),
('Customizado', 'custom', JSON_OBJECT('primary', '#0f766e', 'surface', '#0b1120'));

INSERT INTO users (name, email, password_hash, role) VALUES
('Administrador', 'admin@salaoflow.local', '$2y$10$JA2XBDEWa8Wr1NNBLQ5TJul2ZuiRFRxkET2BjXk1kJjsPFScL3xBe', 'admin'),
('Gerente', 'gerente@salaoflow.local', '$2y$10$JA2XBDEWa8Wr1NNBLQ5TJul2ZuiRFRxkET2BjXk1kJjsPFScL3xBe', 'manager'),
('Recepcao', 'recepcao@salaoflow.local', '$2y$10$JA2XBDEWa8Wr1NNBLQ5TJul2ZuiRFRxkET2BjXk1kJjsPFScL3xBe', 'reception');

INSERT INTO clients (name, phone, cpf, email, customer_credit, notes) VALUES
('Marina Souza', '(11) 99888-7766', '123.456.789-00', 'marina@salao.com', 120.00, 'Cliente VIP'),
('Carlos Silva', '(11) 99777-6655', '987.654.321-00', 'carlos@salao.com', 0, 'Prefere horario da manha');

INSERT INTO professionals (name, phone, document, role, commission_enabled, commission_service_percent, commission_product_percent) VALUES
('Ana Luiza', '(11) 98888-1111', '111.222.333-44', 'Cabeleireira', 1, 45.00, 8.00),
('Rafael Mendes', '(11) 97777-2222', '222.333.444-55', 'Barbeiro', 1, 40.00, 10.00);

INSERT INTO products (name, sku, unit_cost, sale_price, stock_quantity, minimum_stock, commission_type, commission_value) VALUES
('Pomada Modeladora', 'POM-001', 18.50, 39.90, 24, 5, 'percent', 10.00),
('Shampoo Hidratante', 'SHA-001', 22.00, 49.90, 14, 4, 'percent', 8.00);

INSERT INTO services (name, duration_minutes, price, commission_type, commission_value) VALUES
('Corte Masculino', 45, 55.00, 'percent', 40.00),
('Escova Modelada', 50, 85.00, 'percent', 45.00);

INSERT INTO appointments (client_id, professional_id, service_id, starts_at, ends_at, status, resource_name, notification_channels) VALUES
(1, 1, 2, NOW(), DATE_ADD(NOW(), INTERVAL 50 MINUTE), 'confirmed', 'Estacao 1', JSON_ARRAY('email', 'sms')),
(2, 2, 1, DATE_ADD(NOW(), INTERVAL 90 MINUTE), DATE_ADD(NOW(), INTERVAL 135 MINUTE), 'scheduled', 'Cadeira 2', JSON_ARRAY('sms')),
(1, 2, 1, DATE_ADD(NOW(), INTERVAL 180 MINUTE), DATE_ADD(NOW(), INTERVAL 225 MINUTE), 'scheduled', 'Cadeira 1', JSON_ARRAY('email'));

INSERT INTO tabs (client_id, professional_id, status, total_amount) VALUES
(1, 1, 'open', 0.00);
