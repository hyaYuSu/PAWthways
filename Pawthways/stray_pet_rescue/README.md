# Pawthways — Setup Guide

# Run Pawthways

1. Open XAMPP Control Panel and start Apache and MySQL.
2. In your browser, open http://localhost/phpmyadmin.
3. Create a database named stray_pet_rescue.
4. Import database/schema.sql, then import database/seed.sql.
5. Configure the database connection.
- Copy config/db.local.example.php and rename the copy to config/db.local.php.
- Update the database username, password, and port to match your local MySQL configuration.
- If using the limited-privilege account, run database/create_app_user.sql and configure the matching credentials.
6. Open http://localhost/stray_pet_rescue/.

**NOte: 
- config/db.local.example.php — template for local database configuration. Copy and rename it to db.local.php before running the application. 
- config/db.local.php — local configuration file; create it yourself and do not include it in the distributed ZIP.

# Project files

- `database/schema.sql` — creates the application and reporting tables.
- `database/seed.sql` — inserts fictional demonstration data and sample accounts.
- `database/create_app_user.sql` — creates the limited-privilege app database account.
- `database/load_reporting_mart.sql` — refreshes monthly closed-case reporting data.
- `database/data_dictionary.md` — describes the database fields.
- `config/db.local.example.php` — example local database configuration.


