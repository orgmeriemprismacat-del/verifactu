<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Verifies an independent attestor; it never signs or executes a bank refund. */
final class RefundRegistrationEvidenceVerifier
{
    public const VERSION = 'UC028-EXTERNAL-REFUND-v1';
    public const DOMAIN = "UC028\0EXTERNAL_REFUND\0";

    public function __construct(private array $config)
    {
    }

    public function verify(array $document, string $sourceBytes): array
    {
        self::assertEnvelopeFields($document, true);
        $publicKey = $this->authorizedPublicKey($document);
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw SifException::unavailable('Refund evidence signature verification is unavailable');
        }
        $signature = is_string($document['signature']) ? base64_decode($document['signature'], true) : false;
        $payload = $document;
        unset($payload['signature']);
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || !sodium_crypto_sign_verify_detached($signature, self::signingMessage($payload), $publicKey)) {
            throw SifException::conflict('Refund evidence signature is invalid');
        }
        self::validatePayload($payload, $sourceBytes);
        $payload['evidence_id'] = self::documentId($document);
        return $payload;
    }

    /** Public-key policy only. The independent issuer can pin exactly the
     * same provider, method and environment before asking a signer to sign.
     * This method never proves an attestation or authorizes a payment. */
    public function authorizedPublicKey(array $document): string
    {
        $policy = $this->config['refund_registration'] ?? [];
        if (($policy['evidence_configuration_error'] ?? false) === true) {
            throw SifException::unavailable('Refund verification key configuration is unavailable');
        }
        $keyId = self::text($document['key_id'], 80);
        $key = $policy['evidence_keys'][$keyId] ?? null;
        $environment = self::environment((string) ($this->config['env'] ?? ''));
        if (!is_array($key) || ($document['version'] ?? null) !== self::VERSION
            || $document['environment'] !== $environment
            || ($key['environment'] ?? null) !== $environment
            || !is_string($key['public_key_hex'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/Di', $key['public_key_hex']) !== 1
            || !in_array($document['method'], (array) ($key['methods'] ?? []), true)
            || !in_array($document['provider'], (array) ($key['providers'] ?? []), true)) {
            throw SifException::conflict('Refund evidence source is not authorized for this environment and method');
        }
        $publicKey = hex2bin($key['public_key_hex']);
        if ($publicKey === false) throw SifException::conflict('Refund evidence public key is invalid');
        return $publicKey;
    }

    private static function assertEnvelopeFields(array $document, bool $signed): void
    {
        $keys = [
            'version', 'key_id', 'environment', 'external_refund_id', 'provider',
            'method', 'reference', 'bank', 'status', 'amount', 'currency', 'settled_at',
            'source_evidence_sha256', 'verified_by', 'verified_at', 'beneficiary',
            'allocations', 'notification',
        ];
        if($signed)$keys[]='signature';
        if(array_key_exists('redsys_origin',$document))$keys[]='redsys_origin';
        self::keys($document,$keys);
    }

    /** Structural and money-contract validation only, shared with the
     * external issuer. Never accepts unsigned evidence into custody. */
    public static function validatePayload(array $payload, string $sourceBytes): void
    {
        self::assertEnvelopeFields($payload, false);
        $environment=$payload['environment'];
        if($payload['version']!==self::VERSION||!is_string($environment)||self::environment($environment)!==$environment)
            throw SifException::conflict('Invalid refund attestation version or environment');
        self::text($payload['key_id'],80);
        if ($payload['status'] !== 'SETTLED' || $payload['currency'] !== 'EUR'
            || !in_array($payload['method'], ['REDSYS', 'TRANSFERENCIA', 'MANUAL'], true)) {
            throw SifException::conflict('Refund evidence does not attest a settled EUR return');
        }
        self::text($payload['external_refund_id'], 80);
        self::text($payload['provider'], 80);
        self::text($payload['reference'], 120);
        self::text($payload['bank'], 120);
        self::text($payload['verified_by'], 120);
        self::date($payload['settled_at']);
        self::date($payload['verified_at']);
        if ($payload['verified_at'] < $payload['settled_at']) {
            throw SifException::conflict('Refund evidence cannot be verified before the settled return');
        }
        self::hash($payload['source_evidence_sha256']);
        if ($sourceBytes === '' || strlen($sourceBytes) > 4 * 1024 * 1024
            || !hash_equals($payload['source_evidence_sha256'], hash('sha256', $sourceBytes))) {
            throw SifException::conflict('Refund source document does not match the signed evidence');
        }
        $total = self::cents($payload['amount']);
        if (!is_array($payload['beneficiary'])) throw SifException::validation('Refund beneficiary is required');
        $beneficiary = $payload['beneficiary'];
        self::keys($beneficiary, ['type', 'ref', 'name', 'destination_sha256']);
        $originalTpv=Fac044OriginalTpvReturn::receiptDestination($beneficiary['type']);
        if($originalTpv) self::uuid($beneficiary['ref']);
        else self::identity($beneficiary['type'], $beneficiary['ref']);
        self::text($beneficiary['name'], 180);
        self::hash($beneficiary['destination_sha256']);
        if (!is_array($payload['allocations']) || !array_is_list($payload['allocations'])
            || count($payload['allocations']) < 1 || count($payload['allocations']) > 50) {
            throw SifException::validation('Refund evidence requires one to fifty source allocations');
        }
        if(array_key_exists('redsys_origin',$payload))IndependentInvoiceRefundLedger::assertReceiptMethod($payload);
        if($originalTpv){
            try{Fac044OriginalTpvReturn::assertEvidence($payload);}
            catch(\DomainException $e){throw SifException::conflict('Direct receipt return requires an exact settled receipt');}
        }
        $sum = 0;
        $seen = [];
        $creditBindingCount = 0;
        foreach ($payload['allocations'] as $part) {
            if (!is_array($part)) throw SifException::validation('Refund allocation must be an object');
            $partKeys = ['uuid_factura', 'source_enrollment_id', 'amount', 'origin_payment_uuids',
                'owner_type', 'owner_ref', 'ownership_basis', 'ownership_evidence_ref',
                'consent_evidence_ref', 'uuid_credit'];
            if (array_key_exists('credit_ownership_bindings', $part)) $partKeys[] = 'credit_ownership_bindings';
            $entityLine=array_key_exists('uc004_entity_line',$part);
            $directFree=array_key_exists('direct_independent_receipt',$part);
            if($directFree){$partKeys[]='direct_independent_receipt';if(!$originalTpv||!Fac044OriginalTpvReturn::independentPart($part))throw SifException::validation('Invalid direct independent receipt');}
            if($entityLine)$partKeys[]='uc004_entity_line';
            $usoc=array_key_exists('usoc_entity_account',$part);
            if($usoc)$partKeys[]='usoc_entity_account';
            if(array_key_exists('uuid_application',$part))$partKeys[]='uuid_application';
            if(array_key_exists('pending_refund_reservations',$part))$partKeys[]='pending_refund_reservations';
            self::keys($part, $partKeys);
            self::uuid($part['uuid_factura']);
            if($entityLine){
                $indirect=isset($part['credit_ownership_bindings']);
                if($environment!=='development'||$part['source_enrollment_id']!==null||!is_int($part['uc004_entity_line'])||$part['uc004_entity_line']<($indirect||$directFree?1:2)
                    ||!in_array($part['owner_type'],$directFree?[Fac044OriginalTpvReturn::BENEFICIARY,Fac044OriginalTpvReturn::TRANSFER]:($indirect?['PERSON','ENTITY']:['ENTITY']),true)||(!$indirect&&$part['ownership_basis']!=='DIRECT'&&$payload['method']!=='TRANSFERENCIA')
                    ||$part['uuid_credit']!==null||!is_array($part['origin_payment_uuids'])
                    ||($indirect?(!is_array($part['credit_ownership_bindings'])||count($part['credit_ownership_bindings'])!==1):count($part['origin_payment_uuids'])!==1))
                    throw SifException::validation('UC004 entity line evidence must identify its own original receipt without enrollment');
            }elseif (!is_int($part['source_enrollment_id']) || $part['source_enrollment_id'] < 1) {
                throw SifException::validation('Refund enrollment identity must be an exact positive integer');
            }
            if($usoc&&($environment!=='development'||RefundRegistrationSourceResolver::kind($part)!=='USOC'
                ||$part['owner_type']!=='ENTITY'||$part['uuid_credit']!==null
                ||(isset($part['credit_ownership_bindings'])&&count($part['credit_ownership_bindings'])!==1)))
                throw SifException::validation('USOC entity receipt requires independent entity account evidence');
            $application=RefundRegistrationSourceResolver::applicationIdentity($part);
            $sum += self::cents($part['amount']);
            if (!is_array($part['origin_payment_uuids']) || !array_is_list($part['origin_payment_uuids'])
                || count($part['origin_payment_uuids']) < 1 || count($part['origin_payment_uuids']) > 100) {
                throw SifException::validation('Refund must identify its original money receipts');
            }
            foreach ($part['origin_payment_uuids'] as $origin) self::uuid($origin);
            if (count(array_unique($part['origin_payment_uuids'])) !== count($part['origin_payment_uuids'])) {
                throw SifException::validation('Refund origin receipt is duplicated');
            }
            if($originalTpv&&$part['owner_type']===$beneficiary['type']) self::uuid($part['owner_ref']);
            else self::identity($part['owner_type'], $part['owner_ref']);
            self::text($part['ownership_evidence_ref'], 160);
            $sameOwner = $part['owner_type'] === $beneficiary['type'] && $part['owner_ref'] === $beneficiary['ref'];
            if (!in_array($part['ownership_basis'], ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
                || ($part['ownership_basis'] === 'DIRECT' && !$sameOwner)) {
                throw SifException::conflict('Refund beneficiary has no attested right to the source funds');
            }
            if ($part['ownership_basis'] !== 'DIRECT') self::text($part['consent_evidence_ref'], 160);
            elseif ($part['consent_evidence_ref'] !== null) self::text($part['consent_evidence_ref'], 160);
            if ($part['uuid_credit'] !== null) self::uuid($part['uuid_credit']);
            $creditBindingCount += self::creditOwnershipBindings($part, $beneficiary);
            if(($entityLine||$usoc)&&isset($part['credit_ownership_bindings'])){
                IndependentInvoiceRefundLedger::assertReceiptMethod($payload);
                IndependentInvoiceRefundLedger::assertRights($part,$part['credit_ownership_bindings'][0],$beneficiary);
            }
            if ($creditBindingCount > 100) throw SifException::validation('Refund evidence has too many intermediate credit ownership bindings');
            $identity = $entityLine
                ? $part['uuid_factura'].'|E:'.$part['uc004_entity_line'].'|'.(isset($part['credit_ownership_bindings'])?$application:$part['origin_payment_uuids'][0])
                : ($usoc?$part['uuid_factura'].'|USOC:'.$part['source_enrollment_id'].'|'.$application:$part['uuid_factura'] . '|' . $part['source_enrollment_id'] . '|' . ($part['uuid_credit'] ?? 'DIRECT'));
            if (isset($seen[$identity])) throw SifException::conflict('Refund source allocation is duplicated');
            $seen[$identity] = true;
        }
        $selectors=RefundRegistrationReservationScope::selectors($payload['allocations']);
        if($selectors['cases']!==[]&&($environment!=='development'||!in_array($payload['method'],['TRANSFERENCIA','REDSYS'],true)))
            throw SifException::conflict('Signed FAC044 reserve selectors are only available in transitional DEV');
        if ($sum !== $total) throw SifException::conflict('Refund source allocations do not equal the settled amount');
        if ($payload['notification'] !== null) {
            if (!is_array($payload['notification'])) throw SifException::validation('Invalid refund notification contact');
            self::keys($payload['notification'], ['email', 'evidence_ref']);
            self::text($payload['notification']['email'], 254);
            if (filter_var($payload['notification']['email'], FILTER_VALIDATE_EMAIL) === false) {
                throw SifException::validation('Invalid verified refund notification address');
            }
            self::text($payload['notification']['evidence_ref'], 160);
        }
    }

    /** Optional signed rights over exact intermediate credits; never a fiscal-owner alias. */
    private static function creditOwnershipBindings(array $part, array $beneficiary): int
    {
        if (!array_key_exists('credit_ownership_bindings', $part)) return 0;
        $bindings = $part['credit_ownership_bindings'];
        if (!is_array($bindings) || !array_is_list($bindings) || count($bindings) < 1 || count($bindings) > 50) {
            throw SifException::validation('Intermediate credit ownership bindings must be a bounded nonempty list');
        }
        $seen = [];
        foreach ($bindings as $binding) {
            if (!is_array($binding)) throw SifException::validation('Intermediate credit ownership binding must be an object');
            self::keys($binding, ['uuid_credit', 'owner_type', 'owner_ref', 'ownership_basis',
                'ownership_evidence_ref', 'consent_evidence_ref']);
            self::uuid($binding['uuid_credit']);
            if ($binding['uuid_credit'] === $part['uuid_credit'] || isset($seen[$binding['uuid_credit']])) {
                throw SifException::conflict('Refund credit ownership identity is duplicated');
            }
            $seen[$binding['uuid_credit']] = true;
            self::identity($binding['owner_type'], $binding['owner_ref']);
            if ($binding['owner_type'] !== $part['owner_type'] || $binding['owner_ref'] !== $part['owner_ref']) {
                throw SifException::conflict('Intermediate credit ownership does not match the attested source owner');
            }
            self::text($binding['ownership_evidence_ref'], 160);
            $sameOwner = $binding['owner_type'] === $beneficiary['type'] && $binding['owner_ref'] === $beneficiary['ref'];
            if (!in_array($binding['ownership_basis'], ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
                || ($binding['ownership_basis'] === 'DIRECT' && !$sameOwner)) {
                throw SifException::conflict('Refund beneficiary has no attested right to the intermediate credit');
            }
            if ($binding['ownership_basis'] !== 'DIRECT') self::text($binding['consent_evidence_ref'], 160);
            elseif ($binding['consent_evidence_ref'] !== null) self::text($binding['consent_evidence_ref'], 160);
        }
        return count($bindings);
    }

    /** Published format for an independent source. No private key belongs in PAY. */
    public static function signingMessage(array $payload): string
    {
        return self::DOMAIN . self::canonicalJson($payload);
    }

    public static function documentId(array $document): string
    {
        return hash('sha256', self::canonicalJson($document));
    }

    public static function canonicalJson(array $data): string
    {
        $sort = static function (mixed $value) use (&$sort): mixed {
            if (!is_array($value)) return $value;
            foreach ($value as $key => $item) $value[$key] = $sort($item);
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            return $value;
        };
        return json_encode($sort($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function environment(string $value): string
    {
        return match (strtolower(trim($value))) {
            'local', 'dev', 'development' => 'development',
            'test', 'testing' => 'test',
            'pre', 'preprod', 'preproduction' => 'preproduction',
            'prod', 'production' => 'production',
            default => throw SifException::unavailable('Refund environment is not configured'),
        };
    }

    private static function keys(array $value, array $keys): void
    {
        $actual = array_keys($value);
        sort($actual); sort($keys);
        if ($actual !== $keys) throw SifException::validation('Refund evidence fields are incomplete or unsupported');
    }

    private static function text(mixed $value, int $limit): string
    {
        if (!is_string($value) || $value === '' || trim($value) !== $value
            || mb_strlen($value, 'UTF-8') > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw SifException::validation('Invalid refund evidence text');
        }
        return $value;
    }

    private static function identity(mixed $type, mixed $ref): void
    {
        if (!in_array($type, ['PERSON', 'ENTITY'], true)) throw SifException::validation('Invalid refund owner type');
        self::text($ref, 120);
    }

    private static function uuid(mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) !== 1) {
            throw SifException::validation('Invalid refund source UUID');
        }
    }

    private static function hash(mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) throw SifException::validation('Invalid refund evidence digest');
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1 || $value === '0.00') {
            throw SifException::validation('Refund evidence requires positive exact DECIMAL(12,2) money');
        }
        [$whole, $fraction] = explode('.', $value);
        return (int) $whole * 100 + (int) $fraction;
    }

    private static function date(mixed $value): void
    {
        if (!is_string($value)) throw SifException::validation('Invalid refund evidence timestamp');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('Europe/Madrid'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $value || $date->getTimestamp() > time() + 300) {
            throw SifException::validation('Invalid or future refund evidence timestamp');
        }
    }
}
