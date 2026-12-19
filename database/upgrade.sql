-- Changes for databases created before a table was added. Safe to run more than once:
-- bin/install.php runs this file on an existing database. New databases get the same tables from schema.sql.
SET NAMES utf8mb4;

-- Module 6 (reports): files listed under "Recently generated reports" (Figure 39).
CREATE TABLE IF NOT EXISTS generated_reports (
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

-- Module 8 (settings): the sender address and the switch for billing emails (Table 31).
INSERT IGNORE INTO clinic_settings (setting_key, setting_value) VALUES
 ('mail_from_email', ''),
 ('notify_billing',  '1');

-- a bill can name the pet. Appointment bills take it from the visit;
-- walk-in bills may pick one of the owner's pets. Existing appointment bills are filled in from their visit.
ALTER TABLE bills ADD COLUMN IF NOT EXISTS pet_id BIGINT(20) UNSIGNED NULL COMMENT 'the visit''s pet; optional for a walk-in' AFTER owner_id;
ALTER TABLE bills ADD INDEX IF NOT EXISTS ix_bills_pet (pet_id);
ALTER TABLE bills ADD CONSTRAINT fk_bills_pet FOREIGN KEY IF NOT EXISTS (pet_id) REFERENCES pets (pet_id);
UPDATE bills b JOIN appointments a ON a.appointment_id = b.appointment_id SET b.pet_id = a.pet_id WHERE b.pet_id IS NULL;

-- emails to example.* addresses (sample and test accounts) are skipped, not sent.
ALTER TABLE email_logs MODIFY status ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued';

-- the dashboard counts unverified pets, and open schedules keep asking
-- when an appointment last changed. Both read the whole table without these.
ALTER TABLE pets ADD INDEX IF NOT EXISTS ix_pets_verification (verification_status);
ALTER TABLE appointments ADD INDEX IF NOT EXISTS ix_appt_updated (updated_at);

-- the owner's preferred veterinarian, a new time the clinic proposes and the owner
-- approves, and weight and temperature on each visit record.
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS preferred_vet_id BIGINT(20) UNSIGNED NULL COMMENT 'the owner''s preferred veterinarian; the clinic may assign another' AFTER appointment_time;
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS proposed_date DATE NULL COMMENT 'a new time the clinic proposed; the old one stands until the owner approves' AFTER preferred_vet_id;
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS proposed_time TIME NULL AFTER proposed_date;
ALTER TABLE appointments ADD COLUMN IF NOT EXISTS proposed_at DATETIME NULL AFTER proposed_time;
ALTER TABLE appointments ADD INDEX IF NOT EXISTS ix_appt_proposed (proposed_date);
ALTER TABLE appointments ADD CONSTRAINT fk_appt_preferred_vet FOREIGN KEY IF NOT EXISTS (preferred_vet_id) REFERENCES users (user_id);
ALTER TABLE medical_records ADD COLUMN IF NOT EXISTS weight_kg DECIMAL(6,2) NULL COMMENT 'weighed at this visit' AFTER record_type;
ALTER TABLE medical_records ADD COLUMN IF NOT EXISTS temperature_c DECIMAL(4,1) NULL COMMENT 'body temperature at this visit, °C' AFTER weight_kg;
