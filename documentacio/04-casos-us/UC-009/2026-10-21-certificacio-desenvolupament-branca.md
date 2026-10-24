# UC-009 — Certificació estàtica del desenvolupament a la branca candidata (21/10/2026)

**Repositori:** orgmeriemprismacat-del/verifactu. **Candidata única:** PR #1147, branca `integration/uc009-consolidacio-selectiva-20261018`. **Punt de partida canònic:** main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6. **Tall main de referència del recompte de fonts:** ab6bed85cbab626661c80c9c4a422af69f9535a3; `main` ha continuat avançant en altres fronts. El HEAD real de la candidata i els pins de fitxers s'han de consultar al [manifest viu](2026-10-18-manifest-integracio-selectiva.json). No interpretar els SHAs d'aquest document com a publicació física.

**Criteri aplicat:** DEC-GOV-UC-DEV-2026-10-16-01. Estat de **desenvolupament** independent de proves, verificació d'entorn, merge i desplegament. Aquest certificat és **del subrecorregut UC-009 de remissió serial, ledger, diagnòstic i conciliació**; no amplia la UC al disseny de subsanacions/anul·lacions, factures de productors d'altres UC ni l'operació del hosting.

## Recorrregut executable i propietat

| Pas | Fitxer i contracte de codi | Estat a la candidata |
| --- | --- | --- |
| Emissió del registre | `factura`, `factura_registres` + `fiscal_queue` de serveis emissors ja presents al main base; payload fiscal/ID idempotent immutable | INTEGRAT A BASE; no duplicat |
| Entrada worker | `sif/scripts/run-aeat-worker.php`; parser runtime, preflight/schema/F3, entorn TEST/PROD i release amb error redactat | CODI CANDIDAT |
| Serialització i flow control | `SerialWorker`, `FlowControlledTransport`, `FiscalQueueProcessor`: head de cua, GET_LOCK/fencing, HOLD persistent, resultats incerts i incidents abans de segon enviament | BASE + guards candidates UC-054, no worker paral·lel |
| Ledger i evidència | `aeat_submission_attempt`, `EvidenceStore`, `EvidenceVerifier`, `ResponseParser` amb REQUEST_HASH, FISCAL_ORDER, ENVIRONMENT, RELEASE_ID i SHA-256 de bytes privats | INTEGRAT A BASE, consumidor revisat |
| Terminal REVIEW | `AeatReviewReconciliationService` + `AeatTerminalResponseConsistency` + `AeatLatestSubmissionAttemptGuard` + `AeatReconciliationRecordGuard`: fila d'intent única i més recent, flags terminals coerents, cadena immutable, sense SOAP | DESENVOLUPAT EN BRANCA |
| UNCERTAIN | `AeatEvidenceReconciliationService`, parell privat verificat i parser amb factura/operació/estat exactes; mateixa verificació de registre i darrera attempt, finalització dins transacció | DESENVOLUPAT EN BRANCA |
| Consulta i preflight | `sif/public/api/aeat/operations.php`, autenticació HMAC+READ/RECONCILE, esquema/F3, head i alertes REVIEW/DEAD_LETTER/HOLD, errors genèrics redactats | DESENVOLUPAT EN BRANCA; política UC-054 encara pendent de ratificació |
| Operació INTRANET | `SifAeatAccess`, pàgina, bridge, JS, menús de només lectura, CSRF de mutació, HMAC al servidor, `SENT` ≠ `ACCEPTED`; dos intents màxims empatats sense botó | COS PREPARAT EN BRANCA; **HTTP 503 incondicional**, no operatiu |

Els errors del transport abans o després de resposta no provoquen un reenviament implícit de la mateixa factura. `REVIEW` reté el capçal fiscal; `UNCERTAIN` requereix prova privada i resposta correlacionada; `DEAD_LETTER` no és acceptació. La reconciliació requereix actor i rol del servidor i es registra en `operational_event`. `SENT` expressa processament de cua i pot coexistir amb `ESTAT_AEAT=REJECTED` o `ACCEPTED_WITH_ERRORS`. Una comprovació de preflight no és prova de recepció ni autorització de producció.

## Correccions de codi consolidades en aquest perímetre

