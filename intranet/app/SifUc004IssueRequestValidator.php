<?php

/**
 * UC-004: fail-closed JSON boundary for preview/confirm.
 * IDs may be JSON integers or canonical decimal strings, never booleans,
 * floats, arrays, numeric prefixes or values outside PHP_INT_MAX.
 */
final class SifUc004IssueRequestValidator
{
    /**
     * PHP's associative json_decode converts {"0":11} into [11].
     * Preserve the original JSON array/object distinction at the HTTP edge.
     */
    public static function assertRawJsonSelectionArray(string $rawBody): void
    {
        $wire = json_decode($rawBody, false);
        if (!$wire instanceof \stdClass
            || !property_exists($wire, 'inscription_ids')
            || !is_array($wire->inscription_ids)) {
            throw new InvalidArgumentException('inscription_ids must be a JSON array', 422);
        }
        if (property_exists($wire, 'multiline') && (!$wire->multiline instanceof \stdClass
            || !is_array($wire->multiline->free_lines ?? null))) {
            throw new InvalidArgumentException('Invalid UC004 multiline JSON shape', 422);
        }
    }

    public static function normalize(array $payload): array
    {
        $action = is_string($payload['action'] ?? null)
            ? strtolower(trim($payload['action']))
            : '';
        if (!in_array($action, ['preview', 'confirm'], true)) {
            throw new InvalidArgumentException('Invalid invoice-before-payment action', 422);
        }

        $rawIds = $payload['inscription_ids'] ?? null;
        if (!is_array($rawIds) || !array_is_list($rawIds) || $rawIds === [] || count($rawIds) > 200) {
            throw new InvalidArgumentException('Invalid inscription_ids', 422);
        }

        $ids = [];
        $seen = [];
        foreach ($rawIds as $rawId) {
            $id = self::positiveId($rawId);
            if (isset($seen[$id])) {
                throw new InvalidArgumentException('Duplicate inscription id', 422);
            }
            $ids[] = $id;
            $seen[$id] = true;
        }
        sort($ids, SORT_NUMERIC);

        $entityId = self::positiveId($payload['entity_id'] ?? null);

        $observations = $payload['observations'] ?? '';
        // Use the same Unicode character count as the SIF receiver, even on
        // hosts without mbstring. An invalid UTF-8 sequence is never accepted
        // as fiscal context merely because a byte count happens to fit.
        $observationsLength = is_string($observations) && preg_match('//u', $observations) === 1
            ? (function_exists('mb_strlen')
                ? mb_strlen($observations, 'UTF-8')
                : preg_match_all('/./us', $observations))
            : false;
        if (!is_int($observationsLength) || $observationsLength > 500) {
            throw new InvalidArgumentException('Invalid observations', 422);
        }

        $province = null;
        if (array_key_exists('billing_province', $payload)) {
            $province = $payload['billing_province'];
            if (!is_string($province)) {
                throw new InvalidArgumentException('Invalid billing_province', 422);
            }
            $province = trim($province);
            // Keep the proxy's exact character-level rule aligned with
            // InvoiceBeforePaymentProvinceInput on SIF, including php -n.
            $length = function_exists('mb_strlen')
                ? mb_strlen($province, 'UTF-8')
                : preg_match_all('/./us', $province);
            if (!is_int($length) || $length < 2 || $length > 100
                || preg_match('/[^\p{Z}\p{C}]/u', $province) !== 1
                || preg_match('/\p{Cf}/u', $province) === 1
                // Reject Unicode noncharacters before preview/signing/freeze.
                || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $province) !== 1
                || preg_match('/[\x00-\x1f\x7f<>]/', $province) === 1) {
                throw new InvalidArgumentException('Invalid billing_province', 422);
            }
        }

