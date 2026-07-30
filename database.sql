-- ============================================================
--  School & Program Management System
--  Database Schema + Sample Data
--  Engine: InnoDB | Charset: utf8mb4_unicode_ci
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE            = 'NO_AUTO_VALUE_ON_ZERO';
SET time_zone           = '+05:30';

-- ------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS `ucms`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `ucms`;

-- ------------------------------------------------------------
-- Table: mst_school
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `mst_school`;
CREATE TABLE `mst_school` (
    `id`          INT(11)       NOT NULL AUTO_INCREMENT,
    `school_name` VARCHAR(200)  NOT NULL,
    `short_name`  VARCHAR(50)   NOT NULL,
    `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `active`      TINYINT(1)    NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_school_name` (`school_name`),
    KEY `idx_school_active` (`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Table: mst_program
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `mst_program`;
CREATE TABLE `mst_program` (
    `id`           INT(11)           NOT NULL AUTO_INCREMENT,
    `school_id`    INT(11)           NOT NULL,
    `program_name` VARCHAR(200)      NOT NULL,
    `short_name`   VARCHAR(50)       NULL,
    `program_type` VARCHAR(50)       NULL,
    `duration`     INT(11)           NULL,
    `semesters`    INT(11)           NULL,
    `created_at`   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `active`       TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `idx_program_school`  (`school_id`),
    KEY `idx_program_active`  (`active`),
    KEY `idx_program_type`    (`program_type`),
    CONSTRAINT `fk_program_school`
        FOREIGN KEY (`school_id`) REFERENCES `mst_school` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- Sample Data â€” mst_school
-- ------------------------------------------------------------
INSERT INTO `mst_school` (`school_name`, `short_name`) VALUES
('School of Engineering & Technology', 'SET'),
('School of Management Studies',       'SMS'),
('School of Computer Science',         'SCS'),
('School of Science & Mathematics',    'SSM'),
('School of Arts & Humanities',        'SAH');

-- ------------------------------------------------------------
-- Sample Data â€” mst_program
-- ------------------------------------------------------------
INSERT INTO `mst_program` (`school_id`, `program_name`, `short_name`, `program_type`, `duration`, `semesters`) VALUES
(1, 'Bachelor of Technology - Computer Engineering',   'B.Tech CE',   'UG',          4, 8),
(1, 'Bachelor of Technology - Mechanical Engineering', 'B.Tech ME',   'UG',          4, 8),
(1, 'Master of Technology - Computer Science',         'M.Tech CS',   'PG',          2, 4),
(1, 'Diploma in Civil Engineering',                    'Dip. Civil',  'Diploma',     3, 6),
(2, 'Master of Business Administration',               'MBA',         'PG',          2, 4),
(2, 'Bachelor of Business Administration',             'BBA',         'UG',          3, 6),
(2, 'Post Graduate Diploma in Management',             'PGDM',        'Diploma',     1, 2),
(3, 'Bachelor of Computer Applications',               'BCA',         'UG',          3, 6),
(3, 'Master of Computer Applications',                 'MCA',         'PG',          2, 4),
(3, 'Certificate in Web Development',                  'Cert. Web',   'Certificate', 1, 2),
(4, 'Bachelor of Science - Mathematics',               'B.Sc Math',   'UG',          3, 6),
(4, 'Bachelor of Science - Physics',                   'B.Sc Phy',    'UG',          3, 6),
(5, 'Bachelor of Arts - English',                      'B.A English', 'UG',          3, 6),
(5, 'Doctor of Philosophy - Literature',               'PhD Lit',     'PhD',         4, 0);
