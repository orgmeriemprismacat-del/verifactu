# Auditoria PAY i OTP · 20/12/2026

Base inspeccionada: main `5947e1eefaf71a53376e10cd320c5315a4c1feaf` (#2212). Branca `fix/pay-otp-transitori-20261220`. Mode transitori. [Decisió](../../../00-control/01-governanca/DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01.md).

## Resultat de lectura de codi i correccions candidates

| Punt | Defecte/risc i canvi |
|---|---|
| Nova emissió, inscripcions antigues i noves | CURS ordinari/afiliat, continuació i reintents emetien CBC o depenien de clau legacy. ci2 i gp3 independents de l'any; DEV TALLER ti2 amb els gates TALLER i sandbox existents. REGAL v2 separat. |
| Recuperació antiga i redirecció | CBC només amb gate i clau activa única o una clau retirada retinguda i explícitament autoritzada per empremta; resoldre l'IDPAG i tots els membres; comprovar estat, producte i deute exacte; cookie curta opaca; OTP abans de v1/gp3 nou. Sense noves altes. |
| Revocació i substitució | Mirall privat no reproduïa la barrera de recuperació WEB. Igualar rebuig; aplicar guard de bloqueig CURS/USOC i takeover GRUP; qualsevol journal LINK CURS impedeix promocionar el localitzador antic. cp2 vigent conserva el seu lector i propietari. |
| OTP, caducitats, reús | Relectura actual sota lock abans de reutilitzar grant; persistir sessió després de commit, no invalidar sessió prèvia per rate limit; grup comparteix lock entre request/verify; regeneració de sessió comprovada; revalidació abans de SMTP i de redirecció. |
| Canvi de pagador | Prova PAY interna amb l'enrollment ID/IDPAG, UUID de contacte, seqüència d'invitació, hash del destinatari i caducitat; la confirmació fiscal i l'endpoint Redsys la revaliden. No mutar el gestor. |
| Import pendent | Decimal exacte en localitzador i OTP; rebuig si no hi ha pendent o les dades són ambigües. No crear/canviar imports des d'URL ni OTP; servei econòmic autoritatiu intacte. |
| Validació servidor, Redsys | HMAC i rol PAYMENT_CHANNEL existents; prova d'accés actual dins del lock abans d'invocar el propietari de l'intent CURS, sense alterar l'algorisme de l'import, reserva, cobrament o callback. |
| Duplicats, concurrència, idempotència | No generar cap DS_ORDER des de l'enllaç, OTP o mail; conservar idempotència existent de Redsys i UC107. Nova exclusió mútua per OTP i prova CURS. No inferir absència de duplicats en MySQL/Redsys només amb contractes de codi. |
| Miralls | Actualitzar còpies privades concretes i SHA-256 manifest, no sobreescriure altres diferències WEB/PAY. |

## Proves i matriu d'acceptació

Executat: `node --test sif/tests/pay-otp-invitation-corrective-no-db.cjs` — **10 PASS**, comprovacions estàtiques i integritat de mirall. 
Preparat però no executat: `php sif/tests/Unit/PayOtpInvitationCorrectiveTest.php` i regressió `php sif/tests/Unit/HistoricalPaymentAccessTest.php`. L'entorn de treball no té PHP ni les bases de dades del projecte.

| Escenari amb dades sintètiques, sense diners reals | Resultat esperat | Evidència real |
|---|---|---|
| Antiga matrícula CURS pagable amb CBC actual, nova amb ci2 | Mateix IDPAG, OTP i URL neta; no alta nova | PHP/HTTP/MySQL pendent |
| CBC amb clau incorrecta, IDPAG ambigu, membre anul·lat, deute 0 | Denegació genèrica, cap intent | Prova PHP preparada, pendent |
| ci2 o ti2 manipulat, gp3 intercanviat PACK/GRUP o DEV/PRE | Denegat, sense fallback | PHP preparada, pendent |
| Pack/grup amb tots membres i pendent, amb i sense bloqueig | Valida producte i contacte, només un grant | PHP/HTTP/MySQL pendent |
| Reobrir ci2 antic després de ROTATE/REVOKE; obrir cp2 vigent | Antic denegat fins i tot si hi ha sessió anterior; vigent exigeix OTP | MySQL/HTTP pendent |
| Doble request dins 60 s; doble verify simultània; codi caducat | Un repte vigent; rate limit no perd codi; verify no doble ús | MySQL i navegadors pendents |
| Canvi de contacte/versió entre OTP, factura i intent CURS | Rebutjar intent abans de banc; cap mutació econòmica | MySQL/HTTP pendent |
| Import POST adulterat, peticions simultànies, callback repetit/fora d'ordre | Autoritat del motor existent; cap duplicat de cobrament/factura | Redsys sandbox/MySQL pendent |
| Pagament parcial, intent denegat, reobrir invitació | Només pendent revalidat; no nova matrícula | Redsys sandbox/MySQL/SMTP pendent |
| TALLER DEV gate existent i REGAL v2 | Preservar el banc original TALLER i el flux REGAL diferenciat | HTTP/SMTP/Redsys pendent |

## Pendents explícits / NO-GO

- Sense PHP CLI, MySQL del projecte, navegador autenticat, SMTP de proves o sandbox Redsys. No es declara verificat/desplegat ni GO per a fusió.
- TALLER DEV: OTP i validació exacta IDPAG/pendent/tipus preparades, amb gateway de proves existent. L’antic propietari de Redsys TALLER és sandbox-only i no adquireix el contracte d’intent/idempotència del motor fiscal compartit. No s’ha activat PROD ni s’acrediten duplicats al banc.
- REGAL no té IDPAG acadèmic: es conserva el format propi v2 vigent. No migrar les seves claus ni habilitar funcions PROD.
- PACK/GRUP: journal de generació al registre d’auditoria d’accés existent; gp4/p2/g2, CAS vàlid, revalidació al servei d’intents i sessió fiscal. READ, ROTATE i REVOKE mitjançant POST HMAC a `/api/payment-access/grouped-invitation.php`, amb rol Secretaria de revocació, identificador `source`, `idpag`, `action` i `expected_version` (obligatori en escriptura). No hi ha UI nova ni substitució del gestor; un grup ja rotat es recupera per READ/ROTATE autoritzat, no per reintentar un email obsolet. Caducitat del journal usa TTL configurat; no ampliar TTL de generacions en servei. Proves DB/HTTP pendents.
- Recuperació de claus retirades xifrades només si existeixen al registre WEB i la seva empremta és a l’allowlist explícita, sense activació. Absència de clau, ambigüitat o enllaç revocat: denegació. Cap saldo accessible, moneder, canvi de gestor, canvi de motor compartit, migració o activació de flags.
- Revisar paritat de configuració WEB/PAY (secrets i gates ja definits), desplegament selectiu i compatibilitat amb proves existents. No es publiquen secrets ni dades reals. Actions ignorades.

## Casos addicionals de prova (segona iteració #2214)

| Cas | Resultat esperat | Estat |
|---|---|---|
| gp3 inicial, ROTATE versió 0, gp4 vigent, gp3/p1/g1 antics | Un únic journal, només la versió vigent; OTP previ invalidat | Unitari PHP preparat, Node contractes PASS |
| Dos ROTATE simultanis amb expected_version igual; REVOKE durant OTP | Primer commit únic, segon 409; cap codi de versió anterior acceptat | MySQL/HTTP pendent |
| REVOKE entre confirmació fiscal i intent; canvi contacte o membres | Denegació abans de l'owner Redsys; operació ja iniciada es reconcilia, no es duplica | MySQL/HTTP/Redsys pendent |
| gp4 manipulat o caducat, p2/g2 intercanviat, contacte canviat | Denegació, sense fallback; READ recupera la versió encara que no hi hagi URL | PHP preparat; HTTP pendent |
| Retired key absent, allowlist malformada o més d'una coincidència | Denegació; només localitzador + OTP quan coincidència única | PHP preparat; contracte Node PASS |
| TALLER DEV amb ti2 o CBC recuperable, POST per altre IDPAG o CURS | OTP i àmbit TALLER obligatori; només sandbox | PHP preparat; HTTP/Redsys pendent |

No activar `SIF_HISTORICAL_RETIRED_KEY_SHA256_ALLOWLIST` fins a validar quines claus conservades són recuperables i han estat autoritzades. No es poden inventar claus inexistents. No es consulta ni modifica GitHub Actions.

**Límit de publicació:** les dues classes de representació heretades de TALLER i GRUP contenen contingut sensible preexistent i no s'han republicat. El SHA de totes quatre còpies WEB/PAY és idèntic al de la branca anterior. El productor PACK/GRUP propaga la versió verificada amb el token sense modificar el renderer ni els seus dos lectors AJAX originals: la frontera PAY verifica OTP abans d'incloure'ls i la cookie canònica usa el selector privat gp3 amb versió autenticada gp4. No s'amplia el renderer de TALLER a PRE; és un pendent real de completitud que cal resoldre en una revisió segura d'aquell codi. La nova URL TALLER es manté limitada a DEV.

## Continuació del 21/12/2026 — abast vigent #2214

La responsable ajorna TALLER. Aquesta secció **preval** sobre les propostes ti2/TALLER i l'absència d'UI de les iteracions anteriors. Es preserven els quatre fitxers dedicats TALLER a main i el bloc bancari existent; es retira TALLER del resolver nou i de l'emissor. No es reclamen proves ni paritat del circuit TALLER. [Decisió](../../../00-control/01-governanca/DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01.md).

FAC-021: pantalla existent de Secretaria, PACK/GRUP + IDPAG; READ consulta, ROTATE genera gp4 amb caducitat fixada al journal, REVOKE invalida la generació. Confirmació explícita per escrit, ACL/CSRF existents, HMAC a PAY-DEV, versionat decimal exacte (inclòs > 2^53), CAS i no exposició de dades fiscals. Copia manual, no SMTP automàtic. El READ posterior a error recupera estat de la generació, no garanteix el mateix token xifrat byte a byte. El TTL modificat no allarga la generació; una entrada provisional bare requereix reissió.

**Executat localment (sense Actions):**
- 11/11 Node contractes i manifest: `node --test sif/tests/pay-otp-invitation-corrective-no-db.cjs`.
- 6/6 Node comportament JS amb DOM i HTTP simulats: `node --test intranet/tests/grouped-payment-invitation-admin-no-db.cjs`.
- `node --check intranet/public/js/sif-payment-link-admin.js`.

**Preparat, NO executat (PHP no disponible):** `php sif/tests/Unit/PayOtpInvitationCorrectiveTest.php`, `php sif/tests/Unit/GroupedPaymentInvitationCommandTest.php` (PDO guionitzat: scope, busy, CAS, rollback, expiració, revocació repetida i deute zero), `php intranet/tests/test-grouped-payment-invitation-admin.php` (contracte servidor). No confondre PDO simulat amb proves concurrents MySQL.

**QA d'entorn abans de considerar GO:** dues connexions MySQL amb mateix IDPAG i expected_version, un ROTATE únic, segon 409; GET_LOCK ocupat i alliberament; revocació o canvi de destinatari entre OTP, factura i intent; fallada d'UPDATE i rollback, resposta incerta i READ; expiració canviant TTL i reinici del navegador; accés sense ACL, CSRF incorrecte, HMAC replay, origen incorrecte; IDPAG amb membres d'altre producte; passarel·la Redsys sandbox amb dos intents simultanis, una sola ordre efectiva, callbacks repetits i conciliació de pagament parcial/denegat. Sense PHP, MySQL, navegador autenticat, SMTP ni Redsys reals. No es desplega ni s'activen flags. Cap modificació del gestor del pagador o motor compartit, ni migració nova.

### Bloqueig de publicació de metadades canòniques (21/12)

El connector ha rebutjat la republicació dels documents agregats (registre general de decisions i inventari general d'intranet) i del manifest privat complet per contingut aliè a l'abast. No es modifica el seu contingut remot ni es reintenta la publicació d'aquests agregats. La decisió monogràfica i aquest informe queden versionats. Complement de l'inventari: **AL-020** emissió ci2 i recuperació IDPAG sense any; **FAC-021** secció PACK/GRUP a la ruta existent DEV, ACL Secretaria/CSRF/HMAC/CAS, JS simulat PASS; DEV/PRE/PROD i QA PHP/HTTP/MySQL NV.

El manifest local sincronitzat dona 17/17; reproduint el manifest remot sense el delta dona **15/17 PASS i 2 FAIL de SHA**. No s'ha publicat el manifest complet. El [delta mínim dels quatre SHA afectats](2026-12-21-pay-manifest-delta.json) identifica les substitucions exactes pendents. Un mantenidor autoritzat ha d'actualitzar només aquestes quatre entrades després de verificar el blob esperat, repetir la suite i registrar l'actualització dels dos documents agregats. **NO-GO explícit per fusionar o desplegar** mentre falti sincronitzar el manifest o validar el circuit en PHP/MySQL/Redsys. No es relaxen les comprovacions de SHA.

### Tancament de la sincronització canònica (21/12) — actualització de la secció anterior

La responsable ha autoritzat expressament publicar els tres fitxers complets exclusivament a la branca correctiva del mateix repositori, sense alterar entrades alienes a PAY/OTP. El connector ha acceptat els tres blobs verificats. El manifest passa de `ad3c3f9ebf4bd8c9447459a927d1e4e786a236c0` a `034839d4d6957814ea09de67919c1ce94b5e3507`: exactament les quatre empremtes del delta, totes verificades amb els fitxers privats. El registre de decisions només incorpora la decisió del 21/12; l'inventari només modifica AL-020 i FAC-021. No hi ha excepcions ni relaxació de la verificació d'integritat.

- Suite Node local sincronitzada: **17/17 PASS**, sintaxi JS correcta; verificació exacta de l'antic i nou blob i del delta.
- Ampliada la prova PHP amb PDO guionitzat: frontera real d'admissió `withCheckoutProof` amb propietari sentinella (cap ordre bancària), invalidació per IDPAG/producte/expiració/versió/lock/import canviat, substitució del destinatari, reemissió, revocació del contacte i revocació amb deute zero. **Preparada, no executada**, PHP CLI no disponible.
- El bloqueig documental/de manifest de la secció anterior queda resolt amb aquest commit, no el QA real. Continuen pendents PHP, MySQL (dues connexions), HTTP/ACL/sessió, SMTP i Redsys sandbox; no es declara desplegament ni evidència bancària. TALLER continua ajornat. No merge ni activació de flags ni GitHub Actions.

## Revisió prèvia a la fusió del 21/12/2026 — decisió expressa

La responsable sol·licita fer les proves disponibles i integrar #2214 a main perquè no hi ha accés a l'entorn real. [DEC-PAY-INTEGRACIO-2214-2026-12-21-02](../../../00-control/01-governanca/DEC-PAY-INTEGRACIO-2214-2026-12-21-02.md) **supera només** el NO-GO de fusió de codi, no el de desplegament. Base `5947e1eefaf71a53376e10cd320c5315a4c1feaf`, head de codi comprovat `87cae8b1a90cb0660a6d32b525699ec8ab9042cb`, ahead 4 / behind 0, GitHub mergeable. Manifest verificat `034839d4d6957814ea09de67919c1ce94b5e3507`.

**Execució local, Node v24.24.0, sense DB ni xarxa de pagament:**
- `node --test sif/tests/pay-otp-invitation-corrective-no-db.cjs intranet/tests/grouped-payment-invitation-admin-no-db.cjs`: 17/17 PASS.
- `node --check intranet/public/js/sif-payment-link-admin.js`: PASS.
- `node sif/tests/pay-course-return-private-mirror-no-db.cjs`: 20 comprovacions, 5 miralls PASS.
- `node sif/tests/run-pay-group-confirmation-mirror-no-db.cjs`: 19/19 PASS.
- `node sif/tests/run-pay-support-contact-and-session-no-db.cjs`: PASS, cinc pàgines, sessió i contacte.
- `node intranet/tests/consulta-alumne-pay-invitation.test.cjs`: PASS, contracte de lectura i comportament simulat.

**Regressions preexistents (NO PASS; no es modifiquen proves ni codi heretat aliè):**

| Suite existent | Fallada original | Contrast amb main |
|---|---|---|
| `run-pay-group-page-mirror-no-db.cjs` | Mirall shell/JS GRUP, headers i suport | Mateixes quatre assercions amb overlay de les versions main exactes |
| `uc118_group_payment_continuation_contract_test.cjs` | Contracte lectura/cookie acadèmica | Mateixa asserció, fitxer AJAX original intacte |
| `uc1764_grouped_payment_otp_no_db.cjs` | Mirall shell/JS i text gate DEV | Mateixes tres assercions |
| `uc1764_otp_request_ui_contract_no_db.cjs` | Mirall JS/pàgina CURS | Mateixa asserció |
| `pay_browser_privacy_contract_test.cjs` | Comptador rutes 30 vs 29 | El test, el mapa de rutes i dependències de resolució són idèntics a main |
| `pay_privacy_course_cutover_contract_test.cjs` | Recurs local pay-browser-privacy.js | El test, el fitxer de checkout i dependències de resolució són idèntics a main |

En les quatre primeres suites s'han executat còpies diagnòstiques temporals que enumeren totes les assercions fallides, amb overlay de les set dependències modificades substituïdes pels blobs de main verificats. Les assercions originals no es canvien ni es declaren PASS. La resta de fitxers llegits són els mateixos de main. No s'han detectat noves fallades de contracte comparant aquests casos. `run-uc015-checkout-gates.cjs` no s'ha pogut completar: requereix checkout complet i inspectors PHP; l'execució s'atura al preflight del builder absent.

**Límits:** no hi ha PHP CLI/MySQL local ni accés a HTTP/SMTP/Redsys en entorn real. Proves de backend preparades, no executades; no acredita absència de cobrament duplicat real. Fusió autoritzada sota els gates vigents; no desplegament, migracions reals, canvis de flags ni Actions. TALLER ajornat.
