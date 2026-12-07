<?php
declare(strict_types=1);

// Pure OFF-mode proof: notification handoff must remain inert even when
// called with an apparently successful SIF payment/projected WEB snapshot.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc023PostcommitManualNoticeRuntime;

final class Uc023PostcommitFakeDb extends PDO
{
    public function __construct() {}
    public function inTransaction(): bool { return false; }
}
$db=new Uc023PostcommitFakeDb();
$called=false;
$runtime=new Uc023PostcommitManualNoticeRuntime(
    function () use (&$called): array {
        $called=true;
        throw new RuntimeException('Notice writer must not be called in OFF mode');
    }
);
$old=getenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED');
putenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED=0');
try {
    foreach ([
        ['status'=>'PENDING','retry_payment'=>false],
        ['status'=>'PROJECTED','retry_payment'=>false],
        ['status'=>'REVIEW_REQUIRED','retry_payment'=>false]
    ] as $state) {
        $out=$runtime->afterCommit($db,[],
            '11111111-1111-4111-8111-111111111111',$state);
        if (($out['status']??null)!=='PENDING'
            ||($out['notification_queued']??null)!==false
            ||($out['smtp_attempted']??null)!==false
            ||($out['retry_payment']??null)!==false || $called) {
            throw new RuntimeException('UC023 notice queued or retried money with flags OFF');
        }
    }
} finally {
    $old===false ? putenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED')
        : putenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED='.$old);
}
echo "UC023 notice OFF: all outcomes PENDING without SMTP/CHARGE/DB (pure)\n";
