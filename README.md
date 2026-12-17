# KSPV Transport Billing & Fleet Management (PHP + MySQL)

A simple, practical PHP web application for managing lorries, drivers, customers, trips, transport bills (PDF print + WhatsApp share), expenses, and company reports — with Blackbuck GPS integration ready for later.

## Setup Instructions (XAMPP / WAMP / Laragon / Live Hosting)

1. **Create Database & Import Schema**
   - Open **phpMyAdmin** (or MySQL CLI).
   - Import `database/schema.sql`. It creates the `kspv_transport` database, tables, and sample data.

2. **Configure Database & Company Details**
   - Edit `config/config.php` and update:
     - `COMPANY_NAME`, `COMPANY_ADDRESS`, `COMPANY_PHONE`, `COMPANY_GST`
     - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`

3. **Run the App**
   - Place this folder in `htdocs/` (for XAMPP) or your web root.
   - Open `http://localhost/Kspv%20transport%20billing/login.php` (or run `php -S localhost:8000` inside this folder).

## Default Demo Logins
- **Admin:** Phone `9999999999` / Password `password`
- **Manager:** Phone `9888888888` / Password `password`
- **Driver:** Phone `9777777777` / Password `password` (Drivers only see *My Trips* and expense entry; billing & company reports are hidden).

## Future Blackbuck GPS Integration
- Each lorry in `trucks` has a `blackbuck_device_id` field.
- `api/blackbuck_sync.php` is ready to receive JSON coordinates (`device_id`, `latitude`, `longitude`, `speed`) into `gps_logs` whenever you connect the Blackbuck API/webhook.

