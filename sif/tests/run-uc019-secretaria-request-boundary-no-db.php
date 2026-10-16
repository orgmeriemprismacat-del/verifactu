<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\UsocValidationDecisionRepository;
use Prisma\Sif\Service\UsocValidationDecisionService;
use Prisma\Sif\Service\UsocSecretaryValidationService;
use Prisma\Sif\Service\UsocSecretaryLegacyWriter;
use Prisma\Sif\Service\UsocSecretaryNotificationService;
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;
final class Uc019RequestNoSql extends PDO {
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        throw new RuntimeException('REACHED_SQL_BOUNDARY');
    }
}
$service = new UsocSecretaryValidationService(
    new UsocValidationDecisionService(new UsocValidationDecisionRepository(new UuidGenerator())),
    new UsocSecretaryLegacyWriter(),
    new UsocSecretaryNotificationService(new NotificationOutboxRepository(new UuidGenerator()),new UsocSecretaryNotificationPlan())
);
$db = new Uc019RequestNoSql();$passed = 0;
$uuid = '123e4567-e89b-42d3-a456-426614174000';
foreach (['free-form-request-id',strtoupper($uuid),'',$uuid . 'x',str_replace('-4','-1',$uuid)] as $bad) {
    try { $service->decide($db,$db,$db,$bad,101,1,'secretaria.1',[]);throw new RuntimeException('Invalid request accepted'); }
    catch (SifException $error) { if($error->getCode()!==422)throw $error;++$passed; }
}
try { $service->decide($db,$db,$db,$uuid,101,1,'secretaria.1',[]);throw new RuntimeException('Expected first WEB read'); }
catch (RuntimeException $error) { if($error->getMessage()!=='REACHED_SQL_BOUNDARY')throw $error;++$passed; }
echo "UC019 request journal/outbox identity: {$passed} PASS / 0 FAIL (no SQL)\n";
