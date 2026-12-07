# UC-015 — Auditoria i consolidació selectiva: lector PAY gp2/V1 sense clau activa (18/10/2026)

**Tall verificat:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Branca d'aquest lot:** `fix/uc015-gp2-missing-key-read-boundary-20261018` (cap merge ni desplegament). `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`. **Abast modificat:** únicament consumidor read-only d'enllaços de pagament PACK/GRUP i prova sintètica; no altera preu, matrícula, intenció Redsys, factura, ledger, worker, SIF, decisions fiscals, flags ni esquema BD. **UC-015 completa: NO, NO-GO.**

## Decisions vigents i fonts

- `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md` i `DEC-GOV-UC-DEV-2026-10-16-01.md`. L'estat del desenvolupament és diferent del de prova, verificació i deploy.
- `documentacio/04-casos-us/UC-015/{README.md,00-auditoria-represa-2026-10-09.md,01-fitxa-tracabilitat-2026-10-09.md,10-confirmacio-facturacio-pack-2026-10-12.md,11-web-pay-sif-pack-grup-fraccions-2026-10-14.md,14-auditoria-enllacos-gp2-2026-10-16.md}`; l'històric continua intacte. Les afirmacions de completesa d'un tall antic no acrediten el `main` actual.
- `DEC-INT-PACK-GRUP-2026-10-12-01`: cobertura real SIF, un CHARGE per rebut, imputacions per factura/inscripció, emissió només del descobert i REVIEW si no hi ha ruta fiscal legítima. La factura única com a regla general de #240 és **SUPERADA PER** aquesta decisió. No inferir suport multireceptor del planner pur #806.

## Recorregut de UC-015 comprovat estàticament

1. Catàleg i alta: `web/pagina_pack.php`, `pagina_inscripcio_pack.php`, `js1619773569/mostrarInscripcioPack.min.js`, `ajax/enviarInscripcioPack.php`. Alta de múltiples `inscripcions` PACK per `IDPAG`, reserva persistent, marcador d'ordinal/preu/descompte/RID/RH1 a `OBSERVACIONS`, concurrència/idempotència UC-107. Aquest writer encara té canvis de cèntims, forma POST i recuperació postcommit **només a #1138**.
2. Invitació i privadesa: `web/templates/inscripcions/enviamentPack.php`, URL PAY del mateix entorn `/pagaments/#<token>`; `sif/src/Http/PayBrowserPrivacy.php` / `PayWebRouter.php` fan intercanvi a cookie opaca. `web/js1619773569/mostrarPagamentGrupAutomatic.min.js` consumeix `ajax/mostrar_pagina_pagament_grup_automatic.php?view=...`, que obté token amb `PayBrowserAccess`, llegeix `params(keyEncriptar)` i verifica `gp2` o V1 històric. El cutover `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED` segueix OFF; gp2 exigeix TTL explícit quan s'activa, V1 té compatibilitat restringida després del cutover. **Aquest lot no altera la política de caducitat ni el secret.**
3. Revisió comercial i fiscal: `PagamentGrupAutomatic.php`, `PackCheckoutToken.php`, `PackPaymentGate.php`, `pagina_confirmar_facturacio_pack.php` i `PackBillingConfirmation.php` reconstrueixen la petició server-side i separen pagador declarat de destinatari fiscal. El client `SifPaymentIntentClient` lliura la intenció a PAY–SIF, `pagina_efectuar_pagament_grup_automatic.php` a Redsys. Les millores de sessió per IDPAG, fraccions, percentatge i retorn són candidates **#1006/#1099**, no integrades.
4. Resultat bancari i assentament: notificació Redsys signada/cua/worker `RedsysPackPaymentIntentService`, `RedsysPackInvoiceService`, `InvoiceService`; la ruta atomic compartida és opt-in en DEV/TEST per `SharedReceiptRuntimePolicy`. `SharedReceiptWorkerBridge` exigeix `SharedSingleRecipientWorkerBoundary::assertSupported`: **el runtime N F1 / un CHARGE per múltiples destinataris fiscals NO està implementat**. Ledger SIF `factura`, `factura_linia`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, relacions i outbox; projecció WEB només després de liquidació confirmada. #856 defensa fiscal en branca; #1154 substitueix en branca el `number_format((float))` del fallback legacy.
5. Documents/comunicació/recuperació: `PackPaymentNotificationService` crea outbox de rebut amb DS_ORDER i assignacions fiscals, no prova per si sol el pagament integral del PACK. PDF/QR/AEAT i correus de lliurament depenen de serveis compartits. Els reintents han de consultar primer DS_ORDER/IDPAG i estat fiscal per evitar un segon CHARGE, una segona factura o una segona alta. Fallada/bloqueig fiscal -> REVIEW; estats i retorns PACK finals continuen en PR candidates, no certificats a `main`.

