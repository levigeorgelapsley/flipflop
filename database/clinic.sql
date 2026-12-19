SET NAMES utf8mb4;

-- Address and phone: only where still the install default.
UPDATE clinic_settings SET setting_value = 'Door 4 SG Bldg, NLSA Rd, San Isidro, General Santos City'
 WHERE setting_key = 'clinic_address' AND setting_value IN ('', 'General Santos City');
UPDATE clinic_settings SET setting_value = '09064747757'
 WHERE setting_key = 'clinic_contact_number' AND setting_value = '';

INSERT IGNORE INTO clinic_settings (setting_key, setting_value) VALUES
 ('hours_6', '08:00-19:00');
UPDATE clinic_settings SET setting_value = '09:00' WHERE setting_key = 'opening_time' AND setting_value = '08:00';
UPDATE clinic_settings SET setting_value = '18:00' WHERE setting_key = 'closing_time' AND setting_value = '17:00';

INSERT IGNORE INTO service_categories (category_name, description) VALUES
 ('Laboratory',          'Blood work and quick tests'),
 ('Preventive care',     'Check-ups, vaccines, deworming and diet advice'),
 ('Dental and surgery',  'Procedures under anaesthesia'),
 ('Confinement',         'Staying at the clinic for care'),
 ('Grooming',            'Grooming for dogs and cats'),
 ('Home and transport',  'Visits at home and pet pick-up'),
 ('Certificates',        'Papers the clinic issues');

INSERT IGNORE INTO services (category_id, service_name, price, duration, status)
SELECT c.category_id, s.service_name, s.price, s.duration, s.status
FROM (
          SELECT 'Laboratory' AS cat,         'CBC Check' AS service_name, 650.00 AS price, 30 AS duration, 'active' AS status
 UNION ALL SELECT 'Laboratory',         'Blood Chemistry',                                        1500.00, 30,  'active'
 UNION ALL SELECT 'Laboratory',         'Rapid Tests',                                             800.00, 30,  'active'
 UNION ALL SELECT 'Preventive care',    'Pet Wellness Check',                                      400.00, 30,  'active'
 UNION ALL SELECT 'Preventive care',    'Vaccination',                                             550.00, 30,  'active'
 UNION ALL SELECT 'Preventive care',    'Deworming',                                               250.00, 30,  'active'
 UNION ALL SELECT 'Preventive care',    'Nutrition consultation',                                  400.00, 30,  'active'
 UNION ALL SELECT 'Dental and surgery', 'Dental Prophylaxis',                                     2500.00, 90,  'active'
 UNION ALL SELECT 'Dental and surgery', 'Surgery',                                                5000.00, 120, 'active'
 UNION ALL SELECT 'Confinement',        'Confinement',                                             800.00, 30,  'inactive'
 UNION ALL SELECT 'Grooming',           'Dog and Cat grooming',                                    600.00, 60,  'active'
 UNION ALL SELECT 'Home and transport', 'Home service/House Call',                                1000.00, 60,  'active'
 UNION ALL SELECT 'Home and transport', 'Pet pick up and drop off for vaccination & grooming',     300.00, 30,  'active'
 UNION ALL SELECT 'Certificates',       'Veterinary Certificate Issuance',                         300.00, 30,  'active'
) s JOIN service_categories c ON c.category_name = s.cat;

UPDATE services SET status = 'inactive' WHERE service_name IN ('Wellness check-up', 'Vaccine visit');

INSERT IGNORE INTO medication_categories (category_name, description) VALUES
 ('Wellness products', 'Supplements, shampoos and other products sold at the counter'),
 ('Pet foods',         'Food sold at the clinic');
