-- Create overdue_penalties table
CREATE TABLE IF NOT EXISTS `overdue_penalties` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `borrow_record_id` int(11) NOT NULL,
  `borrower_id` varchar(50) NOT NULL,
  `borrower_name` varchar(255) NOT NULL,
  `book_id` int(11) NOT NULL,
  `days_overdue` int(11) NOT NULL,
  `penalty_type` varchar(100) NOT NULL,
  `consequence` text NOT NULL,
  `status` enum('active','resolved') NOT NULL DEFAULT 'active',
  `date_added` datetime NOT NULL,
  `date_resolved` datetime DEFAULT NULL,
  `added_by` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `borrow_record_id` (`borrow_record_id`),
  KEY `borrower_id` (`borrower_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

