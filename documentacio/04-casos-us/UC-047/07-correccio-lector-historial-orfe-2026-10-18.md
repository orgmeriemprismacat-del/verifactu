# UC-047 — Lector WEB: absència de state amb history existent (18/10/2026)

**Estat de lliurament: IMPLEMENTAT i PROVAT focalment en branca propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946). NO INTEGRAT a main, NO VERIFICAT a MySQL/HTTP, NO DESPLEGAT.**

## Fonts revisades

- `main` revisat inicialment `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`; avançat posteriorment a `1c505ade36545099fe0d16251016ed2ef7b9fa7f` (19 commits nous). Cal revalidar i reconciliar el registre de decisions abans de la integració, sense merge en aquesta tasca.
- Governança: `AGENTS.md`, registre de decisions, protocol `DEC-GOV-2026-10-11-01`, dossier UC-047/03–05, [decisió acordada DEC-UC047-STATE-2026-10-16-01](../../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md), encara pròpia de #946. L'històric `UC047-STATE-01` continua **SUPERADA PER** aquesta decisió; no s'altera la regla.
- Lector anterior `web/inc/SifLegacySummaryReader.php@782bc2a5c16d9f93f771f110b473761b8c696b81` → lector corregit **`@c975d17abf2205d75d5fcdb107ee0e1c6042af19`**, commit [`1e67e7cb`](https://github.com/orgmeriemprismacat-del/verifactu/commit/1e67e7cb6531d14fda92c3067dc236b3392d9161).
- Prova de regressió original `@5ff059adf2aba2fd86db6b695000fe21392ac781` incorporada des de [#1169](https://github.com/orgmeriemprismacat-del/verifactu/pull/1169) al commit [`5f4691b4`](https://github.com/orgmeriemprismacat-del/verifactu/commit/5f4691b4894addef664fcf69d636b3a831148a78). **Ampliació integrada també dins #946:** el mateix path és ara `@224330bbb1903ec4ad58f1ee523a016ad0f612ff`, commit [`9d829558`](https://github.com/orgmeriemprismacat-del/verifactu/commit/9d829558f4b70da41892f7393bd3913dde0cb2c1), amb 18 regressions.
- Runner agregat `sif/tests/run-uc047-offline.php@2c4de7b9fc4a08e76cb3e5342c58f33594e006a5`, commit `9bf119c2`; workflow `.github/workflows/uc047-offline.yml@a5c1259191de63d40fea06f8f36acdffa532b612`, commit `2ce70dcb`.
- DDL **només escrit**, mai executat: `web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql@d6829e0d40061e2099f32c4a3916f30fa8f7fbea`, commit `bc1e2d6f`. Afegeix `KEY idx_sif_summary_history_source (SOURCE_TYPE, SOURCE_ID)` a la definició pendent d'`history`, perquè la consulta d'absència tingui accés indexat.
- Contrast funcional preexistent: `original/web/PagamentRegalAutomatic.php@5b2ffd781ba946ac94cf0c0fa5fc7976474a4c61`; `codi-drive/web-actual/PagamentRegalAutomatic.php@d216f1cf1c4dfb912d9d4205e42305836c6ce193`; `codi-drive/pay-prisma-cat-canvis-verifactu/PagamentRegalAutomatic.php@edd9cdda901956ed334284f8d9ed0035cde06506`. Referències de comparació, no runtime ni fitxers modificats.

## Recorregut real i garantia

1. `web/PagamentRegalAutomatic.php` (sota cutover REGAL ja existent, sense activar-lo aquí) obté la fila comercial i consulta `SifLegacySummaryReader::read(connection, 'REGAL', ID)`.
2. El lector consulta per `SOURCE_TYPE/SOURCE_ID` la fila actual de `sif_legacy_summary_state` amb `mysqli_stmt` natiu, `store_result()` i propietat `num_rows`. Una fila vàlida manté el contracte anterior: UUID, revisió, número, estat i hash validades. Diverses files: **409**; errors mysqli: **503** sanititzat.
3. **Canvi de la correcció:** només si la consulta de l'estat actual retorna **zero** files, una segona `SELECT 1 FROM sif_legacy_summary_history WHERE SOURCE_TYPE=? AND SOURCE_ID=? LIMIT 1` parametritzada i en la mateixa connexió WEB determina si ja hi havia projecció. Història present sense fila actual → **409 `SIF_SUMMARY_STATE_MISSING`**. Història absent amb consulta correcta → `null` per conservar el fallback **només de fonts mai projectades**. Fallada de la consulta → **503 `SIF_SUMMARY_UNAVAILABLE`**, sense credencials ni error SQL.
4. `PagamentRegal::estaPagat()` ja prioritza estat estructurat quan n'hi ha; el nou **409** evita passar un `REFUNDED` amb state perdut al fallback `FACT_REL>0` i presentar «pagat» indegudament. No s'introdueix consulta al SIF des de WEB, cap emissió, cobrament, inscripció acadèmica ni notificació nova.
5. `VersionedLegacySummaryRepository::apply()` de #946 ja denega història predecessora sense state: la lectura WEB queda alineada amb la mateixa garantia fail-closed. Continua vigent la sincronització **eventual**, sense cap transacció distribuïda.

## Proves separades per naturalesa

**Executades localment (PHP 8.4.24; fitxers Git exactes verificats amb `git hash-object`):**
- `php -l web/inc/SifLegacySummaryReader.php` → **PASS**.
- `php -l sif/tests/Contract/uc047-web-orphan-history-no-db.php` → **PASS**.
- Abans de la correcció sobre lector `@782bc2a5`, runner original `@5ff059ad`: **exit 1, 1 PASS / 3 FAIL**, defecte reproduït.
- Després de la correcció sobre lector `@c975d17a`, runner original `@5ff059ad`: **exit 0, 4 PASS / 0 FAIL**.
- **Versió ampliada ara també publicada a #946** `@224330bbb1903ec4ad58f1ee523a016ad0f612ff`, executada localment contra el lector `@c975d17a` (SHA Git de tots dos fitxers contrastats): **exit 0, 18 PASS / 0 FAIL; lint PASS**. Això és PASS focalitzat sobre blobs exactes, **no** acreditació de la suite agregada completa.

**Revisió estàtica:** el runner offline de #946 i workflow contenen ara l'entrada del contracte nou, però la suite agregada **no s'ha executat sobre un checkout complet**. No declarar-la PASS. La migració defineix l'índex a l'esquema de nova creació, **no el crea en una BD ja provisionada**.

**NO EXECUTAT / ajornat:** MySQL real, DDL i permisos, proves de dues sessions / locks i temps de lectura, PHP/HTTP amb `ConnexioBBDDSTMT` de hosting, `GET_LOCK`, Redsys, SMTP, AEAT, suite global, DEV/PRE/PROD i deploy. Si l'esquema history existeix abans d'aquest SQL, **verificar-ne l'índex físic** i requerir una evolució additiva aprovada: no canviar el hash d'una migració ja aplicada sense comparar ledgers.

## Dependències i límits NO-GO

- Manifest `sif/config/pay-domain-deployment.json` de main actual `@cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7` encara **sense 8 fonts SIF + lector WEB** UC-047; front propietari [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), no editar aquí. Gate de release continua no satisfet.
- Bootstrap worker `sif/scripts/process-redsys-callback-queue.php` encara no injecta writer de resum separat; propietat #976. Projectors monetaris CURS/PACK/GRUP requereixen permisos propis, no ampliar `SIF_LEGACY_DB_*`.
- Main ha avançat i el registre de decisions és fitxer compartit: cal conciliació de fonts sense sobreescriure decisions concurrentment integrades.
- GitHub Actions del HEAD anterior de #946 acabava `failure` amb `steps=[]` (no FAIL de PHP). Cal evidència nova per als HEADs posteriors.
- Seguiment d'entorn [#1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142). La PR dependent [#1169](https://github.com/orgmeriemprismacat-del/verifactu/pull/1169) conserva auditoria i procedència; el contingut del test ampliat ja és a la branca propietària #946 (no a main).

**Classificació:** lector **ADAPTAT EN #946**, test **PROMOGUT A #946**, runner/workflow **ADAPTATS**, SQL **PREPARAT SENSE APLICAR**; original/codi-drive **INTACTES**. #946 no està integrada a main, UC-047 no està tancada. Cap merge, desplegament, FTP, DDL, activació de flags o cron.

## Addenda: reconciliació de decisions i evidència del HEAD (18/10/2026)

**Tall main més recent comprovat:** `185da4b8fea1d680ebc603ff665e6b5c47ddecc5`, **21 commits** per davant de l'ancestre `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`. La candidata #946 continua DRAFT/no fusionada; no s'ha fet rebase, merge ni desplegament. L'únic path compartit de les modificacions de #946 amb els 132 paths canviats a main en aquest tall és `00-control/01-governanca/registre-decisions.md`. **Reconciliació selectiva feta directament a #946** en el commit [`26e10f92`](https://github.com/orgmeriemprismacat-del/verifactu/commit/26e10f92febdaf2b4b05dc77b46baca670df3053): text íntegre del registre main `@a596ecf467b5c89b913fc4b549c7b0a9f77ebedd` més els 518 caràcters de la decisió UC-047 aprovada de la branca, una única vegada, resultant `@d03e51bf438f19420889043086d33ae7b26033c1`. Preserva DEC-UC001 i DEC-UC128 vigents i la referència **SUPERADA PER** de UC-047. **No equival a merge del repositori ni a integració a main.** Revalidar si main torna a canviar.

**Evidència focal publicada en aquesta mateixa branca:** [JSON dels 18 PASS i lints](../../05-proves-i-evidencies/UC-047/2026-10-18-reader-orphan-history-no-db.json), commit [`88383b5a`](https://github.com/orgmeriemprismacat-del/verifactu/commit/88383b5a6997dc86aa0f66bc056e8e3831659fbe), amb runtime PHP 8.4.24, dues fonts identificades per SHA Git i camps explícits de NO EXECUTAT. Runner agregat, MySQL, HTTP i entorns encara **NO EXECUTATS**. Manifest PAY main actual `@cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7` encara sense 8 paths SIF + lector WEB; [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) ha rebut un comentari de coordinació, sense cap modificació competidora.