- Resultat terminal persistit coherent amb `STATUS`, `estado_registro`, `RESPONSE_CODE`, `RESPONSE_CSV` i, quan són presents, projeccions booleanes `duplicate`/`requires_review`. `REJECTED` o duplicat no pot ocultar `requires_review=false`. Es manté la compatibilitat amb intents històrics sense aquestes projeccions i `ACCEPTED` que requereix revisió per advertència local.
- En ambdues reconciliacions, darrer intent segons `ATTEMPT_NO DESC, ID DESC LIMIT 2 FOR UPDATE`. **Empat al número màxim = cap intent conciliable**; tampoc es pot associar l'intent a un altre registre fiscal vàlid o acceptar una cadena immòbil alterada.
- Política de cua UC-054 amb snapshot read-only de capçal, HOLD i llindars estrictes, sense obrir un canal de reenviament. La classificació concreta de `DEAD_LETTER` no situat al capçal encara és **PROP-UC054-QUEUE-HEAD-2026-10-18-01 PENDENT DE RATIFICACIÓ**.
- Empaquetatge de runtime de la branca recompost des de main sense sobreescriure fonts posteriors: manifest PAY/WEB actual de **972 SIF / 127 WEB / 676 WEB-runtime**, dependències privades PAY **81**, cap col·lisió entre els dos inventaris WEB. Fonts PACK de #1201/#1202 portades exactes de `main` només per paritat de paquet: **no** es modifica el cobrament PACK ni s'activa el seu retorn. La inspecció recursiva GitHub va confirmar **0 fonts declarades absents** en aquest tall.

## Resultat per dimensió

**DESENVOLUPAMENT:** els serveis, adaptadors i controls nous identificats dins d'aquest **subrecorregut acotat** estan CODIFICATS I COMPOSTOS A #1147. L'entrada d'INTRANET és intencionadament una implementació preparada i bloquejada; si el requisit inclou accés operatiu visible, **aquesta part NO ESTÀ ACTIVA**. No es pot certificar **UC-009 global acabada a main** perquè la candidata és DRAFT i hi ha dependències pendents de decisions i de fusió.

**PROVES REALMENT EXECUTADES:** PHP CLI 8.4.24 i font Git exacta: `run-uc009-terminal-response-pure.php` **25/25 PASS**, `php -l` **4/4** per l'arbre aïllat necessari i SHA **4/4**. Els resultats UC-054, altres runners UC-009 i les proves locals històriques conserven l'atribució **als seus propis SHA** (vegeu evidències per runner), no es computen com a suite combinada del HEAD d'aquesta PR.

**PROVES ESCRITES I NO EXECUTADES EN EL COMPOST:** dues regressions MySQL de banderes de revisió, proves de dos intents empatats/registre FK i hash, tests UI/Node, anàlisi de concurrència, base MySQL8, E2E, contractes HTTP/mTLS/HMAC/RBAC/CSRF de l'entorn. Els runs d'Actions sense passos són **infraestructura sense prova funcional**, ni PASS ni FAIL de codi.

**VERIFICACIÓ D'ENTORN I DESPLEGAMENT:** NO EXECUTAT/NO AUTORITZAT. Dues entrades PHP d'INTRANET retornen 503 **abans de carregar sessió**. PROD desactivat per defecte. No s'ha modificat BD física, fet FTP, enviat AEAT o desplegat res. **NO-GO PRE/PROD.**

**PENDENTS EXTERNS DE DESENVOLUPAMENT/DECISIÓ:** #723 per deltes fiscals documentals i procediments anul·lació/subsanació dels seus casos; #732 per seguiment de font #213 i evidència històrica; #924 per ratificació de política de capçal/HOLD; #922 UC-077 per recuperació de stale locks, si en calia la dependència segons el recorregut. Cap d'aquests fronts no es declara integrat a main per existència en aquesta PR.

**Integració posterior:** abans d'autoritzar un merge, tornar a fixar HEAD de main i PR #1147, comparar els blobs divergents, impedir merge en paral·lel de les fonts #1026/#995/#979/#975/#877/#924/#922 sense reconciliació, i mantenir un gate de publicació independent. Aquest document no és una ordre de merge, activació ni deploy.


## Comprovació final de divergències abans d'integrar

El 21/10 s'ha fet una **comparació de tres arbres Git complets no truncats** (no limitada als 300 paths de `compare_commits`): base `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`, main `659f6d633f37f4b6ad07d196b7c41869fa020d3a`, candidata `28632f95294b20bcf07b9839e7c7605b4aa43b9f`. De 21 fitxers amb canvi tant a main com a la candidata des de la base, **20 tenen blobs idèntics**. L'única divergència és `sif/config/pay-domain-deployment.json`: main blob `5472b4dcab7afdc9d0f47d026742b43758fb6b7d` i candidata `e2b4857b5127bb1793b79bf6183ff03835aa0531`. **És divergència adaptada i deliberada**, ja que la candidata preserva el main fusionat i incorpora serveis AEAT nous i tres serveis PACK de consulta ja presents físicament. No s'ha fet merge ni rebase d'altres fronts.

