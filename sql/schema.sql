-- Johannesburg Infrastructure Maintenance System (JIMS)
-- Database: 8 tables, 2 triggers, 2 stored procedures and fictional sample data.
-- Run:  mysql -u root -p < sql/schema.sql
-- Tested on MySQL 5.5 (XAMPP) - also works on MySQL 8 / MariaDB.

CREATE DATABASE IF NOT EXISTS jims_db DEFAULT CHARACTER SET utf8;
USE jims_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS maintenance_history, technician_assignment, maintenance_request,
                     technician, asset, citizen, department, location;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- tables
CREATE TABLE `location` (
  `LocationID` int(11) NOT NULL AUTO_INCREMENT,
  `LocationName` varchar(100) NOT NULL,
  `Address` varchar(255) NOT NULL,
  `Suburb` varchar(100) NOT NULL,
  `PostalCode` varchar(10) NOT NULL,
  `Longitude` decimal(10,7) DEFAULT NULL,
  `Latitude` decimal(10,7) DEFAULT NULL,
  `Landmark` varchar(150) DEFAULT NULL,
  PRIMARY KEY (`LocationID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `department` (
  `DepartmentID` int(11) NOT NULL,
  `DepartmentName` varchar(100) NOT NULL,
  `ContactNumber` varchar(20) NOT NULL,
  `LocationID` int(11) NOT NULL,
  PRIMARY KEY (`DepartmentID`),
  UNIQUE KEY `DepartmentName` (`DepartmentName`),
  KEY `LocationID` (`LocationID`),
  CONSTRAINT `department_ibfk_1` FOREIGN KEY (`LocationID`) REFERENCES `location` (`LocationID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `citizen` (
  `CitizenID` int(11) NOT NULL AUTO_INCREMENT,
  `FirstName` varchar(50) NOT NULL,
  `LastName` varchar(50) NOT NULL,
  `PhoneNumber` varchar(20) NOT NULL,
  `Email` varchar(100) DEFAULT NULL,
  `LocationID` int(11) NOT NULL,
  PRIMARY KEY (`CitizenID`),
  UNIQUE KEY `PhoneNumber` (`PhoneNumber`),
  UNIQUE KEY `Email` (`Email`),
  KEY `LocationID` (`LocationID`),
  CONSTRAINT `citizen_ibfk_1` FOREIGN KEY (`LocationID`) REFERENCES `location` (`LocationID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `asset` (
  `AssetID` int(11) NOT NULL,
  `AssetType` varchar(50) NOT NULL,
  `InstallationDate` date NOT NULL,
  `ConditionStatus` varchar(50) DEFAULT NULL,
  `LocationID` int(11) NOT NULL,
  PRIMARY KEY (`AssetID`),
  KEY `LocationID` (`LocationID`),
  CONSTRAINT `asset_ibfk_1` FOREIGN KEY (`LocationID`) REFERENCES `location` (`LocationID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `technician` (
  `TechnicianID` int(11) NOT NULL,
  `FirstName` varchar(50) NOT NULL,
  `LastName` varchar(50) NOT NULL,
  `PhoneNumber` varchar(20) NOT NULL,
  `JobTitle` varchar(50) NOT NULL,
  `DepartmentID` int(11) NOT NULL,
  PRIMARY KEY (`TechnicianID`),
  UNIQUE KEY `PhoneNumber` (`PhoneNumber`),
  KEY `DepartmentID` (`DepartmentID`),
  CONSTRAINT `technician_ibfk_1` FOREIGN KEY (`DepartmentID`) REFERENCES `department` (`DepartmentID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `maintenance_request` (
  `RequestID` int(11) NOT NULL AUTO_INCREMENT,
  `CitizenID` int(11) NOT NULL,
  `AssetID` int(11) NOT NULL,
  `DepartmentID` int(11) NOT NULL,
  `RequestDate` date NOT NULL,
  `IssueType` varchar(100) NOT NULL,
  `Description` text,
  `PriorityLevel` enum('Low','Medium','High','Emergency') DEFAULT NULL,
  `Status` enum('Pending','Assigned','In Progress','Completed','Cancelled','Needs Follow-up') DEFAULT NULL,
  PRIMARY KEY (`RequestID`),
  UNIQUE KEY `CitizenID` (`CitizenID`,`AssetID`,`IssueType`,`RequestDate`),
  KEY `AssetID` (`AssetID`),
  KEY `DepartmentID` (`DepartmentID`),
  CONSTRAINT `maintenance_request_ibfk_1` FOREIGN KEY (`CitizenID`) REFERENCES `citizen` (`CitizenID`),
  CONSTRAINT `maintenance_request_ibfk_2` FOREIGN KEY (`AssetID`) REFERENCES `asset` (`AssetID`),
  CONSTRAINT `maintenance_request_ibfk_3` FOREIGN KEY (`DepartmentID`) REFERENCES `department` (`DepartmentID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `technician_assignment` (
  `AssignmentID` int(11) NOT NULL AUTO_INCREMENT,
  `RequestID` int(11) NOT NULL,
  `TechnicianID` int(11) NOT NULL,
  `AssignmentDate` date NOT NULL,
  `AssignmentStatus` varchar(50) NOT NULL,
  `CompletionDate` date DEFAULT NULL,
  PRIMARY KEY (`AssignmentID`),
  UNIQUE KEY `RequestID` (`RequestID`,`TechnicianID`),
  KEY `TechnicianID` (`TechnicianID`),
  CONSTRAINT `technician_assignment_ibfk_1` FOREIGN KEY (`RequestID`) REFERENCES `maintenance_request` (`RequestID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `technician_assignment_ibfk_2` FOREIGN KEY (`TechnicianID`) REFERENCES `technician` (`TechnicianID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `maintenance_history` (
  `RepairID` int(11) NOT NULL AUTO_INCREMENT,
  `RequestID` int(11) NOT NULL,
  `TechnicianID` int(11) NOT NULL,
  `RepairDate` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `RepairNotes` text,
  `RepairCost` decimal(10,2) unsigned DEFAULT NULL,
  `CompletionStatus` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`RepairID`),
  KEY `RequestID` (`RequestID`),
  KEY `TechnicianID` (`TechnicianID`),
  CONSTRAINT `maintenance_history_ibfk_1` FOREIGN KEY (`RequestID`) REFERENCES `maintenance_request` (`RequestID`),
  CONSTRAINT `maintenance_history_ibfk_2` FOREIGN KEY (`TechnicianID`) REFERENCES `technician` (`TechnicianID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- ---------------------------------------------------------------- triggers
DROP TRIGGER IF EXISTS update_request_after_repair;
DROP TRIGGER IF EXISTS check_completion_date_before_insert;
DELIMITER $$

-- When a repair is logged as Completed, the request is marked Completed automatically
CREATE TRIGGER update_request_after_repair
AFTER INSERT ON maintenance_history
FOR EACH ROW
BEGIN
    IF NEW.CompletionStatus = 'Completed' THEN
        UPDATE maintenance_request SET Status = 'Completed' WHERE RequestID = NEW.RequestID;
    END IF;
END$$

-- A job cannot be completed before it was assigned
CREATE TRIGGER check_completion_date_before_insert
BEFORE INSERT ON technician_assignment
FOR EACH ROW
BEGIN
    IF NEW.CompletionDate IS NOT NULL AND NEW.CompletionDate < NEW.AssignmentDate THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Completion date cannot be earlier than assignment date';
    END IF;
END$$

-- ---------------------------------------------------------------- stored procedures
DROP PROCEDURE IF EXISTS assign_technician_to_request$$
CREATE PROCEDURE assign_technician_to_request(IN p_RequestID INT, IN p_TechnicianID INT)
BEGIN
    INSERT INTO technician_assignment (RequestID, TechnicianID, AssignmentDate, AssignmentStatus, CompletionDate)
    VALUES (p_RequestID, p_TechnicianID, CURDATE(), 'Assigned', NULL);

    UPDATE maintenance_request SET Status = 'Assigned' WHERE RequestID = p_RequestID;
END$$

DROP PROCEDURE IF EXISTS count_pending_requests$$
CREATE PROCEDURE count_pending_requests()
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE v_RequestID INT;
    DECLARE pending_count INT DEFAULT 0;
    DECLARE request_cursor CURSOR FOR
        SELECT RequestID FROM maintenance_request WHERE Status = 'Pending';
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    OPEN request_cursor;
    read_loop: LOOP
        FETCH request_cursor INTO v_RequestID;
        IF done THEN
            LEAVE read_loop;
        END IF;
        SET pending_count = pending_count + 1;
    END LOOP;
    CLOSE request_cursor;

    SELECT pending_count AS TotalPendingRequests;
END$$

DELIMITER ;

-- ---------------------------------------------------------------- sample data (fictional people)
SET FOREIGN_KEY_CHECKS = 0;
INSERT INTO `location` VALUES (1,'City of Johannesburg Metropolitan Centre','158 Civic Boulevard','Braamfontein','2001',28.0396700,-26.1914900,'City of Johannesburg municipal headquarters'),
  (2,'Hillbrow Central Area','Quartz Street','Hillbrow','2001',28.0504600,-26.1919300,'Close to Joubert Park'),
  (3,'Ponte City Area','Lily Avenue','Berea','2198',28.0608000,-26.1902700,'Near Ponte City Apartments'),
  (4,'Banker Street Hillbrow Area','108 Banker Street','Hillbrow','2001',28.0519000,-26.1879100,'Near Hillbrow Tower'),
  (5,'Parktown Area','15 Wellington Road','Parktown','2193',28.0380200,-26.1839800,'Near Parktown Boys High School'),
  (6,'Public Works Johannesburg Regional Office','78 De Korte Street','Braamfontein','2000',28.0353500,-26.1936700,'Close to Wits University'),
  (7,'Braamfontein Civic Precinct','Civic Boulevard','Braamfontein','2000',28.0396700,-26.1914900,'Near City of Johannesburg offices'),
  (8,'City Power Johannesburg','40 Heronmere Road','Reuven','2091',28.0299800,-26.2318300,'Industrial Reuven Area'),
  (9,'Johannesburg Roads Agency','75 Helen Joseph Street','Johannesburg Central','2000',28.0401600,-26.2036600,'Near Johannesburg City Library'),
  (10,'Johannesburg Water Head Office','65 Ntemi Piliso Street','Newtown','2001',28.0323700,-26.1963400,'Near Newtown Junction');

INSERT INTO `department` VALUES (1,'Water and Sanitation','0113755911',10),
  (2,'Electricity','0114907000',8),
  (3,'Roads and Transport','0112985000',9),
  (4,'Public Works','0114076111',6),
  (5,'Municipal Administration','0114076111',1);

INSERT INTO `citizen` VALUES (1,'Thabo','Mokoena','0712345678','thabo.mokoena@email.com',2),
  (2,'Lerato','Ndlovu','0723456789','lerato.ndlovu@email.com',3),
  (3,'Sipho','Dlamini','0734567890','sipho.dlamini@email.com',4),
  (4,'Aisha','Khan','0745678901','aisha.khan@email.com',5),
  (5,'Nomsa','Mabaso','0756789012','nomsa.mabaso@email.com',7),
  (6,'Karabo','Molefe','0767890123','karabo.molefe@email.com',2),
  (7,'Ayanda','Nkosi','0778901234','ayanda.nkosi@email.com',3),
  (8,'Michael','Smith','0789012345','michael.smith@email.com',5),
  (9,'Naledi','Zulu','0790123456','naledi.zulu@email.com',10),
  (10,'James','Meyer','0811234567','james.meyer@email.com',4);

INSERT INTO `asset` VALUES (101,'Road','2021-03-17','Damaged',2),
  (102,'Streetlight','2020-08-22','Poor',2),
  (103,'Water Pipe','2019-12-10','Damaged',3),
  (104,'Road','2015-02-18','Poor',4),
  (105,'Traffic Light','2022-01-31','Fair',5),
  (106,'Water Pipe','2023-05-12','Poor',7),
  (107,'Streetlight','2020-07-05','Damaged',3),
  (108,'Road','2021-12-02','Fair',9),
  (109,'Drainage System','2026-02-18','Poor',4),
  (110,'Electrical Box','2024-02-14','Damaged',5);

INSERT INTO `technician` VALUES (1,'Neo','Mokoena','0712346778','Water Systems Technician',1),
  (2,'Lerato','Ndlovu','0723456789','Electrical Technician',2),
  (3,'Thabo','Dlamini','0734567890','Road Maintenance Technician',3),
  (4,'Aisha','Khan','0745678901','Public Works Technician',4),
  (5,'Sipho','Zulu','0756789012','Municipal Support Technician',5),
  (6,'Naledi','Mabaso','0767890123','Pipe Repair Technician',1),
  (7,'James','Meyer','0778901234','Streetlight Technician',2),
  (8,'Ayanda','Nkosi','0789012345','Road Infrastructure Technician',3),
  (9,'Michael','Smith','0790123456','Building Maintenance Technician',4),
  (10,'Karabo','Molefe','0811234567','Administrative Support Technician',5);

INSERT INTO `maintenance_request` VALUES (1,1,101,3,'2026-05-01','Pothole','Large pothole causing traffic delays in Hillbrow Central Area.','High','Needs Follow-up'),
  (2,2,103,1,'2026-05-02','Burst Water Pipe','Water pipe leaking heavily near Ponte City Area.','Emergency','In Progress'),
  (3,3,102,2,'2026-05-03','Streetlight Failure','Streetlight not functioning at night in Hillbrow Central Area.','Medium','Assigned'),
  (4,4,104,3,'2026-05-04','Road Damage','Cracked road surface near Banker Street Hillbrow Area.','Medium','Needs Follow-up'),
  (5,5,105,2,'2026-05-05','Traffic Light Failure','Traffic light flashing incorrectly near Parktown Area.','High','Assigned'),
  (6,6,106,1,'2026-05-06','Water Leak','Continuous water leakage reported near Braamfontein Civic Precinct.','High','Assigned'),
  (7,7,107,2,'2026-05-07','Streetlight Damage','Broken streetlight pole after vehicle accident near Ponte City Area.','High','In Progress'),
  (8,8,108,3,'2026-05-08','Pothole','Multiple potholes reported near Johannesburg Central Taxi Rank.','High','Needs Follow-up'),
  (9,9,109,4,'2026-05-09','Blocked Drain','Drainage system blocked causing flooding in Hillbrow.','Medium','Assigned'),
  (10,10,110,2,'2026-05-10','Electrical Fault','Electrical box sparking near Parktown Area.','Emergency','Completed');

INSERT INTO `technician_assignment` VALUES (1,1,3,'2026-05-02','Completed','2026-05-04'),
  (2,1,8,'2026-05-02','Completed','2026-05-04'),
  (3,2,1,'2026-05-03','In Progress',NULL),
  (4,2,6,'2026-05-03','In Progress',NULL),
  (5,3,2,'2026-05-04','Assigned',NULL),
  (6,3,7,'2026-05-04','Assigned',NULL),
  (7,4,3,'2026-05-05','Completed','2026-05-07'),
  (8,4,8,'2026-05-05','Completed','2026-05-07'),
  (9,5,2,'2026-05-06','Assigned',NULL),
  (10,5,7,'2026-05-06','Assigned',NULL),
  (12,6,1,'2026-05-23','Assigned',NULL);

INSERT INTO `maintenance_history` VALUES (1,1,3,'2026-05-23 15:07:02','Pothole was filled with asphalt and compacted successfully.',850.50,'Completed'),
  (2,1,8,'2026-05-23 15:07:02','Road surface was inspected after pothole repair.',250.00,'Completed'),
  (3,2,1,'2026-05-23 15:07:02','Burst pipe was inspected and water supply was temporarily isolated.',1200.00,'Pending Follow-up'),
  (4,2,6,'2026-05-23 15:07:02','Pipe repair materials were requested for final repair.',600.00,'Pending Follow-up'),
  (5,4,3,'2026-05-23 15:07:02','Cracked road surface was repaired using road patching material.',1450.00,'Completed'),
  (6,4,8,'2026-05-23 15:07:02','Road section was checked and reopened for traffic.',300.00,'Completed'),
  (7,3,2,'2026-05-23 15:07:02','Streetlight fault was inspected and replacement bulb was ordered.',320.00,'Pending Follow-up'),
  (8,5,7,'2026-05-23 15:07:02','Traffic light controller was inspected and reset.',950.00,'Completed'),
  (10,10,2,'2026-05-23 22:31:05','Electrical box fault repaired successfully.',1800.00,'Completed');

SET FOREIGN_KEY_CHECKS = 1;
