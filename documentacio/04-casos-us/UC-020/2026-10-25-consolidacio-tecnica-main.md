# UC-020/020a/020b/020c/020d · Consolidació tècnica sobre main

**Última implementació 26/10/2026:** [binder i outbox connectats, dossier 63](../UC-020b/63-binder-i-outbox-connectats-2026-10-26.md), codi `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`. 43 runners documentals, fàbrica real/BD simulades 59 controls, Node27/UI46 i lint15 PASS. La connexió HTTP d'outbox i del binder ja existeix; provider/emissor, grants, plantilla i contracte provisional→checkout continuen condicionats. Retenció UC116 de tres mesos ja acordada; precisions pendents al dossier. Cap actuació operativa.

**Continuació 26/10/2026:** [dossier 62, main reconciliat i respostes finals](../UC-020b/62-reconciliacio-main-i-respostes-finals-2026-10-26.md). Base entrant `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`, incorporada només a la branca de treball, i codi nou `9d3280777fefc8065ffdc558cec06307c969e619`. Aquest document conserva la fotografia del primer tall; no descriu el head actual de #1317. Proves actuals: 42 runners documentals, 27 Node; reconciliació 16 runners/preview66/saldo67. Pendents privats i d'entorn detallats al dossier nou, sense nova aprovació ni merge a main.

Data local: 25/10/2026 (Europe/Madrid). **Candidat per revisar i integrar; sense merge ni desplegament.**

## Referències immobilitzades abans dels canvis

| Font | SHA HEAD real consultat |
| --- | --- |
| main | `175bb506144a2b13223f310a83e5a79e8eb4536f` |
| #1306 WEB/SIF | `386f5b357eb4e3cdd6ad6e9f4f0a1d1cc18e052f` |
| #973 documental | `964826292b27f7c3e989a5d1dbd533c729ae760c` |
| #963 preview | `cbabaa3d10c30be4e70b32dcc460872098e84fce` |
| #1156 historial WEB | `8cb306089d8b4476172d1a5b325287c3265eff58` |
| #1162 PDO/històric SIF | `bb73e3e330c904f2614a8deb45179236418a817c` |
| #1292 auditoria | `5d960c4dfee07c889afe6f91632eac177f4a9323` |

**Commit de codi consolidat:** `f1875b34bd0a11634279fd6c1ee5a2e130537711`, branca `integration/uc020-complete-20261025`. El commit posterior només afegeix aquesta traça i evidència. `main` reconsultat després de preparar el candidat continua al SHA de la taula.

Consultats AGENTS, README de repositori/canals, registre canònic, protocol, fitxes UC-020 i UC-020c/d, dossier/README UC-020b, PR i discussions #973/#1306/#1292 i issue #1304 amb comentaris. Regles aplicables: `DEC-UC020-FALLBACK-2026-10-16-01`, `DEC-UC020C-2026-10-17-02` i contracte UC107 V2. **Cap nova aprovació d'elegibilitat, retenció, consentiment, permisos o fiscalitat.**

## Consolidació executable

La base és main, amb selecció dels fitxers canviats de les PR propietàries; no s'ha fusionat cap història divergent. #973 conté moltes versions antigues d'altres UC: **no s'han portat** aquests deltes. No s'ha tocat `original/` ni `codi-drive/`.

- #1306: 12 serveis/repositoris SIF de #1162, policy AP i historial/tarifa amb PDO fail-closed; dos lectors WEB de #1156; preview tècnic 503 neutre, POST i proves.
- #973: matrícula provisional, staging HMAC, expedient UC116/Secretaria, binder d'import, journal de reconfirmació, WEB CAS/rebut immutable, finalitzador SIF, coordinador i recuperació/outbox. UI reconciliada amb els dos POST, confirmació UC107 i protecció MIME UC116 de main.
- `enviarInscripcio.php`: main més dues insercions de guard/admissió UC020b (35 línies); cap writer fiscal antic restaurat. `CourseRegistrationPriceGuard.php` i les peces UC107, promocions ACUM0/1 i UC116 de main es preserven. **49 paths protegits byte-idèntics**: inventari a `provenance.json`.
- Manifest PAY/WEB: 40 entrades de dependències revisades afegides; es conserva el conjunt de main, sense provider privat, secrets ni configuració activa. Les migracions són fitxers versionats, **no executats**.

La [procedència completa per fitxer i blob](../../05-proves-i-evidencies/UC-020/2026-10-25-consolidacio/provenance.json) identifica cada origen, candidat i diferència respecte de main. Els dossiers copiats mantenen les seves fotografies històriques; els seus «NO EXECUTAT» queden superats **només per les ordres i SHA acreditats en aquest tall**, sense reescriure la història.

## Correccions addicionals reproduïdes

Tots els SHA següents són **Git blobs**, dins el commit de codi indicat.

