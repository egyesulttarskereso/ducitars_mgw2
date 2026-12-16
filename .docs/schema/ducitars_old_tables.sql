-- Ducitars szerkezet, adat nélkül. Forrás: paromdb2, 2026-12-09.
-- A shardolt táblákból egy minta van. A többi shard sémája azonos.
--
-- Tábla szerkezet: `login_log_archive_2212`
--

CREATE TABLE IF NOT EXISTS `login_log_archive_2212` (
  `id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `userid` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `email` varchar(100) NOT NULL DEFAULT '',
  `password` varchar(20) NOT NULL DEFAULT '',
  `success` enum('yes','no') NOT NULL DEFAULT 'yes',
  `login_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `http_x_forwarded_for` text NOT NULL,
  `http_client_ip` text NOT NULL,
  `remote_addr` text NOT NULL,
  `facebook_id` bigint(20) NOT NULL,
  `facebook_access_token` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
