-- Ducitars szerkezet, adat nélkül. Forrás: paromdb2, 2026-12-09.
-- A shardolt táblákból egy minta van. A többi shard sémája azonos.
--
-- Tábla szerkezet: `contacts`
--

CREATE TABLE IF NOT EXISTS `contacts` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
  `owner_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `contact_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `contact_type` enum('levél','kedvenc','tiltott','fórum','érdektelen') NOT NULL,
  PRIMARY KEY (`id`),
  KEY `contact_type` (`contact_type`),
  KEY `contact_id` (`contact_id`),
  KEY `owner_id` (`owner_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=85292 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `contacts_0000`
--

CREATE TABLE IF NOT EXISTS `contacts_0000` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
  `owner_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `contact_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `contact_type` enum('levél','kedvenc','tiltott','fórum','érdektelen') DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `owner_id` (`owner_id`),
  KEY `contact_id` (`contact_id`),
  KEY `contact_type` (`contact_type`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=1402 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `contacts_schema`
--

CREATE TABLE IF NOT EXISTS `contacts_schema` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
  `owner_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `contact_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `contact_type` enum('levél','kedvenc','tiltott','fórum','érdektelen') NOT NULL,
  PRIMARY KEY (`id`),
  KEY `contact_type` (`contact_type`),
  KEY `contact_id` (`contact_id`),
  KEY `owner_id` (`owner_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;
--
