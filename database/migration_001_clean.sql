-- ============================================================================
-- SAHAL WATER DELIVERY - CLEAN INSTALLATION SCHEMA
-- ============================================================================
-- This migration contains the complete schema required by the current
-- Admin, Customer, Driver, Auth, Finance, Purchase, and Reporting pages.
--
-- Hosting-safe usage:
--   1. Create/select the database from your hosting control panel.
--   2. Import this file into that already-selected empty database.
--
-- This file intentionally does not DROP, CREATE, or USE a database.
-- It creates only application tables that are actively used by the codebase.
-- Generated from the verified live schema on 2026-07-29.
-- ============================================================================

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;

CREATE TABLE `account_transfers` (
  `transfer_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `from_account_id` bigint(20) unsigned NOT NULL,
  `to_account_id` bigint(20) unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`transfer_id`),
  KEY `fk_transfer_from` (`from_account_id`),
  KEY `fk_transfer_to` (`to_account_id`),
  CONSTRAINT `fk_transfer_from` FOREIGN KEY (`from_account_id`) REFERENCES `company_accounts` (`account_id`),
  CONSTRAINT `fk_transfer_to` FOREIGN KEY (`to_account_id`) REFERENCES `company_accounts` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `account_types` (
  `type_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type_name` varchar(100) NOT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`type_id`),
  UNIQUE KEY `type_name` (`type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `audit_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `employee_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `entity_type` varchar(80) NOT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `old_values` longtext DEFAULT NULL,
  `new_values` longtext DEFAULT NULL,
  `ip_address` varchar(64) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `company_accounts` (
  `account_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_name` varchar(150) NOT NULL,
  `account_type` varchar(100) DEFAULT NULL,
  `balance` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`account_id`),
  UNIQUE KEY `uq_company_accounts_name` (`account_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customer_notifications` (
  `notification_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customers` (
  `customer_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `customer_code` varchar(50) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `landmark` varchar(255) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`customer_id`),
  UNIQUE KEY `uq_customers_user_id` (`user_id`),
  UNIQUE KEY `uq_customers_customer_code` (`customer_code`),
  CONSTRAINT `fk_customers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `districts` (
  `district_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `region_id` int(10) unsigned NOT NULL,
  `district_name` varchar(100) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`district_id`),
  UNIQUE KEY `uq_district_region` (`region_id`,`district_name`),
  CONSTRAINT `fk_district_region` FOREIGN KEY (`region_id`) REFERENCES `regions` (`region_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver_details` (
  `driver_detail_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `employee_id` bigint(20) unsigned NOT NULL,
  `license_no` varchar(100) NOT NULL,
  `license_expiry` date DEFAULT NULL,
  `default_vehicle_id` bigint(20) unsigned DEFAULT NULL,
  `driving_status` enum('Available','Assigned','Accepted','On Delivery','Off Duty','Inactive') NOT NULL DEFAULT 'Available',
  `rating` decimal(3,2) DEFAULT 0.00,
  `rating_note` text DEFAULT NULL,
  PRIMARY KEY (`driver_detail_id`),
  UNIQUE KEY `uq_driver_details_employee_id` (`employee_id`),
  UNIQUE KEY `uq_driver_details_license_no` (`license_no`),
  KEY `fk_driver_details_vehicle` (`default_vehicle_id`),
  CONSTRAINT `fk_driver_details_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_driver_details_vehicle` FOREIGN KEY (`default_vehicle_id`) REFERENCES `vehicles` (`vehicle_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver_expenses` (
  `expense_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `employee_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `expense_type` enum('Fuel','Tax','Maintenance','Repair','Other') NOT NULL,
  `amount_requested` decimal(12,2) NOT NULL,
  `approved_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `description` text DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Paid') NOT NULL DEFAULT 'Pending',
  `approved_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  `submitted_date` datetime NOT NULL DEFAULT current_timestamp(),
  `approved_at` datetime DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`expense_id`),
  KEY `fk_driver_expenses_employee` (`employee_id`),
  KEY `fk_driver_expenses_order` (`order_id`),
  KEY `fk_driver_expenses_approved_by` (`approved_by_employee_id`),
  CONSTRAINT `fk_driver_expenses_approved_by` FOREIGN KEY (`approved_by_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_driver_expenses_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_driver_expenses_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver_ratings` (
  `rating_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `driver_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `rating` tinyint(3) unsigned NOT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `comment` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`rating_id`),
  KEY `fk_rating_order` (`order_id`),
  KEY `fk_rating_driver` (`driver_id`),
  KEY `fk_rating_customer` (`customer_id`),
  CONSTRAINT `fk_rating_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rating_driver` FOREIGN KEY (`driver_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rating_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employees` (
  `employee_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `employee_code` varchar(50) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `hire_date` date NOT NULL,
  `salary_type` enum('Monthly','Per Delivery') NOT NULL DEFAULT 'Monthly',
  `basic_salary` decimal(12,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`employee_id`),
  UNIQUE KEY `uq_employees_user_id` (`user_id`),
  UNIQUE KEY `uq_employees_employee_code` (`employee_code`),
  CONSTRAINT `fk_employees_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `global_tank_balance` (
  `balance_id` tinyint(3) unsigned NOT NULL,
  `balance_fuusto` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`balance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_payment_requests` (
  `request_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `requested_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('Pending','Paid','Cancelled') NOT NULL DEFAULT 'Pending',
  `request_note` text DEFAULT NULL,
  `requested_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `resolved_at` datetime DEFAULT NULL,
  `resolved_note` text DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  UNIQUE KEY `uq_order_payment_requests_order` (`order_id`),
  KEY `fk_order_payment_requests_customer` (`customer_id`),
  KEY `fk_order_payment_requests_employee` (`requested_by_employee_id`),
  CONSTRAINT `fk_order_payment_requests_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_order_payment_requests_employee` FOREIGN KEY (`requested_by_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_order_payment_requests_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_status_logs` (
  `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `status` enum('Pending','Reviewed','SourceRecorded','Assigned','Accepted','On Delivery','Completed','Cancelled','Rejected') NOT NULL,
  `updated_by_user_id` bigint(20) unsigned NOT NULL,
  `notes` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `fk_order_status_logs_order` (`order_id`),
  KEY `fk_order_status_logs_user` (`updated_by_user_id`),
  CONSTRAINT `fk_order_status_logs_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_status_logs_user` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `order_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_no` varchar(50) NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `order_type` enum('Well','Baraakad') NOT NULL,
  `requested_quantity_fuusto` int(11) NOT NULL DEFAULT 0,
  `requested_source_name` varchar(150) DEFAULT NULL,
  `requested_source_owner_name` varchar(150) DEFAULT NULL,
  `delivery_address` text NOT NULL,
  `delivery_to` text DEFAULT NULL,
  `from_region_id` int(10) unsigned DEFAULT NULL,
  `from_district_id` int(10) unsigned DEFAULT NULL,
  `to_region_id` int(10) unsigned DEFAULT NULL,
  `to_district_id` int(10) unsigned DEFAULT NULL,
  `landmark` varchar(255) DEFAULT NULL,
  `customer_note` text DEFAULT NULL,
  `selected_water_source_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_driver_employee_id` bigint(20) unsigned DEFAULT NULL,
  `vehicle_id` bigint(20) unsigned DEFAULT NULL,
  `purchase_quantity_fuusto` int(11) NOT NULL DEFAULT 0,
  `purchase_unit_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  `customer_unit_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `fulfill_from_stock_fuusto` int(11) NOT NULL DEFAULT 0,
  `purchase_total_cost` decimal(12,2) GENERATED ALWAYS AS (`purchase_quantity_fuusto` * `purchase_unit_cost`) STORED,
  `water_charge_to_customer` decimal(12,2) NOT NULL DEFAULT 0.00,
  `delivery_charge_to_customer` decimal(12,2) NOT NULL DEFAULT 0.00,
  `customer_total_charge` decimal(12,2) GENERATED ALWAYS AS (`water_charge_to_customer` + `delivery_charge_to_customer`) STORED,
  `driver_fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_due` decimal(12,2) GENERATED ALWAYS AS (`water_charge_to_customer` + `delivery_charge_to_customer` - `paid_amount`) STORED,
  `order_status` enum('Pending','Reviewed','SourceRecorded','Assigned','Accepted','On Delivery','Completed','Cancelled','Rejected') NOT NULL DEFAULT 'Pending',
  `customer_delivery_confirmation` varchar(50) DEFAULT 'Pending',
  `customer_delivery_confirmed_at` datetime DEFAULT NULL,
  `customer_delivery_notes` text DEFAULT NULL,
  `payment_status` enum('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
  `created_by_user_id` bigint(20) unsigned NOT NULL,
  `reviewed_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  `order_date` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `accepted_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `admin_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uq_orders_order_no` (`order_no`),
  KEY `fk_orders_customer` (`customer_id`),
  KEY `fk_orders_selected_source` (`selected_water_source_id`),
  KEY `fk_orders_driver_employee` (`assigned_driver_employee_id`),
  KEY `fk_orders_vehicle` (`vehicle_id`),
  KEY `fk_orders_created_by_user` (`created_by_user_id`),
  KEY `fk_orders_reviewed_by_employee` (`reviewed_by_employee_id`),
  CONSTRAINT `fk_orders_created_by_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_driver_employee` FOREIGN KEY (`assigned_driver_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_reviewed_by_employee` FOREIGN KEY (`reviewed_by_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_selected_source` FOREIGN KEY (`selected_water_source_id`) REFERENCES `water_sources` (`water_source_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`vehicle_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_gateway_transactions` (
  `gateway_txn_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reference_type` enum('CustomerOrder','SupplierPayable') NOT NULL,
  `reference_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `water_source_id` bigint(20) unsigned DEFAULT NULL,
  `provider_name` varchar(100) NOT NULL,
  `phone_number` varchar(30) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `gateway_status` enum('Pending','PendingConfirmation','Success','Failed','Cancelled','Timeout') NOT NULL DEFAULT 'Pending',
  `provider_transaction_id` varchar(150) DEFAULT NULL,
  `provider_reference` varchar(150) DEFAULT NULL,
  `provider_message` text DEFAULT NULL,
  `request_payload` longtext DEFAULT NULL,
  `response_payload` longtext DEFAULT NULL,
  `final_payment_id` bigint(20) unsigned DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `confirmed_at` datetime DEFAULT NULL,
  `callback_received_at` datetime DEFAULT NULL,
  `recorded_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`gateway_txn_id`),
  KEY `fk_payment_gateway_txn_customer` (`customer_id`),
  KEY `fk_payment_gateway_txn_water_source` (`water_source_id`),
  KEY `fk_payment_gateway_txn_final_payment` (`final_payment_id`),
  KEY `fk_payment_gateway_txn_recorded_by` (`recorded_by_employee_id`),
  CONSTRAINT `fk_payment_gateway_txn_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_gateway_txn_final_payment` FOREIGN KEY (`final_payment_id`) REFERENCES `payments` (`payment_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_gateway_txn_recorded_by` FOREIGN KEY (`recorded_by_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_gateway_txn_water_source` FOREIGN KEY (`water_source_id`) REFERENCES `water_sources` (`water_source_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_methods` (
  `payment_method_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `method_name` varchar(100) NOT NULL,
  `default_account_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`payment_method_id`),
  UNIQUE KEY `uq_payment_methods_name` (`method_name`),
  KEY `fk_payment_methods_default_account` (`default_account_id`),
  CONSTRAINT `fk_payment_methods_default_account` FOREIGN KEY (`default_account_id`) REFERENCES `company_accounts` (`account_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payment_reversals` (
  `reversal_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `original_payment_id` bigint(20) unsigned NOT NULL,
  `reversal_payment_id` bigint(20) unsigned NOT NULL,
  `reason` text DEFAULT NULL,
  `reversed_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  `reversed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reversal_id`),
  UNIQUE KEY `uq_payment_reversal_original` (`original_payment_id`),
  KEY `idx_payment_reversal_reversal` (`reversal_payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `payment_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `water_source_id` bigint(20) unsigned DEFAULT NULL,
  `employee_id` bigint(20) unsigned DEFAULT NULL,
  `direction` enum('IN','OUT') NOT NULL,
  `payment_method_id` bigint(20) unsigned NOT NULL,
  `company_account_id` bigint(20) unsigned DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payment_channel_reference` varchar(150) DEFAULT NULL,
  `payment_date` datetime NOT NULL DEFAULT current_timestamp(),
  `recorded_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `reversed_at` datetime DEFAULT NULL,
  `reversed_by_payment_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`payment_id`),
  KEY `fk_payments_customer` (`customer_id`),
  KEY `fk_payments_water_source` (`water_source_id`),
  KEY `fk_payments_employee` (`employee_id`),
  KEY `fk_payments_method` (`payment_method_id`),
  KEY `fk_payments_account` (`company_account_id`),
  KEY `fk_payments_recorded_by_employee` (`recorded_by_employee_id`),
  CONSTRAINT `fk_payments_account` FOREIGN KEY (`company_account_id`) REFERENCES `company_accounts` (`account_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`employee_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_method` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`payment_method_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_recorded_by_employee` FOREIGN KEY (`recorded_by_employee_id`) REFERENCES `employees` (`employee_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_water_source` FOREIGN KEY (`water_source_id`) REFERENCES `water_sources` (`water_source_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `regions` (
  `region_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `region_name` varchar(100) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`region_id`),
  UNIQUE KEY `region_name` (`region_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `role_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_name` varchar(50) NOT NULL,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `uq_roles_role_name` (`role_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supplier_payables` (
  `supplier_payable_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` bigint(20) unsigned NOT NULL,
  `water_source_id` bigint(20) unsigned NOT NULL,
  `original_amount` decimal(12,2) NOT NULL,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `remaining_amount` decimal(12,2) GENERATED ALWAYS AS (`original_amount` - `paid_amount`) STORED,
  `payable_status` enum('Active','Cleared') NOT NULL DEFAULT 'Active',
  `created_date` datetime NOT NULL DEFAULT current_timestamp(),
  `cleared_date` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`supplier_payable_id`),
  UNIQUE KEY `uq_supplier_payables_purchase_id` (`purchase_id`),
  KEY `fk_supplier_payables_source` (`water_source_id`),
  CONSTRAINT `fk_supplier_payables_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `water_purchases` (`purchase_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_supplier_payables_source` FOREIGN KEY (`water_source_id`) REFERENCES `water_sources` (`water_source_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(120) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tanker_types` (
  `tanker_type_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tanker_name` varchar(100) NOT NULL,
  `capacity_fuusto` int(11) NOT NULL,
  `default_driver_fee` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`tanker_type_id`),
  UNIQUE KEY `uq_tanker_types_name` (`tanker_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `user_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role_id` int(10) unsigned NOT NULL,
  `status` enum('Active','Inactive','Suspended') NOT NULL DEFAULT 'Active',
  `email_verified_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_phone` (`phone`),
  KEY `idx_users_role_id` (`role_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicles` (
  `vehicle_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plate_no` varchar(50) NOT NULL,
  `tanker_type_id` bigint(20) unsigned NOT NULL,
  `model` varchar(100) DEFAULT NULL,
  `status` enum('Active','Inactive','Maintenance') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`vehicle_id`),
  UNIQUE KEY `uq_vehicles_plate_no` (`plate_no`),
  KEY `idx_vehicles_tanker_type_id` (`tanker_type_id`),
  CONSTRAINT `fk_vehicles_tanker_type` FOREIGN KEY (`tanker_type_id`) REFERENCES `tanker_types` (`tanker_type_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `water_purchases` (
  `purchase_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_no` varchar(50) NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `water_source_id` bigint(20) unsigned NOT NULL,
  `quantity_fuusto` int(11) NOT NULL DEFAULT 0,
  `unit_cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_cost` decimal(12,2) GENERATED ALWAYS AS (`quantity_fuusto` * `unit_cost`) STORED,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_due` decimal(12,2) GENERATED ALWAYS AS (`quantity_fuusto` * `unit_cost` - `paid_amount`) STORED,
  `payment_status` enum('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
  `created_by_employee_id` bigint(20) unsigned NOT NULL,
  `purchase_date` datetime NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL,
  `adds_to_inventory` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`purchase_id`),
  UNIQUE KEY `uq_water_purchases_purchase_no` (`purchase_no`),
  UNIQUE KEY `uq_water_purchases_order_id` (`order_id`),
  KEY `fk_water_purchases_source` (`water_source_id`),
  KEY `fk_water_purchases_created_by` (`created_by_employee_id`),
  CONSTRAINT `fk_water_purchases_created_by` FOREIGN KEY (`created_by_employee_id`) REFERENCES `employees` (`employee_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_water_purchases_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_water_purchases_source` FOREIGN KEY (`water_source_id`) REFERENCES `water_sources` (`water_source_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `water_source_stock` (
  `water_source_id` bigint(20) unsigned NOT NULL,
  `stock_fuusto` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`water_source_id`),
  CONSTRAINT `fk_water_source_stock_source` FOREIGN KEY (`water_source_id`) REFERENCES `water_sources` (`water_source_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `water_sources` (
  `water_source_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `source_type` enum('Well','Baraakad') NOT NULL,
  `source_name` varchar(150) NOT NULL,
  `owner_name` varchar(150) DEFAULT NULL,
  `location` varchar(200) DEFAULT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`water_source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

-- ============================================================================
-- ESSENTIAL MASTER DATA
-- ============================================================================

INSERT INTO `roles` (`role_id`, `role_name`) VALUES
  (1, 'Admin'),
  (2, 'Cashier'),
  (3, 'Driver'),
  (4, 'Customer');

-- Temporary administrator login:
--   Email:    admin@biyo.local
--   Password: ChangeMe@2026!
-- Change this password immediately after the first login.
INSERT INTO `users`
  (`user_id`, `username`, `email`, `phone`, `password_hash`, `role_id`, `status`, `email_verified_at`)
VALUES
  (1, 'admin', 'admin@biyo.local', '0610000000',
   '$2y$10$hqj/XBqsT2etmn3zCI0Ypeo5bf93a74oN8ZJc56glk0WdnyEPHuri',
   1, 'Active', CURRENT_TIMESTAMP);

INSERT INTO `employees`
  (`employee_id`, `user_id`, `employee_code`, `full_name`, `hire_date`,
   `salary_type`, `basic_salary`, `notes`, `status`)
VALUES
  (1, 1, 'ADM-001', 'System Admin', CURRENT_DATE, 'Monthly', 0.00,
   'Initial administrator account', 'Active');

INSERT INTO `tanker_types`
  (`tanker_type_id`, `tanker_name`, `capacity_fuusto`, `default_driver_fee`, `status`)
VALUES
  (1, '30 Fuusto', 30, 15.00, 'Active'),
  (2, '50 Fuusto', 50, 20.00, 'Active'),
  (3, '100 Fuusto', 100, 35.00, 'Active');

INSERT INTO `account_types` (`type_id`, `type_name`, `status`) VALUES
  (1, 'Cash', 'Active'),
  (2, 'EVC-Plus', 'Active');

INSERT INTO `company_accounts`
  (`account_id`, `account_name`, `account_type`, `balance`, `status`)
VALUES
  (1, 'Main Cash Box', 'Cash', 00.00, 'Active'),
  (2, 'EVC-Plus', 'EVC-Plus', 500.00, 'Active');

INSERT INTO `payment_methods`
  (`payment_method_id`, `method_name`, `default_account_id`, `status`)
VALUES
  (1, 'Cash', 1, 'Active'),
  (2, 'EVC-Plus', 2, 'Active');

INSERT INTO `regions` (`region_id`, `region_name`) VALUES
  (1, 'Banaadir'),
  (2, 'Hiiran'),
  (3, 'Mudug');

INSERT INTO `districts` (`district_id`, `region_id`, `district_name`) VALUES
  (1, 1, 'Wabari'),
  (2, 1, 'Karaan'),
  (3, 2, 'Jalalaqsi'),
  (4, 3, 'Gaalkacyo'),
  (5, 3, 'Wisil');

INSERT INTO `water_sources`
  (`water_source_id`, `source_type`, `source_name`, `owner_name`,
   `location`, `contact_phone`, `status`)
VALUES
  (1, 'Well', 'Ceelka Wardhiigley', NULL, 'Wardhiigley', NULL, 'Active'),
  (2, 'Well', 'Ceelka Hodan', NULL, 'Hodan District', '0610000001', 'Active'),
  (3, 'Baraakad', 'Baraakada Dharkenley', 'Demo Owner',
   'Dharkenley', '0610000002', 'Active');

INSERT INTO `water_source_stock` (`water_source_id`, `stock_fuusto`) VALUES
  (1, 0),
  (2, 0),
  (3, 0);

INSERT INTO `global_tank_balance` (`balance_id`, `balance_fuusto`) VALUES
  (1, 0);

INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
  ('company_name', 'Sahal Water Delivery'),
  ('support_email', 'info@sahalwater.com'),
  ('support_phone', ''),
  ('company_address', ''),
  ('low_tank_threshold', '500'),
  ('critical_tank_threshold', '100'),
  ('default_delivery_fee', '0.00'),
  ('default_payment_method_id', '1'),
  ('receipt_footer_text', 'Thank you for choosing Sahal Water Delivery.');

/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
