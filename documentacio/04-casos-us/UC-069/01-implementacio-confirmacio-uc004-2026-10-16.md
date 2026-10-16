# UC-069 — Implementació efectiva acotada: confirmació d'operador abans d'emetre UC-004

**Data:** 2026-10-16  
**Estat:** codi executable **EN BRANCA #944**, no integrat a main, no desplegat. No s'activa UC-004 ni es retira el 503 existent. La UC-069 general segueix **PARCIAL / NO-GO**.
**Baseline llegit abans del lot:** main `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`; l'auditoria inicial #944 era sobre `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Main pot avançar: verificar els SHA abans d'integrar.
**Decisió:** DEC-UC069-CONFIRM-2026-10-16-01. La pàgina independent no és obligatòria si el checkout ja fa confirmació equivalent; no s'ha retirat cap pas existent.

## Recorregut desenvolupat (només INTRANET → SIF, UC-004)

1. Pantalla `intranet/js/alumnes-genera-factura-abans-pagar.js`: mostra receptor, adreça, CP, població, província si és disponible, país, contacte, línies, imports i classificació de la preview **rebuda del SIF**. Checkbox explícita de revisió; canviar la selecció o reconstruir la preview elimina l'acceptació anterior. L'ús de `.text()` evita interpretar camps fiscals com a HTML.
2. El proxy `intranet/ajax/alumnes/sifFacturaAbansPagar.php` continua amb **503 deliberat**. En una futura activació, sessió, permís, CSRF i adaptador signat `SifInternalApiClient` ja separen actor d'entrada; no s'han eliminat guards ni obert un endpoint nou.
3. `sif/public/api/factures/before-payment.php`: autenticació HMAC i `InternalInvoiceBeforePaymentScopeResolver` preexistents; ara es transmet al command context el **rol concret** que ha superat el permís d'escriptura i el request ID autèntic, mai els proposats pel navegador.
4. `InvoiceBeforePaymentCommandService::confirm()` reconstrueix tota l'operació al servidor, compara hash actual amb fingerprint de preview, exigeix receptor fiscal mínim (name/nif/address/city/country) i actor/rol, i crea el rebut intern d'acceptació abans de trucar a emissió. No adopta imports ni receptor del client.
5. `InvoiceBeforePaymentService` delega el `beforeCommit` al `InvoiceService::issueInvoice()` ja integrat. La nova `InvoiceBeforePaymentFiscalConfirmationRepository` executa **dins la mateixa transacció** l'alta `billing_profile_history` SUBJECT_TYPE=FACTURA / SUBJECT_ID=UUID_FACTURA / VERSION_NO=1, snapshot JSON complet i hash canònic, més `sif_audit_event` amb actor, rol, correlació, UUID, versió i digest. No crea ni marca un pagament ni modifica el hash fiscal.
6. Si no es pot registrar l'evidència, la transacció fiscal falla; no hi ha camí alternatiu de facturació al legacy. Reintent idèntic: compara versió i digest existents, sense segona acceptació; reintent d'una factura vella sense evidència: conflicte/revisió, **no** acceptació retroactiva. El PDF/outbox posterior manté la seva recuperació pròpia, sense reemetre factura.
7. `InvoiceBeforePaymentLegacyPreparationService` exposa el domicili de l'entitat (no el de l'alumne) a la preview; la classificació `EXEMPT + E1` segueix el builder UC-004 existent i no es revisa fiscalment en aquest lot.

## Fitxers i procedència

