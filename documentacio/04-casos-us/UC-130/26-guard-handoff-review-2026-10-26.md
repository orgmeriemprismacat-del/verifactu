# UC-130 — Guard fail-closed de handoff econòmic en estat REVIEW

**Data:** 26/10/2026. **Base de treball:** `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` (ja conté PR #1315 i el checkout selectiu #1320). **Branca de correcció:** `fix/uc130-handoff-review-guard-20261026`. Codi inactiu, sense desplegament/DDL/grants/flags.

## Defecte delimitat

`uc130_payment_handoff.state` permet `QUEUED`, `ACKNOWLEDGED` i `REVIEW`. La versió de main comprovava la versió del grup, els esborranys, el receptor i els intents SIF, però no excloïa explícitament `REVIEW` com a origen de `prepare()`, `export()` i `verifyOwnerIntent()`. Això permetia que una nova acció tractés una fila marcada per revisió com si fos una preparació comercial reutilitzable, sempre que les altres condicions es complissin. Aquesta auditoria **no acredita que el cas hagi succeït al hosting**.

## Correcció

`CommercialPaymentHandoff::assertLiveState()` només admet `QUEUED` i `ACKNOWLEDGED`. Qualsevol estat absent/desconegut o `REVIEW` retorna `UC130_HANDOFF_IN_REVIEW` HTTP 409 **abans** de crear una nova petició, exportar-la o convertir-la en ACK. S'aplica:

- a una `prepare` nova quan el snapshot semànticament idèntic ja existeix però està en REVIEW, **i a snapshots nous que comparteixen matrícules amb un handoff REVIEW de la mateixa agrupació** (el hash o un subconjunt diferents no eviten la conciliació);
- a l'exportació dins la transacció i el lock comercial existent;
- a la verificació d'un owner intent anterior a la mutació de l'outbox.

No es toca l'estat del journal ni l'auditoria, i `list/status/requestStatus` continuen operatius perquè Secretaria/Gestió puguin conciliar. La repetició **exacta** d'un requestId ja COMMITTED continua retornant el resultat històric (no és autorització de nou cobrament). No s'implementa cap `REVIEW → QUEUED` automàtic: requereix tractament explícit d'incidència, sense inventar política fiscal.

## Proves afegides i estats

- `intranet/tests/uc130_payment_handoff_mysql_test.php`: fixture de MySQL descartable posa temporalment una fila en REVIEW; `prepare` nou, `export` i `verifyOwnerIntent` han de tornar 409; els replays idèntics d'un `prepare` i d'un `verify` ja COMMITTED han de retornar només el journal històric i conservar la fila en REVIEW; `status` ha de mostrar REVIEW, `requestStatus` ha de conservar el resultat històric i no s'han de crear requests nous. Restabliment a QUEUED **només dins la fixture** per executar la regressió anterior. **No executat en aquesta sessió** (no hi ha instància `uc130-test-mysql` disponible).
- `intranet/tests/uc130_handoff_review_state_pure_test.php`: 8 comprovacions pures via reflexió del helper de producció, per estats admesos/desconeguts. **Sintaxi PHP 8.4.24 PASS**, SHA de blob local `0b1215777f304a794163e071e09aaa6700263421` igual al GitHub de la branca. **Execució de les 8 comprovacions contra la classe completa NO REALITZADA** en aquest entorn perquè no hi ha el checkout privat del repositori.
- `intranet/uc130/CommercialPaymentHandoff.php` actualitzat: blob `2f088e05040f4275a78dc162862a9759af0c6425` al primer commit d'aquesta branca; no confondre revisió de diff amb execució PHP.

## Dependències i límits de tancament

La PR #1320 està integrada i el circuit CURS preparat però inactiu; no cal fusionar #1099 ni #1319 com a prerequisite d'aquest guard. Segueixen pendents: revisió d'operador del protocol global -05 (triggers i càrrega), preparació privada DEV explícitament ajornada, regressions MySQL/HTTP sobre el nou head, les 17 proves UC107 ajornades i fiscalitat postcobrament **PENDENT VALIDACIÓ FISCAL**.

**NO** activar checkout, no fer DDL/grants, FTP ni banc/SMTP/AEAT; documentació i codi d'una PR independent, sense modificar main fins a revisió/integració selectiva.

## Revalidació complementària — consumidor d'intents ja creats

**Defecte de presentació després del primer guard.** El consumidor `CommercialOwnerCheckout::verifyReceipt()` rellegia només `snapshot_json,payload_hash` de l'outbox comercial, sense el seu `state`. Una consulta de l'operació econòmica prèviament `COMMITTED` podia continuar mostrant `OWNER_PREPARED` quan un operador havia posat el handoff a `REVIEW`, especialment si no hi havia launcher configurat. El launcher PAY ja revalidava l'outbox i denegava nous tokens, però l'estat exposat per Intranet no reflectia la incidència.

**Correcció acotada en aquesta mateixa PR:** ara el consumidor rellegeix `state`; qualsevol estat diferent de `QUEUED`/`ACKNOWLEDGED` manté el rebut històric i els UUID SIF consultables però retorna `state=REVIEW` i `launch_review_required=true`, sense invocar `mint()` ni publicar `launch_url`. Tant la consulta agregada `payment_checkout`, com `continuation_journal` i un replay exacte d'un `payment_consume` ja `COMMITTED` obtenen aquesta lectura reconciliada. L'entrada de journal continua `COMMITTED`; això **no** és una confirmació de pagament ni un desbloqueig. El PAY continua comprovant el mateix estat en cada ús d'un token anteriorment emès.

**Proves afegides en** `intranet/tests/uc130_owner_checkout_mysql_test.php` (fixture descartable existent, dos escenaris CURS complet i fraccionat): 
- handoff passat temporalment a `REVIEW` amb i sense launcher: cap `OWNER_PREPARED` enganyós ni `launch_url` nova, UUID originals visibles;
- consulta del request econòmic ja `COMMITTED` i replay idèntic conserven traçabilitat però retornen resultat viu `REVIEW`;
- un token PAY creat abans de marcar l'outbox `REVIEW` deixa de resoldre's (409), sense nous intents SIF.

**Estat d'evidència d'aquest increment:** codi i assertions **IMPLEMENTATS A LA BRANCA, NO EXECUTATS** en PHP/MySQL/HTTP/hosting en aquesta continuació. No traspassar els PASS locals de #1320 a aquest nou SHA. El test només canvia `REVIEW → QUEUED` dins d'esquemes sintètics descartables per neteja; el codi productiu no incorpora desmarcatge automàtic. Requereix execució `php -l` de les fonts canviades i les dues variants de la suite MySQL abans de considerar el guard completament verificat.

**Cap merge, cap DDL/grants, cap flags, cap FTP, cap intent bancari, correu ni AEAT.**

## Continuació d'auditoria — estats de verificació i evidència

- `CommercialPaymentHandoff::dto()` mostra `verification_state=REVIEW` i `owner_snapshot_verified=false` si l'outbox és `REVIEW` o conté un estat no reconegut. La fila continua visible, però no s'atribueix la verificació anterior com a vigent. `ACKNOWLEDGED` segueix requerint revalidació real de l'intent SIF per assolir `MATCHED`.
- Tests de regressió MySQL ampliats per comprovar l'estat i la verificació tant quan encara era `QUEUED` com quan havia existit una verificació `ACKNOWLEDGED`. Tot `REVIEW → QUEUED/ACKNOWLEDGED` en aquests tests es fa només en esquemes sintètics descartables.
- Auditoria de contracte estàtica sobre blobs GitHub revisats: **19 comprovacions de font PASS**, amb el context de `Uc130CourseCheckoutContext` i `Uc130CheckoutLaunch` de `main` que revaliden estats. **No equival a executar PHP, MySQL ni HTTP.**
- PHP 8.4.24 disponible en aquest entorn: **8/8 PASS només de la regla `assertLiveState` copiada en una fixture aïllada amb classe d'error mínima**. Això **NO** acredita execució de `intranet/tests/uc130_handoff_review_state_pure_test.php` contra el checkout complet; cap `php -l` complet sobre fonts repositori i cap prova MySQL nova acreditada.
- Evidència amb SHA i límits explícits: `documentacio/05-proves-i-evidencies/UC-130/2026-10-26-review-guard-source-audit.json` a la mateixa branca.

**PENDENT de validació:** `php -l` sobre els fitxers del HEAD real, prova pura del repositori, regressió MySQL del handoff i bridge owner en variants completa/fraccionada, HTTP/UI i CI. Només després d'aquests passos correspon valorar integrar la PR; l'activació a DEV continua ajornada expressament.

## Continuació UI — no oferir ni presentar èxit d'una preparació en REVIEW

El codi principal d'Intranet i el consumidor CURS ja consten a `main` per #1315 i #1320. Aquesta PR compleix la separació **codi inactiu / no desplegat**, sense fusió. Durant la revisió del frontend real `intranet/js/uc130-groups.js` s'han detectat tres incoherències d'interfície quan la preparació econòmica ja consta com a incidència:

1. El selector «Verificar instantània econòmica» encara permetia triar un handoff `REVIEW`, amb versió obsoleta o `verification_state=REVIEW`. Ara només presenta `QUEUED/ACKNOWLEDGED` vigents i revalida la mateixa condició a l'event `submit` (el backend manté el guard sota lock).
2. Un replay històric `COMMITTED` podia retornar el DTO original encara que el handoff vigent fos `REVIEW`, i la UI mostrava un missatge d'èxit. Ara, després del POST o d'una recuperació de journal, es rellegeixen `payment_handoffs` i `payment_checkout`; `continuationNeedsReview` evita proclamar la preparació com a disponible quan la lectura o el consumidor indiquen `REVIEW`, situació incerta, versió obsoleta o habilitació pendent.
3. El `409 UC130_HANDOFF_IN_REVIEW` mostrava una instrucció genèrica per recalcular una proposta nova. Ara el missatge indica que cal consultar els intents originals i conciliar la incidència, **sense reactivació automàtica ni crear una altra petició com a reparació**.

La prova de navegador `intranet/tests/uc130_owner_checkout_browser_test.cjs` incorpora fixtures de `REVIEW`, `ACKNOWLEDGED` amb verificació incerta, `QUEUED` vigent, resposta `COMMITTED` històrica incoherent amb estat actual i error HTTP 409 tipat. En tots els casos els límits SIF, PAY, consentiment fiscal i pagament real continuen en els seus serveis propietaris; la UI no modifica imports ni ordres.

**Verificació real del nou increment:** el parser V8 ha compilat correctament **els dos fitxers complets de GitHub** (font UI i prova de navegador) i s'han executat **27/27 casos PASS sobre expressions i helpers aïllats extrets de la font real**: 8 de selector/guard de verificació, 15 d'estat rellegit després de POST/journal i 4 de missatges HTTP. Això **no** és execució de Chromium/Playwright ni d'HTTP i no justifica PASS de la suite de navegador. Evidència amb els SHA: `documentacio/05-proves-i-evidencies/UC-130/2026-10-26-review-guard-ui-v8-evidence.json`.

**NO EXECUTAT / PENDENT:** les suites amb l'aplicació PHP completa, MySQL complet/fraccionat, navegador Playwright, CI, DEV, banc, SMTP i AEAT. Cap DDL/grant operatiu, flags, FTP, merge ni desplegament per aquest increment. La fiscalitat postcobrament continua **PENDENT VALIDACIÓ FISCAL**.

## Guard de solapament de matrícules afectades per REVIEW

S'ha detectat un buit en el guard de `prepare`: `handoff_id` depèn de l'hash d'instantània. Una nova selecció amb només una de les matrícules afectades o un receptor diferent genera un altre hash i, per tant, la cerca per UUID antic no trobava la fila REVIEW. Això **no** acreditava que l'owner hagués conciliat cap intent anterior.

El servei consulta dins de la **mateixa transacció comercial i després del lock de grup** les instantànies amb `state=REVIEW` del mateix `group_id`, validant-ne integritat i conjunts d'ID_INSC amb `frozen()` i `CommercialValue::ids()`. Quan hi ha una intersecció de matrícules, retorna el **mateix `409 UC130_HANDOFF_IN_REVIEW`**, sense crear un outbox ni un nou request journal. Els grups i els subconjunts sense solapament no es bloquegen per aquesta regla. La repetició històrica exacta de `request_id` continua sent només lectura de resultat enregistrat, no autorització econòmica.

Regressió afegida al test MySQL opt-in `uc130_payment_handoff_mysql_test.php`: una preparació `[1,2]` marcada `REVIEW` rebutja també una nova preparació `[1]` amb un altre requestId, que generaria un altre hash. La prova encara és **NO EXECUTADA** en MySQL, perquè no hi ha un servidor de fixtures `uc130-test-mysql` en aquesta sessió; no atribuir aquest canvi als PASS antics.

Això implementa el bloqueig preventiu dels intents incerts sense definir cap política de resolució ni regularització postcobrament. La revisió i qualsevol tractament fiscal queden sota els circuits propietaris; **PENDENT VALIDACIÓ FISCAL** quan correspongui. Cap flag, DDL, grants, hosting, FTP, banca o desplegament.

## Tancament de recorreguts alternatius REVIEW — Intranet, SIF i PAY

Revisió complementària sobre el mateix perímetre després de detectar que **l'outbox seleccionat pot continuar en QUEUED mentre un altre outbox del mateix grup que comparteix ID_INSC entra en REVIEW**. El primer guard de `prepare()` només protegia snapshots nous; no bastava per impedir un `export`, un `verifyOwnerIntent`, el consum SIF amb una capacitat signada antiga o l'ús d'un token PAY anteriorment emès.

### Regles implementades a la PR

- **Intranet:** `CommercialPaymentHandoff::assertNoReviewedOverlap()` s'executa sota el lock de grup, a `prepare`, `export` i `verifyOwnerIntent`. Rebutja `409 UC130_HANDOFF_IN_REVIEW` si comparteix una matrícula amb qualsevol instantània REVIEW, sense crear peticions, retocar imports ni alterar el journal. L'evidència malformada continua fail-closed. El reintent idempotent original només llegeix el resultat enregistrat i no constitueix un nou consentiment.
- **Consumidor SIF:** `Uc130CourseCheckoutContext::load()` revalida les instantànies REVIEW **abans** de processar cap matrícula o crear/reutilitzar intents canònics. El nou mètode compartit `assertNoReviewedOverlap()` revisa el grup, versió comercial, hash, ordre, unicitat i tipus dels ID_INSC; utilitza `FOR UPDATE` durant el consum owner.
- **PAY:** `Uc130CheckoutLaunch::authorizedIntents()`, utilitzat tant per `mint` com per `resolve`, crida el mateix guard amb `FOR SHARE`. Un token emès abans d'entrar en REVIEW un altre snapshot solapat deixa de ser utilitzable. El formulari PAY continua subjecte als guards del circuit econòmic existent.
- **Consulta Intranet:** `CommercialOwnerCheckout::verifyReceipt()` contrasta igualment la presència d'altres snapshots REVIEW (sense mutació); retorna `REVIEW`, `launch_review_required=true`, conserva els UUID/estats històrics verificats i no genera `launch_url`. La vista `uc130-groups.js` fa una comprovació preventiva amb la llista visible i impedeix oferir verificació, preparació i consum quan veu solapament o incidència al launcher. **La llista UI té límit de 50; no és cap guard autoritatiu:** els serveis tornen a consultar la taula completa amb els locks pertinents.
- Un subconjunt **sense** cap matrícula solapada no queda bloquejat per aquesta regla. No s'autoritza cap desmarcatge `REVIEW → QUEUED` productiu, ni es modifica `A_PAGAR`, IDPAG, factura, CHARGE o Redsys.

### Tests preparats

- `intranet/tests/uc130_payment_handoff_mysql_test.php`: una preparació `[1,2]` i una altra `[1]` existeixen abans de posar la primera en REVIEW. La segona no pot exportar-se, verificar-se ni reutilitzar-se per un nou request; `[2]` tampoc pot generar una preparació nova. Es comprova el codi exacte 409 i journal. Les eliminacions de fixture es fan exclusivament en les BD descartables.
- `intranet/tests/uc130_owner_checkout_mysql_test.php`: fixture `[410,411]` amb intents CURS preparats, i un segon snapshot `[410]` en REVIEW. Verifica bloqueig Intranet, guard SIF amb locks, token PAY antic inservible, consulta i replay amb estat REVIEW i absència de nous intents. El segon snapshot es crea i elimina **únicament dins la BD de prova**.
- `intranet/tests/uc130_owner_checkout_browser_test.cjs`: selector/submit/avisos davant una segona preparació REVIEW, l'owner en revisió, un journal històric i error HTTP 409.
- Dos nous tests PHP sense MySQL: `intranet/tests/uc130_review_overlap_pure_test.php` (Reflection del guard real) i `sif/tests/run-uc130-review-overlap-pure.php` (classe real amb PDO/Statement falsos).

### Evidència i estat

**Comprovacions efectivament executades en aquest entorn:** PHP 8.4.24, codi de guard SIF extret de la font i fixture local reduïda **12/12 PASS**; reproducció local del test SIF amb classe reconstruïda **17/17 PASS**; reproducció del test Intranet amb classe reconstruïda **10/10 PASS**; comprovació estàtica de 20 contractes directament sobre els SHA GitHub **20/20 PASS** i parser V8 dels dos fitxers JS complets **PASS**. Això **NO equival** a executar els tests PHP sobre el checkout complet, ni a PDO MySQL, Playwright, banc o CI. Els manifests existents inclouen tots cinc fitxers de producció afectats; no requereixen addicions.

Evidència per SHA i distinció explícita dels límits: `documentacio/05-proves-i-evidencies/UC-130/2026-10-26-review-cross-boundary-evidence.json`.

**Ordre de proves encara pendent sobre un checkout complet amb dependències:** 

```sh
php -l intranet/uc130/CommercialPaymentHandoff.php
php -l intranet/uc130/CommercialOwnerCheckout.php
php -l sif/src/Service/Uc130CourseCheckoutContext.php
php -l sif/src/Service/Uc130CheckoutLaunch.php
php intranet/tests/uc130_handoff_review_state_pure_test.php
php intranet/tests/uc130_review_overlap_pure_test.php
php sif/tests/run-uc130-review-overlap-pure.php
# Només en MySQL local descartable amb les variables de prova opt-in:
# UC130_HANDOFF_MYSQL_TEST=1 / UC130_OWNER_BRIDGE_MYSQL_TEST=1 i
# UC130_MYSQL_HOST=uc130-test-mysql amb credencials exclusives de fixture.
# Executar les suites del handoff i del bridge owner completa/fraccionada;
# després la suite Playwright/Chromium i HTTP/CSRF.
```

**NO MERGE / NO ACTIVATE:** aquesta PR continua DRAFT i no desplegada. Sense DDL/grants operatius, flags, FTP, Redsys, SMTP ni AEAT. El protocol de càrrega SIF -05 necessita revisió tècnica, DEV i les 17 proves UC107 continuen ajornades; les rectificacions postcobrament continuen **PENDENT VALIDACIÓ FISCAL**.
