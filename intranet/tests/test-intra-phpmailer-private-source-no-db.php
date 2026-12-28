<?php
declare(strict_types=1);
// No database, SMTP socket, secrets or production configuration.
$repo=dirname(__DIR__,2);
$source=$repo.'/sif/vendor/phpmailer/src';
$root=sys_get_temp_dir().'/intra-phpmailer-'.bin2hex(random_bytes(6));
mkdir($root.'/app',0700,true);
mkdir($root.'/public',0700,true);
mkdir($root.'/private/vendor/phpmailer/src',0700,true);
foreach (['IntranetPrivateDependencies.php','IntranetPrivateFilePaths.php','MailConfig.php'] as $name)
    copy($repo.'/intranet/app/'.$name,$root.'/app/'.$name);
require $root.'/app/IntranetPrivateDependencies.php';
require $root.'/app/MailConfig.php';
function expectBlocked(string $code):void {
    try { IntranetPrivateDependencies::newMailer(); }
    catch (RuntimeException $error) {
        if ($error->getMessage()===$code && $error->getCode()===503) return;
        throw $error;
    }
    throw new RuntimeException('Unexpected mailer availability: '.$code);
}
$folder=$root.'/private/vendor/phpmailer/src';
try {
    expectBlocked('INTRA_PHPMAILER_SOURCE_INCOMPLETE');
    file_put_contents($root.'/public/Exception.php','<?php throw new Exception("PUBLIC_EXECUTED");');
    if (!symlink($root.'/public/Exception.php',$folder.'/Exception.php')) throw new RuntimeException('symlink fixture');
    expectBlocked('INTRA_PHPMAILER_SOURCE_UNSAFE');
    unlink($folder.'/Exception.php');
    foreach (['Exception.php','SMTP.php','PHPMailer.php'] as $file) {
        if (!copy($source.'/'.$file,$folder.'/'.$file)) throw new RuntimeException('Missing PAY PHPMailer source');
    }
    // A private Composer autoload may be unrelated to mail; the explicit
    // complete PHPMailer source must not execute it.
    file_put_contents($root.'/private/vendor/autoload.php','<?php throw new Exception("UNRELATED_AUTOLOAD");');
    $mailer=IntranetPrivateDependencies::newMailer();
    if (get_class($mailer)!=='PHPMailer\\PHPMailer\\PHPMailer' ||
        (new ReflectionClass($mailer))->getFileName()!==$folder.'/PHPMailer.php')
        throw new RuntimeException('Wrong PHPMailer origin');
    if (!($mailer instanceof PHPMailer\PHPMailer\PHPMailer)) throw new RuntimeException('Wrong class');
    // Configure the real library without calling send() or opening a socket.
    putenv('SIF_ENV=development');
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
    putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@prisma.cat');
    if (!MailConfig::configureTpvIncidentQa($mailer,'secretaria@prisma.cat','','secretaria@prisma.cat','qa@prisma.cat') ||
        $mailer->Host!=='smtp-relay.gmail.com' || $mailer->SMTPAuth!==false ||
        !$mailer->setFrom('secretaria@prisma.cat','Secretaria') ||
        !$mailer->addAddress('qa@prisma.cat') ||
        $mailer->getToAddresses()[0][0]!=='qa@prisma.cat') throw new RuntimeException('Workspace configuration failed');
    if (get_class(IntranetPrivateDependencies::newMailer())!==get_class($mailer))
        throw new RuntimeException('Second instance failed');
    echo "PASS actual private PHPMailer source, incomplete/symlink blocking, Workspace configuration; no SMTP\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        if ($entry->isLink() || $entry->isFile()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($root);
}
