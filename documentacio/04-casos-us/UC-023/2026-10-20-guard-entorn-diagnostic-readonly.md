# UC-023 — Guard de SIF_ENV per al diagnòstic read-only (20/10/2026)

## Abast i procedència

Implementació additiva a la PR #1145, sobre `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Es preserva el contracte de DEC-FRAC-2026-10-11-01..06, el protocol de decisions i el tall 503/410 dels canals. No canvia cap decisió fiscal ni autoritza activar producció.

El script privat `sif/scripts/verify-manual-installment-evidence.php` ja normalitzava minúscules i espais abans de bloquejar `production/prod`, però acceptava silenciosament qualsevol altre SIF_ENV desconegut. La consulta posterior només és read-only, però un nom d'entorn inesperat no ha de convertir-se en autorització d'accés a dades.

## Implementació

S'exigeix un nom reconegut (`local`, `test`, `testing`, `development`, `dev`, `pre`, `preproduction`, `migration`, `production`, `prod`), amb `strtolower(trim())`. Qualsevol altre valor, inclòs buit, es rebutja amb codi de sortida 1 **abans de construir PDO**. `production/prod` continuen requerint el consentiment explícit preexistent `SIF_UC023_EVIDENCE_ALLOW_PRODUCTION=1`; aquest canvi no l'activa. L'entorn `local` és compatible amb el valor que `sif/config/sif.php` exposa per a eines locals. No es configuren ni modifiquen credencials, permisos, flags o dades.

La comprovació funciona sense xarxa/DB i no incorpora cap nou punt HTTP ni cap escriptor. Amb qualsevol error, `REVIEW_REQUIRED` o codi d'error, la política segueix essent revisar evidències; mai crear una F1 o un CHARGE ni reconstruir lots.

## Proves

`sif/tests/run-uc023-evidence-env-gate-pure.php` executa el fragment de la política en subprocessos PHP independents; no carrega `sif/config/sif.php`, secrets ni PDO. **13 PASS / 0 FAIL**, lints PASS amb PHP CLI 8.4.24; fitxer byte-idèntic al Git blob `71a9d4696813e2545495f9d58148ebfab453798b`, i fragment de política blob `05e0ff4064ea549f836722a6ac5bbc0f5b55e706`. Casos: majúscules, espais, alias PROD, permís explícit, DEV/TEST/PRE/MIGRATION, entorn desconegut i buit.

El test estructural existent incorpora les asserts de l'allowlist; el workflow `confirmed-receipt-routing.yml` executa lint i runner nous. **NO EXECUTAT:** verificació PHP del CLI complet amb configuració real, MySQL 8, dos processos, HTTP, bank attestation, F1 manual, AEAT, SMTP, PDF/QR, PRE/PROD. CI només es pot donar per acreditada si els jobs exposen els passos superats; GitHub Actions `failure` amb `steps=[]` no és un FAIL funcional atribuïble a PHP.

## Dependències pendents

#929 és propietària de la font bancària verificable i de l'handoff fiscal, encara sense emissor MANUAL F1+CHARGE/assignacions/lots atòmic homologat; #903 del consumidor INTRANET i de la projecció/avisos WEB; #1022 del SQL read-only. La UC-023 global continua **PARCIAL / NO-GO**, sense merge, secrets, migracions, flags, FTP ni desplegament.

La correcció no sobreescriu `original/` o `codi-drive/`; no promociona UML històrics no revalidats.


## Ampliació — el nom d'entorn també ha de concordar amb la BD del DSN (20/10/2026)

**Base revisada:** main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; #1145 sobre aquest mateix main. Segueixen separades #929 (ruta MANUAL, signatura d'atestació i handoff encara no homologat), #903 (consumidor/projecció), #1022 (diagnòstics SQL) i els owners fiscals #1083/#1067. Aquesta millora no promou ni modifica cap dels seus fitxers.

### Defecte i canvi executable

Fins ara el CLI comprovava únicament la cadena `SIF_ENV`: un procés `development` podia apuntar accidentalment a `mysql:...;dbname=factures`, nom canònic de la BD fiscal productiva. Això ha de fallar **abans d'obrir PDO**, fins i tot si la consulta final és només lectura.

La nova classe `sif/src/Service/Uc023EvidenceDatabaseTargetGate.php` valida de forma pura l'únic `dbname` del DSN MySQL (sense secrets ni connexions) amb les correspondències documentades a `sif/config/ENVIRONMENTS.md`:

| SIF_ENV (alias inclosos) | Schema explícit permès |
| --- | --- |
| production/prod | factures (sempre amb opt-in de producció preexistent) |
| development/dev | sif_dev |
| preproduction/pre | sif_pre |
| test/testing/local | sif_test o sif_test_* |
| migration | només sif_dev, sif_pre o sif_test*; mai factures |

