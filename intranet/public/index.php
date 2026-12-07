<?php
if (function_exists('ini_set')) @ini_set('display_errors', '0');
if (PHP_VERSION_ID < 80400) { http_response_code(503); exit('PHP 8.4 requerit.'); }
require_once dirname(__DIR__) . '/app/IntranetDevAccess.php';
IntranetDevAccess::serve(false);
