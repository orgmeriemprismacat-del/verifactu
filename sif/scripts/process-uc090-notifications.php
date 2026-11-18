<?php

declare(strict_types=1);

/**
 * PAY private CLI only; manual case inspection or bounded outbox polling.
 * No HTTP execution, no secrets in output, and DEV SMTP is test-inbox only.
 *   php scripts/process-uc090-notifications.php --batch --limit=20
 *   php scripts/process-uc090-notifications.php --batch --limit=20 --send
 *   php scripts/process-uc090-notifications.php --case=... --event=CHOICE_REQUESTED --send
 */

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\LateDiscountNotificationBatch;
use Prisma\Sif\Service\LateDiscountNotificationWorker;
use Prisma\Sif\Service\LateDiscountPayerRuntime;
use Prisma\Sif\Service\NotificationPhpMailerTransport;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__).'/src/autoload.php';

try {
    require dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED') !== '1') {
        throw new \LogicException('UC090 notification worker is not enabled.');
    }
    $opts=[];
    foreach (array_slice($argv,1) as $argument) {
        if (!preg_match('/^--(send|batch|case|event|limit)(?:=(.*))?$/D',$argument,$match)
            || isset($opts[$match[1]])) {
            throw new \InvalidArgumentException('UC090 notification CLI arguments invalid.');
        }
        $opts[$match[1]]=$match[2]??true;
    }
    $real=isset($opts['send']);
    if (($real && $opts['send']!==true) || (isset($opts['batch']) && $opts['batch']!==true)) {
        throw new \InvalidArgumentException('UC090 CLI flag cannot have a value.');
    }
    if ($real && getenv('SIF_UC090_NOTIFICATION_REAL_SEND_ENABLED') !== '1') {
        throw new \LogicException('UC090 real-send flag is disabled.');
    }
    $batch=isset($opts['batch']);
    if ($batch) {
        if (isset($opts['case']) || isset($opts['event'])
            || !is_string($opts['limit']??null)
            || preg_match('/^[1-9][0-9]{0,2}$/D',$opts['limit'])!==1) {
            throw new \InvalidArgumentException('UC090 batch needs --limit=1..100 only.');
        }
        $limit=(int)$opts['limit'];
    } else {
        if (isset($opts['limit']) || !is_string($opts['case']??null)
            || !is_string($opts['event']??null)) {
            throw new \InvalidArgumentException('UC090 requires --case and --event.');
        }
        $limit=0;
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    if (!in_array(($config['env']??null), ['development', 'preproduction'], true)) {
        throw new \LogicException('UC090 notifications allowed in DEV SIF only.');
    }
    $db=ConnectionFactory::make($config);
    if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw new \LogicException('UC090 requires the isolated DEV SIF database.');
    }
    $transport=null;
    if ($real) {
        $transport=new NotificationPhpMailerTransport([
            'env'=>(string)getenv('SIF_ENV'),
            'host'=>(string)(getenv('SIF_SMTP_HOST')?:''),
            'username'=>(string)(getenv('SIF_SMTP_USERNAME')?:''),
            'password'=>(string)(getenv('SIF_SMTP_PASSWORD')?:''),
            'from_email'=>(string)(getenv('SIF_SMTP_FROM_EMAIL')?:''),
            'from_name'=>(string)(getenv('SIF_SMTP_FROM_NAME')?:'PrisMa'),
            'dev_test_recipient'=>(string)(getenv('SIF_DEV_SMTP_TEST_RECIPIENT')?:''),
            'security'=>(string)(getenv('SIF_SMTP_ENCRYPTION')?:'tls'),
            'port'=>(int)(getenv('SIF_SMTP_PORT')?:587),
        ]);
    }
    $worker=new LateDiscountNotificationWorker(
        $db,LateDiscountPayerRuntime::storage(),$transport);
    $result=$batch
        ? (new LateDiscountNotificationBatch($db,$worker))->run($limit,$real)
        : $worker->process($opts['case'],$opts['event'],$real);
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
} catch (\Throwable) {
    // No credentials, recipient contacts, evidence paths or raw SMTP errors.
    fwrite(STDERR,"UC090_NOTIFICATION_REVIEW_REQUIRED\n");
    exit(1);
}