| Path | Classificació | Motiu |
| --- | --- | --- |
| `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php` | NOU / ADAPTAT | Verifica actor, rol, dades i fingerprint autoritatiu |
| `sif/src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php` | NOU / ADAPTAT | Writer atòmic i comparació de replay, no escriptura legacy |
| `sif/src/Service/InvoiceBeforePaymentCommandService.php` | ADAPTAT | Només punt de confirmació UC-004 |
| `sif/src/Service/InvoiceBeforePaymentService.php` | ADAPTAT | Passa callback transaccional, no canvia idempotència |
| `sif/public/api/factures/before-payment.php` i `sif/src/Service/InternalInvoiceBeforePaymentScopeResolver.php` | ADAPTATS | Procedència de rol autoritzat, no escollit al client |
| `sif/src/Service/InvoiceBeforePaymentLegacyPreparationService.php` | ADAPTAT | Preview fiscal de receptor ampliada |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | ADAPTAT | Consentiment explícit i dades visibles |
| `sif/tests/run-uc069-confirmation-no-db.php` i proves UC-004/resolver | NOU/ADAPTADES | Regressions sense BD i expectatives MySQL |
| `intranet/ajax/alumnes/sifFacturaAbansPagar.php` i `intranet/alumnes-genera-factura-abans-pagar.php` | SUBSTITUÏTS / 503 CONSERVAT | No restaurar l'entrada legacy sense GO |
| `codi-drive/intranet-actual/js/alumnes-genera-factura-abans-pagar.js` | FONT DE CONTRAST | SHA blob `b801e84a6629e676c3d324e3f38c147182fba266`, no s'ha sobreescrit el JS canònic amb la còpia |
| `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php` | FONT DE CONTRAST | SHA blob `11bd88665214e41d3aa16d03608e12311fe7c60c`; no és l'endpoint desplegable |
| `codi-drive/intranet-actual/alumnes-genera-factura-abans-pagar.php` | FONT DE CONTRAST | SHA blob `e3cc579fab0baaa30196362c03fa769c3b404320`; no recuperar els assets absoluts de PROD |
| `original/intranet/alumnes-factura.php` | HISTÒRIC / NO PROMOCIONAT | És consulta/factures antiga, no font de confirmació fiscal nova |

La diferència amb `codi-drive` és esperada: el SIF canònic integra token/CSRF/snapshot/reintents i gates nous. No s'han comparat exhaustivament **tots** els paths d'original, i no se'n dedueix cap absència funcional universal.

## Proves i garanties

- **PASS local real, PHP 8.4.24, no DB:** `php sif/tests/run-uc069-confirmation-no-db.php` — **7 PASS / 0 FAIL** en un arbre selectiu amb dos fitxers de producció amb Git blob verificat i dependències de suport de PHP. Rebut vàlid, camp fiscal/total canviat, hash alterat, manca de rol, manca de domicili, canal indegut i factura no identificada.
- **PASS lint local PHP:** fitxers purs nous i runner; no equivalent a lint de tots els fitxers del repositori.
- **PASS sintaxi JS:** parse del blob canònic actualitzat amb compilador JS (sense executar DOM/HTTP).
- **NO EXECUTAT:** suite de MySQL `sif/tests/Integration/InvoiceBeforePaymentCommandServiceTest.php` ampliada amb 1 perfil/1 auditoria en confirm + replay, locks concurrents, HTTP real, CSRF/sessió navegador, Redis/Redsys, PDF, QR, AEAT, SMTP, PRE/PROD i verificació de hosting. No s'ha fet migració de BD ni s'ha canviat el 503.
- **Prerequisit de BD posteriors:** `billing_profile_history` i `sif_audit_event` han d'existir a l'entorn fiscal, segons `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`. **No executar** DDL sense permís.

## Dependències i límits reconeguts

- **UC-014 CURS WEB/PAY:** ja incorpora confirmació server-side en pas propi per PR #743, emmagatzemada a `redsys_payment_intent.SNAPSHOT_JSON`. No substituir-la per un checkbox ni eliminar-ne proteccions. La UI de comanda unificada de DEC-UC069 continua **NO IMPLEMENTADA**; PR #885 modifica rutes/front de curs i #945 enduriments de dades fiscals, per tant no competir-hi.
- **PACK/GRUP multireceptor:** PR #856 DRAFT té els guards i decisions pròpies; no s'ha duplicat ni s'ha declarat GO.
- **UC-128:** província/codi postal i obligatorietat detallada segons país i factura encara subjectes a política; no inventar província absent d'una fila d'entitat. La regla mínima actual valida explícitament nom, NIF, domicili, població i país. La normalització postal avançada no és prerequisit per a aquest desenvolupament.
- **UC-004:** l'entrada UI/proxy de l'entorn segueix a 503 i no s'ha desplegat; compatibilitat de reintents d'antics documents sense perfil confirmat requereix revisió humana.
- **Altres variants intranet:** UC-001 genèrica, rectificativa, USOC entitat i documents retrospectius no s'han declarat coberts per aquesta confirmació UC-004.

**Resultat:** codi **implementat en branca** per al subrecorregut d'operador UC-004; proves reals de persistència no executades; cap merge/deploy/FTP/BD/flags. UC-069 global **PARCIAL**.


