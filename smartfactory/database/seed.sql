-- NexaPlant MES - Sample Seed Data
-- Run database/schema.sql first, or simply run setup.php in your browser/CLI.
-- Default credentials:
--   Admin:      admin@nexaplant.local / Admin@123
--   Supervisor: supervisor@nexaplant.local / Super@123
--   Operator:   operator@nexaplant.local / Oper@123

USE `nexaplant_mes`;

INSERT INTO `users` (`name`, `email`, `password`, `role`) VALUES
('Nikhil Sharma', 'admin@nexaplant.local', '$2y$10$Cvk.qdVzb2b6PbJ4FO/T..v8CawkNpEBh8ZuQ9Nhe8/RKupTsF9H6', 'Admin'),
('Sophia Chen', 'supervisor@nexaplant.local', '$2y$10$4AYVIJupYJNLFDobMAUWtuM4DM/uoebFWGzVzqhMfdtIVKcqihnVS', 'Supervisor'),
('Daniel Brooks', 'operator@nexaplant.local', '$2y$10$GeymQ6YewcImJT/npvrFvOaKwBUhVx0orG7VLYcxjT2l66tEfuDDe', 'Operator'),
('Aarav Mehta', 'aarav.operator@nexaplant.local', '$2y$10$GeymQ6YewcImJT/npvrFvOaKwBUhVx0orG7VLYcxjT2l66tEfuDDe', 'Operator');

INSERT INTO `machines` (`machine_name`, `machine_code`, `machine_type`, `status`, `location`) VALUES
('5-Axis CNC Router R2', 'NX-CNC-101', '5-Axis CNC', 'Active', 'Hall 1 - Cell A'),
('EV Battery Press 400T', 'NX-PRS-102', 'Stamping Press', 'Active', 'Hall 1 - Cell B'),
('Fiber Laser Welder W9', 'NX-LSR-103', 'Laser Welder', 'Maintenance', 'Hall 2 - Cell A'),
('Composite Cure Oven C4', 'NX-OVN-104', 'Thermal Curing', 'Active', 'Hall 2 - Cell B'),
('Precision Grinder G12', 'NX-GRD-105', 'Surface Grinder', 'Idle', 'Hall 3 - Cell A'),
('Robotic Torque Line T2', 'NX-ASM-106', 'Torque Assembly', 'Active', 'Hall 3 - Cell B');

INSERT INTO `work_orders`
(`order_number`, `product_name`, `quantity`, `completed_quantity`, `machine_id`, `assigned_operator`, `priority`, `status`, `start_date`, `due_date`) VALUES
('WO-NP-0101', 'EV Battery Tray Housing', 240, 240, 2, 3, 'High', 'Completed', DATE_SUB(CURDATE(), INTERVAL 6 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY)),
('WO-NP-0102', 'Titanium Turbine Impeller', 180, 115, 1, 4, 'Critical', 'In Progress', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY)),
('WO-NP-0103', 'Carbon Cooling Manifold', 600, 410, 4, 3, 'Medium', 'In Progress', DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY)),
('WO-NP-0104', 'Hardened Rotor Shaft', 350, 0, 5, 4, 'Low', 'Pending', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 6 DAY)),
('WO-NP-0105', 'Busbar Copper Interconnect', 200, 75, 3, 3, 'High', 'On Hold', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 2 DAY)),
('WO-NP-0106', 'Servo Actuator Subassembly', 320, 320, 6, 4, 'Medium', 'Completed', DATE_SUB(CURDATE(), INTERVAL 4 DAY), CURDATE());

INSERT INTO `production_logs`
(`work_order_id`, `produced_quantity`, `rejected_quantity`, `notes`, `recorded_by`, `created_at`) VALUES
(1, 140, 2, 'Press tonnage nominal; dimensional check passed.', 3, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(1, 100, 1, 'Completed final lot and transferred to QA.', 3, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 65, 2, '5-axis spindle runout verified at 0.004mm.', 4, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 50, 1, 'Coolant flow steady; surface finish nominal.', 4, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 210, 4, 'Autoclave cycle #18 completed at 185C.', 3, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 200, 3, 'Shift B curing run passed ultrasonic scan.', 3, DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(5, 75, 2, 'Held for laser optic lens alignment.', 3, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 320, 2, 'Torque calibration verified across all 6 spindles.', 4, DATE_SUB(NOW(), INTERVAL 5 HOUR));

INSERT INTO `downtime_logs`
(`machine_id`, `reason`, `description`, `start_time`, `end_time`, `status`, `recorded_by`) VALUES
(3, 'Optic Lens Contamination', 'Protective quartz window fouled during copper weld; cleaning & recalibration in progress.', DATE_SUB(NOW(), INTERVAL 3 HOUR), NULL, 'Active', 3),
(1, 'Tool Magazine Sensor', 'Proximity switch replaced on pocket #14.', DATE_SUB(NOW(), INTERVAL 68 HOUR), DATE_SUB(NOW(), INTERVAL 66 HOUR), 'Resolved', 2),
(2, 'Hydraulic Valve Seal', 'Replaced proportional relief seal during preventive check.', DATE_SUB(NOW(), INTERVAL 42 HOUR), DATE_SUB(NOW(), INTERVAL 40 HOUR), 'Resolved', 1);
