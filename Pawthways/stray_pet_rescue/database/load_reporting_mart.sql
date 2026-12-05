-- Pawthways closed-case reporting mart refresh
-- Grain: one row per currently closed RescueCase.
-- Safe to rerun; the transaction prevents partially refreshed facts.

START TRANSACTION;

-- Refresh the date dimension for every date currently used by closed cases.
INSERT INTO `mart_dim_date`
    (date_key, calendar_year, calendar_month, month_name, week_start)
SELECT DISTINCT
    DATE(c.closed_at),
    YEAR(c.closed_at),
    MONTH(c.closed_at),
    DATE_FORMAT(c.closed_at, '%M'),
    DATE_SUB(DATE(c.closed_at), INTERVAL WEEKDAY(c.closed_at) DAY)
FROM `RescueCase` c
WHERE c.case_status = 'Closed'
  AND c.closed_at IS NOT NULL
ON DUPLICATE KEY UPDATE
    calendar_year = VALUES(calendar_year),
    calendar_month = VALUES(calendar_month),
    month_name = VALUES(month_name),
    week_start = VALUES(week_start);

-- Add any dimension members required by the current closed-case source rows.
INSERT IGNORE INTO `mart_dim_area` (area_name)
SELECT DISTINCT COALESCE(NULLIF(TRIM(c.approximate_area), ''), 'Unknown area')
FROM `RescueCase` c
WHERE c.case_status = 'Closed'
  AND c.closed_at IS NOT NULL;

INSERT IGNORE INTO `mart_dim_animal` (animal_type)
SELECT DISTINCT COALESCE(NULLIF(TRIM(c.animal_type), ''), 'Unknown')
FROM `RescueCase` c
WHERE c.case_status = 'Closed'
  AND c.closed_at IS NOT NULL;

INSERT IGNORE INTO `mart_dim_outcome` (outcome_name)
SELECT DISTINCT COALESCE(NULLIF(TRIM(c.outcome), ''), 'Unknown outcome')
FROM `RescueCase` c
WHERE c.case_status = 'Closed'
  AND c.closed_at IS NOT NULL;

-- Remove facts whose source case is no longer closed or no longer exists.
DELETE f
FROM `mart_fact_closed_case` f
LEFT JOIN `RescueCase` c ON c.case_id = f.case_id
WHERE c.case_id IS NULL
   OR c.case_status <> 'Closed'
   OR c.closed_at IS NULL;

-- Insert new facts and refresh changed dimensions/date for existing facts.
INSERT INTO `mart_fact_closed_case`
    (case_id, date_key, area_key, animal_key, outcome_key, case_count, loaded_at)
SELECT
    c.case_id,
    DATE(c.closed_at),
    da.area_key,
    dan.animal_key,
    dout.outcome_key,
    1,
    NOW()
FROM `RescueCase` c
JOIN `mart_dim_area` da
  ON da.area_name = COALESCE(NULLIF(TRIM(c.approximate_area), ''), 'Unknown area')
JOIN `mart_dim_animal` dan
  ON dan.animal_type = COALESCE(NULLIF(TRIM(c.animal_type), ''), 'Unknown')
JOIN `mart_dim_outcome` dout
  ON dout.outcome_name = COALESCE(NULLIF(TRIM(c.outcome), ''), 'Unknown outcome')
WHERE c.case_status = 'Closed'
  AND c.closed_at IS NOT NULL
ON DUPLICATE KEY UPDATE
    date_key = VALUES(date_key),
    area_key = VALUES(area_key),
    animal_key = VALUES(animal_key),
    outcome_key = VALUES(outcome_key),
    case_count = 1,
    loaded_at = NOW();

COMMIT;
