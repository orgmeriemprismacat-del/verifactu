<?php
declare(strict_types=1);

use Prisma\Sif\Service\HistoricalTpvRecoveryCron;
use Prisma\Sif\Service\HistoricalTpvRecoveryRunner;
use Prisma\Sif\Service\HistoricalTpvRecoveryManifestStore;

ini_set('display_errors','0');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
http_response_code(404);
require dirname(__DIR__,2).'/src/autoload.php';

$token=HistoricalTpvRecoveryCron::tokenFromHttp($_SERVER);
if ($token===null) exit;
try {
    // Refuse all other runtime identities before even consuming a private request.
    require_once dirname(__DIR__,2).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV')!=='development') exit;
    $private=dirname(__DIR__,2).'/private';
    $dir=$private.'/historical-tpv-recovery';
    if (is_link($private)||realpath($private)!==$private||realpath($dir)!==$dir) exit;
    // The hosting may disconnect a slow HTTP client. A hard FPM timeout
    // remains possible; the consumed request/report still fail closed.
    ignore_user_abort(true);
    $status=HistoricalTpvRecoveryCron::tick($dir,$token,
        static fn(?string $hash,int $batch,bool $list,callable $out,bool $rectified=false):int =>
            HistoricalTpvRecoveryRunner::run($hash,$batch,$list,$out,new HistoricalTpvRecoveryManifestStore($dir,$rectified),$rectified));
    // Never return identifiers, counts, errors or secret values to HTTP.
    http_response_code($status);
} catch (Throwable) {http_response_code(500);}

