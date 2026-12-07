# UC-074 · Retirada segura dels mutadors fiscals directes

**Tall auditat:** main `175bb506144a2b13223f310a83e5a79e8eb4536f`. **Branca:** `feat/uc074-fiscal-record-approval-boundary-20261024`, PR draft #1316. **Estat:** implementat en branca, proves pures parcials, **NO-GO**, sense merge.

## Buit trobat

La restricció de `sif/scripts/process-fiscal-record.php` a TEST no era suficient: els quatre mètodes públics de `FiscalRecordService` podien ser invocats per altres callers PHP sense una aprovació UC-074. Aquests mètodes eren `createCancellationByUuid`, `createCancellationByNumVisible`, `createSubsanationByUuid` i `createSubsanationByNumVisible`. L'existència d'un guard a l'API signada no tancava els mutadors públics de la classe.

## Correcció implementada

- El constructor `FiscalRecordService` admet un setè argument opcional `FiscalRecordLegacyTestAuthorization`, **null per defecte**. Els quatre mètodes legacy comencen amb `assertLegacyTestAuthorization()` i retornen 403 sense aquesta capacitat, abans de tocar una connexió.
- La capacitat té constructor privat; s'obté només amb `FiscalRecordLegacyTestAuthorization::forIsolatedTest()`, que verifica **SIF_ENV real del procés** igual a `test` i la DSN `mysql:host=localhost/127.0.0.1;dbname=sif_test*` amb el guard CLI existent. La cadena «test» del caller no substitueix l'entorn real.
- Com a segon control, tant `createOrReuse()` com `reuseAfterDuplicate()` exigeixen que la connexió PDO **efectiva** respongui `SELECT DATABASE()` amb `sif_test*`. El control està dins la transacció, abans de consultar/crear cap registre fiscal. No s'assumeix que un paràmetre DSN demostri la BD real.
- `sif/scripts/process-fiscal-record.php` obté aquesta capacitat **després** dels seus guards de procés/DSN, només en test local. La suite `FiscalRecordServiceTest` i la fixture legacy concreta de `FiscalRecordUc074BoundaryTest` obtenen capacitat només per conservar les proves històriques aïllades.
- Les dues noves vies **aprovades** `createApprovedCancellationByUuid` i `createApprovedSubsanationByUuid` no requereixen la capacitat antiga, sinó que conserven la validació UC-074 de l'esdeveniment i origen/AEAT dins la mateixa transacció.

**No s'han tocat els mètodes del repositori que escriuen la cadena, ni el worker AEAT, ni original/codi-drive ni la configuració efectiva.** No s'ha afegit cap flag de producció.

## Inventari acotat de callers revisats

| Fitxer | Lectura 25/10 | Resultat |
| --- | --- | --- |
| `sif/scripts/process-fiscal-record.php` | Writer directe històric | TEST local + opt-in + capacitat verificable, resta 403 |
| `sif/scripts/preview-fiscal-record.php` | Consulta/previsualització | Cap `FiscalRecordService`, cap adaptació |
| `sif/public/api/aeat/operations.php` | Gestió AEAT separada | No conté crides als quatre mutadors ni instancia aquest servei |
| `intranet/ajax/sif/sifAeat.php` i `intranet/sif-registres-aeat.php` | Pantalles AEAT | Gated 503 al tall main, no criden el servei |
| `sif/tests/Integration/FiscalRecordServiceTest.php` | Tests històrics del servei | Capacitació explícita només a `TestDatabase::fresh()` |
| `sif/tests/Integration/FiscalRecordCliTest.php` | Test subprocessador | Passa opt-in només al process, mai a preview |
| `sif/tests/Integration/FiscalRecordUc074BoundaryTest.php` | Simula ruta antiga no aprovada | Capacitat explícita test-only, comprova el rebuig del nou circuit |
| `sif/tests/Integration/FiscalRecordScriptsTest.php` | Inspecció estructural de scripts | No escriu registres ni necessita adaptació |

Aquest **no és un inventari exhaustiu per cerca de contingut de tots els 21.536 fitxers del repositori**. La cerca de codi connector no ha retornat coincidències fiables; per això no afirmem que s'hagin enumerat tots els callers PHP. El guard al servei protegeix per defecte fins i tot els callers encara no identificats, que hauran de passar a la via aprovada.

## Proves i límits

- **PASS PHP 8.4.24 local:** `php -l` i SHA byte-idèntic Git per `FiscalRecordLegacyCliWriteGate.php` (blob `5bb174394d48e646ddf42e5cf4828fbe3d29d385`), `FiscalRecordLegacyTestAuthorization.php` (blob `c4f057fc581a1083da45a931ae46d39d442d3e94`) i `SifException.php` (blob `666b776e462322f5112b52908a178e9a026cc979`). Test local de la capacitat 5/5 PASS sota `SIF_ENV=test`, i rebuig 403 quan el caller aporta `test` des d'un procés no-test.
- **PASS PHP 8.4.24 amb PDO simulat:** 7/7 PASS, comprova `SELECT DATABASE()` contra `sif_test` / `sif_test_uc074`, i rebuig de `factures`, `sif_dev`, `sif_test-bad`, BD absent i canvi de procés a producció. Sense obrir connexions ni fer DML.
- **Tests versionats pendents d'execució amb checkout complet:** `run-uc074-service-legacy-default-deny-no-db.php`, `run-uc074-service-legacy-pdo-no-db.php` i nova regressió `FiscalRecordServiceTest::testUnapprovedLegacyServiceMethodsAreDefaultDeniedBeforeAnyRecordWrite`. **NO EXECUTAT** PHP lint de `FiscalRecordService.php` complet i les suites MySQL.
- El canvi a `FiscalRecordService` és compartit amb UC-075/076 i encara necessita regressió E2E i inventari final. **Cap release autoritzat**.

## Pendents

Reconciliar #1296/#1313/#1316 abans de merge, afegir un verificador real de `corrected_fields` al circuit UC-076, completar la reconstrucció d'Intranet en el front propietari, executar MySQL8/HTTP/HMAC/AEAT TEST i revisar l'efecte sobre tota crida directa interna que encara no s'hagi localitzat. **Cap merge, FTP, DDL, dades, flags ni desplegament.**
