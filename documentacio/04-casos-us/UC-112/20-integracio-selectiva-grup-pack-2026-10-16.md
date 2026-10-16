# UC-112 · Consolidació selectiva GRUP/PACK sobre main — 16/10/2026

> **ESTAT POSTMERGE VERIFICAT — 16/10/2026:** la [PR #981](https://github.com/orgmeriemprismacat-del/verifactu/pull/981) ha estat **fusionada** a `main@070d8827d0d6353c3694fcaa6d0a2895b8756e6b`. Els guards de reús UTC GRUP (`30e1145dc096758e534c42cfd90e0501403f7e94`) i PACK (`fd3acea2b09ab81a5836b5e419685b688381cb32`) i totes les regressions UC-112 estan ara **INTEGRATS A MAIN**. La PR #935 s'ha tancat **SUPERADA PER #981**, sense merge duplicat. **108/108 PASS PHP 8.4 local**; CI GitHub `steps=[]`/no executat, MySQL/Redsys/E2E/entorn NO EXECUTAT. El codi d'expiració queda integrat, però **UC-112 global PARCIAL / NO-GO d'entorn**, no desplegada. Cap FTP/DDL/flags. Les notes anteriors «pendent de promoció» d'aquest dossier queden **SUPERADES PER** aquesta comprovació de `main`.


**Baseline comprovat:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. **Estat del lot:** implementació GRUP/PACK preparada sobre el main vigent, amb proves PHP aïllades superades. L'acceptació de la UC completa i els entorns **continua NO-GO** fins a verificació de MySQL/Redsys i del recorregut aplicable. Aquest dossier no acredita cap desplegament ni activació.

## Objectiu i invariant vigent

La UC-112 congela la compra abans del TPV. El snapshot comercial/fiscal es vincula a la intenció identificada per `DS_ORDER`; el retorn de l'intent no pot autoritzar una compra modificada ni reobrir el pagament després del venciment.

**Regla temporal revalidada:** en reutilitzar una intenció de pagament especialitzada de GRUP o PACK:
1. validar primer el snapshot/identitat i `STATUS=PENDING` i, en PACK, l'absència de notificació existent;
2. quan `EXPIRES_AT` és no buit, interpretar-lo en UTC, amb format exacte `Y-m-d H:i:s` sense dates normalitzades automàticament, i exigir futur estricte;
3. rebutjar dades temporals vençudes o invàlides amb conflicte (409), sense esborrar la intenció ni crear una autorització substitutiva silenciosa;
4. conservar `NULL` històric per compatibilitat, sense inventar TTL nou;
5. deixar els callbacks tardans amb evidència bancària i `REVIEW` per a conciliació; mai eliminar el cobrament real ni duplicar factura/CHARGE.

La protecció del creador genèric de `RedsysPaymentIntentService` i la correlació exacta del callback ja estan integrades a main per **#875**. Aquest lot no les sobreescriu ni reimplementa.

## Procedència i classificació de fitxers

| Fitxer canònic | SHA abans | SHA del lot | Classificació |
| --- | --- | --- | --- |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | `97df39103957c7d6090bc76d415f43a003690522` | `30e1145dc096758e534c42cfd90e0501403f7e94` | Adaptat selectivament des del guard UTC de **#852**, sobre main |
| `sif/src/Service/RedsysPackPaymentIntentService.php` | `188bfcb1ee149020ea357bf22d44d1a75ca15f13` | `fd3acea2b09ab81a5836b5e419685b688381cb32` | Adaptat selectivament des del guard UTC de **#856**, sobre main |
| `sif/src/Service/RedsysPaymentIntentService.php` | `4093537bfbc757ba503a2fcd16ba0f6ec28ec658` | Idèntic a main | Ja consolidat per **#875**, sense transplantar l'antiga versió de #852 |
| `sif/src/Service/PackSharedProjectedBalanceGuard.php` | `982ffaebaf545ec13df23f7b747e3150da4e3b65` | Idèntic a main | Ja consolidat; preservat, no duplicat |
| Tests específics i runners `sif/tests/Unit/Uc112*`, `sif/tests/run-uc112-*` | Absents a main al tall | Promoguts de **#935**, més runner saldo de #856 | Regressió incorporada, sense alteració fiscal |
| Dossier UC-112 i proves datades | Dispersos / en branca #935 | Revalidació en aquest lot | Històric conservat i marcat **SUPERADA PER** quan escau |

El codi `codi-drive/` i `original/` roman immutable. No s'han restaurat callbacks antics, escriptures fiscals legacy, secrets ni rutes retirades. La diferència respecte a la còpia original no es considera un error per si mateixa.

## Recorregut real i recuperació

- **GRUP:** endpoint signat `sif/public/api/redsys/group-intent.php` → `RedsysGroupPaymentIntentService::create()` → operació/snapshot comercial i `findUnnotifiedBySource()` → `reuseIntent()` quan l'ordre ja existeix → validadors i retorn dels termes PAY. El mètode especialitzat **no passa per segona vegada** pel guard temporal genèric; per això necessita aquest control local.
- **PACK:** ruta autenticada `sif/public/api/redsys/intents/create.php` → `RedsysPackPaymentIntentService::create()` → comercial stager → `existingIntentResult()` si hi ha intenció vinculada o pendent → comprovació de snapshot/identitat, notificació i data. En crear nova intenció, continua el creador genèric SIF.
- **Redsys i efectes posteriors:** `RedsysCallbackService` valida missatge i correlació; callback autoritzat tardà → `REVIEW`/incidència, no job validat. El processador de cada variant resol el cobrament i la fiscalitat sota les seves pròpies garanties; l'existència de les classes no acredita automàticament la cadena E2E ni notificacions.
- **Reintents i errors:** conflictes d'identitat/snapshot, expiració, notificació existent, `REVIEW` o relectura SQL no es resolen amb un altre CHARGE, factura o correu sense conciliació idempotent. El control dels cobraments reals i la factura pertany als serveis SIF específics.

## Convivència amb altres PR i decisions

- **#852, F-03 assumpció escolar:** la branca antiga canvia el servei genèric i GRUP, però conté un projecte d'assumpció de pagador que no és requisit per fusionar aquest guard UTC. **No fusionar #852 en bloc**. En reconciliar-la després, conservar els nous guards temporals del main i el seu guard escolar de forma separada.
- **#856, F-01 receptor multireceptor:** la correcció UTC és seleccionada, no el canvi fiscal multireceptor encara NO-GO. Les guardes fiscals de main (`PackSharedProjectedBalanceGuard`) continuen intactes. **No fusionar #856 en bloc**.
- **#862, GRUP outbox:** el productor de notificació pendent és domini UC-016 i porta classe/dependències fora d'aquest lot. Reconciliar el seu hunk de preflight sobre el nou servei GRUP abans del seu futur merge; no duplicar-lo aquí.
- **#935, auditoria UC-112:** tests, runner, dossier i evidència migrats al lot actual amb procedència. Quan l'integració sigui acceptada, referenciar la PR anterior com a *SUPERADA PER* la consolidació selectiva, sense eliminar l'històric.
- **#960, UC-063 DS_ORDER:** el patró estricte del productor Redsys és un front diferent. Les fixtures UC-112 compleixen el patró bancari actual previst; no donar #960 per integrat.
- **UC-115:** la reserva de places limitades està expressament ajornada; no bloquejar les compres ordinàries sense aforament limitat ni proclamar places reservades. Si s'ofereix un taller limitat, la seva garantia continua NO-GO fins a disposar de control atòmic.
- **UC-106:** la matrícula/IDPAG no ha de caducar automàticament per la caducitat de la intenció TPV; preservar aquesta separació en la recuperació.
- **UC-017/018 REGAL:** aparcat a #837. Cap activació ni promoció indiscriminada per tancar UC-112 ordinària.

La regla de timestamp estricte és una adaptació del contracte executiu de #875, **no una nova decisió sobre TTL, IVA, receptor o reserva**. No consta cap autorització per canviar aquests contractes addicionals.

## Proves i tancament real

**PASS local executat (PHP 8.4.24):** sobre còpies reconstruïdes dels blobs exactes de main, amb els dos únics hunks de runtime dels fronts propietaris: `13` genèriques + `7` GRUP + `8` PACK + `8` de saldo bloquejat = **36 casos** per timezone UTC, Europe/Madrid i Asia/Tokyo: **108 PASS / 0 FAIL**. Lint: **19 PHP PASS**. Comprovació dels SHA de les dues fonts originals i dels blobs resultants. Veure [evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-16-integracio-selectiva-baseline-main.json).

**LIMITACIÓ:** proves amb PDO simulat, Reflection i dobles estrets; cap connexió MySQL de debò. La CI de GitHub registra històricament tasques sense `steps`, de manera que un `failure` sense passos és **CI_BLOCKED**, no FAIL de test demostrable. El workflow incorpora les quatre suites i executarà PHP 8.2/8.4 quan el runner estigui operatiu.

**NO EXECUTAT / portes pendents d'entorn:** dos clients MySQL 8 i curses de clau única, firma/ordre/callback Redsys sandbox (KO, duplicat, tardà), `REVIEW` amb conciliació, pagament/factura SIF/AEAT, outbox i documents, desplegament DEV/PRE i dades/configuració reals. No s'ha fet FTP, DDL, migració, activació de flags ni publicació operativa.

**Criteri de tancament:** integració de codi a `main` ≠ UC completament verificada/desplegada. Només marcar la implementació temporal com a integrada després del merge verificat; la UC global continua **PARCIAL / NO-GO d'entorn** fins a proves E2E i gates previstos. L'autorització d'integrar PR no implica autorització de desplegament ni d'activació econòmica.