| Fitxer | Blob final | Defecte i prova real |
| --- | --- | --- |
| `web/js1619773569/mostrarInscripcions.min.js` | `88f4d3ea2f499b8d6e7e37af91fd481f8240038a` | Faltava coma després del primer POST, tant a #973 com #1306: Node retornava SyntaxError. `node --check` i compilació completa amb `vm.Script` passen. |
| `sif/tests/run-uc020b-offline-suite.php` | `9b14f2916a9bb785fdf5f6f13218d3796b4d3d2f` | Evita bloqueig de dos pipes, captura stderr privat amb neteja i diagnòstic limitat; incorpora mock cURL amb aïllament. Suite final **39/39**, selftest 150 KB stdout + 150 KB stderr **7/7**. |
| `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php` | `e6d3c491a4e5416d05608c01f8ec786199b4cf35` | El fake no implementava SQLSTATE i no reconeixia SQL amb salts de línia: fatal reproduït. Modela `00000` i normalitza espais, sense canviar SQL productiu. **49/49 PASS**. |
| `intranet/tests/uc020b-secretaria-page-static.php` | `3c9fa049cb0d646292ca097cd5ee92b0d686034e` | Contracte antic no reconeixia el binding reforçat request+intent; ara verifica el contracte vigent. **40/40 PASS**; JS real de resolució **22/22**. |
| `sif/tests/run-uc020b-intake-surface-static.php` | `c081af8756aebcf0d55b8281f6082a0c8aee5ca5` | Strings interpolaven `$decode`/`$action`: warnings i fals FAIL. Literals escapats: **29/29 PASS**. |
| `web/tests/uc020b_pending_enrollment_writer_fakepdo.php` | `dfbddea78b9c7ecb3b392ddeca1c17341b85a9fd` | La fixture TIPUS8 encara seleccionava TIPUS5 i fallava abans del catàleg. Fixture coherent manté l'esperat 503 i verifica cap alta: **45/45 PASS**. |
| `web/tests/uc020_ap_fallback_validate_simulated_test.php` | `0c6217a31371e5af7c6272f0d2e4492c6baedc01` | El fake només reconeixia SELECT antic; ara modela IMPORT/DATAI/DATAF de main. Fatal reproduït, després **16/16 PASS** amb guard real. |
| `web/tests/uc020b_web_stage_curl_failclosed_pure.php` | `83c26696a54416f73f8e19fbffb916f9fd3b6536` | PHP amb cURL estàtic conserva extensió amb `-n`; el mock es negava a executar. Els runners desactiven les cinc funcions natives al fill; el test comprova que no existeixen abans de definir doubles i conserva constants si ja existeixen. **15/15 PASS**, sense xarxa. |
| `web/tests/run-uc020b-web-stage-offline.php` | `05fd8450e49386362a6c33033791279a7e791ddf` | Aïllament cURL natiu només al subprocess del mock. **2/2 runners**, HMAC **32/32** i cURL **15/15**. |
| `sif/config/pay-domain-deployment.json` | `eceec84851f5425ec162c1e4aa5b97a21b614068` | Dependències UC020b absents del paquet declarat: 40 entrades afegides. Nou contracte sintaxi/manifest **39/39 PASS**. Cap paquet desplegat. |

## Execució de desenvolupament

PHP CLI **8.4.27**, Node **24.19.0**, checkout complet del commit indicat. PHP en contenidor amb `--network none`, `SIF_ENV=test`, sense DSN/credencials de negoci, cap MySQL iniciat. Els canvis d'entorn dins dels tests són locals a processos sintètics; **cap flag operativa activada**.

| Ordre/grup | Resultat |
| --- | --- |
| `php sif/tests/run-uc020-integration-offline-suite.php` | **16 runners PASS / 0 FAIL**, incloent preview **66/66** i propietats de saldo **4000/4000**. |
| `php sif/tests/run-uc020b-offline-suite.php` | Inicial **34 PASS / 4 FAIL**, final **39 PASS / 0 FAIL**, després de les correccions de fixtures i runner. |
| `php web/tests/run-uc020b-web-stage-offline.php` | **2 PASS / 0 FAIL**, 47 comprovacions HMAC/cURL; també incloses a la suite documental, **no sumar-les dues vegades**. |
| `php sif/tests/uc020_offline_runner_selftest.php` i `uc020b_offline_runner_selftest.php` | **7/7 + 7/7 PASS**, fault injection de fills, no negoci. |
| `php web/tests/run-uc020d-pure.php` | **20 runners**, **454 PASS / 0 FAIL**. |
| 3 runners WEB UC020c + 6 SIF Offline/Uc020c* | **9 runners PASS**, **4419 comprovacions** de seqüència ACUM0/1, claim, parella immutable, lectura i projecció fiscal sintètica. |
| 4 regressions UC107 mutex/raw/interleaving/master-key | **115 PASS / 0 FAIL**, fitxers de main intocats. |
| 4 regressions UC116 documental/provenance/release | **120 + 45 + 82 + 8 PASS**, fitxers de main intocats. |
| Guard AP simulat | Inicial fatal per fake SQL obsolet, després **16/16 PASS**. |
| 26 runners Node UC020 preexistents/importats | **26/26 PASS** natius, fonts/DOM/HTTP sintètics segons cada runner; no navegador/HTTP reals. |
| Nou `node web/tests/uc020_consolidated_runtime_contract.test.cjs` | **39 PASS**; compilació de tot el JS i dependències del manifest. |
| Lint PHP | **149/149 PASS**, tots els PHP del delta: `lint-final.log`. |

