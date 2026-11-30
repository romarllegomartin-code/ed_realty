-- ED Realty Inc. - version 2 database fix (XAMPP MariaDB)
-- phpMyAdmin: click the "ed_realty" database > Import > choose this file > Import.
-- Adds what is missing. It does not delete or change existing records. Safe to run twice.
USE `ed_realty`;

ALTER TABLE inquiries ADD COLUMN IF NOT EXISTS source VARCHAR(10) NOT NULL DEFAULT 'online';

CREATE TABLE IF NOT EXISTS sales (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  contract_number VARCHAR(30) NULL UNIQUE,
  inquiry_id INT UNSIGNED NOT NULL,
  active_inquiry_id INT UNSIGNED NULL UNIQUE,
  ticket_number VARCHAR(30) NOT NULL,
  buyer_name VARCHAR(120) NOT NULL,
  buyer_age TINYINT UNSIGNED NOT NULL,
  buyer_address VARCHAR(300) NOT NULL,
  buyer_contact VARCHAR(30) NOT NULL,
  buyer_email VARCHAR(150) NOT NULL,
  model_id INT UNSIGNED NOT NULL,
  model_name VARCHAR(100) NOT NULL,
  model_description TEXT NOT NULL,
  property_location VARCHAR(200) NOT NULL DEFAULT '',
  contract_price DECIMAL(14,2) NOT NULL,
  payment_type VARCHAR(15) NOT NULL,
  cash_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  change_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  down_payment DECIMAL(14,2) NOT NULL DEFAULT 0,
  loan_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  eir_annual DECIMAL(7,3) NOT NULL DEFAULT 0,
  term_months SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  monthly_amortization DECIMAL(14,2) NOT NULL DEFAULT 0,
  final_payment DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_interest DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_payable DECIMAL(14,2) NOT NULL DEFAULT 0,
  first_due_date DATE NULL,
  remarks VARCHAR(600) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'active',
  void_reason VARCHAR(300) NOT NULL DEFAULT '',
  voided_at DATETIME NULL,
  created_by VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (inquiry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales_backup (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id INT UNSIGNED NOT NULL,
  event VARCHAR(10) NOT NULL,
  snapshot TEXT NOT NULL,
  backed_up_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
