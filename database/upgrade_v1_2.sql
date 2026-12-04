-- =====================================================================
--  BloodBank  -  UPGRADE from version 1.1 to version 1.2   (keeps all your data)
--
--  What is new in 1.2
--    1. Gender: only Male and Female
--    2. Donors rest after a donation (90 days men / 120 days women) and become
--       Available again by themselves; the donor confirms the date in a pop-up
--    3. Blood banks and hospitals with blood stock (new tables blood_centres, blood_stock)
--    4. A blood request can name the blood bank it asked (blood_requests.centre_id)
--
--  HOW TO USE (phpMyAdmin):
--    1. Click the database "bloodbank" on the left   (do NOT import the big
--       bloodbank.sql: that would delete the accounts your team created)
--    2. Click "SQL", paste this whole file, click "Go"
--    3. Run it only ONCE.
--
--  Starting from zero instead?  Import database/bloodbank.sql (it already contains everything).
-- =====================================================================

USE bloodbank;

-- 1. Gender: only Male / Female.
--    (If somebody was saved as 'Other', that account is changed to 'Male'. Edit it in Admin > Donors if needed.)
UPDATE donors SET gender = 'Male' WHERE gender = 'Other';
ALTER TABLE donors MODIFY gender ENUM('Male','Female') NOT NULL;

-- 2. Rest time after a donation
ALTER TABLE donors
    ADD COLUMN unavailable_until DATE NULL AFTER is_available,
    ADD KEY idx_donor_wait (unavailable_until);

ALTER TABLE donations
    ADD COLUMN donor_confirmed TINYINT(1) NOT NULL DEFAULT 0 AFTER notes;
UPDATE donations SET donor_confirmed = 1;      -- old donations need no confirmation pop-up

-- 3. Blood banks, hospitals and their stock
CREATE TABLE blood_centres (
    centre_id    INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    centre_name  VARCHAR(150)      NOT NULL,
    centre_type  ENUM('Blood Bank','Hospital') NOT NULL DEFAULT 'Blood Bank',
    address      VARCHAR(255)      NOT NULL,
    district_id  SMALLINT UNSIGNED NOT NULL,
    area         VARCHAR(100)      NOT NULL,
    phone        VARCHAR(20)       NOT NULL,
    is_active    TINYINT(1)        NOT NULL DEFAULT 1,     -- 0 = hidden from the public
    created_by   INT UNSIGNED      NULL,
    created_at   TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (centre_id),
    UNIQUE KEY uq_centre_name_district (centre_name, district_id),
    KEY idx_centre_search (district_id, is_active),
    CONSTRAINT fk_centre_district FOREIGN KEY (district_id) REFERENCES districts (district_id) ON DELETE RESTRICT,
    CONSTRAINT fk_centre_creator  FOREIGN KEY (created_by)  REFERENCES users (user_id)         ON DELETE SET NULL
) ENGINE=InnoDB;

-- MANY-TO-MANY: one centre has many blood groups, one blood group is stored in many centres.
-- The link table carries its own data: how many bags (units) are in stock.
CREATE TABLE blood_stock (
    centre_id        INT UNSIGNED     NOT NULL,
    blood_group_id   TINYINT UNSIGNED NOT NULL,
    units_available  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (centre_id, blood_group_id),
    KEY idx_stock_group (blood_group_id, units_available),   -- "which centre has O- ?"
    CONSTRAINT chk_stock_units CHECK (units_available <= 999),
    CONSTRAINT fk_stock_centre FOREIGN KEY (centre_id)      REFERENCES blood_centres (centre_id)      ON DELETE CASCADE,
    CONSTRAINT fk_stock_group  FOREIGN KEY (blood_group_id) REFERENCES blood_groups (blood_group_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 4. A request can name the blood bank it asked
ALTER TABLE blood_requests
    ADD COLUMN centre_id INT UNSIGNED NULL AFTER additional_info,
    ADD KEY idx_req_centre (centre_id),
    ADD CONSTRAINT fk_req_centre FOREIGN KEY (centre_id) REFERENCES blood_centres (centre_id) ON DELETE SET NULL;

-- 5. The trigger now also starts the rest time
DROP TRIGGER IF EXISTS trg_donation_update_last_date;

DELIMITER $$
CREATE TRIGGER trg_donation_update_last_date
AFTER INSERT ON donations
FOR EACH ROW
BEGIN
    -- 1) remember the newest donation date
    -- 2) the donor must rest after donating: 90 days (men) or 120 days (women).
    --    While the rest time is running the donor is switched to Unavailable
    --    (BloodBank switches back to Available by itself when the date is over).
    UPDATE donors
       SET unavailable_until = IF(DATE_ADD(NEW.donation_date, INTERVAL IF(gender = 'Female', 120, 90) DAY) > CURDATE(),
                                  DATE_ADD(NEW.donation_date, INTERVAL IF(gender = 'Female', 120, 90) DAY), NULL),
           is_available      = IF(DATE_ADD(NEW.donation_date, INTERVAL IF(gender = 'Female', 120, 90) DAY) > CURDATE(),
                                  0, is_available),
           last_donation_date = NEW.donation_date
     WHERE user_id = NEW.donor_id
       AND (last_donation_date IS NULL OR last_donation_date < NEW.donation_date);
