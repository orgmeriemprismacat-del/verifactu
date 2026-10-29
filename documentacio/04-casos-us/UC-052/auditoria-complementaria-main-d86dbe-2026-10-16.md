> **Tercer tall de `main` verificat:** `b3673d625adf2ded061e26f5eda278ae0b26a674`. Comparació des de `d457be972dbef5c3a3f210e652a7c494d8e2f3ca`: 10 commits addicionals només a decisions/fitxes UC-020/020a/UC-107 i fitxers de preu/inscripció WEB, **cap ruta Redsys/UC-052 ni classe SIF d'aquest recorregut modificada**. Els SHA dels fitxers auditats continuen vigents; no s'han incorporat les PR #919/#976/#994. Aquesta és una instantània: altres fronts poden moure `main` després.

> **Reconsulta de `main` durant la publicació:** ha avançat fins a `d457be972dbef5c3a3f210e652a7c494d8e2f3ca` (12 commits després del tall `d86dbe48...`). La comparació mostra **només 8 paths canviats d'UC-107/WEB**, cap fitxer UC-052 ni del nucli Redsys afectat. Per tant, la matriu de blobs d'aquesta UC es manté aplicable al tall avançat; cap canvi d'un altre front no es considera promocionat a #919. Aquest és un segon tall contrastat, no una fusió d'aquesta candidata.

# UC-052 — auditoria complementària de cua Redsys i consolidació selectiva (16/10/2026)

> **Tall nou i independent.** No es presumeixen vàlides les auditories prèvies; les seves proves i SHA es preserven com a històric. Cap afirmació d'aquest document acredita hosting, CI, fusió ni explotació.

## Fonts i SHA efectivament examinats

