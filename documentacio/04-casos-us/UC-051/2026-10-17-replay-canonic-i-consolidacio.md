# UC-051 — Replay de REVIEW canònic, reconciliació de fronts i tancament de codi propi

**Revisió nova del 17/10/2026.** Repositori `orgmeriemprismacat-del/verifactu`; tall nou de `main@89859625f94629c56d83649cf7c62358a962f22d`. La PR propietària és [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968). **Cap merge a main, deploy, FTP, DDL, flags ni dades reals** en aquest lot.

## Regla preexistent que es preserva

La [DEC-REDSYS-2026-10-12-01](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md) i l'ampliació **DEC-REDSYS-REVIEW-FIRST-2026-10-12-01** ordenen conservar el callback signat tardà en REVIEW, sense feina fiscal nova; un replay idèntic no ha de generar una nova incidència. Aquesta continuació **no aprova cap criteri fiscal, de devolució ni de conciliació automàtica nou**. Protocol DEC-GOV-2026-10-11-01 i decisions de fraccionament 01/05 vigents.

## Defecte identificat i correcció publicada

Traça original del defecte: [comentari a #968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968#issuecomment-6217438125). `RedsysCallbackService::receiveAuthorizedCallback` crea **en la transacció de notificació REVIEW** la incidència `REDSYS_CALLBACK_LATE_AUTHORIZED` amb clau `INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:<DS_ORDER>`. Quan el callback marca després `redsys_signed_callback_evidence.STATUS=REVIEW_REQUIRED`, el següent replay signat entrava a `RedsysSignedCallbackReviewService::quarantine` i buscava exclusivament `REDSYS_SIGNED_REVIEW|<DS_ORDER>|<hash-prefix>`, creant una **segona incidència**, malgrat que el primer incident encara existia.

**Solució en la mateixa PR #968:** `sif/src/Service/RedsysSignedCallbackReviewService.php` (commit `fbfff98372177c2f238e7908298d284f1d939202`, blob `14e98d9f262d1111ee537e4f27583c0ee9e58078`) conserva el commit independent de `REVIEW_REQUIRED`; abans de crear una incidència genèrica en un replay `SIGNED_EVIDENCE_REVIEW_REQUIRED`, rellegeix `redsys_notifications` per `DS_ORDER` exacte (`BINARY`), `STATUS=REVIEW`, resposta bancària autoritzada, `SIGNATURE_VALID=1` i `PAYLOAD_HASH` idèntic. Si existeix la incidència canònica `REDSYS_CALLBACK_LATE_AUTHORIZED` amb identitat i detalls coherents, **la reutilitza sense crear ni modificar cap incidència**. La discrepància d'identitat falla tancada.

Si manca la incidència canònica, la via genèrica continua creant una incidència de revisió sense encolar ni liquidar res. Si la incidència genèrica ja existia, se'n preserva el motiu, l'assignació i el lifecycle. Les claus retirades `HMAC_SHA256_V1` conserven la quarantena separada; no es reactiven. Aquesta solució no esborra incidències antigues duplicades, no reobre resoltes i no restableix un callback antic.

## Recorregut i fronteres

1. **Redsys → PAY:** `POST /api/redsys/callback.php`; MAC/merchant, import, divisa, terminal, tipus i ordre es comproven abans de la custòdia fiable.
2. **Custòdia:** `RedsysOrderCriticalSection` serialitza per `DS_ORDER`. `RedsysSignedCallbackEvidenceRepository` registra el payload signat en transacció independent.
3. **Classificació:** `RedsysCallbackService` i `RedsysNotificationRepository`. Autorització primera `PENDING` vigent → `VALIDATED` i un job; denegació → `ERROR` sense job; caducada/no pendent → `REVIEW`, intent i incidència, sense job. Duplicat equivalent → consulta del job existent, mai segon enqueue; contradicció/intenció desconeguda → quarantena independent.
4. **Recuperació:** `RedsysSignedCallbackReviewService` conserva la marca durable, reconeix la incidència canònica en el replay tardà, o repara la incidència genèrica quan falta. Errors de consulta o identitat → error sanititzat, sense settlement.
5. **Consumidors:** cua `redsys_callback_queue` i worker `process-redsys-callback-queue.php`, guard de journal i handlers CURS/PACK/GRUP/REGAL/USOC/deute. Només els serveis econòmics posteriors poden crear `factura`, `payment_transaction`, `payment_allocation`, `fact_rels`, projecció WEB i outbox; el receptor NO ho acredita per si sol. Emails, PDF/QR i AEAT són fronteres d'altres UC.

El guard de la via genèrica de creació d'intents, també a #968, només permet `PACK` i `WITHDRAWN_COURSE_DEBT` sota els seus controls propis; CURS/USOC_ALUMNE/GRUP/REGAL requereixen els endpoints dedicats, amb 422 abans de crear un intent genèric.

## Traçabilitat i classificació del codi

| Fitxer/conjunt | Estat a main del tall | Estat d'aquest lot |
| --- | --- | --- |
| `sif/src/Service/RedsysCallbackService.php`, validador MAC, repositoris d'evidència/notificació/intent, lock `DS_ORDER` | Integrat | Ja consolidat; no substituït |
| `sif/src/Service/RedsysCallbackWorker.php` i scripts de diagnòstics #994/#919 | **Integrat ara a main** | Propietat aliena preservada; nous SHA posteriors als dossiers del 16/10 |
| `sif/public/api/redsys/callback.php`, `sif/public/api/redsys/intents/create.php`, guard de fonts i servei de quarantena | No integrats | Implementació propietària en PR #968, correcció de replay afegida |
| Runners offline i `Integration/RedsysSignedCallbackReviewServiceTest.php` | No integrats | Regressió nova i Integration preparada en PR #968 |
| `web/SifRedsysCourseIntentClient.php` / `web/realitzaPagamentAutomatic.php` | Adaptats en main | Sense còpia del legacy; cutover encara s'ha de provar |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` i `original/web/realitzaPagamentAutomatic.php` | Referències immutables | No promocionar l'emissió fiscal i correus antics |
| Dossier [#917](2026-10-15-auditoria-callback-redsys.md) | Només en branca #917 | Antecedent revisat i incorporat selectivament a #968, amb procedència |

**Fronts reconsiderats:** #994 i #919 consten ja fusionats al tall `main@89859625`; #902 també fusionada. **#852 i #976 continuen obertes** i no es consideren implementació integrada. La manca de solapament directe de paths entre #968 i els 306 commits nous de main NO equival per si sola a E2E: cal compondre la branca sobre main i validar dependències abans de fusionar.

## Proves executades i ajornades

**PASS real local, PHP 8.4.24, sense servidor ni dades:** `php sif/tests/run-uc051-canonical-review-replay-no-db.php`: **15/15** amb servei productiu byte-identic al blob `14e98d9`, PDO i dependències simulats. Casos: primer i segon replay canònic, preservació del lifecycle, commit independent, hash/estat/resposta/validació incoherents, reparació de manca d'incidència, identitat corrupta, clau retirada, error de consulta/marcador i transacció anidada. `php -l` servei i runner: PASS. Guard genèric aïllat: 8/8 PASS. **No és MySQL, MAC signat real ni endpoint HTTP.**

El nou runner està integrat al llançador `sif/tests/run-uc051-offline.php`, que passa de 6 a 7 subprocessos. L'anterior bateria completa de 6 runners i les 3 Integration existents estan acreditades només al cap històric de #968: **no se n'hereta un PASS al nou head sense execució**. S'afegeix prova MySQL al `RedsysSignedCallbackReviewServiceTest` per exigir una sola incidència canònica amb journal en REVIEW_REQUIRED, sense job, pagament ni factura.

**NO EXECUTAT per dependència d'entorn expressament diferida:** suite MySQL que reinicialitza `sif_test*` (no hi ha `pdo_mysql` disponible), HTTP/HMAC real, dues sessions/concurrència, Redsys sandbox, dues `DS_ORDER`, fraccions/factura prèvia, WEB/PAY, outbox/SMTP, PDF/QR, XML/AEAT i hosting. CI remota no acredita una suite PASS; els runs revisats del head antic constaven `failure` amb jobs sense passos. Aquestes validacions no es substitueixen amb dades fictícies de resultats.

## Criteri de finalització

**Codi propi del receptor i regressió del replay:** implementats en #968. **Codi integrat en main, proves MySQL/E2E i configuració d'entorn:** no acreditats. Pendents de codi aliens: revisar el contracte i composició de #976 i les variants multireceptor dependents de #852 sense implementar-los aquí. Pendents operatius: revisió bancària d'una captura anòmala, drenatge V1/legacy, permisos, host, claus i polítiques d'activació. No executar devolució automàtica ni alterar una factura ja emesa.

La qualificació antiga «replay REVIEW crea una nova incidència genèrica» queda **SUPERADA PER aquesta correcció**, només en la candidata fins que es pugui integrar. Conservem els talls, els informes i els FAIL històrics per traçabilitat. **NO-GO d'explotació fins a integració expressa i evidència d'entorn.**


## Reconciliació executada i CI preparada (continuació del 17/10)

- Nou tall confirmat: `main@62939a416fcce1029a1275879a18b01fcc55bc5b`. Inclou la integració addicional del nucli GRUP en el seu front, sense tocar els fitxers de #968.
- Reconciliació **sense merge a main**: commit `efbff8fda104d62d62e2f79aa038f3002a808f01`, pare exacte `62939a416fcce1029a1275879a18b01fcc55bc5b`. S'hi han incorporat **24 paths propis**, contrastats amb 298 paths de canvis de main, **cap solapament**. La PR #968 és ara 1 commit per davant del tall, 0 darrere, abans de les continuacions de CI/documentació.
- Head anterior preservat a `archive/uc051-before-main-refresh-c2031038-20261017` (`c20310384b0c942477b52c89678f6bbd914cd9ba`). El diff de l'actual candidata manté els blobs exactes de servei i runner provats localment: `14e98d9` i `5adc103`.
- Nou workflow `.github/workflows/uc051-callback-offline.yml`: lint dels executables i tests UC-051, i `php sif/tests/run-uc051-offline.php` en PHP 8.2/8.4, sense secrets ni MySQL. **Preparat en branca; cap resultat de GitHub Actions atribuït com PASS sense passos executats.**
- Les tres proves SQL anteriors i la nova prova de replay canònic queden connectades al runner `run-redsys-callback-review-tests.php`, però **no s'executen** en una BD sense autorització; `TestDatabase::fresh()` reinicialitza el seu esquema de test dedicat.

**SUPERADA PARCIALMENT** la fotografia inicial del 16/10 sobre base `ac7ca979`; la seva evidència històrica no s'elimina i no s'extrapola a la composició nova. La integració a `main` i l'acceptació real d'entorn continuen pendents d'autorització i proves.


## Continuació d'implementació — formes malformades, contracte HTTP i regressió del doble PDO

**Nou codi propi a la mateixa PR #968 (sense tocar els serveis dels altres fronts):**

- `sif/public/api/redsys/callback.php`: el formulari Redsys pot codificar `Ds_Signature[]`, `Ds_MerchantParameters[]` o `Ds_SignatureVersion[]` com a array. L'antic decoder compartit convertia l'array a la cadena `Array` amb un avís PHP visible, abans de l'error de validació. El receptor rebutja estrictament aquests tres camps no textuals **després del bootstrap i abans de carregar configuració o obrir BD**, amb un únic JSON 422 i `Invalid Redsys signature envelope`. No rebaixa la validació de MAC ni activa V1.
- `sif/public/api/redsys/intents/create.php`: `source_type` d'entrada HMAC ha de ser un string. Objectes o arrays generaven un avís a `(string)`; ara retornen 422 abans de construir l'intent. El gate CURS/USOC_ALUMNE/GRUP/REGAL i els preflights propis de PACK/deute es conserven.
- `sif/tests/run-uc051-callback-boundary-no-db.php`: tres regressions del formulari malformat amb `display_errors=1`; comproven JSON únic i absència d'activitat del processador.
- `sif/tests/run-uc051-generic-endpoint-no-db.php`: dues regressions de font array/objecte; HMAC/autenticació/rols són dobles de prova, no una prova de xarxa.
- `sif/tests/run-uc051-callback-recovery-no-db.php`: reparat el *doble PDO*, que no reconeixia la lectura nova de `redsys_notifications` del servei de quarantena. **Control negatiu reproduït després del servei nou: 10 PASS / 3 FAIL**. El doble ara retorna absència de notificació canònica per a les vies UNKNOWN/MISMATCH/CONFLICT, i comprova els dos tipus de binding; no dissimula una excepció real de BD.

**Execució local real sobre fitxers productius i runners amb SHA Git exacte:** PHP 8.4.24, sense MySQL, HTTP real ni secrets. S'han reconstruït selectivament aïllats i s'ha contrastat `git hash-object` amb els blobs de #968:

| Runner | Verificació |
| --- | --- |
| `run-uc051-callback-boundary-no-db.php` (blob `c8e589ee50fadb9ef92b238816315b83e29fcb44`) amb `callback.php` blob `e82e51372269fc061031f09e09b892a13339c8cc` | **18 PASS / 0 FAIL** |
| `run-uc051-generic-endpoint-no-db.php` (blob `8427ad58da6f659db8c854d257ff62a763d38cc4`) amb `intents/create.php` blob `5c93e9e3a647ea81d02489b9b1da9a0d9762e797` | **19 PASS / 0 FAIL** |
| `run-uc051-generic-intent-source-no-db.php` (blob `50d794a2c8d746849ffdba312e51391f107713e3`) | **10 PASS / 0 FAIL** |
| `run-uc051-callback-recovery-no-db.php` (blob `a875e8f87ab0af4c1c4bc662048d88f96bcac8af`) | **13 PASS / 0 FAIL** després de reparar el doble; no hi ha cap reentrada al cobrament |
| `run-uc051-canonical-review-replay-no-db.php` (blob `5adc10318e1a41c340c0e9c7c70abf30395b8953`) amb `RedsysSignedCallbackReviewService` blob `14e98d9f262d1111ee537e4f27583c0ee9e58078` | **15 PASS / 0 FAIL** |

Les **75 assercions** inclouen comprovacions solapades, no són 75 E2E ni s'atribueixen a GitHub Actions. Els runners de signatura independent i UC-063 del llançador complet `run-uc051-offline.php` no s'han reexecutat en aquest tall; cap `7/7` del llançador es declara sense haver-lo executat. Les proves MySQL i d'entorn expressament ajornades continuen **NO EXECUTADES**.

**Evidència versionada:** [frontera i reproducció del 17/10](evidencia-frontera-malformada-2026-10-17.json). Els FAIL reproduïts dels dobles antics són històrics i queden **SUPERATS PER la correcció del runner**; no impliquen errors MySQL observats. Aquest lot no crea migracions ni canvia el contracte fiscal.



## Bloqueig de composició PAY — manifest de release fora del front UC-051

**Baseline revisada després de reconciliar #968:** `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`; PR #968 reconstruïda selectivament sobre aquest main al commit `871a3c79ceb94ee7fbcc37edc0b712903f64e79a` amb 26 paths propis, zero solapaments i arxiu del cap anterior `8ddf89e7`. No és un merge a main.

El manifest vigent `sif/config/pay-domain-deployment.json` (blob `ed6511e40884ec3a30455ffbce048158e8d9900f`, 891 `sifFiles`) **omet** els nous serveis `src/Service/RedsysSignedCallbackReviewService.php` i `src/Service/RedsysGenericIntentSourceGuard.php`; declara els dos endpoints HTTP. El builder `sif/scripts/build-pay-dev-overlay.cjs` refusa PHP de `src/` no declarats (`FTP manifest missing SIF runtime`). La futura release no es considera componible amb #968 fins que el front de manifest reconciliï les dues entrades amb l'inventari nou.

Per respectar propietat i concurrència, **no s'ha editat aquest manifest dins #968**: la PR oberta [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) el toca i el front de release ja ha integrat #1045. Dependència comunicada a [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6226465128); preservar el manifest recent de main, no el d'una branca obsoleta.

S'ha incorporat a #968 el test read-only `php sif/tests/run-uc051-release-manifest-contract.php` (blob `f9f2c87bd7324d8eea24a1d101a5c83c24661d98`) i un pas de gate al workflow UC-051. Sobre un **manifest sintètic incomplet** reprodueix **FAIL esperat** pels dos serveis; sobre el **manifest sintètic complet** retorna **PASS**. L'omissió en el manifest real es constata per lectura directa de GitHub, **no per execució del builder complet**, que continua **NO EXECUTAT**. El gate no es desactiva ni es converteix en PASS artificial per tancar la PR.

La **implementació pròpia del receptor està publicada en branca, amb 75 assercions offline PASS**, però aquesta dependència compartida manté **NO-GO de composició/release** fins a la integració de manifest i reexecució dels checks complets. MySQL, HTTP/TLS real, Redsys, dues ordres, SMTP/PDF/AEAT, permisos i hosting continuen ajornats i no es declaren provats. No s'han canviat dades, migracions, secrets ni flags.


## Tancament de frontera d'errors de l'endpoint genèric — continuació 17/10

En la mateixa PR #968, `sif/public/api/redsys/intents/create.php` (commit `044bba416e2f42e325e79ed79c7d32ab4164be8b`, blob `1b64fdab5f1cc029dc0626d135e8c196148c97c2`) evita publicar errors interns de PDO, bootstrap, configuració o serveis a `JsonResponse::fromThrowable`. Carrega autoload i comprova les dependències **dins del try**, preserva 401/403/405/422 expressos i retorna un únic `REDSYS_INTENT_CREATE_FAILED` en errors 5xx. Els errors d'infraestructura no generen una resposta d'èxit fictícia; un 500 posterior a un possible commit no prova absència de diners ni de registre.

**Nou test executable de frontera real:** `sif/tests/run-uc051-generic-error-boundary-no-db.php`, blob `d2894c7db138b0380c22c3bbdeea953c758a3364`. Executa l'endpoint PHP i `JsonResponse` reals amb dependències simulades: autoload/config absent, excepcions de bootstrap/config, connexió, autenticació, 503 explícit, 401/403/422 deliberats, rol incorrecte, `source_type` no textual i curs sense preflight, errors dels dos creadors, `JsonResponse` absent, mètode 405 i èxits PACK/deute; comprova estat, cos JSON únic, ordre de serveis i absència de filtració del marcador secret de prova.

**PASS executat en PHP 8.4.24:** test nou **20/20**, amb el blob Git publicat idèntic al fitxer local executat; `php -l` PASS. Afegit a `sif/tests/run-uc051-offline.php` (blob `50785e375cdc8a52803ef02bd8f602b7d693dea1`), que ara té **vuit** subprocessos. `.github/workflows/uc051-callback-offline.yml` inclou aquest fitxer en el glob de lint i executa l'agregat, però els jobs GitHub sense passos no certifiquen CI.

### Repetició conjunta, nova evidència (mateix tall)

S'han reexecutat **sis runners, tots PASS** sobre fonts amb blob Git exacte, en una carpeta local sintètica i sense MySQL/xarxa:
- 20/20 frontera 5xx endpoint genèric, amb `JsonResponse` real.
- 19/19 entrada genèrica i rol, amb autenticació/DB simulades.
- 10/10 política de font, inclòs cablejat de l'endpoint.
- 18/18 frontera callback, amb `JsonResponse` real.
- 13/13 recuperació de quarantena.
- 15/15 replay de la incidència canònica.

**Total: 95 assercions PASS, 0 FAIL, 10 fitxers PHP amb `php -l` PASS**. Les assercions són parcials i solapades, no 95 E2E. El conjunt agregat complet **8/8 NO EXECUTAT** per manca de reconstrucció local dels dos runners històrics de signatures/UC-063: no declarar-los PASS actuals sense execució. Proves MySQL de `TestDatabase::fresh` i les d'entorn continuen expressament ajornades.

**Manifest:** el test `run-uc051-release-manifest-contract.php` ha estat executat localment amb manifest sintètic que declara quatre fitxers (**PASS 4/4**) i amb una variant sintètica que omet dos serveis (**FAIL esperat, exit 1**). El manifest real de main blob `ed6511e...` s'ha llegit i també omet els dos serveis, però **NO** s'ha executat el builder de release ni modificat el manifest d'un altre front. Dependència a #976, [comentari](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6226465128). La PR #968 manté aquest guard vermell de composició fins a reconciliar-lo.

**Evidència exacta i límits:** [evidencia-errors-intent-2026-10-17.json](evidencia-errors-intent-2026-10-17.json). Cap merge de #968, desplegament, FTP, DDL, flags, dades operatives, enviaments ni pagaments bancaris. La implementació del nucli receptor queda en branca i les proves pròpies disponibles tenen resultat PASS; **integració principal i verificació d'entorn continuen NO-GO**.


## Últim tall de reconciliació (17/10, sense merge a main)

El codi i la documentació de #968 s'han tornat a promoure selectivament, **byte-per-byte**, sobre `main@44a360f1af8f18d5d172bd16ed2f71b35241851b` (un commit nou UC-019 sense cap overlap amb aquest lot), al commit `873e1db6d530497ce9d4121d4e4ce1c71a8abe61`. S'han contrastat **30 paths de #968** davant els 14 paths modificats pel main nou: **zero conflictes directes**. L'anterior cap `8ae47c975dd8f9066c9fa15d03533de265172f59` es preserva a `archive/uc051-before-main-refresh-8ae47c97-20261017`.

Aquesta reconciliació **no altera els blobs executables que es van provar localment**; l'evidència exacta de **95 assercions PASS** és aplicable a aquests fitxers, amb els seus límits explícits (PDO/HMAC simulats, no DB/HTTP real). La branca continua pendent de merge autoritzat. El manifest PAY continua sense els dos serveis nous a la revisió documentada de main i el front propietari ha rebut la dependència; **no s'edita aquí**. Cap SQL, FTP, flags o deploy.
