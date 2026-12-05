# Pawthways Data Dictionary

Canonical DDL: `database/schema.sql`. `PK` means primary key; `FK` foreign key; `UQ` unique. NULL means optional. Valid-value lists document application rules for string columns; they are not database ENUMs.

## Role
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| role_id | INT UNSIGNED, required | PK, auto-increment | Internal role identifier. |
| role_name | VARCHAR(30), required | UQ | Reporter, Coordinator, Volunteer, Administrator. |

## RescueGroup
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| group_id | INT UNSIGNED, required | PK, auto-increment | Rescue-group identifier. |
| group_name | VARCHAR(100), required | UQ | Group name. |
| contact_person | VARCHAR(100), NULL | — | Group contact person. |
| contact_email | VARCHAR(254), NULL | — | Group email. |
| contact_phone | VARCHAR(30), NULL | — | Group contact number. |
| area | VARCHAR(100), NULL | — | Primary service area. |
| description | TEXT, NULL | — | Group description. |
| is_active | TINYINT(1), required, default 1 | — | Whether group can receive cases; 0 or 1. |

## Person
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| person_id | INT UNSIGNED, required | PK, auto-increment | Person/staff identifier. |
| role_id | INT UNSIGNED, required | FK → Role.role_id | Person's assigned role. |
| group_id | INT UNSIGNED, NULL | FK → RescueGroup.group_id | Volunteer's rescue group; optional for other roles. |
| name | VARCHAR(100), required | — | Display name. |
| email | VARCHAR(254), required | UQ | Login email. |
| password_hash | VARCHAR(255), required | — | One-way PHP password hash, not plaintext. |
| is_active | BOOLEAN, required, default TRUE | — | Whether account can sign in. |
| created_at | DATETIME, required, default current time | — | Account creation time. |

## RescueCase
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| case_id | INT UNSIGNED, required | PK, auto-increment | Case identifier. |
| reporter_person_id | INT UNSIGNED, NULL | FK → Person.person_id | Optional linked account; NULL for public reports. |
| reviewer_person_id | INT UNSIGNED, NULL | FK → Person.person_id | Staff reviewer. |
| animal_type | VARCHAR(40), required | — | Dog, Cat, Bird, Reptile, Small mammal, Other. |
| description | TEXT, required | — | Report details. |
| sighting_time | DATETIME, required | — | Date/time the animal was seen. |
| approximate_area | VARCHAR(150), required | — | Davao City area used in lists/reports. |
| exact_location | VARCHAR(255), NULL | — | Precise location, role-restricted by application. |
| urgency | VARCHAR(20), required | — | Critical, High, Medium, Low. |
| case_status | VARCHAR(30), required, default Submitted | — | Submitted, Verified, Rejected, Claimed, Assigned, Picked Up, Closed. |
| rejection_reason | TEXT, NULL | — | Rejection explanation. |
| outcome | VARCHAR(40), NULL | — | Reunited with owner, Placed in foster care, Transferred to shelter, Unable to locate. |
| created_at | DATETIME, required, default current time | — | Report submission time. |
| closed_at | DATETIME, NULL | — | Case closure time. |
| reporter_name | VARCHAR(100), required, default Unknown | — | Name supplied by a public reporter. |
| reporter_contact | VARCHAR(150), NULL | — | Reporter contact information. |

## Assignment
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| assignment_id | INT UNSIGNED, required | PK, auto-increment | Assignment identifier. |
| case_id | INT UNSIGNED, required | FK → RescueCase.case_id | Handled case. |
| group_id | INT UNSIGNED, required | FK → RescueGroup.group_id | Handling group. |
| assigned_by_person_id | INT UNSIGNED, required | FK → Person.person_id | Coordinator who claimed/assigned it. |
| volunteer_person_id | INT UNSIGNED, NULL | FK → Person.person_id | Assigned volunteer; NULL while group-claimed. |
| assignment_status | VARCHAR(20), required, default Active | — | Claimed, Active, Completed. |
| assigned_at | DATETIME, required, default current time | — | Claim/assignment time. |
| ended_at | DATETIME, NULL | — | Completion time. |

