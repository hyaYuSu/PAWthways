-- Pawthways synthetic demonstration data for a fresh installation.
-- Import after schema.sql into an EMPTY database. This seed creates 100 starter cases.
-- Do not import it into the already populated working/test database; it is a clean-install fixture.
-- All sample accounts use the documented demo password: PawthwaysDemo2026.

INSERT INTO `Role` (role_name) VALUES
    ('Reporter'), ('Coordinator'), ('Volunteer'), ('Administrator')
ON DUPLICATE KEY UPDATE role_name = VALUES(role_name);

INSERT INTO `RescueGroup`
    (group_name, contact_person, contact_email, contact_phone, area, description, is_active)
VALUES
    ('Pawthways Demo Rescue North', 'Elena Cruz', 'north@pawthways.test', '09XX-000-1001', 'Buhangin', 'Synthetic group for project demonstrations.', 1),
    ('Pawthways Demo Rescue South', 'Carlo Reyes', 'south@pawthways.test', '09XX-000-1002', 'Matina', 'Synthetic group for project demonstrations.', 1)
ON DUPLICATE KEY UPDATE
    contact_person = VALUES(contact_person), contact_email = VALUES(contact_email),
    contact_phone = VALUES(contact_phone), area = VALUES(area),
    description = VALUES(description), is_active = VALUES(is_active);

INSERT INTO `Person` (role_id, group_id, name, email, password_hash, is_active)
SELECT r.role_id, NULL, 'Pawthways Demo Administrator', 'admin.demo@pawthways.test', '$2y$10$g2zEkhlB5rN8sne87ODlfezrYYHwsQVHRLTkUsuiAn0EdJe7eZDZa', 1
FROM `Role` r WHERE r.role_name = 'Administrator'
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), group_id = VALUES(group_id),
    name = VALUES(name), password_hash = VALUES(password_hash), is_active = 1;

INSERT INTO `Person` (role_id, group_id, name, email, password_hash, is_active)
SELECT r.role_id, NULL, 'Pawthways Demo Coordinator', 'coordinator.demo@pawthways.test', '$2y$10$g2zEkhlB5rN8sne87ODlfezrYYHwsQVHRLTkUsuiAn0EdJe7eZDZa', 1
FROM `Role` r WHERE r.role_name = 'Coordinator'
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), group_id = VALUES(group_id),
    name = VALUES(name), password_hash = VALUES(password_hash), is_active = 1;

INSERT INTO `Person` (role_id, group_id, name, email, password_hash, is_active)
SELECT r.role_id, g.group_id, 'Pawthways Demo Volunteer North', 'volunteer.north@pawthways.test', '$2y$10$g2zEkhlB5rN8sne87ODlfezrYYHwsQVHRLTkUsuiAn0EdJe7eZDZa', 1
FROM `Role` r CROSS JOIN `RescueGroup` g
WHERE r.role_name = 'Volunteer' AND g.group_name = 'Pawthways Demo Rescue North'
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), group_id = VALUES(group_id),
    name = VALUES(name), password_hash = VALUES(password_hash), is_active = 1;

INSERT INTO `Person` (role_id, group_id, name, email, password_hash, is_active)
SELECT r.role_id, g.group_id, 'Pawthways Demo Volunteer South', 'volunteer.south@pawthways.test', '$2y$10$g2zEkhlB5rN8sne87ODlfezrYYHwsQVHRLTkUsuiAn0EdJe7eZDZa', 1
FROM `Role` r CROSS JOIN `RescueGroup` g
WHERE r.role_name = 'Volunteer' AND g.group_name = 'Pawthways Demo Rescue South'
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id), group_id = VALUES(group_id),
    name = VALUES(name), password_hash = VALUES(password_hash), is_active = 1;

