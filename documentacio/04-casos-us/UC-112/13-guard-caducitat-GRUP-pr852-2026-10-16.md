# UC-112 · GRUP: venciment estricte de la intenció existent — PR #852

**Data:** 16/10/2026. **Main auditat:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. **Estat:** codi corregit i proves PHP offline PASS en branca #852; **sense merge ni GO d'entorn**. No canviar decisions fiscals, DDL, secrets, FTP o flags.

## Regla corregida i recorregut

`sif/public/api/redsys/group-intent.php` → `RedsysGroupPaymentIntentService::create` → `findUnnotifiedBySource` → `reuseIntent`. Aquest reús especialitzat **no torna a passar** per `RedsysPaymentIntentService::create` i no heretava el control temporal de #875 integrat a main.

Per a una intenció existent `STATUS=PENDING`, `EXPIRES_AT` **no buit** és un timestamp UTC estricte `Y-m-d H:i:s`. Data impossible, normalització silenciosa, instant passat o vençut → **409**, preservar registre i reconciliar abans d'obrir un nou TPV. `NULL` o buit històric roman sense caducitat inventada. Una autorització bancària tardana segueix el circuit de callback/REVIEW, mai es descarta un cobrament real. Això **no aprova** un TTL obligatori nou.

**Commits en aquesta branca:**
- `e58ead5a678d97f1686ef137d992cc6ea44ae8a4`: UTC explícit i comprovació roundtrip al guard `reuseIntent()`.
- `ca2646cc3fb33658f1409d3e8aae9c8efa79aaf2`: reconciliació selectiva de `RedsysPaymentIntentService` amb `main` per **preservar les proteccions de caducitat #875** i el guard escolar de #852 simultàniament.
- `5cbc54643bc2503ed937833f7ff89932edc5260d`: restaura els sis camps del contracte de retorn GRUP (`idpag`, `source_type`, `source_id`, `expected_amount`, `currency`, `terminal`) ja presents a main. No retornar un checkout amb termes incomplets.

**SHA de blobs finals contrastats amb els fitxers locals exactes (`git hash-object`):**
- `RedsysGroupPaymentIntentService.php`: `aac2aaf2b8dcd40d9f71cce0b47f0fe592f6f53d`.
- `RedsysPaymentIntentService.php`: `0e8c023d9e58e8111c06d609c121c505f6790d36`.

## Proves, propietaris i recuperació

Sobre els SHA anteriors, PHP CLI **8.4.24**, `sif/tests/run-uc112-group-intent-reuse-probe.php` de #935: **7 PASS / 0 FAIL** en UTC, Europe/Madrid i Asia/Tokyo; `sif/tests/run-uc112-intent-expiry-offline.php`: **13 PASS / 0 FAIL** en les mateixes tres zones. `php -l`: PASS. El test genèric de #935 s'ha corregit perquè contingui `IDPAG=42` i una consulta PDO sintètica a `SELECT DATABASE()`; el guard escolar efectiu de #852 **no** s'ha comprovat amb MySQL en aquesta prova. El test GRUP comprova ara també els camps complets del retorn.

**Dependència #862:** també modifica `RedsysGroupPaymentIntentService.php` i introdueix `GroupPaymentNotificationService`, que encara no està a main. No trasplantar el seu call sense classe i dependències. La simulació de patches #852 + #862 + UTC sobre còpia temporal ha passat 20/20 proves d'identitat/caducitat; **no equival a E2E del guard escolar, outbox o cobrament**. Coordinar el merge owner amb #862 abans d'integrar.

**Dependència #960:** el contracte estricte de `DS_ORDER` continua en PR separada; els fixtures UC-112 són compatibles (4 primers dígits + 0-8 ASCII alfanumèrics). No donar #960 per integrat.

**NO EXECUTAT:** concurrència MySQL real, signatura/retorn Redsys, worker, factura, documents, SMTP, verificació DEV/PRE/PROD. Les places limitades UC-115 estan ajornades per als cursos ordinaris sense aforament; no bloquejar indegudament P1. Preservar `original/` i `codi-drive/` com a històric, no restaurar SQL fiscal legacy.

Evidència transversal a PR #935 i registre de decisions sota `00-control/01-governanca/`. Aquest document no substitueix el dossier general d'UC-112 ni acredita desplegament.