## CaseUpdate
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| update_id | INT UNSIGNED, required | PK, auto-increment | History event identifier. |
| case_id | INT UNSIGNED, required | FK → RescueCase.case_id | Case whose history is recorded. |
| changed_by_person_id | INT UNSIGNED, NULL | FK → Person.person_id | NULL for anonymous public submission; otherwise acting staff member. |
| old_status | VARCHAR(30), NULL | — | Previous status; NULL on initial submission. |
| new_status | VARCHAR(30), required | — | Resulting status. |
| note | TEXT, NULL | — | Review/assignment/progress note. |
| changed_at | DATETIME, required, default current time | — | Event time. |

## AuditLog
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| audit_id | INT UNSIGNED, required | PK, auto-increment | Audit event identifier. |
| case_id | INT UNSIGNED, NULL | FK → RescueCase.case_id | Related case, if any. |
| person_id | INT UNSIGNED, NULL | FK → Person.person_id | Acting staff member; NULL for public actions. |
| action | VARCHAR(60), required | — | Action label. |
| details | TEXT, NULL | — | Action context and result. |
| occurred_at | DATETIME, required, default current time | — | Audit time. |

## VolunteerApplication
| Field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| application_id | INT UNSIGNED, required | PK, auto-increment | Application identifier. |
| full_name | VARCHAR(100), required | — | Applicant name. |
| email | VARCHAR(254), required | Indexed | Proposed login email. |
| contact_number | VARCHAR(30), required | — | Applicant contact number. |
| area | VARCHAR(100), required | — | Applicant's Davao City area. |
| availability | VARCHAR(160), required | — | General availability. |
| experience | TEXT, NULL | — | Experience/note. |
| password_hash | VARCHAR(255), NULL | — | Hashed password kept only while pending; cleared on review. |
| application_status | VARCHAR(20), required, default Pending | Indexed with created_at | Pending, Approved, Rejected. |
| reviewed_by_person_id | INT UNSIGNED, NULL | FK → Person.person_id | Reviewing Coordinator/Administrator. |
| reviewed_at | DATETIME, NULL | — | Review time. |
| review_note | TEXT, NULL | — | Approval note or rejection reason. |
| created_at | DATETIME, required, default current time | — | Submission time. |

## Optional closed-case reporting mart

| Table.field | Type / nullability | Key / rule | Meaning / allowed values |
|---|---|---|---|
| mart_dim_date.date_key | DATE, required | PK | Calendar day of closure. |
| mart_dim_date.calendar_year | SMALLINT UNSIGNED, required | Indexed with month | Closure year. |
| mart_dim_date.calendar_month | TINYINT UNSIGNED, required | Indexed with year | Month number, 1–12. |
| mart_dim_date.month_name | VARCHAR(15), required | — | Display month. |
| mart_dim_date.week_start | DATE, required | — | Monday of the week. |
| mart_dim_area.area_key | INT UNSIGNED, required | PK, auto-increment | Area dimension identifier. |
| mart_dim_area.area_name | VARCHAR(150), required | UQ | Area label. |
| mart_dim_animal.animal_key | INT UNSIGNED, required | PK, auto-increment | Animal dimension identifier. |
| mart_dim_animal.animal_type | VARCHAR(40), required | UQ | Animal category. |
| mart_dim_outcome.outcome_key | INT UNSIGNED, required | PK, auto-increment | Outcome dimension identifier. |
| mart_dim_outcome.outcome_name | VARCHAR(40), required | UQ | Closure outcome. |
| mart_fact_closed_case.case_id | INT UNSIGNED, required | PK; one row per closed case | Source case identifier. |
| mart_fact_closed_case.date_key | DATE, required | FK → date; indexed | Closure date. |
| mart_fact_closed_case.area_key | INT UNSIGNED, required | FK → area; indexed | Case area. |
| mart_fact_closed_case.animal_key | INT UNSIGNED, required | FK → animal; indexed | Animal category. |
| mart_fact_closed_case.outcome_key | INT UNSIGNED, required | FK → outcome; indexed | Closure outcome. |
| mart_fact_closed_case.case_count | TINYINT UNSIGNED, required, default 1 | — | Additive count; normally 1 per fact. |
| mart_fact_closed_case.loaded_at | DATETIME, required, default current time | — | Last mart refresh time. |