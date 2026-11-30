-- ED Realty Inc. database (MySQL / MariaDB, XAMPP)
-- The website creates this automatically on first run.
-- You may also import this file in phpMyAdmin. It is safe to import more than once.
CREATE DATABASE IF NOT EXISTS `ed_realty` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ed_realty`;

CREATE TABLE IF NOT EXISTS house_models (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  price DECIMAL(14,2) NOT NULL,
  photo VARCHAR(190) NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS house_model_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  model_id INT UNSIGNED NOT NULL,
  version_label VARCHAR(10) NOT NULL,
  name VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  price DECIMAL(14,2) NOT NULL,
  photo VARCHAR(190) NOT NULL,
  changed_by VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (model_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inquiries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_number VARCHAR(30) NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  age TINYINT UNSIGNED NOT NULL,
  address VARCHAR(300) NOT NULL,
  contact_number VARCHAR(30) NOT NULL,
  email VARCHAR(150) NOT NULL,
  model_id INT UNSIGNED NOT NULL,
  model_name VARCHAR(100) NOT NULL,
  model_price DECIMAL(14,2) NOT NULL,
  preferred_at DATETIME NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inquiries_backup (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inquiry_id INT UNSIGNED NOT NULL,
  ticket_number VARCHAR(30) NOT NULL,
  snapshot TEXT NOT NULL,
  backed_up_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS generated_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  file_type VARCHAR(20) NOT NULL,
  file_name VARCHAR(190) NOT NULL,
  inquiry_id INT UNSIGNED NULL,
  details VARCHAR(500) NOT NULL DEFAULT '',
  file_size INT UNSIGNED NOT NULL,
  created_by VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  role VARCHAR(20) NOT NULL,
  action VARCHAR(50) NOT NULL,
  details TEXT NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (action, ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample house models (edit names, descriptions and prices from the website)
INSERT IGNORE INTO house_models (id, name, description, price, photo) VALUES
(1,'Sampaguita Bungalow','A cozy single-storey home with 2 bedrooms, 1 bathroom, a bright living and dining area and a front garden. Floor area 50 sqm, lot area 80 sqm.',1850000,'sampaguita.jpg'),
(2,'Narra Townhouse','A practical two-storey townhouse with 3 bedrooms, 2 bathrooms and a service area, ideal for growing families. Floor area 66 sqm, lot area 50 sqm.',2350000,'narra.jpg'),
(3,'Acacia Single-Attached','A two-storey single-attached home with 3 bedrooms, 2 bathrooms and a covered carport. Floor area 85 sqm, lot area 100 sqm.',3450000,'acacia.jpg'),
(4,'Molave Single-Detached','A spacious single-detached home with 4 bedrooms, 3 bathrooms, a wide front porch and generous natural light. Floor area 120 sqm, lot area 150 sqm.',5200000,'molave.jpg'),
(5,'Ilang-Ilang Duplex','A two-storey duplex unit with 3 bedrooms, 2 bathrooms and its own entrance and parking space. Floor area 74 sqm, lot area 75 sqm per unit.',2750000,'ilang-ilang.jpg'),
(6,'Mahogany Modern','A contemporary home with 4 bedrooms, 3 bathrooms, large picture windows and an open-plan kitchen. Floor area 140 sqm, lot area 160 sqm.',6500000,'mahogany.jpg'),
(7,'Camia Rowhouse','An affordable starter home with 2 bedrooms, 1 bathroom and an efficient layout that is easy to maintain. Floor area 42 sqm, lot area 36 sqm.',1250000,'camia.jpg'),
(8,'Dama de Noche Grand','Our premium family residence with 5 bedrooms, 4 bathrooms, a family hall, a grand entrance and a two-car garage. Floor area 210 sqm, lot area 250 sqm.',9800000,'dama-de-noche.jpg');

-- Super Admin account (the password is stored as a secure bcrypt hash)
INSERT IGNORE INTO users (id, username, password_hash, role) VALUES
(1,'superadminrealty','$2y$10$o4Zwcn6SWjklJj3z8lr9i./uF4dPXt/cmCptvgeNr8tfl3PFzf6yK','super_admin');