## Continuació del 16/10/2026 — consentiment servidor i integritat del replay

**Tall de main reconsultat:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (10 commits darrere del HEAD de main en iniciar aquest lot). La PR #944 continua DRAFT, no fusionada, i s'ha de reconciliar abans de fer-la mergeable. No es reescriu `main` ni cap front competidor.

**Defecte UC069-CONSENT-01 resolt en branca:** la casella de la previsualització abans només s'avaluava a JavaScript. Ara `intranet/js/alumnes-genera-factura-abans-pagar.js` envia `confirmed_fiscal_snapshot: true` en la petició `action=confirm`, i `intranet/SifUc004IssueRequestValidator::normalize()` exigeix un booleà **exactament true** en el servidor. Absència, false, 0, 1, string o array produeixen 422 abans del client HMAC. La sessió, CSRF i el fingerprint existent continuen sent necessaris. Aquesta acceptació server-side de l'operador no substitueix l'autenticació de la crida interna HMAC ni és una signatura qualificable de la identitat fiscal.

**Defecte UC069-REPLAY-AUDIT-02 resolt en branca:** el perfil `billing_profile_history` coincident ja no és suficient per admetre un replay: `InvoiceBeforePaymentFiscalConfirmationRepository::record()` exigeix **exactament un** `sif_audit_event` SUCCEEDED/CONFIRM_FISCAL_SNAPSHOT per la mateixa FACTURA i `AFTER_HASH`. Absència o duplicat retorna 409 i no genera evidència retroactiva. L'alta inicial del perfil i l'auditoria segueix en callback d'una sola transacció.

**Proves executades aquí, sense MySQL:**

| Comprovació | Evidència | Resultat |
| --- | --- | --- |
| `php sif/tests/run-uc069-confirmation-no-db.php` | PHP 8.4.24, Git blobs exactes dels dos fitxers de producció i runner | **7 PASS / 0 FAIL** |
| `php sif/tests/run-uc069-persistence-no-db.php` | PHP 8.4.24, PDO i repositori exactes; `SifAuditEventRepository` i transacció simulats | **10 PASS / 0 FAIL** |
| Validador INTRANET amb rol booleà estricte | PHP 8.4.24, blob exacte `fd5fdf1f3ee8e48fede4339e8c46006c4d13c456` | **6 escenaris locals PASS**, comprovació directa no integrada en runner |
| PHP lint dels fitxers selectius anteriors | PHP 8.4.24 | **PASS** |
| GitHub Actions a HEAD inicial `f65a3bf550e62964f510a1402944cf3afcdd52f3` | `UC-069 fiscal confirmation no-db`, run 38831243418, job 116750278103, **zero steps** | **FAIL infraestructura / runner NO EXECUTAT** |

El segon runner és explícitament un **contract test amb double PDO**: prova la lògica de reintent, denegació i rollback simulat, però **no** prova els SQL ni `SELECT ... FOR UPDATE` de MySQL 8, ni l'auditoria fiscal real. El test existent `intranet/tests/test-uc004-issue-request-validator.php` ha estat ampliat i versionat per recórrer els valors invàlids de la confirmació; **no s'ha executat íntegrament** amb el JS i el proxy de GitHub en un checkout complet en aquesta sessió. El workflow ara inclou ambdós runners i el test de frontera per a una execució futura verificable.

**Dependències / pendents:** revisió MySQL de `billing_profile_history` + `sif_audit_event` (només en BD de proves expressament autoritzada), prova de replay després de commit i fallada d'auditoria, prova de navegador/sessió/CSRF, verificació de resolució de rol del servei autenticat, i gates UC-004 abans de retirar cap 503. El client intern `intranet/SifInternalApiClient.php` està afectat per #852: aquesta PR **no** hi introdueix una implementació competidora. Les PR #885 (WEB/CURS), #945 (UC-128) i #856 (multireceptor) tenen fronteres pròpies. PRE/PROD i entorns ajornats mantenen **NO EXECUTAT**.

**Sense merge, FTP, desplegament, DDL real ni activació de flags. UC-069 global no acabada.**

## Auditoria de callers alternatius UC-004 (després del primer lot)

La comprovació del **call graph** dels scripts SIF existents detecta dues vies CLI que **no s'han de confondre amb el circuit d'operador UC-069 verificat**:

