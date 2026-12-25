<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * UC-1764: strong PACK/GRUP access identity. Never infer the payer from the
 * cardholder and never accept recipient, member list or email from the browser.
 *
 * For grouped access ID_INSC is only a deterministic database anchor for the
 * existing OTP ledger; IDPAG + SOURCE_TYPE + member fingerprint are the grant.
 */
final class GroupedPaymentAccessIdentity
{
    public static function claims(string $token): array
    {
        if (strlen($token) > 256 || !preg_match(
            '/^([pg][12])\.([1-9][0-9]*)\.([1-9][0-9]*)(?:\.([1-9][0-9]*))?\.([A-Za-z0-9_-]{43})$/D',
            $token, $m
        ) || (string)(int)$m[2] !== $m[2] || (string)(int)$m[3] !== $m[3]) {
            throw new \RuntimeException('PAYMENT_OTP_CHECKOUT_TOKEN_INVALID', 403);
        }
        $versioned = str_ends_with($m[1],'2');
        if ($versioned !== ($m[4] !== '') || ($versioned && (string)(int)$m[4] !== $m[4]))
            throw new \RuntimeException('PAYMENT_OTP_CHECKOUT_TOKEN_INVALID',403);
        $version = $versioned ? (int)$m[4] : 0;
        $source = str_starts_with($m[1],'p') ? 'PACK' : 'GRUP';
        $context = $source === 'PACK' ? 'UC015|PACK_CHECKOUT|' : 'UC014|GROUP_CHECKOUT|';
        $secret = $source === 'PACK'
            ? (string)getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET')
            : (string)getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
        if (strlen($secret) < 32) throw new \RuntimeException('PAYMENT_OTP_SECRET_MISSING', 503);
        $payload = $m[1] . '.' . $m[2] . '.' . $m[3] . ($versioned?'.'.$m[4]:'');
        $mac = rtrim(strtr(base64_encode(hash_hmac('sha256', $context . $payload, $secret, true)), '+/', '-_'), '=');
        if (!hash_equals($mac, $m[5]) || (int)$m[3] <= time()
            || (int)$m[3] > time() + 1860) {
            throw new \RuntimeException('PAYMENT_OTP_CHECKOUT_TOKEN_INVALID', 403);
        }
        return ['source' => $source, 'idpag' => (int)$m[2], 'expires_at' => (int)$m[3]] + ($versioned?['version'=>$version]:[]);
    }

