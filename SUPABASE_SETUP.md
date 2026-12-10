# VeloRent — Supabase (PostgreSQL) Setup Guide

This project has been migrated from MySQL (`pdo_mysql`) to **Supabase PostgreSQL (`pdo_pgsql`)** using a dedicated `velorent` schema inside Supabase project `VehicleRentalSystem` (`qwesbgfnpahqhoutpmbr`, `ap-south-1`).

## Database Status
All 9 tables and seed data have already been deployed and verified in the `velorent` schema on Supabase:
- `velorent.users` (22 rows)
- `velorent.login_attempts` (0 rows)
- `velorent.categories` (3 rows)
- `velorent.locations` (6 rows)
- `velorent.vehicles` (32 rows, using `.jpg` vehicle photos)
- `velorent.bookings` (26 rows)
- `velorent.payments` (26 rows)
- `velorent.reviews` (11 rows)
- `velorent.maintenance` (8 rows)

## 3-Step Local PHP Setup (XAMPP / WAMP / Laragon)
1. **Enable PostgreSQL PDO in `php.ini`:**
   - Open your `php.ini` (in XAMPP: `C:\xampp\php\php.ini`), uncomment `extension=pdo_pgsql` (and `extension=pgsql`), and restart Apache.
2. **Set your Supabase Database Password in `VeloRent/config/database.local.php`:**
   - Open Supabase Dashboard → Project **VehicleRentalSystem** (`qwesbgfnpahqhoutpmbr`) → **Connect** → **Session pooler** (IPv4-compatible, port `5432`).
   - Copy your host (e.g. `aws-0-ap-south-1.pooler.supabase.com` or `aws-1-...`), user (`postgres.qwesbgfnpahqhoutpmbr`), and paste your Supabase Database Password into `'pass'` in `VeloRent/config/database.local.php`.
3. **Verify Connection:**
   ```powershell
   php config/verify_db.php
   ```
   You should see `[OK] Connected to Supabase PostgreSQL ... schema 'velorent'` and all 9 table counts.
