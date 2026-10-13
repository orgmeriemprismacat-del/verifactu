<?php
declare(strict_types=1);
/** Historical gift checkout closed. SIF creates new intent-bound orders. */
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: text/plain; charset=UTF-8');
http_response_code(410);
exit('Utilitza el circuit nou de pagament de regal al SIF.');
