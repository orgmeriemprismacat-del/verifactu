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
