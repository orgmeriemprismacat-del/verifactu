'use strict';
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const ordered = (s, ...parts) => {
  let index = -1;
  for (const part of parts) {
    const next = s.indexOf(part, index + 1);
    assert.ok(next > index, 'Missing/out of sequence: '+part);
    index = next;
  }
};
const priv = 'sif/private/checkout-release/';
test('the private release has exact hashes for touched readers and issuers', () => {
  const manifest = JSON.parse(read(priv+'release-manifest.json'));
  for (const p of ['CourseCheckoutToken.php','ajax/mostrar_pagina_pagament_automatic.php',
    'ajax/mostrar_pagina_pagament_grup_automatic.php','inc/CourseBillingConfirmation.php',
    'inc/GroupedPaymentAccessToken.php','pagina_continuar_pagament_grup.php',
    'ajax/enviarInscripcio.php','ajax/enviarInscripcioAfiliat.php','ajax/enviarInscripcioPack.php',
    'ajax/enviarInscripcioTaller.php']) {
    const record = manifest.files.find(x=>x.path===p);
    assert.ok(record, p);
    assert.equal(record.sha256, crypto.createHash('sha256').update(fs.readFileSync(path.join(root,priv+p))).digest('hex'),p);
  }
  for (const [a,b] of [['CourseCheckoutToken.php','web/app/CourseCheckoutToken.php'],
    ['inc/GroupedPaymentAccessToken.php','web/app/inc/GroupedPaymentAccessToken.php'],
    ['inc/CourseBillingConfirmation.php','web/app/inc/CourseBillingConfirmation.php'],
    ['pagina_continuar_pagament_grup.php','web/public/pagina_continuar_pagament_grup.php']]) assert.equal(read(priv+a),read(b),a);
});
test('new course links use the signed invitation under approved gates', () => {
  for (const base of ['web/public/',priv]) for (const p of ['enviarInscripcio.php','enviarInscripcioAfiliat.php']) {
    const code = read(base+'ajax/'+p);
    ordered(code, 'CourseCheckoutToken::invitationEnabled','CourseCheckoutToken::issueInvitation','openssl_cipher_iv_length');
    assert.match(code, /PrismaPayUrls::url\('\/pagament\/#'/);
  }
  const link=read('sif/src/Service/CoursePaymentContinuationLink.php');
  assert.match(link,/CoursePayerEvents::latest/);
  assert.match(link,/CourseCheckoutToken::issueInvitation/);
});
test('new PACK/GRUP access uses product scope, not the legacy key', () => {
  for (const base of ['web/public/',priv]) {
    assert.match(read(base+'ajax/enviarInscripcioPack.php'),/GroupedPaymentAccessToken::encodeNative/);
    const group = read(base+'ajax/mostrar_pagina_pagament_grup_automatic.php');
    ordered(group,'if (!$native)', 'GroupedPaymentAccessToken::decodeNative','SELECT DISTINCT TIPUS_INSC','GroupedPaymentAccessToken::decode(');
    assert.match(read(base+'pagina_continuar_pagament_grup.php'),/GroupedPaymentAccessToken::encodeNative/);
  }
  assert.match(read('sif/src/Service/RedsysDeniedPaymentRetryLink.php'),/GroupedPaymentAccessToken::encodeNative/);
});
test('native and historical admission re-resolves all members, debt, and revocation', () => {
  const c=read('sif/src/Service/HistoricalPaymentAccess.php');
  ordered(c,'verifyInvitation($legacyToken, $source)','LegacyPaymentToken::decode','SELECT ID,TIPUS_INSC','self::scope($rows','self::assertPending($rows)','assertCourseLinkUsable','CoursePayerEvents::latest');
  assert.match(c,/new PaymentAccessOtpService\([^;]+\$scope\['source'\] === 'CURS'\)/);
  const controller=read('sif/src/Http/HistoricalPaymentAccessController.php');
  ordered(controller,'$scope = $service->resolve','->verify($scope',' $fresh = $service->resolve','$service->canonical($fresh)','setcookie(PayBrowserPrivacy::cookieName');
  assert.match(read('sif/public/pay-web.php'),/HistoricalPaymentAccess::nativeShape/);
  assert.match(read(priv+'ajax/mostrar_pagina_pagament_automatic.php'),/Do not permit a manually replayed old cookie/);
});
test('OTP requests publish browser challenge only after commit, checks before SMTP and verify locks', () => {
  for (const f of ['PaymentAccessOtpService','GroupedPaymentAccessOtpService']) {
    const c=read('sif/src/Service/'+f+'.php');
    const req=c.slice(c.indexOf('public function request('),c.indexOf('public function verify('));
    ordered(req,'GET_LOCK','self::openSession()','beginTransaction','INSERT INTO payment_access_challenge','OTP_REQUESTED','->commit()','$_SESSION[self::SESSION_KEY] =','RELEASE_LOCK','SMTP_SNAPSHOT','->contact($claims)','->send(');
    const verify = c.slice(c.indexOf('public function verify('));
    ordered(verify,'GET_LOCK','self::openSession()','->commit()','session_regenerate_id(true)','verified_until','RELEASE_LOCK');
  }
});
test('PAY-only course intent validates signed internal identity before bank service', () => {
  const c=read('sif/public/api/redsys/course-intent.php');
  ordered(c,'->authenticate(', "'PAYMENT_CHANNEL'", 'requireCanonicalIdpag', 'withPayProof', 'withCheckoutProof');
  const o=read('sif/src/Service/PaymentAccessOtpService.php');
  const check=o.slice(o.indexOf('public function withCheckoutProof('));
  ordered(check,'verified_until','GET_LOCK','->contact(', 'CoursePayerEvents::current', 'return $operation()', 'RELEASE_LOCK');
  const billing=read('web/app/inc/CourseBillingConfirmation.php');
  assert.match(billing,/paymentAccessProof\(\$approved\)/);
  assert.match(billing,/\['payment_access'=>\$access\]/);
});
test('grouped invitation generations are checked before grant or bank owner and rotate under the same lock', () => {
  const policy=read('sif/src/Service/GroupedPaymentInvitationPolicy.php');
  ordered(policy,'function command(', 'self::withLock(', 'self::current(', '$expected!==$current', 'beginTransaction()', 'INSERT INTO payment_access_audit', 'UPDATE payment_access_challenge', '$sif->commit()');
  assert.match(policy,/self::version\(\$event\) !== \$version/);
  assert.match(policy,/GROUPED_INVITATION_REISSUE_REQUIRED/);
  const contact=read('sif/src/Service/GroupedPaymentAccessIdentity.php');
  ordered(contact,'GroupedPaymentInvitationPolicy::current(', 'GroupedPaymentInvitationPolicy::assertGeneration(', 'GroupedPaymentInvitationPolicy::assertNotExpired(', "'|invitation:'");
  const otp=read('sif/src/Service/GroupedPaymentAccessOtpService.php');
  const proof=otp.slice(otp.indexOf('public static function withCheckoutProof('));
  ordered(proof,'verified_until','uc130:admission:', 'GroupedPaymentInvitationPolicy::withLock(', '->contact(', 'hash_equals(', 'return $operation();');
  for (const [file,call] of [['group-intent.php','->create($sifDb'],['intents/create.php','RedsysPackPaymentIntentService($service))->create(']]) {
    ordered(read('sif/public/api/redsys/'+file),'->authenticate(', 'GroupedPaymentAccessOtpService::withCheckoutProof(',call);
  }
  ordered(read('sif/src/Http/RecipientScopedCheckoutEndpoint.php'),"unset($payload['payment_access'])", 'GroupedPaymentAccessOtpService::withCheckoutProof(', 'Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(', '->create($db');
});
test('versioned PAY tokens and billing evidence use matching private release code', () => {
  const manifest=JSON.parse(read(priv+'release-manifest.json'));
  for(const name of ['PackCheckoutToken.php','GroupCheckoutToken.php',
    'inc/GroupedPaymentAccessToken.php','inc/GroupBillingConfirmation.php','inc/PackBillingConfirmation.php','inc/RecipientScopedBillingConfirmation.php',
    'inc/TallerLegacyAmountGuard.php','inc/SifRedsysGroupIntentClient.php','inc/SifRecipientPaymentIntentClient.php']) {
    assert.equal(read(priv+name),read('web/app/'+name),name);
    assert.equal(manifest.files.find(x=>x.path===name).sha256,crypto.createHash('sha256').update(fs.readFileSync(path.join(root,priv+name))).digest('hex'),name);
  }
  const entry=read('sif/public/pay-web.php');
  ordered(entry,'// Gate the existing renderer','PayBrowserAccess::token(', 'GroupedPaymentAccessToken::decodeNative(', '->verifiedPayer($short)', 'require $file;');
  assert.match(read('sif/src/Service/HistoricalPaymentAccess.php'),/GroupedPaymentAccessToken::encodeCanonical/);
  const access=read('sif/public/api/payment-access/grouped-invitation.php');
  ordered(access,'load-runtime-secrets.php','->authenticate(', 'INTRANET_PAYMENT_LINK_REVOCATION_GRANTED', "in_array('PAYMENT_CHANNEL'", 'GroupedPaymentInvitationPolicy::command(');
  for(const name of ['PackBillingConfirmation.php','GroupBillingConfirmation.php','RecipientScopedBillingConfirmation.php'])
    assert.match(read('web/app/inc/'+name),/grouped_payment_access/);
});
test('historical key recovery requires explicit retained keys and a unique match', () => {
  const c=read('sif/src/Service/HistoricalPaymentAccess.php');
  ordered(c,'function retiredKeyFingerprints(', 'function recoveryKeys(', 'SIF_HISTORICAL_RETIRED_KEY_SHA256_ALLOWLIST','DATAF<CURRENT_TIMESTAMP','SHA2(VALOR,256)', 'function recoverLocator(', 'count($matches)!==1');
  ordered(c,'$recoveryKeys = $this->recoveryKeys($keys)', 'self::recoverLocator($recoveryKeys','return $this->resolveEnrollment($route,$idpag,$key,null)');
});
test('TALLER is postponed and is not part of the new invitation resolver', () => {
  const access=read('sif/src/Service/HistoricalPaymentAccess.php');
  assert.doesNotMatch(access,/TALLER|ti2/);
  assert.doesNotMatch(read('web/app/CourseCheckoutToken.php'),/TALLER|ti2/);
});
test('grouped policy freezes expiry and fences scope and repeated revocation before writing', () => {
  const policy=read('sif/src/Service/GroupedPaymentInvitationPolicy.php');
  const command=policy.slice(policy.indexOf('public static function command('));
  ordered(command,'SELECT ID,TIPUS_INSC', 'self::current(', '$expected!==$current', "($event['EVENT_CODE']??null)===self::REVOKED", 'self::rotationCode(', 'beginTransaction()', 'FROM_UNIXTIME(?)', 'UPDATE payment_access_challenge', 'if (!$sif->commit())', '$sif->rollBack()');
  ordered(policy,'function expiry(', 'if ($code===self::ROTATED) return null;', 'function assertNotExpired(', '$expiry<=time()');
  assert.match(policy,/self::expiry\(\$event\)/);
});