## Incidència executiva corregida EN AQUESTA BRANCA

**Fitxer:** `web/ajax/mostrar_pagina_pagament_grup_automatic.php` main blob `971c6642742a18552ff6e8cf5c7921ab4288bb1f` -> candidat blob `3ff63411d2dacbd8c3dfbce1cb0717f12d4c587a`.

**Reproducció per anàlisi de font i prova PHP sintètica:** `SELECT VALOR FROM params WHERE TIPUS='keyEncriptar'` pot no retornar fila, o retornar un valor buit. El consumidor de `main` ignorava el resultat de `fetch()`, entrava a desxifrar amb `''` i classificava un defecte de configuració com HTTP 400 «enllaç invàlid». Això podria provocar que l'alumne descartés un enllaç correcte. El nou guard inicialitza la variable, exigeix `fetch() === true` i clau no buida, i dóna HTTP 503 genèric; continua preservant **HTTP 400** per tokens realment caducats/manipulats i **HTTP 200** per lectures vàlides. No filtra clau ni errors SQL al client, no obre intenció ni modifica BD. L'AJAX existent ja ofereix missatge d'indisponibilitat i orienta a consultar secretaria abans de tornar a cobrar.

**Prova versionada:** `web/tests/uc015_gp2_cookie_denial_no_db_test.php` afegeix quatre assercions: sense clau o sense fila per gp2 i V1 -> HTTP 503; manté regressions prèvies 200/400, consulta únicament SELECT i neteja del directori temporal. Blob candidat `0c6b9c4650ebd5f086f20929631977d05520e7fc`. Execució estàndard, sobre un checkout amb tots els helpers: `php web/tests/uc015_gp2_cookie_denial_no_db_test.php`.

## Inventari de procedència / paritat (SHA de blob a main)

| Fitxer | Canònic | `codi-drive/web-actual` / `original/web` | Estat i decisió |
| --- | --- | --- | --- |
| `web/ajax/mostrar_inscripcio_packs.php` | `b08dbaa7dc52` | igual / igual | **Ja consolidat** byte a byte. |
| `web/inc/buscantPacksDisponibles.php` | `2c0d85d0fff5` | igual / `025634102920` | **Ja consolidat** des de codi-drive, preservar millores. |
| `web/templates/inscripcions/enviamentPack.php` | `c1c47c2b0e7e` | igual / `d50d2439a6a9` | **Ja consolidat**; URL PAY fragment. |
| `web/Pack.php`, `InscripcioPack.php`, `EdicioPack.php` | `21be5926`, `c284326a`, `ae61424c` | diferents | **Adaptats**; no restaurar automàticament originals. |
| `web/pagina_inscripcio_pack.php`, JS d'alta | `994d1245`, `24a4c274` | diferents | **Adaptats**; no inferir defecte pel hash diferent. |
| `web/ajax/enviarInscripcioPack.php` | `2a9199ef` | `2984d114` / `817cf52d` | **Pendent de promoció #1138** (writer canònic propi). |
| `web/PagamentGrupAutomatic.php` | `b872b289` | `36f0ad92` / `172d1d17` | Adaptat; correccions compartides **propietat #1099**. |
| `web/ajax/mostrar_pagina_pagament_grup_automatic.php` | `971c6642` | `a74d0daa` / igual | **Adaptat + corregit en aquest lot**: el codi original exposava token a URL i ometia la frontera PAY; no restaurar. |
| `web/js1619773569/mostrarPagamentGrupAutomatic.min.js` | `5142a10b` | `009cea22` / igual | Adaptat, gestiona errors; sense canvi. |
| `original/web/realitzaPagamentPackAutomatic.php` | **absent de `web/`** | només històric | **Substituït/retirat**: NO reactivar escriptura fiscal legacy. |