**Procedència final comprovada abans d'aquest annex:** PR #1147 `28632f95294b20bcf07b9839e7c7605b4aa43b9f` OPEN/DRAFT, `mergeable=true` segons GitHub. Manifest de 73 paths propietaris (**50 exactes, 23 adaptats**) i 65 complementaris: **138/138 pins Git coincidents** i 139 files de diff inclòs el manifest, sense cap fitxer fora d'inventari. La clausura física recursiva anterior del release contenia **972/972 PAY, 127/127 WEB i 676/676 runtime WEB** i 81/81 fitxers privats PAY previstos; no hi havia fonts absents. Són comprovacions estàtiques de Git, no de desplegament o d'execució nativa.

**CI actual d'aquest HEAD:** runs `39578897726` (UC-009 integració offline) i `39578897422` (pures) mostren `failure` amb `steps=0` i `runner_id=0`. Per tant, les proves no han arribat a començar a GitHub. El runner de terminals **25/25 PASS** s'ha reexecutat de forma local a PHP 8.4.24 amb els quatre blobs exactes; MySQL, browser, AEAT i el gate de checkout compost segueixen NO EXECUTATS. No s'ha activat 503 ni enviat SOAP.

**Dictamen acotat sobre la branca:** el subrecorregut de remissió/ledger/consulta/conciliació que aquesta UC implementa té el **CODI DE DESENVOLUPAMENT PREPARAT I CONSOLIDAT A LA CANDIDATA**, i no s'ha detectat cap altre path de codi propi de la UC-009 absent després de la comparació i la recuperació additiva. La **UC-009 global a main NO ESTÀ ACABADA**: la PR segueix en branca, el panell no és accessible (503 per disseny), i les decisions o dependències d'altres UC no se substitueixen per aquest dictamen. Qualsevol main/HEAD nou exigeix recalcular el control de tres vies abans del merge.


## Addenda 21/10/2026 — correcció executiva del verificador de procedència

**Tall reauditat:** `main@cf72f8b37c44f1ff9564b32d985e19d077ce3b31` i `#1147@db6da971c9532c2ccc561553eb4a079e0abc1af0`, tres arbres Git complets no truncats des de `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. Hi ha 561 paths nous/diferents a main, 139 a la candidata i 21 compartits (20 blobs exactes i una divergència deliberada a `sif/config/pay-domain-deployment.json`). El manifest candidat conserva les 965 entrades SIF de main i hi afegeix set dependències (972 SIF/127 WEB/676 WEB-runtime; arrays WEB disjunts).

**Defecte reproduït, contracte executable sobre fonts Git exactes:** el verificador de procedència reconeixia 73 fonts, amb 50 `EXACT_SOURCE` i 23 adaptades, però les comprovacions `file_counts` conservaven els valors 53/20. El JSON real declara 73/50/23 i 65 auxiliars; els 138 SHA pinats eren vàlids. Per tant el checker original produiria `UC009 provenance count drift` i exit 1 encara que tots els fitxers fossin correctes. És una fallada del codi del gate; no és una prova d'error de GitHub Actions o MySQL.

**Correcció publicada a la candidata #1147:** dos literals obsolets de `documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php` corregits a 50/23 i SHA d'aquest checker i del dossier repinats al manifest. No es modifiquen altres fonts, worker, transport, `original/`, `codi-drive/`, secrets, flags, BD o entrades 503. La comprovació read-only del contracte per JavaScript sobre PHP original + manifest real: **abans FAIL, després PASS**. Prova addicional necessària: executar checker PHP i suite en checkout complet, i verificar els 138 blobs després del commit; l'anàlisi de fonts no és una execució PHP nativa.

**Estats pendents:** MySQL, enviament AEAT TEST, HTTP/navegador/CSRF/RBAC, concurrència, entorns i desplegament NO EXECUTATS. CI amb passos absents no equival a PASS. #723/#732 i política UC-054 encara obertes. PR DRAFT, intranet 503 i PROD OFF; UC-009 global no tancada.


## Addenda de clausura 21/10/2026 — dependències transversals de publicació no declarades

**Segona comprovació independent:** arbres Git recursius complets de `main@cf72f8b37c44f1ff9564b32d985e19d077ce3b31` i candidata `#1147@3194a7dc527cdba682bec9e8ec76567360833411`. Les 1.775 declaracions de fitxer de la candidata (972 SIF, 127 WEB i 676 WEB-runtime) existeixen físicament, sense duplicats als grups ni intersecció WEB. **Això no vol dir que totes les fonts noves de main siguin al manifest.**

