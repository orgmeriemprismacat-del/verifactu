<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/RedsysExactMoney.php');
require_once PrismaWebLayout::path('PackCheckoutToken.php');
require_once PrismaWebLayout::path('GroupCheckoutToken.php');

/** PAY transport checks; all amounts and membership originate in the SIF scope. */
final class RecipientScopedCheckout
{
    public static function enabled(): bool
    {
        if (getenv('SIF_ENV') === 'production') {
            return getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') === '1'
                && getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') === '1'
                && getenv('SIF_AEAT_ENABLED') === '0'
                && getenv('SIF_FISCAL_QR_ENABLED') === '0';
        }
        return getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') === '1'
            && in_array(strtolower(trim((string) getenv('SIF_ENV'))),
                ['dev', 'development', 'test', 'testing', 'preproduction'], true);
    }

    public static function token(string $sourceType, string $token, int $idpag): array
    {
        $identity = match ($sourceType) {
            'PACK' => PackCheckoutToken::verify($token),
            'GRUP' => GroupCheckoutToken::verify($token),
            default => throw new RuntimeException('RECIPIENT_CHECKOUT_SOURCE_INVALID', 409),
        };
        if ($idpag < 1 || $identity['idpag'] !== $idpag) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_IDENTITY_INVALID', 403);
        }
        return $identity;
    }

    public static function scope(array $input, string $sourceType, int $idpag): array
    {
        if (!in_array($sourceType, ['PACK', 'GRUP'], true)
            || ($input['source_type'] ?? null) !== $sourceType
            || ($input['idpag'] ?? null) !== $idpag
            || !is_string($input['uuid_operation'] ?? null)
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $input['uuid_operation'])
            || !is_string($input['scope_sha256'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $input['scope_sha256'])
            || !is_array($input['lines'] ?? null) || !array_is_list($input['lines'])
            || count($input['lines']) < 1 || count($input['lines']) > 500) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_SCOPE_INVALID', 502);
        }
        $ids = []; $uuids = []; $lines = []; $total = 0; $pending = 0;
        foreach ($input['lines'] as $line) {
            if (!is_array($line) || !is_int($line['id_insc'] ?? null) || $line['id_insc'] < 1
                || isset($ids[$line['id_insc']]) || !is_string($line['uuid_line'] ?? null)
                || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $line['uuid_line'])
                || isset($uuids[$line['uuid_line']]) || !is_string($line['net_amount'] ?? null)
                || !is_string($line['pending_amount'] ?? null)) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_LINE_INVALID', 502);
            }
            $net = RedsysExactMoney::cents($line['net_amount']);
            $left = RedsysExactMoney::cents($line['pending_amount']);
            $recipient = $line['recipient_key'] ?? null;
            if ($net <= 0 || $left > $net
                || ($recipient !== null && (!is_string($recipient)
                    || !preg_match('/^NIF:[A-Z0-9]{9}$/D', $recipient)))) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_BALANCE_INVALID', 502);
            }
            $title = $line['title'] ?? ('Inscripció ' . $line['id_insc']);
            if (!is_string($title) || strlen($title) > 1000 || preg_match('//u', $title) !== 1) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_TITLE_INVALID', 502);
            }
            $ids[$line['id_insc']] = true;
            $uuids[$line['uuid_line']] = true;
            $total += $net; $pending += $left;
            $lines[] = [
                'id_insc' => $line['id_insc'], 'uuid_line' => $line['uuid_line'],
                'title' => $title, 'net_amount' => $line['net_amount'],
                'pending_amount' => $line['pending_amount'], 'recipient_key' => $recipient,
            ];
        }
        // A fiscal proposal is only a prefill from the SIF's HMAC-authenticated
        // enrollment scope, never an authorised invoice identity. Exact payment
        // selection, receiver binding and fiscal validation still happen later.
        $purchaseTitle = $input['purchase_title'] ?? '';
        if (!is_string($purchaseTitle) || strlen($purchaseTitle) > 1000
            || preg_match('//u', $purchaseTitle) !== 1
            || ($sourceType === 'GRUP' && $purchaseTitle !== '')) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_TITLE_INVALID', 502);
        }
        $proposals = $input['billing_proposals'] ?? [];
        if (!is_array($proposals) || !array_is_list($proposals) || count($proposals) > 500) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_FISCAL_PROPOSALS_INVALID', 502);
        }
        $billingProposals = []; $seenChoices = [];
        foreach ($proposals as $proposal) {
            if (!is_array($proposal) || !is_string($proposal['choice'] ?? null)
                || !is_string($proposal['label'] ?? null) || !is_array($proposal['billing'] ?? null)) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_FISCAL_PROPOSALS_INVALID', 502);
            }
            $choice = $proposal['choice'];
            if (($sourceType === 'GRUP' && $choice !== 'responsible')
                || ($sourceType === 'PACK' && (!preg_match('/^inscription:([1-9][0-9]*)$/D', $choice, $m)
                    || !isset($ids[(int) $m[1]])))
                || isset($seenChoices[$choice]) || strlen($proposal['label']) > 400
                || preg_match('//u', $proposal['label']) !== 1) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_FISCAL_PROPOSALS_INVALID', 502);
            }
            $seenChoices[$choice] = true;
            $fiscalFields = ['name','nif','address','cp','city','province','country','email','id_type','id_country'];
            $draft = [];
            foreach ($fiscalFields as $field) {
                $value = $proposal['billing'][$field] ?? null;
                if (!is_string($value) || strlen($value) > 500 || preg_match('//u', $value) !== 1) {
                    throw new RuntimeException('RECIPIENT_CHECKOUT_FISCAL_PROPOSALS_INVALID', 502);
                }
                $draft[$field] = $value;
            }
            $billingProposals[] = ['choice' => $choice, 'label' => $proposal['label'], 'billing' => $draft];
        }
        usort($lines, static fn(array $a, array $b): int => $a['id_insc'] <=> $b['id_insc']);
        return [
            'uuid_operation' => $input['uuid_operation'], 'source_type' => $sourceType,
            'idpag' => $idpag, 'scope_sha256' => $input['scope_sha256'],
            'total_amount' => self::money($total), 'paid_before' => self::money($total - $pending),
            'pending_before' => self::money($pending), 'lines' => $lines,
            'purchase_title' => $purchaseTitle, 'billing_proposals' => $billingProposals,
        ];
    }

    /** User chooses a subset; availability and fiscal binding remain SIF decisions. */
    public static function selection(array $scope, mixed $rawIds, mixed $rawAmount): array
    {
        if (!is_array($rawIds) || !array_is_list($rawIds) || count($rawIds) < 1
            || count($rawIds) > 500 || !is_string($rawAmount)) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_SELECTION_INVALID', 422);
        }
        $selected = [];
        foreach ($rawIds as $id) {
            if (is_int($id)) $id = (string) $id;
            if (!is_string($id) || !preg_match('/^[1-9][0-9]*$/D', $id)
                || (string) (int) $id !== $id || isset($selected[(int) $id])) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_SELECTION_INVALID', 422);
            }
            $selected[(int) $id] = true;
        }
        $amount = RedsysExactMoney::canonicalizeRequest($rawAmount);
        $remaining = RedsysExactMoney::cents($amount);
        if ($remaining <= 0) throw new RuntimeException('RECIPIENT_CHECKOUT_SELECTION_INVALID', 422);
        $matched = 0;
        foreach ($scope['lines'] as $line) {
            if (!isset($selected[$line['id_insc']])) continue;
            $apply = min($remaining, RedsysExactMoney::cents($line['pending_amount']));
            if ($apply <= 0) throw new RuntimeException('RECIPIENT_CHECKOUT_SELECTION_INVALID', 422);
            $remaining -= $apply; ++$matched;
        }
        if ($remaining !== 0 || $matched !== count($selected)) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_SELECTION_INVALID', 422);
        }
        $ids = array_keys($selected); sort($ids, SORT_NUMERIC);
        return ['inscription_ids' => $ids, 'receipt_amount' => $amount];
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
