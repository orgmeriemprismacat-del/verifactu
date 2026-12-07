# UC-020/020a–d · Reconciliació amb main i respostes finals vinculades

**Continuació del mateix dia:** [dossier 63](63-binder-i-outbox-connectats-2026-10-26.md), codi `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`: binder accessible des de Secretaria i outbox connectat a l'endpoint amb política opcional i grant propi. Suite actual 43 runners, fàbrica real amb PDO simulat 59 controls i UI46. Aquest dossier conserva la fotografia anterior de 42 runners; els seus pendents de connexió i la formulació genèrica de retenció queden precisats pel dossier 63.

26/10/2026. PR candidata [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317), branca `integration/uc020-complete-20261025`. **IMPLEMENTAT EN BRANCA / PROVAT OFFLINE.** Sense integració a main, DDL, flags operatives, FTP o desplegament.

## Fonts immobilitzades i decisions consultades

| Referència | SHA real |
| --- | --- |
| Main del tall anterior | `175bb506144a2b13223f310a83e5a79e8eb4536f` |
| Main entrant, amb #1315 i #1320 | `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` |
| Candidat abans de reconciliar | `54c1d0e09053fb646c3f720dfa7f718292e96180` |
| Reconciliació de main **dins la branca de treball** | `c39c915ed441cb9e39dceb2bd8dcc02a09dfcb56` |
| Correcció de respostes finals i transport | `9d3280777fefc8065ffdc558cec06307c969e619` |

La [matriu original](../UC-020/2026-10-25-consolidacio-tecnica-main.md) conserva els SHA consultats de #1306, #973, #963, #1156, #1162 i #1292. No s'han substituït per versions posteriors no revisades. S'ha reconsultat #1304: els pendents de proves natives ja tenen evidència; les aprovacions privades no s'infereixen d'aquella issue.

Consultats `AGENTS.md`, registre/protocol de decisions, dossiers UC i les noves decisions UC130 [-05](../../../00-control/01-governanca/DEC-UC130-RECEIPT-FENCE-2026-10-24-05.md), [-10](../../../00-control/01-governanca/DEC-UC130-INTEGRACIO-CODI-INACTIU-2026-10-26-10.md) i [-11](../../../00-control/01-governanca/DEC-UC130-CHECKOUT-SELECTIU-MAIN-2026-10-26-11.md). Les autoritzacions d'integració d'UC130 **no autoritzen fusionar aquesta PR a main** ni decideixen elegibilitat, permisos, retenció, consentiment o fiscalitat UC020b. Continuen les regles aprovades `DEC-UC020-FALLBACK-2026-10-16-01`, `DEC-UC020C-2026-10-17-02` i UC107 V2.

## Composició amb main, sense regressar fitxers

Main ha canviat **154 paths** des de la base anterior. **151** queden byte-idèntics a main en el commit de reconciliació; els tres compartits s'han compost:

- `00-control/01-governanca/registre-decisions.md`: històric complet de main preservat com a prefix i traça UC020 conservada.
- `sif/config/pay-domain-deployment.json`: unió selectiva; totes les entrades de main i els camps no llista es conserven. No és configuració efectiva ni execució de migracions.
- `sif/src/Service/RedsysCourseSifBalanceGuard.php`: manté els wrappers PDO fail-closed i la vinculació estricta pagador/import d'UC020; incorpora el context opcional UC130, `initializeLock=false`, IDPAG al SELECT i l'exclusió de cobraments germans només amb prova completa de `Uc130CourseReceiptScope`. Un cobrament del rebut actual sense atribució continua bloquejat.

El runner `sif/tests/run-uc020-course-balance-pdo-offline.php` afegeix **20 comprovacions**: inicialització externa del lock, 4 lectures × 4 modes d'error PDO, rebut germà verificat, atribució incompleta i cobrament actual no assignat. Resultat **67/67**. Usa les classes UC130 reals, no un reemplaçament permissiu.

Els **49 paths protegits d'UC107, UC116 i promocions ACUM0/1** continuen idèntics tant a main entrant com a la fotografia original protegida. No es toca `original/` ni `codi-drive/`. L'[inventari de reconciliació per blob](../../05-proves-i-evidencies/UC-020b/2026-10-26-main-and-response-binding/main-reconciliation.json) acredita aquests contrastos.