DROP TEMPORARY TABLE IF EXISTS `pawthways_demo_numbers`;
CREATE TEMPORARY TABLE `pawthways_demo_numbers` (n SMALLINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=MEMORY;
INSERT INTO `pawthways_demo_numbers` (n) VALUES
(1),
(2),
(3),
(4),
(5),
(6),
(7),
(8),
(9),
(10),
(11),
(12),
(13),
(14),
(15),
(16),
(17),
(18),
(19),
(20),
(21),
(22),
(23),
(24),
(25),
(26),
(27),
(28),
(29),
(30),
(31),
(32),
(33),
(34),
(35),
(36),
(37),
(38),
(39),
(40),
(41),
(42),
(43),
(44),
(45),
(46),
(47),
(48),
(49),
(50),
(51),
(52),
(53),
(54),
(55),
(56),
(57),
(58),
(59),
(60),
(61),
(62),
(63),
(64),
(65),
(66),
(67),
(68),
(69),
(70),
(71),
(72),
(73),
(74),
(75),
(76),
(77),
(78),
(79),
(80),
(81),
(82),
(83),
(84),
(85),
(86),
(87),
(88),
(89),
(90),
(91),
(92),
(93),
(94),
(95),
(96),
(97),
(98),
(99),
(100);

START TRANSACTION;

DELETE f FROM `mart_fact_closed_case` f
JOIN `RescueCase` c ON c.case_id = f.case_id
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %';

DELETE al FROM `AuditLog` al
JOIN `RescueCase` c ON c.case_id = al.case_id
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %';
DELETE cu FROM `CaseUpdate` cu
JOIN `RescueCase` c ON c.case_id = cu.case_id
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %';
DELETE a FROM `Assignment` a
JOIN `RescueCase` c ON c.case_id = a.case_id
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %';
DELETE FROM `RescueCase`
WHERE reporter_name LIKE 'Pawthways Demo Reporter %';

INSERT INTO `RescueCase`
    (reporter_person_id, reviewer_person_id, animal_type, description,
     sighting_time, approximate_area, exact_location, urgency, case_status,
     rejection_reason, outcome, created_at, closed_at, reporter_name, reporter_contact)
SELECT
    NULL,
    CASE WHEN MOD(n.n, 7) = 0 THEN NULL ELSE
        (SELECT p.person_id FROM `Person` p JOIN `Role` r ON r.role_id = p.role_id
         WHERE r.role_name = 'Coordinator' AND p.email = 'coordinator.demo@pawthways.test' LIMIT 1)
    END,
    CASE MOD(n.n, 6)
        WHEN 0 THEN 'Dog' WHEN 1 THEN 'Cat' WHEN 2 THEN 'Bird'
        WHEN 3 THEN 'Reptile' WHEN 4 THEN 'Small mammal' ELSE 'Other'
    END,
    CONCAT('Synthetic demonstration rescue report ', LPAD(n.n, 3, '0'), '. No real person or animal is represented.'),
    DATE_SUB(DATE_SUB(NOW(), INTERVAL (110 - n.n) DAY), INTERVAL 1 DAY),
    CASE MOD(n.n, 10)
        WHEN 0 THEN 'Buhangin' WHEN 1 THEN 'Matina' WHEN 2 THEN 'Agdao'
        WHEN 3 THEN 'Tugbok' WHEN 4 THEN 'Toril' WHEN 5 THEN 'Poblacion'
        WHEN 6 THEN 'Maa' WHEN 7 THEN 'Obrero' WHEN 8 THEN 'Talomo' ELSE 'Bajada'
    END,
    CONCAT('Synthetic location in ', CASE MOD(n.n, 10)
        WHEN 0 THEN 'Buhangin' WHEN 1 THEN 'Matina' WHEN 2 THEN 'Agdao'
        WHEN 3 THEN 'Tugbok' WHEN 4 THEN 'Toril' WHEN 5 THEN 'Poblacion'
        WHEN 6 THEN 'Maa' WHEN 7 THEN 'Obrero' WHEN 8 THEN 'Talomo' ELSE 'Bajada'
    END, ', Davao City'),
    CASE MOD(n.n, 4) WHEN 0 THEN 'Critical' WHEN 1 THEN 'High' WHEN 2 THEN 'Medium' ELSE 'Low' END,
    CASE MOD(n.n, 7)
        WHEN 0 THEN 'Submitted' WHEN 1 THEN 'Verified' WHEN 2 THEN 'Rejected'
        WHEN 3 THEN 'Claimed' WHEN 4 THEN 'Assigned' WHEN 5 THEN 'Picked Up' ELSE 'Closed'
    END,
    CASE WHEN MOD(n.n, 7) = 2 THEN 'Synthetic rejection reason for demonstration.' ELSE NULL END,
    CASE WHEN MOD(n.n, 7) = 6 THEN
        CASE MOD(n.n, 4) WHEN 0 THEN 'Reunited with owner' WHEN 1 THEN 'Placed in foster care'
            WHEN 2 THEN 'Transferred to shelter' ELSE 'Unable to locate' END
        ELSE NULL END,
    DATE_SUB(NOW(), INTERVAL (110 - n.n) DAY),
    CASE WHEN MOD(n.n, 7) = 6 THEN DATE_ADD(DATE_SUB(NOW(), INTERVAL (110 - n.n) DAY), INTERVAL 5 DAY) ELSE NULL END,
    CONCAT('Pawthways Demo Reporter ', LPAD(n.n, 3, '0')),
    CONCAT('09XX-000-', LPAD(n.n, 4, '0'))
FROM `pawthways_demo_numbers` n;

INSERT INTO `Assignment`
    (case_id, group_id, assigned_by_person_id, volunteer_person_id,
     assignment_status, assigned_at, ended_at)
SELECT c.case_id, g.group_id, coordinator.person_id,
       CASE WHEN c.case_status = 'Claimed' THEN NULL ELSE volunteer.person_id END,
       CASE WHEN c.case_status = 'Claimed' THEN 'Claimed'
            WHEN c.case_status = 'Closed' THEN 'Completed' ELSE 'Active' END,
       DATE_ADD(c.created_at, INTERVAL 2 DAY),
       CASE WHEN c.case_status = 'Closed' THEN c.closed_at ELSE NULL END
FROM `RescueCase` c
JOIN `Person` coordinator ON coordinator.email = 'coordinator.demo@pawthways.test'
JOIN `RescueGroup` g ON g.group_name = CASE
    WHEN MOD(CAST(SUBSTRING_INDEX(c.reporter_name, ' ', -1) AS UNSIGNED), 2) = 0
    THEN 'Pawthways Demo Rescue North' ELSE 'Pawthways Demo Rescue South' END
LEFT JOIN `Person` volunteer ON volunteer.group_id = g.group_id
    AND volunteer.email = CASE WHEN g.group_name = 'Pawthways Demo Rescue North'
        THEN 'volunteer.north@pawthways.test' ELSE 'volunteer.south@pawthways.test' END
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %'
  AND c.case_status IN ('Claimed', 'Assigned', 'Picked Up', 'Closed');

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, NULL, NULL, 'Submitted', 'Synthetic seed: report submitted.', c.created_at
FROM `RescueCase` c WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %';

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, coordinator.person_id, 'Submitted', 'Verified', 'Synthetic seed: report reviewed and verified.', DATE_ADD(c.created_at, INTERVAL 1 DAY)
FROM `RescueCase` c JOIN `Person` coordinator ON coordinator.email = 'coordinator.demo@pawthways.test'
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %'
  AND c.case_status IN ('Verified', 'Claimed', 'Assigned', 'Picked Up', 'Closed');

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, coordinator.person_id, 'Submitted', 'Rejected', c.rejection_reason, DATE_ADD(c.created_at, INTERVAL 1 DAY)
FROM `RescueCase` c JOIN `Person` coordinator ON coordinator.email = 'coordinator.demo@pawthways.test'
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %' AND c.case_status = 'Rejected';

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, coordinator.person_id, 'Verified', 'Claimed', 'Synthetic seed: case claimed by a rescue group.', DATE_ADD(c.created_at, INTERVAL 2 DAY)
FROM `RescueCase` c JOIN `Person` coordinator ON coordinator.email = 'coordinator.demo@pawthways.test'
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %'
  AND c.case_status IN ('Claimed', 'Assigned', 'Picked Up', 'Closed');

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, coordinator.person_id, 'Claimed', 'Assigned', 'Synthetic seed: volunteer assigned.', DATE_ADD(c.created_at, INTERVAL 3 DAY)
FROM `RescueCase` c JOIN `Person` coordinator ON coordinator.email = 'coordinator.demo@pawthways.test'
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %'
  AND c.case_status IN ('Assigned', 'Picked Up', 'Closed');

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, volunteer.person_id, 'Assigned', 'Picked Up', 'Synthetic seed: animal pickup recorded.', DATE_ADD(c.created_at, INTERVAL 4 DAY)
FROM `RescueCase` c
JOIN `RescueGroup` g ON g.group_name = CASE
    WHEN MOD(CAST(SUBSTRING_INDEX(c.reporter_name, ' ', -1) AS UNSIGNED), 2) = 0
    THEN 'Pawthways Demo Rescue North' ELSE 'Pawthways Demo Rescue South' END
JOIN `Person` volunteer ON volunteer.group_id = g.group_id
    AND volunteer.email = CASE WHEN g.group_name = 'Pawthways Demo Rescue North'
        THEN 'volunteer.north@pawthways.test' ELSE 'volunteer.south@pawthways.test' END
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %'
  AND c.case_status IN ('Picked Up', 'Closed');

INSERT INTO `CaseUpdate` (case_id, changed_by_person_id, old_status, new_status, note, changed_at)
SELECT c.case_id, volunteer.person_id, 'Picked Up', 'Closed', c.outcome, c.closed_at
FROM `RescueCase` c
JOIN `RescueGroup` g ON g.group_name = CASE
    WHEN MOD(CAST(SUBSTRING_INDEX(c.reporter_name, ' ', -1) AS UNSIGNED), 2) = 0
    THEN 'Pawthways Demo Rescue North' ELSE 'Pawthways Demo Rescue South' END
JOIN `Person` volunteer ON volunteer.group_id = g.group_id
    AND volunteer.email = CASE WHEN g.group_name = 'Pawthways Demo Rescue North'
        THEN 'volunteer.north@pawthways.test' ELSE 'volunteer.south@pawthways.test' END
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %' AND c.case_status = 'Closed';

INSERT INTO `AuditLog` (case_id, person_id, action, details, occurred_at)
SELECT u.case_id, u.changed_by_person_id, 'Case status update',
       CONCAT('Synthetic seed: ', COALESCE(u.old_status, 'New'), ' -> ', u.new_status,
              CASE WHEN u.note IS NULL OR u.note = '' THEN '' ELSE CONCAT('; ', u.note) END),
       u.changed_at
FROM `CaseUpdate` u JOIN `RescueCase` c ON c.case_id = u.case_id
WHERE c.reporter_name LIKE 'Pawthways Demo Reporter %';

COMMIT;
DROP TEMPORARY TABLE IF EXISTS `pawthways_demo_numbers`;