<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/PrismaWebLayout.php';
require_once PrismaWebLayout::path('Uc108Http.php');
require_once PrismaWebLayout::path('Uc108Registration.php');
Uc108Http::headers();
$db = null;
try {
    Uc108Http::authorize();
    // Use the identical identity parser; the precheck never sees a mailbox
    // or other participant details and returns only a generic duplicate status.
    $command = Uc108Registration::command([
        'nom'=>'Precheck','cog'=>'Precheck','email'=>'precheck@example.invalid','email_conf'=>'precheck@example.invalid',
        'poblacio'=>'Precheck','conegut'=>'Precheck','dni'=>$_POST['doc'] ?? null,
        'tipus_doc'=>$_POST['tipus_doc'] ?? null,'url'=>$_POST['url'] ?? null,'codiCurs'=>$_POST['curs'] ?? null
    ]);
    require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
    $db = new ConnexioBBDDSTMT('READ_ONLY');
    $db->connectarBD();
    echo Uc108Registration::precheck($db,$command);
} catch (Throwable $e) { Uc108Http::error($e); }
finally { if ($db !== null) try { $db->desconectarBD(); } catch (Throwable $ignored) {} }
