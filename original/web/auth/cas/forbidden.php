<?php
// version $Id: forbidden.php,v 1.5.2.1 2007/02/28 05:36:28 nicolasconnault Exp $
// Page for forbidden access from CAS
    require("../../config.php");

    if (!$site = get_site()) {
        print_error('nosite', '', '', NULL, true);
    }

    $loginsite = get_string("loginsite");
    $errormsg = get_string("auth_cas_invalidcaslogin", "auth");

    print_header("$site->fullname: $loginsite", $site->fullname, $loginsite);
    include("forbidden.html");
    print_footer();
    exit;
?>

