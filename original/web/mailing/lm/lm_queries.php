<?php

function GetCreateDatabaseQuery( $mySQLversion, $dbname ) {
	if ( $mySQLversion == 3 ) {
		$query = "CREATE DATABASE IF NOT EXISTS `$dbname`;";
	} else if ( $mySQLversion == 4 ) {
		$query = "CREATE DATABASE IF NOT EXISTS `$dbname`;";
		//$query = "CREATE DATABASE IF NOT EXISTS `$dbname` DEFAULT CHARACTER SET latin1 COLLATE latin1_swedish_ci;";
	} else {
		$query = "CREATE DATABASE IF NOT EXISTS `$dbname`;";
		//$query = "CREATE DATABASE IF NOT EXISTS `$dbname` DEFAULT CHARACTER SET latin1 COLLATE latin1_swedish_ci;";
		//$query = "CREATE DATABASE IF NOT EXISTS $dbname CHARACTER SET utf8 COLLATE utf8_bin;";
	}	
	return $query;
}

function GetCreateListTableQuery( $mySQLversion, $tbname ) {
	if ( $mySQLversion == 3 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_list` varchar(64) NOT NULL default '',
					`fld_firstname` varchar(64) default NULL,
					`fld_lastname` varchar(64) default NULL,
					`fld_company` varchar(64) default NULL,
					`fld_email` varchar(64) NOT NULL default '',
					`fld_opt1` varchar(128) default NULL,
					`fld_opt2` varchar(128) default NULL,
					`fld_opt3` varchar(128) default NULL,
					`fld_opt4` varchar(128) default NULL,
					`fld_opt5` varchar(128) default NULL,
					`fld_opt6` varchar(128) default NULL,
					`fld_opt7` varchar(128) default NULL,
					`fld_opt8` varchar(128) default NULL,
					`fld_opt9` varchar(128) default NULL,
					`fld_opt10` varchar(128) default NULL,
					`fld_opt11` varchar(128) default NULL,
					`fld_opt12` varchar(128) default NULL,
					`fld_opt13` varchar(128) default NULL,
					`fld_opt14` varchar(128) default NULL,
					`fld_opt15` varchar(128) default NULL,
					`fld_opt16` varchar(128) default NULL,
					`fld_opt17` varchar(128) default NULL,
					`fld_opt18` varchar(128) default NULL,
					`fld_opt19` varchar(128) default NULL,
					`fld_opt20` varchar(128) default NULL,
					`fld_sub` tinyint(1) NOT NULL default '1',
					`fld_bl` tinyint(1) NOT NULL default '0',
					`fld_pwd` varchar(64) default NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_list` (`fld_list`)
				  ) TYPE=MyISAM AUTO_INCREMENT=1 ;";
	} else if ( $mySQLversion == 4 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_list` varchar(64) collate utf8_bin NOT NULL default '',
					`fld_firstname` varchar(64) collate utf8_bin default NULL,
					`fld_lastname` varchar(64) collate utf8_bin default NULL,
					`fld_company` varchar(64) collate utf8_bin default NULL,
					`fld_email` varchar(64) collate utf8_bin NOT NULL default '',
					`fld_opt1` varchar(128) collate utf8_bin default NULL,
					`fld_opt2` varchar(128) collate utf8_bin default NULL,
					`fld_opt3` varchar(128) collate utf8_bin default NULL,
					`fld_opt4` varchar(128) collate utf8_bin default NULL,
					`fld_opt5` varchar(128) collate utf8_bin default NULL,
					`fld_opt6` varchar(128) collate utf8_bin default NULL,
					`fld_opt7` varchar(128) collate utf8_bin default NULL,
					`fld_opt8` varchar(128) collate utf8_bin default NULL,
					`fld_opt9` varchar(128) collate utf8_bin default NULL,
					`fld_opt10` varchar(128) collate utf8_bin default NULL,
					`fld_opt11` varchar(128) collate utf8_bin default NULL,
					`fld_opt12` varchar(128) collate utf8_bin default NULL,
					`fld_opt13` varchar(128) collate utf8_bin default NULL,
					`fld_opt14` varchar(128) collate utf8_bin default NULL,
					`fld_opt15` varchar(128) collate utf8_bin default NULL,
					`fld_opt16` varchar(128) collate utf8_bin default NULL,
					`fld_opt17` varchar(128) collate utf8_bin default NULL,
					`fld_opt18` varchar(128) collate utf8_bin default NULL,
					`fld_opt19` varchar(128) collate utf8_bin default NULL,
					`fld_opt20` varchar(128) collate utf8_bin default NULL,
					`fld_sub` tinyint(1) NOT NULL default '1',
					`fld_bl` tinyint(1) NOT NULL default '0',
					`fld_pwd` varchar(64) collate utf8_bin default NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_list` (`fld_list`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin AUTO_INCREMENT=1 ;";
	} else {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` BIGINT NOT NULL AUTO_INCREMENT,
 					`fld_list` varchar(64) NOT NULL,
  					`fld_firstname` varchar(64) NULL,
 					`fld_lastname` varchar(64) NULL,
 					`fld_company` varchar(64) NULL,
 					`fld_email` varchar(64) NOT NULL,
 					`fld_opt1` varchar(128) NULL,
 					`fld_opt2` varchar(128) NULL,
 					`fld_opt3` varchar(128) NULL,
 					`fld_opt4` varchar(128) NULL,
 					`fld_opt5` varchar(128) NULL,
 					`fld_opt6` varchar(128) NULL,
 					`fld_opt7` varchar(128) NULL,
 					`fld_opt8` varchar(128) NULL,
 					`fld_opt9` varchar(128) NULL,
 					`fld_opt10` varchar(128) NULL,
 					`fld_opt11` varchar(128) NULL,
 					`fld_opt12` varchar(128) NULL,
 					`fld_opt13` varchar(128) NULL,
 					`fld_opt14` varchar(128) NULL,
 					`fld_opt15` varchar(128) NULL,
 					`fld_opt16` varchar(128) NULL,
 					`fld_opt17` varchar(128) NULL,
 					`fld_opt18` varchar(128) NULL,
 					`fld_opt19` varchar(128) NULL,
 					`fld_opt20` varchar(128) NULL,
 					`fld_sub` tinyint(1) NOT NULL default '1',
 					`fld_bl` tinyint(1) NOT NULL default '0',
 					`fld_pwd` varchar(64) NULL,
 					PRIMARY KEY  (`fld_id`),
 					KEY `fld_list` (`fld_list`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin;";
	}	
	return $query;
}

function GetCreateClickTableQuery( $mySQLversion, $tbname ) {
	if ( $mySQLversion == 3 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_date` datetime NOT NULL default '0000-00-00 00:00:00',
					`fld_delivery` bigint(20) NOT NULL default '0',
					`fld_subject` varchar(128) default NULL,
					`fld_alt` text NOT NULL,
					`fld_url` text NOT NULL,
					`fld_firstname` varchar(64) default NULL,
					`fld_lastname` varchar(64) default NULL,
					`fld_company` varchar(64) default NULL,
					`fld_email` varchar(64) default NULL,
					`fld_list` varchar(64) default NULL,
					`fld_total` bigint(20) default NULL,
					`fld_ip` varchar(64) default NULL,
					`fld_os` varchar(64) default NULL,
					`fld_browser` varchar(64) default NULL,
					`fld_other` text,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_delivery` (`fld_delivery`),
					KEY `fld_date` (`fld_date`)
				  ) TYPE=MyISAM AUTO_INCREMENT=1 ;";
	} else if ( $mySQLversion == 4 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_date` datetime NOT NULL default '0000-00-00 00:00:00',
					`fld_delivery` bigint(20) NOT NULL default '0',
					`fld_subject` varchar(128) collate utf8_bin default NULL,
					`fld_alt` text collate utf8_bin NOT NULL,
					`fld_url` text collate utf8_bin NOT NULL,
					`fld_firstname` varchar(64) collate utf8_bin default NULL,
					`fld_lastname` varchar(64) collate utf8_bin default NULL,
					`fld_company` varchar(64) collate utf8_bin default NULL,
					`fld_email` varchar(64) collate utf8_bin default NULL,
					`fld_list` varchar(64) collate utf8_bin default NULL,
					`fld_total` bigint(20) default NULL,
					`fld_ip` varchar(64) collate utf8_bin default NULL,
					`fld_os` varchar(64) collate utf8_bin default NULL,
					`fld_browser` varchar(64) collate utf8_bin default NULL,
					`fld_other` text collate utf8_bin,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_delivery` (`fld_delivery`),
					KEY `fld_date` (`fld_date`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin AUTO_INCREMENT=1 ;";
	} else {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` BIGINT NOT NULL AUTO_INCREMENT,
					`fld_date` datetime NOT NULL,
					`fld_delivery` bigint NOT NULL,
					`fld_subject` varchar(128) NULL,
					`fld_alt` varchar(256) NOT NULL,
					`fld_url` varchar(256) NOT NULL,
					`fld_firstname` varchar(64) NULL,
					`fld_lastname` varchar(64) NULL,
					`fld_company` varchar(64) NULL,
				 	`fld_email` varchar(64) NULL,				
 					`fld_list` varchar(64) NULL,
					`fld_total` bigint NULL,
					`fld_ip` varchar(64) NULL,
					`fld_os` varchar(64) NULL,
					`fld_browser` varchar(64) NULL,
					`fld_other` varchar(256) NULL,
 					PRIMARY KEY  (`fld_id`),
 					KEY `fld_delivery` (`fld_delivery`),
					KEY `fld_date` (`fld_date`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin;";
	}	
	return $query;
}

function GetCreateLocalTableQuery( $mySQLversion, $tbname ) {
	if ( $mySQLversion == 3 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_list` varchar(128) NOT NULL default '',
					`fld_firstname` varchar(64) default NULL,
					`fld_lastname` varchar(64) default NULL,
					`fld_company` varchar(64) default NULL,
					`fld_email` varchar(64) NOT NULL default '',
					`fld_opt1` varchar(128) default NULL,
					`fld_opt2` varchar(128) default NULL,
					`fld_opt3` varchar(128) default NULL,
					`fld_opt4` varchar(128) default NULL,
					`fld_opt5` varchar(128) default NULL,
					`fld_opt6` varchar(128) default NULL,
					`fld_opt7` varchar(128) default NULL,
					`fld_opt8` varchar(128) default NULL,
					`fld_opt9` varchar(128) default NULL,
					`fld_opt10` varchar(128) default NULL,
					`fld_opt11` varchar(128) default NULL,
					`fld_opt12` varchar(128) default NULL,
					`fld_opt13` varchar(128) default NULL,
					`fld_opt14` varchar(128) default NULL,
					`fld_opt15` varchar(128) default NULL,
					`fld_opt16` varchar(128) default NULL,
					`fld_opt17` varchar(128) default NULL,
					`fld_opt18` varchar(128) default NULL,
					`fld_opt19` varchar(128) default NULL,
					`fld_opt20` varchar(128) default NULL,
					`fld_action` tinyint(1) NOT NULL default '0',
					`fld_test` tinyint(1) NOT NULL default '0',
					`fld_processed` tinyint(1) NOT NULL default '0',
					`fld_bl` tinyint(1) NOT NULL default '0',
					`fld_pwd` varchar(64) default NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_list` (`fld_list`)
				  ) TYPE=MyISAM AUTO_INCREMENT=1 ;";
	} else if ( $mySQLversion == 4 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_list` varchar(128) collate utf8_bin NOT NULL default '',
					`fld_firstname` varchar(64) collate utf8_bin default NULL,
					`fld_lastname` varchar(64) collate utf8_bin default NULL,
					`fld_company` varchar(64) collate utf8_bin default NULL,
					`fld_email` varchar(64) collate utf8_bin NOT NULL default '',
					`fld_opt1` varchar(128) collate utf8_bin default NULL,
					`fld_opt2` varchar(128) collate utf8_bin default NULL,
					`fld_opt3` varchar(128) collate utf8_bin default NULL,
					`fld_opt4` varchar(128) collate utf8_bin default NULL,
					`fld_opt5` varchar(128) collate utf8_bin default NULL,
					`fld_opt6` varchar(128) collate utf8_bin default NULL,
					`fld_opt7` varchar(128) collate utf8_bin default NULL,
					`fld_opt8` varchar(128) collate utf8_bin default NULL,
					`fld_opt9` varchar(128) collate utf8_bin default NULL,
					`fld_opt10` varchar(128) collate utf8_bin default NULL,
					`fld_opt11` varchar(128) collate utf8_bin default NULL,
					`fld_opt12` varchar(128) collate utf8_bin default NULL,
					`fld_opt13` varchar(128) collate utf8_bin default NULL,
					`fld_opt14` varchar(128) collate utf8_bin default NULL,
					`fld_opt15` varchar(128) collate utf8_bin default NULL,
					`fld_opt16` varchar(128) collate utf8_bin default NULL,
					`fld_opt17` varchar(128) collate utf8_bin default NULL,
					`fld_opt18` varchar(128) collate utf8_bin default NULL,
					`fld_opt19` varchar(128) collate utf8_bin default NULL,
					`fld_opt20` varchar(128) collate utf8_bin default NULL,
					`fld_action` tinyint(1) NOT NULL default '0',
					`fld_test` tinyint(1) NOT NULL default '0',
					`fld_processed` tinyint(1) NOT NULL default '0',
					`fld_bl` tinyint(1) NOT NULL default '0',
					`fld_pwd` varchar(64) collate utf8_bin default NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_list` (`fld_list`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin AUTO_INCREMENT=1 ;";
	} else {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` BIGINT NOT NULL AUTO_INCREMENT,
					`fld_list` varchar(128) NOT NULL,
					`fld_firstname` varchar(64) NULL,
					`fld_lastname` varchar(64) NULL,
					`fld_company` varchar(64) NULL,
					`fld_email` varchar(64) NOT NULL,
					`fld_opt1` varchar(128) NULL,
 					`fld_opt2` varchar(128) NULL,
 					`fld_opt3` varchar(128) NULL,
 					`fld_opt4` varchar(128) NULL,
 					`fld_opt5` varchar(128) NULL,
 					`fld_opt6` varchar(128) NULL,
 					`fld_opt7` varchar(128) NULL,
 					`fld_opt8` varchar(128) NULL,
 				 	`fld_opt9` varchar(128) NULL,
 					`fld_opt10` varchar(128) NULL,
 					`fld_opt11` varchar(128) NULL,
 					`fld_opt12` varchar(128) NULL,
 					`fld_opt13` varchar(128) NULL,
 					`fld_opt14` varchar(128) NULL,
 					`fld_opt15` varchar(128) NULL,
 					`fld_opt16` varchar(128) NULL,
 					`fld_opt17` varchar(128) NULL,
 					`fld_opt18` varchar(128) NULL,
 					`fld_opt19` varchar(128) NULL,
 					`fld_opt20` varchar(128) NULL,
 					`fld_action` tinyint(1) NOT NULL,
					`fld_test` tinyint(1) NOT NULL,
					`fld_processed` tinyint(1) NOT NULL default '0',
					`fld_bl` tinyint(1) NOT NULL default '0',
 					`fld_pwd` varchar(64) NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_list` (`fld_list`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin;";
	}	
	return $query;
}

function GetCreateRequestTableQuery( $mySQLversion, $tbname ) {
	if ( $mySQLversion == 3 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_reference` varchar(64) NOT NULL default '',
					`fld_date` datetime NOT NULL default '0000-00-00 00:00:00',
					`fld_command` varchar(64) NOT NULL default '',
					`fld_lists` varchar(1024) default NULL,
					`fld_firstname` varchar(64) default NULL,
					`fld_lastname` varchar(64) default NULL,
					`fld_company` varchar(64) default NULL,
					`fld_email` varchar(64) NOT NULL default '',
					`fld_opt1` varchar(128) default NULL,
					`fld_opt2` varchar(128) default NULL,
					`fld_opt3` varchar(128) default NULL,
					`fld_opt4` varchar(128) default NULL,
					`fld_opt5` varchar(128) default NULL,
					`fld_opt6` varchar(128) default NULL,
					`fld_opt7` varchar(128) default NULL,
					`fld_opt8` varchar(128) default NULL,
					`fld_opt9` varchar(128) default NULL,
					`fld_opt10` varchar(128) default NULL,
					`fld_opt11` varchar(128) default NULL,
					`fld_opt12` varchar(128) default NULL,
					`fld_opt13` varchar(128) default NULL,
					`fld_opt14` varchar(128) default NULL,
					`fld_opt15` varchar(128) default NULL,
					`fld_opt16` varchar(128) default NULL,
					`fld_opt17` varchar(128) default NULL,
					`fld_opt18` varchar(128) default NULL,
					`fld_opt19` varchar(128) default NULL,
					`fld_opt20` varchar(128) default NULL,
					`fld_sub` tinyint(1) NOT NULL default '0',
					`fld_bl` tinyint(1) NOT NULL default '0',
					`fld_pwd` varchar(64) default NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_reference` (`fld_reference`)
				  ) TYPE=MyISAM AUTO_INCREMENT=1 ;";
	} else if ( $mySQLversion == 4 ) {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` bigint(20) NOT NULL auto_increment,
					`fld_reference` varchar(64) collate utf8_bin NOT NULL default '',
					`fld_date` datetime NOT NULL default '0000-00-00 00:00:00',
					`fld_command` varchar(64) collate utf8_bin NOT NULL default '',
					`fld_lists` varchar(1024) collate utf8_bin default NULL,
					`fld_firstname` varchar(64) collate utf8_bin default NULL,
					`fld_lastname` varchar(64) collate utf8_bin default NULL,
					`fld_company` varchar(64) collate utf8_bin default NULL,
					`fld_email` varchar(64) collate utf8_bin NOT NULL default '',
					`fld_opt1` varchar(128) collate utf8_bin default NULL,
					`fld_opt2` varchar(128) collate utf8_bin default NULL,
					`fld_opt3` varchar(128) collate utf8_bin default NULL,
					`fld_opt4` varchar(128) collate utf8_bin default NULL,
					`fld_opt5` varchar(128) collate utf8_bin default NULL,
					`fld_opt6` varchar(128) collate utf8_bin default NULL,
					`fld_opt7` varchar(128) collate utf8_bin default NULL,
					`fld_opt8` varchar(128) collate utf8_bin default NULL,
					`fld_opt9` varchar(128) collate utf8_bin default NULL,
					`fld_opt10` varchar(128) collate utf8_bin default NULL,
					`fld_opt11` varchar(128) collate utf8_bin default NULL,
					`fld_opt12` varchar(128) collate utf8_bin default NULL,
					`fld_opt13` varchar(128) collate utf8_bin default NULL,
					`fld_opt14` varchar(128) collate utf8_bin default NULL,
					`fld_opt15` varchar(128) collate utf8_bin default NULL,
					`fld_opt16` varchar(128) collate utf8_bin default NULL,
					`fld_opt17` varchar(128) collate utf8_bin default NULL,
					`fld_opt18` varchar(128) collate utf8_bin default NULL,
					`fld_opt19` varchar(128) collate utf8_bin default NULL,
					`fld_opt20` varchar(128) collate utf8_bin default NULL,
					`fld_sub` tinyint(1) NOT NULL default '0',
					`fld_bl` tinyint(1) NOT NULL default '0',
					`fld_pwd` varchar(64) collate utf8_bin default NULL,
					PRIMARY KEY  (`fld_id`),
					KEY `fld_reference` (`fld_reference`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin AUTO_INCREMENT=1 ;";
	} else {
		$query = "CREATE TABLE IF NOT EXISTS `$tbname` (
					`fld_id` BIGINT NOT NULL AUTO_INCREMENT,
					`fld_reference` varchar(64) NOT NULL,
					`fld_date` datetime NOT NULL,
					`fld_command` varchar(64) NOT NULL,
 					`fld_lists` varchar(1024) NOT NULL,
  					`fld_firstname` varchar(64) NULL,
 					`fld_lastname` varchar(64) NULL,
 					`fld_company` varchar(64) NULL,
 					`fld_email` varchar(64) NOT NULL,
 					`fld_opt1` varchar(128) NULL,
 					`fld_opt2` varchar(128) NULL,
 					`fld_opt3` varchar(128) NULL,
 					`fld_opt4` varchar(128) NULL,
 					`fld_opt5` varchar(128) NULL,
 					`fld_opt6` varchar(128) NULL,
 					`fld_opt7` varchar(128) NULL,
 					`fld_opt8` varchar(128) NULL,
 					`fld_opt9` varchar(128) NULL,
 					`fld_opt10` varchar(128) NULL,
 					`fld_opt11` varchar(128) NULL,
 					`fld_opt12` varchar(128) NULL,
 					`fld_opt13` varchar(128) NULL,
 					`fld_opt14` varchar(128) NULL,
 					`fld_opt15` varchar(128) NULL,
 					`fld_opt16` varchar(128) NULL,
 					`fld_opt17` varchar(128) NULL,
 					`fld_opt18` varchar(128) NULL,
 					`fld_opt19` varchar(128) NULL,
 					`fld_opt20` varchar(128) NULL,
 					`fld_sub` tinyint(1) NOT NULL default '0',
 					`fld_bl` tinyint(1) NOT NULL default '0',
 					`fld_pwd` varchar(64) NULL,
 					PRIMARY KEY  (`fld_id`),
 					KEY `fld_reference` (`fld_reference`)
				  ) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_bin;";
	}	
	return $query;
}

?>