#!/usr/bin/env python3
"""Render exact PAY PHP templates with real tokens/sessions/confirmation code.

DB adapters, authoritative readers, the course authorization wrapper and the URL
resolver are doubles. Templates, tokens, sessions and confirmators use real code.
No network, HTTP server, Redsys, business DB or deployment configuration is used.
A temporary session store and synthetic process-only flags/secrets are removed
after the test. This fixture does not prove real DB authorization or host routing.
"""
from html.parser import HTMLParser
from pathlib import Path
import json
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]


class Inputs(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.values = {}
        self.select_name = None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'input' and 'name' in attrs:
            self.values[attrs['name']] = attrs.get('value', '')
        elif tag == 'select' and 'name' in attrs:
            self.select_name = attrs['name']
            self.values[self.select_name] = ''
        elif tag == 'option' and self.select_name and 'selected' in attrs:
            self.values[self.select_name] = attrs.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'select':
            self.select_name = None


def run():
    assertions = 0

    def check(condition, label):
        nonlocal assertions
        if not condition:
            raise AssertionError(label)
        assertions += 1

    with tempfile.TemporaryDirectory(prefix='uc128-form-') as temp:
        fixture = Path(temp)
        (fixture / 'inc').mkdir()
        (fixture / 'sessions').mkdir()
        for name in ['Course', 'Group', 'Pack', 'Gift']:
            shutil.copyfile(ROOT / f'{name}CheckoutToken.php', fixture / f'{name}CheckoutToken.php')
            shutil.copyfile(ROOT / f'inc/{name}BillingConfirmation.php', fixture / f'inc/{name}BillingConfirmation.php')
        shutil.copyfile(ROOT / 'inc/PackBillingScope.php', fixture / 'inc/PackBillingScope.php')
        shutil.copyfile(ROOT / 'inc/FiscalRecipientIdentification.php', fixture / 'inc/FiscalRecipientIdentification.php')
        shutil.copyfile(ROOT / 'inc/Uc019DeniedOfferConsentPolicy.php', fixture / 'inc/Uc019DeniedOfferConsentPolicy.php')
        # Use the actual current-main entry guards even when the recipient
        # checkout is explicitly OFF for these traditional-page fixtures.
        for name in ['RecipientScopedCheckout', 'RedsysExactMoney',
                     'GroupBillingHandoffPolicy', 'Uc087StudentDocument']:
            shutil.copyfile(ROOT / f'inc/{name}.php', fixture / f'inc/{name}.php')
        shutil.copytree(ROOT / 'inc/uc087', fixture / 'inc/uc087')
        variants = {'automatic': ('Course', 'billing_confirmation_nonce'),
                    'grup': ('Group', 'group_billing_nonce'),
                    'pack': ('Pack', 'pack_billing_nonce'),
                    'regal': ('Gift', 'gift_billing_nonce')}
        for variant in variants:
            name = f'pagina_confirmar_facturacio_{variant}.php'
            shutil.copyfile(ROOT / name, fixture / name)
        doubles = {
            'inc/PrismaPayUrls.php': "class PrismaPayUrls { static function base(){return 'https://pay.example.invalid';} static function webBase(){return 'https://web.example.invalid';} static function url($p){return self::base().$p;} }",
            'CourseCheckoutPostGuard.php': "class CourseCheckoutPostGuard { static function authorize($m,$p,$reader){return $GLOBALS['course'];} }",
            'inc/JasomNovicePaymentGate.php': '',
            'inc/GroupBillingScopeReader.php': "class GroupBillingScopeReader { static function read($db,$id,$a){return $GLOBALS['group'];} }",
            'inc/PackPaymentGate.php': "class PackPaymentGate { static function assertCanPrepare($db,$p){return $GLOBALS['pack'];} }",
            'inc/GiftBillingScopeReader.php': "class GiftBillingScopeReader { static function read($db,$id){return $GLOBALS['gift'];} }",
            'ConnexioBBDD_PreparedStatment.php': '''
class ConnexioBBDDSTMT {
 public $connexio;
 function connectarBD(){$this->connexio=$this;}
 function desconectarBD(){}
 function prepare($sql){return new FixtureStatement;}
}
class FixtureStatement {
 private array $outputs=[];
 function bind_param($types,&...$args){}
 function execute(){}
 function bind_result(&...$args){$this->outputs=&$args;}
 function fetch(){
  $b=$GLOBALS['billing'];
  $v=['Persona','Acadèmica','12345678Z',$b['address'],$b['cp'],$b['city'],$b['email'],null,null];
  foreach($v as $i=>$value){$this->outputs[$i]=$value;}
  return true;
 }
 function close(){}
}''',
        }
        for path, code in doubles.items():
            (fixture / path).write_text('<?php\n' + code)
        driver = r'''<?php
error_reporting(E_ALL);
ini_set('display_errors','0');
ini_set('session.save_path',__DIR__.'/sessions');
ob_start();
register_shutdown_function(static function(){
 $html=ob_get_clean();
 echo json_encode(['status'=>http_response_code() ?: 200,'html'=>$html,'session'=>session_id()],JSON_THROW_ON_ERROR);
});
$request=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$variant=$request['variant'];
$billing=['name'=>'Empresa fiscal','nif'=>'B12345678','address'=>"Carrer d'Exemple 10",'cp'=>'08001','city'=>'Barcelona','province'=>'','country'=>'ES','email'=>'fiscal@example.invalid'];
$course=['idpag'=>41,'enrollment_id'=>11,'payment_amount'=>'90.00','course_title'=>'Curs sintètic'];

if($variant==='automatic' && ($request['denied'] ?? false)) {
 $course['discount_status']=2;
 $course['discount_type']=1;
 $course['total_amount']='120.00';
 $course['uc019_denied_offer']=[
   'source'=>'WEB_DENIAL_PREVIEW_ONLY','target_type'=>1,
   'request_id'=>(string)($request['offer_request_id'] ?? 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'),
   'amount'=>'120.00',
 ];
}
if($variant==='automatic' && ($request['denied_no_evidence'] ?? false)) {
 $course['discount_status']=2;
 $course['discount_type']=1;
}

$group=['amount'=>'90.00','billing'=>$billing,'group_scope'=>['idpag'=>41,'amount'=>'90.00','inscription_ids'=>[11,12]]];
$pack=['idpag'=>41,'pack_id'=>7,'payment_amount'=>'90.00','snapshot'=>['pack'=>['ID_PACK'=>7],'billing'=>$billing,'items'=>[['inscription'=>['ID'=>11,'IDPAG'=>41]],['inscription'=>['ID'=>12,'IDPAG'=>41]]]]];
$gift=['amount'=>'90.00','title'=>'Regal sintètic','billing'=>$billing,'gift_scope'=>['gift_id'=>9,'amount'=>'90.00','code_sha256'=>hash('sha256','SYNTHETIC')]];
foreach(['UC014_COURSE_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET','UC014_GROUP_CHECKOUT_HMAC_SECRET','SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'] as $key){putenv($key.'=synthetic-test-key-local-only-32-characters-plus');}
foreach(['SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'] as $key){putenv($key.'=1');}
// Never inherit this separate flow from the machine running the fixture.
putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=0');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=0');
putenv('SIF_ENV=development');
$_SERVER=['REQUEST_METHOD'=>'POST','HTTP_HOST'=>'pay.example.invalid','HTTP_ORIGIN'=>'https://pay.example.invalid','HTTP_SEC_FETCH_SITE'=>'same-origin'];
if(($request['session'] ?? '')!==''){session_id($request['session']);}
foreach(['Course','Group','Pack','Gift'] as $name){require_once __DIR__.'/'.$name.'CheckoutToken.php';}
if(isset($request['post'])){$_POST=$request['post'];}
else {
 $_POST=['idPag'=>'41','dni'=>'12345678Z','nif'=>'12345678Z','nom-titular'=>'Persona pagadora','importPagare'=>'90.00'];
 if($variant==='automatic'){$_POST['checkout_token']=CourseCheckoutToken::issue(41,11);}
 elseif($variant==='grup'){$_POST['group_checkout_token']=GroupCheckoutToken::issue(41);}
 elseif($variant==='pack'){$_POST['pack_checkout_token']=PackCheckoutToken::issue(41);}
 else {$_POST['giftToken']=GiftCheckoutToken::issue(9);}
}
if (($request['operation'] ?? '') === 'probe_nonce') {
 require_once __DIR__.'/inc/CourseBillingConfirmation.php';
 require_once __DIR__.'/inc/PackBillingScope.php';
 foreach(['Group','Pack'] as $name){require_once __DIR__.'/inc/'.$name.'BillingConfirmation.php';}
 try {
  $nonce = $request['nonce'];
  if ($variant === 'automatic') {
   $confirmed = CourseBillingConfirmation::requireConfirmed($course, $_POST['checkout_token'], $nonce);
  } elseif ($variant === 'grup') {
   $confirmed = GroupBillingConfirmation::requireConfirmed($group, $_POST['group_checkout_token'], $nonce);
  } elseif ($variant === 'pack') {
   $confirmed = PackBillingConfirmation::requireConfirmed(PackBillingScope::fromApproved($pack), $_POST['pack_checkout_token'], $nonce);
  } else {
   throw new RuntimeException('FIXTURE_UNSUPPORTED_VARIANT');
  }
  echo json_encode(['accepted'=>true, 'billing'=>$confirmed['billing']], JSON_THROW_ON_ERROR);
 } catch (Throwable $error) {
  echo json_encode(['accepted'=>false, 'error'=>$error->getMessage()], JSON_THROW_ON_ERROR);
 }
 return;
}
require __DIR__.'/pagina_confirmar_facturacio_'.$variant.'.php';
'''
        (fixture / 'driver.php').write_text(driver)

        def render(variant, post=None, session='', denied=False,
                   offer_request_id=None, denied_no_evidence=False,
                   operation=None, nonce=None):
            request = dict(variant=variant, session=session, denied=denied,
                           denied_no_evidence=denied_no_evidence)
            if offer_request_id is not None:
                request['offer_request_id'] = offer_request_id
            if post is not None:
                request['post'] = post
            if operation is not None:
                request['operation'] = operation
                request['nonce'] = nonce
            result = subprocess.run(['php', str(fixture / 'driver.php')],
                                    input=json.dumps(request), text=True, capture_output=True)
            if result.returncode != 0:
                raise AssertionError(f'{variant}: PHP failed: {result.stderr}')
            data = json.loads(result.stdout)
            if 'PHP Warning' in result.stderr or 'PHP Fatal' in result.stderr:
                raise AssertionError(result.stderr)
            return data, Inputs(data['html']).values

        def probe_nonce(variant, post, session, nonce, denied=False):
            data, _ = render(variant, post, session, denied=denied,
                             operation='probe_nonce', nonce=nonce)
            result = json.loads(data['html'])
            if result['accepted'] is False:
                expected = {
                    'automatic': 'BILLING_CONFIRMATION_REQUIRED',
                    'grup': 'GROUP_BILLING_CONFIRMATION_REQUIRED',
                    'pack': 'PACK_BILLING_CONFIRMATION_REQUIRED',
                }[variant]
                if result.get('error') != expected:
                    raise AssertionError(f'{variant}: unexpected nonce-probe error {result}')
            return result

        def fiscal_post(fields):
            return dict(fields, billing_name='Empresa fiscal A',
                        billing_nif='B12345678', billing_address="Carrer d'Exemple 10",
                        billing_cp='08001', billing_city='Barcelona',
                        billing_province='Barcelona', billing_country='ES',
                        billing_email='fiscal@example.invalid')

        for variant, (_, nonce_field) in variants.items():
            initial, post = render(variant)
            check(initial['status'] == 200 and bool(post.get('billing_csrf')), f'{variant}: initial form')
            check(not post.get(nonce_field), f'{variant}: initial form cannot pay')
            # Initial handoff is distinct from a correction: omit BOTH action
            # and challenge so the current controllers actually call begin().
            flag = 'confirmar_facturacio' if variant == 'automatic' else (
                'confirmar_facturacio_' + variant)
            payer_document_key = 'nif' if variant == 'grup' else 'dni'
            for non_visible in ['\u00a0\u00a0', '\u200b\u200b',
                                '\ue000\ue000', '\u0378\u0378']:
                begin_post = dict(post, **{'nom-titular': non_visible,
                                          payer_document_key: '12345678Z'})
                begin_post.pop(flag, None)
                begin_post.pop('billing_csrf', None)
                denied_payer, denied_form = render(variant, begin_post, initial['session'])
                check(denied_payer['status'] == 409 and not denied_form.get(nonce_field),
                      f'{variant}: invisible-only declared payer cannot begin consent')

            # The PACK validator was integrated by #1194. Exercise the real
            # same-owner implementation instead of retaining the stale skip.
            for spoofed in ['Persona\u200bPagadora', 'Persona\u202ePagadora',
                            'Persona\ufffePagadora']:
                forged_visible = dict(
                    post, **{'nom-titular': spoofed, payer_document_key: '12345678Z'})
                forged_visible.pop(flag, None)
                forged_visible.pop('billing_csrf', None)
                denied_visible, no_payment = render(
                    variant, forged_visible, initial['session'])
                check(denied_visible['status'] == 409
                      and not no_payment.get(nonce_field),
                      f'{variant}: embedded invisible/XML-invalid payer denied')
            # Never cast an array-valued declared payer into the word "Array".
            # Opening POST uses nom-titular/dni; consent is not created here.
            for payer_field in ('nom-titular', payer_document_key):
                forged_begin = dict(post, **{'nom-titular': 'Persona pagadora',
                                            payer_document_key: '12345678Z'})
                forged_begin[payer_field] = ['spoofed']
                forged_begin.pop(flag, None)
                forged_begin.pop('billing_csrf', None)
                denied_begin, denied_values = render(variant, forged_begin, initial['session'])
                check(denied_begin['status'] == 409
                      and not denied_values.get(nonce_field),
                      f'{variant}: array-valued {payer_field} cannot open confirmation')
            check('billing_id_type' in post and 'billing_id_country' in post,
                  f'{variant}: conditional document controls are present')
            post.update(billing_name='Empresa editada', billing_nif='B12345678',
                        billing_address="Carrer d'Exemple 10", billing_cp='08001',
                        billing_city='Barcelona', billing_province='', billing_country='ES',
                        billing_email='edited@example.invalid')
            # The GROUP/PACK editor also accepts a separately declared payer.
            if variant in ('grup', 'pack'):
                for payer_field in ('payer_name', 'payer_document'):
                    bad_payer_post = dict(post, billing_province='Barcelona')
                    bad_payer_post[payer_field] = ['spoofed']
                    denied_payer, denied_fields = render(variant, bad_payer_post, initial['session'])
                    check(denied_payer['status'] == 409
                          and not denied_fields.get(nonce_field),
                          f'{variant}: array-valued {payer_field} cannot confirm')
            # A forged PHP array is never an editable fiscal value: reject it
            # before mapping an identification exception to a 422 form.
            for identity_key in ('billing_id_type', 'billing_id_country'):
                malformed_post = dict(post, billing_province='Barcelona')
                malformed_post[identity_key] = ['03']
                malformed, malformed_form = render(variant, malformed_post, initial['session'])
                check(malformed['status'] == 409 and not malformed_form.get(nonce_field)
                      and 'role="alert"' not in malformed['html'],
                      f'{variant}: array-valued {identity_key} is rejected, no editable consent')
            if variant == 'pack':
                # The current PACK confirmation validates the declared payer
                # after authenticating and revoking prior fiscal consent.
                for invalid_name in ['\u00a0\u00a0', '\u200b\u200b',
                                     '\ue000\ue000', '\u0378\u0378']:
                    malformed_payer = dict(post, billing_province='Barcelona',
                                          payer_name=invalid_name)
                    denied_payer, denied_form = render(variant, malformed_payer, initial['session'])
                    check(denied_payer['status'] == 409 and not denied_form.get(nonce_field),
                          'pack: invalid declared payer is not fiscal consent')
            bad, recovered = render(variant, post, initial['session'])
            check(bad['status'] == 422 and 'role="alert"' in bad['html'], f'{variant}: correctable error')
            check(not recovered.get(nonce_field), f'{variant}: no consent/checkout after invalid input')
            check(all(recovered.get(k) == v for k, v in post.items() if k.startswith('billing_')),
                  f'{variant}: retains fields and CSRF')
            unclassified = dict(recovered, billing_province='Paris', billing_country='FR', billing_id_type='')
            missing_type, missing_fields = render(variant, unclassified, initial['session'])
            check(missing_type['status'] == 422 and not missing_fields.get(nonce_field)
                  and missing_fields.get('billing_country') == 'FR',
                  f'{variant}: foreign domicile requires classification without replacing country')
            passport = dict(unclassified, billing_nif='pA-1234/7', billing_id_type='03', billing_id_country='FR')
            review, review_fields = render(variant, passport, initial['session'])
            check(review['status'] == 422 and not review_fields.get(nonce_field)
                  and review_fields.get('billing_nif') == 'pA-1234/7'
                  and review_fields.get('billing_id_type') == '03'
                  and review_fields.get('billing_id_country') == 'FR',
                  f'{variant}: IDOtro OFF blocks payment and preserves correction fields')
            for field in ['name', 'nif', 'address', 'cp', 'city', 'country', 'email']:
                missing = dict(recovered, billing_province='Barcelona')
                missing['billing_' + field] = ''
                invalid, invalid_form = render(variant, missing, initial['session'])
                check(invalid['status'] == 422 and 'role="alert"' in invalid['html']
                      and not invalid_form.get(nonce_field)
                      and invalid_form.get('billing_' + field) == '',
                      f'{variant}: missing {field} remains editable, no consent')
            for blank in ['\u00a0', '\u2003', '\u202f']:
                whitespace = dict(recovered, billing_province=blank)
                invalid, invalid_form = render(variant, whitespace, initial['session'])
                check(invalid['status'] == 422 and not invalid_form.get(nonce_field)
                      and invalid_form.get('billing_province') == blank,
                      f'{variant}: Unicode whitespace cannot confirm a province')
            for field in ['name', 'address', 'cp', 'city']:
                whitespace = dict(recovered, billing_province='Barcelona')
                whitespace['billing_' + field] = '\u00a0\u00a0'
                invalid, invalid_form = render(variant, whitespace, initial['session'])
                check(invalid['status'] == 422 and not invalid_form.get(nonce_field)
                      and invalid_form.get('billing_' + field) == '\u00a0\u00a0',
                      f'{variant}: Unicode whitespace cannot satisfy {field}')
            # Confirmed recipient fields reject embedded bidi/zero-width
            # controls even if they contain other visible letters.
            for mixed_format in ['Bar\u200bcelona', 'Bar\u202ecelona']:
                for field in ('province', 'name'):
                    malformed = dict(recovered, billing_province='Barcelona')
                    malformed['billing_' + field] = mixed_format
                    invalid, invalid_fields = render(
                        variant, malformed, initial['session'])
                    check(invalid['status'] == 422
                          and not invalid_fields.get(nonce_field)
                          and invalid_fields.get('billing_' + field) == mixed_format,
                          f'{variant}: embedded Cf {field} stays editable, no nonce')
            # Exercise exact PHP templates, not just the pure validators:
            # invisible-only Unicode cannot yield a payment nonce.
            for invisible in ['\u200b', '\u202e', '\ufeff']:
                formatted = dict(recovered, billing_province=invisible)
                invalid, invalid_form = render(variant, formatted, initial['session'])
                check(invalid['status'] == 422 and not invalid_form.get(nonce_field)
                      and invalid_form.get('billing_province') == invisible,
                      f'{variant}: invisible-only province is not fiscal consent')
            for field in ['name', 'address', 'cp', 'city']:
                formatted = dict(recovered, billing_province='Barcelona')
                formatted['billing_' + field] = '\u200b'
                invalid, invalid_form = render(variant, formatted, initial['session'])
                check(invalid['status'] == 422 and not invalid_form.get(nonce_field)
                      and invalid_form.get('billing_' + field) == '\u200b',
                      f'{variant}: invisible-only {field} is not fiscal consent')
            # Unicode private-use/unassigned-only text is not a fiscal address
            # even though it is valid UTF-8 and not PCRE whitespace/Cf.
            for non_visible in ['\ue000', '\u0378']:
                formatted = dict(recovered, billing_province=non_visible)
                invalid, invalid_form = render(variant, formatted, initial['session'])
                check(invalid['status'] == 422 and not invalid_form.get(nonce_field)
                      and invalid_form.get('billing_province') == non_visible,
                      f'{variant}: Unicode category C-only province is not consent')
                for field in ['name', 'address', 'cp', 'city']:
                    formatted = dict(recovered, billing_province='Barcelona')
                    formatted['billing_' + field] = non_visible
                    invalid, invalid_form = render(variant, formatted, initial['session'])
                    check(invalid['status'] == 422 and not invalid_form.get(nonce_field)
                          and invalid_form.get('billing_' + field) == non_visible,
                          f'{variant}: Unicode category C-only {field} is not consent')
            injected = dict(recovered, billing_province='<script>alert(1)</script>')
            unsafe, safe_form = render(variant, injected, initial['session'])
            check(unsafe['status'] == 422 and '<script>' not in unsafe['html']
                  and safe_form.get('billing_province') == injected['billing_province'],
                  f'{variant}: retained invalid input is escaped')
            # All four current confirmators authenticate before editable 422.
            forged_invalid = dict(recovered, billing_province='', billing_csrf='forged')
            denied_bad, denied_bad_fields = render(variant, forged_invalid, initial['session'])
            check(denied_bad['status'] == 409 and not denied_bad_fields.get(nonce_field),
                  f'{variant}: malformed province cannot bypass session CSRF')
            forged_country = dict(recovered, billing_province='Barcelona',
                                  billing_country='ZZ', billing_csrf='forged')
            denied_country, denied_country_fields = render(variant, forged_country, initial['session'])
            check(denied_country['status'] == 409 and not denied_country_fields.get(nonce_field),
                  f'{variant}: invalid fiscal country cannot bypass session CSRF')
            # Malformed POST CSRF arrays must not be coerced to "Array" nor
            # reflected as a challenge inside an editable 422.
            for malformed_csrf in (['forged'], {'spoofed': 'csrf'}, 1, ''):
                bad_csrf = dict(recovered, billing_province='', billing_csrf=malformed_csrf)
                blocked, blocked_fields = render(variant, bad_csrf, initial['session'])
                check(blocked['status'] == 409
                      and not blocked_fields.get(nonce_field)
                      and 'role="alert"' not in blocked['html'],
                      f'{variant}: malformed typed CSRF cannot reach fiscal recovery')
            forged = dict(recovered, billing_province='Barcelona', billing_csrf='forged')
            denied, denied_fields = render(variant, forged, initial['session'])
            check(denied['status'] == 409 and not denied_fields.get(nonce_field), f'{variant}: CSRF still fails closed')
            fixed = dict(recovered, billing_province='Barcelona')
            valid, payment = render(variant, fixed, initial['session'])
            check(valid['status'] == 200 and len(payment.get(nonce_field, '')) == 64
                  and 'Província / regió: Barcelona' in valid['html'], f'{variant}: corrected form can confirm')
            fresh, fresh_fields = render(variant)
            abroad = dict(fresh_fields, billing_name='Resident a França', billing_nif='12345678Z',
                          billing_address='Synthetic address', billing_cp='75001', billing_city='Paris',
                          billing_province='Paris', billing_country='FR', billing_email='fiscal@example.invalid',
                          billing_id_type='NIF', billing_id_country='')
            foreign_nif, foreign_payment = render(variant, abroad, fresh['session'])
            check(foreign_nif['status'] == 200 and len(foreign_payment.get(nonce_field, '')) == 64
                  and 'NIF espanyol' in foreign_nif['html'], f'{variant}: Spanish NIF abroad can confirm')
            # PAY's four exact PHP templates must agree with SIF on Unicode
            # codepoint-length boundaries and keep invalid data editable.
            for field, text, valid_size in [
                ('province', 'À' * 100, True),
                ('province', 'À' * 101, False),
                ('name', 'À' * 120, True),
                ('name', 'À' * 121, False),
                ('name', 'À', False),
                ('name', 'Àè', True),
            ]:
                unicode_start, unicode_fields = render(variant)
                unicode_post = dict(unicode_fields,
                                    billing_name='Empresa fiscal',
                                    billing_nif='B12345678',
                                    billing_address="Carrer d'Exemple 10",
                                    billing_cp='08001',
                                    billing_city='Barcelona',
                                    billing_province='Barcelona',
                                    billing_country='ES',
                                    billing_email='fiscal@example.invalid')
                unicode_post['billing_' + field] = text
                checked, checked_fields = render(
                    variant, unicode_post, unicode_start['session'])
                if valid_size:
                    check(checked['status'] == 200
                          and len(checked_fields.get(nonce_field, '')) == 64,
                          f'{variant}: Unicode {field} length is counted in characters')
                else:
                    check(checked['status'] == 422
                          and not checked_fields.get(nonce_field)
                          and checked_fields.get('billing_' + field) == text,
                          f'{variant}: invalid Unicode {field} length is editable, no nonce')
        # Reproduce the controller boundary from #1386 with REAL saved consent.
        # A 409 and no nonce in HTML alone cannot prove the previous nonce died;
        # probe it through the actual payment-side requireConfirmed() method.
        for variant in ('automatic', 'grup', 'pack'):
            nonce_field = variants[variant][1]
            flag = 'confirmar_facturacio' if variant == 'automatic' else (
                'confirmar_facturacio_' + variant)
            malformed_cases = [
                ('fiscal array', {'billing_name': ['spoofed']}, None),
                ('fiscal object', {'billing_province': {'spoofed': 'value'}}, None),
                ('identity array', {'billing_id_type': ['NIF']}, None),
                ('missing fiscal field', {}, 'billing_email'),
                ('missing action', {}, flag),
                ('array action', {flag: ['1']}, None),
                ('empty action', {flag: ''}, None),
                ('numeric action', {flag: 1}, None),
            ]
            if variant in ('grup', 'pack'):
                malformed_cases.extend([
                    ('payer name array', {'payer_name': ['spoofed']}, None),
                    ('payer document array', {'payer_document': ['spoofed']}, None),
                ])
            for label, replacements, missing_key in malformed_cases:
                start, fields = render(variant)
                confirmed_post = fiscal_post(fields)
                confirmed, payment = render(variant, confirmed_post, start['session'])
                nonce = payment.get(nonce_field, '')
                check(confirmed['status'] == 200 and len(nonce) == 64
                      and probe_nonce(variant, confirmed_post, start['session'], nonce)['accepted'],
                      f'{variant}/{label}: fixture first proves nonce A is usable')
                correction = dict(confirmed_post, **replacements)
                if missing_key is not None:
                    correction.pop(missing_key, None)
                denied, denied_fields = render(variant, correction, start['session'])
                check(denied['status'] == 409 and not denied_fields.get(nonce_field)
                      and 'role="alert"' not in denied['html'],
                      f'{variant}/{label}: malformed correction has no editable or payable response')
                check(not probe_nonce(variant, confirmed_post, start['session'], nonce)['accepted'],
                      f'{variant}/{label}: authenticated correction revokes previous payment nonce')

            start, fields = render(variant)
            confirmed_post = fiscal_post(fields)
            confirmed, payment = render(variant, confirmed_post, start['session'])
            nonce = payment.get(nonce_field, '')
            check(confirmed['status'] == 200 and len(nonce) == 64,
                  f'{variant}: forged-CSRF fixture has consent A')
            forged = dict(confirmed_post, billing_csrf='0' * 64,
                          billing_name=['spoofed'])
            denied, denied_fields = render(variant, forged, start['session'])
            preserved = probe_nonce(variant, confirmed_post, start['session'], nonce)
            check(denied['status'] == 409 and not denied_fields.get(nonce_field)
                  and preserved['accepted']
                  and preserved['billing']['name'] == 'Empresa fiscal A',
                  f'{variant}: forged CSRF cannot revoke or replace legitimate consent A')

        # UC-019 already exists on main: retain its frozen denied-offer price
        # consent while adding the UC-128 fiscal editor and 422 recovery.
        denied_initial, denied_fields = render('automatic', denied=True)
        check(denied_initial['status'] == 200
              and denied_fields.get('uc019_accept_offer') == '1',
              'course: declined USOC offer requires explicit price assent')
        denied_post = dict(denied_fields,
                           billing_name='Empresa fiscal',
                           billing_nif='B12345678',
                           billing_address="Carrer d'Exemple 10",
                           billing_cp='08001', billing_city='Barcelona',
                           billing_province='Barcelona', billing_country='ES',
                           billing_email='fiscal@example.invalid')
        denied_post.pop('uc019_accept_offer', None)
        unaccepted, unaccepted_fields = render(
            'automatic', denied_post, denied_initial['session'], denied=True)
        check(unaccepted['status'] == 409
              and not unaccepted_fields.get('billing_confirmation_nonce'),
              'course: no fiscal nonce without denied-offer price consent')
        invalid_acceptance = dict(denied_post, uc019_accept_offer='true')
        bogus, bogus_fields = render(
            'automatic', invalid_acceptance, denied_initial['session'], denied=True)
        check(bogus['status'] == 409
              and not bogus_fields.get('billing_confirmation_nonce'),
              'course: noncanonical commercial consent cannot confirm')
        denied_post['uc019_accept_offer'] = '1'
        rejected_fiscal = dict(denied_post, billing_province='')
        recoverable, recoverable_fields = render(
            'automatic', rejected_fiscal, denied_initial['session'], denied=True)
        check(recoverable['status'] == 422
              and 'role="alert"' in recoverable['html']
              and not recoverable_fields.get('billing_confirmation_nonce')
              and recoverable_fields.get('uc019_accept_offer') == '1',
              'course: accepted commercial offer still requires valid fiscal province')
        corrected_unaccepted = dict(recoverable_fields, billing_province='Barcelona')
        corrected_unaccepted.pop('uc019_accept_offer', None)
        no_reaccept, no_reaccept_form = render(
            'automatic', corrected_unaccepted, denied_initial['session'], denied=True)
        check(no_reaccept['status'] == 409
              and not no_reaccept_form.get('billing_confirmation_nonce'),
              'course: editable 422 never silently reaccepts denied-offer price')
        changed, changed_fields = render(
            'automatic', denied_post, denied_initial['session'], denied=True,
            offer_request_id='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb')
        check(changed['status'] == 409
              and not changed_fields.get('billing_confirmation_nonce'),
              'course: changing approved offer REQUEST_ID invalidates the CSRF')
        accepted, accepted_form = render(
            'automatic', denied_post, denied_initial['session'], denied=True)
        check(accepted['status'] == 200
              and len(accepted_form.get('billing_confirmation_nonce', '')) == 64
              and '90.00' in accepted['html']
              and probe_nonce('automatic', denied_post, denied_initial['session'],
                              accepted_form['billing_confirmation_nonce'], denied=True)['accepted'],
              'course: stable explicitly accepted offer and fiscal recipient confirm')
        absent, absent_form = render('automatic', denied_no_evidence=True)
        check(absent['status'] == 409
              and not absent_form.get('billing_confirmation_nonce'),
              'course: denied status without approved WEB offer fails closed')

        # Rejection of changed commercial consent must run inside the same
        # authenticated revocation boundary as the fiscal correction.
        for label, value, action in [
            ('missing', None, '1'), ('array', ['1'], '1'), ('zero', '0', '1'),
            ('missing offer and action', None, None),
            ('array offer and action', ['1'], ['1']),
        ]:
            start, fields = render('automatic', denied=True)
            confirmed_post = fiscal_post(fields)
            confirmed_post['uc019_accept_offer'] = '1'
            accepted, payment = render('automatic', confirmed_post, start['session'], denied=True)
            nonce = payment.get('billing_confirmation_nonce', '')
            check(accepted['status'] == 200 and len(nonce) == 64
                  and probe_nonce('automatic', confirmed_post, start['session'], nonce,
                                  denied=True)['accepted'],
                  f'course/UC019/{label}: legitimate consent A is usable first')
            changed_offer = dict(confirmed_post, billing_name='Empresa fiscal B')
            if value is None:
                changed_offer.pop('uc019_accept_offer', None)
            else:
                changed_offer['uc019_accept_offer'] = value
            if action is None:
                changed_offer.pop('confirmar_facturacio', None)
            else:
                changed_offer['confirmar_facturacio'] = action
            denied, denied_fields = render('automatic', changed_offer, start['session'], denied=True)
            check(denied['status'] == 409 and not denied_fields.get('billing_confirmation_nonce')
                  and not probe_nonce('automatic', confirmed_post, start['session'], nonce,
                                      denied=True)['accepted'],
                  f'course/UC019/{label}: rejected authenticated offer correction revokes nonce A')

        start, fields = render('automatic', denied=True)
        confirmed_post = fiscal_post(fields)
        confirmed_post['uc019_accept_offer'] = '1'
        accepted, payment = render('automatic', confirmed_post, start['session'], denied=True)
        nonce_a = payment.get('billing_confirmation_nonce', '')
        check(accepted['status'] == 200 and len(nonce_a) == 64,
              'course/UC019: forged-offer test starts from real consent A')
        forged_offer = dict(confirmed_post, billing_csrf='0' * 64,
                            billing_name='Empresa fiscal B')
        forged_offer.pop('uc019_accept_offer', None)
        forged_offer.pop('confirmar_facturacio', None)
        denied, denied_fields = render('automatic', forged_offer, start['session'], denied=True)
        preserved = probe_nonce('automatic', confirmed_post, start['session'], nonce_a, denied=True)
        check(denied['status'] == 409 and not denied_fields.get('billing_confirmation_nonce')
              and preserved['accepted'] and preserved['billing']['name'] == 'Empresa fiscal A',
              'course/UC019: forged CSRF plus missing checkbox preserves legitimate consent A')
        replacement = dict(confirmed_post, billing_name='Empresa fiscal B', uc019_accept_offer='1')
        accepted_b, payment_b = render('automatic', replacement, start['session'], denied=True)
        nonce_b = payment_b.get('billing_confirmation_nonce', '')
        current = probe_nonce('automatic', replacement, start['session'], nonce_b, denied=True)
        check(accepted_b['status'] == 200 and len(nonce_b) == 64 and nonce_b != nonce_a
              and current['accepted'] and current['billing']['name'] == 'Empresa fiscal B'
              and not probe_nonce('automatic', confirmed_post, start['session'], nonce_a,
                                  denied=True)['accepted'],
              'course/UC019: explicit valid replacement accepts B and permanently revokes A')

    print(f'UC128 PHP template recovery: {assertions} assertions PASS '
          '(DB/readers, course authorization and URLs doubled; no HTTP)')


if __name__ == '__main__':
    run()
