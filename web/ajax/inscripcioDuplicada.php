<?php
/** UC107: retired anonymous enrollment-membership oracle.
 * Deduplication and capability-bound replay happen only in the enrollment POST.
 * Do not accept DNI in a public read endpoint or reveal enrollment existence.
 */
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
http_response_code(410);
echo 'Error: comprova la inscripció mitjançant el formulari actualitzat.';