## Correccions executables de la fase final

`prepare/acknowledge` ja comprovaven la petició de negoci. En canvi, `complete/reconcile` acceptaven un resultat WEB/DONE sense comprovar-ne el `request_id`; la recuperació de notificació tampoc retornava una vinculació explícita d'expedient/petició. Un resultat d'una altra petició podia arribar a presentar-se com a confirmat. Ara totes les fases durables exigeixen l'ID original; el nonce HMAC continua independent.

Totes les files següents corresponen al commit `9d3280777fefc8065ffdc558cec06307c969e619`, estat **IMPLEMENTAT EN BRANCA / PROVAT OFFLINE**. Els [blobs anteriors i finals, proves associades i resultats](../../05-proves-i-evidencies/UC-020b/2026-10-26-main-and-response-binding/provenance-and-results.json) cobreixen cadascun dels **18 fitxers** del delta, incloses fixtures i runner.

| Fitxer | Correcció | Prova nativa |
| --- | --- | --- |
| `sif/src/Service/SensitiveDiscountWebProjectionWriter.php` | Retorna l'ID del journal verificat després del commit, també en replay. | WEB writer **75/75** |
| `sif/src/Service/SensitiveDiscountProjectionFinalizer.php` | DONE i replay inclouen l'ID de la petició finalitzada. | Finalizer **57/57** |
| `sif/src/Service/SensitiveDiscountNeutralNotificationOutboxService.php` | Resposta d'outbox vinculada a petició i expedient realment consultats. | Outbox **38/38** |
| `sif/src/Service/SensitiveDiscountProjectionCoordinator.php` | Verifica l'ID de WEB/DONE abans de la fase següent; l'outbox ha de coincidir amb petició i, en complete/reconcile, expedient DONE. La resposta de recuperació només de notificació conserva la vinculació. | Coordinator **63/63**, post-DONE **57/57** |
| `intranet/UC020bSecretaryProjectionGate.php` | Totes les respostes durables exigeixen l'ID esperat; notificació requereix també UUID explícit coincident. | Transport/gate **34/34** |
| `intranet/SifInternalUC020bProjectionClient.php` | Rebutja l'ID absent/diferent abans de retornar la resposta; si `curl_setopt_array` falla, tanca el handle sense executar la petició. | cURL simulat **22/22** |
| `intranet/js/uc020b-price-projection.js` | No accepta DONE/outbox amb un altre ID. Un complete incert només es recupera per reconcile del mateix ID; notificació només reintenta el seu encàrrec. | UI real en DOM sintètic **40/40** |
| `sif/tests/run-uc020b-offline-suite.php` | Incorpora el mock del client HMAC amb les funcions cURL natives desactivades només al subprocess de prova. | Suite **42/42**, selftest **7/7** |

Les fixtures positives d'adaptador/entry boundary s'han actualitzat al contracte explícit, sense introduir nous grants, política documental o callbacks de producció. Les respostes públiques continuen sense motiu privat, destinatari ni UUID de notificació; `payment_enabled=false` continua obligatori. No s'envia SMTP.

## Evidència de reproducció i regressió

PHP **8.4.27**, contenidor `--network none`, `SIF_ENV=test`, sense BD ni credencials de negoci; Node **24.19.0**. Els flags sintètics dels mocks només existeixen als processos de test. Cap flag operativa ha canviat.

La baseline usa els **set fitxers productius exactes de `c39c915...`** en un arbre separat i els **mateixos vuit tests del candidat**, amb igualtat de blobs acreditada. Els vuit runners fallen, i el candidat els supera. Els nombres següents són assercions del mateix runner, no vuit incidències independents ni un E2E:

| Runner | Baseline PASS/FAIL | Candidat PASS/FAIL |
| --- | --- | --- |
| Coordinator | 56 / 7 | 63 / 0 |
| Post-DONE | 50 / 7 | 57 / 0 |
| WEB writer | 73 / 2 | 75 / 0 |
| Finalizer | 55 / 2 | 57 / 0 |
| Outbox | 36 / 2 | 38 / 0 |
| Gate/transport | 21 / 13 | 34 / 0 |
| Client cURL | 9 / 13 | 22 / 0 |
| UI | Atura al primer DONE sense ID acceptat indegudament | 40 / 0 |

