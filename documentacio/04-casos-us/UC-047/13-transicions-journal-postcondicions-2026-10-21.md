# UC-047 · Postcondicions de beginAttempt, reopen i supersede (21/10/2026)

**Estat:** canvis executables i regressions incorporats a la branca propietària [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946). Revisió de fitxers **estàtica PASS**; els nous tests PHP sobre el checkout complet estan **NO EXECUTATS**. No implica merge, desplegament ni GO d'entorn.

## Abast i decisions

UC-047 representa el resum WEB de l'últim estat confirmat a SIF, amb historial i revisió creixent, segons `DEC-UC047-STATE-2026-10-16-01`, **ACORDADA en #946, encara no incorporada a main**. Es conserva l'històric `UC047-STATE-01` **SUPERADA PER** aquesta decisió. Consultats `AGENTS.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `registre-decisions.md` i dossiers 03–12. No es modifica cap regla fiscal, import, titular ni dret acadèmic.

**Fotografia de fonts:** #946 tenia HEAD `339f59d88060fcfec5610bc73ebdab648b4bae09` abans del lot; `main@c9b69d6da6f746131402725da030fc81cc83a681` conté canvis concurrents i encara no integra la UC. La darrera confrontació `main` des de `2e896a69` dóna **136 commits** i **147 rutes canviades**; entre elles, només `00-control/01-governanca/registre-decisions.md` se solapa amb #946. Reconciliar el registre abans d'una futura integració, conservant DEC-UC088 i les altres decisions noves.

## Problema i canvi dins del front propietari

El [dossier 11](11-journal-checkpoint-postcondicions-2026-10-19.md) ja documentava el reforç del **`finish()`**: rellegir ítems i capçalera després de les seves escriptures abans d'emetre `VERIFIED`. No protegia totes les altres transicions de journal:

- `beginAttempt()`: després d'intentar marcar `PENDING` i incrementar `ATTEMPTS`, podia enregistrar `ATTEMPT` sense comprovar que el contador hagués crescut realment.
- `reopen()`: podia afegir `REOPEN` després d'una ordre `UPDATE` exitosa però sense haver passat de `REVIEW_REQUIRED` a `RETRY` ni netejat `LAST_ERROR_CODE`.
- `supersede()`: podia afegir `SUPERSEDED` sense haver persistit `SUPERSEDED_BY` o l'estat `SUPERSEDED`.

**Correcció a `LegacySummaryProjectionJournal.php`:** després d'escriure, `load()` rellegeix la petició dins **de la mateixa transacció SIF** i valida l'estat, l'increment de `ATTEMPTS`, la neteja d'error o el vincle de substitució segons l'operació. Si la postcondició no es compleix, llença un **409**, de manera que `transaction()` fa rollback, i no es publica cap esdeveniment terminal enganyós. No es pressuposa que `PDOStatement::execute()===true` impliqui una fila actualitzada; tampoc no s'exigeix `rowCount()===1` per a operacions idempotents.

**SHAs del lot:**

| Fitxer | Abans | Després |
| --- | --- | --- |
| `sif/src/Repository/LegacySummaryProjectionJournal.php` | `3e727c200042d8608b9b56f824870a5896037cc7` | `05da80138930fd19739d740c93e3950e66296ede` |
| `sif/tests/Support/Uc047JournalPdo.php` | `1b282ce53dfa946272e4ecb5c61a4d54362b7988` | `7309ecfc5f8f4c140d4da3a50a997deac51e5b74` |
| `sif/tests/Contract/uc047-journal-checkpoint-postconditions-no-db.php` | `90db6f5bba27b454bc802f08620973f485e7224f` | `ff4febf5cf0ca644664d5b3f1e3cf3a31d4aae94` |

Commits: `39b511b5a77c2a63cf8d1e4a356b85df51be56ca` (codi), `e5580be27dadad2b6bd768a651b4abee285f44a2` (double PDO) i `2dcbb23512072154397c7799359ef87490f9d08c` (regressió).

## Proves i límits diferenciats

El runner de contracte, ja incorporat a `sif/tests/run-uc047-offline.php` i al workflow de lint, té nous casos amb `UPDATE` silenciosos:

1. `beginAttempt` no augmenta `ATTEMPTS`: 409 i rollback de petició, items i event.
2. Reintent posterior correcte: comptador creix i història ATTEMPT append-only.
3. `reopen` silenciós: 409; continua REVIEW_REQUIRED amb motiu i events originals.
4. Reobertura autoritzada correcta: RETRY sense error i event REOPEN.
5. `supersede` silenciós: 409; antic VERIFIED sense enllaç ni event enganyós.
6. Substitució vàlida: nova revisió VERIFIED, antic SUPERSEDED i link traçable.

**Revisió estàtica efectuada:** el codi de les tres postcondicions, les tres flags del doble i els sis escenaris figuren en els blobs de GitHub indicats; runner i CI enllacen el contracte. **NO EXECUTAT en aquesta iteració:** la prova nova amb PHP, `php -l` del checkout complet, runner UC-047 agregat, Actions, MySQL, dues sessions, GET_LOCK físic, HTTP REGAL i E2E Redsys. Els **6 PASS** de l'antic banc de mètode `finish()` són evidència anterior i **no s'atribueixen** als tres mètodes ara reforçats.

[Evidència JSON de la revisió estàtica i camps explícits NO EXECUTAT](../../05-proves-i-evidencies/UC-047/2026-10-21-journal-transition-static.json).

## Integració externa i estat

`sif/config/pay-domain-deployment.json` i `sif/scripts/process-redsys-callback-queue.php` estan sota [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976). Els manifests actuals encara no declaren 8 fonts SIF i 1 lector WEB d'UC-047; el bootstrap Redsys encara no injecta el writer de resum separat. No editar aquests fitxers amb una versió competidora. Els projectors comercials CURS/PACK/GRUP han de conservar la seva frontera de permisos.

`original/` i `codi-drive/` intactes. **Cap merge, FTP, DDL, migració, grants, flag, cron, dades reals ni desplegament.**

**Classificació:** codi de journal i tests **ADAPTATS A #946**; documentació i evidència **NOVES EN BRANCA**; manifest i bootstrap **DEPENDÈNCIA D'ALTRA PR**. UC-047 **NO-GO global** fins a composició i proves autoritzades.
