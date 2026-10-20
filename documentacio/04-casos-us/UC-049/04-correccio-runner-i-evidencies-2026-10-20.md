# UC-049 — Correcció de la suite PHP i estat real de les proves (20/10/2026)

**Tall revisat:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, PR [#1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) DRAFT. **No merge, FTP, DDL, flag, SMTP ni desplegament.**

## Troballa que rectifica l'evidència anterior

El runner `sif/tests/run-uc049-invoice-mail-preflight-pure.php`, en el blob `ef11f39c130502b9a1c266108704d0f267271888` de la revisió anterior, declarava dues subclasses de `DocumentAccessRepository` i `InvoiceReadRepository`. **Les dues classes són `final` a `main`**. PHP no permet heretar-ne; per tant el runner anterior contenia un **defecte d'execució abans dels tests d'integració**.

**SUPERADA PER aquest diagnòstic:** l'afirmació que l'antiga versió del runner havia executat tota la suite amb **64 PASS / 0 FAIL**. És un recompte documental històric **no verificat**, no s'ha de publicar com a resultat natiu vàlid del codi anterior. Igualment, el recompte Node de **17** necessita una execució nativa exacta del runner publicat abans d'atribuir-li un PASS de CI. Conservar l'antecedent sense falsejar-lo.

## Correcció publicada sobre la PR #1188

El test d'integració offline ara fa servir:

1. Els repositoris **reals `final`**, instanciats sense heretar-los.
2. `Uc049ReadOnlyFixturePdo extends PDO` amb constructor sense driver.
3. `Uc049FixtureStatement extends PDOStatement` amb `execute`, `fetch(PDO::FETCH_ASSOC)`, `fetchAll(PDO::FETCH_ASSOC)` de les mateixes signatures natives PHP 8.4.
4. Respostes sintètiques a **tres consultes SQL reals**: document, factura i relacions, sempre amb paràmetres vinculats. El simulador rebutja `INSERT/UPDATE/DELETE/DDL`, consultes inesperades o bindings diferents.
5. Regressions específiques d'ordre de les tres consultes, actor denegat **abans** de nou SQL, factura/document absents (404) i verificació privada del PDF/fiscal snapshot sense SMTP.

S'han afegit quatre contractes de regressió a `sif/tests/Contract/uc049-invoice-mail-boundary-no-db.cjs` perquè cap canvi posterior torni a introduir herència de repositoris `final` o un PDO que accepti escriptures.

Aquesta correcció **no toca cap fitxer PHP productiu**, ni els fronts #1017 (GRUP), #969/#1020 (UC-058), #915 (Secretaria), #976 (manifest/GRUP) ni els originals/drive.

## PASS / FAIL / NO EXECUTAT real

| Verificació | Estat justificable |
|---|---|
| Inspecció de les signatures reals `final` vs subclasses originals | **FAIL reproduït per anàlisi estàtica**, defecte corregit a la PR |
| Prova nativa PHP 8.4 de les signatures `PDO/PDOStatement` i tres SELECT simulats | **PASS** en un *probe* local equivalent, no en el runner complet del checkout |
| 22 invariants JavaScript avaluats directament sobre els blobs actuals de GitHub, inclosos els quatre nous | **22 PASS / 0 FAIL — verificació estructural**, no `node <runner>` natiu |
| Suite PHP completa `php sif/tests/run-uc049-invoice-mail-preflight-pure.php` després de corregir-la | **NO EXECUTAT** sobre el checkout remot complet; cal executar-la en un entorn local disponible |
| Regressió JavaScript nativa completa i lint de tots els fitxers del nou HEAD | **NO EXECUTAT** com a procés de GitHub |
| CI GitHub del HEAD previ: `39367588108` | **FAIL d'execució** amb un job, runner buit i `steps=[]`; cap assertion executada |
| PHP MySQL, SMTP QA, HTTP/sessió/HMAC, QR òptic, permissions recipient i timeout | **NO EXECUTAT / AJORNAT** |

La prova local d'equivalència de signatures de PDO és **limitada**: verifica que la nova estratègia funciona amb PHP 8.4 i consultes parametritzades, però no justifica atribuir-li 64 PASS de la suite real. El runner de la PR és ara executable sense dependre d'una extensió `pdo_mysql` o de sobrescriure repositoris `final`, subjecte a reexecució definitiva.

## Altres bloquejos de la UC-049

El circuit de previsualització read-only continua implementat en branca i sempre retorna `send_allowed=false`. Falten decisió/evidència per al destinatari fiscal, autorització de reenviament, URL vs adjunt, consumidor del cas manual i el manifest PAY; la [PR #1017](https://github.com/orgmeriemprismacat-del/verifactu/pull/1017) manté el risc GRUP sota propietat d'un altre front. **No hi ha cap correu enviat ni escrit a l'outbox per aquesta PR.**

## Addenda d'execució posterior: 41 PASS PHP natius de nucli

S'ha reconstruït **un smoke local aïllat** amb els **blobs Git byte-idèntics** de `Uc049InvoiceEmailPreflight` (`c32e37d7...`), `Uc049InvoiceMailInspectionService` (`4ec333e4...`), `PrivateDocumentStore` (`b07c8d0...`), `DocumentAccessRepository` (`e9e95814...`) i `SifException` (`666b776e...`). Comprovats els SHAs amb `git hash-object`. Només s'han reproduït els **tres mètodes de lectura** del `InvoiceReadRepository` canònic, no la totalitat del seu blob; s'ha mantingut la classe `final`. PDOStatement/SQL utilitzen files sintètiques i no hi ha cap driver PDO, ni MySQL ni xarxa.

**RESULTAT REAL:** PHP 8.4.24: `php -l` dels serveis nous i custòdia **PASS**; 41 comprovacions natives de contracte i custòdia **41 PASS / 0 FAIL**. Inclou tipus de dades malformats, actor FULL i actor denegat, `BILLING_EMAIL` no prova d'autorització, document `READY`, hash, PDF truncat/alterat, grup/empresa, tres SELECTs parametrizats, absència de document/factura, `ALTA` frozen inconsistent i symlink. La versió completa del runner `run-uc049-invoice-mail-preflight-pure.php` **continua NO EXECUTADA sobre un checkout complet**: aquesta reconstrucció no és un PASS d'aquell runner, d'un SQL MySQL real o del verificador fiscal complet del snapshot.

[Evidència i hash dels blobs emprats](../../05-proves-i-evidencies/UC-049/2026-10-20-native-core-smoke.json). Aquestes **41 execucions reals** substitueixen el recompte anterior d'assaigs que no podien haver passat en la versió de PHP amb herència `final`; no es restaura ni es compta el 64 anterior.
