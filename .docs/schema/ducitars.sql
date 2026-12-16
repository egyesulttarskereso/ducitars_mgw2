-- Ducitars szerkezet, adat nélkül. Forrás: paromdb2, 2026-12-09.
-- A shardolt táblákból egy minta van. A többi shard sémája azonos.
--
-- Tábla szerkezet: `admin_logs`
--

CREATE TABLE IF NOT EXISTS `admin_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `datum` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `esemeny` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `datum` (`datum`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5441043 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `blocked_email_content`
--

CREATE TABLE IF NOT EXISTS `blocked_email_content` (
  `txt` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `blocked_emails`
--

CREATE TABLE IF NOT EXISTS `blocked_emails` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `block_date` date NOT NULL,
  `reason` varchar(255) CHARACTER SET latin2 COLLATE latin2_hungarian_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `email` (`email`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=168 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `city`
--

CREATE TABLE IF NOT EXISTS `city` (
  `id` smallint(5) unsigned NOT NULL DEFAULT '0',
  `nev` varchar(255) NOT NULL DEFAULT '',
  `nev_orszaggal` varchar(255) NOT NULL,
  `coord_x` smallint(5) unsigned NOT NULL DEFAULT '0',
  `coord_y` smallint(5) unsigned NOT NULL DEFAULT '0',
  `tipus` varchar(255) NOT NULL DEFAULT '',
  `megye` smallint(3) unsigned NOT NULL DEFAULT '0',
  `irsz` smallint(5) unsigned NOT NULL DEFAULT '0',
  `mn` varchar(255) NOT NULL,
  `hol` varchar(255) NOT NULL,
  `lat` decimal(9,6) NOT NULL,
  `lng` decimal(9,6) NOT NULL,
  `ekezet_nelkul` varchar(255) NOT NULL,
  `nev_latin2` varchar(255) CHARACTER SET latin2 COLLATE latin2_hungarian_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ekezet_nelkul` (`ekezet_nelkul`),
  KEY `nev` (`nev`),
  FULLTEXT KEY `nev_orszaggal` (`nev_orszaggal`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `click_counter`
--

CREATE TABLE IF NOT EXISTS `click_counter` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
  `url` text NOT NULL,
  `comment` varchar(255) CHARACTER SET latin2 COLLATE latin2_hungarian_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=6 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `click_counter_log`
--

CREATE TABLE IF NOT EXISTS `click_counter_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `click_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `click_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `remote_addr` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `click_id` (`click_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 PACK_KEYS=0 AUTO_INCREMENT=2159 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `counters`
--

CREATE TABLE IF NOT EXISTS `counters` (
  `name` char(30) NOT NULL DEFAULT '',
  `counter` bigint(20) NOT NULL DEFAULT '0',
  UNIQUE KEY `name` (`name`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `event_log`
--

CREATE TABLE IF NOT EXISTS `event_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `who` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `whom` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `what` enum('levelet_ir','megnez','parkerdest_ir') NOT NULL DEFAULT 'levelet_ir',
  `when` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `who` (`who`),
  KEY `whom` (`whom`),
  KEY `what` (`what`),
  KEY `when` (`when`),
  KEY `whowhomwhat` (`who`,`whom`,`what`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=3679729 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `help`
--

CREATE TABLE IF NOT EXISTS `help` (
  `id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `subid` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) COLLATE latin2_hungarian_ci NOT NULL DEFAULT '',
  `help_txt` text COLLATE latin2_hungarian_ci NOT NULL,
  PRIMARY KEY (`id`,`subid`),
  KEY `subid` (`subid`),
  KEY `id` (`id`),
  FULLTEXT KEY `title` (`title`),
  FULLTEXT KEY `help_txt` (`help_txt`)
) ENGINE=MyISAM DEFAULT CHARSET=latin2 COLLATE=latin2_hungarian_ci;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `hibernated_return_alert`
--

CREATE TABLE IF NOT EXISTS `hibernated_return_alert` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `hibernated_member_id` int(10) unsigned NOT NULL,
  `member_id` int(10) unsigned NOT NULL,
  `datum` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5505 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `ivr_calls`
--

CREATE TABLE IF NOT EXISTS `ivr_calls` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `dest_member_id` int(10) unsigned NOT NULL DEFAULT '0',
  `call_length` int(11) NOT NULL DEFAULT '0',
  `status` varchar(255) NOT NULL DEFAULT '',
  `call_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=349014 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `kadmin_users`
--

CREATE TABLE IF NOT EXISTS `kadmin_users` (
  `user` varchar(255) NOT NULL,
  `pw` varchar(255) NOT NULL,
  `admin` enum('yes','no') NOT NULL DEFAULT 'no',
  UNIQUE KEY `user` (`user`),
  KEY `pw` (`pw`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `login_log`
--

CREATE TABLE IF NOT EXISTS `login_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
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
  PRIMARY KEY (`id`),
  KEY `userid` (`userid`),
  KEY `login_date` (`login_date`),
  KEY `success` (`success`),
  FULLTEXT KEY `email` (`email`),
  FULLTEXT KEY `remote_addr` (`remote_addr`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=1764837 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `login_log_archive`
--

CREATE TABLE IF NOT EXISTS `login_log_archive` (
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
--
-- Tábla szerkezet: `logout_counter`
--

CREATE TABLE IF NOT EXISTS `logout_counter` (
  `address` varchar(255) NOT NULL DEFAULT '',
  `counter` bigint(20) NOT NULL DEFAULT '0',
  `last_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `partner` varchar(50) NOT NULL DEFAULT '',
  KEY `address` (`address`),
  KEY `partner` (`partner`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `mail_alert_sms`
--

CREATE TABLE IF NOT EXISTS `mail_alert_sms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL DEFAULT '0',
  `phonenum` varchar(15) NOT NULL DEFAULT '',
  `keyword` varchar(20) NOT NULL DEFAULT '',
  `message` varchar(255) NOT NULL DEFAULT '',
  `mo` varchar(30) NOT NULL DEFAULT '',
  `smsn` varchar(255) NOT NULL DEFAULT '',
  `servicename` varchar(255) NOT NULL DEFAULT '',
  `guid` varchar(255) NOT NULL DEFAULT '',
  `daily_max` enum('1','3','5','10','no_limit') NOT NULL DEFAULT '10',
  `only_favourites` int(10) unsigned NOT NULL DEFAULT '0',
  `reg_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `status` enum('active','stopped','') NOT NULL DEFAULT 'active',
  `last_sms` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `status` (`status`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=4818 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `mail_alert_sms_actions`
--

CREATE TABLE IF NOT EXISTS `mail_alert_sms_actions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL DEFAULT '0',
  `mail_from_id` int(10) unsigned NOT NULL DEFAULT '0',
  `message` varchar(255) NOT NULL DEFAULT '',
  `smsdate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `smsdate` (`smsdate`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=59548 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members`
--

CREATE TABLE IF NOT EXISTS `members` (
  `id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `email` varchar(100) NOT NULL DEFAULT '',
  `status` enum('registered','active','deleted','gold','hibernated') NOT NULL DEFAULT 'registered',
  `name` varchar(50) NOT NULL DEFAULT '',
  `gender` enum('nõ','férfi') NOT NULL DEFAULT 'nõ',
  `referrer` varchar(50) NOT NULL DEFAULT 'p',
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `gender` (`gender`),
  FULLTEXT KEY `email` (`email`),
  FULLTEXT KEY `name` (`name`),
  FULLTEXT KEY `referrer` (`referrer`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_counters`
--

CREATE TABLE IF NOT EXISTS `members_counters` (
  `id` mediumint(9) NOT NULL DEFAULT '0',
  `last_seen_id` mediumint(9) NOT NULL DEFAULT '0',
  `last_seen_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `seen_counter` int(11) unsigned NOT NULL DEFAULT '0',
  `forum_char_counter` bigint(20) unsigned NOT NULL DEFAULT '0',
  `mail_char_counter` bigint(20) unsigned NOT NULL DEFAULT '0',
  `subscription_remaining_mails` tinyint(3) unsigned NOT NULL DEFAULT '7',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_datas`
--

CREATE TABLE IF NOT EXISTS `members_datas` (
  `id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `old_user_id` int(10) unsigned NOT NULL,
  `password_enc` varchar(255) NOT NULL,
  `reg_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `subscription_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `newsletter` enum('yes','no') NOT NULL DEFAULT 'yes',
  `edm` enum('yes','no') NOT NULL DEFAULT 'yes',
  `ivr` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_mail` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_newbie` enum('no','1','2','7') NOT NULL DEFAULT '1',
  `alert_member_offer` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_moderation` enum('on','off') NOT NULL DEFAULT 'on',
  `alert_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_new_pic` enum('yes','no') NOT NULL,
  `alert_ask_photo` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_mail_counter` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_sunday` enum('yes','no') NOT NULL DEFAULT 'yes',
  `adverts` enum('yes','no') NOT NULL DEFAULT 'yes',
  `birthday` date NOT NULL DEFAULT '0000-00-00',
  `zodiac` enum('bak','vízönt&#337;','halak','kos','bika','ikrek','rák','oroszlán','sz&#369;z','mérleg','skorpió','nyilas') NOT NULL DEFAULT 'bak',
  `has_photo` enum('yes','no') NOT NULL DEFAULT 'no',
  `sexuality` enum('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT 'heteroszexuális',
  `residence2` smallint(6) unsigned NOT NULL DEFAULT '0',
  `residence_district` enum('','I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII','XIII','XIV','XV','XVI','XVII','XVIII','XIX','XX','XXI','XXII','XXIII') NOT NULL,
  `mobile_num` varchar(11) NOT NULL DEFAULT '',
  `sexuality_female` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `sexuality_male` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `build` enum('- nincs kitöltve -','telt','mackós','átlagos','sportos') NOT NULL DEFAULT '- nincs kitöltve -',
  `children` enum('- nincs kitöltve -','nincsenek','velem élnek','részben velem élnek','nem velem élnek') NOT NULL DEFAULT '- nincs kitöltve -',
  `children_want` enum('- nincs kitöltve -','nem','igen','nem tudom') NOT NULL DEFAULT '- nincs kitöltve -',
  `hair_color` enum('- nincs kitöltve -','fekete','barna','világosbarna','sz&#337;ke','vörös','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `eye_color` enum('- nincs kitöltve -','barna','fekete','zöld','kék','szürke','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `marital_status` enum('- nincs kitöltve -','egyedülálló','elvált','válófélben','különél&#337;','özvegy') NOT NULL DEFAULT '- nincs kitöltve -',
  `school` enum('- nincs kitöltve -','f&#337;iskola','egyetem','középiskola','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `job_type` enum('- nincs kitöltve -','teljes munkaid&#337;ben','részmunkaid&#337;ben','home office','visszavonult','munkanélküli','vállalkozó') NOT NULL DEFAULT '- nincs kitöltve -',
  `job` enum('- nincs kitöltve -','pénzügy','adminisztráció','IT','kétkezi','pedagógia','média','menedzsment','egészségügy','jog','gyártás','állami szféra','marketing','tudomány','közlekedés','vendéglátás','vállalkozó','egyéb') NOT NULL,
  `humor` set('sziporkázó','szarkasztikus','bolondos','átlagos') NOT NULL,
  `smoking` enum('- nincs kitöltve -','nem','igen','alkalmanként') NOT NULL DEFAULT '- nincs kitöltve -',
  `drinking` enum('- nincs kitöltve -','nem','igen','ritkán') NOT NULL DEFAULT '- nincs kitöltve -',
  `about_me` text NOT NULL,
  `s_about` text NOT NULL,
  `s_residence2` smallint(6) NOT NULL DEFAULT '0',
  `s_sexuality_female` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `s_sexuality_male` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `min_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `max_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_min_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_max_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_min_height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_max_height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_build` set('telt','mackós','átlagos','sportos') NOT NULL DEFAULT '',
  `s_children` set('nincsenek','velem élnek','részben velem élnek','nem velem élnek') NOT NULL DEFAULT '',
  `s_children_want` set('nem','igen','nem tudom') NOT NULL,
  `s_zodiac` set('bak','vízönt&#337;','halak','kos','bika','ikrek','rák','oroszlán','sz&#369;z','mérleg','skorpió','nyilas') NOT NULL DEFAULT '',
  `s_hair_color` set('fekete','barna','világosbarna','sz&#337;ke','vörös','egyéb') NOT NULL DEFAULT '',
  `s_eye_color` set('barna','fekete','zöld','kék','szürke','egyéb') NOT NULL DEFAULT '',
  `s_marital_status` set('egyedülálló','elvált','külön él házastársától','házas','özvegy') NOT NULL DEFAULT '',
  `s_school` set('f&#337;iskola','egyetem','középiskola','egyéb') NOT NULL DEFAULT '',
  `s_job_type` set('teljes munkaid&#337;ben','részmunkaid&#337;ben','home office','visszavonult','munkanélküli','vállalkozó') NOT NULL DEFAULT '',
  `s_job` set('pénzügy','adminisztráció','IT','kétkezi','pedagógia','média','menedzsment','egészségügy','jog','gyártás','állami szféra','marketing','tudomány','közlekedés','vendéglátás','vállalkozó','egyéb') NOT NULL,
  `s_humor` set('sziporkázó','szarkasztikus','bolondos','átlagos') NOT NULL,
  `s_smoking` set('nem','igen','alkalmanként') NOT NULL DEFAULT '',
  `s_drinking` set('nem','igen','ritkán') NOT NULL DEFAULT '',
  `s_horoscope` set('nem hiszek a horoszkópokban','kicsit hiszek a horoszkópokban','nagyon hiszek a horoszkópokban') NOT NULL DEFAULT '',
  `visibility` enum('full','no_photo','no_about','no_photo_about','no','contacted') NOT NULL DEFAULT 'full',
  `floating_ad` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_sound` enum('yes','no') NOT NULL DEFAULT 'yes',
  `favourite_book` varchar(255) NOT NULL,
  `favourite_food` varchar(255) NOT NULL,
  `favourite_drink` varchar(255) NOT NULL,
  `favourite_film` varchar(255) NOT NULL,
  `favourite_music` varchar(255) NOT NULL,
  `favourite_hobby` varchar(255) NOT NULL,
  `favourite_actor` varchar(255) NOT NULL,
  `favourite_picture` varchar(255) NOT NULL,
  `favourite_place` varchar(255) NOT NULL,
  `favourite_season` varchar(255) NOT NULL,
  `language` set('német','angol','olasz','francia','spanyol','egyéb') NOT NULL,
  `interests` set('1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16','17','18','19','20','21','22','23','24','25','26','27') NOT NULL,
  `s_language` set('mindegy','német','angol','olasz','francia','spanyol','egyéb') NOT NULL,
  `s_interests` set('1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16','17','18','19','20','21','22','23','24','25','26','27') NOT NULL,
  `diploma_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `pay_diploma_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `pay_vipplus_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `abcd` enum('A','B','C','D') NOT NULL,
  `facebook_id` bigint(255) unsigned NOT NULL,
  `facebook_access_token` text NOT NULL,
  `push_token_id` varchar(255) NOT NULL,
  `push_token_platform` enum('android','ios') NOT NULL,
  `token_id` char(32) NOT NULL,
  `appAccountToken` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sexuality` (`sexuality`),
  KEY `sexuality_female` (`sexuality_female`),
  KEY `sexuality_male` (`sexuality_male`),
  KEY `height` (`height`),
  KEY `build` (`build`),
  KEY `children` (`children`),
  KEY `hair_color` (`hair_color`),
  KEY `eye_color` (`eye_color`),
  KEY `marital_status` (`marital_status`),
  KEY `school` (`school`),
  KEY `smoking` (`smoking`),
  KEY `drinking` (`drinking`),
  KEY `zodiac` (`zodiac`),
  KEY `reg_time` (`reg_time`),
  KEY `alert_mail` (`alert_mail`),
  KEY `alert_newbie` (`alert_newbie`),
  KEY `birthday` (`birthday`),
  KEY `s_sexuality_female` (`s_sexuality_female`),
  KEY `s_sexuality_male` (`s_sexuality_male`),
  KEY `min_age` (`min_age`),
  KEY `max_age` (`max_age`),
  KEY `s_min_age` (`s_min_age`),
  KEY `s_max_age` (`s_max_age`),
  KEY `s_min_height` (`s_min_height`),
  KEY `s_max_height` (`s_max_height`),
  KEY `s_build` (`s_build`),
  KEY `s_children` (`s_children`),
  KEY `s_zodiac` (`s_zodiac`),
  KEY `subscription_time` (`subscription_time`),
  KEY `residence2` (`residence2`),
  KEY `s_residence2` (`s_residence2`),
  KEY `mobile_num` (`mobile_num`),
  KEY `visibility` (`visibility`),
  KEY `has_photo` (`has_photo`),
  KEY `alert_new_pic` (`alert_new_pic`),
  KEY `diploma_mode` (`diploma_mode`),
  KEY `abcd` (`abcd`),
  KEY `password_enc` (`password_enc`),
  KEY `alert_mail_counter` (`alert_mail_counter`),
  KEY `residence_district` (`residence_district`),
  KEY `alert_member_offer` (`alert_member_offer`),
  KEY `children_want` (`children_want`),
  KEY `s_children_want` (`s_children_want`),
  KEY `job_type` (`job_type`),
  KEY `job` (`job`),
  KEY `s_job_type` (`s_job_type`),
  KEY `s_job` (`s_job`),
  KEY `humor` (`humor`),
  KEY `s_humor` (`s_humor`),
  KEY `old_user_id` (`old_user_id`),
  KEY `facebook_id` (`facebook_id`),
  KEY `alert_sunday` (`alert_sunday`),
  KEY `appAccountToken` (`appAccountToken`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_datas_archive`
--

CREATE TABLE IF NOT EXISTS `members_datas_archive` (
  `id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `old_user_id` int(10) unsigned NOT NULL,
  `password_enc` varchar(255) NOT NULL,
  `reg_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `subscription_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `newsletter` enum('yes','no') NOT NULL DEFAULT 'yes',
  `edm` enum('yes','no') NOT NULL DEFAULT 'yes',
  `ivr` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_mail` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_newbie` enum('no','1','2','7') NOT NULL DEFAULT '1',
  `alert_member_offer` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_moderation` enum('on','off') NOT NULL DEFAULT 'on',
  `alert_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_new_pic` enum('yes','no') NOT NULL,
  `alert_ask_photo` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_mail_counter` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_sunday` enum('yes','no') NOT NULL DEFAULT 'yes',
  `adverts` enum('yes','no') NOT NULL DEFAULT 'yes',
  `birthday` date NOT NULL DEFAULT '0000-00-00',
  `zodiac` enum('bak','vízönt&#337;','halak','kos','bika','ikrek','rák','oroszlán','sz&#369;z','mérleg','skorpió','nyilas') NOT NULL DEFAULT 'bak',
  `has_photo` enum('yes','no') NOT NULL DEFAULT 'no',
  `sexuality` enum('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT 'heteroszexuális',
  `residence2` smallint(6) unsigned NOT NULL DEFAULT '0',
  `residence_district` enum('','I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII','XIII','XIV','XV','XVI','XVII','XVIII','XIX','XX','XXI','XXII','XXIII') NOT NULL,
  `mobile_num` varchar(11) NOT NULL DEFAULT '',
  `sexuality_female` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `sexuality_male` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `build` enum('- nincs kitöltve -','telt','mackós','átlagos','sportos') NOT NULL DEFAULT '- nincs kitöltve -',
  `children` enum('- nincs kitöltve -','nincsenek','velem élnek','részben velem élnek','nem velem élnek') NOT NULL DEFAULT '- nincs kitöltve -',
  `children_want` enum('- nincs kitöltve -','nem','igen','nem tudom') NOT NULL DEFAULT '- nincs kitöltve -',
  `hair_color` enum('- nincs kitöltve -','fekete','barna','világosbarna','sz&#337;ke','vörös','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `eye_color` enum('- nincs kitöltve -','barna','fekete','zöld','kék','szürke','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `marital_status` enum('- nincs kitöltve -','egyedülálló','elvált','válófélben','különél&#337;','özvegy') NOT NULL DEFAULT '- nincs kitöltve -',
  `school` enum('- nincs kitöltve -','f&#337;iskola','egyetem','középiskola','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `job_type` enum('- nincs kitöltve -','teljes munkaid&#337;ben','részmunkaid&#337;ben','home office','visszavonult','munkanélküli','vállalkozó') NOT NULL DEFAULT '- nincs kitöltve -',
  `job` enum('- nincs kitöltve -','pénzügy','adminisztráció','IT','kétkezi','pedagógia','média','menedzsment','egészségügy','jog','gyártás','állami szféra','marketing','tudomány','közlekedés','vendéglátás','vállalkozó','egyéb') NOT NULL,
  `humor` set('sziporkázó','szarkasztikus','bolondos','átlagos') NOT NULL,
  `smoking` enum('- nincs kitöltve -','nem','igen','alkalmanként') NOT NULL DEFAULT '- nincs kitöltve -',
  `drinking` enum('- nincs kitöltve -','nem','igen','ritkán') NOT NULL DEFAULT '- nincs kitöltve -',
  `about_me` text NOT NULL,
  `s_about` text NOT NULL,
  `s_residence2` smallint(6) NOT NULL DEFAULT '0',
  `s_sexuality_female` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `s_sexuality_male` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `min_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `max_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_min_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_max_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_min_height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_max_height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_build` set('telt','mackós','átlagos','sportos') NOT NULL DEFAULT '',
  `s_children` set('nincsenek','velem élnek','részben velem élnek','nem velem élnek') NOT NULL DEFAULT '',
  `s_children_want` set('nem','igen','nem tudom') NOT NULL,
  `s_zodiac` set('bak','vízönt&#337;','halak','kos','bika','ikrek','rák','oroszlán','sz&#369;z','mérleg','skorpió','nyilas') NOT NULL DEFAULT '',
  `s_hair_color` set('fekete','barna','világosbarna','sz&#337;ke','vörös','egyéb') NOT NULL DEFAULT '',
  `s_eye_color` set('barna','fekete','zöld','kék','szürke','egyéb') NOT NULL DEFAULT '',
  `s_marital_status` set('egyedülálló','elvált','külön él házastársától','házas','özvegy') NOT NULL DEFAULT '',
  `s_school` set('f&#337;iskola','egyetem','középiskola','egyéb') NOT NULL DEFAULT '',
  `s_job_type` set('teljes munkaid&#337;ben','részmunkaid&#337;ben','home office','visszavonult','munkanélküli','vállalkozó') NOT NULL DEFAULT '',
  `s_job` set('pénzügy','adminisztráció','IT','kétkezi','pedagógia','média','menedzsment','egészségügy','jog','gyártás','állami szféra','marketing','tudomány','közlekedés','vendéglátás','vállalkozó','egyéb') NOT NULL,
  `s_humor` set('sziporkázó','szarkasztikus','bolondos','átlagos') NOT NULL,
  `s_smoking` set('nem','igen','alkalmanként') NOT NULL DEFAULT '',
  `s_drinking` set('nem','igen','ritkán') NOT NULL DEFAULT '',
  `s_horoscope` set('nem hiszek a horoszkópokban','kicsit hiszek a horoszkópokban','nagyon hiszek a horoszkópokban') NOT NULL DEFAULT '',
  `visibility` enum('full','no_photo','no_about','no_photo_about','no','contacted') NOT NULL DEFAULT 'full',
  `floating_ad` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_sound` enum('yes','no') NOT NULL DEFAULT 'yes',
  `favourite_book` varchar(255) NOT NULL,
  `favourite_food` varchar(255) NOT NULL,
  `favourite_drink` varchar(255) NOT NULL,
  `favourite_film` varchar(255) NOT NULL,
  `favourite_music` varchar(255) NOT NULL,
  `favourite_hobby` varchar(255) NOT NULL,
  `favourite_actor` varchar(255) NOT NULL,
  `favourite_picture` varchar(255) NOT NULL,
  `favourite_place` varchar(255) NOT NULL,
  `favourite_season` varchar(255) NOT NULL,
  `language` set('német','angol','olasz','francia','spanyol','egyéb') NOT NULL,
  `interests` set('1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16','17','18','19','20','21','22','23','24','25','26','27') NOT NULL,
  `s_language` set('mindegy','német','angol','olasz','francia','spanyol','egyéb') NOT NULL,
  `s_interests` set('1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16','17','18','19','20','21','22','23','24','25','26','27') NOT NULL,
  `diploma_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `pay_diploma_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `pay_vipplus_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `abcd` enum('A','B','C','D') NOT NULL,
  `facebook_id` bigint(255) unsigned NOT NULL,
  `facebook_access_token` text NOT NULL,
  `push_token_id` varchar(255) NOT NULL,
  `push_token_platform` enum('android','ios') NOT NULL,
  `token_id` char(32) NOT NULL,
  `appAccountToken` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sexuality` (`sexuality`),
  KEY `sexuality_female` (`sexuality_female`),
  KEY `sexuality_male` (`sexuality_male`),
  KEY `height` (`height`),
  KEY `build` (`build`),
  KEY `children` (`children`),
  KEY `hair_color` (`hair_color`),
  KEY `eye_color` (`eye_color`),
  KEY `marital_status` (`marital_status`),
  KEY `school` (`school`),
  KEY `smoking` (`smoking`),
  KEY `drinking` (`drinking`),
  KEY `zodiac` (`zodiac`),
  KEY `reg_time` (`reg_time`),
  KEY `alert_mail` (`alert_mail`),
  KEY `alert_newbie` (`alert_newbie`),
  KEY `birthday` (`birthday`),
  KEY `s_sexuality_female` (`s_sexuality_female`),
  KEY `s_sexuality_male` (`s_sexuality_male`),
  KEY `min_age` (`min_age`),
  KEY `max_age` (`max_age`),
  KEY `s_min_age` (`s_min_age`),
  KEY `s_max_age` (`s_max_age`),
  KEY `s_min_height` (`s_min_height`),
  KEY `s_max_height` (`s_max_height`),
  KEY `s_build` (`s_build`),
  KEY `s_children` (`s_children`),
  KEY `s_zodiac` (`s_zodiac`),
  KEY `subscription_time` (`subscription_time`),
  KEY `residence2` (`residence2`),
  KEY `s_residence2` (`s_residence2`),
  KEY `mobile_num` (`mobile_num`),
  KEY `visibility` (`visibility`),
  KEY `has_photo` (`has_photo`),
  KEY `alert_new_pic` (`alert_new_pic`),
  KEY `diploma_mode` (`diploma_mode`),
  KEY `abcd` (`abcd`),
  KEY `password_enc` (`password_enc`),
  KEY `alert_mail_counter` (`alert_mail_counter`),
  KEY `residence_district` (`residence_district`),
  KEY `alert_member_offer` (`alert_member_offer`),
  KEY `children_want` (`children_want`),
  KEY `s_children_want` (`s_children_want`),
  KEY `job_type` (`job_type`),
  KEY `job` (`job`),
  KEY `s_job_type` (`s_job_type`),
  KEY `s_job` (`s_job`),
  KEY `humor` (`humor`),
  KEY `s_humor` (`s_humor`),
  KEY `old_user_id` (`old_user_id`),
  KEY `alert_sunday` (`alert_sunday`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_datas_hibernated`
--

CREATE TABLE IF NOT EXISTS `members_datas_hibernated` (
  `id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `old_user_id` int(10) unsigned NOT NULL,
  `password_enc` varchar(255) NOT NULL,
  `reg_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `subscription_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `newsletter` enum('yes','no') NOT NULL DEFAULT 'yes',
  `edm` enum('yes','no') NOT NULL DEFAULT 'yes',
  `ivr` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_mail` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_newbie` enum('no','1','2','7') NOT NULL DEFAULT '1',
  `alert_member_offer` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_moderation` enum('on','off') NOT NULL DEFAULT 'on',
  `alert_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_new_pic` enum('yes','no') NOT NULL,
  `alert_ask_photo` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_mail_counter` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_sunday` enum('yes','no') NOT NULL DEFAULT 'yes',
  `adverts` enum('yes','no') NOT NULL DEFAULT 'yes',
  `birthday` date NOT NULL DEFAULT '0000-00-00',
  `zodiac` enum('bak','vízönt&#337;','halak','kos','bika','ikrek','rák','oroszlán','sz&#369;z','mérleg','skorpió','nyilas') NOT NULL DEFAULT 'bak',
  `has_photo` enum('yes','no') NOT NULL DEFAULT 'no',
  `sexuality` enum('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT 'heteroszexuális',
  `residence2` smallint(6) unsigned NOT NULL DEFAULT '0',
  `residence_district` enum('','I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII','XIII','XIV','XV','XVI','XVII','XVIII','XIX','XX','XXI','XXII','XXIII') NOT NULL,
  `mobile_num` varchar(11) NOT NULL DEFAULT '',
  `sexuality_female` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `sexuality_male` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `build` enum('- nincs kitöltve -','telt','mackós','átlagos','sportos') NOT NULL DEFAULT '- nincs kitöltve -',
  `children` enum('- nincs kitöltve -','nincsenek','velem élnek','részben velem élnek','nem velem élnek') NOT NULL DEFAULT '- nincs kitöltve -',
  `children_want` enum('- nincs kitöltve -','nem','igen','nem tudom') NOT NULL DEFAULT '- nincs kitöltve -',
  `hair_color` enum('- nincs kitöltve -','fekete','barna','világosbarna','sz&#337;ke','vörös','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `eye_color` enum('- nincs kitöltve -','barna','fekete','zöld','kék','szürke','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `marital_status` enum('- nincs kitöltve -','egyedülálló','elvált','válófélben','különél&#337;','özvegy') NOT NULL DEFAULT '- nincs kitöltve -',
  `school` enum('- nincs kitöltve -','f&#337;iskola','egyetem','középiskola','egyéb') NOT NULL DEFAULT '- nincs kitöltve -',
  `job_type` enum('- nincs kitöltve -','teljes munkaid&#337;ben','részmunkaid&#337;ben','home office','visszavonult','munkanélküli','vállalkozó') NOT NULL DEFAULT '- nincs kitöltve -',
  `job` enum('- nincs kitöltve -','pénzügy','adminisztráció','IT','kétkezi','pedagógia','média','menedzsment','egészségügy','jog','gyártás','állami szféra','marketing','tudomány','közlekedés','vendéglátás','vállalkozó','egyéb') NOT NULL,
  `humor` set('sziporkázó','szarkasztikus','bolondos','átlagos') NOT NULL,
  `smoking` enum('- nincs kitöltve -','nem','igen','alkalmanként') NOT NULL DEFAULT '- nincs kitöltve -',
  `drinking` enum('- nincs kitöltve -','nem','igen','ritkán') NOT NULL DEFAULT '- nincs kitöltve -',
  `about_me` text NOT NULL,
  `s_about` text NOT NULL,
  `s_residence2` smallint(6) NOT NULL DEFAULT '0',
  `s_sexuality_female` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `s_sexuality_male` set('heteroszexuális','homoszexuális','biszexuális') NOT NULL DEFAULT '',
  `min_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `max_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_min_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_max_age` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_min_height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_max_height` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `s_build` set('telt','mackós','átlagos','sportos') NOT NULL DEFAULT '',
  `s_children` set('nincsenek','velem élnek','részben velem élnek','nem velem élnek') NOT NULL DEFAULT '',
  `s_children_want` set('nem','igen','nem tudom') NOT NULL,
  `s_zodiac` set('bak','vízönt&#337;','halak','kos','bika','ikrek','rák','oroszlán','sz&#369;z','mérleg','skorpió','nyilas') NOT NULL DEFAULT '',
  `s_hair_color` set('fekete','barna','világosbarna','sz&#337;ke','vörös','egyéb') NOT NULL DEFAULT '',
  `s_eye_color` set('barna','fekete','zöld','kék','szürke','egyéb') NOT NULL DEFAULT '',
  `s_marital_status` set('egyedülálló','elvált','külön él házastársától','házas','özvegy') NOT NULL DEFAULT '',
  `s_school` set('f&#337;iskola','egyetem','középiskola','egyéb') NOT NULL DEFAULT '',
  `s_job_type` set('teljes munkaid&#337;ben','részmunkaid&#337;ben','home office','visszavonult','munkanélküli','vállalkozó') NOT NULL DEFAULT '',
  `s_job` set('pénzügy','adminisztráció','IT','kétkezi','pedagógia','média','menedzsment','egészségügy','jog','gyártás','állami szféra','marketing','tudomány','közlekedés','vendéglátás','vállalkozó','egyéb') NOT NULL,
  `s_humor` set('sziporkázó','szarkasztikus','bolondos','átlagos') NOT NULL,
  `s_smoking` set('nem','igen','alkalmanként') NOT NULL DEFAULT '',
  `s_drinking` set('nem','igen','ritkán') NOT NULL DEFAULT '',
  `s_horoscope` set('nem hiszek a horoszkópokban','kicsit hiszek a horoszkópokban','nagyon hiszek a horoszkópokban') NOT NULL DEFAULT '',
  `visibility` enum('full','no_photo','no_about','no_photo_about','no','contacted') NOT NULL DEFAULT 'full',
  `floating_ad` enum('yes','no') NOT NULL DEFAULT 'yes',
  `alert_sound` enum('yes','no') NOT NULL DEFAULT 'yes',
  `favourite_book` varchar(255) NOT NULL,
  `favourite_food` varchar(255) NOT NULL,
  `favourite_drink` varchar(255) NOT NULL,
  `favourite_film` varchar(255) NOT NULL,
  `favourite_music` varchar(255) NOT NULL,
  `favourite_hobby` varchar(255) NOT NULL,
  `favourite_actor` varchar(255) NOT NULL,
  `favourite_picture` varchar(255) NOT NULL,
  `favourite_place` varchar(255) NOT NULL,
  `favourite_season` varchar(255) NOT NULL,
  `language` set('német','angol','olasz','francia','spanyol','egyéb') NOT NULL,
  `interests` set('1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16','17','18','19','20','21','22','23','24','25','26','27') NOT NULL,
  `s_language` set('mindegy','német','angol','olasz','francia','spanyol','egyéb') NOT NULL,
  `s_interests` set('1','2','3','4','5','6','7','8','9','10','11','12','13','14','15','16','17','18','19','20','21','22','23','24','25','26','27') NOT NULL,
  `diploma_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `pay_diploma_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `pay_vipplus_mode` enum('yes','no') NOT NULL DEFAULT 'no',
  `abcd` enum('A','B','C','D') NOT NULL,
  `facebook_id` bigint(255) unsigned NOT NULL,
  `facebook_access_token` text NOT NULL,
  `push_token_id` varchar(255) NOT NULL,
  `push_token_platform` enum('android','ios') NOT NULL,
  `token_id` char(32) NOT NULL,
  `appAccountToken` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sexuality` (`sexuality`),
  KEY `sexuality_female` (`sexuality_female`),
  KEY `sexuality_male` (`sexuality_male`),
  KEY `height` (`height`),
  KEY `build` (`build`),
  KEY `children` (`children`),
  KEY `hair_color` (`hair_color`),
  KEY `eye_color` (`eye_color`),
  KEY `marital_status` (`marital_status`),
  KEY `school` (`school`),
  KEY `smoking` (`smoking`),
  KEY `drinking` (`drinking`),
  KEY `zodiac` (`zodiac`),
  KEY `reg_time` (`reg_time`),
  KEY `alert_mail` (`alert_mail`),
  KEY `alert_newbie` (`alert_newbie`),
  KEY `birthday` (`birthday`),
  KEY `s_sexuality_female` (`s_sexuality_female`),
  KEY `s_sexuality_male` (`s_sexuality_male`),
  KEY `min_age` (`min_age`),
  KEY `max_age` (`max_age`),
  KEY `s_min_age` (`s_min_age`),
  KEY `s_max_age` (`s_max_age`),
  KEY `s_min_height` (`s_min_height`),
  KEY `s_max_height` (`s_max_height`),
  KEY `s_build` (`s_build`),
  KEY `s_children` (`s_children`),
  KEY `s_zodiac` (`s_zodiac`),
  KEY `subscription_time` (`subscription_time`),
  KEY `residence2` (`residence2`),
  KEY `s_residence2` (`s_residence2`),
  KEY `mobile_num` (`mobile_num`),
  KEY `visibility` (`visibility`),
  KEY `has_photo` (`has_photo`),
  KEY `alert_new_pic` (`alert_new_pic`),
  KEY `diploma_mode` (`diploma_mode`),
  KEY `abcd` (`abcd`),
  KEY `password_enc` (`password_enc`),
  KEY `alert_mail_counter` (`alert_mail_counter`),
  KEY `residence_district` (`residence_district`),
  KEY `alert_member_offer` (`alert_member_offer`),
  KEY `children_want` (`children_want`),
  KEY `s_children_want` (`s_children_want`),
  KEY `job_type` (`job_type`),
  KEY `job` (`job`),
  KEY `s_job_type` (`s_job_type`),
  KEY `s_job` (`s_job`),
  KEY `humor` (`humor`),
  KEY `s_humor` (`s_humor`),
  KEY `old_user_id` (`old_user_id`),
  KEY `alert_sunday` (`alert_sunday`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_last_login_time`
--

CREATE TABLE IF NOT EXISTS `members_last_login_time` (
  `id` mediumint(9) NOT NULL DEFAULT '0',
  `last_login_time` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `last_login_time` (`last_login_time`),
  KEY `all` (`id`,`last_login_time`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_unreg_reasons`
--

CREATE TABLE IF NOT EXISTS `members_unreg_reasons` (
  `id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `reason_id` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `reason` varchar(255) NOT NULL DEFAULT '',
  `unreg_date` datetime NOT NULL,
  `unreg_address` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `reason_id` (`reason_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `message_board`
--

CREATE TABLE IF NOT EXISTS `message_board` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `date_added` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `message` text NOT NULL,
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `pre_id` bigint(20) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `date_added` (`date_added`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=59 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `mod_avg_times`
--

CREATE TABLE IF NOT EXISTS `mod_avg_times` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL,
  `action` enum('photo','name/description') NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=1211618 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `moderator`
--

CREATE TABLE IF NOT EXISTS `moderator` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL DEFAULT '0',
  `mod_type` set('name','about','s_about') NOT NULL,
  `modify_date` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `start_moderate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `start_moderate` (`start_moderate`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=24605 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `names`
--

CREATE TABLE IF NOT EXISTS `names` (
  `name` varchar(255) NOT NULL DEFAULT '',
  `gender` enum('male','female','misc') NOT NULL DEFAULT 'male',
  UNIQUE KEY `name` (`name`),
  KEY `gender` (`gender`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `newbieq`
--

CREATE TABLE IF NOT EXISTS `newbieq` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `newbie_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `recipient_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `date_added` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `recipient_id` (`recipient_id`),
  KEY `date_added` (`date_added`),
  KEY `newbie_id` (`newbie_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=451638127 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `newbieq_last_sent_data`
--

CREATE TABLE IF NOT EXISTS `newbieq_last_sent_data` (
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `last_sent` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`user_id`),
  KEY `last_sent` (`last_sent`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `newsletter`
--

CREATE TABLE IF NOT EXISTS `newsletter` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `newsletter_date` date NOT NULL DEFAULT '0000-00-00',
  `newsletter_name` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=12 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `newsletter_content`
--

CREATE TABLE IF NOT EXISTS `newsletter_content` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `newsletter_id` int(10) unsigned NOT NULL DEFAULT '0',
  `content_type` int(10) unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) NOT NULL DEFAULT '',
  `picture` varchar(255) NOT NULL DEFAULT '',
  `content` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=502 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `parkerdes_kerdesek`
--

CREATE TABLE IF NOT EXISTS `parkerdes_kerdesek` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kerdes` varchar(255) NOT NULL,
  `v1` varchar(255) NOT NULL,
  `v2` varchar(255) NOT NULL,
  `v3` varchar(255) NOT NULL,
  `v4` varchar(255) NOT NULL,
  `active` enum('yes','no') NOT NULL,
  PRIMARY KEY (`id`),
  KEY `active` (`active`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=201 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `parkerdes_valaszok`
--

CREATE TABLE IF NOT EXISTS `parkerdes_valaszok` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kitolto_userid` int(10) unsigned NOT NULL,
  `cel_userid` int(10) unsigned NOT NULL,
  `kerdesid` int(10) unsigned NOT NULL,
  `valasz` int(11) unsigned NOT NULL,
  `mail_thread_id` varchar(255) NOT NULL,
  `datum` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kitolto_userid` (`kitolto_userid`),
  KEY `cel_userid` (`cel_userid`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5375463 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `paypal`
--

CREATE TABLE IF NOT EXISTS `paypal` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `trid` varchar(255) NOT NULL DEFAULT '',
  `email` varchar(255) NOT NULL DEFAULT '',
  `userid` int(10) unsigned NOT NULL DEFAULT '0',
  `payment_type` int(10) unsigned NOT NULL DEFAULT '0',
  `amount` int(11) NOT NULL,
  `datum` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `last_update` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `status` longtext NOT NULL,
  `order_id` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `trid` (`trid`),
  KEY `datum` (`datum`),
  KEY `order_id` (`order_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=14964 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `paypal_recurr`
--

CREATE TABLE IF NOT EXISTS `paypal_recurr` (
  `rec_sess_id` varchar(255) NOT NULL,
  `userid` mediumint(8) unsigned NOT NULL,
  `datum` datetime NOT NULL,
  `last_update` datetime NOT NULL,
  `txn_id` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `payment_type` varchar(255) NOT NULL,
  `days` smallint(5) unsigned NOT NULL,
  `amount` smallint(5) unsigned NOT NULL,
  `status` text NOT NULL,
  `success` enum('yes','no') NOT NULL DEFAULT 'no',
  `subscr_id` varchar(255) NOT NULL,
  `payment_status` varchar(255) NOT NULL,
  PRIMARY KEY (`rec_sess_id`),
  KEY `txn_id` (`txn_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `payu`
--

CREATE TABLE IF NOT EXISTS `payu` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tranz_id` varchar(255) NOT NULL,
  `merchant_id` varchar(10) NOT NULL,
  `member_id` int(10) unsigned NOT NULL,
  `email` varchar(255) NOT NULL,
  `termek` varchar(255) NOT NULL,
  `ar` int(10) unsigned NOT NULL,
  `status` text NOT NULL,
  `datum` datetime NOT NULL,
  `valasz_rc` varchar(255) NOT NULL,
  `valasz_rt` varchar(255) NOT NULL,
  `valasz_date` datetime NOT NULL,
  `valasz_payrefno` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `valasz_rc` (`valasz_rc`),
  KEY `datum` (`datum`),
  KEY `merchant_id` (`merchant_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=8440 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `payu_recurring`
--

CREATE TABLE IF NOT EXISTS `payu_recurring` (
  `token_id` varchar(255) NOT NULL,
  `user_id` mediumint(9) NOT NULL,
  `email` varchar(255) NOT NULL,
  `payment_type` varchar(255) NOT NULL,
  `ar` int(11) NOT NULL,
  `rec_start` datetime NOT NULL,
  `rec_days` smallint(6) NOT NULL,
  `next_rec` datetime NOT NULL,
  `last_update` datetime NOT NULL,
  `tries` tinyint(4) NOT NULL,
  `status` enum('init','active','stopped') NOT NULL DEFAULT 'init',
  `tranz_id` varchar(255) NOT NULL,
  `IPN_CC_MASK` varchar(255) NOT NULL,
  `IPN_CC_EXP_DATE` varchar(255) NOT NULL,
  `payustatus` text NOT NULL,
  `valasz_rc` varchar(255) NOT NULL,
  `valasz_rt` varchar(255) NOT NULL,
  `valasz_date` datetime NOT NULL,
  `valasz_payrefno` varchar(255) NOT NULL,
  PRIMARY KEY (`tranz_id`),
  KEY `user_id` (`user_id`),
  KEY `last_update` (`last_update`),
  KEY `tries` (`tries`),
  KEY `status` (`status`),
  KEY `next_rec` (`next_rec`),
  KEY `payment_type` (`payment_type`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `payu_recurring_log`
--

CREATE TABLE IF NOT EXISTS `payu_recurring_log` (
  `tranz_id` varchar(255) NOT NULL,
  `log_date` datetime NOT NULL,
  `status` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `payu_recurring_success_log`
--

CREATE TABLE IF NOT EXISTS `payu_recurring_success_log` (
  `tranz_id` varchar(255) NOT NULL,
  `token_id` varchar(255) NOT NULL,
  `log_date` datetime NOT NULL,
  `amount` varchar(255) NOT NULL,
  `status` varchar(255) NOT NULL,
  PRIMARY KEY (`tranz_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `penztarca_actions`
--

CREATE TABLE IF NOT EXISTS `penztarca_actions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL DEFAULT '0',
  `osszeg` int(11) NOT NULL DEFAULT '0',
  `megjegyzes` varchar(255) NOT NULL DEFAULT '',
  `datum` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `osszeg` (`osszeg`),
  KEY `datum` (`datum`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=37736 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `ps_test`
--

CREATE TABLE IF NOT EXISTS `ps_test` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL DEFAULT '0',
  `t1` char(1) NOT NULL DEFAULT '',
  `t2` char(1) NOT NULL DEFAULT '',
  `t3` char(1) NOT NULL DEFAULT '',
  `t4` char(1) NOT NULL DEFAULT '',
  `tipus` varchar(4) NOT NULL DEFAULT '',
  `kerd_1` char(1) NOT NULL DEFAULT '',
  `kerd_2` char(1) NOT NULL DEFAULT '',
  `kerd_3` char(1) NOT NULL DEFAULT '',
  `kerd_4` char(1) NOT NULL DEFAULT '',
  `kerd_5` char(1) NOT NULL DEFAULT '',
  `kerd_6` char(1) NOT NULL DEFAULT '',
  `kerd_7` char(1) NOT NULL DEFAULT '',
  `kerd_8` char(1) NOT NULL DEFAULT '',
  `kerd_9` char(1) NOT NULL DEFAULT '',
  `kerd_10` char(1) NOT NULL DEFAULT '',
  `kerd_11` char(1) NOT NULL DEFAULT '',
  `kerd_12` char(1) NOT NULL DEFAULT '',
  `kerd_13` char(1) NOT NULL DEFAULT '',
  `kerd_14` char(1) NOT NULL DEFAULT '',
  `kerd_15` char(1) NOT NULL DEFAULT '',
  `kerd_16` char(1) NOT NULL DEFAULT '',
  `kerd_17` char(1) NOT NULL DEFAULT '',
  `kerd_18` char(1) NOT NULL DEFAULT '',
  `kerd_19` char(1) NOT NULL DEFAULT '',
  `kerd_20` char(1) NOT NULL DEFAULT '',
  `kerd_21` char(1) NOT NULL DEFAULT '',
  `kerd_22` char(1) NOT NULL DEFAULT '',
  `kerd_23` char(1) NOT NULL DEFAULT '',
  `kerd_24` char(1) NOT NULL DEFAULT '',
  `kerd_25` char(1) NOT NULL DEFAULT '',
  `kerd_26` char(1) NOT NULL DEFAULT '',
  `kerd_27` char(1) NOT NULL DEFAULT '',
  `kerd_28` char(1) NOT NULL DEFAULT '',
  `kerd_29` char(1) NOT NULL DEFAULT '',
  `kerd_30` char(1) NOT NULL DEFAULT '',
  `kerd_31` char(1) NOT NULL DEFAULT '',
  `kerd_32` char(1) NOT NULL DEFAULT '',
  `kerd_33` char(1) NOT NULL DEFAULT '',
  `kerd_34` char(1) NOT NULL DEFAULT '',
  `kerd_35` char(1) NOT NULL DEFAULT '',
  `kerd_36` char(1) NOT NULL DEFAULT '',
  `kerd_37` char(1) NOT NULL DEFAULT '',
  `kerd_38` char(1) NOT NULL DEFAULT '',
  `kerd_39` char(1) NOT NULL DEFAULT '',
  `kerd_40` char(1) NOT NULL DEFAULT '',
  `kerd_41` char(1) NOT NULL DEFAULT '',
  `kerd_42` char(1) NOT NULL DEFAULT '',
  `kerd_43` char(1) NOT NULL DEFAULT '',
  `kerd_44` char(1) NOT NULL DEFAULT '',
  `kerd_45` char(1) NOT NULL DEFAULT '',
  `kerd_46` char(1) NOT NULL DEFAULT '',
  `kerd_47` char(1) NOT NULL DEFAULT '',
  `kerd_48` char(1) NOT NULL DEFAULT '',
  `kerd_49` char(1) NOT NULL DEFAULT '',
  `kerd_50` char(1) NOT NULL DEFAULT '',
  `kerd_51` char(1) NOT NULL DEFAULT '',
  `kerd_52` char(1) NOT NULL DEFAULT '',
  `kerd_53` char(1) NOT NULL DEFAULT '',
  `kerd_54` char(1) NOT NULL DEFAULT '',
  `kerd_55` char(1) NOT NULL DEFAULT '',
  `kerd_56` char(1) NOT NULL DEFAULT '',
  `kerd_57` char(1) NOT NULL DEFAULT '',
  `kerd_58` char(1) NOT NULL DEFAULT '',
  `kerd_59` char(1) NOT NULL DEFAULT '',
  `kerd_60` char(1) NOT NULL DEFAULT '',
  `kerd_61` char(1) NOT NULL DEFAULT '',
  `kerd_62` char(1) NOT NULL DEFAULT '',
  `kerd_63` char(1) NOT NULL DEFAULT '',
  `kerd_64` char(1) NOT NULL DEFAULT '',
  `kerd_65` char(1) NOT NULL DEFAULT '',
  `kerd_66` char(1) NOT NULL DEFAULT '',
  `kerd_67` char(1) NOT NULL DEFAULT '',
  `kerd_68` char(1) NOT NULL DEFAULT '',
  `kerd_69` char(1) NOT NULL DEFAULT '',
  `kerd_70` char(1) NOT NULL DEFAULT '',
  `testdate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `t1` (`t1`),
  KEY `t2` (`t2`),
  KEY `t3` (`t3`),
  KEY `t4` (`t4`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=3782 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `saved_searches`
--

CREATE TABLE IF NOT EXISTS `saved_searches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `vars` mediumtext NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` enum('auto','hand') NOT NULL,
  `page` int(10) unsigned NOT NULL,
  `search_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `type` (`type`),
  KEY `member_id` (`member_id`),
  KEY `vars` (`vars`(255))
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=1939533 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `saved_vars`
--

CREATE TABLE IF NOT EXISTS `saved_vars` (
  `member_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `vars` mediumtext NOT NULL,
  PRIMARY KEY (`member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `sikersztori`
--

CREATE TABLE IF NOT EXISTS `sikersztori` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kategoria` varchar(255) NOT NULL,
  `cim` varchar(255) NOT NULL,
  `ajanlo` text NOT NULL,
  `szoveg` text NOT NULL,
  `kep` varchar(255) NOT NULL,
  `datum` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `datum` (`datum`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=132 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `sms_actions`
--

CREATE TABLE IF NOT EXISTS `sms_actions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `phone_num` varchar(15) NOT NULL DEFAULT '',
  `user_id` varchar(10) NOT NULL DEFAULT '',
  `referrer` varchar(5) NOT NULL DEFAULT '',
  `keyword` varchar(30) NOT NULL DEFAULT '',
  `message` varchar(255) NOT NULL DEFAULT '',
  `premium_num` varchar(15) NOT NULL DEFAULT '',
  `price` float NOT NULL DEFAULT '0',
  `smsdate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `letter_sent` tinyint(4) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `referrer` (`referrer`),
  KEY `keyword` (`keyword`),
  KEY `price` (`price`),
  KEY `smsdate` (`smsdate`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=214927 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `sms_kikuldes`
--

CREATE TABLE IF NOT EXISTS `sms_kikuldes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `phonenum` varchar(255) NOT NULL,
  `kiment` varchar(255) NOT NULL,
  `datum` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=3311 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `telenor_payments`
--

CREATE TABLE IF NOT EXISTS `telenor_payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` int(10) unsigned NOT NULL,
  `email` varchar(255) NOT NULL,
  `payment_type` varchar(255) NOT NULL,
  `tr_start_date` datetime NOT NULL,
  `partnerReqId` varchar(255) NOT NULL,
  `msisdn` varchar(255) NOT NULL,
  `catalogId` varchar(255) NOT NULL,
  `grossUnitCharge` varchar(255) NOT NULL,
  `quantity` varchar(255) NOT NULL,
  `additionalInfo` varchar(255) NOT NULL,
  `param1` varchar(255) NOT NULL,
  `param2` varchar(255) NOT NULL,
  `deliveryText` varchar(255) NOT NULL,
  `shortInfoText` varchar(255) NOT NULL,
  `response_trx_id` varchar(255) NOT NULL,
  `request_header_dump` text NOT NULL,
  `request_dump` text NOT NULL,
  `response_header_dump` text NOT NULL,
  `response_dump` text NOT NULL,
  `trxnotif_date` datetime NOT NULL,
  `trxnotif_request_header_dump` text NOT NULL,
  `trxnotif_request_dump` text NOT NULL,
  `trxnotif_notifid` varchar(255) NOT NULL,
  `trxnotif_trxid` varchar(255) NOT NULL,
  `trxnotif_notiftype` varchar(255) NOT NULL,
  `trxnotif_result` varchar(255) NOT NULL,
  `trxnotif_resultdescription` varchar(255) NOT NULL,
  `trxnotif_errorcausingparty` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=31302 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `telenor_tmvr_hibakodok`
--

CREATE TABLE IF NOT EXISTS `telenor_tmvr_hibakodok` (
  `belso_hibakod` int(11) NOT NULL,
  `resultcode` int(11) NOT NULL,
  `resultdesc` varchar(255) NOT NULL,
  `errorcausingparty` varchar(255) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `telenor_trxnotif`
--

CREATE TABLE IF NOT EXISTS `telenor_trxnotif` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `notifid` varchar(255) NOT NULL,
  `trxnotif_date` datetime NOT NULL,
  `trxid` varchar(255) NOT NULL,
  `msisdn` varchar(255) NOT NULL,
  `notiftype` varchar(255) NOT NULL,
  `result` varchar(255) NOT NULL,
  `resultdescription` varchar(255) NOT NULL,
  `errorcausingparty` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=20611 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `tkom_payments`
--

CREATE TABLE IF NOT EXISTS `tkom_payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` int(10) unsigned NOT NULL,
  `email` varchar(255) NOT NULL,
  `payment_type` varchar(255) NOT NULL,
  `payment_name` varchar(255) NOT NULL,
  `tr_start_date` datetime NOT NULL,
  `partnerReqId` varchar(255) NOT NULL,
  `msisdn` varchar(255) NOT NULL,
  `catalogId` varchar(255) NOT NULL,
  `grossUnitCharge` varchar(255) NOT NULL,
  `quantity` varchar(255) NOT NULL,
  `additionalInfo` varchar(255) NOT NULL,
  `param1` varchar(255) NOT NULL,
  `param2` varchar(255) NOT NULL,
  `deliveryText` varchar(255) NOT NULL,
  `shortInfoText` varchar(255) NOT NULL,
  `response_trx_id` varchar(255) NOT NULL,
  `request_header_dump` text NOT NULL,
  `request_dump` text NOT NULL,
  `response_header_dump` text NOT NULL,
  `response_dump` text NOT NULL,
  `trxnotif_date` datetime NOT NULL,
  `trxnotif_request_header_dump` text NOT NULL,
  `trxnotif_request_dump` text NOT NULL,
  `trxnotif_notifid` varchar(255) NOT NULL,
  `trxnotif_trxid` varchar(255) NOT NULL,
  `trxnotif_notiftype` varchar(255) NOT NULL,
  `trxnotif_result` varchar(255) NOT NULL,
  `trxnotif_resultdescription` varchar(255) NOT NULL,
  `trxnotif_errorcausingparty` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5234 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `tkom_resultcodes`
--

CREATE TABLE IF NOT EXISTS `tkom_resultcodes` (
  `resultcode` int(11) NOT NULL,
  `resultdesc` varchar(255) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `tkom_storno`
--

CREATE TABLE IF NOT EXISTS `tkom_storno` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `RefTransactionId` int(11) NOT NULL,
  `start_date` datetime NOT NULL,
  `response_trx_id` varchar(255) NOT NULL,
  `request_header_dump` text NOT NULL,
  `request_dump` text NOT NULL,
  `response_header_dump` text NOT NULL,
  `response_dump` text NOT NULL,
  `trxnotif_date` datetime NOT NULL,
  `trxnotif_request_header_dump` text NOT NULL,
  `trxnotif_request_dump` text NOT NULL,
  `TransactionId` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `tkom_trxnotif`
--

CREATE TABLE IF NOT EXISTS `tkom_trxnotif` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `notifid` varchar(255) NOT NULL,
  `trxnotif_date` datetime NOT NULL,
  `trxid` varchar(255) NOT NULL,
  `msisdn` varchar(255) NOT NULL,
  `notiftype` varchar(255) NOT NULL,
  `result` varchar(255) NOT NULL,
  `resultdescription` varchar(255) NOT NULL,
  `errorcausingparty` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5090 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `user_comments`
--

CREATE TABLE IF NOT EXISTS `user_comments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `owner_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `comment` varchar(255) NOT NULL,
  `comment_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `owner_id` (`owner_id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=9597 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `users_online`
--

CREATE TABLE IF NOT EXISTS `users_online` (
  `host` varchar(15) NOT NULL DEFAULT '',
  `last_click_time` bigint(20) NOT NULL DEFAULT '0',
  `sess_skin` varchar(12) NOT NULL DEFAULT '',
  `sess_member_id` mediumint(9) NOT NULL DEFAULT '0',
  `session_id` varchar(32) NOT NULL DEFAULT '',
  `click_counter` int(10) unsigned NOT NULL DEFAULT '1',
  `is_deleted` enum('yes','no') NOT NULL DEFAULT 'no',
  KEY `last_click_time` (`last_click_time`),
  KEY `session_id` (`session_id`),
  KEY `sess_member_id` (`sess_member_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `users_online_mgw`
--

CREATE TABLE IF NOT EXISTS `users_online_mgw` (
  `host` varchar(15) NOT NULL DEFAULT '',
  `first_click_time` bigint(20) NOT NULL,
  `last_click_time` bigint(20) NOT NULL DEFAULT '0',
  `sess_skin` varchar(12) NOT NULL DEFAULT '',
  `sess_member_id` mediumint(9) NOT NULL DEFAULT '0',
  `session_id` varchar(32) NOT NULL DEFAULT '',
  `click_counter` int(10) unsigned NOT NULL DEFAULT '1',
  `is_deleted` enum('yes','no') NOT NULL DEFAULT 'no',
  `session_id_enc` text NOT NULL,
  `platform` varchar(255) NOT NULL,
  KEY `last_click_time` (`last_click_time`),
  KEY `session_id` (`session_id`),
  KEY `sess_member_id` (`sess_member_id`),
  FULLTEXT KEY `session_id_enc` (`session_id_enc`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `vip`
--

CREATE TABLE IF NOT EXISTS `vip` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` int(10) unsigned NOT NULL DEFAULT '0',
  `vipdate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `type` enum('','dropcharge','card','legtobbismeros.hu - 5nap','coupon','igazabolszerelem.hu - 5nap','parkapcsolatklinika.hu - 5nap','coupon_code','kuponvilag.hu - 5nap','vatera.hu - 3nap','mobilvasarlas','paypal_rec','otp_rec','proaktivdirekt.com - 1nap','fundamenta - 1nap','appstore','appstore_init') NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `userid` (`userid`),
  KEY `vipdate` (`vipdate`),
  KEY `type` (`type`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=654644 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `vip_coupon_codes`
--

CREATE TABLE IF NOT EXISTS `vip_coupon_codes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `days` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `date_added` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `used` enum('yes','no') NOT NULL DEFAULT 'no',
  `note` varchar(255) NOT NULL DEFAULT '',
  `date_used` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `code` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `userid` (`userid`),
  KEY `used` (`used`),
  KEY `code` (`code`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=4549 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `vip_coupons`
--

CREATE TABLE IF NOT EXISTS `vip_coupons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `days` tinyint(3) unsigned NOT NULL DEFAULT '0',
  `date_added` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `used` enum('yes','no') NOT NULL DEFAULT 'no',
  `note` varchar(255) NOT NULL DEFAULT '',
  `date_used` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`id`),
  KEY `userid` (`userid`),
  KEY `used` (`used`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=1699219 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `vip_num_log`
--

CREATE TABLE IF NOT EXISTS `vip_num_log` (
  `date_added` date NOT NULL DEFAULT '0000-00-00',
  `all_vip` smallint(6) NOT NULL DEFAULT '0',
  `sr_vip` smallint(6) NOT NULL DEFAULT '0',
  `sr_allreg` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `sr_newreg` mediumint(8) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`date_added`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
--