Amb el mateix contracte de font del verificador `sif/tests/run-pay-main-manifest-parity-no-db.cjs` (`sif/src/**/*.php`, `sif/public/api/**/*.php`, `sif/database/migrations/**/*.sql`), hi ha **769** fonts runtime PHP/SQL a main, de les quals **nou no estan declarades al manifest ni existeixen encara a la branca antiga**:

- Propietat del front **UC-063**, integrades a main via `69f3696fcd0de263e0c15e0880e0a80e51eb2ca5`: `sif/database/migrations/2026_10_12_000015_group_school_payer_assumption.sql`, `sif/database/migrations/2026_10_12_000016_group_school_administrative_evidence.sql`, `sif/public/api/groups/school-payer.php`, `sif/src/Service/GroupSchoolPayerTakeoverCommitService.php`.
- Propietat del front **UC-088**, canvis posteriors de main: `sif/src/Repository/PackRecipientLockedUnbilledScopeRepository.php`, `sif/src/Service/PackRecipientCommercialPartyMutationGuard.php`, `sif/src/Service/PackRecipientCommercialPartyPreparation.php`, `sif/src/Service/PackRecipientPaymentSlicePlanner.php`, `sif/src/Service/PackRecipientScopedPaymentConsentPolicy.php`. Commits de procedència com `8ec640106ef3838db20306bb457a7dbf369f4f21`, `3ce7c07bcaa3d9b6eff77373ca5c226e1940c49c` i `932ca8cf3b0a620a4d7cd574ded00b289e004ec6`.

**Classificació:** no és funcionalitat AEAT pròpia absent ni un defecte que calgui corregir des de la UC-009 en competència amb aquests fronts. És una **dependència transversal de clausura del paquet PAY** i un **bloqueig de release**: la futura integració amb main ha de recuperar els nou fitxers des del main actual i el propietari del manifest ha de declarar, revisar i provar la cobertura física corresponent. `0 fitxers declarats absents` no substitueix el gate de `0 fonts runtime noves no declarades`. No es copien ara aquests fitxers ni es canvien manifest PAY, migracions, productors UC-063/088 o flags. **SUPERADA PER aquesta distinció únicament qualsevol lectura de l'auditoria anterior que considerés la paritat del JSON suficient per autoritzar release.**

**Prova local reproduïble (no checkout):** PHP CLI 8.4.24, fixture fidel a la condició de recomptes de la funció PHP, **4/4 PASS**: 53/20 rebutja el manifest vàlid, 50/23 l'accepta i dos casos amb recompte incorrecte fallen tancat. La comparació de tres fonts Git completes i dels 138 SHA re-pinats també és **PASS estàtic**, no PHP lint del checker complet ni l'execució del workflow. Executar el checker oficial en checkout complet continua **NO EXECUTAT**; no se'n declara la suite verda.

**Gate posterior obligatori:** revalidar main i candidate HEAD, comprovar `run-pay-main-manifest-parity-no-db.cjs` contra arbre Git de main, reparar omissions des dels seus propietaris, executar el checker PHP complet i les proves natives/entorn autoritzades abans de GO de paquet. No es fa merge, DDL, FTP, SOAP, activació ni desplegament.


### Precisió de la fotografia posterior de main — 21/10/2026

Després del tall `cf72f8b...`, main ha incorporat **cinc commits i cinc paths modificats** fins a `917a77c4c9e3547e31fae4ad6826cbf01428d0f2`, entre ells `sif/src/Repository/PackRecipientCommercialPartyLockedPreviewRepository.php` del front UC-088. La comparació dels arbres Git complets en aquest segon tall dona **770 fonts SIF PHP/SQL runtime**; el manifest de `main`, sense canviar el seu SHA `5472b4dcab7afdc9d0f47d026742b43758fb6b7d`, només declara 965 fitxers SIF i **no inclou 13 fonts runtime**. La candidata UC-009 **sí inclou tres d'aquestes 13 fonts** (`PackReturnFiscalProjectionPolicy.php`, `PackReturnReceiptStatusPolicy.php` i `RedsysPackPaymentStatusService.php`), però encara li falten **10 fonts** del main nou: les nou enumerades abans més `PackRecipientCommercialPartyLockedPreviewRepository.php`.

**Límit temporal explícit:** la llista de nou de la secció anterior és certa per `main@cf72...`; la xifra actualitzada a `main@917a...` és deu absències a la candidata i tretze omissions al manifest propi de main. Les declaracions que la candidata sí té continuen totes resoltes físicament, cosa diferent de cobrir la font runtime completa de main. **NO-GO del paquet** fins a reconciliació autoritzada i revisió del front propietari del manifest; cap fitxer UC-063/088 ni config de release s'ha recuperat en aquest lot. Quan main torni a avançar, cal repetir el diagnòstic en lloc de donar aquestes xifres per permanents.