1. `sif/scripts/process-invoice-before-payment.php` (main blob `4d0aa7ed9d9878159fa9e3d0374ca8c89a454c6c`): crida `InvoiceBeforePaymentService::issueBeforePayment($payload)` **sense callback `beforeCommit`**. Prohibeix PROD i exigeix CLI, però en entorns no productius no registra l'evidència UC-069. És una utilitat de processament de payload de prova, **no una confirmació fiscal acreditada d'operador**. Abans d'habilitar emissions reals per aquesta via, s'ha d'aprovar retirada o pas a una autenticació/confirmació comuna; no s'ha activat.
2. `sif/scripts/process-invoice-before-payment-from-legacy.php` (main blob `c74814a16d47b4cf6cf3bb744d6602515c423341`): invoca `InvoiceBeforePaymentCommandService::confirm()` des de CLI amb `--created-by` autoindicat i **sense rol autentificat d'escriptura**. El nou `InvoiceBeforePaymentFiscalConfirmation::fromPreview()` el rebutja amb **403** abans d'emetre; no es pot «arreglar» assumint `FACTURACIO` des d'un argument de shell. Queda **NO-GO del processador CLI** fins que hi hagi un contracte d'autorització de procés que no inventi acceptació humana.
3. `sif/public/api/factures/before-payment.php`: la via HMAC de la INTRANET sí té `InternalInvoiceBeforePaymentScopeResolver`, rol de write i fingerprint, i és l'única connectada amb l'evidència versionada nova del present lot; el proxy/pàgina continuen **503**.
4. Tests `InvoiceBeforePaymentServiceTest` i `InvoiceBeforePaymentLegacyScriptsTest`: els primers exerciten el servei fiscal aïllat com a fixture i **no proven acceptació UC-069**; el segon contenia una asserció obsoleta sobre `issueBeforePayment($prepared['input'])` que es va actualitzar per exigir `fromPreview`, callback i escriptor d'auditoria, sense relaxar la prohibició de pagament/sync legacy.

**Pendents funcionals separats:** (a) propietari i política dels CLI de test, (b) validació end-to-end de la crida interna signada amb consentiment d'operador; `SifInternalApiClient.php` és fitxer ocupat per PR #852; (c) qualsevol via d'emissió UC-001/004 addicional no comprovada. Cap canvi de flags, autorització d'entorn ni migració. **No promocionar els scripts CLI a un GO d'UC-069.**


## Enduriment del commit i frontera signada (continuació de la PR #944)

**FRONTERA SIF — UC069-SIGNED-03:** `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php` ara rebutja `action=confirm` quan el cos HMAC no conté `confirmed_fiscal_snapshot === true`, encara que el proxy o el navegador hagin validat el fingerprint. `preview` continua sense consentiment. El camp **no és encara transmès per** `intranet/SifInternalApiClient.php` de `main`: el fitxer és responsabilitat de la PR #852, on s'ha deixat la incidència i la prova exacta. **No integrar ni activar el circuit fins que productor i SIF coincideixin.**

**BYPASS CLI — UC069-ISSUE-04:** `InvoiceBeforePaymentService::issueBeforePayment()` rebutja un caller que no proporcioni callback `beforeCommit` en `local/DEV/PRE/PROD`; es manté el contracte sense callback únicament en `test/testing` per a proves sintètiques. El guard és `InvoiceBeforePaymentFiscalConsentGate`. Això tanca el bypass directe de l'adaptador a entorns reals, però **no converteix una funció callback arbitrària en prova d'acceptació**.

**POSTCONDICIÓ TRANSACCIONAL — UC069-COMMIT-05:** abans de donar per bona una factura, `InvoiceBeforePaymentService` calcula el hash canònic del payload i executa el callback d'acceptació, seguit de `InvoiceBeforePaymentFiscalConfirmationRepository::assertRecorded()`, encara dins de la mateixa transacció propietat de `InvoiceService`. La postcondició exigeix `billing_profile_history` (versió 1, hash correcte, JSON que coincideix amb el payload) **i exactament un** `sif_audit_event` `CONFIRM_FISCAL_SNAPSHOT/SUCCEEDED` per aquell `UUID_FACTURA` i hash. Callback buit, perfil sense auditoria, duplicat o snapshot manipulat → **409 abans del COMMIT**. No es crea una via fiscal alternativa ni es registra cobrament.

### Seqüència del codi candidat i punts de fallada

