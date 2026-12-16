-- Ducitars szerkezet, adat nélkül. Forrás: paromdb2, 2026-12-09.
-- A shardolt táblákból egy minta van. A többi shard sémája azonos.
--
-- Tábla szerkezet: `mail_0000`
--

CREATE TABLE IF NOT EXISTS `mail_0000` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `txt` text NOT NULL,
  `subject` varchar(50) NOT NULL DEFAULT '',
  `sender_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `recipient_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `owner_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `send_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `folder_name` varchar(50) NOT NULL DEFAULT '',
  `priority` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `status` enum('Unread','Read','Replied','Forwarded') NOT NULL DEFAULT 'Unread',
  `thread_id` varchar(255) NOT NULL,
  `attachments` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sender_id` (`sender_id`),
  KEY `recipient_id` (`recipient_id`),
  KEY `owner_id` (`owner_id`),
  KEY `send_time` (`send_time`),
  FULLTEXT KEY `subject` (`subject`),
  FULLTEXT KEY `folder_name` (`folder_name`),
  FULLTEXT KEY `thread_id` (`thread_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=2305 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `mailq`
--

CREATE TABLE IF NOT EXISTS `mailq` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_id` mediumint(9) NOT NULL DEFAULT '0',
  `subject` varchar(255) NOT NULL DEFAULT '',
  `body` mediumtext NOT NULL,
  `priority` smallint(5) unsigned NOT NULL DEFAULT '0',
  `date_added` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `send_after` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `alttext` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `recipient_id` (`recipient_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=208595 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `spammer_log`
--

CREATE TABLE IF NOT EXISTS `spammer_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `spammer_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `reporter_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `mail_id` int(10) unsigned NOT NULL DEFAULT '0',
  `report_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `txt` text NOT NULL,
  `subject` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `spammer_id` (`spammer_id`),
  KEY `mail_id` (`mail_id`),
  KEY `reporter_id` (`reporter_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=342 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `spammer_log_msg_board`
--

CREATE TABLE IF NOT EXISTS `spammer_log_msg_board` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `spammer_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `reporter_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `mail_id` int(10) unsigned NOT NULL DEFAULT '0',
  `report_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `txt` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `spammer_id` (`spammer_id`),
  KEY `mail_id` (`mail_id`),
  KEY `reporter_id` (`reporter_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `templates`
--

CREATE TABLE IF NOT EXISTS `templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `subject` varchar(255) NOT NULL DEFAULT '',
  `txt` text NOT NULL,
  `date_added` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `attachments` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=2361 ;
--
