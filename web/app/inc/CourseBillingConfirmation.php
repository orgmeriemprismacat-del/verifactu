<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/FiscalRecipientIdentification.php');

/**
 * PAY-only, server-held UC-014 billing confirmation.
 * A billing confirmation is not a receipt and never authorizes a Redsys charge.
 * The immutable fiscal copy is written to the SIF intent snapshot later.
 */
final class CourseBillingConfirmation
{
    private const TTL = 1800;
    private const SESSION_KEY = 'uc014_billing_confirmation_v1';

    /**
     * A no-referrer policy makes browsers send Origin: null on ordinary HTML
     * form POST navigations. Accept that privacy case ONLY with browser Fetch
     * Metadata proving the same PAY origin and a document navigation.
     * The caller still checks the expected PAY host, cutover flags, POST method
     * and the signed checkout token before any fiscal action.
     */
    public static function isPrivacyNullOriginSameOriginNavigation(
        string $origin,
        string $fetchSite,
        string $fetchMode,
        string $fetchDest
    ): bool {
        return $origin === 'null'
            && $fetchSite === 'same-origin'
            && $fetchMode === 'navigate'
            && $fetchDest === 'document';
    }

    public static function begin(array $approved, string $checkoutToken, array $payer, array $student = []): string
    {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $canonicalPayer = self::payer($payer);
        // Identity policy may reject missing/changed UC-019 offer evidence.
        // Validate before opening a PHP session so denials never keep a lock.
        $sessionKey = self::key($approved, $checkoutToken);
        self::start();
        $csrf = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = [
            'key' => $sessionKey,
            'csrf' => $csrf,
            'payer' => $canonicalPayer,
            'student' => [
                'name' => trim((string) ($student['name'] ?? '')),
                'document' => trim((string) ($student['document'] ?? '')),
                'email' => trim((string) ($student['email'] ?? '')),
            ],
            'expires_at' => min($identity['expires_at'], time() + self::TTL),
        ];
        session_write_close();
        return $csrf;
    }

