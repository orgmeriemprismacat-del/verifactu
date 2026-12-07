<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Initial fiscal consent, before an intent exists. The private authenticated
 * bridge owns role/CSRF checks and signs its exact company/selection capability.
 * This service only writes immutable consent metadata. The existing course
 * owner still validates billing and exclusively creates payments/invoices.
 */
final class Uc130BillingConsentService
{
    public function __construct(private readonly string $grantSecret)
    {
        if (strlen($grantSecret) < 32) throw new \InvalidArgumentException('UC130 grant key must contain at least 32 bytes');
    }

    /** Pure commercial read used before signing; confirm re-reads under locks. */
    public function describeScope(\PDO $commercial, array $scope): array
    {
        return $this->transactions([$commercial], function () use ($commercial, $scope): array {
            $current = $this->currentScope($commercial, $scope);
            return ['scope'=>$current, 'scope_hash'=>Uc130CourseCheckoutContext::hash($current)];
        });
    }

    /** Explicit new consent only; a same-key replay returns the original time. */
    public function confirm(\PDO $sif, \PDO $commercial, array $signedGrant, array $billing, array $payer): array
    {
        Uc130CourseCheckoutContext::assertBillingConsentGrant($signedGrant, $this->grantSecret);
        $this->assertScopeClaims($signedGrant);
        if (!is_string($signedGrant['scope_hash'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/D', $signedGrant['scope_hash'])) {
            throw SifException::validation('UC130 signed commercial scope hash is required');
        }
        // Source and time come from the owner, never from browser fields.
        $confirmation = CourseBillingConfirmationPolicy::normalize([
            'billing'=>$billing,
            'payer'=>['name'=>$payer['name'] ?? null, 'document'=>$payer['document'] ?? null,
                'source'=>'PAY_CHECKOUT_DECLARED'],
            'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),
        ]);
        return $this->transactions([$sif, $commercial], function () use ($sif, $commercial, $signedGrant, $confirmation): array {
            $this->assertConsentTable($sif);
            $scope = $this->currentScope($commercial, $signedGrant);
            Uc130CourseCheckoutContext::assertBillingConsentGrant($signedGrant, $this->grantSecret);
            $scopeHash = Uc130CourseCheckoutContext::hash($scope);
            if (!hash_equals($scopeHash, $signedGrant['scope_hash'])) {
                throw SifException::conflict('UC130 commercial membership or prices changed before fiscal consent');
            }
            $semantic = ['scope_hash'=>$scopeHash, 'actor'=>$signedGrant['actor'],
                'terminal'=>$signedGrant['terminal'], 'billing'=>$confirmation['billing'], 'payer'=>$confirmation['payer']];
            $requestHash = Uc130CourseCheckoutContext::hash($semantic);
            $old = $this->query($sif,
                'SELECT * FROM uc130_billing_consent WHERE actor=? AND request_id=? FOR SHARE',
                [$signedGrant['actor'], $signedGrant['request_id']])->fetch(\PDO::FETCH_ASSOC);
            if (is_array($old)) {
                if (!hash_equals((string) $old['request_hash'], $requestHash)) {
                    throw SifException::conflict('UC130 fiscal consent request key has a different payload');
                }
                return $this->verifiedRow($old, $scope, $signedGrant['actor'], $signedGrant['terminal']);
            }
            $uuid = $this->uuid();
            $confirmedAt = str_replace(['T','Z'], [' ',''], $confirmation['confirmed_at']);
            $expiresAt = gmdate('Y-m-d H:i:s', strtotime($confirmation['confirmed_at']) + 1800);
            $values = [$uuid, $signedGrant['request_id'], $signedGrant['actor'], $signedGrant['terminal'],
                $scope['company_reference'], $scope['group_id'], $scope['commercial_version'],
                $this->json($scope['enrollment_ids']), $scopeHash, $this->json($scope), $requestHash,
                Uc130CourseCheckoutContext::hash($confirmation), Uc130CourseCheckoutContext::hash($confirmation['billing']),
                $this->json($confirmation), $confirmedAt, $expiresAt];
            try {
                $this->query($sif, 'INSERT INTO uc130_billing_consent
                    (consent_uuid,request_id,actor,terminal,company_reference,group_id,commercial_version,
                     enrollment_ids,scope_hash,scope_json,request_hash,confirmation_hash,fiscal_hash,
                     confirmation_json,confirmed_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $values);
            } catch (\PDOException $e) {
                // Retry after an uncertain commit resolves the durable request row;
                // a concurrent duplicate must never be turned into a new consent.
                if ($e->getCode() === '23000') throw SifException::conflict('UC130 fiscal consent request is already recorded; replay the same request');
                throw $e;
            }
            $row = $this->query($sif, 'SELECT * FROM uc130_billing_consent WHERE consent_uuid=?', [$uuid])->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) throw SifException::conflict('UC130 fiscal consent commit is uncertain');
            return $this->verifiedRow($row, $scope, $signedGrant['actor'], $signedGrant['terminal']);
        });
    }

    /** Exact signed consent selection; this never chooses or renews an old intent. */
    public function load(\PDO $sif, \PDO $commercial, array $signedGrant, ?string $consentUuid = null): array
    {
        Uc130CourseCheckoutContext::assertGrant($signedGrant, $this->grantSecret);
        $this->assertScopeClaims($signedGrant);
        $uuid = $consentUuid ?? ($signedGrant['consent_uuid'] ?? null);
        if (!is_string($uuid) || $uuid !== ($signedGrant['consent_uuid'] ?? null)) {
            throw SifException::validation('UC130 exact signed fiscal consent is required');
        }
        return $this->transactions([$sif, $commercial], function () use ($sif, $commercial, $signedGrant, $uuid): array {
            $this->assertConsentTable($sif);
            $scope = $this->currentScope($commercial, $signedGrant);
            Uc130CourseCheckoutContext::assertGrant($signedGrant, $this->grantSecret);
            $row = $this->query($sif, 'SELECT * FROM uc130_billing_consent WHERE consent_uuid=? FOR SHARE', [$uuid])->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) throw SifException::conflict('UC130 fresh fiscal consent is missing');
            $latest=$this->query($sif,'SELECT consent_uuid FROM uc130_billing_consent
                WHERE group_id=? AND commercial_version=? AND company_reference=? AND scope_hash=?
                ORDER BY consent_id DESC LIMIT 1 FOR SHARE',[$scope['group_id'],$scope['commercial_version'],
                    $scope['company_reference'],Uc130CourseCheckoutContext::hash($scope)])->fetchColumn();
            if ($latest!==$uuid) throw SifException::conflict('UC130 fiscal consent was superseded by a new explicit confirmation');
            return $this->verifiedRow($row, $scope, $signedGrant['actor'], $signedGrant['terminal']);
        });
    }

