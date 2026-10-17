# UC-116 · Composició selectiva sobre main i límits de GO (17/10/2026)

**Tipus:** auditoria de codi + consolidació de candidat, NO autorització operativa.  
**Baseline fixa:** `main@8d903b28153c158827b72cdb220baea7fa833452` (17/10/2026).  
**Branca:** `integration/uc116-canonical-selective-20261017`. **Cap merge a main.**  
**Scope:** justificants de descompte documental 5–8 per CURS normal, relació UC107 V2, custòdia privada, decisió de Secretaria, oferta posterior, avisos, retenció i barreres de pagament. Altres UC només com a dependències.

## Fonts i decisions

Abans dels canvis: `AGENTS.md`, registre/protocol `DEC-GOV-2026-10-11-01`, README dels canals, [fitxa històrica UC-116 v2.2](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md), dossiers 02–14 i PR #950/#958/#972/#996/#1029/#1035/#1049/#1062/#1066/#1074/#1075/#1086/#1090. **No es ratifiquen aquí** de nou les decisions històriques DEC116-01…05; cal conciliació amb el registre canònic. Es preserven Secretaria manual, autorització per expedient i acció, no cobrar pendent, mateixa matrícula i oferta AP/ordinària després de denegació. **PENDENT DE DECISIÓ:** prova mínima per tipus 5–8, permisos exactes de Gestió/Facturació, retenció final de mes/excepcions i autorització de reemissió d'accés UC116 en tots els entorns.

## Procedència i promoció (no fer copy-all)

| Font | Destí/estat en aquesta candidata | Límit |
|---|---|---|
| #958 (HEAD `dd43d489`) | `DiscountEvidencePrivateStorage`, `SubmissionService` i runners; **promocionats selectivament** via l'últim arbre apilat #1086 | No assumeix que hi ha root privat creat ni permís de filesystem |
| #972 (`841bcd9b`) | API manage HMAC, grants, lectura, decisió, purga i migració SIF; **promocionats** | DDL no executat; purge dry-run i holds |
| #1029 (`41087f35`) | inspector d'orfes/versions i CLI read-only **promocionats separadament** | No és un reparador i no esborra bytes |
| #1049 (`fcf21879`) | **únic productor escollit** `enrollment.php`/WEB `uc116-submeter-justificant.php` i projector comercial **promocionats** | Sense API paral·lela `provision.php` de #1035 |
| #1074 (`91e232d0`) | policy d'oferta denegada **promocionada** | Projecció no equival a acceptació ni cobrament |
| #1075 (`b1f08b88`) | **única superfície escollida de Secretaria** `intranet/uc116-justificants.php`, API i HMAC, grants, avisos i acceptació WEB **promocionats** | Sense duplicar la UI i endpoint de #1062 ni executor paral·lel d'acceptació #1066 |
| #1086 (`fe53bda7`) | recuperació V2 auditada i policy/lector de procedència de checkout **promocionats** | El lector de checkout no està connectat al propietari #996, NO-GO |
| #950 (`30c73183`) | stubbing 503 upload públic, `.htaccess`, JS **reconstruït des de main V2** i tests, sense regressió GET legacy | No restaura SMTP/nom de fitxer ni canvia la font original |
| #1090 (`5344300c`) | barrera estàtica WEB/INTRANET i 18 fixtures **promocionades** | No és test d'HTTP/browser |
| `main` de partida | `web/inc/JasomNovicePaymentGate.php` blob `8375e7e815315ef9458c09de512f4141af242c64`; `sif/src/Service/RedsysCoursePaymentIntentService.php` blob `debecacd26c09614a96fe161a466c3406722da5b`; **preservats intactes** | Barren `VALID_DESC!=1` per 5–8, però NO acrediten per si sols la procedència de l'aprovació |

**SUPERADA PER aquesta composició**, només com a **estat del candidat**, la qualificació antiga «productor, pantalla Secretaria o servei de custòdia encara no desenvolupats» dels dossiers previs. Aquests fitxers ara són presents a la branca de composició; **no** passen a `main` ni es consideren provats en el hosting. La documentació 02–14 i els logs originals es conserven com a històric amb el seu tall. No es copien `original/`, `codi-drive/`, dades personals, credencials ni cap mutació fiscal antiga.

## Recorregut compost, errors i recuperació

