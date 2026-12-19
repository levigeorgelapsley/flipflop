-- Paws, Beaks & Hooves Veterinary Clinic
-- Based on the data dictionary in our manuscript (Tables 33-53).
-- login_attempts at the end is the only table not in the dictionary.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Table 33
CREATE TABLE users (
  user_id        BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(50)  NOT NULL,
  password       VARCHAR(255) NULL COMMENT 'password_hash(); NULL for an owner added by staff who has not registered online',
  first_name     VARCHAR(50)  NOT NULL,
  last_name      VARCHAR(50)  NOT NULL,
  email          VARCHAR(100) NOT NULL,
  role           ENUM('veterinarian','staff','owner') NOT NULL,
  contact_number VARCHAR(20)  NULL,
  address        TEXT NULL,
  city           VARCHAR(50)  NULL,
  province       VARCHAR(50)  NULL,
  photo          VARCHAR(255) NULL,
  notes          TEXT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  status         ENUM('active','inactive','pending') NOT NULL DEFAULT 'active',
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username),
  KEY ix_users_role (role, status),
  KEY ix_users_name (last_name, first_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 34
CREATE TABLE pet_types (
  pet_type_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  type_name   VARCHAR(50) NOT NULL,
  description TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (pet_type_id),
  UNIQUE KEY uq_pet_types_name (type_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 35
CREATE TABLE breeds (
  breed_id    BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_type_id BIGINT(20) UNSIGNED NOT NULL,
  breed_name  VARCHAR(50) NOT NULL,
  description TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (breed_id),
  UNIQUE KEY uq_breeds_type_name (pet_type_id, breed_name),
  CONSTRAINT fk_breeds_type FOREIGN KEY (pet_type_id) REFERENCES pet_types (pet_type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 36
CREATE TABLE pets (
  pet_id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id            BIGINT(20) UNSIGNED NOT NULL,
  pet_type_id         BIGINT(20) UNSIGNED NOT NULL,
  breed_id            BIGINT(20) UNSIGNED NULL,
  pet_name            VARCHAR(50) NOT NULL,
  gender              ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
  birth_date          DATE NULL,
  weight              DECIMAL(5,2) NULL,
  verified_by         BIGINT(20) UNSIGNED NULL,
  color               VARCHAR(30) NULL,
  photo               VARCHAR(255) NULL,
  medical_history     TEXT NULL,
  notes               TEXT NULL,
  verification_status ENUM('unverified','verified') NOT NULL DEFAULT 'verified',
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (pet_id),
  KEY ix_pets_owner (owner_id),
  KEY ix_pets_name (pet_name),
  KEY ix_pets_verification (verification_status),
  CONSTRAINT fk_pets_owner FOREIGN KEY (owner_id) REFERENCES users (user_id),
  CONSTRAINT fk_pets_type FOREIGN KEY (pet_type_id) REFERENCES pet_types (pet_type_id),
  CONSTRAINT fk_pets_breed FOREIGN KEY (breed_id) REFERENCES breeds (breed_id),
  CONSTRAINT fk_pets_verified_by FOREIGN KEY (verified_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 37
CREATE TABLE medical_records (
  record_id       BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id          BIGINT(20) UNSIGNED NOT NULL,
  veterinarian_id BIGINT(20) UNSIGNED NOT NULL,
  visit_date      DATE NOT NULL,
  record_type     ENUM('checkup','vaccination','treatment','surgery') NOT NULL,
  weight_kg       DECIMAL(6,2) NULL COMMENT 'weighed at this visit',
  temperature_c   DECIMAL(4,1) NULL COMMENT 'body temperature at this visit, °C',
  symptoms        TEXT NULL,
  diagnosis       TEXT NULL,
  treatment       TEXT NULL,
  notes           TEXT NULL,
  status          ENUM('active','completed','follow-up') NOT NULL DEFAULT 'active',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (record_id),
  KEY ix_mr_pet (pet_id, visit_date),
  KEY ix_mr_date (visit_date),
  CONSTRAINT fk_mr_pet FOREIGN KEY (pet_id) REFERENCES pets (pet_id),
  CONSTRAINT fk_mr_vet FOREIGN KEY (veterinarian_id) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 38
CREATE TABLE prescriptions (
  prescription_id      BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  record_id            BIGINT(20) UNSIGNED NOT NULL,
  prescription_details TEXT NOT NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (prescription_id),
  CONSTRAINT fk_rx_record FOREIGN KEY (record_id) REFERENCES medical_records (record_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 39
CREATE TABLE service_categories (
  category_id   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  category_name VARCHAR(100) NOT NULL,
  description   TEXT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_service_categories_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 40
CREATE TABLE services (
  service_id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id          BIGINT(20) UNSIGNED NOT NULL,
  service_name         VARCHAR(100) NOT NULL,
  description          TEXT NULL,
  price                DECIMAL(10,2) NOT NULL,
  duration             INT(11) NOT NULL COMMENT 'minutes',
  special_instructions TEXT NULL,
  status               ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (service_id),
  UNIQUE KEY uq_services_name (service_name),
  CONSTRAINT fk_services_category FOREIGN KEY (category_id) REFERENCES service_categories (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 42
CREATE TABLE medication_categories (
  med_category_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  category_name   VARCHAR(100) NOT NULL,
  description     TEXT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (med_category_id),
  UNIQUE KEY uq_med_categories_name (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 43 (medications, equipment and pet food)
CREATE TABLE medications (
  medication_id   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  med_category_id BIGINT(20) UNSIGNED NOT NULL,
  medication_name VARCHAR(100) NOT NULL,
  description     TEXT NULL,
  unit_price      DECIMAL(10,2) NOT NULL COMMENT 'selling price',
  unit_of_measure VARCHAR(20) NOT NULL,
  status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (medication_id),
  UNIQUE KEY uq_medications_name (medication_name),
  CONSTRAINT fk_medications_category FOREIGN KEY (med_category_id) REFERENCES medication_categories (med_category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 41
CREATE TABLE service_items (
  service_item_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  service_id      BIGINT(20) UNSIGNED NOT NULL,
  medication_id   BIGINT(20) UNSIGNED NOT NULL,
  quantity        INT(11) NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (service_item_id),
  UNIQUE KEY uq_service_items (service_id, medication_id),
  CONSTRAINT fk_si_service FOREIGN KEY (service_id) REFERENCES services (service_id) ON DELETE CASCADE,
  CONSTRAINT fk_si_medication FOREIGN KEY (medication_id) REFERENCES medications (medication_id),
  CONSTRAINT ck_si_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 44
CREATE TABLE appointment_status (
  status_id   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  status_name VARCHAR(50) NOT NULL,
  description TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (status_id),
  UNIQUE KEY uq_appointment_status_name (status_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 45
CREATE TABLE appointments (
  appointment_id   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id           BIGINT(20) UNSIGNED NOT NULL,
  owner_id         BIGINT(20) UNSIGNED NOT NULL,
  veterinarian_id  BIGINT(20) UNSIGNED NULL COMMENT 'may be empty on an online request until staff approve it',
  status_id        BIGINT(20) UNSIGNED NOT NULL,
  appointment_date DATE NOT NULL,
  appointment_time TIME NOT NULL,
  preferred_vet_id BIGINT(20) UNSIGNED NULL COMMENT 'the owner''s preferred veterinarian; the clinic may assign another',
  proposed_date    DATE NULL COMMENT 'a new time the clinic proposed; the old one stands until the owner approves',
  proposed_time    TIME NULL,
  proposed_at      DATETIME NULL,
  notes            TEXT NULL,
  created_by       BIGINT(20) UNSIGNED NOT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (appointment_id),
  KEY ix_appt_date (appointment_date, appointment_time),
  KEY ix_appt_vet_date (veterinarian_id, appointment_date),
  KEY ix_appt_owner (owner_id),
  KEY ix_appt_updated (updated_at),
  KEY ix_appt_proposed (proposed_date),
  CONSTRAINT fk_appt_preferred_vet FOREIGN KEY (preferred_vet_id) REFERENCES users (user_id),
  CONSTRAINT fk_appt_pet FOREIGN KEY (pet_id) REFERENCES pets (pet_id),
  CONSTRAINT fk_appt_owner FOREIGN KEY (owner_id) REFERENCES users (user_id),
  CONSTRAINT fk_appt_vet FOREIGN KEY (veterinarian_id) REFERENCES users (user_id),
  CONSTRAINT fk_appt_status FOREIGN KEY (status_id) REFERENCES appointment_status (status_id),
  CONSTRAINT fk_appt_created_by FOREIGN KEY (created_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 46
CREATE TABLE appointment_services (
  appointment_service_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  appointment_id         BIGINT(20) UNSIGNED NOT NULL,
  service_id             BIGINT(20) UNSIGNED NOT NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (appointment_service_id),
  UNIQUE KEY uq_appt_services (appointment_id, service_id),
  CONSTRAINT fk_as_appt FOREIGN KEY (appointment_id) REFERENCES appointments (appointment_id) ON DELETE CASCADE,
  CONSTRAINT fk_as_service FOREIGN KEY (service_id) REFERENCES services (service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 47
CREATE TABLE bills (
  bill_id         BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  appointment_id  BIGINT(20) UNSIGNED NULL COMMENT 'NULL for a walk-in',
  owner_id        BIGINT(20) UNSIGNED NOT NULL,
  pet_id          BIGINT(20) UNSIGNED NULL COMMENT 'the visit''s pet; optional for a walk-in',
  created_by      BIGINT(20) UNSIGNED NOT NULL,
  billing_date    DATE NOT NULL,
  due_date        DATE NULL,
  subtotal        DECIMAL(10,2) NOT NULL,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_amount    DECIMAL(10,2) NOT NULL,
  payment_status  ENUM('unpaid','partially_paid','paid') NOT NULL DEFAULT 'unpaid',
  notes           TEXT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (bill_id),
  UNIQUE KEY uq_bills_appointment (appointment_id),
  KEY ix_bills_date (billing_date),
  KEY ix_bills_owner (owner_id),
  KEY ix_bills_pet (pet_id),
  KEY ix_bills_status (payment_status),
  CONSTRAINT fk_bills_appt FOREIGN KEY (appointment_id) REFERENCES appointments (appointment_id),
  CONSTRAINT fk_bills_owner FOREIGN KEY (owner_id) REFERENCES users (user_id),
  CONSTRAINT fk_bills_pet FOREIGN KEY (pet_id) REFERENCES pets (pet_id),
  CONSTRAINT fk_bills_created_by FOREIGN KEY (created_by) REFERENCES users (user_id),
  CONSTRAINT ck_bills_amounts CHECK (discount_amount >= 0 AND discount_amount <= subtotal AND total_amount = subtotal - discount_amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 48
CREATE TABLE bill_items (
  item_id       BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_id       BIGINT(20) UNSIGNED NOT NULL,
  item_type     ENUM('service','medication') NOT NULL,
  service_id    BIGINT(20) UNSIGNED NULL,
  medication_id BIGINT(20) UNSIGNED NULL,
  quantity      INT(11) NOT NULL,
  unit_price    DECIMAL(10,2) NOT NULL,
  total_amount  DECIMAL(10,2) NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id),
  KEY ix_bill_items_bill (bill_id),
  CONSTRAINT fk_bi_bill FOREIGN KEY (bill_id) REFERENCES bills (bill_id) ON DELETE CASCADE,
  CONSTRAINT fk_bi_service FOREIGN KEY (service_id) REFERENCES services (service_id),
  CONSTRAINT fk_bi_medication FOREIGN KEY (medication_id) REFERENCES medications (medication_id),
  CONSTRAINT ck_bi_kind CHECK ((item_type = 'service' AND service_id IS NOT NULL AND medication_id IS NULL)
                            OR (item_type = 'medication' AND medication_id IS NOT NULL AND service_id IS NULL)),
  CONSTRAINT ck_bi_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 49
CREATE TABLE payment_transactions (
  transaction_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_id        BIGINT(20) UNSIGNED NOT NULL,
  processed_by   BIGINT(20) UNSIGNED NOT NULL,
  payment_date   DATE NOT NULL,
  amount_paid    DECIMAL(10,2) NOT NULL,
  receipt_number VARCHAR(100) NOT NULL,
  notes          TEXT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (transaction_id),
  UNIQUE KEY uq_payment_receipt (receipt_number),
  KEY ix_payment_bill (bill_id),
  KEY ix_payment_date (payment_date),
  CONSTRAINT fk_pt_bill FOREIGN KEY (bill_id) REFERENCES bills (bill_id),
  CONSTRAINT fk_pt_user FOREIGN KEY (processed_by) REFERENCES users (user_id),
  CONSTRAINT ck_pt_amount CHECK (amount_paid > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 50
CREATE TABLE inventory (
  inventory_id     BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  medication_id    BIGINT(20) UNSIGNED NOT NULL,
  batch_number     VARCHAR(50) NOT NULL,
  stock_quantity   INT(11) NOT NULL DEFAULT 0,
  reorder_level    INT(11) NOT NULL DEFAULT 0,
  unit_cost        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  expiry_date      DATE NULL,
  storage_location VARCHAR(100) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (inventory_id),
  UNIQUE KEY uq_inventory_batch (medication_id, batch_number),
  KEY ix_inventory_expiry (expiry_date),
  CONSTRAINT fk_inv_medication FOREIGN KEY (medication_id) REFERENCES medications (medication_id),
  CONSTRAINT ck_inv_stock CHECK (stock_quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 51
CREATE TABLE inventory_transactions (
  transaction_id    BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  inventory_id      BIGINT(20) UNSIGNED NOT NULL,
  user_id           BIGINT(20) UNSIGNED NOT NULL,
  transaction_type  ENUM('addition','deduction','billing') NOT NULL,
  quantity_change   INT(11) NOT NULL,
  previous_quantity INT(11) NOT NULL,
  new_quantity      INT(11) NOT NULL,
  reason            TEXT NOT NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (transaction_id),
  KEY ix_it_inventory (inventory_id, created_at),
  KEY ix_it_created (created_at),
  CONSTRAINT fk_it_inventory FOREIGN KEY (inventory_id) REFERENCES inventory (inventory_id),
  CONSTRAINT fk_it_user FOREIGN KEY (user_id) REFERENCES users (user_id),
  CONSTRAINT ck_it_math CHECK (new_quantity = previous_quantity + quantity_change AND new_quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 52
CREATE TABLE email_logs (
  email_log_id    BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         BIGINT(20) UNSIGNED NULL,
  recipient_email VARCHAR(100) NOT NULL,
  email_type      ENUM('verification','appointment_confirmation','appointment_status','appointment_reminder','billing_statement','payment_receipt','low_stock_alert') NOT NULL,
  reference_id    BIGINT(20) UNSIGNED NULL,
  subject         VARCHAR(255) NOT NULL,
  message         TEXT NOT NULL,
  status          ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
  error_message   TEXT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at         DATETIME NULL,
  PRIMARY KEY (email_log_id),
  KEY ix_email_type_ref (email_type, reference_id),
  KEY ix_email_status (status),
  CONSTRAINT fk_email_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table 53
CREATE TABLE clinic_settings (
  setting_id    BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  setting_key   VARCHAR(100) NOT NULL,
  setting_value TEXT NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_id),
  UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Not in the data dictionary: failed logins, for throttling (Risk table: "monitor login attempts").
CREATE TABLE login_attempts (
  attempt_id   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  email        VARCHAR(100) NOT NULL,
  ip_address   VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id),
  KEY ix_login_email (email, attempted_at),
  KEY ix_login_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Not in the data dictionary: files listed under "Recently generated reports" (Figure 39, module 6).
CREATE TABLE generated_reports (
  report_id    BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  report_type  ENUM('medical-records','appointments','billing','inventory','all') NOT NULL,
  report_view  VARCHAR(30) NULL COMMENT 'daily, monthly, summary, sales, revenue or receivables',
  title        VARCHAR(150) NOT NULL,
  period_from  DATE NOT NULL,
  period_to    DATE NOT NULL,
  file_format  ENUM('pdf','csv') NOT NULL,
  file_name    VARCHAR(150) NOT NULL COMMENT 'name offered on download',
  stored_name  VARCHAR(64) NOT NULL COMMENT 'random file name under storage/reports',
  file_size    INT(10) UNSIGNED NOT NULL,
  generated_by BIGINT(20) UNSIGNED NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (report_id),
  UNIQUE KEY uq_generated_reports_file (stored_name),
  KEY ix_generated_reports_created (created_at),
  CONSTRAINT fk_gr_user FOREIGN KEY (generated_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
