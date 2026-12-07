# UC-047 — Hash íntegre al cursor operatiu i 171 PASS (21/10/2026)

**Tall de codi propi de PR [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946).** Implementació i regressions PHP publicades i executades, sense integració a main ni validació de release.

## Font de la regla

Conforme a la `DEC-UC047-STATE-2026-10-16-01`, **ACORDADA únicament a #946**, la revisió WEB representa l'últim estat SIF observat amb increment monotònic; la projecció no és una emissió fiscal ni un cobrament. La proposta històrica `UC047-STATE-01` continua **SUPERADA PER** aquesta decisió. Fonts consultades: `AGENTS.md`, protocol de decisions, registre i dossiers UC047/03–19.

## Defectes reproduïts i correcció

`LegacySummaryRevisionRepository::capture()` confirmava l'UPDATE del cursor sense comprovar si el número i `SNAPSHOT_HASH` havien estat persistits. Amb un PDO que feia un UPDATE aparentment reeixit però buit, **podia retornar una revisió nova sense cursor SIF actualitzat**. Així mateix, un `SNAPSHOT_HASH` anterior buit/malformat en una revisió ja creada podia generar una revisió nova, esborrant la traça de la corrupció. S'ha reproduït sobre dobles PDO, sense afirmar cap afectació real.

La correcció:

1. Inspecciona explícitament el SHA anterior: una revisió positiva exigeix un hash hex lowercase de **64 bytes**. `VERSION_NO=0` només accepta el sentinella buit o el seu padding de caràcter espai de `CHAR(64)` (compatibilitat amb `PAD_CHAR_TO_FULL_LENGTH`), **mai un hash arbitrari**.
2. Després de l'UPDATE, dins **de la mateixa transacció SIF**, torna a llegir `VERSION_NO, SNAPSHOT_HASH ... FOR UPDATE`. Quan no coincideixen la revisió proposada i el SHA, produeix **409** amb rollback abans del COMMIT; no es confia en `rowCount()===1`.
3. No canvia els imports, l'UUID de factura, l'XML AEAT, la cadena fiscal, la política de dret acadèmic, ni els projectors monetaris. La nova revisió és estrictament operativa.

**Fonts byte a byte Git:**

| Fitxer | Blob final verificat |
| --- | --- |
| `sif/src/Repository/LegacySummaryRevisionRepository.php` | `da7f5f9641e77a22ef258050aeb108ac391b9a08` |
| `sif/tests/Support/Uc047JournalPdo.php` | `6639584b26c6236f5d853a0273cf66d2d846922e` |
| `sif/tests/Contract/uc047-revision-postconditions-no-db.php` | `3d8a5ce8ee7dcb6eea2e73782d33fd87a1c27093` |
| `sif/tests/run-uc047-contracts-no-db.php` | `cd82a8357ba5e3e6028f41aa7af6870675ef7647` |

Els canvis continuen dins de #946, sense sobreescriure #976. El test està referenciat tant al runner focal com al runner offline canònic i al lint GitHub.

## Execució real i resultat

**PHP 8.4.24 CLI**, sobre font i tests originals de #946 reconstruïts en un checkout local acotat, amb `git hash-object` coincident amb els blobs anteriors. Proves sintàctiques PASS. S'han fet tests *red→green* amb el mateix doble de persistència:

| Regressió | Abans | Després |
| --- | ---: | ---: |
| Cursor no persistit després d'un UPDATE exitós però sense efecte | 12 PASS / 3 FAIL | 15 PASS / 0 FAIL |
| Hash anterior buit o corrupte, sentinella inicial incoherent | 15 PASS / 3 FAIL | 18 PASS / 0 FAIL |
| `CHAR(64)` retorna el sentinella buit amb padding | Excepció no esperada | PASS |
| **Prova focal final del cursor** | — | **19 PASS / 0 FAIL** |

**Runner focal agregat:** `php sif/tests/run-uc047-contracts-no-db.php` ⇒ **171 PASS / 0 FAIL, exit 0**, nou processos PHP independents. Abasta mutants sintètics de worker, processador Redsys real amb serveis falsos, journal, cursor, `PROJECTION_KEY`, història WEB òrfena, lector estricte, consumidor `PagamentRegalAutomatic.php` i credencials mínimes de resum.

Empremta **SHA-256 de la sortida completa:** `043ece1670ef7f5974569fbf2a3239ecd1242f0424003a152f8e765b06cec4bb`. [Evidència estructurada per SHA i escenari](../../05-proves-i-evidencies/UC-047/2026-10-21-revision-cursor-171-pass.json); es conserva l'evidència històrica de 167 PASS al dossier anterior.

## Estat de publicació i dependències

Les 171 comprovacions són **PHP real de producció amb PDO/mysqli simulats**, no connexions MySQL reals. **Encara NO EXECUTAT** al nou HEAD: suite canònica completa `run-uc047-offline.php` sobre el checkout sencer, InnoDB/GET_LOCK de dues sessions, E2E HTTP REGAL/Redsys, proves de permisos de base de dades, builder PAY, DEV/PRE/PROD i SMTP/AEAT.

GitHub Actions [run 39620177327](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39620177327): jobs `uc047-release` i `uc047-offline` reporten failure **amb zero passos executats**; PHP = NO EXECUTAT en aquest runner. No extrapolar els PASS locals a la CI.

**Blocant extern #976:** el manifest PAY encara ha d'incloure les 8 fonts SIF UC047 + `web/inc/SifLegacySummaryReader.php`, i `process-redsys-callback-queue.php` ha d'injectar el sisè `summaryWriterDb` separat. No donar permisos comercials a `SIF_LEGACY_DB_*` ni al compte mínim de resum. Els escriptors de CURS/PACK/GRUP són responsabilitat dels seus fronts. A #946 no s'han alterat fitxers propietaris d'altres PR.

**Classificació:** documentat i implementat **en branca**; provat focalment **171 PASS**; integració a main i verificació d'entorn **NO-GO**. Sense merge, DDL, FTP/deploy, flags, secrets, grants, cron ni dades fiscals reals.
