<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetDevPresence.php';
foreach ([[null,0,'Visible recentment'],[null,120,'Visible recentment'],[null,121,'Sense senyal recent'],[null,600,'Sense senyal recent'],[null,601,'No detectada'],['2026-12-11 00:00:00',0,'Sessió tancada']] as [$logout,$age,$expected]) {
    if (IntranetDevPresence::status($logout,$age) !== $expected) throw new RuntimeException('Presence status mismatch');
}
putenv('INTRA_DEV_PRESENCE_ENABLED=0');
if (IntranetDevPresence::enabled()) throw new RuntimeException('Unexpected activation');
echo "Presence status cases OK\n";
