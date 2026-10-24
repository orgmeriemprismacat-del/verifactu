> **SUPERADA PER L'AMPLIACIÓ DE CONTROLS DEL 20/10/2026:** els **39/39 controls estructurals** descrits a sota corresponen al primer tall del matí. L'últim preflight publicat `b2d3d33baa196d0a8cb01b0b18431d96f25c4d50` conté **40 comprovacions** i el nou test negatiu `e7838d3c81ba46258184d6ccc9b7130b601ffaae` comprova una base correcta més **5 regressions en memòria** que han de fallar tancat. L'**execució real del codi JavaScript exacte** sobre blobs GitHub amb `fs/path/vm` simulats ha estat **40/40 PASS** i **6/6 PASS** respectivament. No és una execució `node` sobre un checkout físic. [Evidència amb fonts, negatius i límits](../../05-proves-i-evidencies/UC-078/2026-10-20-exact-preflight-negative-controls.json). El workflow `c2b6104061d23ef0055aa5bc4d047e44fe83f15c` programa el test negatiu a més dels **18 runners PHP** i en valida la inclusió. La implementació de la branca de QA queda **PREPARADA PER A REVISIÓ**; la prova integral del checkout, els E2E i el merge continuen **NO EXECUTATS**.

# UC-078 · Tancament de la implementació de la branca de proves postmerge

**Data:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Branca de treball:** `test/uc078-postmerge-offline-gates-20261019`; [PR #1184](https://github.com/orgmeriemprismacat-del/verifactu/pull/1184) DRAFT, sense merge. **Baseline actual de main contrastada:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Hi ha 7 commits de main després de la base `2e896a69ed75921cf65d157b1264f8590341eec5`; no alteren els fitxers executables de l'UC-078, ni els fitxers nous de la candidata.

## Estat funcional ja a main

- **[#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170), MERGED**: PDF fiscal amb QR integrat, worker només PDF, font immutabilitzada ALTA, ruta privada fora HTTP, custòdia i recuperació dels bytes/hash originals, `%%EOF` terminal, backfill no-HISTORICAL.
- **[#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177), MERGED**: lector de custòdia privada amb rebuig de symlink, repositoris de documents/jobs (bytes no buits, PDO fail-closed i clau idempotent), ID HTTP canònic, autenticació HMAC i autorització de descàrrega `FULL` / estat `READY` o `ARCHIVED`.
- **[#1178](https://github.com/orgmeriemprismacat-del/verifactu/pull/1178), MERGED**: documentació de l'estat postintegració.
- [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928) i [#1175](https://github.com/orgmeriemprismacat-del/verifactu/pull/1175) estan **CLOSED sense merge** com a PR d'origen / candidat obsolet; no fusionar-ne les branques antigues ni recuperar-ne codi desactualitzat.

**Decisió vigent:** `DEC-UC078-FORMATS-2026-10-16-01`, **PDF amb QR** per al destinatari; XML només comunicació AEAT; sense PDF separats per a QR ni factura XML/Facturae independent, i sense canvis fiscals nous en aquesta PR.

## Implementació pròpia completada en #1184 (sense runtime)

1. `sif/tests/run-uc078-download-composed-no-db.php`: runner de 26 casos reals de classe `DocumentDownloadId` + `PrivateDocumentStore`, hash, límits, travessia i symlinks, dades sintètiques.
2. `sif/tests/uc078-composed-runtime-preflight.test.cjs`: **39 contractes estàtics**, amb comprovació d'onze dependències del manifest PAY i 5 nous controls d'integritat de la CI: 18 runners únics, presents, linter de tots, activació per canvis de runtime i absència de comandes destructives.
3. `.github/workflows/uc078-composed-offline.yml`: 2 jobs (`release-source-contract` i `php-offline-contracts`), sintaxi Node, PHP 8.4, lint de classes i de **tots els 18 runners**; activació per 25 paths. Només fixtures temporals o HTTP loopback limitat a 405/413 abans de config/BD, cap `run-tests.php`, `--apply`, migració o FTP.
4. `documentacio/05-proves-i-evidencies/UC-078/2026-10-19-postmerge-qa-main-exact-php.json`: evidència de **91/91 PASS** en cinc suites PHP exactes, executades el 19/10 en fixture local reduïda (no el checkout complet).
5. `documentacio/05-proves-i-evidencies/UC-078/2026-10-20-qa-source-and-workflow-preflight.json`: tall nou de **39/39 PASS estàtics**, `node --check` PASS sobre blob Git exacte, parseig YAML real de workflow exacte PASS, `bash -n` PASS al linter de 18 runners; SHA de main/PR, categories i límits.

## Matriu d'evidència: què s'ha provat i què no

| Àmbit | Prova | Estat |
| --- | --- | --- |
| Codi funcional PHP PDF/QR / cua / descàrrega | Integració a `main` confirmada per #1170/#1177 i SHA directes | **INTEGRAT**; no és una prova d'operació |
| Descàrrega ID + lector físic, autorització, metadades i rols | 5 runners PHP originals, blobs exactes, dades sintètiques | **91/91 PASS** al tall del 19/10 |
| Contracte de 11 paths PAY + seguretat i 18 runners CI | 39 verificacions contra GitHub main actual + fitxers exactes de la branca | **39/39 PASS estàtics** al tall del 20/10 |
| Nova font JavaScript | `node --check` contra blob SHA publicat | **PASS** |
| Workflow | PyYAML sobre bytes amb SHA Git exacte, 2 jobs + `bash -n` del linter | **PASS sintaxi** |
| Preflight Node en checkout complet | `node sif/tests/uc078-composed-runtime-preflight.test.cjs` | **NO EXECUTAT** en checkout complet; la mateixa lògica és validada separadament sobre fonts GitHub |
| 18 runners PHP del workflow | Test complet en un mateix checkout | **NO EXECUTAT COM A LOT**; 5 suites ja tenen evidència aïllada |
| MySQL i recuperació de crash #696 | Dues instàncies i BD test exclusiva en entorn autoritzat | **AJORNAT**, cap execució |
| HMAC real i revocació, QR òptic del PDF final, hosting, SMTP/AEAT | E2E i validació operativa | **PENDENT / NO EXECUTAT** |

**La limitació del checkout no és codi absent.** Els scripts ja es troben a la branca i a main, el workflow està preparat i les fonts exactes s'han inspeccionat. Els jobs GitHub Actions històrics que reporten `failure` amb `steps=[]` no acrediten ni fallada del PHP ni un PASS.

## Tancament de la branca

**DOCUMENTAT:** sí. **IMPLEMENTAT:** sí, codi del recorregut UC-078 ja a `main`; proves postmerge completes com a codi a la PR #1184. **PROVAT:** 91 PASS en cinc suites locals anteriors, 39 PASS de font i sintaxi avui; la bateria conjunta de 18 és pendent. **VERIFICAT EN ENTORN:** no. **DESPLEGAT:** no. **GO d'activació:** no.

No s'ha fet merge de #1184, desplegament, FTP, DDL, flags, ús de bases de dades operatives, enviaments ni activació Redsys/AEAT. Queden pendents **només validacions** autoritzades/possibles en un checkout complet o un entorn, no implementacions noves dins de l'abast de la branca de proves.