1. **WEB CURS**: l'alta segueix el `POST ajax/enviarInscripcio.php` i `uc107-request.js` amb `requestToken` original; només V2 `uc107v2.*` autèntic pot continuar. Descomptes 5–8 necessiten fitxer i client privat disponibles **abans** de l'alta. No s'obre un upload buit per altres tipus ni per taller. Retorn `/confirmacio/#...`, no bearer en query o path.
2. **WEB→PAY/SIF**: després de matrícula COMMITTED, `web/ajax/uc116-submeter-justificant.php` valida mateix origen, token+requestToken, hash de rebut, mateixa ID_INSC/IDPAG, categoria/estat/absència de pagament i fitxer PDF/JPEG/PNG de fins a 2MiB. El client HMAC TLS mateix entorn sol·licita `create_pending` a `/api/discount-evidence/enrollment.php` i `submit` a `manage.php`. Storage privat en estat READY amb hash real i idempotència. Un timeout/ACK ambigu no es converteix en «prova rebuda»; el navegador no redirigeix i ha de conservar la mateixa capacitat/sol·licitud per reintent o requerir Secretaria.
3. **Secretaria**: `intranet/uc116-justificants.php` i API pròpia demanen sessió, CSRF, rol explícit **i grant per cas/acció**; descàrrega sense URL pública i hash/MIME/mida verificats. Decisió APPROVED/REJECTED manual auditada genera work durable REVIEW/PENDING_PROJECTION; no escriu `VALID_DESC` directament ni factura.
4. **Projecció**: CLI `project-discount-evidence.php` dry-run per defecte; la policy revalida SIF/WEB i efectes econòmics. APPROVED aplica només estat comercial vàlid, REJECTED crea oferta AP/ordinària immutable `AWAITING_RECONFIRMATION` sense habilitar automàticament cobrament. Crash després de WEB i abans d'ACK SIF exigeix mateix journal i replay idempotent.
5. **Reconfirmació denegada**: acceptació WEB necessita coincidència UC107 V2+requestToken original, o reemissió **auditada UC107** en DEV/PRE amb flags separats i TTL 60–900 s; mateix ID_INSC/IDPAG, SIF checkpoint signat, preu actual i transacció InnoDB. No crea matrícula ni càrrec, i no accepta un simple ID ni un token V2 no auditat.
6. **Comunicació i custòdia final**: outbox de missatges genèrics després de la projecció, sense document ni causa sensible; reintents de SENDING ambigu **no** automàtics. Purga física amb journal durable, comprovació de holds i dry-run; retenció final de mes encara bloquejada sense decisió.
7. **Pagament**: el guard WEB/SIF ja existent impedeix pagar 5–8 amb VALID_DESC no aprovat. **Defecte pendent crític**: `DiscountEvidenceCheckoutProvenanceReader` nou és codi executable però **NO és invocat** per `RedsysCoursePaymentIntentService`. En particular, després de convertir una denegació en TIPUS 0/1, no es pot deduir acreditació documental només de `VALID_DESC=1`. Integració d'aquest lector sota locks/ordre del checkout és responsabilitat #996, no implementar una segona via fiscal aquí.

## Barreres estàtiques executades en aquesta sessió

- **PASS de contracte WEB/INTRANET**: `check-uc116-channel-cutover.cjs` sobre les **12 fonts exactes** de GitHub: `ok=true`, 0 errors. Execució de la funció pura en V8 amb lectures de GitHub, no invocació del CLI Node ni prova d'entorn.
- **PASS estàtic de dependències PAY**: 35/35 rutes requerides pel `Uc116ReleaseManifestGuard` presents a la branca de composició.
- **FAIL de preparació de release**: manifest original `sif/config/pay-domain-deployment.json` blob `ec313701ccb289f3f2db05cade8525830b56fbe8` declara 908 `sifFiles` i **no inclou cap de les 35 rutes**. Manifest propietat #1060; no se sobreescriu aquí.
- **FAIL de wiring de pagament**: `RedsysCoursePaymentIntentService` no invoca `DiscountEvidenceCheckoutProvenanceReader`. Nou inspector read-only `sif/scripts/inspect-uc116-checkout-wiring.cjs` i 8 proves sintètiques per impedir fals GO; coordinat amb #996.
- **NO EXECUTAT en aquesta composició**: runners PHP complets, PDO/MySQL/ACID, proves unitàries amb el repo complet local, HTTP-HMAC real, cookies/CSRF/navegador, callbacks Redsys, SMTP, copies/backup/retenció i E2E DEV/PRE/PROD. Els PASS locals anteriors de PRs separades no es transfereixen automàticament a aquest SHA. GitHub Actions no és evidència PASS (jobs sense passos i logs indisponibles en revisions anteriors).

## Configuració i dades per a una fase posterior expressament autoritzada

