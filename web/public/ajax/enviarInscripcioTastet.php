<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/PrismaWebLayout.php';
require_once PrismaWebLayout::path('Uc108Http.php');
require_once PrismaWebLayout::path('Uc108Registration.php');
Uc108Http::headers();
$db = null;
try {
    Uc108Http::authorize();
    $command = Uc108Registration::command($_POST);
    require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
    require_once PrismaWebLayout::path('Uc108StrictReadSession.php');
    $db = new ConnexioBBDDSTMT('TASTET_ENROLLMENT');
    $db->connectarBD();
    if (!$db->connexio->autocommit(true)) throw new RuntimeException('TASTET_AUTOCOMMIT_UNAVAILABLE');
    $locks = Uc108StrictReadSession::fromLegacy($db);
    $result = Uc108Registration::register($db,$locks,$command);
    if ($result['status'] === 'DUPLICATE') echo 'DUPLICATE';
    else {
        try {
            require_once PrismaWebLayout::path('Uc108RegistrationNotice.php');
            Uc108RegistrationNotice::send($db,$command,$result);
        } catch (Throwable $e) { error_log('UC108_POST_INSERT_NOTICE_UNAVAILABLE id='.(int)$result['id']); }
        // Exactly one opaque token, even if a notification failed.
        echo $result['token'];
    }
} catch (Throwable $e) { Uc108Http::error($e); }
finally { if ($db !== null) try { $db->desconectarBD(); } catch (Throwable $ignored) {} }