- `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`, contrastat amb `AGENTS.md`, `README.md`, `sif/README.md`, `documentacio/README.md`, `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md` (DEC-GOV-2026-10-11-01).
- UC-052: fitxa i UML a `documentacio-pendent-validacio/` (no promocionats automàticament), dossier canònic i estat de desenvolupament de la candidata #919. Dependència funcional UC-003, #994 i la CLI de #976; decisions d'intenció/callback i idempotència de Redsys.
- PR [#919](https://github.com/orgmeriemprismacat-del/verifactu/pull/919), candidata de diagnòstics `audit/uc-052-redsys-queue-health-20261015`, baseline històrica `79df62650dae26e1fefddb3b0214724e1654e394`; amb commits nous de la mateixa branca detallats més avall. En comparar amb main a l'inici: 18 commits ahead / 361 behind; no es fa merge/rebase ni es reemplaça main per la branca.
- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976): CLI compartida amb fix C02 `b10b22b6b40cc185760ac214c1a9b15a5d0c6bb0`, script blob `8d05b39845751d936058ed3b21fbce33f5613c08`; HEAD posterior observat `37a32e004d44e8244a3d9d1f0ac8b2d44a6e1b1f`. Altres fronts mouen aquesta branca en paral·lel; no editar el seu runtime ni el manifest.
- [#994](https://github.com/orgmeriemprismacat-del/verifactu/pull/994): HEAD `8a490c8e3e452db1742441c437ba773bae659e06`, correcció del resultat terminal/normalització del `fiscal_status` abans de `PROCESSED`. No integrada.
- SHA indicats = revisió de fonts Git; no es confonen amb fitxers desplegats.

## Recorregut real, dependències i fronteres

| Fase | Entrada / responsable / persistència | Comportament comprovat estàticament a main |
| --- | --- | --- |
| Ingrés | `POST /api/redsys/callback.php`, validador de signatura, lock per DS_ORDER, `RedsysSignedCallbackEvidenceRepository` | MAC/comerç, custòdia de rebut signat; contradicció/clau retirada exigeix REVIEW, no assentament fiscal directe. |
| Intenció i enqueue | `RedsysCallbackService`, `redsys_payment_intent`, `redsys_notifications`, `redsys_callback_queue` | Igualtat literal d'ordre, imports/divisa/terminal; transacció; una notificació genera com a màxim un job, replays consulten l'existent. Autorització caducada/no PENDING: REVIEW. |
| Worker | CLI `sif/scripts/process-redsys-callback-queue.php`; repositori de cua | Claim de QUEUED/RETRY degut amb `SELECT ... FOR UPDATE`, `ATTEMPTS+1`, `LOCKED_BY` i `LOCKED_AT`; guard productiu explícit. |
| Liquidació | `RedsysCallbackWorker`, lock ordre, `assertClaimOwned`, `assertWorkerMaySettle`, dispatcher de variants | Cap efecte abans de confirmar propietat/generació i evidència autoritzada. Resultat SIF i projeccions de WEB/legacy/outbox per servei específic; no certificar cada variant per la mera presència d'un handler. |
| Terminal i recuperació | `RedsysCallbackQueueRepository`, `IncidentRepository` i journal | `PROCESSED` conserva RESULT_JSON i UUIDs; CAS STATUS+LOCKED_BY+ATTEMPTS. 409/422 -> INCIDENT+journal OPEN; tècnic -> RETRY 1/5/15/60 minuts, fins a límit de 5 del CLI. Reaper de lock >15m prova l'advisory lock del mateix ordre abans de recuperar. |
| Consulta/operació | `verify-redsys-callback-queue-health.php`, `inspect-redsys-callback-queue.php` en #919; `preflight-redsys-callback-queue.php`; `POST /api/incidents/manage.php` | Diagnòstics SELECT-only; errors constants sense detalls secrets. Endpoint d'incidències té autenticació/rols i journal propi: assignar/resoldre no reencua una feina fiscal. |

**Errors i recuperació:** KO o contradicció bancària no es reintenten com a èxit; un callback absent no es substitueix pel retorn del navegador; si es perd la resposta després del commit econòmic, l'única recuperació acceptable és idempotent sobre l'efecte existent. `PROCESSED` no equival a PDF READY, AEAT acceptada, SMTP enviat ni estat acadèmic efectiu: els seus consumidors tenen cues/validacions separades. Cap nova ruta pública de control del worker ni botó de replay es crea.

## Matriu de procedència i promoció

| Fitxer / bloc | Blob verificat | Classificació |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | **Ja consolidat** a main. |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | **Ja consolidat** a main. |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | **Ja consolidat**, amb CAS/reaper/lock. |
| `sif/src/Service/RedsysCallbackWorker.php` | main `3758593ff86ec2f136b22ac6612fe9a832befc94` | Core **ja consolidat**; validació terminal addicional **pendent de promoció de #994**. |
| `sif/src/Service/RedsysCallbackDispatcher.php`, `RedsysLegacySyncingProcessor.php` | `46ab4f38ab819494fc46670826b1a737c7d946aa`; `9465957d4b90405398ce73223e9e507bd584b639` | **Ja consolidats**; projeccions reals d'entorn pendents de verificar. |
| `sif/scripts/process-redsys-callback-queue.php` | main `17cc36476afbdb97685502893b78b419cbc07ad3`; #976 `8d05b39845751d936058ed3b21fbce33f5613c08` | Script compartit **adaptat en #976**, **pendent de promoció**; no competir. |
| `sif/scripts/verify-redsys-callback-queue-health.php`, `preflight-redsys-callback-queue.php` | #919 `54eed805c12b96a0ea3f6350096c9a80ded28aee`; `c124cde1ed371d53c4e4e8843ba2b215a46a119a` | Diagnòstics **adaptats, pendents de promoció #919**, amb parser/arrencada fail-closed. |
| `sif/scripts/inspect-redsys-callback-queue.php` | #919 `e0e9556538a91e16c0ff654bcc7d70c7bfaa4119` | **Adaptat i publicat en #919**, encara NO a main. |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | **Substituït** com a via de liquidació fiscal; immutable, NO promocionar. |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` | `ac472b2073243441d1a74fcc7b7eb26e115da42d` | **Substituït com a worker**; referència de contrast, mai carpeta de desenvolupament. Inclou guards de signatura/cutover absents de l'original; diferència ≠ incorrecció. |
| `sif/config/pay-domain-deployment.json` | #976 `7834898f0cffdb6eb969fd3b375addb4180ac0e6` | **Pendent de promoció / adaptació pel front #976**. Omet 2 scripts diagnòstics UC-052, encara que inclou classifier i bridges; no tocar en #919. |
| Hosting, dades, cron, permisos i flags reals | — | **Pendent de determinar**; no són demostrats pel Git. |

El `codi-drive` conserva variants històriques i adaptacions sobre Redsys i WEB; copiar-ne callbacks antics recuperaria `INSERT factures`, mutacions de matrícula i SMTP directe. Aquestes funcions no es traslladen al SIF. Migracions existents s'inventarien, mai s'apliquen en aquesta auditoria.

## Correcció pròpia en #919 — inspector de PROCESSING

**Defecte:** una feina amb `STATUS=PROCESSING`, propietari definit i `LOCKED_AT` massa antic no quedava marcada per revisió, tret que manqués propietari. **Canvi:** SELECT preparada amb threshold de 15 minuts, `STALE_PROCESSING_CANDIDATE`, camp de resposta `stale_processing_candidate` i inclusió de la candidatura a `requires_review`. Amb propietari i lock recent el nou indicador és `false`. És una **pista operativa, no una autorització de reclaim**: un worker viu pot mantenir l'advisory lock més de 15 minuts.

Commits publicats:
- [3c74e06](https://github.com/orgmeriemprismacat-del/verifactu/commit/3c74e06c8fb62a44a4e1df645f5d8b167987d5e7) — consulta i projecció read-only.
- [e8765ed](https://github.com/orgmeriemprismacat-del/verifactu/commit/e8765ed68b130d2608ee14784bd502af7a6de347) — fixture de 20 casos ampliada amb PROCESSING antic/actiu i bindings de 3 paràmetres.
- [a83391b](https://github.com/orgmeriemprismacat-del/verifactu/commit/a83391b444d6005c8825fcc308028f33a63720ed) — correcció de quoting de `'PROCESSING'` en el SQL PHP. El blob definitiu `e0e9556...` supera lint; el commit inicial per separat no és un estat executable de referència.

## Bloqueig de composició del paquet (C04) — propietat #976

El builder `sif/scripts/build-pay-dev-overlay.cjs` només copia a PAY els paths de `sifFiles`. Al manifest #976 observat encara no consten ni `scripts/verify-redsys-callback-queue-health.php` ni `scripts/inspect-redsys-callback-queue.php`. **Un script a main o en una PR no apareix per art de màgia al paquet PAY**. Sense canviar manifest compartit, publicat el test read-only `sif/tests/run-uc052-release-manifest-contract.php` ([c54126c](https://github.com/orgmeriemprismacat-del/verifactu/commit/c54126c3e2bdb23cd0fc3464112a8b32590d916f)). Test de contracte **FAIL esperat** pel manifest observat; control sintètic complet PASS, control sintètic incomplet FAIL esperat. No afegir aquest gate amb manifest incomplet a CI com si fos verd. Defecte/paths/prova notificats al [comentari de #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6217431073), sense crear manifest competidor. Reconciliar amb qualsevol canvi posterior abans de promoure #919.

## Proves d'aquesta continuació i evidència

**Executat aquí, PHP 8.4.24:** `php -l` sobre script inspecció **PASS**, el fitxer local comprovat per `git hash-object` = blob Git `e0e9556538a91e16c0ff654bcc7d70c7bfaa4119`. Mateixa verificació/lint sobre test manifest blob `340b90f960806ba9cef31ab921dd6b08b588e487` **PASS**. Inspect CLI exacta sota 10 casos de procés amb `PDO` fals/config privada: **10 PASS / 0 FAIL**, sense connexió real, amb ordres exactes, SQL només SELECT, 3 binds, retard 15m, propietari antic vs actual, incidents, absència, injecció, excepcions redactades. Contracte de release: **2 controls sintètics PASS / 0 FAIL** (permet manifest complet; rebutja manifest incomplet). El manifest efectiu de #976 s'ha inspeccionat per lectura de Git, no s'ha executat PHP contra la còpia íntegra del manifest remot. [Evidència estructurada](evidencia-observabilitat-main-d86dbe-2026-10-16.json).

**Execució addicional exacta posterior:** el fitxer `sif/tests/run-uc052-inspect-cli-no-db.php` s'ha copiat byte a byte des de GitHub, verificat per `git hash-object` contra blob `578e4a1e69c44826607a473542342ffe411609ef`, i `php -l` PASS. Execució `php sif/tests/run-uc052-inspect-cli-no-db.php` (en fixture local idèntica en estructura a `sif/`, PHP 8.4.24): **20 PASS / 0 FAIL**, amb `source_git_blob=e0e9556538a91e16c0ff654bcc7d70c7bfaa4119`, inclosos `PROCESSING` antic/actiu, validador d'ordre, 3 paràmetres, redacció i errors. Són proves amb autoload/config i base de dades simulats, **no MySQL**. Lint del script i dos runners exactes: 3 PASS. Els **10 PASS de procés aïllat addicionals** revaliden la mateixa superfície amb una fixture alternativa, per la qual cosa no s'han de presentar com a 10 E2E independents. **Històric NO reexecutat amb el checkout íntegre en aquest lot:** els 87 PASS / 0 FAIL publicats anteriorment per #919/#976/#994 corresponen a altres SHA i fonts separades; no se sumen com a suite conjunta.

**CI remota (intent automàtic, no suite executada):** al HEAD observat `409387ef3549ac5f508703a98ad0ff92d10b8723`, [workflow UC-052 #38916071685](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38916071685): dos jobs (PHP 8.2 i 8.4) amb `conclusion=failure`, però consulta dels dos jobs amb **`steps=[]`** i logs **404 BlobNotFound**. Per tant, **CI FAIL/INFRA NO DETERMINADA; PHP DEL WORKFLOW NO EXECUTAT**, no és prova de regressió funcional ni PASS. No s'ha reexecutat manualment. 

**NO EXECUTAT / ajornat:** MySQL8 de tests descartable (no executar `TestDatabase::fresh` en BD compartida), worker concurrents en dues sessions, crash real postcommit, SIF/WEB/INTRANET entorn i schema aplicat, Redsys sandbox/HTTP, observabilitat cron/hosting, PDF/QR, AEAT, outbox/SMTP, CI remota i build complet de paquet.

## Estat/decisions pendents

**DOCUMENTAT:** aquest dossier i antecedents amb estats delimitats. **IMPLEMENTAT:** diagnòstic complementari a #919, C02 a #976 i resultat terminal a #994, tres candidates sense integració acreditada a main. **PROVAT:** controls locals específics precedents, no E2E conjunt. **VERIFICAT A HOSTING / DESPLEGAT:** NO. **UC-052 NO acabada ni GO d'explotació.**

Replay manual d'`INCIDENT` continua **PENDENT DE DECISIÓ** sobre actor/rol, comprovació de cobrament SIF, custòdia, CAS/locks i journal; no implementar `UPDATE INCIDENT -> RETRY`, botó ni rerun bancari sense aquest contracte. Cal integrar amb autorització #919 + correccions #976 i #994, composar el manifest propietari i verificar després la configuració, l'esquema real i els entorns. Cap merge, rebase, FTP, migració, bandera ni operació econòmica en aquest lot.

**SUPERADA PARCIALMENT PER aquesta revisió:** la fotografia d'observabilitat de `PROCESSING` sense distinció del lease antic que apareix en el dossier #919 anterior. La resta de l'històric, les captures de FAIL anteriors i els límits de validació d'entorn es conserven.