DSN sense `dbname`, amb `dbname` duplicat o malformat, driver no MySQL, schema de diferent entorn o entorn no reconegut = error abans de `ConnectionFactory::make()`. El guard no estableix autenticitat de l'host o del compte MySQL: aquests factors requereixen verificació d'entorn i permisos de només lectura independents. `SIF_UC023_EVIDENCE_ALLOW_PRODUCTION` **no s'ha activat**.

`verify-manual-installment-evidence.php` executa `assertMatchesEnvironment($config)` abans de `ConnectionFactory::make($config)`, i en error conserva la sortida no exit 0 i cap lectura del ledger. S'amplia el test estructural i el workflow de cobertura existent; cap altre endpoint, writer, assignació, factura, flags o DDL.

### Proves i vigència

`php -l` de classe i runner (PHP 8.4.24): **PASS**. `php sif/tests/run-uc023-evidence-target-gate-pure.php`: **30 PASS / 0 FAIL**, exit 0, sense PDO ni credencials. Els bytes executats en un muntatge local selectiu són idèntics als Git blobs `db4780a7cfd42a8bcba8df9779953a909142aaf7` (classe) i `5ded73174a61c784d0fa314c76b066dd8a9a9e5f` (runner). No sumar aquest PASS amb els 13 tests previs de només `SIF_ENV` com si acreditessin el canal complet: són dos controls complementaris i purs.

**NO EXECUTAT:** CLI amb configuració/secrets/PDO de cap entorn, MySQL8, dues sessions, HMAC bancari, emissió real F1 + CHARGE + assignacions + lots, PDF/QR, AEAT, SMTP, PRE/PROD i suites conjuntes #929 + #903. CI en GitHub només serà acreditable amb steps i logs efectius; un estat failure sense passos no certifica un FAIL PHP.

**SUPERADA PARCIALMENT PER aquesta ampliació:** l'afirmació que el control del nom SIF_ENV és suficient per autoritzar el destí del diagnòstic. DEC-FRAC i els requisits fiscals continuen vigents i pendents segons el cas. **UC-023 PARCIAL / NO-GO**; cap merge, migració, secrets, FTP ni desplegament.


### Precisió posterior del nom físic (20/10/2026)

**SUPERADA PARCIALMENT PER aquest refinament** la tolerància implícita d'un esquema amb majúscules i d'un prefix de driver `MySQL:`. El mapa canònic es refereix als noms físics exactes: s'exigeix `mysql:` i `dbname` amb grafia exacta en minúscules, perquè els noms de base MySQL poden ser sensibles a majúscules segons el host. L'alias de **SIF_ENV** (`PRODUCTION `) continua normalitzant-se; no s'interpreta `FACTURES` com si necessàriament fos `factures`.

**Proves reexecutades:** nou blob de classe `a208e334300f357889fed0a8ef321859fda6ff4e`, runner `d628a35ae9e277cad63ea3d0ea1881b48901fb5a`, `php -l` dels dos fitxers PASS i runner complet pur **32 PASS / 0 FAIL**, exit 0, PHP 8.4.24. **SUPERADA PER aquests 32** l'evidència de 30 casos del mateix runner, no sumar-los entre si. Sense PDO, SQL, entorn, merge ni desplegament.

### Contrast de l'esquema real connectat — 20/10/2026

**SUPERADA PARCIALMENT PER aquesta addició a #1145** la validació basada únicament en el `dbname` del DSN. Després del guard pre-PDO, el CLI executa `SELECT DATABASE()` **dins de la mateixa transacció MySQL `REPEATABLE READ, READ ONLY`**, abans del primer SELECT de cobraments, i exigeix coincidència exacta amb l'esquema canònic autoritzat. Una connexió nul·la, canviada, amb grafia diferent o una consulta fallida provoca error i rollback. L'operació és read-only; no crea una autorització de producció ni substitueix permisos, verificació d'host o credencials de només lectura.

**Implementació:** `Uc023EvidenceDatabaseTargetGate::assertConnectedSchema(PDO, expectedSchema)` i cablejat al CLI; `ManualInstallmentPaymentEvidenceScriptTest` comprova l'ordre: target DSN abans de PDO, esquema real després de beginTransaction i abans de loadPayment. No es canvia cap servei monetari ni cap front propietari.

**Prova real sense BD:** `php -l` de classe i runner PASS; `php sif/tests/run-uc023-evidence-target-gate-pure.php` **37 PASS / 0 FAIL**, PHP 8.4.24, amb 32 vectors de DSN i cinc respostes PDO simulades (coincidència, schema estrany, majúscules, null i error). Blobs exactes del codi executat: classe `068bec4643cf570d6310b5d44cf9835c4b9f064e`, runner `8b96c2cbd4f945e8145c54997fc1a0f9ba32d48b`. **SUPERADA PER 37 PASS** l'evidència anterior de 32 casos del mateix runner; no són proves acumulables.

**NO EXECUTAT:** la lectura `SELECT DATABASE()` amb MySQL real, credencials, la suite del repositori complet, CI útil, la primera F1 MANUAL i el flux #929/#903. Sense DDL, FTP, flags, merge o desplegament.
