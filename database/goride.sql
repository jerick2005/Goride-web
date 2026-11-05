-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: goride
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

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

--
-- Current Database: `goride`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `goride` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;

USE `goride`;

--
-- Table structure for table `admin_notifications`
--

DROP TABLE IF EXISTS `admin_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','danger') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=36 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_notifications`
--

LOCK TABLES `admin_notifications` WRITE;
/*!40000 ALTER TABLE `admin_notifications` DISABLE KEYS */;
INSERT INTO `admin_notifications` VALUES (1,'New User Registration','5 new passengers registered today','info',1,'2025-11-18 10:48:01'),(2,'Ride Completed','15 rides were completed in the last hour','success',1,'2025-11-18 10:48:01'),(3,'Driver Approval Needed','3 new drivers are waiting for approval','warning',1,'2025-11-18 10:48:01'),(4,'System Update','Scheduled maintenance tonight at 2:00 AM','info',1,'2025-11-18 10:48:01'),(5,'Payment Issue','1 payment failed and needs review','danger',1,'2025-11-18 10:48:01'),(6,'Driver Restricted','Driver John Doe has been restricted until Dec 1, 2025','warning',1,'2025-11-30 17:20:44'),(7,'Driver Unrestricted','Driver John Doe has been unrestricted and can now access their account','success',1,'2025-11-30 17:21:32'),(8,'User Restricted','User jerick ara has been restricted until Dec 1, 2025','warning',1,'2025-11-30 17:21:57'),(9,'User Unrestricted','User jerick ara has been unrestricted and can now access their account','success',1,'2025-11-30 17:22:31'),(10,'Driver Restricted','Driver jerick ara has been restricted until Dec 1, 2025','warning',1,'2025-11-30 17:23:59'),(11,'Driver Unrestricted','Driver jerick ara has been unrestricted and can now access their account','success',1,'2025-11-30 17:36:57'),(12,'User Restricted','User jerick aradilla has been restricted until Dec 1, 2025','warning',1,'2025-11-30 17:37:16'),(13,'User Unrestricted','User jerick aradilla has been unrestricted and can now access their account','success',1,'2025-11-30 17:37:21'),(14,'User Restricted','User Jerick ara has been restricted until Dec 1, 2025','warning',1,'2025-11-30 17:37:51'),(15,'User Unrestricted','User Jerick ara has been unrestricted and can now access their account','success',1,'2025-11-30 17:38:14'),(16,'User Restricted','User Nielchie juarize has been restricted until Dec 1, 2025','warning',1,'2025-11-30 17:38:27'),(17,'User Unrestricted','User Nielchie juarize has been unrestricted and can now access their account','success',1,'2025-11-30 17:39:05'),(18,'New Report Submitted','A new report has been submitted by a passenger','info',1,'2025-12-06 06:42:52'),(19,'Report Updated','Report #1 status changed to Resolved','success',1,'2025-12-06 06:43:54'),(20,'New Report Submitted','A new report has been submitted by a passenger','info',1,'2025-12-06 06:44:22'),(21,'New Report Submitted','A new report has been submitted by a passenger','info',1,'2025-12-06 06:46:00'),(22,'Report Updated','Report #3 status changed to Under_review','info',1,'2025-12-06 07:19:41'),(23,'Report Updated','Report #5 status changed to Resolved','success',1,'2025-12-06 07:50:04'),(24,'New Report Submitted','A new report (#9) has been submitted by a passenger','info',1,'2025-12-06 08:10:40'),(25,'New Driver Report','A new report has been submitted against driver ID: 2','warning',1,'2025-12-06 09:57:58'),(26,'New Report Submitted','A new report (#10) has been submitted by a passenger','info',1,'2025-12-06 09:57:58'),(27,'New Driver Report','A new report has been submitted against driver ID: 2','warning',1,'2025-12-06 10:00:17'),(28,'New Report Submitted','A new report (#11) has been submitted by a passenger','info',1,'2025-12-06 10:00:17'),(29,'New Report Submitted','A new report (#12) has been submitted by a driver','info',1,'2025-12-06 10:00:50'),(30,'Report Updated','Report #12 status changed to Resolved','success',1,'2025-12-06 10:04:01'),(31,'New Driver Report','A new report (#13) has been submitted by a driver against a passenger','info',1,'2025-12-06 10:20:26'),(32,'Report Updated','Report #13 status changed to Under_review','info',1,'2025-12-06 10:20:54');
/*!40000 ALTER TABLE `admin_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `fname` varchar(255) NOT NULL,
  `lname` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `admin_role` enum('super_admin','support_admin','fleet_manager') DEFAULT 'support_admin',
  `permissions` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admins`
--

LOCK TABLES `admins` WRITE;
/*!40000 ALTER TABLE `admins` DISABLE KEYS */;
INSERT INTO `admins` VALUES (1,'GoRide','Admin','admin@goride.com',NULL,NULL,'$2y$10$KCC83NI3dqqX4N5LDScZPOiue/FAEi2dZg0VjAtrPpAMuB2EJD1am','super_admin','all',1,NULL,'2025-10-10 01:26:50','2026-11-05 15:55:08');
/*!40000 ALTER TABLE `admins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `driver_notifications`
--

DROP TABLE IF EXISTS `driver_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `driver_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','danger') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_driver_notifications` (`driver_id`,`is_read`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=85 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `driver_notifications`
--

LOCK TABLES `driver_notifications` WRITE;
/*!40000 ALTER TABLE `driver_notifications` DISABLE KEYS */;
INSERT INTO `driver_notifications` VALUES (1,2,'Report Submitted','Your report #12 has been submitted successfully. Our team will review it shortly.','success',1,'2025-12-06 10:00:50'),(2,1,'Welcome to GoRide!','Your driver account has been activated successfully.','success',1,'2025-12-05 00:00:00'),(3,1,'New Report Status','Your report #3 has been updated to \"Under Review\"','info',1,'2025-12-06 01:30:00'),(4,1,'Important Announcement','System maintenance scheduled for tonight at 2 AM','warning',1,'2025-12-06 02:15:00'),(5,2,'Welcome to GoRide!','Your driver account has been activated successfully.','success',1,'2025-12-05 00:00:00'),(6,2,'Report Submitted','Your report #5 has been submitted successfully','success',1,'2025-12-06 03:45:00'),(7,2,'Report Submitted','Your report #13 against a passenger has been submitted successfully. Our team will review it shortly.','success',1,'2025-12-06 10:20:26'),(8,2,'Ride Accepted','You have accepted ride #63. Please proceed to pickup location.','success',1,'2025-12-07 13:18:03'),(9,2,'Ride Completed','You have completed ride #63. Thank you for your service!','success',1,'2025-12-07 13:51:55'),(10,2,'Ride Accepted','You have accepted ride #64. Please proceed to pickup location.','success',1,'2025-12-07 13:52:36'),(11,2,'Ride Completed','You have completed ride #64. Thank you for your service!','success',1,'2025-12-07 14:19:42'),(12,2,'Ride Accepted','You have accepted ride #65. Please proceed to pickup location.','success',1,'2025-12-07 14:20:10'),(13,2,'Ride Started','You have started ride #65. Safe driving!','info',1,'2025-12-07 14:23:10'),(14,2,'Ride Completed','You have completed ride #65. Thank you for your service!','success',1,'2025-12-07 14:23:19'),(15,2,'Ride Accepted','You have accepted ride #66. Please proceed to pickup location.','success',1,'2025-12-07 14:30:11'),(16,2,'Ride Started','You have started ride #66. Safe driving!','info',1,'2025-12-07 14:58:33'),(17,2,'Ride Completed','You have completed ride #66. Thank you for your service!','success',1,'2025-12-07 14:58:35'),(18,2,'Ride Accepted','You have accepted ride #69. Please proceed to pickup location.','success',1,'2025-12-07 16:29:17'),(19,2,'Ride Accepted','You have accepted ride #70. Please proceed to pickup location.','success',1,'2025-12-07 16:37:21'),(20,2,'Ride Accepted','You have accepted ride #71. Please proceed to pickup location.','success',1,'2025-12-07 17:03:30'),(21,2,'Ride Accepted','You have accepted ride #72. Please proceed to pickup location.','success',1,'2025-12-07 17:19:02'),(22,2,'Ride Started','You have started ride #72. Please drive safely to the destination.','success',1,'2025-12-07 17:19:13'),(23,2,'Ride Completed','You have completed ride #72. You earned ₱20.00','success',1,'2025-12-07 17:19:19'),(24,1,'Ride Accepted','You have accepted ride #73. Please proceed to pickup location.','success',1,'2025-12-08 23:59:13'),(25,1,'Ride Started','You have started ride #73. Please drive safely to the destination.','success',1,'2025-12-08 23:59:22'),(26,1,'Ride Completed','You have completed ride #73. You earned ₱20.00','success',1,'2025-12-08 23:59:30'),(27,1,'Ride Accepted','You have accepted ride #74. Please proceed to pickup location.','success',1,'2025-12-09 00:00:20'),(28,1,'Ride Started','You have started ride #74. Please drive safely to the destination.','success',1,'2025-12-09 00:00:25'),(29,1,'Ride Completed','You have completed ride #74. You earned ₱50.00','success',1,'2025-12-09 00:00:27'),(30,1,'Ride Accepted','You have accepted ride #75. Please proceed to pickup location.','success',1,'2025-12-09 00:52:15'),(31,1,'Ride Started','You have started ride #75. Please drive safely to the destination.','success',1,'2025-12-09 00:53:07'),(32,1,'Ride Completed','You have completed ride #75. You earned ₱15.00','success',1,'2025-12-09 00:54:24'),(33,1,'Ride Accepted','You have accepted ride #76. Please proceed to pickup location.','success',1,'2025-12-09 00:57:04'),(34,1,'Ride Started','You have started ride #76. Please drive safely to the destination.','success',1,'2025-12-09 01:02:35'),(35,1,'Ride Completed','You have completed ride #76. You earned ₱35.00','success',1,'2025-12-09 01:02:37'),(36,1,'Ride Accepted','You have accepted ride #77. Please proceed to pickup location.','success',1,'2025-12-09 01:26:36'),(37,1,'Ride Started','You have started ride #77. Please drive safely to the destination.','success',1,'2025-12-09 01:51:39'),(38,1,'Ride Completed','You have completed ride #77. You earned ₱35.00','success',1,'2025-12-09 01:51:54'),(39,1,'Ride Accepted','You have accepted ride #78. Please proceed to pickup location.','success',1,'2025-12-09 01:52:31'),(40,1,'Ride Started','You have started ride #78. Please drive safely to the destination.','success',1,'2025-12-09 01:52:45'),(41,1,'Ride Cancelled','You have cancelled ride #78.','warning',1,'2025-12-09 01:52:57'),(42,1,'Ride Accepted','You have accepted ride #79. Please proceed to pickup location.','success',1,'2025-12-09 01:54:59'),(43,1,'Ride Started','You have started ride #79. Please drive safely to the destination.','success',1,'2025-12-09 01:55:41'),(44,1,'Ride Completed','You have completed ride #79. You earned ₱30.00','success',1,'2025-12-09 01:56:36'),(45,1,'Ride Accepted','You have accepted ride #80. Please proceed to pickup location.','success',1,'2025-12-09 02:39:59'),(46,1,'Ride Cancelled','You have cancelled ride #80.','warning',1,'2025-12-09 02:41:02'),(47,1,'Ride Accepted','You have accepted ride #81. Please proceed to pickup location.','success',1,'2025-12-09 02:42:19'),(48,1,'Ride Cancelled','You have cancelled ride #81.','warning',1,'2025-12-09 02:59:08'),(49,1,'Ride Accepted','You have accepted ride #82. Please proceed to pickup location.','success',1,'2025-12-09 03:00:32'),(50,1,'Ride Started','You have started ride #82. Please drive safely to the destination.','success',1,'2025-12-09 03:00:54'),(51,1,'Ride Completed','You have completed ride #82. You earned ₱15.00','success',1,'2025-12-09 03:01:11'),(52,1,'Ride Accepted','You have accepted ride #84. Please proceed to pickup location.','success',1,'2025-12-09 03:26:14'),(53,1,'Ride Started','You have started ride #84. Please drive safely to the destination.','success',1,'2025-12-09 03:26:34'),(54,1,'Ride Completed','You have completed ride #84. You earned ₱40.00','success',1,'2025-12-09 03:26:50'),(55,1,'Ride Accepted','You have accepted ride #85. Please proceed to pickup location.','success',1,'2025-12-09 03:28:04'),(56,1,'Ride Accepted','You have accepted ride #86. Please proceed to pickup location.','success',1,'2025-12-09 03:46:42'),(57,1,'Ride Cancelled','You have cancelled ride #86.','warning',1,'2025-12-09 03:46:52'),(58,1,'Ride Accepted','You have accepted ride #87. Please proceed to pickup location.','success',1,'2025-12-09 03:47:07'),(59,1,'Ride Started','You have started ride #87. Please drive safely to the destination.','success',1,'2025-12-09 03:54:11'),(60,1,'Ride Completed','You have completed ride #87. You earned ₱25.00','success',1,'2025-12-09 03:54:13'),(61,1,'Ride Accepted','You have accepted ride #88. Please proceed to pickup location.','success',1,'2025-12-09 04:08:20'),(62,1,'Ride Started','You have started ride #88. Please drive safely to the destination.','success',1,'2025-12-09 04:08:38'),(63,1,'Ride Cancelled','You have cancelled ride #88.','warning',1,'2025-12-09 04:25:31'),(64,1,'Ride Accepted','You have accepted ride #89. Please proceed to pickup location.','success',1,'2025-12-09 04:32:39'),(65,1,'Ride Started','You have started ride #89. Please drive safely to the destination.','success',1,'2025-12-09 04:32:50'),(66,1,'Ride Completed','You have completed ride #89. You earned ₱35.00','success',1,'2025-12-09 04:33:11'),(67,1,'Ride Accepted','You have accepted ride #90. Please proceed to pickup location.','success',1,'2025-12-09 04:33:51'),(68,1,'Ride Started','You have started ride #90. Please drive safely to the destination.','success',1,'2025-12-09 04:34:08'),(69,1,'Ride Completed','You have completed ride #90. You earned ₱25.00','success',1,'2025-12-09 04:34:23'),(70,2,'Ride Rejected','You have rejected ride #94.','warning',0,'2025-12-10 16:52:39'),(71,2,'Ride Accepted','You have accepted ride #95. Please proceed to pickup location.','success',0,'2025-12-10 16:53:21'),(72,2,'Ride Started','You have started ride #95. Please drive safely to the destination.','success',0,'2025-12-10 16:53:25'),(73,2,'Ride Completed','You have completed ride #95. You earned ₱35.00','success',0,'2025-12-10 16:53:28'),(74,2,'Ride Rejected','You have rejected ride #96.','warning',0,'2025-12-10 16:54:19'),(75,2,'Ride Accepted','You have accepted ride #98. Please proceed to pickup location.','success',0,'2025-12-10 17:16:44'),(76,2,'Ride Cancelled','You have cancelled ride #98.','warning',0,'2025-12-10 17:17:54'),(77,2,'Ride Accepted','You have accepted ride #99. Please proceed to pickup location.','success',0,'2025-12-10 17:42:06'),(78,2,'Ride Cancelled','You have cancelled ride #99.','warning',0,'2025-12-10 17:42:15'),(79,2,'Ride Accepted','You have accepted ride #101. Please proceed to pickup location.','success',0,'2025-12-10 17:43:28'),(80,2,'Ride Cancelled','You have cancelled ride #101.','warning',0,'2025-12-10 17:43:42'),(81,2,'Ride Accepted','You have accepted ride #102. Please proceed to pickup location.','success',0,'2025-12-10 17:55:22'),(82,2,'Ride Cancelled','You have cancelled ride #102.','warning',0,'2025-12-10 17:55:25');
/*!40000 ALTER TABLE `driver_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `driver_preferences`
--

DROP TABLE IF EXISTS `driver_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver_preferences` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `driver_id` int(11) NOT NULL,
  `preference_name` varchar(100) NOT NULL,
  `preference_value` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_driver_preference` (`driver_id`,`preference_name`),
  KEY `idx_driver_id` (`driver_id`),
  CONSTRAINT `driver_preferences_ibfk_1` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`driver_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `driver_preferences`
--

LOCK TABLES `driver_preferences` WRITE;
/*!40000 ALTER TABLE `driver_preferences` DISABLE KEYS */;
/*!40000 ALTER TABLE `driver_preferences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `driver_reports_view`
--

DROP TABLE IF EXISTS `driver_reports_view`;
/*!50001 DROP VIEW IF EXISTS `driver_reports_view`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `driver_reports_view` AS SELECT
 1 AS `report_id`,
  1 AS `related_report_id`,
  1 AS `reporter_id`,
  1 AS `reporter_type`,
  1 AS `reported_user_id`,
  1 AS `reported_user_type`,
  1 AS `report_type`,
  1 AS `report_title`,
  1 AS `report_description`,
  1 AS `evidence_image`,
  1 AS `ride_id`,
  1 AS `report_status`,
  1 AS `admin_response`,
  1 AS `resolved_at`,
  1 AS `resolved_by`,
  1 AS `created_at`,
  1 AS `updated_at`,
  1 AS `reporter_fname`,
  1 AS `reporter_lname`,
  1 AS `reporter_email`,
  1 AS `reported_driver_fname`,
  1 AS `reported_driver_lname`,
  1 AS `reported_driver_email`,
  1 AS `license_number`,
  1 AS `vehicle_plate` */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `driver_vehicles`
