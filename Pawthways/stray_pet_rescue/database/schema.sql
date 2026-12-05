CREATE TABLE `Role` (
    role_id INT UNSIGNED AUTO_INCREMENT,
    role_name VARCHAR(30) NOT NULL,
    PRIMARY KEY (role_id),
    UNIQUE (role_name)
) ENGINE=InnoDB;

CREATE TABLE `RescueGroup` (
    group_id INT UNSIGNED AUTO_INCREMENT,
    group_name VARCHAR(100) NOT NULL,
    contact_person VARCHAR(100) NULL,
    contact_email VARCHAR(254) NULL,
    contact_phone VARCHAR(30) NULL,
    area VARCHAR(100) NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (group_id),
    UNIQUE (group_name)
) ENGINE=InnoDB;

CREATE TABLE `Person` (
    person_id INT UNSIGNED AUTO_INCREMENT,
    role_id INT UNSIGNED NOT NULL,
    group_id INT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (person_id),
    UNIQUE (email),
    CONSTRAINT fk_person_role
        FOREIGN KEY (role_id) REFERENCES `Role` (role_id),
    CONSTRAINT fk_person_group
        FOREIGN KEY (group_id) REFERENCES `RescueGroup` (group_id)
) ENGINE=InnoDB;

CREATE TABLE `RescueCase` (
    case_id INT UNSIGNED AUTO_INCREMENT,
    reporter_person_id INT UNSIGNED NULL,
    reviewer_person_id INT UNSIGNED NULL,
    animal_type VARCHAR(40) NOT NULL,
    description TEXT NOT NULL,
    sighting_time DATETIME NOT NULL,
    approximate_area VARCHAR(150) NOT NULL,
    exact_location VARCHAR(255) NULL,
    urgency VARCHAR(20) NOT NULL,
    case_status VARCHAR(30) NOT NULL DEFAULT 'Submitted',
    rejection_reason TEXT NULL,
    outcome VARCHAR(40) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL,
    reporter_name VARCHAR(100) NOT NULL DEFAULT 'Unknown',
    reporter_contact VARCHAR(150) NULL,
    PRIMARY KEY (case_id),
    CONSTRAINT fk_case_reporter
        FOREIGN KEY (reporter_person_id) REFERENCES `Person` (person_id),
    CONSTRAINT fk_case_reviewer
        FOREIGN KEY (reviewer_person_id) REFERENCES `Person` (person_id)
) ENGINE=InnoDB;

CREATE TABLE `Assignment` (
    assignment_id INT UNSIGNED AUTO_INCREMENT,
    case_id INT UNSIGNED NOT NULL,
    group_id INT UNSIGNED NOT NULL,
    assigned_by_person_id INT UNSIGNED NOT NULL,
    volunteer_person_id INT UNSIGNED NULL,
    assignment_status VARCHAR(20) NOT NULL DEFAULT 'Active',
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at DATETIME NULL,
    PRIMARY KEY (assignment_id),
    CONSTRAINT fk_assignment_case
        FOREIGN KEY (case_id) REFERENCES `RescueCase` (case_id),
    CONSTRAINT fk_assignment_group
        FOREIGN KEY (group_id) REFERENCES `RescueGroup` (group_id),
    CONSTRAINT fk_assignment_assigner
        FOREIGN KEY (assigned_by_person_id) REFERENCES `Person` (person_id),
    CONSTRAINT fk_assignment_volunteer
        FOREIGN KEY (volunteer_person_id) REFERENCES `Person` (person_id)
) ENGINE=InnoDB;

CREATE TABLE `CaseUpdate` (
    update_id INT UNSIGNED AUTO_INCREMENT,
    case_id INT UNSIGNED NOT NULL,
    changed_by_person_id INT UNSIGNED NULL,
    old_status VARCHAR(30) NULL,
    new_status VARCHAR(30) NOT NULL,
    note TEXT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (update_id),
    CONSTRAINT fk_update_case
        FOREIGN KEY (case_id) REFERENCES `RescueCase` (case_id),
    CONSTRAINT fk_update_person
        FOREIGN KEY (changed_by_person_id) REFERENCES `Person` (person_id)
) ENGINE=InnoDB;

CREATE TABLE `AuditLog` (
    audit_id INT UNSIGNED AUTO_INCREMENT,
    case_id INT UNSIGNED NULL,
    person_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    details TEXT NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (audit_id),
    CONSTRAINT fk_audit_case
        FOREIGN KEY (case_id) REFERENCES `RescueCase` (case_id),
    CONSTRAINT fk_audit_person
        FOREIGN KEY (person_id) REFERENCES `Person` (person_id)
) ENGINE=InnoDB;

CREATE TABLE `mart_dim_date` (
    date_key DATE NOT NULL,
    calendar_year SMALLINT UNSIGNED NOT NULL,
    calendar_month TINYINT UNSIGNED NOT NULL,
    month_name VARCHAR(15) NOT NULL,
    week_start DATE NOT NULL,
    PRIMARY KEY (date_key),
    KEY idx_mart_date_month (calendar_year, calendar_month)
) ENGINE=InnoDB;

CREATE TABLE `mart_dim_area` (
    area_key INT UNSIGNED AUTO_INCREMENT,
    area_name VARCHAR(150) NOT NULL,
    PRIMARY KEY (area_key),
    UNIQUE KEY uq_mart_area_name (area_name)
) ENGINE=InnoDB;

CREATE TABLE `mart_dim_animal` (
    animal_key INT UNSIGNED AUTO_INCREMENT,
    animal_type VARCHAR(40) NOT NULL,
    PRIMARY KEY (animal_key),
    UNIQUE KEY uq_mart_animal_type (animal_type)
) ENGINE=InnoDB;

CREATE TABLE `mart_dim_outcome` (
    outcome_key INT UNSIGNED AUTO_INCREMENT,
    outcome_name VARCHAR(40) NOT NULL,
    PRIMARY KEY (outcome_key),
    UNIQUE KEY uq_mart_outcome_name (outcome_name)
) ENGINE=InnoDB;

CREATE TABLE `mart_fact_closed_case` (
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

-- Volunteer applications submitted by public users.
-- An active Volunteer account is created only after approval and group assignment.
CREATE TABLE IF NOT EXISTS `VolunteerApplication` (
    application_id INT UNSIGNED AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    contact_number VARCHAR(30) NOT NULL,
    area VARCHAR(100) NOT NULL,
    availability VARCHAR(160) NOT NULL,
    experience TEXT NULL,
    password_hash VARCHAR(255) NULL,
    application_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    reviewed_by_person_id INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    review_note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (application_id),
    KEY idx_volunteer_application_status_date (application_status, created_at),
    KEY idx_volunteer_application_email (email),
    CONSTRAINT fk_volunteer_application_reviewer
        FOREIGN KEY (reviewed_by_person_id) REFERENCES `Person` (person_id)
) ENGINE=InnoDB;