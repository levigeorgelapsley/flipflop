-- Reference data the system needs to run. No people, no passwords.
SET NAMES utf8mb4;

INSERT INTO appointment_status (status_name, description) VALUES
 ('pending',   'Requested online and waiting for clinic staff to approve it.'),
 ('confirmed', 'Approved or booked by the clinic. The owner has been sent the details.'),
 ('completed', 'The visit took place.'),
 ('cancelled', 'Cancelled by the clinic or the owner, or a request that was not approved.'),
 ('no-show',   'The owner did not come to a confirmed appointment.');

INSERT INTO pet_types (type_name, description) VALUES
 ('Dog', NULL), ('Cat', NULL), ('Bird', NULL), ('Rabbit', NULL), ('Hamster', NULL),
 ('Guinea Pig', NULL), ('Fish', NULL), ('Reptile', NULL), ('Horse', NULL), ('Goat', NULL),
 ('Pig', NULL), ('Cattle', NULL), ('Chicken', NULL), ('Other', 'Any animal not listed.');

INSERT INTO clinic_settings (setting_key, setting_value) VALUES
 ('clinic_name',            'Paws, Beaks & Hooves Veterinary Clinic'),
 ('clinic_address',         'General Santos City'),
 ('clinic_contact_number',  ''),
 ('clinic_email',           ''),
 ('opening_time',           '08:00'),
 ('closing_time',           '17:00'),
 ('open_days',              '1,2,3,4,5,6'),
 ('appointment_duration',   '30'),
 ('mail_from_name',         'Paws, Beaks & Hooves Veterinary Clinic'),
 ('mail_from_email',        ''),
 ('notify_billing',         '1'),
 ('notify_confirmations',   '1'),
 ('notify_status_changes',  '1'),
 ('notify_reminders',       '1'),
 ('reminder_hours_before',  '24'),
 ('notify_low_stock',       '1');