        $recipient = [];
        foreach (['billing_country', 'billing_id_type', 'billing_id_country'] as $field) {
            if (!array_key_exists($field, $payload)) continue;
            if (!is_string($payload[$field])) {
                throw new InvalidArgumentException('Invalid ' . $field, 422);
            }
            $value = strtoupper(trim($payload[$field]));
            $valid = $field === 'billing_id_type'
                ? in_array($value, ['NIF', '02', '03', '04', '05', '06'], true)
                : preg_match('/^[A-Z]{2}$/D', $value) === 1;
            if (!$valid) throw new InvalidArgumentException('Invalid ' . $field, 422);
            $recipient[$field] = $value;
        }

        if (array_key_exists('billing_document', $payload)) {
            $document = $payload['billing_document'];
            if (!is_string($document)) {
                throw new InvalidArgumentException('Invalid UC004 billing_document', 422);
            }
            $document = trim($document);
            $length = preg_match('//u', $document) === 1
                ? preg_match_all('/./us', $document) : false;
            if (!is_int($length) || $length < 1 || $length > 20
                || preg_match('/\\S/u', $document) !== 1
                || preg_match('/\\p{Cf}/u', $document) === 1
                || preg_match('/[\\x00-\\x1F\\x7F<>]/', $document) === 1
                || preg_match('/\\A[\\x{20}-\\x{D7FF}\\x{E000}-\\x{FFFD}\\x{10000}-\\x{10FFFF}]+\\z/uD', $document) !== 1) {
                throw new InvalidArgumentException('Invalid UC004 billing_document', 422);
            }
            $type = $recipient['billing_id_type']
                ?? (($recipient['billing_country'] ?? 'ES') === 'ES' ? 'NIF' : null);
            if ($type === 'NIF' && preg_match('/^[A-Z0-9]{9}$/D', $document) !== 1) {
                throw new InvalidArgumentException('Invalid UC004 canonical NIF document', 422);
            }
            $recipient['billing_document'] = $document;
        }

        // UC004-V2 cannot confirm a fiscal receiver whose domicile country
        // was never explicitly declared. Legacy previews may still be read.
        if ($action === 'confirm' && !isset($recipient['billing_country'])) {
            throw new InvalidArgumentException('Explicit billing_country is required', 422);
        }

        $fingerprint = null;
        if ($action === 'confirm') {
            // UC-069: an explicit acceptance is required in addition to the
            // preview fingerprint. A client-side checkbox alone is not a gate.
            if (($payload['confirmed_fiscal_snapshot'] ?? null) !== true) {
                throw new InvalidArgumentException(
                    'Explicit fiscal preview acceptance is required',
                    422
                );
            }

            $fingerprint = $payload['expected_fingerprint'] ?? null;
            if (!is_string($fingerprint)
                || preg_match('/^[a-fA-F0-9]{64}$/D', $fingerprint) !== 1
            ) {
                throw new InvalidArgumentException('Invalid expected_fingerprint', 422);
            }
            $fingerprint = strtolower($fingerprint);
        }

