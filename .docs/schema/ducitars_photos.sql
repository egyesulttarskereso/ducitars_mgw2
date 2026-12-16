-- Ducitars szerkezet, adat nélkül. Forrás: paromdb2, 2026-12-09.
-- A shardolt táblákból egy minta van. A többi shard sémája azonos.
--
-- Tábla szerkezet: `ask_photo`
--

CREATE TABLE IF NOT EXISTS `ask_photo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL,
  `asked_member_id` int(10) unsigned NOT NULL,
  `adate` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `asked_member_id` (`asked_member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `photo_moderator`
--

CREATE TABLE IF NOT EXISTS `photo_moderator` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `photo_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `upload_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `start_moderate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=20514 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `photo_offer`
--

CREATE TABLE IF NOT EXISTS `photo_offer` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `photo_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `upload_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=3 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `photos_00`
--

CREATE TABLE IF NOT EXISTS `photos_00` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `owner_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `upload_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `description` varchar(255) NOT NULL DEFAULT '',
  `visible` enum('public','private') NOT NULL DEFAULT 'public',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `owner_id` (`owner_id`),
  KEY `upload_date` (`upload_date`),
  KEY `visible` (`visible`),
  FULLTEXT KEY `description` (`description`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=339 ;

-- --------------------------------------------------------

--