- WEB: esquema amb `uc107_enrollment_receipt`, `uc107_confirmation_reissue_audit`, `discount_documentary_projection`, `discount_documentary_acceptance`, totes InnoDB i amb contracte de columnes/FKs contrastat; DDL WEB 000116/000117 **no aplicats aquí**.
- PAY/SIF: `discount_validation`, `discount_evidence`, work, grants i holds; migració SIF 000116 **no aplicada**; root privat fora DocumentRoot, MIME/hash, cap URL pública, còpies legades restringides. Verificar connexió WEB de lectura i escriptor segregats segons l'operació, sense credencials al Git.
- Secrets HMAC/actors/roles, `SIF_ENV`, flags UC116 (upload, projector, Secretaria, avisos, reemissió i purga) **OFF** fins a autorització; grants amb caducitat i scope, no per simple rol.
- Release: #1060 ha de coordinar 35 paths PAY, amb 12 paths mínims WEB/INTRANET i flux UC107 V2; #996 ha de connectar la procedència SIF al propietari del checkout.
- E2E finals: pendent→no cobrar; upload fallit/replay/canvi de fitxer; aprovació→projecció→cobrament vàlid; denegació→AP si elegible/ordinària→acceptació privada→cobrament; tancament de sessió, reemissió V2, CSRF, doble decisió, bytes manipulats, orfes, reintents de SMTP i retenció real. Cap d'aquestes proves s'afirma superada en hosting.

**RESULTAT:** composició del codi en branca i documentació; **UC-116 NO ACABADA**, sense main, sense deploy, sense DDL, sense activació de flags, sense grants, sense correu i sense esborrar dades.

### Addenda de proves de contracte Node executades

Amb les dues còpies locals exactes dels blobs Git publicats `ad7bc1fbdb6b20520c9d55d3ec11de70bbf1f6e6` (`web/scripts/check-uc116-channel-cutover.cjs`) i `a557b400805da48aa4bc185c7e43380eea973fd4` (`web/tests/uc116_channel_cutover_contract.test.cjs`), `git hash-object` local coincideix amb els dos SHA de la branca i s'han executat:

- `node --check` dels dos fitxers: **PASS**.
- `node web/tests/uc116_channel_cutover_contract.test.cjs`: **18/18 PASS**, Node 22.16.0, casos sintètics purs.

**Aquesta verificació no inclou tots els altres fitxers de la release, ni executa la CLI sobre el checkout compost complet.** Es preserva separat el PASS estàtic de 12 rutes reals via lectura GitHub. No s'alteren les proves d'entorn ajornades, ni es considera CI verd.

---

## Addenda de reconciliació de checkout i release (17/10/2026)

**SUPERADA PARCIALMENT PER AQUESTA ADDENDA** la fotografia anterior de la mateixa PR que deia «35 rutes absents al manifest», «no hi ha crida a `DiscountEvidenceCheckoutProvenanceReader`», «cal connectar el checkout» i «el preflight de release falla». Eren constatacions correctes dels HEAD anteriors, no s'esborren. **La UC continua NO-GO d'entorn i no integrada a main.**

### Codi efectivament compost

- **PR #996 (propietària):** nou `DiscountEvidenceCheckoutProvenanceGuard.php` blob `3e199b6fbe63692209a8f8608b2c32f49e75116e`, test de 33 escenaris `5e44f15993069f1ec38fb112a5dde32560dd703a`, i adaptació de `RedsysCoursePaymentIntentService` blob `7c6a287268362e550a429fd50e189ae34827bb55`. La crida a `verify` apareix tant abans d'estadificar com **una segona vegada sota `lockAndAssertUnclaimed` i la transacció SIF**; el mètode intern `create` i el wrapper `createForPayCheckout` comparteixen el camí. No elimina les barreres de saldo, UC019/UC020, UC004 ni els locks originals. Una matrícula 5–8 sense operació `UC116_DOC` falla tancat, inclòs `VALID_DESC=1` antic, i requereix reconciliació/migració controlada si hi havia aprovacions legacy legítimes.
- **PR #1060 (propietària de l'AP i manifest):** `PrismaStudentCourseCheckoutService` comprova la procedència **dins la seva pròpia transacció SIF**, després del lock acadèmic i abans del nou DS_ORDER, incloent tipus 1 reclassificat; llegeix ara `PAGAMENT` al snapshot. En aquesta PR #1098 s'ha fet l'adaptació equivalent **sobre el codi actual de main**, no una substitució whole-file de la branca UC019 més antiga; blob resultant `a13b4367e1ce4ac15c7ca38256e2b12e1e0ada48`. La classe compartida Guard és el **mateix blob**, no una implementació alternativa.
- **PR #1086 (propietària del lector):** `DiscountEvidenceCheckoutProvenanceReader.php` blob `e04323e816d9f22e4fce28626c025c8987d7419a`, lectures WEB `FOR SHARE` amb compte de només lectura, transaccions explícites de preflight i relectura de SIF REVIEW/evidència/projecció/acceptació. `Uc116ReleaseManifestGuard` actualitzat a **41** paths, blob `7ace5cd9fc19d3d096d48d273451b027cdf01ef3`; runner de 41 paths actualitzat, blob `e3637f77c039dc7006ec85456194d89fd3844adc`.
- **Manifest PAY:** #1060 el porta amb **950** entrades, inclosa una entrada UC019 pròpia del seu front. La composició #1098 conserva el manifest de `main` i afegeix només les **41** rutes UC116, **949** entrades, blob `8346141e639bc1c96ea116c1f76b263d5ce32f75`. No fer overwrite cegament quan s'integrin les dues PR: reconciliar per conjunt de rutes. El resultat actual és **41/41** requerides presents físicament i declarades, **cap nova ruta SIF fora del manifest**.
- Inspector executat sobre el codi publicat de la composició: `sif/scripts/inspect-uc116-checkout-wiring.cjs` revisa ara tant el curs com AP, els locks, el Guard, Reader i policy; **5/5 fonts presentes, 0 findings**. Runner sintètic `sif/tests/uc116_checkout_wiring_contract.test.cjs`: **12/12 PASS** executat sobre els blobs amb motor V8, no és execució CLI Node ni MySQL.