        $normalized = [
            'action' => $action,
            'inscription_ids' => $ids,
            'entity_id' => $entityId,
            'observations' => $observations,
            'expected_fingerprint' => $fingerprint,
            // Preserve verified consent for the signed-client adapter. Never
            // derive it later from the existence of a fingerprint alone.
            'confirmed_fiscal_snapshot' => $action === 'confirm',
        ];
        if (array_key_exists('e_fact', $payload)) {
            if (!in_array($payload['e_fact'], [0, 1], true)) {
                throw new InvalidArgumentException('Invalid e_fact; expected integer 0 or 1', 422);
            }
            $normalized['e_fact'] = $payload['e_fact'];
        }
        if (array_key_exists('mail_review', $payload)) {
            if ($payload['mail_review'] !== true || !isset($payload['e_fact'])) {
                throw new InvalidArgumentException('Invalid UC004 mail review', 422);
            }
            $normalized['mail_review'] = true;
            if ($action === 'confirm') {
                $choice = $payload['delivery'] ?? null;
                if (!is_array($choice) || array_keys($choice) !== ['destination','fingerprint']
                    || !in_array($choice['destination'], ['CONTACT','GESTIO','NONE'], true)
                    || !is_string($choice['fingerprint']) || !preg_match('/^[a-f0-9]{64}$/D', $choice['fingerprint'])) {
                    throw new InvalidArgumentException('Invalid UC004 delivery choice', 422);
                }
                $normalized['delivery'] = $choice;
            } elseif (array_key_exists('delivery', $payload)) {
                throw new InvalidArgumentException('Unexpected UC004 delivery choice', 422);
            }
        } elseif (array_key_exists('delivery', $payload)) {
            throw new InvalidArgumentException('UC004 mail review required', 422);
        }
        if (array_key_exists('additional_detail', $payload)) {
            $detail = $payload['additional_detail'];
            if (($normalized['mail_review'] ?? null) !== true || !is_string($detail)
                || preg_match('//u', $detail) !== 1 || strlen($detail) > 500
                || preg_match('/[\\x00-\\x09\\x0b-\\x1f\\x7f<>]|\\p{Cf}/u', $detail) === 1) {
                throw new InvalidArgumentException('Dades addicionals de factura no vàlides', 422);
            }
            $normalized['additional_detail'] = trim($detail);
        }
        if ($province !== null) {
            $normalized['billing_province'] = $province;
        }
        if (array_key_exists('responsible_contact', $payload)) {
            if (!array_key_exists('additional_detail', $normalized)) throw new InvalidArgumentException('UC004 grouped contact required', 422);
            $normalized['responsible_contact'] = self::normalizeContact($payload['responsible_contact']);
        }
        if (array_key_exists('multiline', $payload)) {
            if (!array_key_exists('additional_detail', $normalized)) throw new InvalidArgumentException('UC004 grouped context required', 422);
            $normalized['multiline'] = self::normalizeMultiline($payload['multiline']);
        }
        return array_merge($normalized, $recipient);
    }

    /** Invoice-only communications contact; never an entity mutation. */
    public static function normalizeContact(mixed $contact): array
    {
        if (!is_array($contact) || count($contact) !== 3
            || array_diff(array_keys($contact), ['name','surname','email']) !== []) {
            throw new \InvalidArgumentException('Contacte de factura no vàlid', 422);
        }
        $result = [];
        foreach (['name','surname','email'] as $field) {
            $value = $contact[$field] ?? null;
            if (!is_string($value) || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1f\x7f<>]|\p{Cf}/u', $value) === 1
                || preg_match('/\A[\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/uD', $value) !== 1) {
                throw new \InvalidArgumentException('Contacte de factura no vàlid', 422);
            }
            $value = trim($value);
            if (strlen($value) > 150 || ($field === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL))) {
                throw new \InvalidArgumentException('Correu o nom del responsable no vàlid', 422);
            }
            $result[$field] = $value;
        }
        return $result;
    }

    public static function normalizeMultiline(mixed $raw): array
    {
        if (!is_array($raw) || array_diff(array_keys($raw),['course_discount','free_lines','course_text','course_units','presentation_version'])!==[] || !array_key_exists('course_discount',$raw)
            || !is_array($raw['free_lines']??null) || !array_is_list($raw['free_lines'])
            || count($raw['free_lines'])>29) {
            throw new InvalidArgumentException('Invalid UC004 multiline declaration', 422);
        }
        $discount=self::money(self::cents($raw['course_discount']));
        $lines=[];
        foreach ($raw['free_lines'] as $line) {
            if (!is_array($line) || count($line)!==5
                || array_diff(array_keys($line),['concept','detail','amount','discount','tax'])!==[]) {
                throw new InvalidArgumentException('Invalid UC004 free line', 422);
            }
            $concept=self::text($line['concept']??null,180,false);
            $detail=self::text($line['detail']??null,500,true);
            $amount=self::cents($line['amount']??null);
            $reduction=self::cents($line['discount']??null);
            if ($amount<=0 || $reduction >= $amount) {
                throw new InvalidArgumentException('UC004 free line must have a positive net amount', 422);
            }
            $tax=$line['tax']??null;
            self::taxRate($tax);
            $lines[]=['concept'=>$concept,'detail'=>$detail,'amount'=>self::money($amount),
                'discount'=>self::money($reduction),'tax'=>$tax];
        }
        $result=['course_discount'=>$discount,'free_lines'=>$lines];
        if(array_key_exists('course_text',$raw)){
            $text=$raw['course_text'];
            if(!is_array($text)||count($text)!==2||array_diff(array_keys($text),['concept','detail'])!==[])
                throw new InvalidArgumentException('Invalid UC004 course text', 422);
            $result['course_text']=['concept'=>self::text($text['concept']??null,180,false),
                'detail'=>self::courseDetail($text['detail']??null)];
        }
        if(array_key_exists('presentation_version',$raw)){
            if($raw['presentation_version']!==2||!isset($result['course_text'])||$discount!=='0.00')throw new InvalidArgumentException('Invalid UC004 course units', 422);
            $result['presentation_version']=2;
        }
        if(array_key_exists('course_units',$raw)){
            $u=$raw['course_units'];
            if(!isset($result['presentation_version'])||!is_array($u)||count($u)!==2||
                array_diff(array_keys($u),['quantity','unit_price'])!==[]||
                !is_int($u['quantity']??null)||$u['quantity']<1||$u['quantity']>2000)
                throw new InvalidArgumentException('Invalid UC004 course units', 422);
            $price=self::cents($u['unit_price']??null);
            if($price<1)throw new InvalidArgumentException('Invalid UC004 course units', 422);
            $result['course_units']=['quantity'=>$u['quantity'],'unit_price'=>self::money($price)];
        }
        return $result;
    }

    private static function courseDetail(mixed $value):string
    {
        if(!is_string($value)||strlen($value)>64000||preg_match('//u',$value)!==1
            ||preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u',$value)===1)
            throw new InvalidArgumentException('Invalid UC004 course text', 422);
        return trim($value);
    }

    private static function text(mixed $value,int $max,bool $detail):string
    {
        if (!is_string($value)||preg_match('//u',$value)!==1
            ||preg_match($detail?'/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u':'/[\x00-\x1f\x7f<>]|\p{Cf}/u',$value)===1
            ||preg_match('/\A[\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/uD',$value)!==1) {
            throw new InvalidArgumentException('Invalid UC004 line text', 422);
        }
        $value=trim($value);
        if ((!$detail&&$value==='')||preg_match_all('/./us',$value)>$max||($detail&&strlen($value)>500)) {
            throw new InvalidArgumentException('Invalid UC004 line length', 422);
        }
        return $value;
    }

    public static function cents(mixed $value):int
    {
        if (!is_string($value)||preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',$value,$m)!==1) {
            throw new InvalidArgumentException('UC004 amount requires exact decimal cents', 422);
        }
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function money(int $value):string
    {
        if ($value<0||$value>999999999999) throw new InvalidArgumentException('UC004 amount exceeds supported range', 422);
        return intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);
    }

    private static function taxRate(mixed $tax):int
    {
        return match($tax) {
            'EXEMPT_E1'=>0,'IVA_4'=>4,'IVA_10'=>10,'IVA_21'=>21,
            default=>throw new InvalidArgumentException('Select an explicit UC004 line tax classification', 422),
        };
    }

    private static function positiveId(mixed $value): int
    {
        if (!(is_int($value)
            || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1))) {
            throw new InvalidArgumentException('Invalid positive identifier', 422);
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('Invalid positive identifier', 422);
        }
        return $id;
    }
}

