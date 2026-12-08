<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * One dedicated negative-payment planner for CURS, PACK and GRUP.
 * Stages email ONLY after signed, final bank non-payment evidence exists.
 */
final class RedsysDeniedPaymentNoticePlanner
{
    private NotificationOutboxRepository $outbox;
    private RedsysDeniedPaymentNoticeEvidence $evidence;

    public function __construct(
        ?NotificationOutboxRepository $outbox = null,
        ?RedsysDeniedPaymentNoticeEvidence $evidence = null
    ) {
        $this->outbox = $outbox ?? new NotificationOutboxRepository(new UuidGenerator());
        $this->evidence = $evidence ?? new RedsysDeniedPaymentNoticeEvidence();
    }

    /** @return array<string,int|bool|string> */
    public function run(\PDO $sif, string $cutoff, bool $apply = false, int $limit = 20): array
    {
        $productionGift = getenv('SIF_ENV') === 'production' && RedsysDeniedPaymentNoticePolicy::giftEnabled();
        if ((!$productionGift && !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true))
            || ($apply && !$productionGift && getenv('SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED') !== '1')
            || $sif->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !CourseLegacyNoticePolicy::validCutoff($cutoff)
            || $limit < 1 || $limit > 30) {
            throw SifException::forbidden('Denied-payment notices require approved bounded DEV scan');
        }
        $schema = $sif->query('SELECT DATABASE()');
        if (!$schema instanceof \PDOStatement || $schema->fetchColumn() !== ($productionGift ? 'factures' : (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev'))) {
            throw SifException::forbidden('Denied-payment notice source is not sif_dev');
        }
        $stats = [
            'ok' => true,
            'status' => $apply ? 'ENQUEUE' : 'INSPECT',
            'read_only' => !$apply,
            'scanned' => 0, 'eligible_messages' => 0,
            'enqueued' => 0, 'reused' => 0, 'review' => 0,
        ];

        foreach ($this->evidence->scan($sif, $cutoff, $limit) as $row) {
            ++$stats['scanned'];
            try {
                if ($productionGift && ($row['SOURCE_TYPE'] ?? null) !== 'REGAL') {
                    throw SifException::forbidden('Production denied scan requires REGAL scope');
                }
                $snapshot = RedsysDeniedPaymentNoticePolicy::verifyBankRow($row);
                $messages = self::messages($row, $snapshot);
            } catch (\Throwable) {
                ++$stats['review'];
                continue; // Bad bank/recipient identity never produces mail.
            }
            $stats['eligible_messages'] += count($messages);
            if (!$apply) continue;
            if (!$sif->beginTransaction()) {
                throw SifException::unavailable('Denied-payment notification BEGIN unavailable');
            }
            try {
                $created = 0;
                $reused = 0;
                foreach ($messages as $message) {
                    $result = $this->outbox->enqueue($sif, $message);
                    if (($result['idempotency_reused'] ?? false) === true) ++$reused;
                    else ++$created;
                }
                if (!$sif->commit()) {
                    throw SifException::unavailable('Denied-payment notification COMMIT not confirmed');
                }
                $stats['enqueued'] += $created;
                $stats['reused'] += $reused;
            } catch (\Throwable $exception) {
                if ($sif->inTransaction()) $sif->rollBack();
                // Distinguish an ambiguous COMMIT from a candidate-level
                // validation error. Never silently retry potential SMTP.
                throw $exception;
            }
        }
        if ($stats['review'] > 0) {
            $stats['ok'] = false;
            $stats['status'] = 'REVIEW_REQUIRED';
        }
        return $stats;
    }

    /** @return list<array<string,mixed>> */
    public static function messages(array $source, array $snapshot): array
    {
        $order = (string) $source['DS_ORDER'];
        $type = (string) $source['SOURCE_TYPE'];
        $idpag = (int) $source['IDPAG'];
        $messages = [];
        foreach (RedsysDeniedPaymentNoticePolicy::codesFor($type) as $code) {
            $recipient = RedsysDeniedPaymentNoticePolicy::recipient(
                $code, $snapshot, $idpag, (string) $source['SOURCE_ID']
            );
            // For CURS retain exactly the legacy JSON payload and keys;
            // any old role-scoped row is reused, never sent a second time.
            $payload = [
                'source' => 'SIGNED_REDSYS_SIF',
                'event' => 'DENIED',
                'ds_order' => $order,
                'recipient_role' => $recipient['type'],
            ];
            if ($type !== 'CURS') {
                $payload['source_type'] = $type;
            }
            $payload['source_bank_id'] = (int) $source['BANK_ID'];
            $messages[] = [
                'idempotency_key' => RedsysDeniedPaymentNoticePolicy::key($code, $order),
                'template_code' => $code,
                'template_version' => 'v1',
                'recipient_type' => $recipient['type'],
                'recipient_hash' => hash('sha256', $recipient['email']),
                'uuid_factura' => null,
                'uuid_payment' => null,
                'correlation_id' => 'REDSYS|' . $order,
                'payload' => $payload,
            ];
        }
        return $messages;
    }
}
