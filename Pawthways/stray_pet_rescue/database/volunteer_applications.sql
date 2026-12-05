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