Logs inicials i finals, inclosos els FAIL, al [directori d'evidència](../../05-proves-i-evidencies/UC-020/2026-10-25-consolidacio/). Les proves pures no acrediten MySQL, locks reals, HTTP, Redsys o fiscalitat.

## Recorregut i límits reals

1. WEB comprova selecció/tarifa, conserva matrícula provisional **IDPAG=0**, sense plaça, pagament, factura ni document privat al preview. Stage signat només confirma `PENDING_VALIDATION`; request/receipt i operació són idempotents.
2. Secretaria usa sessió/CSRF i HMAC; el cas requereix grant vigent específic. Preview i download es vinculen per hash/MIME/mida. REVIEW durable i evidència READY/RESTRICTED precedeixen l'import aprovat.
3. Reconfirmació vincula actor, request de negoci i oferta fresca. WEB CAS + rebut immutable precedeixen finalització SIF; COMMIT incert es reconcilia per clau estable. El coordinador no repeteix CAS en `reconcile`; `reconcile-notification` és independent després de DONE.
4. Els guards de pagament de main **ja existeixen** i passen regressions UC116. No s'ha restaurat #996 ni sobreescrit UC116. El provider privat ha de demostrar el fence abans del CAS i del finalitzador, també durant READY_FOR_WEB i WEB_APPLIED_AWAITING_SIF.

**No confondre aquest circuit provisional amb una alta acadèmica/checkout ja habilitats.** El nou stager treballa amb `SOURCE_TYPE=INSCRIPCIO` i IDPAG zero; el lector UC116 de checkout actual demana procedència `UC116_DOC`. No es canvia l'origen ni s'inventa IDPAG per forçar-lo al worker UC116. Aquesta qualificació del pas al checkout i de la reserva acadèmica s'ha de resoldre amb el contracte aprovat abans d'activar el recorregut; **no és un E2E superat ni un simple canvi de flag**.

## Únics pendents que aquest tall no pot acreditar o decidir

### Decisions / adaptació privada condicionada

- Revalidació de l'elegibilitat/prova mínima/exclusions/data efectiva per TIPUS5–8; les categories d'origen ja estan identificades i `TOTS` ja està suportat amb tarifa vigent. No falta inventar categories ni preus.
- Custòdia/retenció, autorització per cas i mapa de rols/grants revocables, segons #1304. No equiparar rol global a accés documental.
- Emissor autenticat del consentiment i les **set closures privades** exigides per `SensitiveDiscountProjectionServiceFactory`: authorize_case, no_economic_effects, resolve_quote, verify_fresh_quote, verify_consent, payment_fence, resolve_fresh_proposal. La infraestructura i els contractes estan implementats/provats; el provider autoritzat **no existeix en Git ni es dona per completat**. La seva adaptació, especialment fence de tots els canals i qualificació provisional→checkout, continua condicionada al contracte aprovat. No classificar-ho només com una prova d'entorn.
- Text neutre/plantilla de notificació i validació fiscal pendent. L'outbox està implementat i provat, injectable al coordinador; la fàbrica de l'endpoint encara no injecta cap servei de notificació sense aquesta política. No declarar enviament ni encolat operatiu.

### Validació física d'entorn (no executada)

- MySQL 8: motors InnoDB efectius, esquema/triggers/grants, dues sessions, locks/CAS i recuperació de COMMIT real. Cap DDL executat.
- HTTP/CSRF/HMAC/TLS reals, navegador WEB/Secretaria i reintents sintètics a DEV/PRE; SOAP Carnet Jove amb el proveïdor.
- Matriu de tots els canals/treballadors que poden cobrar, continuïtat de bloqueig durant projecció i pas qualificat al checkout; Redsys sandbox, PAY/SIF/fraccions, SMTP sink, factura PDF/QR/AEAT i E2E.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** candidat al SHA de codi. **PROVAT:** bateries de desenvolupament anteriors. **VERIFICAT EN ENTORN / DESPLEGAT:** no. **main:** intacte. La PR és revisable; no certifica el tancament global de les cinc UC ni autoritza merge, DDL, flags o FTP.