    /** Consumer uses this while its commercial/WEB source locks are still held. */
    public function readConfirmation(\PDO $sif, \PDO $commercial, array $grant, int $id, array $recipient): array
    {
        $consent = $this->load($sif, $commercial, $grant);
        if (!isset($consent['bindings'][$id])
            || !hash_equals(Uc130CourseCheckoutContext::hash($consent['recipient']),Uc130CourseCheckoutContext::hash($recipient))) {
            throw SifException::conflict('UC130 fiscal consent recipient or enrollment does not match handoff');
        }
        return $consent['confirmation'];
    }

    /**
     * Internal read adapter for the Intranet snapshot resolver. Scope comes from
     * its authenticated company/group; no grant or payment is minted by preview.
     * Only exact-subset, current-scope, unexpired consent is eligible.
     * @return array<int,array>
     */
    public function resolveBindings(\PDO $sif, \PDO $commercial, array $scope): array
    {
        $this->assertScopeClaims($scope);
        return $this->transactions([$sif, $commercial], function () use ($sif, $commercial, $scope): array {
            $this->assertConsentTable($sif);
            $current = $this->currentScope($commercial, $scope);
            $rows = $this->query($sif, 'SELECT * FROM uc130_billing_consent
                WHERE group_id=? AND commercial_version=? AND company_reference=? AND scope_hash=?
                ORDER BY consent_id DESC LIMIT 1 FOR SHARE',
                [$current['group_id'], $current['commercial_version'], $current['company_reference'],
                    Uc130CourseCheckoutContext::hash($current)])->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                if (isset($scope['actor']) && $row['actor'] !== $scope['actor']) return [];
                return $this->verifiedRow($row, $current)['bindings'];
            }
            return [];
        });
    }

    private function currentScope(\PDO $commercial, array $claims): array
    {
        $this->assertScopeClaims($claims);
        foreach (['uc130_commercial_group','uc130_membership','uc130_commercial_line','uc130_commercial_draft'] as $table) {
            $this->assertInnoDB($commercial, $table);
        }
        $group = $this->query($commercial, 'SELECT * FROM uc130_commercial_group WHERE group_id=? FOR SHARE',
            [$claims['group_id']])->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($group) || (int) $group['commercial_version'] !== $claims['commercial_version']
            || $group['company_reference'] !== $claims['company_reference']
            || !in_array($group['editor_state'], ['ACTIVE','LOCKED'], true)) {
            throw SifException::conflict('UC130 fiscal consent commercial company/version is stale or unconfirmed');
        }
        if ($this->query($commercial, "SELECT draft_id FROM uc130_commercial_draft
            WHERE group_id=? AND state='DRAFT' LIMIT 1 FOR SHARE", [$claims['group_id']])->fetchColumn() !== false) {
            throw SifException::conflict('UC130 commercial draft must be confirmed before fiscal consent');
        }
        $members = $this->query($commercial, 'SELECT membership_id,source_system,enrollment_id,started_version
            FROM uc130_membership WHERE group_id=? AND ended_at IS NULL
            ORDER BY source_system,enrollment_id FOR SHARE', [$claims['group_id']])->fetchAll(\PDO::FETCH_ASSOC);
        if (!$members || count($members)>200) throw SifException::conflict('UC130 current commercial membership is invalid');
        $rows = $this->query($commercial, 'SELECT * FROM uc130_commercial_line WHERE group_id=?
            AND commercial_version=? ORDER BY source_system,enrollment_id FOR SHARE',
            [$claims['group_id'], $claims['commercial_version']])->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==count($members)) throw SifException::conflict('UC130 current member/price confirmation is incomplete');
        $lines=[]; $active=[];
        foreach ($members as $i=>$member) {
            $row=$rows[$i]; $id=$this->positive($member['enrollment_id']);
            if ($member['source_system']!=='WEB' || $row['source_system']!=='WEB' || (int)$row['enrollment_id']!==$id
                || (int)$member['started_version']>$claims['commercial_version']) {
                throw SifException::conflict('UC130 current membership/source confirmation is inconsistent');
            }
            $idpag=(string)$this->positive($row['origin_idpag_reference']);
            $rawCents=$row['commercial_cents'];
            if ((!is_int($rawCents)&&!is_string($rawCents)) || !preg_match('/^(0|[1-9][0-9]*)$/D',(string)$rawCents)
                || (string)(int)$rawCents!==(string)$rawCents) throw SifException::conflict('UC130 confirmed cents are invalid');
            $cents=(int)$rawCents;
            if ($cents>100000000000 || !preg_match('/^WEB:inscripcions:'.preg_quote((string)$id,'/').'\|curs:[^\x00-\x1f\x7f]+$/D', $row['source_reference'])
                || !in_array($row['price_basis'], ['tariff','agreed'], true)) {
                throw SifException::conflict('UC130 confirmed enrollment source or price is invalid');
            }
            $active[]=['membership_id'=>$this->positive($member['membership_id']), 'source_system'=>'WEB',
                'enrollment_id'=>$id,'started_version'=>$this->positive($member['started_version'])];
            $line=['id_insc'=>$id,'origin_idpag_reference'=>$idpag,'commercial_cents'=>$cents,
                'course_edition'=>$row['course_edition_reference'],'source_reference'=>$row['source_reference'],
                'tariff_version'=>$row['tariff_version'],'price_basis'=>$row['price_basis']];
            if ($row['price_basis']==='agreed') {
                $line['agreement']=['reason'=>$row['agreement_reason'],'actor'=>$row['agreement_actor'],
                    'valid_from'=>$row['agreement_valid_from'],'valid_until'=>$row['agreement_valid_until']];
            }
            $lines[]=$line;
        }
        $allIds=array_column($lines,'id_insc');
        if (array_diff($claims['enrollment_ids'],$allIds)) throw SifException::conflict('UC130 selected enrollment is not an active confirmed group member');
        return ['contract'=>'UC130-BILLING-CONSENT-SCOPE-V1','group_id'=>$claims['group_id'],
            'company_reference'=>$claims['company_reference'],'commercial_version'=>$claims['commercial_version'],
            'enrollment_ids'=>$claims['enrollment_ids'],'members'=>$active,'lines'=>$lines];
    }

    private function verifiedRow(array $row, array $scope, ?string $actor=null, ?string $terminal=null): array
    {
        try {
            $storedScope=json_decode($row['scope_json'],true,64,JSON_THROW_ON_ERROR);
            $confirmation=json_decode($row['confirmation_json'],true,64,JSON_THROW_ON_ERROR);
            $ids=json_decode($row['enrollment_ids'],true,64,JSON_THROW_ON_ERROR);
        } catch (\JsonException) { throw SifException::conflict('UC130 fiscal consent metadata is corrupt'); }
        $scopeHash=Uc130CourseCheckoutContext::hash($scope);
        if (!is_array($storedScope) || !hash_equals(Uc130CourseCheckoutContext::hash($storedScope),$scopeHash)
            || $ids!==$scope['enrollment_ids'] || $row['group_id']!==$scope['group_id']
            || $row['company_reference']!==$scope['company_reference'] || (int)$row['commercial_version']!==$scope['commercial_version']
            || !hash_equals($scopeHash,(string)$row['scope_hash']) || !is_array($confirmation)
            || !hash_equals(Uc130CourseCheckoutContext::hash($confirmation),(string)$row['confirmation_hash'])
            || ($actor!==null && $row['actor']!==$actor) || ($terminal!==null && $row['terminal']!==$terminal)
            || !preg_match('/^[^\x00-\x1f\x7f]{1,120}$/uD',(string)$row['actor'])) {
            throw SifException::conflict('UC130 fiscal consent no longer matches authoritative scope or actor');
        }
        $confirmation=CourseBillingConfirmationPolicy::normalize($confirmation);
        $epoch=strtotime($confirmation['confirmed_at']);
        if ($row['confirmed_at']!==gmdate('Y-m-d H:i:s',$epoch)
            || $row['expires_at']!==gmdate('Y-m-d H:i:s',$epoch+1800) || $epoch+1800<time()
            || !hash_equals(Uc130CourseCheckoutContext::hash($confirmation['billing']),(string)$row['fiscal_hash'])) {
            throw SifException::conflict('UC130 fiscal consent expired or its fiscal hash/time changed');
        }
        $identity=hash('sha256',strtoupper((string)preg_replace('/[\s.\-]+/u','',$confirmation['billing']['nif'])));
        $recipient=['recipient_reference'=>'SIF:NIF-SHA256:'.$identity,
            'recipient_version'=>$row['fiscal_hash'],'identity_hash'=>$identity];
        $bindings=[];
        foreach ($scope['lines'] as $line) {
            if (!in_array($line['id_insc'],$scope['enrollment_ids'],true)) continue;
            $bindings[$line['id_insc']]=$recipient+['consent_uuid'=>$row['consent_uuid'],
                'confirmed_billing'=>$confirmation['billing'],'declared_payer'=>$confirmation['payer'],
                'billing_confirmed_at'=>$confirmation['confirmed_at'],'origin_idpag_reference'=>$line['origin_idpag_reference']];
        }
        return ['consent_uuid'=>$row['consent_uuid'],'recipient'=>$recipient,'bindings'=>$bindings,
            'confirmation'=>$confirmation,'confirmed_at'=>$confirmation['confirmed_at'],
            'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$epoch+1800),'scope_hash'=>$scopeHash,
            'actor'=>$row['actor'],'terminal'=>$row['terminal']];
    }

    private function assertScopeClaims(array $scope): void
    {
        if (!is_string($scope['group_id']??null)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$scope['group_id'])
            || !is_int($scope['commercial_version']??null) || $scope['commercial_version']<1
            || !is_string($scope['company_reference']??null) || trim($scope['company_reference'])===''
            || strlen($scope['company_reference'])>128 || preg_match('/[\x00-\x1f\x7f]/',$scope['company_reference'])) {
            throw SifException::validation('UC130 company/version scope is invalid');
        }
        $ids=$scope['enrollment_ids']??null;
        if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids)>200) throw SifException::validation('UC130 fiscal consent subset is invalid');
        foreach($ids as $id) if (!is_int($id)||$id<1) throw SifException::validation('UC130 fiscal consent enrollment is invalid');
        $sorted=$ids; sort($sorted,SORT_NUMERIC);
        if($sorted!==$ids || count(array_unique($ids))!==count($ids)) throw SifException::validation('UC130 fiscal consent subset must be ordered and unique');
    }

    private function assertConsentTable(\PDO $sif): void { $this->assertInnoDB($sif,'uc130_billing_consent'); }
    private function assertInnoDB(\PDO $db,string $table): void
    {
        if (!$db->inTransaction() || !preg_match('/^[a-z][a-z0-9_]*$/D',$table)) throw new \LogicException('UC130 table attestation requires a locked constant table');
        $db->query('SELECT 1 FROM `'.$table.'` LIMIT 0');
        if ($this->query($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn()!=='InnoDB') {
            throw SifException::unavailable('UC130 consent and authoritative commercial tables require InnoDB locks');
        }
    }
    private function positive(mixed $value): int
    {
        if ((!is_int($value)&&!is_string($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value)
            || (string)(int)$value!==(string)$value) throw SifException::conflict('UC130 confirmed identifier or cents is invalid');
        return (int)$value;
    }
    private function query(\PDO $db,string $sql,array $args): \PDOStatement
    { $query=$db->prepare($sql); $query->execute($args); return $query; }
    private function json(mixed $value): string { return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); }
    private function uuid(): string
    {
        $bytes=random_bytes(16); $bytes[6]=chr((ord($bytes[6])&15)|64); $bytes[8]=chr((ord($bytes[8])&63)|128);
        $h=bin2hex($bytes); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }
    private function transactions(array $connections,callable $work): mixed
    {
        $owned=[];
        try {
            foreach($connections as $db) if(!$db->inTransaction()) { $db->beginTransaction(); $owned[]=$db; }
            $result=$work();
            foreach($owned as $db) $db->commit();
            return $result;
        } catch (\Throwable $e) {
            foreach(array_reverse($owned) as $db) if($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
