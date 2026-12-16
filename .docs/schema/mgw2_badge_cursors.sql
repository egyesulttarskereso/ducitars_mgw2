-- A ducitars adatbázisba (DB_NAME), nem a ducitars_logs-ba.
-- Tagállapot: legfeljebb egy sor tagonként, nem napló.
-- Kézi futtatás. A PHP nem hoz létre és nem módosít táblát.

CREATE TABLE IF NOT EXISTS `mgw2_badge_cursors` (
  `member_id` int(10) unsigned NOT NULL,
  `previous_login_at` datetime DEFAULT NULL,
  `kapcsolataim_seen_at` datetime DEFAULT NULL,
  PRIMARY KEY (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
