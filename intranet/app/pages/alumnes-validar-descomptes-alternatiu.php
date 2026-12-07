<?php
declare(strict_types=1);

// The alternate presentation has been retired. Keep old bookmarked GET links
// pointing to the single canonical, session- and apartats-protected screen.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    return;
}
header('Cache-Control: private, no-store, max-age=0');
header('Location: /alumnes/validar-descomptes/', true, 302);
return;