## Dependències amb altres fronts: no duplicar

| PR | Propietat | Estat de lliurament |
| --- | --- | --- |
| [#1138](https://github.com/orgmeriemprismacat-del/verifactu/pull/1138) `a0aca003e93d` | writer WEB PACK, cèntims, POST RID/RH1 i resultat COMMIT/avisos | DRAFT, no a main. Provar import exacte, replays i fallada al COMMIT. |
| [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) `69422d069a2c` | retorn PAY→WEB, sessió per IDPAG, estat SIF de només lectura | DRAFT. Revisar sessió paral·lela, origen, venciment, prova terminal. |
| [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) `9f8114f75690` | consolidació PACK/GRUP, gate `PackPaymentGate.php`, release i manifests | DRAFT. Corregir cas `PACK_BASE=1999.98`, `PACK_DISCOUNT=0.02`, `PACK_DISCOUNT_PCT=0.00` sense fals rebuig; prova exacta i unir manifest additivament, no substituir el de main. Incorporar també helpers de #1138. |
| [#1154](https://github.com/orgmeriemprismacat-del/verifactu/pull/1154) `f54659e4a5bd` | `RedsysPackInvoiceService.php`: evitar float i arrodoniment en el fallback de rebut | DRAFT. No crear implementació paral·lela. |
| [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) `622a653e53f1` | consentiment fiscal i preflight multireceptor / journal PACK | DRAFT. Executor N F1/1 CHARGE i fiscalitat encara pendents. |
| [#899](https://github.com/orgmeriemprismacat-del/verifactu/pull/899) | validació pagador precharge | DRAFT, no modificar els seus serveis en aquest lot. |

**SUPERADA PER aquest tall** només l'afirmació operativa que una clau PAY absent ha d'aparèixer com a token del client invàlid. No se supera cap decisió comercial o fiscal ni les notes històriques de les PR.

## Proves / evidència d'aquest increment

- **PASS – executat localment (PHP 8.4.24):** `php -l` del consumidor PHP exacte publicat, Git blob local `3ff63411d2dacbd8c3dfbce1cb0717f12d4c587a` comprovat byte a byte amb `git hash-object`.
- **PASS – executat localment:** 8/8 casos de l'**endpoint exacte**, amb dependències sintètiques de només lectura: gp2 i V1 amb clau vàlida 200, clau buida 503, fila absent 503, token manipulat 400. Cap MySQL, cap correu ni xarxa real; no és el test versionat complet ni E2E.
- **NO EXECUTAT en aquest tall:** el runner de checkout complet `php web/tests/uc015_gp2_cookie_denial_no_db_test.php` (cal muntar tots els helpers del repositori en un checkout), suite `sif/tests/run-uc015-tests.php` (**requereix BD dedicada i reinicialitza el fixture**), CI GitHub amb passos, MySQL8 dues connexions, workers/queues, Redsys TEST, SMTP, PDF/QR/AEAT, DEV/PRE/PROD.
- **No s'ha fet** merge, FTP, migració, cap configuració de clau/TTL/flags ni enviament de cobrament.

## Comprovacions d'entorn després de la integració autoritzada

1. En DEV/PAY-DEV: `params` ha de tenir **una clau activa** `keyEncriptar` coherent amb el productor WEB; validar vigència de DATAI/DATAF, disponibilitat i permisos SELECT, sense imprimir-ne valor. Provar explícitament clau absent, no vigent o buida -> error temporal, no 400 de token.
2. Confirmar tots els fitxers de la release i `sif/config/pay-domain-deployment.json` (main inclou el consumidor sota `webFiles`) i `sif/config/pay-web-dependencies.json`; propietat de #1099. Revisar secret compartit i política gp2/V1 sense activar el cutover ni reemetre enllaços fins a decisió.
3. Acceptació selectiva de PACK amb dos o més cursos, mateixa persona i tercers; un pagament, fraccions, cobertura existent/mixta, desconeguts, duplicitats/replay, fallada després del COMMIT, reconciliació de fons/inscripcions, notificació/outbox i document fiscal real. Multireceptor = REVIEW fins a connector N F1 fiscalment validat.
4. Registrar captures de HTTP/ledger de TEST i PRE sense dades reals ni secrets i obtenir autorització de deploy separada.

**Resultat d'aquest lot:** un defecte de classificació de fallada de lectura corregit i provat amb doble sintètic; el desenvolupament integral UC-015 i la seva certificació continuen pendents d'integrar els altres fronts i de validar els subcasos fiscals.


## Continuació 18/10/2026 — reconciliació selectiva amb `main` avançat i ampliació de regressió

> **SUPERADA PER AQUEST ADDENDUM només la fotografia de branca/CI del tall inicial** d'aquest dossier. Els SHA antics són evidència històrica i es mantenen. No s'ha alterat cap decisió comercial/fiscal ni s'ha fet merge/deploy.

- **Nou `main` de reconciliació:** `ad46034fa540eb50013149d2db46b833623e7eac`, 115 commits posterior al tall `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. Comparació: **cap coincidència de camins** en els tres fitxers propis d'aquesta PR. L'integrador no ha recuperat cap arbre antic sencer.
- **Branca PR #1161:** l'antic HEAD `ffd12e10d9fd16172d227533def347e83a36fc84` es conserva a `backup/uc015-pr1161-before-main-sync-20261018-ffd12e10`. Nou commit reconstruït exactament sobre el nou `main`: `e32fd4cbe2e1b162f0301e5688126802ad961e50`, 3 blobs propis preservats (PHP consumer `3ff63411d2dacbd8c3dfbce1cb0717f12d4c587a`, prova `0c6b9c4650ebd5f086f20929631977d05520e7fc`, dossier `062eee4c6bd82a040de94cf1e365c2f3611718ae`). Ref actualitzada amb **force-with-lease de HEAD esperat**, sense tocar `main`.
- **Prova versionada ampliada després de reconciliar:** `web/tests/uc015_gp2_cookie_denial_no_db_test.php` també comprèn `fetch() === null` i secrets fets només d'espais, ambdós per a gp2 i V1. Commit `3cff2f98337dabea6cfdbd94929830eaa531d20c`, blob `63be139f33b4a8c142b63c40558375556133235e`. Encara **no executat en checkout íntegre**; no imputar aquesta execució a CI.
- **PASS executat en PHP 8.4.24 local (sobre el PHP exacte, hash Git comprovat):** `php -l` sense errors i **12/12 comprovacions smoke** de la ruta real `web/ajax/mostrar_pagina_pagament_grup_automatic.php` amb dobles de SELECT i desxifradors (cap DB, cap xarxa, cap Redsys). HTTP 200 gp2/V1 autoritzat; HTTP 503 secret absent, buit, només espais, `fetch=false`, `fetch=null` o excepció SELECT; HTTP 400 token manipulat o V1 no autoritzat. La prova **no exerceix la implementació criptogràfica real** perquè els desxifradors són dobles, a diferència del runner versionat pendent.
- **GitHub Actions (#1161, execució 39084779080):** job `117548946622` amb `runner_id=0`, `steps=[]`, conclusió `failure`; classificar com **NO EXECUTAT (infra CI)**, no com a test PHP fallit.
- **Dependències no integrades ni sobreescrites:** #1138 (alta PACK), #1006/#1099 (checkout/retorn SIF i manifest), #1154 (imports fallback), #856 (multireceptor). La manca d'executor fiscal multireceptor no es pot convertir en mera «prova pendent»; és **pendent real de desenvolupament**. El pagament PACK ordinari també resta per provar conjuntament.

**Proves a repetir abans d'autoritzar un merge:** `php web/tests/uc015_gp2_cookie_denial_no_db_test.php`, `node web/tests/uc015_gp2_local_http_boundary_test.cjs`, `php -l web/ajax/mostrar_pagina_pagament_grup_automatic.php`; verificar SHA final de `main` i el manifest additiu. No executar `sif/tests/run-uc015-tests.php` sobre cap BD compartida: invoca `TestDatabase::fresh()`; només una base de test explícitament aïllada i autoritzada.

**Límit d'aquesta continuació:** una correcció acotada amb regressions ampliades, sense merge, FTP, migracions, flags, SMTP ni Redsys TEST. **NO-GO UC-015 global.**


### Handoff nou a UC-128 #945 — forma de POST del confirmador PACK (sense duplicar propietat)

Lectura estàtica addicional de `web/pagina_confirmar_facturacio_pack.php@4d517d68adae86808e430b8ad4b6e66b76f64576` a main i `@710a51b8386b27bdd5a735e1e6274dc9e5236e30` a la [PR propietària #945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945): #945 **ja** denega arrays en `dni`, `nom-titular`, nom/document del pagador i CSRF, de manera que aquest lot no ha de duplicar-ho. Encara queden casts previs `(string) $_POST['pack_checkout_token']` i `(string) $_POST['idPag']`; un POST `pack_checkout_token[]=x`/`idPag[]=12` provoca warnings PHP `Array to string conversion` abans del guard, tot i que el token és rebutjat i **no s'emet factura ni cobrament**. El selector `confirmar_facturacio_pack[]=1` es pot interpretar com a inici en lloc de confirmació. Reproducció de la coerció executable amb PHP 8.4.24 local (`php -d display_errors=1 -d error_reporting=E_ALL -r '...'`) — dos warnings; **no prova E2E ni una evasió d'autorització**. Correcció de tipus i regressió de POST array delegades a [comentari #945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945#issuecomment-6252999936). Cap canvi en el seu fitxer.

## Continuació 18/10/2026 — dues claus actives no són un enllaç caducat

**SUPERADA PER aquesta addenda** la suposició del tall inicial que qualsevol `fetch() === true` i valor no buit equival a una clau de desxifrat inequívoca. En presència de dues files vigents `params(TIPUS='keyEncriptar')`, la consulta anterior sense `ORDER BY` ni comprovació d'unicitat podia desxifrar amb una clau diferent de la que va emetre l'enllaç i presentar un fals HTTP 400. No hi ha evidència de duplicats en una BD real: és una anomalia que es falla tancat preventivament.

- **Propietari:** PR #1161, fitxer `web/ajax/mostrar_pagina_pagament_grup_automatic.php`. S'ha limitat el SELECT privat a `LIMIT 2`, i només es considera clau vàlida si el primer `mysqli_stmt::fetch()` és `true`, el segon és **exactament `null`** (no hi ha cap segona fila), i la clau és un string no buit/només espais. Si el segon és `true` (una altra fila) o `false` (error), el mateix error de servei `GROUPED_PAYMENT_KEY_UNAVAILABLE` dóna HTTP 503 genèric i no exposa claus, SQL ni dades del token. No ordenem arbitràriament ni preferim l'última clau: la configuració s'ha de reconciliar administrativament.
- **Regressió:** `web/tests/uc015_gp2_cookie_denial_no_db_test.php`, doble de `mysqli_stmt` amb la segona lectura realista (`null` amb una sola fila); quatre casos nous gp2/V1 amb dues claus actives o error en la segona lectura. El doble també comprova que el SELECT tingui límit 2 i cap escriptura. Els casos previs 200/400/503, validesa V1 temporal, rebuig gp2 caducat/manipulat i absència de clau es mantenen.
- **Preflight DEV posterior a l'autorització:** consultar **només recompte i vigència** de les files `params` per `keyEncriptar`, sense imprimir-ne el valor; garantir una fila activa entre `DATAI` i `DATAF`. Reconciliar amb els enllaços emesos i la política TTL/V1 abans de revocar claus. No executar DML/migració per aquest guard.
- **Proves:** nou codi i prova publicats a PR #1161, sense BD, banc ni SMTP. La comparació estàtica de font i el contracte de regressió són revisats, però **el runner PHP versionat complet no s'ha executat en aquesta continuació**; no marcar PASS natiu fins a executar-lo. Un test de `mysqli` real, PAY-DEV amb una/dos claus i E2E queden expressament posteriors.