END$$
DELIMITER ;

-- 6. View used by the public Blood Banks page
DROP VIEW IF EXISTS v_centre_stock;

CREATE VIEW v_centre_stock AS
SELECT  c.centre_id, c.centre_name, c.centre_type, c.address, c.area, c.phone,
        di.district_id, di.district_name,
        bg.blood_group_id, bg.group_name,
        s.units_available, s.updated_at
FROM    blood_centres c
JOIN    districts di    ON di.district_id    = c.district_id
JOIN    blood_stock s   ON s.centre_id       = c.centre_id
JOIN    blood_groups bg ON bg.blood_group_id = s.blood_group_id
WHERE   c.is_active = 1 AND s.units_available > 0;

-- 7. Donors who gave blood recently start resting now
UPDATE donors
   SET unavailable_until = DATE_ADD(last_donation_date, INTERVAL IF(gender = 'Female', 120, 90) DAY),
       is_available      = 0
 WHERE last_donation_date IS NOT NULL
   AND DATE_ADD(last_donation_date, INTERVAL IF(gender = 'Female', 120, 90) DAY) > CURDATE();

-- 8. Sample blood banks (made-up places, so the new page is not empty). Delete them in Admin > Blood banks (hide) if you do not want them.
INSERT INTO blood_centres (centre_name, centre_type, address, district_id, area, phone, created_by) VALUES
('Dhaka Central Blood Bank',        'Blood Bank', 'Road 7, Dhanmondi',               (SELECT district_id FROM districts WHERE district_name='Dhaka'),      'Dhanmondi',  '01700000101', 1),
('Mirpur Community Hospital',       'Hospital',   'Section 10, Mirpur',              (SELECT district_id FROM districts WHERE district_name='Dhaka'),      'Mirpur',     '01700000102', 1),
('Uttara Lifeline Blood Bank',      'Blood Bank', 'Sector 4, Uttara',                (SELECT district_id FROM districts WHERE district_name='Dhaka'),      'Uttara',     '01700000103', 1),
('Chattogram Port City Blood Bank', 'Blood Bank', 'GEC Circle, Panchlaish',          (SELECT district_id FROM districts WHERE district_name='Chattogram'), 'Panchlaish', '01700000104', 1),
('Sylhet Valley Hospital',          'Hospital',   'Zindabazar Main Road',            (SELECT district_id FROM districts WHERE district_name='Sylhet'),     'Zindabazar', '01700000105', 1),
('Rajshahi Care Blood Bank',        'Blood Bank', 'Station Road, Boalia',            (SELECT district_id FROM districts WHERE district_name='Rajshahi'),   'Boalia',     '01700000106', 1);
INSERT INTO blood_stock (centre_id, blood_group_id, units_available) VALUES
(1,1,14),(1,2,3),(1,3,11),(1,4,2),(1,5,5),(1,6,0),(1,7,20),(1,8,4),
(2,1,6),(2,2,0),(2,3,8),(2,4,0),(2,5,2),(2,6,0),(2,7,9),(2,8,1),
(3,1,9),(3,2,1),(3,3,7),(3,4,0),(3,5,3),(3,6,1),(3,7,12),(3,8,0),
(4,1,10),(4,2,0),(4,3,13),(4,4,2),(4,5,4),(4,6,0),(4,7,15),(4,8,2),
(5,1,4),(5,2,0),(5,3,5),(5,4,0),(5,5,1),(5,6,0),(5,7,6),(5,8,0),
(6,1,7),(6,2,1),(6,3,4),(6,4,0),(6,5,0),(6,6,0),(6,7,8),(6,8,1);

-- =====================================================================
--  END OF UPGRADE
-- =====================================================================