### Tests separats

| Verificació | Resultat i límit |
|---|---|
| `php -l` del guard i runner fake PDO de #996 exactes | **PASS** en PHP 8.4.24. SHA local `git hash-object` idèntic a GitHub: guard `3e199b...`, runner `5e44f...` |
| `php sif/tests/run-uc116-checkout-provenance-gate-fakepdo.php` | **33/33 PASS** PHP 8.4.24 amb PDO simulat (cap connexió externa, ni SIF/WEB real) |
| Inspector checkout sobre 5 blobs actuals | **PASS** estàtic, `ok=true`, cap findings |
| 12 proves sintètiques de l'inspector | **12/12 PASS** en V8 aïllat, no subprocess Node |
| Cobertura PAY de totes les rutes SIF noves | **PASS estàtic:** 41/41 declarades i presents; total 949 entrades en composició |
| Scripts de release PHP, totes les suites PHP de la composició, MySQL/ACID | **NO EXECUTAT en aquesta passada**, no atribuir proves antigues a aquest HEAD |
| HTTP-HMAC/certificats, CSRF/portal, SMTP, Redsys/AEAT i E2E DEV/PRE/PROD | **NO EXECUTAT**, ajornat expressament |

### Condicions abans del GO

El nou guard de checkout realitza un preflight i una relectura **amb lock SIF** abans d'estadificar. Aquestes comprovacions no fan que WEB i SIF comparteixin una única transacció global; cal verificar amb MySQL real les regles d'aïllament, ordre de locks SIF→WEB, privilegis `FOR SHARE` del compte lector, conciliació d'ACK i callbacks concurrents. La persistència de `PAGAMENT`, la factura i la prova de retenció no es certifiquen per un fake PDO.

Requerim també revisar com es tractaran els **tipus 5–8 històrics validats** que no tinguin `UC116_DOC`: el nou codi els bloqueja deliberadament, no els transforma ni els inventa evidència. Les decisions de prova mínima 5–8, repartiment dels rols i retenció/final de mes continuen pendents, com també l'aplicació DDL, grants/config HMAC i la protecció física dels documents/còpies legacy. No s'ha aplicat res a DEV/PRE/PROD.

**Estat final:** codi candidat de WEB/SIF/INTRANET compost, controls de contracte i inventari tancats a la branca; pendent verificació real, resolució de decisions i integració autoritzada. No merge, FTP, desplegament, DDL, secrets, flags, cron o missatgeria.

---

## Addenda 17/10/2026 · Custòdia, confirmació i purga recuperable (sense activació)

**Revisió sobre `main@c0f89f37e07c8784fd18b080a992276b56eab98a`**, que ha avançat des de la baseline anterior. Aquesta addenda descriu la composició de #1098 i manté explícit que cap PR, incloses #972/#1075/#1086, està fusionada per aquests canvis. No es fa rebase, merge, desplegament, cap execució DDL ni crides al hosting.

### Correccions implementades i propietaris originals

