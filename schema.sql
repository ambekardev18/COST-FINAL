
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `event_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `event_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(100) NOT NULL DEFAULT 'System',
  `user_email` varchar(100) DEFAULT NULL,
  `log_type` enum('activity','audit','login','security') NOT NULL,
  `action` varchar(100) NOT NULL,
  `module` varchar(50) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `status` enum('success','failed','warning') NOT NULL DEFAULT 'success',
  `severity` enum('low','medium','high','critical') DEFAULT NULL,
  `score` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_log_type` (`log_type`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=248 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_batch_year`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_batch_year` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admission_year` varchar(20) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_expense_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_expense_group` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_name` varchar(255) NOT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_eg_parent` (`parent_id`),
  CONSTRAINT `fk_eg_parent` FOREIGN KEY (`parent_id`) REFERENCES `mst_expense_group` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_expense_head`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_expense_head` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `financial_year_id` int(11) NOT NULL,
  `expense_group_id` int(11) DEFAULT NULL,
  `expense_head` varchar(255) NOT NULL,
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_expense_financial_year` (`financial_year_id`),
  KEY `fk_eh_group` (`expense_group_id`),
  CONSTRAINT `fk_eh_group` FOREIGN KEY (`expense_group_id`) REFERENCES `mst_expense_group` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_expense_financial_year` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `financial_year_id` int(11) NOT NULL,
  `expense_head_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_mst_expenses_financial_year` (`financial_year_id`),
  KEY `fk_mst_expenses_expense_head` (`expense_head_id`),
  CONSTRAINT `fk_mst_expenses_expense_head` FOREIGN KEY (`expense_head_id`) REFERENCES `mst_expense_head` (`id`),
  CONSTRAINT `fk_mst_expenses_financial_year` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_financial_year`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_financial_year` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `finance_year` varchar(20) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_finance_year` (`finance_year`),
  KEY `idx_active` (`active`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_program`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_program` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_id` int(11) NOT NULL,
  `program_name` varchar(200) NOT NULL,
  `short_name` varchar(50) DEFAULT NULL,
  `program_type` varchar(50) DEFAULT NULL,
  `is_frc` tinyint(1) NOT NULL DEFAULT 0,
  `duration` int(11) DEFAULT NULL,
  `semesters` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_program_school` (`school_id`),
  CONSTRAINT `fk_program_school` FOREIGN KEY (`school_id`) REFERENCES `mst_school` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=37 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_program_batch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_program_batch` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_count` int(11) NOT NULL DEFAULT 0,
  `program_id` int(11) NOT NULL,
  `admission_year_id` int(11) NOT NULL,
  `financial_year_id` int(11) NOT NULL,
  `fees` decimal(12,2) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_program_batch_program` (`program_id`),
  KEY `fk_program_batch_admission_year` (`admission_year_id`),
  KEY `fk_program_batch_financial_year` (`financial_year_id`),
  CONSTRAINT `fk_program_batch_admission_year` FOREIGN KEY (`admission_year_id`) REFERENCES `mst_batch_year` (`id`),
  CONSTRAINT `fk_program_batch_financial_year` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`),
  CONSTRAINT `fk_program_batch_program` FOREIGN KEY (`program_id`) REFERENCES `mst_program` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_school`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_school` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_name` varchar(200) NOT NULL,
  `short_name` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_school_program`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_school_program` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_id` int(11) NOT NULL,
  `financial_year_id` int(11) NOT NULL,
  `program_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_school_program_school` (`school_id`),
  KEY `fk_school_program_financial_year` (`financial_year_id`),
  KEY `fk_school_program_program` (`program_id`),
  CONSTRAINT `fk_school_program_financial_year` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`),
  CONSTRAINT `fk_school_program_program` FOREIGN KEY (`program_id`) REFERENCES `mst_program` (`id`),
  CONSTRAINT `fk_school_program_school` FOREIGN KEY (`school_id`) REFERENCES `mst_school` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mst_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `mst_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'admin',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trn_area_bifurcation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trn_area_bifurcation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `financial_year_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `area_percentage` decimal(5,2) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_area_bifurcation` (`financial_year_id`,`school_id`),
  KEY `fk_area_bifurcation_fy` (`financial_year_id`),
  KEY `fk_area_bifurcation_school` (`school_id`),
  CONSTRAINT `fk_area_bifurcation_fy` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`),
  CONSTRAINT `fk_area_bifurcation_school` FOREIGN KEY (`school_id`) REFERENCES `mst_school` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trn_expense_program`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trn_expense_program` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `program_id` int(11) NOT NULL,
  `financial_year_id` int(11) NOT NULL,
  `expense_head_id` int(11) NOT NULL,
  `expense_item` varchar(255) DEFAULT NULL,
  `allocation_type` varchar(20) NOT NULL DEFAULT 'Student-wise',
  `expense_date` date NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `program_id` (`program_id`),
  KEY `financial_year_id` (`financial_year_id`),
  KEY `expense_head_id` (`expense_head_id`),
  CONSTRAINT `trn_expense_program_ibfk_1` FOREIGN KEY (`program_id`) REFERENCES `mst_program` (`id`),
  CONSTRAINT `trn_expense_program_ibfk_2` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`),
  CONSTRAINT `trn_expense_program_ibfk_3` FOREIGN KEY (`expense_head_id`) REFERENCES `mst_expense_head` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trn_expense_school`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trn_expense_school` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `school_id` int(11) NOT NULL,
  `financial_year_id` int(11) NOT NULL,
  `expense_head_id` int(11) NOT NULL,
  `expense_item` varchar(255) DEFAULT NULL,
  `allocation_type` varchar(20) NOT NULL DEFAULT 'Student-wise',
  `expense_date` date NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `school_id` (`school_id`),
  KEY `financial_year_id` (`financial_year_id`),
  KEY `expense_head_id` (`expense_head_id`),
  CONSTRAINT `trn_expense_school_ibfk_1` FOREIGN KEY (`school_id`) REFERENCES `mst_school` (`id`),
  CONSTRAINT `trn_expense_school_ibfk_2` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`),
  CONSTRAINT `trn_expense_school_ibfk_3` FOREIGN KEY (`expense_head_id`) REFERENCES `mst_expense_head` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `trn_expense_university`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trn_expense_university` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `financial_year_id` int(11) NOT NULL,
  `expense_head_id` int(11) NOT NULL,
  `expense_item` varchar(255) DEFAULT NULL,
  `allocation_type` varchar(20) NOT NULL DEFAULT 'Student-wise',
  `expense_date` date NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `financial_year_id` (`financial_year_id`),
  KEY `expense_head_id` (`expense_head_id`),
  CONSTRAINT `trn_expense_university_ibfk_1` FOREIGN KEY (`financial_year_id`) REFERENCES `mst_financial_year` (`id`),
  CONSTRAINT `trn_expense_university_ibfk_2` FOREIGN KEY (`expense_head_id`) REFERENCES `mst_expense_head` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