```mermaid
sequenceDiagram
    autonumber
    actor Operador as Operador INTRANET
    participant UI as UI UC-004 (503 actual)
    participant Proxy as Proxy autenticat (503 actual)
    participant Client as Client HMAC (#852 pendent)
    participant API as API SIF before-payment
    participant Prep as Preparació i confirmació UC-069
    participant Invoice as InvoiceService
    participant Evidence as Repositori evidència UC-069
    participant DB as BD SIF
    Operador->>UI: Revisa receptor, domicili, línies, total, IVA
    UI->>Proxy: POST confirm + acceptació=true + fingerprint + CSRF
    Proxy->>Client: Normalitza IDs i exigeix acceptació
    Client->>API: POST signat amb acceptació=true (pendent #852)
    API->>API: HMAC, rol escriptura, contracte UC004
    API->>Prep: Reconstruir dades autoritatives + comprovar fingerprint
    Prep->>Invoice: issueBeforePayment amb callback acceptació
    Invoice->>DB: BEGIN, locks, factura+registre+hash+jobs
    Invoice->>Evidence: callback dins de la transacció
    Evidence->>DB: INSERT perfil fiscal i audit
    Invoice->>Evidence: assertRecorded(UUID, hash)
    alt Evidència íntegra
        Evidence-->>Invoice: OK
        Invoice->>DB: COMMIT
        Invoice-->>Operador: UUID, versió confirmada; documents en cua
    else Acceptació/integritat incorrecta
        Evidence-->>Invoice: Error 403/409/422
        Invoice->>DB: ROLLBACK
        Invoice-->>Operador: Revisar dades; cap emissió nova
    end
```

### Execució local i límits (PHP 8.4.24)

| Runner | Resultat executat | Què prova i què NO prova |
| --- | --- | --- |
| `sif/tests/run-uc069-confirmation-no-db.php` | **7 PASS / 0 FAIL** | Receptor/actor/fingerprint; no credencials ni BD |
| `sif/tests/run-uc069-persistence-no-db.php` | **15 PASS / 0 FAIL** | Perfil/auditoria/replay/rollback **en doble PDO**, no SQL MySQL |
| `sif/tests/run-uc069-sif-http-consent-no-db.php` | **8 PASS / 0 FAIL** | Contracte HTTP del SIF i booleà estricte, no HMAC real |
| `sif/tests/run-uc069-issue-gate-no-db.php` | **12 PASS / 0 FAIL** | Entorns sintètics i entrada real del servei sense callback, no emissió |
| Lint dels PHP selectius | **PASS** | Sintaxi, no comportament integral |
| MySQL8/dues sessions, HTTP signat, sessió/CSRF real, PDF/QR/AEAT/SMTP, DEV/PRE/PROD | **NO EXECUTAT** | Ajornat expressament; no s'ha fet cap DDL, flag, FTP ni desplegament |

**Evidència de reproducció:** còpies locals selectives dels fitxers PHP, amb `git hash-object` igual als blobs GitHub de cada executant. No és un checkout íntegre. Les CI de la branca reporten jobs amb `steps=[]` en les consultes fetes: *fallada d'infraestructura*, no atribuir-les a cap test PHP executat.

**Pendents de dades/decisió:** UC-128 / UC-087 exigeixen província i política d'identificació del receptor segons país. `InvoiceBeforePaymentBillingPartyRepository` llegeix la taula legacy `entitats` sense camp de província i exposa `province=null`. No suposar Barcelona per CP/població, ni inventar un `BILLING_PROVINCE` en una factura; cal una font/captura fiable i el seu transport HMAC per resoldre aquest prerequisit. La confirmació integrada de comanda WEB/PAY i els diferents receptors de PACK/GRUP segueixen fronts independents, sense GO.

**Separació dels callers:** el bypass per `InvoiceBeforePaymentService` queda limitat als tests sintètics; un caller que invoqui directament `InvoiceService::issueInvoice()` amb flags UC-004 fora de la frontera de servei **requereix comprovació/guard propi al front de l'emissor central** (fitxer compartit reservat, no modificar en aquesta PR). Els CLI antics no constitueixen evidència humana i no són canals validats d'UC-069.

**Estat:** IMPLEMENTACIÓ PARCIAL PUBLICADA A PR #944; NO-GO d'activació i tancament de la UC. Cap merge, desplegament, FTP, migració física, flag ni escriptura de dades reals.
