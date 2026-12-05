-- Run as MySQL root after replacing the placeholder with a strong local password.
-- The application only needs row reads, inserts, and updates. It does not need DDL or DELETE privileges.
CREATE USER IF NOT EXISTS 'pawthways_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';
ALTER USER 'pawthways_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';
GRANT SELECT, INSERT, UPDATE ON stray_pet_rescue.* TO 'pawthways_app'@'localhost';
FLUSH PRIVILEGES;