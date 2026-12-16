-- Ducitárs mobil gateway hozzáadó séma. A profilszókincset nem írja át.
-- MySQL 5.1: nincs ADD COLUMN IF NOT EXISTS. A scripts/ducitars_schema_apply.php
-- az information_schema alapján csak a hiányzót futtatja, az /admin felületről.
-- A kérés-útvonal nem futtat DDL-t. A parom_distances nem szerepel.

-- Négy push-kapcsoló a három adattábla végére. Default yes.
ALTER TABLE `ducitars`.`members_datas`
  ADD COLUMN `alert_push_mail` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_newsletter` enum('yes','no') NOT NULL DEFAULT 'yes';

ALTER TABLE `ducitars`.`members_datas_archive`
  ADD COLUMN `alert_push_mail` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_newsletter` enum('yes','no') NOT NULL DEFAULT 'yes';

ALTER TABLE `ducitars`.`members_datas_hibernated`
  ADD COLUMN `alert_push_mail` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',
  ADD COLUMN `alert_push_newsletter` enum('yes','no') NOT NULL DEFAULT 'yes';

-- Csak akkor, ha az élő COLUMN_TYPE a dump értékkészlete.
ALTER TABLE `ducitars`.`vip`
  MODIFY `type` enum('','dropcharge','card','legtobbismeros.hu - 5nap','coupon','igazabolszerelem.hu - 5nap','parkapcsolatklinika.hu - 5nap','coupon_code','kuponvilag.hu - 5nap','vatera.hu - 3nap','mobilvasarlas','paypal_rec','otp_rec','proaktivdirekt.com - 1nap','fundamenta - 1nap','appstore','appstore_init','appstore_rec','googleplay_init','googleplay_rec') NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS `ducitars`.`mgw2_refresh_tokens` (
  `token_hash` binary(32) NOT NULL,
  `member_id` mediumint(8) unsigned NOT NULL,
  `expires_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars`.`mgw2_badge_cursors` (
  `member_id` int(10) unsigned NOT NULL,
  `previous_login_at` datetime DEFAULT NULL,
  `kapcsolataim_seen_at` datetime DEFAULT NULL,
  PRIMARY KEY (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- Az is_ai az 1000 mail_NNNN shardra és a templates táblára a
-- scripts/tmp_add_mail_is_ai.php viszi fel, táblánként, újrafuttathatóan.
-- ALTER TABLE `ducitars_mail`.`mail_0000` ADD COLUMN `is_ai` ENUM('no','yes') NOT NULL DEFAULT 'no';
-- ALTER TABLE `ducitars_mail`.`templates` ADD COLUMN `is_ai` ENUM('no','yes') NOT NULL DEFAULT 'no';

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`spam_alert_day` (
  `user_id` mediumint(8) unsigned NOT NULL,
  `alert_date` date NOT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`profile_report` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reporter_id` mediumint(8) unsigned NOT NULL,
  `reported_id` mediumint(8) unsigned NOT NULL,
  `reported_at` datetime NOT NULL,
  `reason` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `reporter_reported` (`reporter_id`, `reported_id`, `reported_at`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`profile_ai_bio` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` mediumint(8) unsigned NOT NULL,
  `kind` enum('myself','ideal') NOT NULL,
  `created_at` datetime NOT NULL,
  `prompt` text NOT NULL,
  `response` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_kind_day` (`user_id`, `kind`, `created_at`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_bug_report` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reported_at` datetime NOT NULL,
  `user_id` mediumint(8) unsigned DEFAULT NULL,
  `message` text NOT NULL,
  `platform` varchar(16) NOT NULL DEFAULT '',
  `app_build` varchar(16) NOT NULL DEFAULT '',
  `app_version` varchar(32) NOT NULL DEFAULT '',
  `native_build` varchar(16) NOT NULL DEFAULT '',
  `app_id` varchar(128) NOT NULL DEFAULT '',
  `built_at` varchar(64) NOT NULL DEFAULT '',
  `manufacturer` varchar(64) NOT NULL DEFAULT '',
  `model` varchar(64) NOT NULL DEFAULT '',
  `os_version` varchar(32) NOT NULL DEFAULT '',
  `android_sdk` varchar(8) NOT NULL DEFAULT '',
  `ios_version` varchar(8) NOT NULL DEFAULT '',
  `is_virtual` varchar(8) NOT NULL DEFAULT '',
  `webview_version` varchar(32) NOT NULL DEFAULT '',
  `mem_used` varchar(16) NOT NULL DEFAULT '',
  `battery_level` varchar(8) NOT NULL DEFAULT '',
  `is_charging` varchar(8) NOT NULL DEFAULT '',
  `device_id` varchar(64) NOT NULL DEFAULT '',
  `language_tag` varchar(32) NOT NULL DEFAULT '',
  `page` varchar(255) NOT NULL DEFAULT '',
  `user_agent` varchar(512) NOT NULL DEFAULT '',
  `language` varchar(32) NOT NULL DEFAULT '',
  `timezone` varchar(64) NOT NULL DEFAULT '',
  `screen` varchar(32) NOT NULL DEFAULT '',
  `viewport` varchar(32) NOT NULL DEFAULT '',
  `orientation` varchar(32) NOT NULL DEFAULT '',
  `online` varchar(8) NOT NULL DEFAULT '',
  `visibility` varchar(16) NOT NULL DEFAULT '',
  `cpu_cores` varchar(8) NOT NULL DEFAULT '',
  `device_memory` varchar(8) NOT NULL DEFAULT '',
  `touch_points` varchar(8) NOT NULL DEFAULT '',
  `network_type` varchar(16) NOT NULL DEFAULT '',
  `network_downlink` varchar(16) NOT NULL DEFAULT '',
  `network_rtt` varchar(16) NOT NULL DEFAULT '',
  `save_data` varchar(8) NOT NULL DEFAULT '',
  `logged_in` varchar(8) NOT NULL DEFAULT '',
  `recent_errors` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `reported_at` (`reported_at`),
  KEY `user_reported` (`user_id`, `reported_at`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_play_purchase` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` binary(32) NOT NULL,
  `purchase_token` varchar(512) NOT NULL,
  `member_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `product_id` char(4) NOT NULL,
  `order_id` varchar(40) NOT NULL DEFAULT '',
  `state` char(8) NOT NULL,
  `expiry` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_play_notification` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` int(10) unsigned NOT NULL,
  `event_time` bigint(20) unsigned NOT NULL,
  `notification_type` varchar(64) NOT NULL,
  `received_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event` (`purchase_id`, `event_time`, `notification_type`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_play_vip` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` int(10) unsigned NOT NULL,
  `member_id` mediumint(8) unsigned NOT NULL,
  `product_id` char(4) NOT NULL,
  `kind` enum('init','renew','revoke') NOT NULL,
  `amount` int(10) unsigned NOT NULL DEFAULT '0',
  `new_expire` datetime NOT NULL,
  `event_time` bigint(20) unsigned NOT NULL,
  `logged_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grant_once` (`purchase_id`, `event_time`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_apple_purchase` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `original_transaction_id` varchar(64) NOT NULL,
  `member_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `product_id` varchar(32) NOT NULL,
  `environment` enum('production','sandbox') NOT NULL,
  `state` char(8) NOT NULL,
  `auto_renew` tinyint(1) NOT NULL DEFAULT '0',
  `expiry` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `original_transaction_id` (`original_transaction_id`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_apple_notification` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` int(10) unsigned NOT NULL,
  `event_time` bigint(20) unsigned NOT NULL,
  `notification_type` varchar(32) NOT NULL,
  `received_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event` (`purchase_id`, `event_time`, `notification_type`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `ducitars_logs`.`mgw2_apple_vip` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` int(10) unsigned NOT NULL,
  `member_id` mediumint(8) unsigned NOT NULL,
  `product_id` varchar(32) NOT NULL,
  `kind` enum('init','renew','revoke') NOT NULL,
  `amount` int(10) unsigned NOT NULL DEFAULT '0',
  `new_expire` datetime NOT NULL,
  `event_time` bigint(20) unsigned NOT NULL,
  `logged_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grant_once` (`purchase_id`, `event_time`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
