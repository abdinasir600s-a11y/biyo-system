SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP DATABASE IF EXISTS biyo_tanker_system;
CREATE DATABASE biyo_tanker_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE biyo_tanker_system;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
  role_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_name VARCHAR(50) NOT NULL,
  PRIMARY KEY (role_id),
  UNIQUE KEY uq_roles_role_name (role_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (role_name) VALUES ('Admin'), ('Cashier'), ('Driver'), ('Customer');

CREATE TABLE users (
  user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role_id INT UNSIGNED NOT NULL,
  status ENUM('Active','Inactive','Suspended') NOT NULL DEFAULT 'Active',
  email_verified_at DATETIME DEFAULT NULL,
  last_login_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_phone (phone),
  KEY idx_users_role_id (role_id),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (username, email, phone, password_hash, role_id, status)
VALUES ('admin', 'admin@biyo.local', '0610000000', '$2y$10$FlkIMa2EKqGd4WQpFl7X1.xzcc/7wgdRZSbz1kQdXh.pXRMFUvmgq', 1, 'Active');

CREATE TABLE employees (
  employee_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  employee_code VARCHAR(50) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  hire_date DATE NOT NULL,
  salary_type ENUM('Monthly','Per Delivery') NOT NULL DEFAULT 'Monthly',
  basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  notes TEXT DEFAULT NULL,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (employee_id),
  UNIQUE KEY uq_employees_user_id (user_id),
  UNIQUE KEY uq_employees_employee_code (employee_code),
  CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO employees (user_id, employee_code, full_name, hire_date, salary_type, basic_salary, notes, status)
VALUES ((SELECT user_id FROM users WHERE email='admin@biyo.local' LIMIT 1), 'ADM-001', 'System Admin', CURDATE(), 'Monthly', 0.00, 'Initial admin employee seed', 'Active');

CREATE TABLE tanker_types (
  tanker_type_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tanker_name VARCHAR(100) NOT NULL,
  capacity_fuusto INT NOT NULL,
  default_driver_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (tanker_type_id),
  UNIQUE KEY uq_tanker_types_name (tanker_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tanker_types (tanker_name, capacity_fuusto, default_driver_fee) VALUES
('30 Fuusto', 30, 15.00), ('50 Fuusto', 50, 20.00), ('100 Fuusto', 100, 35.00);

CREATE TABLE vehicles (
  vehicle_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plate_no VARCHAR(50) NOT NULL,
  tanker_type_id BIGINT UNSIGNED NOT NULL,
  model VARCHAR(100) DEFAULT NULL,
  status ENUM('Active','Inactive','Maintenance') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (vehicle_id),
  UNIQUE KEY uq_vehicles_plate_no (plate_no),
  KEY idx_vehicles_tanker_type_id (tanker_type_id),
  CONSTRAINT fk_vehicles_tanker_type FOREIGN KEY (tanker_type_id) REFERENCES tanker_types(tanker_type_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE driver_details (
  driver_detail_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id BIGINT UNSIGNED NOT NULL,
  license_no VARCHAR(100) NOT NULL,
  license_expiry DATE DEFAULT NULL,
  default_vehicle_id BIGINT UNSIGNED DEFAULT NULL,
  driving_status ENUM('Available','Assigned','Accepted','On Delivery','Off Duty','Inactive') NOT NULL DEFAULT 'Available',
  PRIMARY KEY (driver_detail_id),
  UNIQUE KEY uq_driver_details_employee_id (employee_id),
  UNIQUE KEY uq_driver_details_license_no (license_no),
  CONSTRAINT fk_driver_details_employee FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_driver_details_vehicle FOREIGN KEY (default_vehicle_id) REFERENCES vehicles(vehicle_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  customer_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  customer_code VARCHAR(50) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  address VARCHAR(255) DEFAULT NULL,
  landmark VARCHAR(255) DEFAULT NULL,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (customer_id),
  UNIQUE KEY uq_customers_user_id (user_id),
  UNIQUE KEY uq_customers_customer_code (customer_code),
  CONSTRAINT fk_customers_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE account_types (
  type_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  type_name VARCHAR(100) NOT NULL,
  status ENUM('Active','Inactive') DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (type_id),
  UNIQUE KEY uq_account_types_name (type_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO account_types (type_name) VALUES ('Cash'), ('Mobile Money'), ('Bank');

CREATE TABLE company_accounts (
  account_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_name VARCHAR(150) NOT NULL,
  account_type VARCHAR(100) NOT NULL,
  balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (account_id),
  UNIQUE KEY uq_company_accounts_name (account_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO company_accounts (account_name, account_type, balance) VALUES
('Main Cash Box', 'Cash', 0.00), ('Hormuud EVC', 'Mobile Money', 0.00), ('Salaam Bank', 'Bank', 0.00);

CREATE TABLE account_transfers (
  transfer_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_account_id BIGINT UNSIGNED NOT NULL,
  to_account_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  notes TEXT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (transfer_id),
  CONSTRAINT fk_transfer_from FOREIGN KEY (from_account_id) REFERENCES company_accounts(account_id) ON UPDATE CASCADE,
  CONSTRAINT fk_transfer_to FOREIGN KEY (to_account_id) REFERENCES company_accounts(account_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_methods (
  payment_method_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_name VARCHAR(100) NOT NULL,
  default_account_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (payment_method_id),
  UNIQUE KEY uq_payment_methods_name (method_name),
  CONSTRAINT fk_payment_methods_default_account FOREIGN KEY (default_account_id) REFERENCES company_accounts(account_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO payment_methods (method_name, default_account_id) VALUES ('Cash', 1), ('EVC Plus', 2), ('Salaam Bank', 3);

CREATE TABLE water_sources (
  water_source_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_type ENUM('Well','Baraakad') NOT NULL,
  source_name VARCHAR(150) NOT NULL,
  owner_name VARCHAR(150) DEFAULT NULL,
  location VARCHAR(200) DEFAULT NULL,
  contact_phone VARCHAR(30) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (water_source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO water_sources (source_type, source_name, owner_name, location, contact_phone) VALUES
('Well', 'Ceelka Wardhiigley', NULL, 'Wardhiigley', NULL),
('Well', 'Ceelka Hodan', NULL, 'Hodan District', '0617654321'),
('Baraakad', 'Baraakada Dharkenley', 'Mulkiile Demo', 'Dharkenley', '0615551234');

CREATE TABLE orders (
  order_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_no VARCHAR(50) NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  order_type ENUM('Well','Baraakad') NOT NULL,
  requested_quantity_fuusto INT NOT NULL DEFAULT 0,
  requested_source_name VARCHAR(150) DEFAULT NULL,
  requested_source_owner_name VARCHAR(150) DEFAULT NULL,
  delivery_address TEXT NOT NULL,
  landmark VARCHAR(255) DEFAULT NULL,
  customer_note TEXT DEFAULT NULL,
  selected_water_source_id BIGINT UNSIGNED DEFAULT NULL,
  assigned_driver_employee_id BIGINT UNSIGNED DEFAULT NULL,
  vehicle_id BIGINT UNSIGNED DEFAULT NULL,
  purchase_quantity_fuusto INT NOT NULL DEFAULT 0,
  purchase_unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  purchase_total_cost DECIMAL(12,2) GENERATED ALWAYS AS (purchase_quantity_fuusto * purchase_unit_cost) STORED,
  water_charge_to_customer DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  delivery_charge_to_customer DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  customer_total_charge DECIMAL(12,2) GENERATED ALWAYS AS (water_charge_to_customer + delivery_charge_to_customer) STORED,
  driver_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  balance_due DECIMAL(12,2) GENERATED ALWAYS AS ((water_charge_to_customer + delivery_charge_to_customer) - paid_amount) STORED,
  order_status ENUM('Pending','Reviewed','SourceRecorded','Assigned','Accepted','Completed','Cancelled','Rejected') NOT NULL DEFAULT 'Pending',
  payment_status ENUM('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
  created_by_user_id BIGINT UNSIGNED NOT NULL,
  reviewed_by_employee_id BIGINT UNSIGNED DEFAULT NULL,
  order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME DEFAULT NULL,
  assigned_at DATETIME DEFAULT NULL,
  accepted_at DATETIME DEFAULT NULL,
  completed_at DATETIME DEFAULT NULL,
  cancelled_at DATETIME DEFAULT NULL,
  admin_note TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id),
  UNIQUE KEY uq_orders_order_no (order_no),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON UPDATE CASCADE,
  CONSTRAINT fk_orders_selected_source FOREIGN KEY (selected_water_source_id) REFERENCES water_sources(water_source_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_orders_driver_employee FOREIGN KEY (assigned_driver_employee_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_orders_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_orders_created_by_user FOREIGN KEY (created_by_user_id) REFERENCES users(user_id) ON UPDATE CASCADE,
  CONSTRAINT fk_orders_reviewed_by_employee FOREIGN KEY (reviewed_by_employee_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_logs (
  log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  status ENUM('Pending','Reviewed','SourceRecorded','Assigned','Accepted','Completed','Cancelled','Rejected') NOT NULL,
  updated_by_user_id BIGINT UNSIGNED NOT NULL,
  notes TEXT DEFAULT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  CONSTRAINT fk_order_status_logs_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_order_status_logs_user FOREIGN KEY (updated_by_user_id) REFERENCES users(user_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE water_purchases (
  purchase_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_no VARCHAR(50) NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  water_source_id BIGINT UNSIGNED NOT NULL,
  quantity_fuusto INT NOT NULL DEFAULT 0,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_cost DECIMAL(12,2) GENERATED ALWAYS AS (quantity_fuusto * unit_cost) STORED,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  balance_due DECIMAL(12,2) GENERATED ALWAYS AS ((quantity_fuusto * unit_cost) - paid_amount) STORED,
  payment_status ENUM('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
  created_by_employee_id BIGINT UNSIGNED NOT NULL,
  purchase_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  notes TEXT DEFAULT NULL,
  PRIMARY KEY (purchase_id),
  UNIQUE KEY uq_water_purchases_purchase_no (purchase_no),
  UNIQUE KEY uq_water_purchases_order_id (order_id),
  CONSTRAINT fk_water_purchases_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_water_purchases_source FOREIGN KEY (water_source_id) REFERENCES water_sources(water_source_id) ON UPDATE CASCADE,
  CONSTRAINT fk_water_purchases_created_by FOREIGN KEY (created_by_employee_id) REFERENCES employees(employee_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_payables (
  supplier_payable_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_id BIGINT UNSIGNED NOT NULL,
  water_source_id BIGINT UNSIGNED NOT NULL,
  original_amount DECIMAL(12,2) NOT NULL,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  remaining_amount DECIMAL(12,2) GENERATED ALWAYS AS (original_amount - paid_amount) STORED,
  payable_status ENUM('Active','Cleared') NOT NULL DEFAULT 'Active',
  created_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cleared_date DATETIME DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  PRIMARY KEY (supplier_payable_id),
  UNIQUE KEY uq_supplier_payables_purchase_id (purchase_id),
  CONSTRAINT fk_supplier_payables_purchase FOREIGN KEY (purchase_id) REFERENCES water_purchases(purchase_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_supplier_payables_source FOREIGN KEY (water_source_id) REFERENCES water_sources(water_source_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE driver_expenses (
  expense_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED DEFAULT NULL,
  expense_type ENUM('Fuel','Tax','Maintenance','Repair','Other') NOT NULL,
  amount_requested DECIMAL(12,2) NOT NULL,
  approved_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  description TEXT DEFAULT NULL,
  status ENUM('Pending','Approved','Rejected','Paid') NOT NULL DEFAULT 'Pending',
  approved_by_employee_id BIGINT UNSIGNED DEFAULT NULL,
  submitted_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_at DATETIME DEFAULT NULL,
  paid_at DATETIME DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  PRIMARY KEY (expense_id),
  CONSTRAINT fk_driver_expenses_employee FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON UPDATE CASCADE,
  CONSTRAINT fk_driver_expenses_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_driver_expenses_approved_by FOREIGN KEY (approved_by_employee_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  payment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_type ENUM('CustomerOrder','SupplierPayable','EmployeeSalary','DriverExpense') NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED DEFAULT NULL,
  water_source_id BIGINT UNSIGNED DEFAULT NULL,
  employee_id BIGINT UNSIGNED DEFAULT NULL,
  direction ENUM('IN','OUT') NOT NULL,
  payment_method_id BIGINT UNSIGNED NOT NULL,
  company_account_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_channel_reference VARCHAR(150) DEFAULT NULL,
  payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  recorded_by_employee_id BIGINT UNSIGNED DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  PRIMARY KEY (payment_id),
  CONSTRAINT fk_payments_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payments_water_source FOREIGN KEY (water_source_id) REFERENCES water_sources(water_source_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payments_employee FOREIGN KEY (employee_id) REFERENCES employees(employee_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(payment_method_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payments_account FOREIGN KEY (company_account_id) REFERENCES company_accounts(account_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payments_recorded_by_employee FOREIGN KEY (recorded_by_employee_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_gateway_transactions (
  gateway_txn_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_type ENUM('CustomerOrder','SupplierPayable') NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED DEFAULT NULL,
  water_source_id BIGINT UNSIGNED DEFAULT NULL,
  provider_name VARCHAR(100) NOT NULL,
  phone_number VARCHAR(30) DEFAULT NULL,
  amount DECIMAL(12,2) NOT NULL,
  gateway_status ENUM('Pending','PendingConfirmation','Success','Failed','Cancelled','Timeout') NOT NULL DEFAULT 'Pending',
  provider_transaction_id VARCHAR(150) DEFAULT NULL,
  provider_reference VARCHAR(150) DEFAULT NULL,
  provider_message TEXT DEFAULT NULL,
  request_payload LONGTEXT DEFAULT NULL,
  response_payload LONGTEXT DEFAULT NULL,
  final_payment_id BIGINT UNSIGNED DEFAULT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME DEFAULT NULL,
  callback_received_at DATETIME DEFAULT NULL,
  recorded_by_employee_id BIGINT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (gateway_txn_id),
  CONSTRAINT fk_payment_gateway_txn_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payment_gateway_txn_water_source FOREIGN KEY (water_source_id) REFERENCES water_sources(water_source_id) ON UPDATE CASCADE,
  CONSTRAINT fk_payment_gateway_txn_final_payment FOREIGN KEY (final_payment_id) REFERENCES payments(payment_id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_payment_gateway_txn_recorded_by FOREIGN KEY (recorded_by_employee_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE otp_codes (
  otp_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(10) NOT NULL,
  expires_at DATETIME NOT NULL,
  used TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (otp_id),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE verification_tokens (
  token_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (token_id),
  UNIQUE KEY uq_verification_tokens_token (token),
  CONSTRAINT fk_verification_tokens_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_reset_tokens (
  reset_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(150) NOT NULL,
  reset_token VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reset_id),
  UNIQUE KEY uq_password_reset_tokens_token (reset_token),
  CONSTRAINT fk_password_reset_tokens_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inventory: stock per well + order fulfillment from stock
CREATE TABLE IF NOT EXISTS water_source_stock (
  water_source_id BIGINT UNSIGNED NOT NULL,
  stock_fuusto INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (water_source_id),
  CONSTRAINT fk_water_source_stock_source FOREIGN KEY (water_source_id) REFERENCES water_sources (water_source_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO water_source_stock (water_source_id, stock_fuusto)
SELECT ws.water_source_id, 0
FROM water_sources ws
LEFT JOIN water_source_stock x ON x.water_source_id = ws.water_source_id
WHERE x.water_source_id IS NULL;

ALTER TABLE orders
  ADD COLUMN fulfill_from_stock_fuusto INT NOT NULL DEFAULT 0 AFTER purchase_unit_cost;

ALTER TABLE water_purchases
  ADD COLUMN adds_to_inventory TINYINT(1) NOT NULL DEFAULT 0 AFTER notes;

-- Make water_purchases.order_id optional for standalone purchases.
ALTER TABLE water_purchases
  MODIFY COLUMN order_id BIGINT UNSIGNED NULL;

-- Global tank balance (single pool inventory)
CREATE TABLE IF NOT EXISTS global_tank_balance (
  balance_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  balance_fuusto INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO global_tank_balance (balance_id, balance_fuusto)
SELECT 1, COALESCE(SUM(stock_fuusto), 0)
FROM water_source_stock
WHERE NOT EXISTS (
  SELECT 1 FROM global_tank_balance WHERE balance_id = 1
);

-- Customer payment requests triggered by admin
CREATE TABLE IF NOT EXISTS order_payment_requests (
  request_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  requested_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('Pending','Paid','Cancelled') NOT NULL DEFAULT 'Pending',
  request_note TEXT DEFAULT NULL,
  requested_by_employee_id BIGINT UNSIGNED DEFAULT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME DEFAULT NULL,
  resolved_note TEXT DEFAULT NULL,
  PRIMARY KEY (request_id),
  UNIQUE KEY uq_order_payment_requests_order (order_id),
  CONSTRAINT fk_order_payment_requests_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_order_payment_requests_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON UPDATE CASCADE,
  CONSTRAINT fk_order_payment_requests_employee FOREIGN KEY (requested_by_employee_id) REFERENCES employees(employee_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migration 002 merged: Add delivery_to column to orders table
ALTER TABLE orders
  ADD COLUMN delivery_to TEXT NULL AFTER delivery_address;

-- Migration 003 merged: Add rating column to driver_details table
ALTER TABLE driver_details
  ADD COLUMN rating DECIMAL(3,2) DEFAULT 0.00;

-- Driver-to-vehicle default link is no longer used in order assignment flow.
-- Orders now store the selected vehicle and driver directly per order.
UPDATE driver_details
SET default_vehicle_id = NULL;