--

DROP TABLE IF EXISTS `driver_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `driver_vehicles` (
  `vehicle_id` int(11) NOT NULL AUTO_INCREMENT,
  `driver_id` int(11) NOT NULL,
  `vehicle_type` varchar(50) NOT NULL,
  `vehicle_plate` varchar(20) NOT NULL,
  `vehicle_make` varchar(50) DEFAULT NULL,
  `vehicle_model` varchar(50) DEFAULT NULL,
  `vehicle_year` year(4) DEFAULT NULL,
  `vehicle_color` varchar(30) DEFAULT NULL,
  `insurance_number` varchar(100) DEFAULT NULL,
  `insurance_expiry` date DEFAULT NULL,
  `registration_document` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`vehicle_id`),
  UNIQUE KEY `vehicle_plate` (`vehicle_plate`),
  KEY `driver_id` (`driver_id`),
  CONSTRAINT `driver_vehicles_ibfk_1` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`driver_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `driver_vehicles`
--

LOCK TABLES `driver_vehicles` WRITE;
/*!40000 ALTER TABLE `driver_vehicles` DISABLE KEYS */;
/*!40000 ALTER TABLE `driver_vehicles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `drivers`
--

DROP TABLE IF EXISTS `drivers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `drivers` (
  `driver_id` int(11) NOT NULL AUTO_INCREMENT,
  `fname` varchar(255) NOT NULL,
  `lname` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `license_number` varchar(50) NOT NULL,
  `license_document` varchar(255) DEFAULT NULL,
  `vehicle_type` varchar(50) NOT NULL,
  `vehicle_plate` varchar(20) NOT NULL,
  `is_available` tinyint(1) DEFAULT 0,
  `online_status` tinyint(1) DEFAULT 0,
  `current_location` varchar(255) DEFAULT NULL,
  `rating` decimal(3,2) DEFAULT 5.00,
  `total_rides` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `dark_mode` tinyint(1) DEFAULT 0,
  `total_ratings` int(11) DEFAULT 0,
  `profile_picture` varchar(255) DEFAULT NULL,
  `is_restricted` tinyint(1) DEFAULT 0,
  `restriction_reason` text DEFAULT NULL,
  `restriction_start` datetime DEFAULT NULL,
  `restriction_end` datetime DEFAULT NULL,
  `restricted_by_admin` int(11) DEFAULT NULL,
  PRIMARY KEY (`driver_id`),
  UNIQUE KEY `vehicle_plate` (`vehicle_plate`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `drivers`
--

LOCK TABLES `drivers` WRITE;
/*!40000 ALTER TABLE `drivers` DISABLE KEYS */;
INSERT INTO `drivers` VALUES (1,'nielchie','juarize','nielchie@driver.com','09123456789',NULL,'$2y$10$hFL4OkUiu8b1CBqGJPMRw.rI6N1i4HxKQXc9BZsntBWTbhoOctJRW','PENDING',NULL,'XRM BIG Bike','2233445',0,1,NULL,2.45,39,'2025-09-06 01:23:57','2025-12-09 00:34:51',0,0,'uploads/drivers/driver_1_1763553665.png',0,NULL,NULL,NULL,NULL),(2,'jerick','ara','jerick@driver.com','09987654321',NULL,'$2y$10$X4gpCFqYLn836OQ4Dz6Ho.iMHBcuKujTNw.xrojsZ5Wd2oMe.cc96','PENDING','uploads/drivers/license_2_1764949741.png','','XYZ789',0,1,NULL,3.79,26,'2025-09-08 01:24:44','2026-11-05 15:55:08',0,3,'uploads/drivers/driver_2_1763478237.jfif',0,NULL,NULL,NULL,NULL),(3,'wen','yey','wen1@driver.com',NULL,NULL,'$2y$10$OGYHc3Vh.p87VZ3bxLEM4.IjCn.82Q8dDunVFdODFb2054g9nc8cy','PENDING',NULL,'PENDING','PENDING',0,1,NULL,5.00,0,'2025-12-10 23:38:35','2025-12-10 23:38:47',0,0,NULL,0,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `drivers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fares`
--

DROP TABLE IF EXISTS `fares`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fares` (
  `fare_id` int(11) NOT NULL,
  `from_location` varchar(100) NOT NULL,
  `to_location` varchar(100) NOT NULL,
  `fare_amount` decimal(6,2) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fares`
--

LOCK TABLES `fares` WRITE;
/*!40000 ALTER TABLE `fares` DISABLE KEYS */;
INSERT INTO `fares` VALUES (1,'Jasaan Lower','Punta Gorda',30.00,'2025-10-01 09:33:50'),(2,'Jasaan Lower','San Antonio',25.00,'2025-10-01 09:33:50'),(3,'Jasaan Lower','Jampason',20.00,'2025-10-01 09:33:50'),(4,'Jasaan Lower','Bobontugan',15.00,'2025-10-01 09:33:50'),(5,'Jasaan Lower','Kimaya',15.00,'2025-10-01 09:33:50'),(6,'Jasaan Lower','Solana Upper',30.00,'2025-10-01 09:33:50'),(7,'Jasaan Lower','Solana Lower',25.00,'2025-10-01 09:33:50'),(8,'Jasaan Lower','Aplaya',35.00,'2025-10-01 09:33:50'),(9,'Jasaan Lower','Corrales',50.00,'2025-10-01 09:33:50'),(10,'Jasaan Lower','Danao',40.00,'2025-10-01 09:33:50'),(11,'Jasaan Lower','I.S. Cruz',50.00,'2025-10-01 09:33:50'),(12,'Jasaan Lower','Luz Banzon',25.00,'2025-10-01 09:33:50'),(13,'Jasaan Lower','Natubo',30.00,'2025-10-01 09:33:50'),(14,'Jasaan Lower','San Isidro',35.00,'2025-10-01 09:33:50'),(15,'Jasaan Lower','San Nicolas',35.00,'2025-10-01 09:33:50'),(16,'Jasaan Lower','Upper Jasaan',15.00,'2025-10-01 09:33:50'),(17,'Punta Gorda','Jasaan',25.00,'2025-10-01 09:33:50'),(18,'Punta Gorda','San Antonio',15.00,'2025-10-01 09:33:50'),(19,'Punta Gorda','Jampason',20.00,'2025-10-01 09:33:50'),(20,'Punta Gorda','Bobontugan',25.00,'2025-10-01 09:33:50'),(21,'Punta Gorda','Kimaya',20.00,'2025-10-01 09:33:50'),(22,'Punta Gorda','Solana Upper',40.00,'2025-10-01 09:33:50'),(23,'Punta Gorda','Solana Lower',35.00,'2025-10-01 09:33:50'),(24,'Punta Gorda','Aplaya',45.00,'2025-10-01 09:33:50'),(25,'Punta Gorda','Corrales',50.00,'2025-10-01 09:33:50'),(26,'Punta Gorda','Danao',20.00,'2025-10-01 09:33:50'),(27,'Punta Gorda','I.S. Cruz',35.00,'2025-10-01 09:33:50'),(28,'Punta Gorda','Luz Banzon',35.00,'2025-10-01 09:33:50'),(29,'Punta Gorda','Natubo',45.00,'2025-10-01 09:33:50'),(30,'Punta Gorda','San Isidro',20.00,'2025-10-01 09:33:50'),(31,'Punta Gorda','San Nicolas',35.00,'2025-10-01 09:33:50'),(32,'Punta Gorda','Upper Jasaan',35.00,'2025-10-01 09:33:50'),(33,'San Antonio','Jasaan',20.00,'2025-10-01 09:33:50'),(34,'San Antonio','Punta Gorda',15.00,'2025-10-01 09:33:50'),(35,'San Antonio','Jampason',25.00,'2025-10-01 09:33:50'),(36,'San Antonio','Bobontugan',15.00,'2025-10-01 09:33:50'),(37,'San Antonio','Kimaya',25.00,'2025-10-01 09:33:50'),(38,'San Antonio','Solana Upper',35.00,'2025-10-01 09:33:50'),(39,'San Antonio','Solana Lower',30.00,'2025-10-01 09:33:50'),(40,'San Antonio','Aplaya',40.00,'2025-10-01 09:33:50'),(41,'San Antonio','Corrales',35.00,'2025-10-01 09:33:50'),(42,'San Antonio','Danao',15.00,'2025-10-01 09:33:50'),(43,'San Antonio','I.S. Cruz',35.00,'2025-10-01 09:33:50'),(44,'San Antonio','Luz Banzon',25.00,'2025-10-01 09:33:50'),(45,'San Antonio','Natubo',35.00,'2025-10-01 09:33:50'),(46,'San Antonio','San Isidro',20.00,'2025-10-01 09:33:50'),(47,'San Antonio','San Nicolas',35.00,'2025-10-01 09:33:50'),(48,'San Antonio','Upper Jasaan',30.00,'2025-10-01 09:33:50'),(49,'Jampason','Jasaan',15.00,'2025-10-01 09:33:50'),(50,'Jampason','Punta Gorda',30.00,'2025-10-01 09:33:50'),(51,'Jampason','San Antonio',30.00,'2025-10-01 09:33:50'),(52,'Jampason','Bobontugan',20.00,'2025-10-01 09:33:50'),(53,'Jampason','Kimaya',25.00,'2025-10-01 09:33:50'),(54,'Jampason','Solana Upper',15.00,'2025-10-01 09:33:50'),(55,'Jampason','Solana Lower',15.00,'2025-10-01 09:33:50'),(56,'Jampason','Aplaya',30.00,'2025-10-01 09:33:50'),(57,'Jampason','Corrales',40.00,'2025-10-01 09:33:50'),(58,'Jampason','Danao',45.00,'2025-10-01 09:33:50'),(59,'Jampason','I.S. Cruz',50.00,'2025-10-01 09:33:50'),(60,'Jampason','Luz Banzon',20.00,'2025-10-01 09:33:50'),(61,'Jampason','Natubo',25.00,'2025-10-01 09:33:50'),(62,'Jampason','San Isidro',25.00,'2025-10-01 09:33:50'),(63,'Jampason','San Nicolas',30.00,'2025-10-01 09:33:50'),(64,'Jampason','Upper Jasaan',15.00,'2025-10-01 09:33:50'),(65,'Bobontugan','Jasaan',30.00,'2025-10-01 09:33:50'),(66,'Bobontugan','Punta Gorda',20.00,'2025-10-01 09:33:50'),(67,'Bobontugan','San Antonio',15.00,'2025-10-01 09:33:50'),(68,'Bobontugan','Jampason',30.00,'2025-10-01 09:33:50'),(69,'Bobontugan','Kimaya',15.00,'2025-10-01 09:33:50'),(70,'Bobontugan','Solana Upper',35.00,'2025-10-01 09:33:50'),(71,'Bobontugan','Solana Lower',30.00,'2025-10-01 09:33:50'),(72,'Bobontugan','Aplaya',40.00,'2025-10-01 09:33:50'),(73,'Bobontugan','Corrales',45.00,'2025-10-01 09:33:50'),(74,'Bobontugan','Danao',25.00,'2025-10-01 09:33:50'),(75,'Bobontugan','I.S. Cruz',40.00,'2025-10-01 09:33:50'),(76,'Bobontugan','Luz Banzon',35.00,'2025-10-01 09:33:50'),(77,'Bobontugan','Natubo',35.00,'2025-10-01 09:33:50'),(78,'Bobontugan','San Isidro',25.00,'2025-10-01 09:33:50'),(79,'Bobontugan','San Nicolas',25.00,'2025-10-01 09:33:50'),(80,'Bobontugan','Upper Jasaan',20.00,'2025-10-01 09:33:50'),(81,'Kimaya','Jasaan',25.00,'2025-10-01 09:33:50'),(82,'Kimaya','Punta Gorda',15.00,'2025-10-01 09:33:50'),(83,'Kimaya','San Antonio',15.00,'2025-10-01 09:33:50'),(84,'Kimaya','Jampason',25.00,'2025-10-01 09:33:50'),(85,'Kimaya','Bobontugan',15.00,'2025-10-01 09:33:50'),(86,'Kimaya','Solana Upper',35.00,'2025-10-01 09:33:50'),(87,'Kimaya','Solana Lower',30.00,'2025-10-01 09:33:50'),(88,'Kimaya','Aplaya',40.00,'2025-10-01 09:33:50'),(89,'Kimaya','Corrales',45.00,'2025-10-01 09:33:50'),(90,'Kimaya','Danao',35.00,'2025-10-01 09:33:50'),(91,'Kimaya','I.S. Cruz',45.00,'2025-10-01 09:33:50'),(92,'Kimaya','Luz Banzon',35.00,'2025-10-01 09:33:50'),(93,'Kimaya','Natubo',35.00,'2025-10-01 09:33:50'),(94,'Kimaya','San Isidro',30.00,'2025-10-01 09:33:50'),(95,'Kimaya','San Nicolas',35.00,'2025-10-01 09:33:50'),(96,'Kimaya','Upper Jasaan',25.00,'2025-10-01 09:33:50'),(97,'Solana Upper','Jasaan',25.00,'2025-10-01 09:33:50'),(98,'Solana Upper','Punta Gorda',35.00,'2025-10-01 09:33:50'),(99,'Solana Upper','San Antonio',35.00,'2025-10-01 09:33:50'),(100,'Solana Upper','Jampason',30.00,'2025-10-01 09:33:50'),(101,'Solana Upper','Bobontugan',25.00,'2025-10-01 09:33:50'),(102,'Solana Upper','Kimaya',20.00,'2025-10-01 09:33:50'),(103,'Solana Upper','Solana Lower',15.00,'2025-10-01 09:33:50'),(104,'Solana Upper','Aplaya',35.00,'2025-10-01 09:33:50'),(105,'Solana Upper','Corrales',35.00,'2025-10-01 09:33:50'),(106,'Solana Upper','Danao',50.00,'2025-10-01 09:33:50'),(107,'Solana Upper','I.S. Cruz',50.00,'2025-10-01 09:33:50'),(108,'Solana Upper','Luz Banzon',25.00,'2025-10-01 09:33:50'),(109,'Solana Upper','Natubo',35.00,'2025-10-01 09:33:50'),(110,'Solana Upper','San Isidro',35.00,'2025-10-01 09:33:50'),(111,'Solana Upper','San Nicolas',35.00,'2025-10-01 09:33:50'),(112,'Solana Upper','Upper Jasaan',25.00,'2025-10-01 09:33:50'),(113,'Solana Lower','Jasaan',25.00,'2025-10-01 09:33:50'),(114,'Solana Lower','Punta Gorda',35.00,'2025-10-01 09:33:50'),(115,'Solana Lower','San Antonio',30.00,'2025-10-01 09:33:50'),(116,'Solana Lower','Jampason',15.00,'2025-10-01 09:33:50'),(117,'Solana Lower','Bobontugan',30.00,'2025-10-01 09:33:50'),(118,'Solana Lower','Kimaya',30.00,'2025-10-01 09:33:50'),(119,'Solana Lower','Solana Upper',15.00,'2025-10-01 09:33:50'),(120,'Solana Lower','Aplaya',25.00,'2025-10-01 09:33:50'),(121,'Solana Lower','Corrales',40.00,'2025-10-01 09:33:50'),(122,'Solana Lower','Danao',40.00,'2025-10-01 09:33:50'),(123,'Solana Lower','I.S. Cruz',45.00,'2025-10-01 09:33:50'),(124,'Solana Lower','Luz Banzon',20.00,'2025-10-01 09:33:50'),(125,'Solana Lower','Natubo',30.00,'2025-10-01 09:33:50'),(126,'Solana Lower','San Isidro',30.00,'2025-10-01 09:33:50'),(127,'Solana Lower','San Nicolas',30.00,'2025-10-01 09:33:50'),(128,'Solana Lower','Upper Jasaan',20.00,'2025-10-01 09:33:50'),(129,'Aplaya','Jasaan',35.00,'2025-10-01 09:33:50'),(130,'Aplaya','Punta Gorda',45.00,'2025-10-01 09:33:50'),(131,'Aplaya','San Antonio',40.00,'2025-10-01 09:33:50'),(132,'Aplaya','Jampason',30.00,'2025-10-01 09:33:50'),(133,'Aplaya','Bobontugan',40.00,'2025-10-01 09:33:50'),(134,'Aplaya','Kimaya',40.00,'2025-10-01 09:33:50'),(135,'Aplaya','Solana Upper',35.00,'2025-10-01 09:33:50'),(136,'Aplaya','Solana Lower',25.00,'2025-10-01 09:33:50'),(137,'Aplaya','Corrales',25.00,'2025-10-01 09:33:50'),(138,'Aplaya','Danao',50.00,'2025-10-01 09:33:50'),(139,'Aplaya','I.S. Cruz',30.00,'2025-10-01 09:33:50'),(140,'Aplaya','Luz Banzon',30.00,'2025-10-01 09:33:50'),(141,'Aplaya','Natubo',20.00,'2025-10-01 09:33:50'),(142,'Aplaya','San Isidro',30.00,'2025-10-01 09:33:50'),(143,'Aplaya','San Nicolas',20.00,'2025-10-01 09:33:50'),(144,'Aplaya','Upper Jasaan',30.00,'2025-10-01 09:33:50'),(145,'Corrales','Jasaan',50.00,'2025-10-01 09:33:50'),(146,'Corrales','Punta Gorda',50.00,'2025-10-01 09:33:50'),(147,'Corrales','San Antonio',35.00,'2025-10-01 09:33:50'),(148,'Corrales','Jampason',40.00,'2025-10-01 09:33:50'),(149,'Corrales','Bobontugan',45.00,'2025-10-01 09:33:50'),(150,'Corrales','Kimaya',45.00,'2025-10-01 09:33:50'),(151,'Corrales','Solana Upper',35.00,'2025-10-01 09:33:50'),(152,'Corrales','Solana Lower',40.00,'2025-10-01 09:33:50'),(153,'Corrales','Aplaya',25.00,'2025-10-01 09:33:50'),(154,'Corrales','Danao',45.00,'2025-10-01 09:33:50'),(155,'Corrales','I.S. Cruz',25.00,'2025-10-01 09:33:50'),(156,'Corrales','Luz Banzon',40.00,'2025-10-01 09:33:50'),(157,'Corrales','Natubo',30.00,'2025-10-01 09:33:50'),(158,'Corrales','San Isidro',40.00,'2025-10-01 09:33:50'),(159,'Corrales','San Nicolas',30.00,'2025-10-01 09:33:50'),(160,'Corrales','Upper Jasaan',45.00,'2025-10-01 09:33:50'),(161,'Danao','Jasaan',40.00,'2025-10-01 09:33:50'),(162,'Danao','Punta Gorda',20.00,'2025-10-01 09:33:50'),(163,'Danao','San Antonio',15.00,'2025-10-01 09:33:50'),(164,'Danao','Jampason',45.00,'2025-10-01 09:33:50'),(165,'Danao','Bobontugan',25.00,'2025-10-01 09:33:50'),(166,'Danao','Kimaya',35.00,'2025-10-01 09:33:50'),(167,'Danao','Solana Upper',50.00,'2025-10-01 09:33:50'),(168,'Danao','Solana Lower',40.00,'2025-10-01 09:33:50'),(169,'Danao','Aplaya',50.00,'2025-10-01 09:33:50'),(170,'Danao','Corrales',45.00,'2025-10-01 09:33:50'),(171,'Danao','I.S. Cruz',40.00,'2025-10-01 09:33:50'),(172,'Danao','Luz Banzon',30.00,'2025-10-01 09:33:50'),(173,'Danao','Natubo',40.00,'2025-10-01 09:33:50'),(174,'Danao','San Isidro',25.00,'2025-10-01 09:33:50'),(175,'Danao','San Nicolas',40.00,'2025-10-01 09:33:50'),(176,'Danao','Upper Jasaan',35.00,'2025-10-01 09:33:50'),(177,'I.S. Cruz','Jasaan',50.00,'2025-10-01 09:33:50'),(178,'I.S. Cruz','Punta Gorda',35.00,'2025-10-01 09:33:50'),(179,'I.S. Cruz','San Antonio',35.00,'2025-10-01 09:33:50'),(180,'I.S. Cruz','Jampason',50.00,'2025-10-01 09:33:50'),(181,'I.S. Cruz','Bobontugan',40.00,'2025-10-01 09:33:50'),(182,'I.S. Cruz','Kimaya',45.00,'2025-10-01 09:33:50'),(183,'I.S. Cruz','Solana Upper',50.00,'2025-10-01 09:33:50'),(184,'I.S. Cruz','Solana Lower',45.00,'2025-10-01 09:33:50'),(185,'I.S. Cruz','Aplaya',30.00,'2025-10-01 09:33:50'),(186,'I.S. Cruz','Corrales',25.00,'2025-10-01 09:33:50'),(187,'I.S. Cruz','Danao',40.00,'2025-10-01 09:33:50'),(188,'I.S. Cruz','Luz Banzon',40.00,'2025-10-01 09:33:50'),(189,'I.S. Cruz','Natubo',25.00,'2025-10-01 09:33:50'),(190,'I.S. Cruz','San Isidro',40.00,'2025-10-01 09:33:50'),(191,'I.S. Cruz','San Nicolas',25.00,'2025-10-01 09:33:50'),(192,'I.S. Cruz','Upper Jasaan',45.00,'2025-10-01 09:33:50'),(193,'Luz Banzon','Jasaan',25.00,'2025-10-01 09:33:50'),(194,'Luz Banzon','Punta Gorda',35.00,'2025-10-01 09:33:50'),(195,'Luz Banzon','San Antonio',25.00,'2025-10-01 09:33:50'),(196,'Luz Banzon','Jampason',20.00,'2025-10-01 09:33:50'),(197,'Luz Banzon','Bobontugan',35.00,'2025-10-01 09:33:50'),(198,'Luz Banzon','Kimaya',35.00,'2025-10-01 09:33:50'),(199,'Luz Banzon','Solana Upper',25.00,'2025-10-01 09:33:50'),(200,'Luz Banzon','Solana Lower',20.00,'2025-10-01 09:33:50'),(201,'Luz Banzon','Aplaya',30.00,'2025-10-01 09:33:50'),(202,'Luz Banzon','Corrales',40.00,'2025-10-01 09:33:50'),(203,'Luz Banzon','Danao',30.00,'2025-10-01 09:33:50'),(204,'Luz Banzon','I.S. Cruz',40.00,'2025-10-01 09:33:50'),(205,'Luz Banzon','Natubo',20.00,'2025-10-01 09:33:50'),(206,'Luz Banzon','San Isidro',25.00,'2025-10-01 09:33:50'),(207,'Luz Banzon','San Nicolas',20.00,'2025-10-01 09:33:50'),(208,'Luz Banzon','Upper Jasaan',15.00,'2025-10-01 09:33:50'),(209,'Natubo','Jasaan',30.00,'2025-10-01 09:33:50'),(210,'Natubo','Punta Gorda',45.00,'2025-10-01 09:33:50'),(211,'Natubo','San Antonio',35.00,'2025-10-01 09:33:50'),(212,'Natubo','Jampason',25.00,'2025-10-01 09:33:50'),(213,'Natubo','Bobontugan',35.00,'2025-10-01 09:33:50'),(214,'Natubo','Kimaya',35.00,'2025-10-01 09:33:50'),(215,'Natubo','Solana Upper',35.00,'2025-10-01 09:33:50'),(216,'Natubo','Solana Lower',30.00,'2025-10-01 09:33:50'),(217,'Natubo','Aplaya',20.00,'2025-10-01 09:33:50'),(218,'Natubo','Corrales',30.00,'2025-10-01 09:33:50'),(219,'Natubo','Danao',40.00,'2025-10-01 09:33:50'),(220,'Natubo','I.S. Cruz',25.00,'2025-10-01 09:33:50'),(221,'Natubo','Luz Banzon',20.00,'2025-10-01 09:33:50'),(222,'Natubo','San Isidro',25.00,'2025-10-01 09:33:50'),(223,'Natubo','San Nicolas',20.00,'2025-10-01 09:33:50'),(224,'Natubo','Upper Jasaan',20.00,'2025-10-01 09:33:50'),(225,'San Isidro','Jasaan',35.00,'2025-10-01 09:33:50'),(226,'San Isidro','Punta Gorda',20.00,'2025-10-01 09:33:50'),(227,'San Isidro','San Antonio',20.00,'2025-10-01 09:33:50'),(228,'San Isidro','Jampason',25.00,'2025-10-01 09:33:50'),(229,'San Isidro','Bobontugan',25.00,'2025-10-01 09:33:50'),(230,'San Isidro','Kimaya',30.00,'2025-10-01 09:33:50'),(231,'San Isidro','Solana Upper',35.00,'2025-10-01 09:33:50'),(232,'San Isidro','Solana Lower',30.00,'2025-10-01 09:33:50'),(233,'San Isidro','Aplaya',30.00,'2025-10-01 09:33:50'),(234,'San Isidro','Corrales',40.00,'2025-10-01 09:33:50'),(235,'San Isidro','Danao',25.00,'2025-10-01 09:33:50'),(236,'San Isidro','I.S. Cruz',40.00,'2025-10-01 09:33:50'),(237,'San Isidro','Luz Banzon',25.00,'2025-10-01 09:33:50'),(238,'San Isidro','Natubo',25.00,'2025-10-01 09:33:50'),(239,'San Isidro','San Nicolas',25.00,'2025-10-01 09:33:50'),(240,'San Isidro','Upper Jasaan',30.00,'2025-10-01 09:33:50'),(241,'San Nicolas','Jasaan',35.00,'2025-10-01 09:33:50'),(242,'San Nicolas','Punta Gorda',35.00,'2025-10-01 09:33:50'),(243,'San Nicolas','San Antonio',35.00,'2025-10-01 09:33:50'),(244,'San Nicolas','Jampason',30.00,'2025-10-01 09:33:50'),(245,'San Nicolas','Bobontugan',25.00,'2025-10-01 09:33:50'),(246,'San Nicolas','Kimaya',35.00,'2025-10-01 09:33:50'),(247,'San Nicolas','Solana Upper',35.00,'2025-10-01 09:33:50'),(248,'San Nicolas','Solana Lower',30.00,'2025-10-01 09:33:50'),(249,'San Nicolas','Aplaya',20.00,'2025-10-01 09:33:50'),(250,'San Nicolas','Corrales',30.00,'2025-10-01 09:33:50'),(251,'San Nicolas','Danao',40.00,'2025-10-01 09:33:50'),(252,'San Nicolas','I.S. Cruz',25.00,'2025-10-01 09:33:50'),(253,'San Nicolas','Luz Banzon',20.00,'2025-10-01 09:33:50'),(254,'San Nicolas','Natubo',20.00,'2025-10-01 09:33:50'),(255,'San Nicolas','San Isidro',25.00,'2025-10-01 09:33:50'),(256,'San Nicolas','Upper Jasaan',25.00,'2025-10-01 09:33:50'),(257,'Upper Jasaan','Jasaan',15.00,'2025-10-01 09:33:50'),(258,'Upper Jasaan','Punta Gorda',35.00,'2025-10-01 09:33:50'),(259,'Upper Jasaan','San Antonio',30.00,'2025-10-01 09:33:50'),(260,'Upper Jasaan','Jampason',15.00,'2025-10-01 09:33:50'),(261,'Upper Jasaan','Bobontugan',20.00,'2025-10-01 09:33:50'),(262,'Upper Jasaan','Kimaya',15.00,'2025-10-01 09:33:50'),(263,'Upper Jasaan','Solana Upper',25.00,'2025-10-01 09:33:50'),(264,'Upper Jasaan','Solana Lower',20.00,'2025-10-01 09:33:50'),(265,'Upper Jasaan','Aplaya',30.00,'2025-10-01 09:33:50'),(266,'Upper Jasaan','Corrales',45.00,'2025-10-01 09:33:50'),(267,'Upper Jasaan','Danao',35.00,'2025-10-01 09:33:50'),(268,'Upper Jasaan','I.S. Cruz',45.00,'2025-10-01 09:33:50'),(269,'Upper Jasaan','Luz Banzon',15.00,'2025-10-01 09:33:50'),(270,'Upper Jasaan','Natubo',20.00,'2025-10-01 09:33:50'),(271,'Upper Jasaan','San Isidro',30.00,'2025-10-01 09:33:50'),(272,'Upper Jasaan','San Nicolas',25.00,'2025-10-01 09:33:50');
/*!40000 ALTER TABLE `fares` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `locations`
--

DROP TABLE IF EXISTS `locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `locations` (
  `location_id` int(11) NOT NULL,
  `location_name` varchar(100) NOT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `locations`
--

LOCK TABLES `locations` WRITE;
/*!40000 ALTER TABLE `locations` DISABLE KEYS */;
INSERT INTO `locations` VALUES (1,'Jasaan Lower',8.65300000,124.75400000),(2,'Punta Gorda',8.65800000,124.75900000),(3,'San Antonio',8.66000000,124.76200000),(4,'Jampason',8.65500000,124.74800000),(5,'Bobontugan',8.65000000,124.75000000),(6,'Kimaya',8.64500000,124.75500000),(7,'Solana Upper',8.64800000,124.74500000),(8,'Solana Lower',8.64200000,124.74200000),(9,'Aplaya',8.64000000,124.76000000),(10,'Corrales',8.63500000,124.76500000),(11,'Danao',8.67000000,124.77000000),(12,'I.S. Cruz',8.67500000,124.77500000),(13,'Luz Banzon',8.68000000,124.78000000),(14,'Natubo',8.68500000,124.78500000),(15,'San Isidro',8.69000000,124.79000000),(16,'San Nicolas',8.69500000,124.79500000),(17,'Upper Jasaan',8.70000000,124.80000000);
/*!40000 ALTER TABLE `locations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `passenger_notifications`
--

DROP TABLE IF EXISTS `passenger_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `passenger_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `passenger_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','danger') DEFAULT 'info',
  `related_report_id` int(11) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_passenger_notifications` (`passenger_id`,`is_read`,`created_at`),
  KEY `fk_related_report_id` (`related_report_id`),
  CONSTRAINT `fk_related_report_id` FOREIGN KEY (`related_report_id`) REFERENCES `user_reports` (`report_id`) ON DELETE SET NULL,
  CONSTRAINT `passenger_notifications_ibfk_1` FOREIGN KEY (`passenger_id`) REFERENCES `passengers` (`passenger_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `passenger_notifications`
--

LOCK TABLES `passenger_notifications` WRITE;
/*!40000 ALTER TABLE `passenger_notifications` DISABLE KEYS */;
INSERT INTO `passenger_notifications` VALUES (1,1,'Report Status Updated','Your report #5 has been Resolved. Admin response: sige po wait lang','success',NULL,1,'2025-12-06 07:50:04'),(2,1,'Report Submitted','Your report #9 has been submitted successfully. Our team will review it shortly.','success',NULL,1,'2025-12-06 08:10:40'),(3,1,'Report Submitted','Your report #10 has been submitted successfully. Our team will review it shortly.','success',NULL,1,'2025-12-06 09:57:58'),(4,1,'Report Submitted','Your report #11 has been submitted successfully. Our team will review it shortly.','success',NULL,1,'2025-12-06 10:00:17');
/*!40000 ALTER TABLE `passenger_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `passenger_reports_view`
--

DROP TABLE IF EXISTS `passenger_reports_view`;
/*!50001 DROP VIEW IF EXISTS `passenger_reports_view`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `passenger_reports_view` AS SELECT
 1 AS `report_id`,
  1 AS `related_report_id`,
  1 AS `reporter_id`,
  1 AS `reporter_type`,
  1 AS `reported_user_id`,
  1 AS `reported_user_type`,
  1 AS `report_type`,
  1 AS `report_title`,
  1 AS `report_description`,
  1 AS `evidence_image`,
  1 AS `ride_id`,
  1 AS `report_status`,
  1 AS `admin_response`,
  1 AS `resolved_at`,
  1 AS `resolved_by`,
  1 AS `created_at`,
  1 AS `updated_at`,
  1 AS `passenger_fname`,
  1 AS `passenger_lname`,
  1 AS `passenger_email` */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `passengers`
--

DROP TABLE IF EXISTS `passengers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `passengers` (
  `passenger_id` int(11) NOT NULL,
  `fname` varchar(255) NOT NULL,
  `lname` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `preferred_payment_method` enum('cash','credit_card','e_wallet') DEFAULT 'cash',
  `rating` decimal(3,2) DEFAULT 5.00,
  `total_rides` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `google_connected` tinyint(1) DEFAULT 0,
  `is_restricted` tinyint(1) DEFAULT 0,
  `restriction_reason` text DEFAULT NULL,
  `restriction_start` datetime DEFAULT NULL,
  `restriction_end` datetime DEFAULT NULL,
  `restricted_by_admin` int(11) DEFAULT NULL,
  PRIMARY KEY (`passenger_id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `passengers`
--

LOCK TABLES `passengers` WRITE;
/*!40000 ALTER TABLE `passengers` DISABLE KEYS */;
INSERT INTO `passengers` VALUES (1,'nel','chie','nielchie@example.com','09334256510','uploads/passengers/profile_691c3a11764397.97155627.jpg','$2y$10$LrObL04pSaF6c.W4yrmu2eETT/kFkwSHqgeCZzBXC2r3oMlGYQBYC','cash',5.00,0,'2025-09-06 01:23:39','2026-11-05 15:46:50',0,0,NULL,NULL,NULL,NULL),(2,'Jerick','ara','jerick@example.com','','uploads/passengers/profile_6932d4e466bb72.75156657.png','$2y$10$.n9bjnkotOeV0xKZ58zShOBMLfOKE9N1nIki0jZb4LxSB2RHQl5LC','cash',5.00,0,'2025-09-06 08:10:10','2026-11-05 15:55:08',0,0,NULL,NULL,NULL,NULL),(3,'jerick','aradilla','khalix@example.com',NULL,NULL,'$2y$10$CBAgfmUGZgDWyYkc.Neeuuf6M8VisociWwlBhW9tGb2.SmTOAOiVC','cash',5.00,0,'2025-11-19 19:57:30','2025-12-10 23:32:25',0,0,NULL,NULL,NULL,NULL),(4,'wen','yu','wen@example.com','09543216789',NULL,'$2y$10$FMBgv46K66gpf6w2CFFfTuBq3oVFzWzEndf0hBShhS5cR8sI7EX9q','cash',5.00,0,'2025-12-10 23:34:55','2025-12-10 23:37:39',0,0,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `passengers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `token` varchar(64) NOT NULL,
  `user_type` enum('passenger','driver','admin') NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_token` (`token`),
  KEY `idx_email` (`email`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
INSERT INTO `password_reset_tokens` VALUES (1,'jerick@example.com','f9c74f042ef314483456ed83ac7bbabf98a59016e8798093a08714994f4aedea','passenger','2025-12-11 04:42:36','2025-12-10 22:42:36'),(2,'jerick@example.com','eda5ed27db3b4140f8f37c9ca508b672b948b9e4c83716ae4e6f9014c8e54277','passenger','2025-12-11 04:48:43','2025-12-10 22:48:43'),(3,'jerick@example.com','30293a4a6c687afe08b250db45a2237b4464b667405bed1fa85dedc4e27fb811','passenger','2025-12-11 04:56:23','2025-12-10 22:56:23'),(4,'jerick@example.com','9c6c28b2fdf0a4bc58eb23081100192e5358162b8013949d0289e50313a43a87','passenger','2025-12-11 05:01:46','2025-12-10 23:01:46'),(6,'wen1@driver.com','84067191aadbad3b6cf0e1c8a0e955989f87627a92ca9c0e6dcf837720807e90','driver','2025-12-11 05:42:41','2025-12-10 23:42:41');
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_resets`
--

DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `user_type` enum('passenger','driver','admin') NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `is_used` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `idx_user_type` (`user_id`,`user_type`),
  KEY `idx_token_valid` (`token`,`is_used`,`expires_at`),
  KEY `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_resets`
--

LOCK TABLES `password_resets` WRITE;
/*!40000 ALTER TABLE `password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_resets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `amount` decimal(6,2) NOT NULL,
  `payment_method` enum('cash','credit_card','e_wallet') NOT NULL,
  `payment_status` enum('pending','completed','failed','refunded') DEFAULT 'pending',
  `transaction_id` varchar(100) DEFAULT NULL,
  `payment_date` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ratings`
--

DROP TABLE IF EXISTS `ratings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ratings` (
  `rating_id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `rated_by_passenger_id` int(11) DEFAULT NULL,
  `rated_by_driver_id` int(11) DEFAULT NULL,
  `rating` int(11) NOT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `comment` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ratings`
--

LOCK TABLES `ratings` WRITE;
/*!40000 ALTER TABLE `ratings` DISABLE KEYS */;
/*!40000 ALTER TABLE `ratings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `report_actions`
--

DROP TABLE IF EXISTS `report_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `report_actions` (
  `action_id` int(11) NOT NULL AUTO_INCREMENT,
  `report_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `action_type` enum('created','reviewed','resolved','dismissed','restriction_added','restriction_removed') NOT NULL,
  `action_details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`action_id`),
  KEY `idx_report` (`report_id`),
  CONSTRAINT `report_actions_ibfk_1` FOREIGN KEY (`report_id`) REFERENCES `user_reports` (`report_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `report_actions`
--

LOCK TABLES `report_actions` WRITE;
/*!40000 ALTER TABLE `report_actions` DISABLE KEYS */;
INSERT INTO `report_actions` VALUES (1,1,1,'created','Report submitted by passenger','2025-12-06 06:42:52'),(2,1,1,'resolved','Status changed to: Resolved','2025-12-06 06:43:54'),(3,2,1,'created','Report submitted by passenger','2025-12-06 06:44:22'),(4,3,1,'created','Report submitted by passenger','2025-12-06 06:46:00'),(5,4,1,'created','Report submitted by passenger','2025-12-06 07:18:14'),(6,3,1,'reviewed','Status changed to: Under_review - canyout lang po','2025-12-06 07:19:41'),(7,5,1,'created','Report submitted by passenger','2025-12-06 07:48:05'),(8,5,1,'resolved','Status changed to: Resolved - sige po wait lang','2025-12-06 07:50:04'),(9,6,1,'created','Report submitted by passenger','2025-12-06 07:53:30'),(10,7,1,'created','Report submitted by passenger','2025-12-06 07:55:07'),(11,8,1,'created','Report submitted by passenger','2025-12-06 07:55:16'),(12,9,1,'created','Report submitted by passenger','2025-12-06 08:10:40'),(13,10,1,'created','Report submitted by passenger','2025-12-06 09:57:58'),(14,11,1,'created','Report submitted by passenger','2025-12-06 10:00:17'),(15,12,1,'created','Report submitted by driver','2025-12-06 10:00:50'),(16,12,1,'resolved','Status changed to: Resolved - fwagwagwrgwraegr','2025-12-06 10:04:01'),(17,13,1,'created','Report submitted by driver against passenger','2025-12-06 10:20:26'),(18,13,1,'reviewed','Status changed to: Under_review - ergesgregerg','2025-12-06 10:20:54');
/*!40000 ALTER TABLE `report_actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ride_bookings`
--

DROP TABLE IF EXISTS `ride_bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ride_bookings` (
  `booking_id` int(11) NOT NULL AUTO_INCREMENT,
  `passenger_id` int(11) NOT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `pickup_location` varchar(255) NOT NULL,
  `dropoff_location` varchar(255) NOT NULL,
  `fare_amount` decimal(6,2) NOT NULL,
  `booking_status` enum('pending','accepted','driver_arrived','in_progress','completed','cancelled') DEFAULT 'pending',
  `payment_method` enum('cash','credit_card','e_wallet') DEFAULT 'cash',
  `payment_status` enum('pending','completed') DEFAULT 'pending',
  `is_scheduled` tinyint(1) DEFAULT 0,
  `booking_time` datetime DEFAULT current_timestamp(),
  `scheduled_time` datetime DEFAULT NULL,
  `scheduled_expiry` datetime DEFAULT NULL,
  `pickup_time` datetime DEFAULT NULL,
  `completion_time` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `automatic_cancel_time` datetime DEFAULT NULL,
  `passenger_rating` int(11) DEFAULT NULL,
  `passenger_review` text DEFAULT NULL,
  `rated_at` datetime DEFAULT NULL,
  `rating` decimal(11,0) DEFAULT NULL,
  `review` text DEFAULT NULL,
  `rating_comment` text DEFAULT NULL,
  `feedback` text DEFAULT NULL,
  `accepted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`booking_id`)
) ENGINE=InnoDB AUTO_INCREMENT=103 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ride_bookings`
--

LOCK TABLES `ride_bookings` WRITE;
/*!40000 ALTER TABLE `ride_bookings` DISABLE KEYS */;
INSERT INTO `ride_bookings` VALUES (1,1,1,'Jasaan Lower','Aplaya',35.00,'completed','cash','pending',1,'2025-11-07 02:37:57','2025-11-07 09:37:00','2025-11-07 09:52:00','2025-11-07 02:56:55','2025-11-07 02:56:57',NULL,NULL,'2025-11-07 02:37:57','2025-11-07 02:56:57',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(2,2,2,'Upper Jasaan','Kimaya',15.00,'completed','cash','pending',0,'2025-11-07 02:52:40','0000-00-00 00:00:00',NULL,'2025-11-07 02:56:55','2025-11-07 02:56:57',NULL,NULL,'2025-11-07 02:52:40','2025-11-07 02:56:57',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(3,1,1,'Jasaan Lower','Luz Banzon',25.00,'completed','cash','pending',1,'2025-11-07 03:18:29','2025-11-07 08:59:00','2025-11-07 09:14:00','2025-11-07 03:21:31','2025-11-07 03:21:33',NULL,NULL,'2025-11-07 03:18:29','2025-11-18 23:05:04',NULL,NULL,NULL,NULL,3,NULL,NULL,'Good driver, safe and timely',NULL),(4,2,2,'Upper Jasaan','Aplaya',30.00,'completed','cash','pending',0,'2025-11-07 03:20:21','0000-00-00 00:00:00',NULL,'2025-11-07 03:21:31','2025-11-07 03:21:33',NULL,NULL,'2025-11-07 03:20:21','2025-11-07 03:21:33',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(5,1,1,'Jasaan Lower','Upper Jasaan',15.00,'cancelled','cash','pending',1,'2025-11-07 03:25:03','2025-11-07 09:21:00','2025-11-07 09:36:00',NULL,NULL,NULL,'Automatically cancelled: Scheduled time expired','2025-11-07 03:25:03','2025-11-07 16:44:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(6,1,1,'Kimaya','Danao',35.00,'cancelled','cash','pending',0,'2025-11-07 17:47:33','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Driver rejected the ride','2025-11-07 17:47:33','2025-11-07 17:48:31',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(7,1,1,'Upper Jasaan','Bobontugan',20.00,'completed','cash','pending',0,'2025-11-07 18:01:22','0000-00-00 00:00:00',NULL,'2025-11-07 18:01:45','2025-11-07 18:02:15',NULL,NULL,'2025-11-07 18:01:22','2025-11-12 11:07:08',NULL,NULL,NULL,NULL,3,NULL,NULL,'',NULL),(8,1,1,'Upper Jasaan','Aplaya',30.00,'completed','cash','pending',0,'2025-11-07 18:02:25','0000-00-00 00:00:00',NULL,'2025-11-07 18:04:10','2025-11-07 18:04:11',NULL,NULL,'2025-11-07 18:02:25','2025-11-18 18:51:33',NULL,NULL,NULL,NULL,2,NULL,NULL,'Poor experience',NULL),(10,1,1,'Jasaan Lower','Natubo',30.00,'completed','cash','pending',0,'2025-11-08 12:46:51','0000-00-00 00:00:00',NULL,'2025-11-08 12:47:45','2025-11-08 12:47:46',NULL,NULL,'2025-11-08 12:46:51','2025-11-14 22:00:04',NULL,NULL,NULL,NULL,3,NULL,NULL,'fsrgs',NULL),(11,2,1,'Jasaan Lower','San Isidro',35.00,'completed','cash','pending',0,'2025-11-08 12:47:09','0000-00-00 00:00:00',NULL,'2025-11-08 12:47:23','2025-11-08 12:47:24',NULL,NULL,'2025-11-08 12:47:09','2025-11-08 12:47:24',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(12,1,1,'Upper Jasaan','Kimaya',15.00,'cancelled','cash','pending',1,'2025-11-09 20:16:41','2025-11-11 01:00:00','2025-11-11 01:15:00',NULL,NULL,NULL,'Cancelled by passenger','2025-11-09 20:16:41','2025-11-11 23:19:03',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(13,1,2,'Jasaan Lower','Upper Jasaan',15.00,'completed','cash','pending',0,'2025-11-11 22:38:59','0000-00-00 00:00:00',NULL,'2025-11-11 22:40:23','2025-11-11 22:40:33',NULL,NULL,'2025-11-11 22:38:59','2025-11-12 11:06:27',NULL,NULL,NULL,NULL,4,NULL,NULL,'',NULL),(14,1,1,'I.S. Cruz','Natubo',25.00,'cancelled','cash','pending',0,'2025-11-11 23:21:30','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-11 23:21:30','2025-11-11 23:22:12',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(15,1,2,'Corrales','Natubo',30.00,'completed','cash','pending',0,'2025-11-11 23:22:38','0000-00-00 00:00:00',NULL,'2025-11-11 23:22:53','2025-11-11 23:22:56',NULL,NULL,'2025-11-11 23:22:38','2025-11-12 09:57:15',NULL,NULL,NULL,'2025-11-12 09:57:15',5,NULL,'',NULL,NULL),(16,1,1,'Punta Gorda','Natubo',45.00,'cancelled','cash','pending',0,'2025-11-11 23:26:59','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-11 23:26:59','2025-11-11 23:27:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(17,1,2,'I.S. Cruz','Luz Banzon',40.00,'completed','cash','pending',0,'2025-11-11 23:27:29','0000-00-00 00:00:00',NULL,'2025-11-11 23:27:43','2025-11-11 23:27:46',NULL,NULL,'2025-11-11 23:27:29','2025-11-12 09:56:46',NULL,NULL,NULL,'2025-11-12 09:56:46',5,NULL,'',NULL,NULL),(18,1,1,'Danao','San Nicolas',40.00,'cancelled','cash','pending',0,'2025-11-12 00:06:00','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-12 00:06:00','2025-11-12 00:06:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(19,1,2,'Natubo','I.S. Cruz',25.00,'completed','cash','pending',0,'2025-11-12 00:06:19','0000-00-00 00:00:00',NULL,'2025-11-12 00:06:32','2025-11-12 00:06:34',NULL,NULL,'2025-11-12 00:06:19','2025-11-12 09:56:30',NULL,NULL,NULL,'2025-11-12 09:56:30',4,NULL,'',NULL,NULL),(20,1,2,'Punta Gorda','San Nicolas',35.00,'completed','cash','pending',0,'2025-11-12 10:05:20','0000-00-00 00:00:00',NULL,'2025-11-12 10:05:36','2025-11-12 10:05:41',NULL,NULL,'2025-11-12 10:05:20','2025-11-12 11:01:50',NULL,NULL,NULL,NULL,3,NULL,NULL,'',NULL),(21,1,1,'San Antonio','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-11-12 10:08:05','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-12 10:08:05','2025-11-12 10:08:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(23,1,2,'Jasaan Lower','San Nicolas',35.00,'completed','cash','pending',0,'2025-11-12 10:08:44','0000-00-00 00:00:00',NULL,'2025-11-12 10:10:53','2025-11-12 10:22:50',NULL,NULL,'2025-11-12 10:08:44','2025-11-12 11:01:13',NULL,NULL,NULL,NULL,3,NULL,NULL,'',NULL),(25,1,2,'San Antonio','San Nicolas',35.00,'completed','cash','pending',0,'2025-11-12 11:29:22','0000-00-00 00:00:00',NULL,'2025-11-12 11:29:45','2025-11-12 11:29:47',NULL,NULL,'2025-11-12 11:29:22','2025-11-12 11:30:05',NULL,NULL,NULL,NULL,3,NULL,NULL,'',NULL),(26,1,2,'Punta Gorda','San Nicolas',35.00,'completed','cash','pending',0,'2025-11-14 22:00:20','0000-00-00 00:00:00',NULL,'2025-11-14 22:01:16','2025-11-14 22:01:18',NULL,NULL,'2025-11-14 22:00:20','2025-11-14 22:01:39',NULL,NULL,NULL,NULL,4,NULL,NULL,'232321',NULL),(27,1,2,'Jampason','San Nicolas',30.00,'completed','cash','pending',0,'2025-11-14 22:03:06','0000-00-00 00:00:00',NULL,'2025-11-14 22:03:27','2025-11-14 22:03:28',NULL,NULL,'2025-11-14 22:03:06','2025-11-14 22:03:53',NULL,NULL,NULL,NULL,3,NULL,NULL,'love u',NULL),(28,1,1,'Luz Banzon','I.S. Cruz',40.00,'cancelled','cash','pending',0,'2025-11-14 22:52:28','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-14 22:52:28','2025-11-18 16:48:16',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(29,1,2,'Natubo','San Isidro',25.00,'cancelled','cash','pending',0,'2025-11-14 22:53:34','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-14 22:53:34','2025-11-14 23:07:15',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(30,1,1,'Natubo','Luz Banzon',20.00,'cancelled','cash','pending',0,'2025-11-14 22:58:16','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-14 22:58:16','2025-11-14 23:07:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(31,1,1,'I.S. Cruz','Natubo',25.00,'cancelled','cash','pending',0,'2025-11-14 23:01:50','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-14 23:01:50','2025-11-14 23:05:51',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(32,1,2,'I.S. Cruz','Corrales',25.00,'completed','cash','pending',0,'2025-11-14 23:02:00','0000-00-00 00:00:00',NULL,'2025-11-14 23:02:35','2025-11-14 23:02:37',NULL,NULL,'2025-11-14 23:02:00','2025-11-14 23:36:06',NULL,NULL,NULL,NULL,4,NULL,NULL,'Excellent ride, very professional',NULL),(33,1,2,'Natubo','San Isidro',25.00,'cancelled','cash','pending',0,'2025-11-14 23:07:25','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-14 23:07:25','2025-11-18 16:48:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(34,1,2,'I.S. Cruz','Natubo',25.00,'cancelled','cash','pending',0,'2025-11-18 19:04:59','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:04:59','2025-11-18 19:07:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(35,1,2,'Danao','Natubo',40.00,'cancelled','cash','pending',0,'2025-11-18 19:05:27','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:05:27','2025-11-18 19:07:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(36,1,2,'Natubo','Luz Banzon',20.00,'completed','cash','pending',0,'2025-11-18 19:07:41','0000-00-00 00:00:00',NULL,'2025-11-18 19:08:14','2025-11-18 19:08:16',NULL,NULL,'2025-11-18 19:07:41','2025-11-18 19:08:33',NULL,NULL,NULL,NULL,5,NULL,NULL,'Average experience',NULL),(37,1,2,'Luz Banzon','Natubo',20.00,'cancelled','cash','pending',0,'2025-11-18 19:10:43','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:10:43','2025-11-18 19:13:56',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(38,1,2,'Corrales','San Nicolas',30.00,'cancelled','cash','pending',0,'2025-11-18 19:13:39','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:13:39','2025-11-18 19:13:53',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(39,1,2,'Luz Banzon','Corrales',40.00,'cancelled','cash','pending',0,'2025-11-18 19:14:04','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:14:04','2025-11-18 19:14:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(40,1,1,'I.S. Cruz','Luz Banzon',40.00,'cancelled','cash','pending',0,'2025-11-18 19:14:12','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:14:12','2025-11-18 19:14:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(41,1,2,'Luz Banzon','San Isidro',25.00,'cancelled','cash','pending',0,'2025-11-18 19:57:38','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:57:38','2025-11-18 19:58:38',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(42,1,1,'Luz Banzon','San Isidro',25.00,'cancelled','cash','pending',0,'2025-11-18 19:57:47','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:57:47','2025-11-18 19:58:36',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(43,1,2,'I.S. Cruz','Danao',40.00,'cancelled','cash','pending',0,'2025-11-18 19:58:14','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:58:14','2025-11-18 19:58:33',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(44,1,2,'I.S. Cruz','Natubo',25.00,'cancelled','cash','pending',0,'2025-11-18 19:58:21','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 19:58:21','2025-11-18 19:58:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(45,1,2,'Corrales','San Isidro',40.00,'cancelled','cash','pending',0,'2025-11-18 20:31:04','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 20:31:04','2025-11-18 20:31:47',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(46,1,2,'I.S. Cruz','Corrales',25.00,'cancelled','cash','pending',0,'2025-11-18 20:32:16','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 20:32:16','2025-11-18 20:32:38',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(47,1,2,'Luz Banzon','San Nicolas',20.00,'cancelled','cash','pending',1,'2025-11-18 23:05:35','2025-11-19 16:05:00','2025-11-19 16:20:00',NULL,NULL,NULL,'Cancelled by passenger','2025-11-18 23:05:35','2025-11-18 23:05:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(48,1,2,'Natubo','I.S. Cruz',25.00,'cancelled','cash','pending',0,'2025-11-19 18:57:47','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Driver rejected the ride','2025-11-19 18:57:47','2025-11-19 19:45:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(49,1,1,'Jampason','Kimaya',25.00,'cancelled','cash','pending',1,'2025-11-19 19:56:41','2025-11-20 12:56:00','2025-11-20 13:11:00',NULL,NULL,NULL,'Cancelled by passenger','2025-11-19 19:56:41','2025-12-06 17:56:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(50,0,1,'I.S. Cruz','Danao',40.00,'cancelled','cash','pending',0,'2025-11-19 19:57:39','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Driver rejected the ride','2025-11-19 19:57:39','2025-11-19 19:58:39',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(51,1,2,'Luz Banzon','Natubo',20.00,'completed','cash','pending',0,'2025-11-19 20:03:45','0000-00-00 00:00:00',NULL,'2025-11-19 20:38:31','2025-11-19 20:38:34',NULL,NULL,'2025-11-19 20:03:45','2025-11-19 20:38:34',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(52,1,2,'Solana Lower','Aplaya',25.00,'completed','cash','pending',0,'2025-11-19 20:51:42','0000-00-00 00:00:00',NULL,'2025-11-19 21:01:40','2025-11-19 21:03:03',NULL,NULL,'2025-11-19 20:51:42','2025-11-19 21:03:03',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(53,1,2,'I.S. Cruz','Solana Lower',45.00,'completed','cash','pending',0,'2025-11-19 21:03:28','0000-00-00 00:00:00',NULL,'2025-11-19 21:05:54','2025-11-19 21:05:56',NULL,NULL,'2025-11-19 21:03:28','2025-11-19 21:05:56',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(54,1,2,'Solana Upper','Bobontugan',25.00,'completed','cash','pending',0,'2025-11-19 21:06:17','0000-00-00 00:00:00',NULL,'2025-11-19 21:59:44','2025-11-19 21:59:46',NULL,NULL,'2025-11-19 21:06:17','2025-11-19 21:59:46',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(55,2,2,'Punta Gorda','Luz Banzon',35.00,'completed','cash','pending',0,'2025-12-05 19:34:42','0000-00-00 00:00:00',NULL,'2025-12-05 19:34:55','2025-12-05 19:35:27',NULL,NULL,'2025-12-05 19:34:42','2025-12-05 19:35:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(56,2,2,'Punta Gorda','San Nicolas',35.00,'completed','cash','pending',0,'2025-12-05 19:36:48','0000-00-00 00:00:00',NULL,'2025-12-05 19:37:01','2025-12-05 19:37:31',NULL,NULL,'2025-12-05 19:36:48','2025-12-05 19:37:31',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(57,2,2,'Punta Gorda','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-12-05 19:39:46','0000-00-00 00:00:00',NULL,'2025-12-05 20:23:55','2025-12-05 20:23:58',NULL,'Cancelled by passenger','2025-12-05 19:39:46','2025-12-05 20:29:55',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(58,2,1,'I.S. Cruz','San Isidro',40.00,'cancelled','cash','pending',0,'2025-12-05 23:14:39','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-05 23:14:39','2025-12-05 23:14:48',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(59,2,1,'Natubo','Luz Banzon',20.00,'cancelled','cash','pending',0,'2025-12-05 23:20:09','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-05 23:20:09','2025-12-05 23:20:38',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(60,2,2,'San Isidro','Natubo',25.00,'completed','cash','pending',0,'2025-12-05 23:20:45','0000-00-00 00:00:00',NULL,'2025-12-05 23:21:10','2025-12-05 23:21:14',NULL,NULL,'2025-12-05 23:20:45','2025-12-05 23:21:37',NULL,NULL,NULL,NULL,5,NULL,NULL,'Good driver, safe and timely',NULL),(61,2,2,'Natubo','Corrales',30.00,'completed','cash','pending',0,'2025-12-06 00:01:00','0000-00-00 00:00:00',NULL,'2025-12-06 00:01:17','2025-12-06 00:01:20',NULL,NULL,'2025-12-06 00:01:00','2025-12-06 00:01:20',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(62,2,2,'San Isidro','Aplaya',30.00,'completed','cash','pending',0,'2025-12-06 00:45:36','0000-00-00 00:00:00',NULL,'2025-12-06 00:46:48','2025-12-06 00:47:58',NULL,NULL,'2025-12-06 00:45:36','2025-12-06 00:48:26',NULL,NULL,NULL,NULL,1,NULL,NULL,'Poor experience',NULL),(63,1,2,'Punta Gorda','San Nicolas',35.00,'completed','cash','pending',0,'2025-12-07 21:17:53','0000-00-00 00:00:00',NULL,'2025-12-07 21:51:31','2025-12-07 21:51:55',NULL,NULL,'2025-12-07 21:17:53','2025-12-07 21:51:55',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(64,1,2,'Punta Gorda','Upper Jasaan',35.00,'completed','cash','pending',0,'2025-12-07 21:52:27','0000-00-00 00:00:00',NULL,'2025-12-07 21:52:44','2025-12-07 22:19:42',NULL,NULL,'2025-12-07 21:52:27','2025-12-07 22:19:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(65,1,2,'Punta Gorda','San Nicolas',35.00,'completed','cash','pending',0,'2025-12-07 22:19:54','0000-00-00 00:00:00',NULL,'2025-12-07 22:23:10','2025-12-07 22:23:19',NULL,NULL,'2025-12-07 22:19:54','2025-12-07 22:23:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(66,1,2,'Jampason','San Isidro',25.00,'completed','cash','pending',0,'2025-12-07 22:29:57','0000-00-00 00:00:00',NULL,'2025-12-07 22:58:33','2025-12-07 22:58:35',NULL,NULL,'2025-12-07 22:29:57','2025-12-07 22:58:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(67,1,2,'Punta Gorda','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-12-07 22:58:54','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-07 22:58:54','2025-12-07 23:30:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(68,1,2,'San Antonio','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-12-07 23:30:22','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-07 23:30:22','2025-12-08 00:28:04',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(69,1,2,'San Antonio','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-12-08 00:28:46','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-08 00:28:46','2025-12-08 00:37:10',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(71,1,2,'San Antonio','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-12-08 01:03:22','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-08 01:03:22','2025-12-08 01:15:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 01:03:30'),(72,1,2,'San Antonio','San Isidro',20.00,'completed','cash','pending',0,'2025-12-08 01:18:23','0000-00-00 00:00:00',NULL,'2025-12-08 01:19:13','2025-12-08 01:19:19',NULL,NULL,'2025-12-08 01:18:23','2025-12-08 01:19:27',NULL,NULL,NULL,NULL,4,NULL,NULL,'Average experience','2025-12-08 01:19:02'),(73,1,1,'Upper Jasaan','Natubo',20.00,'completed','cash','pending',0,'2025-12-08 19:58:56','0000-00-00 00:00:00',NULL,'2025-12-08 19:59:22','2025-12-08 19:59:30',NULL,NULL,'2025-12-08 19:58:56','2025-12-08 19:59:41',NULL,NULL,NULL,NULL,4,NULL,NULL,'Good driver, safe and timely','2025-12-08 19:59:13'),(74,1,1,'Jasaan Lower','I.S. Cruz',50.00,'completed','cash','pending',0,'2025-12-08 20:00:14','0000-00-00 00:00:00',NULL,'2025-12-08 20:00:25','2025-12-08 20:00:27',NULL,NULL,'2025-12-08 20:00:14','2025-12-08 20:00:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 20:00:20'),(75,1,1,'Upper Jasaan','Kimaya',15.00,'completed','cash','pending',0,'2025-12-08 20:51:55','0000-00-00 00:00:00',NULL,'2025-12-08 20:53:07','2025-12-08 20:54:24',NULL,NULL,'2025-12-08 20:51:55','2025-12-08 20:54:24',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 20:52:15'),(76,1,1,'Kimaya','Solana Upper',35.00,'completed','cash','pending',0,'2025-12-08 20:56:56','0000-00-00 00:00:00',NULL,'2025-12-08 21:02:35','2025-12-08 21:02:37',NULL,NULL,'2025-12-08 20:56:56','2025-12-08 21:52:17',NULL,NULL,NULL,NULL,2,NULL,NULL,'Good driver, safe and timely','2025-12-08 20:57:04'),(77,1,1,'Upper Jasaan','Danao',35.00,'completed','cash','pending',0,'2025-12-08 21:26:25','0000-00-00 00:00:00',NULL,'2025-12-08 21:51:39','2025-12-08 21:51:54',NULL,NULL,'2025-12-08 21:26:25','2025-12-08 21:52:12',NULL,NULL,NULL,NULL,2,NULL,NULL,'Could be better','2025-12-08 21:26:36'),(78,1,NULL,'Upper Jasaan','Aplaya',30.00,'cancelled','cash','pending',0,'2025-12-08 21:52:26','0000-00-00 00:00:00',NULL,'2025-12-08 21:52:45',NULL,NULL,'Cancelled by driver','2025-12-08 21:52:26','2025-12-08 21:52:57',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 21:52:31'),(79,1,1,'Upper Jasaan','Aplaya',30.00,'completed','cash','pending',0,'2025-12-08 21:54:49','0000-00-00 00:00:00',NULL,'2025-12-08 21:55:41','2025-12-08 21:56:36',NULL,NULL,'2025-12-08 21:54:49','2025-12-08 21:56:36',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 21:54:59'),(80,1,NULL,'Upper Jasaan','Aplaya',30.00,'cancelled','cash','pending',0,'2025-12-08 22:39:55','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by driver','2025-12-08 22:39:55','2025-12-08 22:41:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 22:39:59'),(81,1,NULL,'Jasaan Lower','I.S. Cruz',50.00,'cancelled','cash','pending',0,'2025-12-08 22:42:13','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by driver','2025-12-08 22:42:13','2025-12-08 22:59:08',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 22:42:19'),(82,1,1,'Upper Jasaan','Kimaya',15.00,'completed','cash','pending',0,'2025-12-08 23:00:24','0000-00-00 00:00:00',NULL,'2025-12-08 23:00:54','2025-12-08 23:01:11',NULL,NULL,'2025-12-08 23:00:24','2025-12-08 23:01:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 23:00:32'),(83,1,NULL,'Upper Jasaan','Aplaya',30.00,'cancelled','cash','pending',0,'2025-12-08 23:11:44','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-08 23:11:44','2025-12-08 23:11:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(84,1,1,'San Isidro','I.S. Cruz',40.00,'completed','cash','pending',0,'2025-12-08 23:26:02','0000-00-00 00:00:00',NULL,'2025-12-08 23:26:34','2025-12-08 23:26:50',NULL,NULL,'2025-12-08 23:26:02','2025-12-09 00:34:51',NULL,NULL,NULL,NULL,3,NULL,NULL,'Good driver, safe and timely','2025-12-08 23:26:14'),(85,1,1,'Natubo','Solana Upper',35.00,'cancelled','cash','pending',0,'2025-12-08 23:27:58','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-08 23:27:58','2025-12-08 23:28:32',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 23:28:04'),(86,1,NULL,'Natubo','Luz Banzon',20.00,'cancelled','cash','pending',0,'2025-12-08 23:46:38','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by driver','2025-12-08 23:46:38','2025-12-08 23:46:52',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-08 23:46:42'),(87,1,1,'Jasaan Lower','Luz Banzon',25.00,'completed','cash','pending',0,'2025-12-08 23:47:03','0000-00-00 00:00:00',NULL,'2025-12-08 23:54:11','2025-12-08 23:54:13',NULL,NULL,'2025-12-08 23:47:03','2025-12-09 00:34:46',NULL,NULL,NULL,NULL,2,NULL,NULL,'Could be better','2025-12-08 23:47:07'),(88,1,NULL,'Jasaan Lower','San Isidro',35.00,'cancelled','cash','pending',0,'2025-12-09 00:08:16','0000-00-00 00:00:00',NULL,'2025-12-09 00:08:38',NULL,NULL,'Cancelled by driver','2025-12-09 00:08:16','2025-12-09 00:25:31',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-09 00:08:20'),(89,1,1,'Jasaan Lower','San Isidro',35.00,'completed','cash','pending',0,'2025-12-09 00:32:33','0000-00-00 00:00:00',NULL,'2025-12-09 00:32:50','2025-12-09 00:33:11',NULL,NULL,'2025-12-09 00:32:33','2025-12-09 00:34:42',NULL,NULL,NULL,NULL,2,NULL,NULL,'Could be better','2025-12-09 00:32:39'),(90,1,1,'Corrales','I.S. Cruz',25.00,'completed','cash','pending',0,'2025-12-09 00:33:44','0000-00-00 00:00:00',NULL,'2025-12-09 00:34:08','2025-12-09 00:34:23',NULL,NULL,'2025-12-09 00:33:44','2025-12-09 00:34:38',NULL,NULL,NULL,NULL,1,NULL,NULL,'Poor experience','2025-12-09 00:33:51'),(92,1,NULL,'Upper Jasaan','Bobontugan',20.00,'cancelled','cash','pending',1,'2025-12-10 19:00:54','2025-12-11 01:00:00','2025-12-11 01:15:00',NULL,NULL,NULL,'Automatically cancelled: Driver did not respond within scheduled time','2025-12-10 19:00:54','2025-12-10 21:42:54','2025-12-12 01:00:00',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(94,1,NULL,'Punta Gorda','San Nicolas',35.00,'cancelled','cash','pending',0,'2025-12-11 00:34:22','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Driver rejected the ride','2025-12-11 00:34:22','2025-12-11 00:52:39','2025-12-12 00:34:22',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(95,1,2,'San Antonio','San Nicolas',35.00,'completed','cash','pending',0,'2025-12-11 00:53:03','0000-00-00 00:00:00',NULL,'2025-12-11 00:53:25','2025-12-11 00:53:28',NULL,NULL,'2025-12-11 00:53:03','2025-12-11 00:53:28','2025-12-12 00:53:03',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-11 00:53:21'),(96,1,NULL,'Punta Gorda','Upper Jasaan',35.00,'cancelled','cash','pending',0,'2025-12-11 00:54:13','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Driver rejected the ride','2025-12-11 00:54:13','2025-12-11 00:54:19','2025-12-12 00:54:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(97,1,NULL,'Punta Gorda','Upper Jasaan',35.00,'cancelled','cash','pending',0,'2025-12-11 01:05:47','0000-00-00 00:00:00',NULL,NULL,NULL,NULL,'Cancelled by passenger','2025-12-11 01:05:47','2025-12-11 01:05:52','2025-12-12 01:05:47',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),(102,1,NULL,'Jasaan Lower','San Nicolas',35.00,'cancelled','cash','pending',1,'2025-12-11 01:55:14','2025-12-11 18:55:00','2025-12-11 19:10:00',NULL,NULL,NULL,'Cancelled by driver','2025-12-11 01:55:14','2025-12-11 01:55:25','2025-12-12 18:55:00',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'2025-12-11 01:55:22');
/*!40000 ALTER TABLE `ride_bookings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ride_invitations`
--

DROP TABLE IF EXISTS `ride_invitations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ride_invitations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `passenger_id` int(11) NOT NULL,
  `status` varchar(50) DEFAULT 'sent',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `booking_id` (`booking_id`),
  KEY `driver_id` (`driver_id`),
  KEY `passenger_id` (`passenger_id`),
  CONSTRAINT `ride_invitations_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `ride_bookings` (`booking_id`) ON DELETE CASCADE,
  CONSTRAINT `ride_invitations_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`driver_id`) ON DELETE CASCADE,
  CONSTRAINT `ride_invitations_ibfk_3` FOREIGN KEY (`passenger_id`) REFERENCES `passengers` (`passenger_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=35 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ride_invitations`
--

LOCK TABLES `ride_invitations` WRITE;
/*!40000 ALTER TABLE `ride_invitations` DISABLE KEYS */;
INSERT INTO `ride_invitations` VALUES (1,69,2,1,'sent','2025-12-07 16:28:46'),(3,71,2,1,'sent','2025-12-07 17:03:22'),(4,72,2,1,'sent','2025-12-07 17:18:23'),(5,73,1,1,'sent','2025-12-08 23:58:56'),(6,74,1,1,'sent','2025-12-09 00:00:14'),(7,75,1,1,'sent','2025-12-09 00:51:55'),(8,76,1,1,'sent','2025-12-09 00:56:56'),(9,77,1,1,'sent','2025-12-09 01:26:25'),(10,78,1,1,'sent','2025-12-09 01:52:26'),(11,79,1,1,'sent','2025-12-09 01:54:49'),(12,80,1,1,'sent','2025-12-09 02:39:55'),(13,81,1,1,'sent','2025-12-09 02:42:13'),(14,82,1,1,'sent','2025-12-09 03:00:24'),(15,83,1,1,'sent','2025-12-09 03:11:44'),(16,84,1,1,'sent','2025-12-09 03:26:02'),(17,85,1,1,'sent','2025-12-09 03:27:58'),(18,86,1,1,'sent','2025-12-09 03:46:38'),(19,87,1,1,'sent','2025-12-09 03:47:03'),(20,88,1,1,'sent','2025-12-09 04:08:16'),(21,89,1,1,'sent','2025-12-09 04:32:33'),(22,90,1,1,'sent','2025-12-09 04:33:44'),(24,92,1,1,'sent','2025-12-10 23:00:54'),(26,94,2,1,'sent','2025-12-10 16:34:22'),(27,95,2,1,'sent','2025-12-10 16:53:03'),(28,96,2,1,'sent','2025-12-10 16:54:13'),(29,97,2,1,'sent','2025-12-10 17:05:47'),(34,102,2,1,'sent','2025-12-10 17:55:14');
/*!40000 ALTER TABLE `ride_invitations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_reports`
--

DROP TABLE IF EXISTS `user_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_reports` (
  `report_id` int(11) NOT NULL AUTO_INCREMENT,
  `related_report_id` int(11) DEFAULT NULL,
  `reporter_id` int(11) NOT NULL,
  `reporter_type` enum('passenger','driver') NOT NULL,
  `reported_user_id` int(11) NOT NULL,
  `reported_user_type` enum('passenger','driver') NOT NULL,
  `report_type` enum('inappropriate_behavior','safety_concern','fraud','poor_service','vehicle_issue','other') NOT NULL,
  `report_title` varchar(255) NOT NULL,
  `report_description` text NOT NULL,
  `evidence_image` varchar(500) DEFAULT NULL,
  `ride_id` int(11) DEFAULT NULL,
  `rating` int(1) DEFAULT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `report_status` enum('pending','under_review','resolved','dismissed') DEFAULT 'pending',
  `admin_response` text DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`report_id`),
  KEY `idx_reporter` (`reporter_id`,`reporter_type`),
  KEY `idx_reported` (`reported_user_id`,`reported_user_type`),
  KEY `idx_status` (`report_status`),
  KEY `idx_related_report` (`related_report_id`),
  KEY `idx_ride_id` (`ride_id`),
  KEY `idx_driver_reports` (`reported_user_type`,`reported_user_id`,`report_status`),
  KEY `idx_reporter_reports` (`reporter_type`,`reporter_id`,`created_at`),
  KEY `idx_report_type_status` (`report_type`,`report_status`),
  KEY `idx_created_at_status` (`created_at`,`report_status`),
  CONSTRAINT `fk_related_report` FOREIGN KEY (`related_report_id`) REFERENCES `user_reports` (`report_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reported_driver` FOREIGN KEY (`reported_user_id`) REFERENCES `drivers` (`driver_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_reporter_driver` FOREIGN KEY (`reporter_id`) REFERENCES `drivers` (`driver_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_reports`
--

LOCK TABLES `user_reports` WRITE;
/*!40000 ALTER TABLE `user_reports` DISABLE KEYS */;
INSERT INTO `user_reports` VALUES (1,NULL,2,'passenger',2,'driver','inappropriate_behavior','palahubog','walay buot na driver palahubog ',NULL,NULL,NULL,'resolved','','2025-12-05 23:43:54',1,'2025-12-06 06:42:52','2025-12-06 06:43:54'),(2,NULL,2,'passenger',2,'driver','inappropriate_behavior','palahubog','walay buot na driver palahubog ',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 06:44:22','2025-12-06 06:44:22'),(3,NULL,1,'passenger',1,'driver','inappropriate_behavior','ewfwefew','fasefeasffwefwaefweaf',NULL,NULL,NULL,'under_review','canyout lang po',NULL,NULL,'2025-12-06 06:46:00','2025-12-06 07:19:41'),(4,NULL,1,'passenger',2,'driver','inappropriate_behavior','fbfgbvrasg','asrgsagsdgsadgsdgsdgfsadfsdaf',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 07:18:14','2025-12-06 07:18:14'),(5,NULL,1,'passenger',1,'driver','safety_concern','fbsdbsdhdsf','hsdfhdfshdshsthtdhsth',NULL,NULL,NULL,'resolved','sige po wait lang','2025-12-06 00:50:04',1,'2025-12-06 07:48:05','2025-12-06 07:50:04'),(6,NULL,1,'passenger',2,'driver','inappropriate_behavior','palahubog','deasgfethtshtdagfgfawegf',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 07:53:30','2025-12-06 07:53:30'),(7,NULL,1,'passenger',2,'driver','inappropriate_behavior','palahubog','deasgfethtshtdagfgfawegf',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 07:55:07','2025-12-06 07:55:07'),(8,NULL,1,'passenger',2,'driver','inappropriate_behavior','palahubog','deasgfethtshtdagfgfawegf',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 07:55:16','2025-12-06 07:55:16'),(9,NULL,1,'passenger',2,'driver','inappropriate_behavior','palahubog','deasgfethtshtdagfgfawegf',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 08:10:40','2025-12-06 08:10:40'),(10,NULL,1,'passenger',2,'driver','inappropriate_behavior','rsgvsgvsds','fsvsdvsdvvsdvsvsdvsdv',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 09:57:58','2025-12-06 09:57:58'),(11,NULL,1,'passenger',2,'driver','inappropriate_behavior','rsgvsgvsds','fsvsdvsdvvsdvsvsdvsdv',NULL,NULL,NULL,'pending',NULL,NULL,NULL,'2025-12-06 10:00:17','2025-12-06 10:00:17'),(12,NULL,2,'driver',1,'passenger','inappropriate_behavior','gfargawgsegsdag','sdgasdgasgsdgsadgsfsdafdsaf',NULL,NULL,NULL,'resolved','fwagwagwrgwraegr','2025-12-06 03:04:01',1,'2025-12-06 10:00:50','2025-12-06 10:04:01'),(13,NULL,2,'driver',2,'passenger','inappropriate_behavior','gfargawgsegsdag','gtyherhsererherherhr',NULL,NULL,NULL,'under_review','ergesgregerg',NULL,NULL,'2025-12-06 10:20:26','2025-12-06 10:20:54');
/*!40000 ALTER TABLE `user_reports` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `after_report_insert` AFTER INSERT ON `user_reports` FOR EACH ROW BEGIN
    IF NEW.reported_user_type = 'driver' THEN
        -- Insert notification for admin
        INSERT INTO admin_notifications (title, message, type, is_read)
        VALUES (
            'New Driver Report',
            CONCAT('A new report has been submitted against driver ID: ', NEW.reported_user_id),
            'warning',
            0
        );
        
        -- Insert notification for reported driver (if they have notifications table)
        -- You might want to create a driver_notifications table similar to passenger_notifications
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `after_report_update` AFTER UPDATE ON `user_reports` FOR EACH ROW BEGIN
    IF OLD.report_status != NEW.report_status AND NEW.report_status = 'resolved' THEN
        -- Notify the reporter
        IF NEW.reporter_type = 'passenger' THEN
            INSERT INTO passenger_notifications (passenger_id, title, message, type, is_read)
            VALUES (
                NEW.reporter_id,
                'Report Resolved',
                CONCAT('Your report #', NEW.report_id, ' has been resolved.'),
                'success',
                0
            );
        END IF;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `user_restrictions`
--

DROP TABLE IF EXISTS `user_restrictions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_restrictions` (
  `restriction_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `user_type` enum('passenger','driver') NOT NULL,
  `restriction_reason` text NOT NULL,
  `restriction_start` datetime NOT NULL,
  `restriction_end` datetime NOT NULL,
  `restricted_by_admin` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`restriction_id`),
  KEY `user_id` (`user_id`),
  KEY `user_type` (`user_type`),
  KEY `restricted_by_admin` (`restricted_by_admin`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_restrictions`
--

LOCK TABLES `user_restrictions` WRITE;
/*!40000 ALTER TABLE `user_restrictions` DISABLE KEYS */;
INSERT INTO `user_restrictions` VALUES (1,1,'driver','wala kay butot','2025-11-30 16:46:45','2025-12-01 16:46:45',1,'2025-11-30 23:46:46'),(2,0,'driver','ffesfsdf','2025-11-30 18:20:44','2025-12-01 18:20:44',1,'2025-12-01 01:20:44'),(3,2,'driver','fsfsdf','2025-11-30 18:21:57','2025-12-01 18:21:57',1,'2025-12-01 01:21:57'),(4,2,'driver','sdfsdf','2025-11-30 18:23:59','2025-12-01 18:23:59',1,'2025-12-01 01:23:59'),(5,0,'passenger','fasdfa','2025-11-30 18:37:16','2025-12-01 18:37:16',1,'2025-12-01 01:37:16'),(6,2,'passenger','wafawfd','2025-11-30 18:37:51','2025-12-01 18:37:51',1,'2025-12-01 01:37:51'),(7,1,'passenger','rwafdwad','2025-11-30 18:38:27','2025-12-01 18:38:27',1,'2025-12-01 01:38:27');
/*!40000 ALTER TABLE `user_restrictions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'goride'
--
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `GetDriverReportStats` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `GetDriverReportStats`(IN `p_driver_id` INT)
BEGIN
    SELECT 
        d.driver_id,
        d.fname,
        d.lname,
        COUNT(r.report_id) as total_reports,
        SUM(CASE WHEN r.report_status = 'pending' THEN 1 ELSE 0 END) as pending_reports,
        SUM(CASE WHEN r.report_status = 'under_review' THEN 1 ELSE 0 END) as under_review_reports,
        SUM(CASE WHEN r.report_status = 'resolved' THEN 1 ELSE 0 END) as resolved_reports,
        AVG(r.rating) as average_rating
    FROM drivers d
    LEFT JOIN user_reports r ON d.driver_id = r.reported_user_id AND r.reported_user_type = 'driver'
    WHERE d.driver_id = p_driver_id
    GROUP BY d.driver_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `SubmitDriverReport` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `SubmitDriverReport`(IN `p_reporter_id` INT, IN `p_reporter_type` ENUM('passenger','driver'), IN `p_reported_driver_id` INT, IN `p_report_type` ENUM('inappropriate_behavior','safety_concern','fraud','poor_service','vehicle_issue','other'), IN `p_title` VARCHAR(255), IN `p_description` TEXT, IN `p_evidence_image` VARCHAR(500), IN `p_ride_id` INT)
BEGIN
    INSERT INTO user_reports (
        reporter_id,
        reporter_type,
        reported_user_id,
        reported_user_type,
        report_type,
        report_title,
        report_description,
        evidence_image,
        ride_id
    ) VALUES (
        p_reporter_id,
        p_reporter_type,
        p_reported_driver_id,
        'driver',
        p_report_type,
        p_title,
        p_description,
        p_evidence_image,
        p_ride_id
    );
    
    SELECT LAST_INSERT_ID() as report_id;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Current Database: `goride`
--

USE `goride`;

--
-- Final view structure for view `driver_reports_view`
--

/*!50001 DROP VIEW IF EXISTS `driver_reports_view`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `driver_reports_view` AS select `r`.`report_id` AS `report_id`,`r`.`related_report_id` AS `related_report_id`,`r`.`reporter_id` AS `reporter_id`,`r`.`reporter_type` AS `reporter_type`,`r`.`reported_user_id` AS `reported_user_id`,`r`.`reported_user_type` AS `reported_user_type`,`r`.`report_type` AS `report_type`,`r`.`report_title` AS `report_title`,`r`.`report_description` AS `report_description`,`r`.`evidence_image` AS `evidence_image`,`r`.`ride_id` AS `ride_id`,`r`.`report_status` AS `report_status`,`r`.`admin_response` AS `admin_response`,`r`.`resolved_at` AS `resolved_at`,`r`.`resolved_by` AS `resolved_by`,`r`.`created_at` AS `created_at`,`r`.`updated_at` AS `updated_at`,case when `r`.`reporter_type` = 'driver' then `d1`.`fname` when `r`.`reporter_type` = 'passenger' then `p`.`fname` else 'Unknown' end AS `reporter_fname`,case when `r`.`reporter_type` = 'driver' then `d1`.`lname` when `r`.`reporter_type` = 'passenger' then `p`.`lname` else 'Unknown' end AS `reporter_lname`,case when `r`.`reporter_type` = 'driver' then `d1`.`email` when `r`.`reporter_type` = 'passenger' then `p`.`email` else 'Unknown' end AS `reporter_email`,`d2`.`fname` AS `reported_driver_fname`,`d2`.`lname` AS `reported_driver_lname`,`d2`.`email` AS `reported_driver_email`,`d2`.`license_number` AS `license_number`,`d2`.`vehicle_plate` AS `vehicle_plate` from (((`user_reports` `r` left join `drivers` `d1` on(`r`.`reporter_id` = `d1`.`driver_id` and `r`.`reporter_type` = 'driver')) left join `passengers` `p` on(`r`.`reporter_id` = `p`.`passenger_id` and `r`.`reporter_type` = 'passenger')) left join `drivers` `d2` on(`r`.`reported_user_id` = `d2`.`driver_id` and `r`.`reported_user_type` = 'driver')) where `r`.`reported_user_type` = 'driver' */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `passenger_reports_view`
--

/*!50001 DROP VIEW IF EXISTS `passenger_reports_view`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `passenger_reports_view` AS select `r`.`report_id` AS `report_id`,`r`.`related_report_id` AS `related_report_id`,`r`.`reporter_id` AS `reporter_id`,`r`.`reporter_type` AS `reporter_type`,`r`.`reported_user_id` AS `reported_user_id`,`r`.`reported_user_type` AS `reported_user_type`,`r`.`report_type` AS `report_type`,`r`.`report_title` AS `report_title`,`r`.`report_description` AS `report_description`,`r`.`evidence_image` AS `evidence_image`,`r`.`ride_id` AS `ride_id`,`r`.`report_status` AS `report_status`,`r`.`admin_response` AS `admin_response`,`r`.`resolved_at` AS `resolved_at`,`r`.`resolved_by` AS `resolved_by`,`r`.`created_at` AS `created_at`,`r`.`updated_at` AS `updated_at`,`p`.`fname` AS `passenger_fname`,`p`.`lname` AS `passenger_lname`,`p`.`email` AS `passenger_email` from (`user_reports` `r` left join `passengers` `p` on(`r`.`reporter_id` = `p`.`passenger_id` and `r`.`reporter_type` = 'passenger')) where `r`.`reporter_type` = 'passenger' */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-05 15:55:20