    /** Existing grouped OTP scope includes every member's authoritative WEB
     * revision, even if a member is no longer active. No payer reassignment. */
    public static function revisionBoundHash(string $baseHash,array $members):string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$baseHash)||$members===[])
            throw new \RuntimeException('PAYMENT_OTP_SCOPE_AMBIGUOUS',409);
        $revisions=[];
        foreach ($members as $row) {
            $id=(int)($row['ID']??0);$revision=$row['ACADEMIC_IDENTITY_REVISION']??null;
            if ($id<1 || isset($revisions[$id]) || (!is_string($revision)&&!is_int($revision))
                || !LinkedAcademicIdentity::validRevision((string)$revision))
                throw new \RuntimeException('PAYMENT_OTP_SCOPE_AMBIGUOUS',409);
            $revisions[$id]=(string)$revision;
        }
        ksort($revisions,SORT_NUMERIC);
        return hash('sha256',$baseHash.'|academic_revision:'.json_encode($revisions,JSON_THROW_ON_ERROR));
    }

    public static function contact(PDO $sif, PDO $legacy, array $claims, bool $assertInvitation = true): array
    {
        $source = $claims['source'];
        $type = $source === 'PACK' ? 'P' : 'G';
        $idpag = $claims['idpag'];
        if (!in_array($source, ['PACK','GRUP'], true) || !is_int($idpag) || $idpag < 1) {
            throw new \RuntimeException('PAYMENT_OTP_SCOPE_INVALID', 403);
        }
        if ($source === 'GRUP') {
            (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($sif, $idpag);
        }
        if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1'
            || in_array(getenv('SIF_ENV'), ['development', 'test'], true)) {
            $block = $sif->prepare(
                'SELECT ID FROM payment_link_source_block WHERE SOURCE_TYPE=? AND SOURCE_ID=? AND IDPAG=? LIMIT 1'
            );
            $block->execute([$source, (string)$idpag, $idpag]);
            if ($block->fetchColumn() !== false) throw new \RuntimeException('PAYMENT_OTP_LINK_REVOKED', 403);
        }
        // The scope is *all* rows under the link, not a representative member.
        // Any conflicting type or absent academic activation invalidates it.
        // Same opt-in revision fence as ordinary CURS. Membership remains
        // all rows, not just the current paying participants; historical
        // financial records and the explicitly authorized payer stay intact.
        $revisionEnabled=AcademicIdentityCheckoutFence::enabled();
        $revisionColumn=$revisionEnabled?',ACADEMIC_IDENTITY_REVISION':'';
        $stmt = $legacy->prepare(
            "SELECT ID,TIPUS_INSC,`INSC CURS`,NOM,COGNOMS,DNI,CORREU,A_PAGAR,PAGAMENT".$revisionColumn."
             FROM inscripcions WHERE IDPAG=? ORDER BY ID ASC LIMIT 2001"
        );
        $stmt->execute([$idpag]);
        $all = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // A GRUP with one member is valid in existing checkout. PACK needs
        // at least two course enrollments; never relax its own scope rule.
        $minMembers = $source === 'PACK' ? 2 : 1;
        if (count($all) < $minMembers || count($all) > 2000) {
            throw new \RuntimeException('PAYMENT_OTP_SCOPE_NOT_PAYABLE', 403);
        }
        $active = []; $members = [];
        foreach ($all as $row) {
            $rowId = (int)($row['ID'] ?? 0);
            if ($rowId < 1 || (string)($row['TIPUS_INSC'] ?? '') !== $type) {
                throw new \RuntimeException('PAYMENT_OTP_SCOPE_AMBIGUOUS', 409);
            }
            $status = (string)($row['INSC CURS'] ?? '');
            if (in_array($status, ['0','1','M'], true)) {
                if ($row['A_PAGAR'] === null || $row['PAGAMENT'] === null) {
                    throw new \RuntimeException('PAYMENT_OTP_SCOPE_AMBIGUOUS', 409);
                }
                $active[] = $row;
                $members[] = [$rowId, $type, $status,
                    (string)$row['A_PAGAR'], (string)$row['PAGAMENT']];
            }
        }
        if (count($active) < $minMembers) throw new \RuntimeException('PAYMENT_OTP_SCOPE_NOT_PAYABLE', 403);
        HistoricalPaymentAccess::assertPending($active);
        $anchor = (int)$active[0]['ID'];
        $baseHash = hash('sha256', $source . '|' . $idpag . '|'
            . json_encode($members, JSON_THROW_ON_ERROR));
        if ($revisionEnabled) {
            $revisions=[];
            foreach ($all as $row) $revisions[(int)$row['ID']]=(string)($row['ACADEMIC_IDENTITY_REVISION']??'');
            $resolved=LinkedAcademicIdentity::resolveMany($sif,$legacy,$idpag,$revisions,$source);
            foreach ($all as &$row) $row['ACADEMIC_IDENTITY_REVISION']=$resolved[(int)$row['ID']]['revision'];
            unset($row);
            $baseHash=self::revisionBoundHash($baseHash,$all);
        }
        if ($source === 'PACK') {
            $first = $active[0];
            $name = trim((string)$first['NOM'] . ' ' . (string)($first['COGNOMS'] ?? ''));
            $email = strtolower(trim((string)($first['CORREU'] ?? '')));
            $document = trim((string)($first['DNI'] ?? ''));
            foreach ($active as $row) {
                if ($email !== strtolower(trim((string)($row['CORREU'] ?? '')))
                    || strtoupper($document) !== strtoupper(trim((string)($row['DNI'] ?? '')))) {
                    // One academic recipient only; mixed cases must be modelled
                    // through a separate authorised payer and billing flow.
                    throw new \RuntimeException('PAYMENT_OTP_SCOPE_AMBIGUOUS', 409);
                }
            }
            $kind = 'PACK_ALUMNE';
        } else {
            // The group contact is the responsible person, never a random participant.
            $stmt = $legacy->prepare(
                'SELECT NOM,COGNOMS,DNI,CORREU FROM respGrups WHERE IDPAG=? LIMIT 2'
            );
            $stmt->execute([$idpag]);
            $people = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($people) !== 1) throw new \RuntimeException('PAYMENT_OTP_CONTACT_AMBIGUOUS', 409);
            $name = trim((string)$people[0]['NOM'] . ' ' . (string)($people[0]['COGNOMS'] ?? ''));
            $email = strtolower(trim((string)($people[0]['CORREU'] ?? '')));
            $document = trim((string)($people[0]['DNI'] ?? ''));
            $kind = 'GRUP_RESPONSABLE';
        }

        // Explicit Secretary change is linked to the same stable anchor,
        // so a changed group cannot silently inherit the previous email.
        $stmt = $sif->prepare(
            "SELECT UUID_AUTHORIZATION,ID_INSC,PAYER_NAME,PAYER_EMAIL,EMAIL_SHA256
             FROM payment_access_contact
             WHERE SOURCE_TYPE=? AND IDPAG=? AND STATUS='ACTIVE' LIMIT 2"
        );
        $stmt->execute([$source, $idpag]);
        $overrides = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($overrides) > 1
            || ($overrides !== [] && (int)$overrides[0]['ID_INSC'] !== $anchor)) {
            throw new \RuntimeException('PAYMENT_OTP_CONTACT_AMBIGUOUS', 409);
        }
        // Explicit revocation is never an instruction to restore an old
        // academic/responsible email. If this payment had any Secretary
        // authorization, its absence now must fail closed.
        if ($overrides === []) {
            $history = $sif->prepare(
                'SELECT COUNT(*) FROM payment_access_contact WHERE SOURCE_TYPE=? AND IDPAG=?'
            );
            $history->execute([$source, $idpag]);
            if ((int)$history->fetchColumn() > 0) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_REVOKED', 403);
            }
        }
        $uuid = '';
        if ($overrides !== []) {
            $override = $overrides[0];
            $uuid = (string)$override['UUID_AUTHORIZATION'];
            $name = trim((string)$override['PAYER_NAME']);
            $email = strtolower(trim((string)$override['PAYER_EMAIL']));
            if (!hash_equals((string)$override['EMAIL_SHA256'], hash('sha256', $email))) {
                throw new \RuntimeException('PAYMENT_OTP_CONTACT_CHANGED', 409);
            }
            $kind = 'PAGADOR_AUTORITZAT';
        }
        if ($name === '' || strlen($name) > 150
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
            || $document === '' || strlen($document) > 40) {
            throw new \RuntimeException('PAYMENT_OTP_RECIPIENT_UNAVAILABLE', 409);
        }
        $version = $claims['version'] ?? 0;
        if (!is_int($version) || $version < 0) throw new \RuntimeException('GROUPED_INVITATION_SCOPE_INVALID',403);
        if ($assertInvitation) {
            $event=GroupedPaymentInvitationPolicy::current($sif,$source,$idpag);
            GroupedPaymentInvitationPolicy::assertGeneration($event,$version,
                ['uuid'=>$uuid,'id_insc'=>$anchor,'email_hash'=>hash('sha256',$email)]);
            GroupedPaymentInvitationPolicy::assertNotExpired($event);
        }
        $scopeHash = hash('sha256', $baseHash . '|' . hash('sha256', $document)
            . '|' . hash('sha256', $email) . '|' . $uuid . '|invitation:' . $version);
        return [
            'id_insc' => $anchor, 'scope_hash' => $scopeHash, 'uuid' => $uuid, 'version'=>$version,
            'kind' => $kind, 'name' => $name, 'email' => $email,
            'email_hash' => hash('sha256', $email), 'document' => $document,
        ];
    }
}
