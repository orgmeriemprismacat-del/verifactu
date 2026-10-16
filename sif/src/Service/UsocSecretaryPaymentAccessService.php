<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

/** Reissue expiring enrollment access after current WEB + latest journal checks. */
final class UsocSecretaryPaymentAccessService
{
    public function create(\PDO $sif, \PDO $web, int $idInsc): array
    {
        if ($idInsc < 1) throw SifException::validation('Invalid USOC access identity');
        $stmt = $web->prepare('SELECT IDPAG FROM inscripcions WHERE ID = ? LIMIT 2');
        $stmt->execute([$idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $idpag = count($rows) === 1 ? filter_var($rows[0]['IDPAG'], FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]) : false;
        if ($idpag === false) throw SifException::conflict('USOC access source missing or ambiguous');
        $context = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web, $idpag);
        if ((string) ($context['inscription']['ID'] ?? '') !== (string) $idInsc) {
            throw SifException::conflict('USOC access source changed');
        }
        $model = (new UsocCheckoutModelPolicy())->resolve($context);
        $journalStmt = $sif->prepare('SELECT REQUEST_ID, STATE, ID_INSC, DESIRED_VALID_DESC, ACTOR_ID '
            . 'FROM usoc_validation_decision WHERE ID_INSC = ? ORDER BY ID DESC LIMIT 1');
        $journalStmt->execute([$idInsc]);
        $journal = $journalStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($journal) || ($journal['STATE'] ?? null) !== 'COMMITTED'
            || (string) ($journal['ID_INSC'] ?? '') !== (string) $idInsc
            || (string) ($journal['DESIRED_VALID_DESC'] ?? '') !== '1'
            || trim((string) ($journal['ACTOR_ID'] ?? '')) === '') {
            throw SifException::conflict('Latest USOC decision does not authorize enrollment access');
        }
        $email = strtolower(trim((string) ($context['inscription']['CORREU'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::conflict('USOC access recipient is invalid');
        }
        $token = self::issueToken($idInsc, $idpag, $model, hash('sha256', $email), (string) $journal['REQUEST_ID']);
        return ['url' => 'https://pay-dev.prisma.cat/pagament/' . $token,
            'id_insc' => $idInsc, 'expires_in_seconds' => 86400,
            'purpose' => 'ENROLLMENT_ACCESS_ONLY', 'payment_created' => false,
            'notification_sent' => false];
    }

    public static function issueToken(int $idInsc, int $idpag, string $model, string $recipientHash, string $requestId): string
    {
        $configured = (string) getenv('SIF_PAY_WEB_ROOT');
        $runtime = $configured === '' ? false : realpath($configured);
        $public = realpath(dirname(__DIR__, 2) . '/public');
        $helper = $runtime === false ? false : realpath($runtime . '/inc/LegacyPaymentToken.php');
        if ($runtime === false || $public === false || $runtime === $public
            || str_starts_with($runtime . DIRECTORY_SEPARATOR, $public . DIRECTORY_SEPARATOR)
            || $helper === false || !str_starts_with($helper, $runtime . DIRECTORY_SEPARATOR)) {
            throw SifException::unavailable('UC-019 private PAY handoff implementation unavailable');
        }
        require_once $helper;
        return \UsocPaymentHandoffToken::issue($idInsc, $idpag, $model, $recipientHash, $requestId);
    }
}
