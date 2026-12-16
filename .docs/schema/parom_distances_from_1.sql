-- phpMyAdmin SQL Dump
-- version 3.3.1
-- http://www.phpmyadmin.net
--
-- Hoszt: paromdb2
-- Létrehozás ideje: 2026. szept. 24. 09:19
-- Szerver verzió: 5.1.73
-- PHP verzió: 5.6.40-103+0~20260703.133+debian12~1.gbpfcb859

SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8 */;

--
-- Adatbázis: `parom_distances`
--

-- --------------------------------------------------------

--
-- Tábla szerkezet: `from_1`
--

CREATE TABLE IF NOT EXISTS `from_1` (
  `to` smallint(5) unsigned NOT NULL DEFAULT '0',
  `distance` smallint(5) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`to`),
  KEY `distance` (`distance`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;
