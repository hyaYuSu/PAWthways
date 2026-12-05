-- Pawthways reporting data mart tables
-- Safe to run on an existing stray_pet_rescue database.

CREATE TABLE IF NOT EXISTS `mart_dim_date` (
    date_key DATE NOT NULL,
    calendar_year SMALLINT UNSIGNED NOT NULL,
    calendar_month TINYINT UNSIGNED NOT NULL,
    month_name VARCHAR(15) NOT NULL,
    week_start DATE NOT NULL,
    PRIMARY KEY (date_key),
    KEY idx_mart_date_month (calendar_year, calendar_month)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mart_dim_area` (
    area_key INT UNSIGNED AUTO_INCREMENT,
    area_name VARCHAR(150) NOT NULL,
    PRIMARY KEY (area_key),
    UNIQUE KEY uq_mart_area_name (area_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mart_dim_animal` (
    animal_key INT UNSIGNED AUTO_INCREMENT,
    animal_type VARCHAR(40) NOT NULL,
    PRIMARY KEY (animal_key),
    UNIQUE KEY uq_mart_animal_type (animal_type)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mart_dim_outcome` (
    outcome_key INT UNSIGNED AUTO_INCREMENT,
    outcome_name VARCHAR(40) NOT NULL,
    PRIMARY KEY (outcome_key),
    UNIQUE KEY uq_mart_outcome_name (outcome_name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mart_fact_closed_case` (
    case_id INT UNSIGNED NOT NULL,
    date_key DATE NOT NULL,
    area_key INT UNSIGNED NOT NULL,
    animal_key INT UNSIGNED NOT NULL,
    outcome_key INT UNSIGNED NOT NULL,
    case_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
    loaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (case_id),
    KEY idx_mart_fact_date (date_key),
    KEY idx_mart_fact_area (area_key),
    KEY idx_mart_fact_animal (animal_key),
    KEY idx_mart_fact_outcome (outcome_key),
    CONSTRAINT fk_mart_fact_date
        FOREIGN KEY (date_key) REFERENCES `mart_dim_date` (date_key),
    CONSTRAINT fk_mart_fact_area
        FOREIGN KEY (area_key) REFERENCES `mart_dim_area` (area_key),
    CONSTRAINT fk_mart_fact_animal
        FOREIGN KEY (animal_key) REFERENCES `mart_dim_animal` (animal_key),
    CONSTRAINT fk_mart_fact_outcome
        FOREIGN KEY (outcome_key) REFERENCES `mart_dim_outcome` (outcome_key)
) ENGINE=InnoDB;