Alguns FAIL acrediten camps nous absents; els negatius del coordinador, gate, client i UI demostren també acceptació indeguda d'IDs absents/aliens o execució després d'opcions cURL fallides. [Logs FAIL i índex](../../05-proves-i-evidencies/UC-020b/2026-10-26-main-and-response-binding/baseline/results.json).

| Ordre / grup | SHA i resultat real |
| --- | --- |
| `php sif/tests/run-uc020-integration-offline-suite.php` | Reconciliació `c39c915...`: **16 runners / 0 FAIL**, preview **66**, saldo **67**, propietats **4000**. |
| `php sif/tests/run-uc130-pay-package-routes-pure.php`, `run-uc130-fiscal-projection-pure.php`, `run-uc130-checkout-launch-pure.php` | Reconciliació `c39c915...`: **25 + 18 + 20 PASS**, sense BD o banc. |
| `php sif/tests/run-uc020b-offline-suite.php` | Codi `9d3280777...`: **42 runners / 0 FAIL**. Inclou els FakePDO i els dos mocks cURL; no sumar-los novament. |
| 27 runners Node UC020 | Codi `9d3280777...`: **27/27 PASS**, incloent UI comercial **40** i resolució documental **22**. Hi ha proves estàtiques i DOM sintètic, no navegador real. |
| Lint dels PHP del delta | Codi `9d3280777...`: **16/16 PASS**. |
| `php sif/tests/uc020b_offline_runner_selftest.php` | Runner final: **7/7 PASS**, inclòs stdout/stderr gran sense deadlock. |

Logs finals i procedència al [directori d'evidència](../../05-proves-i-evidencies/UC-020b/2026-10-26-main-and-response-binding/). Les bateries promocionals/UC107/UC116 del [primer tall](../UC-020/2026-10-25-consolidacio-tecnica-main.md) es conserven com a execucions datades, amb els paths protegits verificats; no es presenten com a noves execucions d'avui.

## Únics pendents de tancament

**Decisions i adaptació privada condicionada, no simples proves d'entorn:**

- Elegibilitat/prova mínima/exclusions/data efectiva TIPUS5–8, custòdia/retenció i mapa de permisos/grants revocables de #1304. Les categories originals i el suport TOTS amb tarifa vigent ja estan identificats; no falta inventar-los.
- Emissor autenticat del consentiment i provider privat aprovat de les set closures: `authorize_case`, `no_economic_effects`, `resolve_quote`, `verify_fresh_quote`, `verify_consent`, `payment_fence`, `resolve_fresh_proposal`. Els contractes i serveis estan implementats/provats, però el provider de negoci no existeix en Git. La comprovació econòmica existent no acredita el fence de tots els canals.
- Qualificar el pas de l'alta provisional `SOURCE_TYPE=INSCRIPCIO`, IDPAG=0, al checkout UC116 que requereix `UC116_DOC`; no es força l'origen ni es genera un IDPAG fictici. El checkout UC130 nou no resol automàticament aquesta diferència.
- Política/plantilla de notificació neutra i **PENDENT VALIDACIÓ FISCAL**. Outbox implementat/injectable/provat; la fàbrica HTTP no l'injecta sense política aprovada. Queda condicionada aquesta connexió, no l'existència del servei.

**Validació d'entorn, no executada:** MySQL 8/InnoDB efectiu, triggers/grants, dues connexions, locks/CAS i COMMIT amb xarxa real; HTTP/CSRF/HMAC/TLS i navegador WEB/Secretaria; SOAP Carnet Jove; matriu real de canals/treballadors que poden cobrar; Redsys sandbox, PAY/SIF/fraccions, SMTP sink, factura/PDF/QR/AEAT i E2E DEV/PRE. Les migracions són versionades, no executades.

**Estat:** codi públic i correccions tècnicament independents d'aquestes aprovacions preparats a #1317; decisions/adaptació privada encara condicionades; verificació de desenvolupament acreditada; integració a main, validació d'entorn i desplegament no efectuats. Cap nova regla funcional o fiscal aprovada per inferència. Els «NO EXECUTAT» històrics només queden superats per les ordres i SHA explícits anteriors.
