# Paws, Beaks & Hooves Vet Clinic System

Capstone project: web-based appointment, records and billing system for Paws, Beaks & Hooves Veterinary Clinic (General Santos City).

Made with PHP 8 (no framework), MySQL, Bootstrap 5 and some plain JavaScript. Runs on XAMPP.

## Features
- appointments (booking, calendar, reminders through email)
- pet records, owner records, medical records, medications
- billing with receipts (PDF)
- inventory with low stock alerts
- reports
- pet owner portal (owners can register and book online)
- user accounts for vet and staff

## How to install
1. Install XAMPP and start Apache and MySQL
2. Copy this folder somewhere, ex. `C:\clinic\paws`
3. Open `deploy/xampp/httpd-paws.conf` and change `PAWS_PUBLIC` to the `public` folder of the project. Then add this at the bottom of `C:\xampp\apache\conf\httpd.conf` and restart Apache:
   ```
   Include "C:/clinic/paws/deploy/xampp/httpd-paws.conf"
   ```
4. Set up the database:
   ```
   C:\xampp\php\php.exe bin\install.php
   ```
5. Make the first admin (vet) account. The password will be shown once so copy it:
   ```
   C:\xampp\php\php.exe bin\create-user.php --role=veterinarian --email=you@example.com --first=Ana --last=Cruz
   ```
6. Go to http://localhost/paws and log in. You can change the password in Settings > My account.

## Email
Emails are saved in the email log (Settings > Email log). To actually send them put the SMTP info in `config/config.php` under `mail`.

For the reminders you need to run `bin/send-reminders.php` every 15 mins using Task Scheduler:
```
C:\xampp\php\php-win.exe "C:\clinic\paws\bin\send-reminders.php"
```

## Testing
- `C:\xampp\php\php.exe tests\run.php` - unit and integration tests
- `node tests\e2e\run.mjs` - end to end tests (needs Chrome)

## Folders
- `app/lib` - helper functions (database, validation, email, pdf)
- `app/modules` - the modules
- `app/views` - the pages
- `public` - index.php, css, js
- `database` - sql files
- `bin` - install scripts
- `storage` - uploads and reports
