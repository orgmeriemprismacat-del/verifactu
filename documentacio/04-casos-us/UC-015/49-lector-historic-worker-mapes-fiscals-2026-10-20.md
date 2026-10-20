# UC-015 — Registre fiscal PACK històric: el worker d'una F1 no pot ignorar receptors aniuats

**Tall de revisió:** 20/10/2026 · **main** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`.
**Front propietari de la frontera compartida UC-015/UC-016:** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976); el consumidor integrador PACK–GRUP [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) rebrà els **blobs exactes**, no un duplicat. Totes aquestes PR són obertes i DRAFT; cap merge, DDL, FTP, flag ni desplegament.

## Defecte reproduïble per inspecció del codi

`sif/src/Service/SharedReceiptWorkerBridge.php` invoca `SharedSingleRecipientWorkerBoundary::assertSupported` sobre el snapshot congelat d'una intenció abans de cridar `InvoiceService::settleSharedConfirmedReceipt`. Aquest worker **només pot emetre una F1 nova**; un esquema fiscal amb diversos destinataris legítims s'ha de mantenir en REVIEW fins que existeixi executor auditat N F1 / 1 CHARGE.

El guard previ comprovava algunes claus de mapes en arrel, `confirmed_pack_scope`, `items[]` i `items[].inscription`; no cobria variants compatibles amb la denegació nova de l'entrada SIF de PACK (p. ex. `recipients`, `fiscal_recipients` en arrel; `billing_by_inscription`, `recipient_by_inscription` o `recipient_key` al scope; `billing`, `recipient`, `recipient_map`, `recipient_partitions` i altres variants en una matrícula).

Les intencions ja persistides **poden antecedir la validació reforçada de `RedsysPackPaymentIntentService`**. No és suficient impedir la creació d'intencions noves: el worker també ha de rebutjar-les per presència de claus fiscals no reconegudes, fins i tot amb valor `null`, abans d'atribuir un cobrament a un únic destinatari.

## Correcció

`sif/src/Service/SharedSingleRecipientWorkerBoundary.php@441af643f3fb78c0615cee60d1497c89588fa754`:
- Preserva els guards transversals PACK/GRUP existents.
- Amplia **només per PACK** les claus de mapa que es busquen en l'arrel i `confirmed_pack_scope`, i utilitza la mateixa llista de camps fiscals prohibibles en `items[]` i `items[].inscription`.
- Manté `SifException::conflict` amb codi 409, sense inferir destinataris, sense crear pagaments, factures, replays ni emetre PDF/QR/AEAT.
- Preserva les dades normals de l'únic `confirmed_billing`, i no modifica el comportament de GRUP amb destinatari únic.

**Regressió original:** `sif/tests/run-uc015-historical-pack-worker-denial-no-db.php@2463fe84c76d1d5ba327472bef04a1bac301a359`, runner pur basat en la classe del worker original i `SifException`. Casos: PACK normal, 11 selectors fiscals en arrel, 11 al scope, 12 al nivell item i 12 a `inscription`, i GRUP normal. **Workflow** `.github/workflows/uc015-historical-pack-worker-failclosed.yml@267888e5a5576b04f2456ff93e90f079fc223a2c` per executar `php -l` i el runner sense BD.

**Estat de prova en aquest tall:** les comprovacions de codi i els tests s'han **PUBLICAT**, però l'execució nativa completa del runner queda **PENDENT** fins tenir els fitxers originals en un checkout PHP local o un runner CI funcional. No afirmar PASS de PHP real a partir d'un contracte estàtic. No executar proves d'integració que requereixin una BD de treball sense autorització.

## Dependències i punts de recuperació

Aquesta correcció no és l'executor fiscal multireceptor. Continua faltant transacció única SIF que conciliï N factures existents/noves, pagaments `payment_transaction/payment_allocation`, lots `enrollment_fund_movement`, titularitat real dels fons, replays/rollbacks i `fact_rels` amb bloquejos `FOR UPDATE`. Decisions aplicables: `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`; casos dependents UC-016, UC-088, UC-005/013, UC-051 i UC-087. El gate ha de continuar *fail closed*; **UC-015 global NO-GO** fins a integració fiscal i proves reals.


## Addenda d'execució nativa — 20/10/2026

**SUPERADA PER aquesta addenda** la frase anterior «execució nativa completa PENDENT», únicament per aquest runner i la seva versió exacta; no per les proves de l'operació SIF.

L'entrada versionada `sif/tests/run-uc015-historical-pack-worker-denial-no-db.php@2463fe84c76d1d5ba327472bef04a1bac301a359` ha estat **EXECUTADA realment amb PHP 8.4.24, 48/48 PASS i zero FAIL**. Per evitar fer servir un checkout privat incomplet o una còpia inferida, s'han reconstruït els fitxers originals provinents dels seus blobs GitHub i s'ha contrastat `git hash-object` de cadascun, exactament:

- `sif/src/Service/SharedSingleRecipientWorkerBoundary.php@441af643f3fb78c0615cee60d1497c89588fa754`
- `sif/tests/run-uc015-historical-pack-worker-denial-no-db.php@2463fe84c76d1d5ba327472bef04a1bac301a359`
- `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979`
- `sif/src/autoload.php@90a706911186688d3f4e81cdcd3ef137dddadbd8`

**4/4 hashes Git exactes i 4/4 `php -l` PASS**. Execució: `php sif/tests/run-uc015-historical-pack-worker-denial-no-db.php` dins d'un arbre temporal amb només aquests quatre originals. L'escenari cobreix un PACK legítim d'únic receptor, 11 mapes d'arrel, 11 de scope, 24 camps d'item i inscripció aniuada, i GRUP sense selector fiscal addicional. No hi ha dependències de PDO/MySQL, secrets, banc, SMTP, DNS, AEAT ni desplegament.

**Continua NO EXECUTAT:** `SharedReceiptWorkerBridge::settle` sobre InnoDB, `InvoiceService`, Redsys signat, un CHARGE amb N línies/assignacions i emissors fiscals. El punt d'integració encara falla tancat per multireceptor; la suite pura no substitueix cap autorització fiscal.


## Addenda 20/10/2026 — camps presents nuls al guard d'intencions històriques (VIGENT)

**Defecte provat sobre el blob previ de la candidata integradora #1099** `441af643f3fb78c0615cee60d1497c89588fa754`: les condicions `isset($snapshot['items'])` i `$inscription !== null` acceptaven `items:null` o `items[*].inscription:null`, considerant camps presents com si no existissin. No hi ha evidència d'emissió indeguda real: el circuit multireceptor continua fail-closed.

**Correcció executada en #1099, i no copiada de la PR #1144 arxivada:** a `sif/src/Service/SharedSingleRecipientWorkerBoundary.php` (blob nou `318d860c01dde0b430192403e790335a65c1083b`) només es canvia la comprovació d'existència per `array_key_exists` als dos camps tipats. Un camp absent segueix sent compatible amb històrics; un camp present amb `null` falla `422`. La llista de selectors fiscals *continua essent diferent entre PACK i GRUP*, preservant intencionadament les formes històriques GRUP. PACK segueix denegant un `billing` o `recipient` injectat en un item/inscripció (409). Aquesta correcció NO és un executor N factures/1 CHARGE ni canvia l'algorisme d'emissió.

**Regressió versió propietària:** `sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php` ampliat de 33 a **45 assercions**, blob `cd313cdeffabcbab5b3a19f8805f79976bdeaa31`. Workflow `uc015-historical-pack-worker-failclosed.yml` ara invoca tant el runner històric PACK com aquest runner compartit, amb lint individual. Evidència estructurada: `documentacio/05-proves-i-evidencies/UC-088/2026-10-20-pr1099-guard-null-scope-php84.json`.

**Executat PHP 8.4.24:** checkout PHP mínim amb **quatre fitxers byte-idèntics als blobs Git** (guard nou, runner nou, autoload i SifException): `php -l` 4/4 PASS, **45/45 PASS** al runner pur. Control negatiu amb blob anterior exactament reconstruït, hash `441af643f3fb78c0615cee60d1497c89588fa754`: el runner falla a `PACK explicit null items: invalid scope accepted` (exit 255). Restaurat el blob nou i les 45 proves tornen a passar. **No s'ha executat** la suite sencera de #1099, MySQL, callback Redsys, AEAT, PDF/QR, SMTP/WEB o entorns. Actions continua afectada pel bloqueig pre-job conegut (#235); això no transforma la prova local en un PASS de CI.

**Gates/decisions no superats:** pendent confirmació funcional del receptor fiscal per inscripció per part de l'usuari i validació fiscal de casos de tercer pagador; falta executor transaccional N F1 noves/1 CHARGE. La decisió aprovada de cobrament conjunt no s'ha anul·lat. No activar cap mode multireceptor ni fer merge, deploy, FTP, DDL o flags sense autorització.


### Regressió històrica completada amb el mateix guard (20/10/2026)

A més del runner nou `run-uc088-worker-single-recipient-boundary-no-db.php` (**45/45 PASS**), s'ha reconstruït i executat sense alteracions el runner històric `sif/tests/run-uc015-historical-pack-worker-denial-no-db.php` (**Git blob exacte `2463fe84c76d1d5ba327472bef04a1bac301a359`**, `php -l` PASS, **48/48 PASS, exit 0**), sobre el **mateix guard corregit** `318d860c01dde0b430192403e790335a65c1083b` i autoload/excepció exactes. **93/93 assercions pures PASS** agregades entre ambdós runners; poden comprovar invariants solapats. La versió anterior exacta continua fallant al cas de `items:null` com a control negatiu. Evidència actualitzada al JSON UC-088 indicat. **No equival** a test de cobrament, MySQL, callback, AEAT, ni a una implementació del multireceptor.
