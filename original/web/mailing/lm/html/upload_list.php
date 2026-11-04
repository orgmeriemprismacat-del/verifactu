<?php
include( '../lm_settings.php' );

$mlm_debug = False;

if ( $mlm_debug ) {
	error_reporting(E_ALL); 
	ini_set('display_errors','on');
} else {
	error_reporting(E_ALL ^ E_NOTICE); 
	ini_set('display_errors','off');
}

if( !ini_get('safe_mode') ) { @set_time_limit(1800); } // Set script maximum execution time

if ( isset( $_REQUEST['cmd'] ) && !empty( $_REQUEST['cmd'] ) ) { $cmd = $_REQUEST['cmd']; }
if ( isset( $_REQUEST['pwd'] ) && !empty( $_REQUEST['pwd'] ) ) { $pwd = $_REQUEST['pwd']; }
if ( isset( $_REQUEST['action'] ) && !empty( $_REQUEST['action'] ) ) { $action = $_REQUEST['action']; }
if ( isset( $_REQUEST['list'] ) && !empty( $_REQUEST['list'] ) ) { $list = $_REQUEST['list']; }
if ( isset( $_REQUEST['dups'] ) && !empty( $_REQUEST['dups'] ) ) { $dups = $_REQUEST['dups']; }

if ( isset( $_REQUEST['submit'] ) ) {
	$errors = array();
	if ( $pwd == "" ) { $errors[] = "Enter your administrator password in the admin password text box"; $wrong['pwd'] = TRUE; }
	if ( $list == "" ) { $errors[] = "Enter the target list name in the list name text box"; $wrong['list'] = TRUE; }
	if ( $upload == "" ) { $errors[] = "Select a file to upload"; $wrong['upload'] = TRUE; }
		
	if ( count( $errors ) == 0 ) {
		$url  = "../lm.php";
		$url .= "?cmd=$cmd&list=$list&email=$email&firstname=$firstname&lastname=$lastname";
		header("Location: $url");
	}
}

//-- INTERNAL PARAMETERS -------------------------------------------------------

$script_file = $_SERVER["SCRIPT_NAME"];
$script_path = Explode( '/', $script_file );
$script_name = $script_path[ count( $script_path ) - 1 ];

//-- GETTING MLM VERSION  ------------------------------------------------------

$lm_path = "http".(empty($_SERVER['HTTPS'])?'':'s').'://'. $_SERVER['HTTP_HOST'] . str_replace( "html/$script_name", '', $_SERVER['PHP_SELF'] );
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "$lm_path/lm.php?cmd=getversion&pwd=$admin_password");
curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Windows; U; Windows NT 5.1; en-US; rv:1.8.1.1) Gecko/20061204 Firefox/2.0.0.1" );
curl_setopt($ch, CURLOPT_HEADER, false);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
$lm_ver = curl_exec($ch);
curl_close($ch);

?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">

