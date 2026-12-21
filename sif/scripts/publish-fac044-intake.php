<?php
declare(strict_types=1);

// Offline technical custody only. Do not copy private keys to PAY.
// publish <request-uuid> <approved-actor|-> [previous-sha256] < signed-pair.json
// withdraw <request-uuid> <current-sha256>
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/autoload.php';
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DIRECT_PUBLISH_DEV')!=='1')
        throw new RuntimeException('Disabled');
    $publisher=new \Prisma\Sif\Service\PendingRefundIntakePublisher(dirname(__DIR__).'/private/fac044-intake');
    if (($argv[1]??null)==='publish' && in_array($argc,[4,5],true)) {
        $bytes=stream_get_contents(STDIN,3145729);
        if (!is_string($bytes)||strlen($bytes)>3145728) throw new RuntimeException('Invalid input');
        $result=$publisher->publish($argv[2],$argv[3]==='-'?null:$argv[3],$bytes,$argv[4]??null);
    } elseif (($argv[1]??null)==='withdraw' && $argc===4) {
        $result=$publisher->withdraw($argv[2],$argv[3]);
    } else throw new RuntimeException('Invalid invocation');
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
} catch (Throwable) {
    fwrite(STDERR,"FAC044_PUBLICATION_REVIEW_REQUIRED\n");
    exit(1);
}
