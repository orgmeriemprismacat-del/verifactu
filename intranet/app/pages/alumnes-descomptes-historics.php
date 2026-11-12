<?php
declare(strict_types=1);
// Compatibility entry only. The canonical page enforces its own history READ ACL.
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    return;
}
header('Location: /dades/historic/validacio-descomptes/', true, 302);
return;
