<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

/** Reissue expiring enrollment access after current WEB + latest journal checks. */
final class UsocSecretaryPaymentAccessService
{
    public function create(\PDO $sif, \PDO $web, int $idInsc): array
    {
        if ($idInsc < 1) throw SifException::validation('Invalid USOC access identity');
        $stmt = $web->prepare('SELECT IDPAG FROM inscripcions WHERE ID = ? AND `INSC CURS` IN (\'0\', \'1\', \'M\') LIMIT 2');
        $stmt->execute([$idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $idpag = count($rows) === 1 ? filter_var($rows[0]['IDPAG'], FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]) : false;
        if ($idpag === false) throw SifException::conflict('USOC access source missing or ambiguous');
        $context = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web, $idpag);
        if ((string) ($context['inscription']['ID'] ?? '') !== (string) $idInsc) {
            throw SifException::conflict('USOC access source changed');
        }
        $sourceStmt = $web->prepare('SELECT ID, IDPAG, `ANY`, MES, CURS, A_PAGAR, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT FROM inscripcions WHERE ID = ? AND `INSC CURS` IN (\'0\', \'1\', \'M\') LIMIT 2');
        $sourceStmt->execute([$idInsc]);
        $sourceRows = $sourceStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($sourceRows) !== 1) throw SifException::conflict('USOC access source not unique');
        $source = $sourceRows[0];
        foreach (['ID', 'IDPAG', 'ANY', 'MES', 'CURS', 'A_PAGAR', 'TIPUS_DESC', 'VALID_DESC'] as $field) {
            if ((string) ($source[$field] ?? '') !== (string) ($context['inscription'][$field] ?? '')) {
                throw SifException::conflict('USOC access source changed during preparation');
            }
        }
        $desired = (int) ($source['VALID_DESC'] ?? 0);
        $offer = $desired === 2 ? (new UsocSecretaryDenialOffer())->validate($web, $source) : null;
        $model = $offer === null ? (new UsocCheckoutModelPolicy())->resolve($context) : UsocSecretaryDenialOffer::accessModel($offer);
        if ($offer === null && (($source['USOC_PAYMENT_MODEL'] ?? null) !== $model
            || ($model === 'ENTITY_FINANCING' && strtoupper(trim((string) ($source['ENTITAT'] ?? ''))) !== 'USOC'))) {
            throw SifException::conflict('USOC access model changed during preparation');
        }
        if ($offer === null && $model === 'ENTITY_FINANCING'
            && DecimalAmount::cents($source['A_PAGAR']) !== DecimalAmount::cents(
                $context['usoc_approved_terms']['student_amount'] ?? null)) {
            throw SifException::conflict('USOC access amount differs from its approved student share');
        }
        $journalStmt = $sif->prepare('SELECT REQUEST_ID, STATE, ID_INSC, DESIRED_VALID_DESC, ACTOR_ID '
            . 'FROM usoc_validation_decision WHERE ID_INSC = ? ORDER BY ID DESC LIMIT 1');
        $journalStmt->execute([$idInsc]);
        $journal = $journalStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($journal) || ($journal['STATE'] ?? null) !== 'COMMITTED'
            || (string) ($journal['ID_INSC'] ?? '') !== (string) $idInsc
            || !in_array($desired, [1, 2], true)
            || (string) ($journal['DESIRED_VALID_DESC'] ?? '') !== (string) $desired
            || ($offer !== null && $journal['REQUEST_ID'] !== $offer['request_id'])
            || trim((string) ($journal['ACTOR_ID'] ?? '')) === '') {
            throw SifException::conflict('Latest USOC decision does not authorize enrollment access');
        }
        $email = strtolower(trim((string) ($context['inscription']['CORREU'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strpbrk($email, "\r\n\0") !== false) {
            throw SifException::conflict('USOC access recipient is invalid');
        }
        $novices = $web->prepare('SELECT ID, VALIDAT FROM recent_titulat WHERE ID_INSC = ? LIMIT 2');
        $novices->execute([$idInsc]);
        $reviews = $novices->fetchAll(\PDO::FETCH_ASSOC);
        if (count($reviews) > 1 || ($reviews !== [] && !in_array($reviews[0]['VALIDAT'] ?? null, [1, 2, '1', '2'], true))) {
            throw SifException::conflict('USOC payment access waits for the other enrollment validation');
        }
        $token = self::issueToken($idInsc, $idpag, $model, hash('sha256', $email), (string) $journal['REQUEST_ID']);
        return ['url' => (match(getenv('SIF_ENV')) {
                'development'=>'https://pay-dev.prisma.cat/pagament/',
                'preproduction'=>'https://pay-pre.prisma.cat/pagament/',
                'production'=>'https://pay.prisma.cat/pagament/',
                default=>throw SifException::forbidden('Unrecognized PAY environment'),
            }) . $token,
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
