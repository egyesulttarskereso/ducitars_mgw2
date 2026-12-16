-- A mobil GA4 napló. A ducitars_mgw2_additive.sql már lefutott.
-- MySQL 5.1: CREATE TABLE IF NOT EXISTS, MyISAM, latin1.
-- A PHP kérés-útvonal nem futtat DDL-t. Hiányzó táblánál az esemény kimarad.

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_ga_client` (
  `member_id` mediumint(8) unsigned NOT NULL,
  `platform` enum('android','ios') NOT NULL,
  `app_instance_id` char(32) NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_ga_once` (
  `member_id` mediumint(8) unsigned NOT NULL,
  `event_name` varchar(32) NOT NULL,
  `logged_at` datetime NOT NULL,
  PRIMARY KEY (`member_id`, `event_name`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