    /**
     * Phase 1 -> 2 (UC-014): review is an ephemeral, server-held draft, NOT
     * a billing confirmation, bank order, fiscal invoice or payment intent.
     * The CSRF, checkout scope and validity are authenticated before reading
     * fiscal data. An invalid correction revokes any previous review/nonce.
     * @return array{billing:array,payer:array,student:array,review_nonce:string,csrf:string}
     */
    public static function review(
        array $approved, string $checkoutToken, string $csrf, array $billing,
        bool $actionValid = true,
        ?callable $authoritativeBillingCheck = null
    ): array {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $sessionKey = self::key($approved, $checkoutToken);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($entry) || !is_string($entry['key'] ?? null)
            || !hash_equals($entry['key'], $sessionKey)
            || !is_string($entry['csrf'] ?? null)
            || !hash_equals($entry['csrf'], $csrf)
            || (int) ($entry['expires_at'] ?? 0) <= time()) {
            session_write_close();
            throw new RuntimeException('BILLING_CONFIRMATION_STALE');
        }
        // Authenticated changes must invalidate all prior frozen versions.
        unset($_SESSION[self::SESSION_KEY]['confirmed'], $_SESSION[self::SESSION_KEY]['review']);
        try {
            if (!$actionValid) throw new RuntimeException('BILLING_REVIEW_POST_MALFORMED');
            $canonical = self::normalize($billing);
            // Authenticate token/CSRF, normalize, and check SIF BEFORE
            // issuing a review nonce. Never create a Redsys intent here.
            if ($authoritativeBillingCheck !== null) {
                $authoritativeBillingCheck($canonical);
            }
        } catch (\Throwable $error) {
            session_write_close();
            throw $error;
        }
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]['review'] = [
            'billing' => $canonical,
            'review_nonce_hash' => hash('sha256', $nonce),
        ];
        session_write_close();
        return [
            'billing' => $canonical,
            'payer' => $entry['payer'],
            'student' => $entry['student'] ?? [],
            'review_nonce' => $nonce,
            'csrf' => $csrf,
        ];
    }

    /**
     * Resume editing from the authenticated review. Rotating CSRF invalidates
     * the old review and any previous billing confirmation.
     * @return array{billing:array,payer:array,student:array,csrf:string}
     */
    public static function editReviewed(
        array $approved, string $checkoutToken, string $csrf, string $reviewNonce
    ): array {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $sessionKey = self::key($approved, $checkoutToken);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        $review = is_array($entry) ? ($entry['review'] ?? null) : null;
        if (!is_array($entry) || !is_array($review)
            || !is_string($entry['key'] ?? null) || !hash_equals($entry['key'], $sessionKey)
            || !is_string($entry['csrf'] ?? null) || !hash_equals($entry['csrf'], $csrf)
            || !preg_match('/^[a-f0-9]{64}$/D', $reviewNonce)
            || !is_string($review['review_nonce_hash'] ?? null)
            || !hash_equals($review['review_nonce_hash'], hash('sha256', $reviewNonce))
            || (int) ($entry['expires_at'] ?? 0) <= time()) {
            session_write_close();
            throw new RuntimeException('BILLING_REVIEW_STALE');
        }
        $billing = $review['billing'];
        unset($_SESSION[self::SESSION_KEY]['review'], $_SESSION[self::SESSION_KEY]['confirmed']);
        $newCsrf = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]['csrf'] = $newCsrf;
        session_write_close();
        return [
            'billing' => $billing,
            'payer' => $entry['payer'],
            'student' => $entry['student'] ?? [],
            'csrf' => $newCsrf,
        ];
    }

    /**
     * Final confirmation: only /efectPagAuto/ may call this after the
     * authorised checkout/payment preflight. Never accept fiscal data again
     * from the final POST: use only the reviewed, normalized session snapshot.
     * @return array{nonce:string,billing:array}
     */
    public static function confirmReviewed(
        array $approved, string $checkoutToken, string $csrf, string $reviewNonce
    ): array {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $sessionKey = self::key($approved, $checkoutToken);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        $review = is_array($entry) ? ($entry['review'] ?? null) : null;
        if (!is_array($entry) || !is_array($review)
            || !is_string($entry['key'] ?? null) || !hash_equals($entry['key'], $sessionKey)
            || !is_string($entry['csrf'] ?? null) || !hash_equals($entry['csrf'], $csrf)
            || !preg_match('/^[a-f0-9]{64}$/D', $reviewNonce)
            || !is_string($review['review_nonce_hash'] ?? null)
            || !hash_equals($review['review_nonce_hash'], hash('sha256', $reviewNonce))
            || (int) ($entry['expires_at'] ?? 0) <= time()) {
            session_write_close();
            throw new RuntimeException('BILLING_REVIEW_STALE');
        }
        try {
            $canonical = self::normalize($review['billing']);
        } catch (\Throwable $error) {
            unset($_SESSION[self::SESSION_KEY]['review'], $_SESSION[self::SESSION_KEY]['confirmed']);
            session_write_close();
            throw $error;
        }
        // The review is single-use. A second submit cannot create a new nonce.
        unset($_SESSION[self::SESSION_KEY]['review'], $_SESSION[self::SESSION_KEY]['confirmed']);
        $nonce = bin2hex(random_bytes(32));
        // The email code establishes access, not a declared fiscal NIF.
        // The actual NIF is supplied and reviewed in this fiscal form.
        $confirmedPayer = self::payer($entry['payer']);
        if (in_array($confirmedPayer['source'], ['PAY_ACCESS_EMAIL_VERIFIED','PAY_ACCESS_FRESH_ENROLLMENT'], true)) {
            $document = $confirmedPayer['document'] !== ''
                ? $confirmedPayer['document'] // Student: verified academic payer.
                : $canonical['nif']; // Centre: declared after fiscal review.
            $confirmedPayer = self::payer([
                'name' => $confirmedPayer['name'],
                'document' => $document,
                'source' => 'PAY_CHECKOUT_DECLARED',
            ]);
        }
        $_SESSION[self::SESSION_KEY]['confirmed'] = [
            'billing' => $canonical,
            'payer' => $confirmedPayer,
            'nonce_hash' => hash('sha256', $nonce),
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        session_write_close();
        return ['nonce' => $nonce, 'billing' => $canonical];
    }

    /**
     * @param bool $actionValid Parsed form action only; false still revokes an
     * authenticated previous consent, but can never mint a replacement nonce.
     * @return array{nonce:string,billing:array<string,string>}
     */
    public static function confirm(array $approved, string $checkoutToken, string $csrf, array $billing, bool $actionValid = true): array
    {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $sessionKey = self::key($approved, $checkoutToken);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($entry) || !is_string($entry['key'] ?? null)
            || !hash_equals($entry['key'], $sessionKey)
            || !is_string($entry['csrf'] ?? null)
            || !hash_equals($entry['csrf'], $csrf)
            || (int) ($entry['expires_at'] ?? 0) <= time()) {
            session_write_close();
            throw new RuntimeException('BILLING_CONFIRMATION_STALE');
        }
        // Authenticated correction replaces the previous consent attempt.
        // If fiscal validation now fails (422), the old nonce must not remain
        // payable with an obsolete recipient. Never revoke on forged CSRF.
        unset($_SESSION[self::SESSION_KEY]['confirmed']);
        // Validate fiscal fields only after the session CSRF, scope and expiry.
        // Otherwise malformed fiscal input could expose an editable 422 to a
        // request whose CSRF token has never been authorized.
        try {
            if (!$actionValid) {
                throw new RuntimeException('BILLING_CONFIRMATION_POST_MALFORMED');
            }
            $canonical = self::normalize($billing);
        } catch (\Throwable $error) {
            session_write_close();
            throw $error;
        }
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]['confirmed'] = [
            'billing' => $canonical,
            'payer' => $entry['payer'],
            'nonce_hash' => hash('sha256', $nonce),
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        session_write_close();
        return ['nonce' => $nonce, 'billing' => $canonical];
    }

    /** @return array{billing:array<string,string>,payer:array<string,string>,confirmed_at:string} */
    public static function requireConfirmed(array $approved, string $checkoutToken, string $nonce): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $nonce)) {
            throw new RuntimeException('BILLING_CONFIRMATION_REQUIRED');
        }
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $sessionKey = self::key($approved, $checkoutToken);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
        $valid = is_array($entry) && is_array($confirmed)
            && is_string($entry['key'] ?? null)
            && hash_equals($entry['key'], $sessionKey)
            && (int) ($entry['expires_at'] ?? 0) > time()
            && is_string($confirmed['nonce_hash'] ?? null)
            && hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce));
        session_write_close();
        if (!$valid) {
            throw new RuntimeException('BILLING_CONFIRMATION_REQUIRED');
        }
        $proof=self::academicProof($approved);
        $access=self::paymentAccessProof($approved);
        return ($proof===null?[]:['academic_identity'=>$proof])+($access===null?[]:['payment_access'=>$access])+[
            'billing' => self::normalize($confirmed['billing']),
            'payer' => self::payer($confirmed['payer']),
            'confirmed_at' => (string) $confirmed['confirmed_at'],
        ];
    }

    /** @return array<string,string> */
    public static function normalize(array $input): array
    {
        // Els POST publics exigeixen reentrada; els callers interns no tenen formulari.
        if (array_key_exists('email_confirmation', $input)) {
            $email = $input['email'] ?? null;
            $confirmation = $input['email_confirmation'];
            if (!is_string($email) || !is_string($confirmation)
                || trim($confirmation) === '' || !hash_equals(trim($email), trim($confirmation))) {
                throw new RuntimeException('BILLING_EMAIL_CONFIRMATION_MISMATCH');
            }
        }
        $input = FiscalRecipientIdentification::normalize($input);
        $rules = [
            'name' => [2, 120], 'nif' => [1, 80], 'address' => [3, 180],
            'cp' => [2, 20], 'city' => [2, 100], 'province' => [0, 100],
            'country' => [2, 2], 'email' => [3, 190],
        ];
        $result = [];
        foreach ($rules as $field => [$min, $max]) {
            if (!is_string($input[$field] ?? null)) {
                throw new RuntimeException('BILLING_FIELD_INVALID_' . $field);
            }
            $value = trim($input[$field]);
            // Limits on the fiscal form and AEAT XML are Unicode characters,
            // not UTF-8 bytes. preg_match_all works in PHP without mbstring.
            $characters = preg_match_all('/./us', $value);
            if (!is_int($characters) || $characters < $min || $characters > $max
                || preg_match('//u', $value) !== 1
                // Unicode separators and control/format/private-use/unassigned-only
                // text cannot identify a fiscal field; parity with UC-069 operator.
                // Keep legitimate accented text; never infer postal values.
                || ($value !== '' && preg_match('/[^\p{Z}\p{C}]/u', $value) !== 1)
                // UC-069 operator parity: embedded bidi/zero-width Unicode is
                // unsafe even when the rest of the fiscal text is visible.
                || preg_match('/\p{Cf}/u', $value) === 1
                // Match the immutable UC087 XML 1.0 text boundary before a
                // signed PAY -> SIF intent is ever created. A visible name
                // containing U+FFFE is not a renderable fiscal recipient.
                || ($value !== '' && preg_match(
                    '/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD',
                    $value
                ) !== 1)
                || preg_match('/[\x00-\x1F\x7F<>]/', $value)) {
                throw new RuntimeException('BILLING_FIELD_INVALID_' . $field);
            }
            $result[$field] = $value;
        }
        foreach (['id_type', 'id_country'] as $field) {
            if (array_key_exists($field, $input)) $result[$field] = $input[$field];
        }
        $result['country'] = strtoupper($result['country']);
        // UC-128: no infereix província a partir de CP o població.
        if ($result['country'] === 'ES' && preg_match('/[^\p{Z}\p{C}]/u', $result['province']) !== 1) {
            throw new RuntimeException('BILLING_FIELD_INVALID_province');
        }
        if (!preg_match('/^[A-Z]{2}$/D', $result['country'])
            || filter_var($result['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('BILLING_DOCUMENT_OR_EMAIL_INVALID');
        }
        return $result;
    }

    /** Safe UI text only for correctable billing-input validation failures. */
    public static function validationMessage(\Throwable $error): ?string
    {
        if (!$error instanceof \RuntimeException) {
            return null;
        }
        if ($error->getMessage() === 'BILLING_EMAIL_CONFIRMATION_MISMATCH') {
            return 'Els dos correus de facturació han de coincidir. Escriu el de confirmació de nou abans de continuar.';
        }
        if ($error->getMessage() === 'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED') {
            return 'Aquest curs ja té una factura anterior amb dades fiscals diferents. '
                . 'Per continuar amb una altra fracció, cal mantenir el destinatari fiscal '
                . 'de la matrícula o sol·licitar una revisió a Secretaria. '
                . 'Si només canvia qui paga amb targeta, no cal canviar el destinatari de la factura. '
                . 'No s\'ha iniciat cap nou cobrament.';
        }
        if ($error->getMessage() === 'COURSE_BILLING_CHECK_UNAVAILABLE') {
            return 'No podem verificar les dades fiscals amb les factures anteriors. '
                . 'Per seguretat, no es pot continuar cap a Redsys. '
                . 'Contacta amb suport.informatic@prisma.cat. No s\'ha iniciat cap cobrament.';
        }
        if ($error->getMessage() === 'BILLING_IDENTIFICATION_REVIEW_REQUIRED') {
            return 'La facturació amb aquest tipus d’identificador fiscal encara no està habilitada. '
                . 'Pots corregir les dades si el receptor fiscal és diferent de l’alumne. '
                . 'No s’ha iniciat cap cobrament.';
        }
        if ($error->getMessage() === 'BILLING_IDENTIFICATION_INVALID') {
            return 'Revisa el número, el tipus i el país emissor del document fiscal.';
        }
        $labels = [
            'name' => 'el nom o la raó social', 'nif' => 'el NIF o document fiscal',
            'address' => "l'adreça fiscal", 'cp' => 'el codi postal',
            'city' => 'la població', 'province' => 'la província o regió (obligatòria si el país és ES)',
            'country' => 'el país', 'email' => 'el correu de facturació',
        ];
        foreach ($labels as $field => $label) {
            if ($error->getMessage() === 'BILLING_FIELD_INVALID_' . $field) {
                return 'Revisa ' . $label . ' i torna a confirmar les dades de facturació.';
            }
        }
        if ($error->getMessage() === 'BILLING_DOCUMENT_OR_EMAIL_INVALID') {
            return 'Revisa el document fiscal, el país i el correu de facturació abans de confirmar.';
        }
        return null;
    }

    public static function normalizePayer(array $data): array
    {
        return self::payer($data);
    }

    private static function payer(array $data): array
    {
        // Never turn array-valued POST inputs into the literal word "Array".
        if (!is_string($data['name'] ?? null) || !is_string($data['document'] ?? null)) {
            throw new RuntimeException('PAYMENT_PAYER_DATA_INVALID');
        }
        $name = trim($data['name']);
        $document = strtoupper(trim($data['document']));
        $source = (string) ($data['source'] ?? 'PAY_CHECKOUT_DECLARED');
        $verifiedEmailDraft = in_array($source, ['PAY_ACCESS_EMAIL_VERIFIED','PAY_ACCESS_FRESH_ENROLLMENT'], true);
        if (!$verifiedEmailDraft && $source !== 'PAY_CHECKOUT_DECLARED') {
            throw new RuntimeException('PAYMENT_PAYER_DATA_INVALID');
        }
        // Use a non-slash PCRE delimiter; the previous escaped slash could
        // be interpreted as a premature delimiter (PREG_INTERNAL_ERROR).
        $documentPattern = $verifiedEmailDraft
            ? '~^[A-Z0-9./ -]{0,30}$~D'
            : '~^[A-Z0-9./ -]{3,30}$~D';
        $payerCharacters = preg_match_all('/./us', $name);
        if (!is_int($payerCharacters) || $payerCharacters < 2 || $payerCharacters > 150
            || preg_match('/[^\p{Z}\p{C}]/u', $name) !== 1
            // Embedded bidi/zero-width controls and XML noncharacters are
            // unsafe even if other visible letters are present.
            || preg_match('/\p{Cf}/u', $name) === 1
            || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $name) !== 1
            || preg_match('/[\x00-\x1F\x7F<>]/', $name)
            // A declared payer can use the same short/slash-containing
            // document accepted at academic enrollment. Preserve legacy
            // punctuation; this is not an AEAT recipient classification.
            || !preg_match($documentPattern, $document)) {
            throw new RuntimeException('PAYMENT_PAYER_DATA_INVALID');
        }
        return ['name' => $name, 'document' => $document, 'source' => $source];
    }

    /** Only the PAY front controller's verified identity, never POST. */
    private static function academicProof(array $approved): ?array
    {
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED')!=='1') return null;
        $proof=$GLOBALS['prisma_payment_verified_payer']['academic_identity']??null;
        if (!is_array($proof) || count($proof)!==3
            || ($proof['enrollment_id']??null)!==(int)$approved['enrollment_id']
            || ($proof['idpag']??null)!==(int)$approved['idpag']
            || !is_string($proof['revision']??null) || preg_match('/^(?:[1-9][0-9]{0,19}|l1:[a-f0-9]{64})$/D',$proof['revision'])!==1) {
            throw new RuntimeException('BILLING_CONFIRMATION_IDENTITY_MISMATCH');
        }
        return $proof;
    }

    private static function paymentAccessProof(array $approved): ?array
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1') return null;
        $proof = $GLOBALS['prisma_payment_verified_payer']['payment_access'] ?? null;
        if (!is_array($proof) || count($proof) !== 6
            || ($proof['enrollment_id'] ?? null) !== (int)$approved['enrollment_id']
            || ($proof['idpag'] ?? null) !== (int)$approved['idpag']
            || !is_string($proof['authorization_uuid'] ?? null)
            || !array_key_exists('invitation_seq', $proof)
            || !is_string($proof['recipient_sha256'] ?? null)
            || !is_int($proof['verified_until'] ?? null) || $proof['verified_until'] <= time()) {
            throw new RuntimeException('BILLING_CONFIRMATION_IDENTITY_MISMATCH');
        }
        return $proof;
    }

    private static function key(array $approved, string $token): string
    {
        $parts = [
            $token, (string) $approved['idpag'], (string) $approved['enrollment_id'],
            (string) $approved['payment_amount'],
        ];
        // UC-019: billing confirmation for a denied offer must also bind
        // the immutable REQUEST_ID, target and total that the student
        // explicitly accepted. Do not change normal course session keys.
        if (($approved['uc019_denied_offer'] ?? null) !== null
            || ((int) ($approved['discount_status'] ?? -1) === 2
                && in_array((int) ($approved['discount_type'] ?? -1), [0, 1], true))) {
            require_once PrismaWebLayout::path('inc/Uc019DeniedOfferConsentPolicy.php');
            $identity = Uc019DeniedOfferConsentPolicy::identity($approved);
            if ($identity === null) {
                throw new RuntimeException('UC019_DENIAL_BILLING_PROOF_MISSING');
            }
            $parts[] = $identity;
        }
        $proof=self::academicProof($approved);
        if ($proof!==null) $parts[]='academic-revision:'.$proof['revision'];
        $access=self::paymentAccessProof($approved);
        if ($access!==null) {
            $parts[]='payer:' . $access['authorization_uuid'] . ':' . ($access['invitation_seq'] ?? '-') . ':' . $access['recipient_sha256'];
        }
        return hash('sha256', implode('|', $parts));
    }

    private static function assertIdentity(array $approved, array $token): void
    {
        if ((int) ($approved['idpag'] ?? 0) !== $token['idpag']
            || (int) ($approved['enrollment_id'] ?? 0) !== $token['enrollment_id']
            || !preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D', (string) ($approved['payment_amount'] ?? ''))) {
            throw new RuntimeException('BILLING_CONFIRMATION_IDENTITY_MISMATCH');
        }
    }

    private static function start(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('BILLING_SESSION_ALREADY_ACTIVE');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new RuntimeException('BILLING_SESSION_UNAVAILABLE');
        }
    }
}
