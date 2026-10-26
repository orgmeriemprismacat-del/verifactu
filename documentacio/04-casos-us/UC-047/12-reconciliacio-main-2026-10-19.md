# UC-047 — Reconstrucció selectiva sobre main vigent (19/10/2026)

**Codi i documentació preparats a [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), encara DRAFT. Aquesta conciliació NO és un merge a `main`, un desplegament, ni una validació de la UC en entorn real.**

## Baselines exactes i procedència

- `main` llegit i fixat: **`2e896a69ed75921cf65d157b1264f8590341eec5`**; arbre **`12cc1e74e4843dcc7f6fd946b56f555fb83e7342`**.
- HEAD precedent de #946: **`e933fc6d947bee9d505af6aa2be3f51010809dbd`**, conservat immutable a la branca `archive/uc047-before-main-reconcile-20261019-e933fc6d`. La PR havia divergit: 135 commits del nou main no apareixien a la seva història i 46 commits propis des de la base anterior `f35fe72b`.
- Candidata reconstruïda a **`3bc33ad994c0a3c88d43bb959934179225f5a28f`**, arbre **`f653b376c585e3815b0fefa1be4ec10d70781e14`**. Un únic commit amb parent l'esmentat main, sense cap segon pare ni merge.
- Se n'han transportat els **63 blobs Git exactes** de #946, per pathname i SHA, afegits selectivament a l'arbre de main. El compare main→candidata dona **0 commits enrere, 1 endavant, 47 fitxers nous, 16 modificats**. `original/`, `codi-drive/` i totes les altres rutes del main queden amb el contingut existent.
- De les **206 rutes canviades** a main des de l'ancestre de #946, **només `00-control/01-governanca/registre-decisions.md`** coincideix amb les rutes propietàries de UC-047. El fitxer resultant **`d825b27aa8d96525978f12a58c260955f75b2db0`** conté literalment el registre del main vigent més una única entrada DEC-UC047 acordada. Es preserven les noves anotacions UC078 sobre #1170/#1177; no se'n substitueix el contingut amb la versió antiga.
- Fitxers de codi existents (per exemple `LegacySyncRepository`, `LegacySyncService`, `RedsysLegacySyncingProcessor`, 8 scripts de processos, `web/PagamentRegalAutomatic.php`) classificats **ADAPTATS** i traslladats exactament; nous repositoris, serveis, lector, migracions, proves, decisions i dossiers classificats **PENDENTS DE PROMOCIÓ A MAIN, IMPLEMENTATS EN BRANCA**. El compare conté 63 paths, sense supressions ni renomenaments. Veure [l'inventari anterior](03-estat-vigent-versionat-2026-10-16.md) i l'[addenda de provenance](10-frontera-sessions-sif-web-2026-10-18.md).

## Codi consolidat del lot previ

Continuen preservades les correccions propietàries de #946: estat SIF versionat, historial WEB, journal i recuperació; lector REGAL amb protecció d'historial orfe; comprovació `PROJECTION_KEY` contra la història; writer WEB amb credencial independent; preflight del writer i de les tres sessions SIF/WEB abans de la projecció monetària; i nova verificació dels checkpoints del journal abans d'emetre `VERIFIED`.

**Canvi puntual nou** a `sif/src/Repository/LegacySummaryProjectionJournal.php` (blob **`3e727c200042d8608b9b56f824870a5896037cc7`**) i suport de proves a `sif/tests/Support/Uc047JournalPdo.php` (**`1b282ce53dfa946272e4ecb5c61a4d54362b7988`**): dins la mateixa transacció comprova ítems i capçalera després de l'UPDATE, amb `SELECT ... FOR UPDATE`, sense confiar en un `execute()` que pot retornar èxit amb zero files afectades. La nova regressió és `sif/tests/Contract/uc047-journal-checkpoint-postconditions-no-db.php@90db6f5bba27b454bc802f08620973f485e7224f`; es troba llistada pel runner i workflow. [Dossier 11](11-journal-checkpoint-postcondicions-2026-10-19.md).

## Proves i CI: separació exacta

- **PASS d'execució local acotada:** PHP CLI 8.4.24, mètode `finish()` del blob Git comprovat byte a byte per longitud 3314 i FNV-1a64 `e12830010e859d1b`, amb dobles propis de transacció/PDO. **6 PASS / 0 FAIL**; anterior mètode, **2 PASS / 4 FAIL**. És un **banc de mètode exacte**, NO una execució de la classe amb MySQL ni de la suite oficial.
- **GitHub Actions del nou commit** [run 39319092062](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39319092062): jobs `uc047-offline` i `uc047-release` figuren en **failure però cadascun amb 0 passos executats**. Això no evidencia FAIL PHP ni PASS; és **NO EXECUTAT** a nivell funcional.
- **NO EXECUTAT:** `php sif/tests/run-uc047-offline.php` sobre el checkout complet reconciliat, runner nou oficial de journal, contracte del manifest amb dependències coordinades, MySQL real, dos processos/GET_LOCK, rollback/concurrència física, HTTP REGAL amb `mysqli` de hosting, callback/worker Redsys, AEAT, SMTP, DEV/PRE/PROD. No reutilitzar els PASS dels HEADs antics com a acreditació del nou commit.
- [Evidència estructurada de la reconstrucció i gates](../../05-proves-i-evidencies/UC-047/2026-10-19-reconcile-main-candidate.json) i [evidència del test de journal](../../05-proves-i-evidencies/UC-047/2026-10-19-journal-checkpoint-postconditions.json).

## Dependències pendents i prohibicions respectades

- El manifest `sif/config/pay-domain-deployment.json` de main (blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`) encara **no declara 8 paths SIF UC-047 i `web/inc/SifLegacySummaryReader.php`**. La PR propietària [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) continua DRAFT i també té el manifest incomplet. **No copiar-lo en paral·lel, ni declarar GO del release.**
- El bootstrap `sif/scripts/process-redsys-callback-queue.php` de #976 encara no injecta el `summaryWriterDb` preparat pel processador de #946. Els writers monetaris de CURS/PACK/GRUP no poden heretar els permisos del writer de resum; no augmentar `SIF_LEGACY_DB_*`.
- La sincronització és eventual i no té transacció distribuïda entre SIF i WEB. Recuperar un resum no pot emetre cap factura, registrar cobrament ni activar drets acadèmics.
- DEC-UC047-STATE-2026-10-16-01 resta **ACORDADA EN BRANCA, NO MAIN** fins a integració autoritzada; la proposta UC047-STATE-01 conserva referència **SUPERADA PER**. Governança llegida: AGENTS.md i protocol/registre del projecte.
- Cap merge a main, cap FTP/desplegament, cap DDL/migració aplicada, cap canvi de flags/cron, cap escriptura amb diners o secrets reals.

**Estat final de la UC: IMPLEMENTADA EN BRANCA RECONCILIADA / PROVES FOCALITZADES / CI I ENTORN PENDENTS / NO-GO GLOBAL.**
