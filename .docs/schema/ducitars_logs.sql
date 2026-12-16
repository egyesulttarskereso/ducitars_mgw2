-- Ducitars szerkezet, adat nélkül. Forrás: paromdb2, 2026-12-09.
-- A shardolt táblákból egy minta van. A többi shard sémája azonos.
--
-- Tábla szerkezet: `alert_mails`
--

CREATE TABLE IF NOT EXISTS `alert_mails` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` int(10) unsigned NOT NULL,
  `sent_date` datetime NOT NULL,
  `alert_type` enum('1000ft_first','1000ft_second','1000ft_after_subs_expired','3plus1_first','3plus1_second','sunday_mail','photo_upload','profile_datas','wallet_upload','wallet_balance','subscription_failed_renew') NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=14098 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `appstore_refunds_log`
--

CREATE TABLE IF NOT EXISTS `appstore_refunds_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL,
  `revocationDate` varchar(255) NOT NULL,
  `revocationDateReadable` datetime NOT NULL,
  `revocationReason` varchar(255) NOT NULL,
  `originalTransactionId` varchar(255) NOT NULL,
  `productId` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `appstore_server_notifications`
--

CREATE TABLE IF NOT EXISTS `appstore_server_notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `log_date` datetime NOT NULL,
  `last_update` datetime NOT NULL,
  `notificationType` varchar(255) NOT NULL,
  `notificationSubtype` varchar(255) NOT NULL,
  `notificationUUID` varchar(255) NOT NULL,
  `appAccountToken` varchar(255) NOT NULL,
  `userid` mediumint(8) unsigned NOT NULL,
  `expiresDate` bigint(20) unsigned NOT NULL,
  `expiresDateReadable` datetime NOT NULL,
  `originalPurchaseDate` bigint(20) unsigned NOT NULL,
  `originalPurchaseDateReadable` datetime NOT NULL,
  `originalTransactionId` varchar(255) NOT NULL,
  `productId` varchar(255) NOT NULL,
  `autoRenewStatus` int(11) unsigned NOT NULL,
  `autoRenewProductId` varchar(255) NOT NULL,
  `webOrderLineItemId` varchar(255) NOT NULL,
  `subscriptionGroupIdentifier` varchar(255) NOT NULL,
  `purchaseDate` bigint(20) unsigned NOT NULL,
  `purchaseDateReadable` datetime NOT NULL,
  `transactionId` varchar(255) NOT NULL,
  `bundleVersion` varchar(255) NOT NULL,
  `environment` varchar(255) NOT NULL,
  `type` varchar(255) NOT NULL,
  `Payload` text NOT NULL,
  `JWSTransactionDecodedPayload` text NOT NULL,
  `JWSRenewalInfoDecodedPayload` text NOT NULL,
  PRIMARY KEY (`id`),
  KEY `transactionId` (`transactionId`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `appstore_vip_log`
--

CREATE TABLE IF NOT EXISTS `appstore_vip_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `log_date` datetime NOT NULL,
  `transactionId` varchar(255) NOT NULL,
  `originalTransactionId` varchar(255) NOT NULL,
  `user_id` mediumint(8) unsigned NOT NULL,
  `productId` varchar(255) NOT NULL,
  `transtype` enum('init','renew') NOT NULL DEFAULT 'init',
  `amount` int(11) NOT NULL,
  `new_expire` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `transactionId` (`transactionId`),
  KEY `user_id` (`user_id`),
  KEY `originalTransactionId` (`originalTransactionId`),
  KEY `log_date` (`log_date`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `attache_pic`
--

CREATE TABLE IF NOT EXISTS `attache_pic` (
  `filename` varchar(255) NOT NULL,
  `w` int(11) NOT NULL DEFAULT '0',
  `h` int(11) NOT NULL DEFAULT '0',
  KEY `filename` (`filename`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `attache_pic_status`
--

CREATE TABLE IF NOT EXISTS `attache_pic_status` (
  `filename` varchar(255) NOT NULL,
  `status` enum('verified','error') NOT NULL,
  KEY `status` (`status`),
  FULLTEXT KEY `filename` (`filename`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `attached_pics`
--

CREATE TABLE IF NOT EXISTS `attached_pics` (
  `pic` varchar(255) NOT NULL,
  PRIMARY KEY (`pic`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `bank_transfer`
--

CREATE TABLE IF NOT EXISTS `bank_transfer` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` int(10) unsigned NOT NULL,
  `payment_type` varchar(255) NOT NULL,
  `amount` varchar(255) NOT NULL,
  `tr_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `userid` (`userid`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=860 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `check_member_counts_log`
--

CREATE TABLE IF NOT EXISTS `check_member_counts_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL,
  `date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=492444 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `check_member_counts_log_emails`
--

CREATE TABLE IF NOT EXISTS `check_member_counts_log_emails` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` mediumint(8) unsigned NOT NULL,
  `subject` varchar(255) NOT NULL,
  `mail_txt` text NOT NULL,
  `send_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=5021 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `check_member_counts_mailq`
--

CREATE TABLE IF NOT EXISTS `check_member_counts_mailq` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL,
  `date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=436674 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `check_member_search_counts`
--

CREATE TABLE IF NOT EXISTS `check_member_search_counts` (
  `id` mediumint(8) unsigned NOT NULL,
  `date_added` datetime NOT NULL,
  `mail_sent` enum('yes','no') NOT NULL DEFAULT 'no',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `dimoco_income_log`
--

CREATE TABLE IF NOT EXISTS `dimoco_income_log` (
  `income_date` datetime NOT NULL,
  `amount` int(10) unsigned NOT NULL,
  `skin` varchar(255) NOT NULL DEFAULT 'parom',
  `userid` mediumint(8) unsigned NOT NULL,
  KEY `income_date` (`income_date`),
  KEY `skin` (`skin`),
  KEY `userid` (`userid`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `disposable_email_domains`
--

CREATE TABLE IF NOT EXISTS `disposable_email_domains` (
  `domain` varchar(255) NOT NULL,
  PRIMARY KEY (`domain`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `disposable_email_domains_backup20230531`
--

CREATE TABLE IF NOT EXISTS `disposable_email_domains_backup20230531` (
  `domain` varchar(255) NOT NULL,
  PRIMARY KEY (`domain`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `eRECEIPT_requests`
--

CREATE TABLE IF NOT EXISTS `eRECEIPT_requests` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Napló rekord azonosító',
  `request_time` datetime NOT NULL COMMENT 'Kérés indításának időpontja',
  `endpoint` varchar(255) COLLATE utf8_hungarian_ci NOT NULL COMMENT 'Hívott NAV REST API végpont',
  `http_method` varchar(10) COLLATE utf8_hungarian_ci NOT NULL DEFAULT 'POST' COMMENT 'HTTP Metódus (POST, GET)',
  `environment` enum('TEST','PRODUCTION') COLLATE utf8_hungarian_ci NOT NULL DEFAULT 'TEST' COMMENT 'NAV Környezet (TEST vagy PRODUCTION)',
  `request_id` varchar(64) COLLATE utf8_hungarian_ci NOT NULL COMMENT 'Kliensoldali egyedi kérésazonosító (requestId)',
  `nav_transaction_id` varchar(64) COLLATE utf8_hungarian_ci DEFAULT NULL COMMENT 'NAV szervertől kapott tranzakcióazonosító',
  `error_code` varchar(64) COLLATE utf8_hungarian_ci DEFAULT NULL COMMENT 'Strukturált NAV hibakód (ha van)',
  `error_message` varchar(255) COLLATE utf8_hungarian_ci DEFAULT NULL COMMENT 'NAV hibaüzenet szövege',
  `software_version` varchar(20) COLLATE utf8_hungarian_ci NOT NULL DEFAULT '1.0.8' COMMENT 'Beküldő PHP modul verziója',
  `retry_count` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT 'Újraküldési próbálkozások száma',
  `request_payload` longtext COLLATE utf8_hungarian_ci NOT NULL COMMENT 'Elküldött teljes JSON/XML kérés törzs',
  `response_payload` longtext COLLATE utf8_hungarian_ci NOT NULL COMMENT 'NAV API-tól kapott válasz törzs',
  `status_code` int(5) NOT NULL COMMENT 'HTTP Válaszkód (200, 400, 401, 500)',
  `execution_time_ms` int(11) NOT NULL DEFAULT '0' COMMENT 'API hívás időtartama milliszekundumban',
  `receipt_doc_id` varchar(64) COLLATE utf8_hungarian_ci NOT NULL COMMENT 'Kapcsolódó nyugta sorszáma',
  `status` enum('SUCCESS','ERROR') COLLATE utf8_hungarian_ci NOT NULL DEFAULT 'SUCCESS' COMMENT 'Beküldés sikeressége',
  `nav_recorded` enum('N','Y') COLLATE utf8_hungarian_ci NOT NULL DEFAULT 'N' COMMENT 'NAV oldalon igazoltan befogadva (RECORDED)',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Rekord létrejötte',
  PRIMARY KEY (`id`),
  KEY `idx_receipt_doc_id` (`receipt_doc_id`),
  KEY `idx_request_time` (`request_time`),
  KEY `idx_environment` (`environment`),
  KEY `idx_request_id` (`request_id`),
  KEY `idx_nav_transaction_id` (`nav_transaction_id`),
  KEY `idx_error_code` (`error_code`),
  KEY `idx_status` (`status`),
  KEY `idx_nav_recorded` (`nav_recorded`)
) ENGINE=MyISAM  DEFAULT CHARSET=utf8 COLLATE=utf8_hungarian_ci COMMENT='NAV REST API Hívások és Válaszok Naplója (MyISAM)' AUTO_INCREMENT=247 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `email_change_log`
--

CREATE TABLE IF NOT EXISTS `email_change_log` (
  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL,
  `old_email` varchar(255) NOT NULL,
  `new_email` varchar(255) NOT NULL,
  `log_date` datetime NOT NULL,
  `auth_code` varchar(255) NOT NULL,
  `success` enum('yes','no') NOT NULL DEFAULT 'no',
  `remote_addr` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `auth_code` (`auth_code`),
  KEY `userid` (`userid`),
  KEY `log_date` (`log_date`),
  KEY `success` (`success`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=25 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `hibernate_temp`
--

CREATE TABLE IF NOT EXISTS `hibernate_temp` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` mediumint(8) unsigned NOT NULL,
  `unhib_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `unhib_date` (`unhib_date`),
  KEY `userid` (`userid`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=4675 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `injection_log`
--

CREATE TABLE IF NOT EXISTS `injection_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `remote_addr` varchar(255) NOT NULL,
  `server_var` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `ip_addr_log`
--

CREATE TABLE IF NOT EXISTS `ip_addr_log` (
  `ip` varchar(255) NOT NULL,
  `country` varchar(255) NOT NULL,
  `region` varchar(255) NOT NULL,
  `city` varchar(255) NOT NULL,
  `log_date` date NOT NULL,
  `lat` decimal(9,6) NOT NULL,
  `lng` decimal(9,6) NOT NULL,
  KEY `ip` (`ip`),
  KEY `country` (`country`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `lost_cart_log`
--

CREATE TABLE IF NOT EXISTS `lost_cart_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `last_send_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `send_date` (`last_send_date`),
  FULLTEXT KEY `email` (`email`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=2203 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `lost_cart_log_sent_emails`
--

CREATE TABLE IF NOT EXISTS `lost_cart_log_sent_emails` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `userid` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `send_date` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=2280 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `mail_last_alert_log`
--

CREATE TABLE IF NOT EXISTS `mail_last_alert_log` (
  `member_id` mediumint(8) unsigned NOT NULL,
  `partner_id` mediumint(8) unsigned NOT NULL,
  `alerted` datetime NOT NULL,
  PRIMARY KEY (`member_id`),
  KEY `alerted` (`alerted`),
  KEY `partner_id` (`partner_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `members_first_login`
--

CREATE TABLE IF NOT EXISTS `members_first_login` (
  `userid` mediumint(8) unsigned NOT NULL,
  `login_date` datetime NOT NULL,
  PRIMARY KEY (`userid`),
  KEY `login_date` (`login_date`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `message_board_online`
--

CREATE TABLE IF NOT EXISTS `message_board_online` (
  `member_id` mediumint(8) unsigned NOT NULL,
  `last_update` datetime NOT NULL,
  PRIMARY KEY (`member_id`),
  KEY `last_update` (`last_update`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `otp2010_recurring_log`
--

CREATE TABLE IF NOT EXISTS `otp2010_recurring_log` (
  `rec_id` varchar(255) NOT NULL,
  `log_date` datetime NOT NULL,
  `status` text NOT NULL,
  KEY `rec_id` (`rec_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `otp2010_recurring_success_log`
--

CREATE TABLE IF NOT EXISTS `otp2010_recurring_success_log` (
  `rec_id` varchar(255) NOT NULL,
  `log_date` datetime NOT NULL,
  `amount` smallint(5) unsigned NOT NULL,
  `status` enum('success','bank_error','user_error') NOT NULL,
  KEY `log_date` (`log_date`),
  KEY `status` (`status`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `otp_recurring_cancel_offer`
--

CREATE TABLE IF NOT EXISTS `otp_recurring_cancel_offer` (
  `userid` mediumint(8) unsigned NOT NULL,
  `offer_time` datetime NOT NULL,
  `answer` enum('yes','no') NOT NULL DEFAULT 'no',
  `status` enum('init','done') NOT NULL DEFAULT 'init',
  PRIMARY KEY (`userid`),
  KEY `status` (`status`),
  KEY `answer` (`answer`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `paypal_ipn_log`
--

CREATE TABLE IF NOT EXISTS `paypal_ipn_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `log_date` datetime NOT NULL,
  `log_txt` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `paypal_recurring_cancel_offer`
--

CREATE TABLE IF NOT EXISTS `paypal_recurring_cancel_offer` (
  `userid` mediumint(8) unsigned NOT NULL,
  `offer_time` datetime NOT NULL,
  `answer` enum('yes','no') NOT NULL DEFAULT 'no',
  `status` enum('init','done') NOT NULL DEFAULT 'init',
  PRIMARY KEY (`userid`),
  KEY `answer` (`answer`),
  KEY `status` (`status`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `preferences_system_unreg_answer_log`
--

CREATE TABLE IF NOT EXISTS `preferences_system_unreg_answer_log` (
  `userid` mediumint(8) unsigned NOT NULL,
  `answer` enum('yes','no') NOT NULL,
  `log_date` datetime NOT NULL,
  KEY `userid` (`userid`),
  KEY `answer` (`answer`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `preferences_system_unreg_vip_log`
--

CREATE TABLE IF NOT EXISTS `preferences_system_unreg_vip_log` (
  `userid` mediumint(8) unsigned NOT NULL,
  `last_updated` datetime NOT NULL,
  `subscription_time` datetime NOT NULL,
  PRIMARY KEY (`userid`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `receipts`
--

CREATE TABLE IF NOT EXISTS `receipts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `issue_date` datetime NOT NULL,
  `member_id` mediumint(8) unsigned NOT NULL,
  `doc_id` varchar(255) NOT NULL,
  `product` varchar(255) NOT NULL,
  `amount` mediumint(9) NOT NULL,
  `remark` text NOT NULL,
  `storno_id` int(11) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=4604 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `recommended_users_last_sent_data`
--

CREATE TABLE IF NOT EXISTS `recommended_users_last_sent_data` (
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `last_sent` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`user_id`),
  KEY `last_sent` (`last_sent`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `recommended_users_last_sent_data_after4days`
--

CREATE TABLE IF NOT EXISTS `recommended_users_last_sent_data_after4days` (
  `user_id` mediumint(8) unsigned NOT NULL DEFAULT '0',
  `last_sent` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (`user_id`),
  KEY `last_sent` (`last_sent`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `recommended_users_log`
--

CREATE TABLE IF NOT EXISTS `recommended_users_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL,
  `recommended_userid` int(10) unsigned NOT NULL,
  `sentdate` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`,`recommended_userid`,`sentdate`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=345885 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `recommended_users_log_after4days`
--

CREATE TABLE IF NOT EXISTS `recommended_users_log_after4days` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL,
  `recommended_userid` int(10) unsigned NOT NULL,
  `sentdate` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `recommended_userid` (`recommended_userid`),
  KEY `sentdate` (`sentdate`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=21447130 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `recurring_income_log`
--

CREATE TABLE IF NOT EXISTS `recurring_income_log` (
  `income_date` datetime NOT NULL,
  `amount` int(10) unsigned NOT NULL,
  `type` enum('paypal','otp_init','otp_rec','simple_init','simple_rec','ios_init','ios_rec','android_init','android_rec') NOT NULL,
  `skin` varchar(255) NOT NULL DEFAULT 'parom',
  `userid` mediumint(8) unsigned NOT NULL,
  KEY `income_date` (`income_date`),
  KEY `type` (`type`),
  KEY `skin` (`skin`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `reg_ip`
--

CREATE TABLE IF NOT EXISTS `reg_ip` (
  `userid` mediumint(8) unsigned NOT NULL,
  `reg_time` datetime NOT NULL,
  `ip_address` varchar(255) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `reg_sms`
--

CREATE TABLE IF NOT EXISTS `reg_sms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `msn` varchar(255) NOT NULL,
  `msg` varchar(255) NOT NULL,
  `member_id` int(11) NOT NULL,
  `smsdate` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `reg_temp`
--

CREATE TABLE IF NOT EXISTS `reg_temp` (
  `sid` varchar(255) COLLATE utf8_hungarian_ci NOT NULL,
  `val` text COLLATE utf8_hungarian_ci NOT NULL,
  `last_update` datetime NOT NULL,
  PRIMARY KEY (`sid`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_hungarian_ci;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `rejected_emails`
--

CREATE TABLE IF NOT EXISTS `rejected_emails` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `userid` int(10) unsigned NOT NULL,
  `last_reject_date` datetime NOT NULL,
  `num` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `email` (`email`),
  KEY `userid` (`userid`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1 AUTO_INCREMENT=1 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `saved_searches_temp`
--

CREATE TABLE IF NOT EXISTS `saved_searches_temp` (
  `id` varchar(255) NOT NULL,
  `vars` text NOT NULL,
  `search_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `search_date` (`search_date`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `search_log`
--

CREATE TABLE IF NOT EXISTS `search_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` mediumint(8) unsigned NOT NULL,
  `min_age` tinyint(3) unsigned NOT NULL,
  `max_age` tinyint(3) unsigned NOT NULL,
  `gender` enum('n','f','mindegy','n/a') NOT NULL DEFAULT 'n/a',
  `pic` enum('yes','no','n/a') NOT NULL DEFAULT 'n/a',
  `photo` enum('normal','album','map') NOT NULL,
  `searchdate` datetime NOT NULL,
  `search_type` enum('simple','member_name','member_id','about','advanced','newbies','birthday','full','default','n/a','2012','2020') NOT NULL DEFAULT 'n/a',
  `min_weight` smallint(5) unsigned NOT NULL,
  `max_weight` smallint(5) unsigned NOT NULL,
  `min_height` smallint(5) unsigned NOT NULL,
  `max_height` smallint(5) unsigned NOT NULL,
  `sexuality` enum('mindegy','heteroszexuális','biszexuális','homoszexuális','n/a') NOT NULL DEFAULT 'n/a',
  `residence_distance` mediumint(8) unsigned NOT NULL,
  `residence` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=1063970 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `search_matches_log`
--

CREATE TABLE IF NOT EXISTS `search_matches_log` (
  `who` mediumint(8) unsigned NOT NULL,
  `place` mediumint(8) unsigned NOT NULL,
  `showndate` date NOT NULL,
  KEY `showndate` (`showndate`),
  KEY `who` (`who`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `telepules_seo`
--

CREATE TABLE IF NOT EXISTS `telepules_seo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `telepules_id` int(10) unsigned NOT NULL,
  `telepules_nev` varchar(255) NOT NULL,
  `last_update` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=3846 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `vip_2for1`
--

CREATE TABLE IF NOT EXISTS `vip_2for1` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL,
  `datum` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `datum` (`datum`)
) ENGINE=MyISAM  DEFAULT CHARSET=latin1 AUTO_INCREMENT=10669 ;

-- --------------------------------------------------------

--
--
-- Tábla szerkezet: `vip_2for1_archive`
--

CREATE TABLE IF NOT EXISTS `vip_2for1_archive` (
  `id` int(10) unsigned NOT NULL,
  `member_id` int(10) unsigned NOT NULL,
  `datum` datetime NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
--