1. **#1075 — confirmació WEB després de denegació.** `DiscountEvidenceAcceptancePreflight` rellegeix hash de contingut, estat `READY` o `DELETED`, data i prova de supressió. `READY` requereix absència de marcadors de supressió i exactament una versió viva; `DELETED` requereix zero versions vives, el registre `discount_evidence_work` amb `WORK_KIND=ERASURE`, `STATUS=DONE`, `UUID_VALIDATION/UUID_EVIDENCE` coincidents, data de completament exacta i SHA-256 que coincideixi amb el hash de prova derivat del journal. No es considera una marca `DELETED` sense work durable una decisió confirmada. Test fake PDO ampliat, fitxers publicats al mateix front i compostos aquí.
2. **#1086 — procedència en checkout.** `DiscountEvidenceCheckoutProvenanceReader` comprova 1 versió viva en `READY`, cap versió viva en `DELETED`, i carrega el work `ERASURE` si hi ha supressió. `DiscountEvidenceCheckoutProvenancePolicy` exigeix el work `DONE` vinculat al document, hash i instant exacte de supressió, també quan el descompte denegat s'ha reclassificat a tipus 0/1. Proves pures de variació i absència de work adaptades; cap cobrament ni facturació executats.
3. **#1075 — administració de grants de purga.** `DiscountEvidenceGrantAdminService` accepta l'acció `PURGE_EVIDENCE` **només per casos manualment resolts**, amb rol/actor explícits en `SIF_UC116_ROLES_BY_ACTION_JSON`, expedient amb document `READY`, grant individual amb caducitat, `--apply` i flags operatius separats. Els permisos `READ_EVIDENCE` i `DECIDE_DISCOUNT` continuen limitats a `PENDING`. No s'ha concedit ni definit cap rol concret; la matriu continua **PENDENT DE DECISIÓ**.
4. **#972 — purga.** `DiscountEvidencePurgeService` exigeix un únic work `REVIEW` del document, amb ACK final `PROJECTED` per `APPROVED` o `AWAITING_RECONFIRMATION` per `REJECTED` abans de cap esborrat físic. No es pot avançar la supressió mentre `PENDING_PROJECTION` o amb un work d'una altra versió. La seqüència de journal `ERASURE PREPARED` → unlink verificat → `DONE` es conserva. Test del lifecycle i fake PDO adaptats, preservant reintents i recuperació després de crash.

**SUPERADA PARCIALMENT** la interpretació antiga «purgar qualsevol validació resolta al venciment»: també cal ACK comercial terminal i grant explícit per actor. No canvia la decisió de tres mesos ni se'n fixa unilateralment la interpretació de final de mes. El càlcul ambigu manté `DELETE_AFTER=NULL` i bloqueja la purga.

### Proves i classificació

- **PASS executat en aquesta sessió:** comprovació V8 de la suite JS `uc116_checkout_wiring_contract.test.cjs`: **13/13** assertions sintètiques; verificació estàtica de font que consten els controls d'erasure, relectura i rol, i manifest de **41/41** fitxers requerits inclosos a les 949 entrades SIF de la candidata, sense duplicats.
- **Publicats però NO EXECUTATS en aquesta sessió:** PHP fake PDO de l'acceptació/revisió, `run-uc116-checkout-provenance-pure.php`, `run-uc116-secretary-grants-fakepdo.php`, `run-uc116-lifecycle-fakepdo.php`, els lints PHP exactes dels últims commits i les suites agregades. Aquestes són les verificacions locals immediates abans de considerar les garanties comprovades sobre el HEAD; el workflow offline s'ha actualitzat, però **CI no està acreditat com a PASS**.
- **Ajornades expressament:** MySQL real, proves d'aïllament/ACID, HTTP-HMAC/TLS, sessió/CSRF de navegador, SMTP, Redsys, AEAT, filesystem/backup del hosting i E2E de DEV/PRE. **NO EXECUTADES**, no es presumeix el resultat.

### Decisions i configuració encara necessàries

La política mínima documental dels TIPUS_DESC 5–8, la matriu nominal de permisos de Secretaria/Gestió/Facturació i el rol d'operació de purga, el còmput exacte dels tres mesos en dates de final de mes, les còpies/supressió de fitxers legacy i el tractament de matrícules històriques 5–8 sense `UC116_DOC` continuen pendents. No s'aproven amb aquesta implementació. Abans del GO: recursos privats fora DocumentRoot, migracions addicionals WEB/SIF revisades, configuració HMAC/actors/grants/flags OFF per defecte i totes les proves finals autoritzades.

**Conclusió:** codi més complet i coherent en branques i composició; UC-116 encara **NO-GO**, sense cap merge, desplegament, DDL, flags, grants reals, correus o cron.
