# UC-003 — Consolidació postmerge del nucli asíncron (18/10/2026)

**Objectiu:** consolidar les correccions selectives i documentar la qualificació **de desenvolupament** separadament de les proves i de l'operació real. Aquest dossier supera parcialment els estats històrics dels dossiers 16, 19, 20, 21 i 22 **únicament en allò que GitHub acredita com a fusionat**; no esborra evidències ni supera cap gate d'entorn.

## SHA, PR i fonts contrastades

- Repositori: `orgmeriemprismacat-del/verifactu`.
- `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27` després del merge [#1112](https://github.com/orgmeriemprismacat-del/verifactu/pull/1112) → `8d22428c69ede6741a7ce582ea337619f1e5ade6` i [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) → `2d96380637cbbe4161d45033ea33ce8bbbc0ec27`.
- #994 i #1014: terminal i persistència integrats abans; #901: CLI fail-closed integrat.
- Blob main després de la fusió: `sif/src/Repository/RedsysNotificationRepository.php@f3b36682c0ef3013c0392319ba9341e898ac4e92`; `sif/src/Service/RedsysCallbackWorker.php@0d87c9cdd9c360778e6c5481c5d7be4b359e51ca`.
- Proves conservades als mateixos blobs: `run-uc003-notification-order-exact-no-db.php@e93b394bb9c6b69bc83d609122c50805b54c7485` i `run-uc003-postterminal-release-no-db.php@e8d3e01549324ef3c613e7eec21c9516500cd4c0`.
- Documentació nova de decisió aprovada: `DEC-GOV-UC-DEV-2026-10-16-01` (origen PR #966). No canvia política fiscal/comercial.

## Recorrregut canònic i errors

1. **Entrada Redsys:** `sif/public/api/redsys/callback.php` i `RedsysSignatureValidator` verifiquen el callback bancari; la custòdia signada és durable i **no** factura des d'HTTP. UC-051 #968 porta anomalies de receptor i quarantena, no es considera integrada.
2. **Intenció / notificació:** `RedsysCallbackService` correlaciona `DS_ORDER`, import, moneda, terminal, expiració i estat. `RedsysNotificationRepository` fa lookup de la mateixa ordre **en binari** incloent relectures després de 1062. `redsys_notifications` guarda l'evidència de notificació; les denegades no encuen liquidació, tardanes van a REVIEW i incidència.
3. **Cua / claim:** `redsys_callback_queue`, `RedsysCallbackQueueRepository` i `process-redsys-callback-queue.php`: `QUEUED/RETRY → PROCESSING`, id de worker, `LOCKED_BY+ATTEMPTS`, reaper per leases obsolets i lock de sessió `DS_ORDER`. El worker revalida el claim i el journal abans de cap assentament.
4. **Negoci i persistència:** `RedsysCallbackDispatcher` selecciona handler per `SOURCE_TYPE` i instantània; serveis SIF creen/imputen cobrament, factura i assignacions sense doble CHARGE/FACTURA en replay ni inventar pagament per retorn del navegador. CURS pot reutilitzar una factura UC-004 prèvia; PACK/GRUP/USOC i multipagador estan subjectes a les seves UC/decisions.
5. **Postcommit i notificacions:** `RedsysLegacySyncingProcessor` projecta al WEB/llegat i a les cues/outbox de notificació segons variant; document fiscal, PDF/QR, AEAT i SMTP són consumidors de les UC corresponents, no comprovats aquí.
6. **Finalització:** només `ok===true`, `uuid_factura` i `uuid_payment` vàlids acaben en `PROCESSED`. Errors transitoris fan RETRY (1/5/15/60 min); errors funcionals o esgotats fan INCIDENT amb journal/redacció. Un claim caducat no modifica el nou owner. Si falla `RELEASE_LOCK` abans del terminal, deixar `PROCESSING` i propagar error perquè el reaper controli la recuperació; si falla després de `PROCESSED`, conservar el terminal i no obrir un incident o retry contradictori.

## Promoció i estat dels fitxers

| Component | Estat al tall | Font/decisió |
| --- | --- | --- |
| Callback, signatura, intenció, cua/fencing, dispatcher, classificador | **JA CONSOLIDATS** a main | #898, #901, #994, #1014 i altres aportacions prèvies |
| `RedsysNotificationRepository.php` | **ADAPTAT I FUSIONAT** | #1112, lookup binari i replay 1062 exacte |
| `RedsysCallbackWorker.php` | **ADAPTAT I FUSIONAT** | #1043, error RELEASE_LOCK pre/postterminal |
| Runners, workflow i dossiers 21/22 | **CONSOLIDATS** amb els deltes originals | #1043, #1112 |
| Governança `DEC-GOV-UC-DEV`, registre, README, dossier 16 | **EN CONSOLIDACIÓ DOCUMENTAL** en #966 | Aquesta PR, sense reemplaçar el registre actual |
| `codi-drive/` i `original/` | **SUBSTITUÏTS COM A RUNTIME FISCAL**, fonts de contrast | Mai editats ni promocionats en bloc |
| Receptor anòmal UC051, manifest/GRUP, preflight UC052, projeccions WEB | **DEPENDÈNCIES D'ALTRES FRONTS** | #968, #976, #1042, #946, #856 segons subrecorregut |

El codi canònic de `web/` i `sif/` té guards i separacions que no apareixen en les còpies de referència. **Diferent de l'origen no vol dir incorrecte.** No s'ha identificat cap fitxer original segur i encara absent del nucli compartit que s'hagi de promocionar en aquest lot.

## Evidències: PASS / FAIL / NO EXECUTAT

- **Prèvies, atribuïdes a blocs exactes sense cap canvi funcional en la reconciliació:** #1112, 11 PASS / 0 FAIL i 2 lint PASS (PHP 8.4.24, PDO simulat); #1043, 10 PASS / 0 FAIL i lint dels PHP afectats (PHP 8.4.24, dependències simulades). Les fonts finals tenen exactament els mateixos blob SHA. No s'han reexecutat aquestes suites en el canvi només documental.
- **Revisió estàtica posterior al merge:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27`, manifest PAY `sif/config/pay-domain-deployment.json@63ceaac7b7af98a474d58a39c9fb898f425a3ed4` (956 entrades SIF, 124 WEB); la llista del runner UC003 `b3b87c1770638e055b78d447200a68eb8b30d496` exigeix 23 core + 2 projecció, **25/25 declarades, zero duplicats**, comparades sense executar el PHP. No és un build.
- **NO EXECUTAT expressament:** runner canònic de recuperació de 20 escenaris en checkout complet, MySQL 8 / dues sessions / reaper real, sandbox Redsys, liquidació econòmica E2E, callbacks concurrents, codis AEAT, SMTP, PDF/QR, bundle físic PAY, DEV/PRE/hosting, cron i flags. Cap FAIL de CI pre-runner no és FAIL funcional.
- **FAIL:** cap defecte conegut encara reproduït i sense correcció dins **aquest nucli acotat**, sense generalitzar a les altres UC. La prova negativa històrica de #1112 tenia 6 FAIL esperats amb el codi anterior, superats en el candidat.

## Conclusió i pas posterior

**DESENVOLUPAMENT DEL NUCLI ASÍNCRON UC-003: ACABAT I INTEGRAT EN CODI per l'abast revisat.** La certificació és estàtica i acotada: la UC completa, les variants fiscals multireceptor, la composició física del release i el cobrament real **NO estan certificats com a VERIFICATS o DESPLEGATS**. Les proves d'entorn ajornades no creen per si soles una tasca de codi, però qualsevol error reproduït ha de reobrir-se per la seva UC i front propietari.

**SUPERADA PARCIALMENT PER aquest dossier:** la foto històrica de [16](16-certificacio-desenvolupament-2026-10-16.md) que proclamava desenvolupament acabat abans de corregir #994/#1014/#1043/#1112, i les notes de [19](19-release-closure-2026-10-16.md)/[20](20-classificador-terminal-tipus-2026-10-16.md) que presentaven tres dependències del manifest com a encara absents del main antic. Les notes i evidències per SHA continuen sent històriques, no s'esborren.

**Cap desplegament, migració de BD, FTP, cron, flag, secrets ni connexió a diners reals.** El merge de codi no és una ordre d'activació.
