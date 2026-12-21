<?php
declare(strict_types=1);

// Private preparation and technical custody only. Do not copy private keys to PAY.
// prepare < reviewed-input.json   (unsigned output, never publishes)
// publish <request-uuid> <approved-actor|-> [previous-sha256] < signed-pair.json
// withdraw <request-uuid> <current-sha256>
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/autoload.php';
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DIRECT_PUBLISH_DEV')!=='1')
        throw new RuntimeException('Disabled');
    if (($argv[1]??null)==='prepare' && $argc===2) {
        // Private producer only: stdout is an unsigned package for the two
        // independent evidence sources, never an approved publication.
        $bytes=stream_get_contents(STDIN,1048577);
        if (!is_string($bytes)||strlen($bytes)>1048576) throw new RuntimeException('Invalid input');
        $input=json_decode($bytes,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($input)||count($input)!==2 || !is_array($input['decision']??null)
            || !is_array($input['protection']??null))
            throw new RuntimeException('Invalid preparation input');
        $config=require dirname(__DIR__).'/config/sif.php';
        $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
        $web=\Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        try {
            if (!$sif->beginTransaction() || !$web->beginTransaction()) throw new RuntimeException('Preparation unavailable');
            $draft=\Prisma\Sif\Service\PendingRefundIntakePreparation::prepare($sif,$web,
                $input['decision'],$input['protection']);
        } finally {
            // No writer or publication is called; including initial FLOW rows,
            // rollback both sessions before returning a privately reviewed draft.
            $cleanup=null;
            foreach ([$web,$sif] as $db) {
                try {
                    if ($db->inTransaction() && (!$db->rollBack() || $db->inTransaction()))
                        throw new RuntimeException('Preparation cleanup uncertain');
                } catch (Throwable $e) { $cleanup??=$e; }
            }
            if ($cleanup!==null) throw new RuntimeException('Preparation cleanup uncertain',0,$cleanup);
        }
        echo json_encode($draft,JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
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