<html xmlns="http://www.w3.org/1999/xhtml">

	<head>
		<meta http-equiv="content-type" content="text/html;charset=utf-8" />
		<meta name="generator" content="Adobe GoLive" />
		<title>Mailing List Upload</title>
		<style type=text/css>
			A:link  { color: #396D84; font-weight: normal; text-decoration: underline }
			A {
				CURSOR: hand; TEXT-DECORATION: none
			}
			A:visited  { color: #396D84; font-weight: normal; text-decoration: underline }
			A:active  { color: #86B82D; text-decoration: underline }
			A:hover   { color: #86B82D; font-weight: normal; text-decoration: underline }
			
			input[type="text"], input[type="password"], textarea {font-weight: bold;}
			select:focus, textarea:focus, input:focus {background-color: #ffffee;}
		</style>
	</head>

	<body>
		<div align="center">
			<br />
			<br />
			<table width="500" border="0" cellspacing="2" cellpadding="0">
				<tr bgcolor="#0059a5" height="22">
					<td height="22">
						<div align="center">
							<font color="white" face="Verdana, Arial, Helvetica, sans-serif"><b>Mailing List Upload</b></font></div>
					</td>
				</tr>
				<tr height="22">
					<td height="22">
						<div align="justify">
							<font size="-2" color="#636363" face="Verdana, Arial, Helvetica, sans-serif">This form allows you to upload a local list to your server in order to be used by MLM. Your list must be a tab delimited list with at least the 'First name', 'Last name', 'Company' and 'Email address' fields in this same order. <br /><br /><b>WARNING:</b> Your server may limit the size of http uploads or the time a script can be running. If you have problems try to split your list into several chunks or ask your server administrator to increase the max_execution_time, max_input_time, memory_limit, post_max_size and upload_max_filesize paramaters in the php.ini file. <br /><br />At this moment the PHP interpreter running on your server has the safe mode set to <?php if( ini_get('safe_mode') ) { echo "ON"; } else { echo "OFF";} ?>, max_execution_time is set to <?php echo ini_get('max_execution_time') . " seconds"; ?>, max_input_time to <?php echo ini_get('max_input_time') . " seconds"; ?>, memory_limit to <?php echo ini_get('memory_limit'); ?>, post_max_size to <?php echo ini_get('post_max_size'); ?> and upload_max_filesize to <?php echo ini_get('upload_max_filesize'); ?>. Note that a value of -1 means unlimited.
						</font></div>
					</td>
				</tr>
				<tr bgcolor="white" height="16">
					<td height="16"></td>
				</tr>
				<tr>
					<td>
						<div align="center">
							<form id="FormName" action="../lm.php" method="post" enctype="multipart/form-data" name="FormName">
								<table width="100%" border="0" cellspacing="2" cellpadding="0">
									<tr height="24">
										<td width="40%" height="24">
											<div align="right">
												<font size="-1" color="#0059a5" face="Verdana"><b>Your admin password</b></font></div>
										</td>
										<td width="15" height="24"></td>
										<td height="24"><input type="password" name="pwd" size="30" value=""/> </td>
										<td height="24"><font size="-2" color="#ff9c9c" face="Geneva,Arial,Helvetica,sans-serif">Required</font></td>
									</tr>
									<tr height="24">
										<td width="40%" height="24">
											<div align="right">
												<font size="-1" color="#0059a5" face="Verdana"><b>List to upload</b></font></div>
										</td>
										<td width="15" height="24"></td>
										<td height="24"><input type="file" name="upload" size="20" /> </td>
										<td height="24"><font size="-2" color="#ff9c9c" face="Geneva,Arial,Helvetica,sans-serif">Required</font></td>
									</tr>
									<tr height="24">
										<td width="40%" height="24">
											<div align="right">
												<font size="-1" color="#0059a5" face="Verdana"><b>Target list name</b></font></div>
										</td>
										<td width="15" height="24"></td>
										<td height="24"><input type="text" name="list" size="30" <?php if ( isset( $_REQUEST['lastname'] ) ) { echo " value=\"$lastname\""; } ?> /> </td>
										<td height="24"><font size="-2" color="#ff9c9c" face="Geneva,Arial,Helvetica,sans-serif">Required</font></td>
									</tr>
									<tr height="24">
										<td width="40%" height="24">
											<div align="right">
												<font size="-1" color="#0059a5" face="Verdana"><b>Action</b></font></div>
										</td>
										<td width="15" height="24"></td>
										<td height="24"><input type="radio" name="action" value="append" checked="checked" /><font size="2" face="Arial"> Append 
										  <input type="radio" name="action" value="overwrite" <?php if ( isset( $_REQUEST['action'] ) && $_REQUEST['action'] == "overwrite" ) { echo "checked=\"checked\""; } ?> /> Overwrite 
										  <input type="radio" name="action" value="unsubscribe" <?php if ( isset( $_REQUEST['action'] ) && $_REQUEST['action'] == "unsubscribe" ) { echo "checked=\"checked\""; } ?> /> Unsubscribe 
										  <input type="radio" name="action" value="delete" <?php if ( isset( $_REQUEST['action'] ) && $_REQUEST['action'] == "delete" ) { echo "checked=\"checked\""; } ?> /> Delete
										  </font></td>
										<td height="24"></td>
									</tr>
                                    
                                    
                                    <tr height="24">
                                    	<td height="24"><div align="right"><font size="-1" color="#0059a5" face="Verdana"><b>Duplicates</b></font></div></td>
									  	<td height="24"></td>
									  	<td height="24"><select name="dups" id="select">
									    <option value="0">Disallow</option>
									    <option <?php if ( isset( $_REQUEST['dups'] ) && $_REQUEST['dups'] == "1" ) { echo "selected "; } ?>value="1">Allow</option>
								      </select></td>
                                    
                                    	<td valign="top" height="20"></td>
                                    </tr>
                                    
                                    
									<tr height="20">
										<td colspan="3" valign="top" height="20"></td>
										<td valign="top" height="20"></td>
									</tr>
									<tr>
										<td width="40%">
											<div align="right">
												<input type="hidden" name="cmd" value="upload" /></div>
										</td>
										<td width="15"></td>
										<td>
											<div align="right">
												<font size="-1" face="Verdana"><b><input type="submit" name="submit" value="Upload" /> <input type="reset" value="Clear Form" /></b></font></div>
										</td>
										<td></td>
									</tr>
									<tr>
										<td colspan="4">
											<div align="center">
												<?php

// --- ERROR CHECKING ---

if ( isset( $_REQUEST['submit'] ) ) {
	if ( count( $errors ) > 0) {
		echo "<table width=\"500\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\">";
		echo "<tr bgcolor=\"#ff0000\" height=\"22\">";
		echo "<td height=\"22\">";
		echo "<div align=\"center\">";
		echo "<font color=\"white\" face=\"Verdana, Arial, Helvetica, sans-serif\"><b>Sorry but we can't process your request</b></font></div>";
		echo "</td>";
		echo "</tr>";
		echo "</table>";
		echo "<font size=\"-1\" color=\"red\" face=\"Verdana, Arial, Helvetica, sans-serif\"\>";
		echo "<b/>Please fix the following issues</b/><br />";
		for($i=0; $i<count($errors); $i++){
			echo $errors[$i]."<br />";
		}
	} else if ( count( $successes ) > 0) {
		echo "<font color=\"blue\" face=\"Verdana, Arial, Helvetica, sans-serif\"\>";
		echo "<b/>Your request has been processed successfully:</b/><br />";
		for($i=0; $i<count($successes); $i++){
			echo $successes[$i]."<br />";
		}
	}
}

?></div>
										</td>
									</tr>
									<tr>
										<td colspan="4">
											<hr />
										</td>
									</tr>
									<tr>
										<td colspan="4">
											<div align="center">
												<font size="-2" color="#636363" face="Verdana, Arial, Helvetica, sans-serif">Maxprog List Manager v<?php echo $lm_ver; ?> - <a href="http://www.maxprog.com/">Max Programming, LLC</a> - Copyright (c) 2008 - <?php echo date("Y"); ?></font></div>
										</td>
									</tr>
								</table>
							</form>
						</div>
					</td>
				</tr>
			</table>
			<br />
			<br />
		</div>
	</body>

</html>