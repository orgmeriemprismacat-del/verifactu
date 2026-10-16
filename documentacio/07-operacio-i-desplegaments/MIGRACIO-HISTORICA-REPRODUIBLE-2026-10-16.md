# Migració històrica reproduïble: què tenim i què falta

**Tall:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, 16/10/2026.
**Decisió:** [DEC-MIGRACIO-ASSAIG-REPRODUIBLE-2026-10-16-01](../../00-control/01-governanca/DEC-MIGRACIO-ASSAIG-REPRODUIBLE-2026-10-16-01.md).
**Estat:** eines de snapshot preparades en aquesta branca. No és una reconstrucció demostrada des del llegat ni una autorització de PROD.

## Inventari contrastat

| Pas | Implementació publicada a la base revisada | Límit / pendent |
| --- | --- | --- |
| Estructura SIF | 99 fitxers a `sif/database/migrations/`, un seed; `MigrationRunner` i `run-migrations.php` | El dump aportat té 58 migracions registrades. Els 58 SHA-256 coincideixen exactament amb els fitxers Git. 41 noms no són al ledger; cal inspecció física abans d'aplicar-los, no assumir absència de tots els seus efectes. |
| Còpia WEB/GESTIÓ | `scripts/migration/copy_web_production_to_development.php` i manifest de taules | Només DEV, requereix estructures creades; no importa SIF. No convertir-lo en un escriptor PROD canviant noms d'entorn. |
| Factura històrica individual | `HistoricalInvoiceMigrationService`, repositori i builder; CLI `process-historical-invoice-migration.php` | Requereix payload revisat; no importa pagaments, no reprodueix per si sol totes les decisions locals. |
| Mostra UC-011 des del llegat | `uc011-historical-dev-trial.php` | 1–10 documents, només sif_dev. No és un migrador massiu. |
| Identitat legacy | Migració `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` i repositori | No consta al ledger del dump i la taula de claims no és a l'export. En una BD nova cal reconciliar/backfill després de restaurar fact_rels: executar DDL abans de les dades no fa el backfill futur. |
| Snapshot de matrícules i agrupació comercial | Taules existents; el dump conté 118.484 snapshots i 113.006 operacions | No localitzat un script d'importació històrica massiva en els arbres complets sif/scripts/web/gestio revisats; recuperar els passos locals. No considerar-los inexistents al local. |
| Cobraments històrics conciliats | 12.056 CHARGE i assignacions en el dump | No localitzat el productor massiu d'aquests registres, referències de correus, decisions i hashes. `TpvReconciliationService` concilia pagaments ja existents, no substitueix l'importador. |
| Fons i procedència | Serveis runtime de transferència/atribució i taules disponibles | Falta recuperar el lot històric local que va produir 12.809 moviments i 865 procedències. No atribuir automàticament els 112 cobraments pendents. |
| Resolucions excepcionals | Esdeveniments i reconciliation_item del snapshot | Necessitem els manifests/decisions locals reproduïbles dels aliases D, duplicats, rectificacions i canvis de dades. No inventar resolucions per fer quadrar recomptes. |
| Pont WEB | Taula i writer/outbox per sincronització nova disponibles | El backfill històric actual té 63.977 UUID. Preservar-los en l'assaig i auditar WEB per separat. No marcar SYNCED només per copiar files. |
| Documents | Servei de custòdia històrica disponible | `factura_documents` és buida al snapshot; falta el material original i el procediment d'ingesta/custòdia. |
| Comptadors i producció | Runner general bloquejat amb SIF_ENV=production | Cutover separat amb origen complet, PRE, seqüències, recuperació i evidències. No activar-lo amb aquesta PR. |

L'inventari exacte dels 41 fitxers no registrats és a [l'evidència JSON](../05-proves-i-evidencies/MIGRACIO/2026-10-16-inventari-migracions-main.json). No es modifiquen fitxers DDL ja aplicats ni els hashes del ledger.

Els documents del 11/10 que deien que no s'havia importat res són fotografies anteriors. Els dumps del 13/10 i 16/10 estan poblats; la sincronització nova és un front separat.

## Correcció de l'auditoria d'ENTITAT

En el dump WEB aportat, 117.525 de 118.621 inscripcions tenen ENTITAT buit/NULL (99,08%). És normal segons la responsable. Les 137 no arxivades al SIF no es poden explicar per aquest fet: la majoria de les arxivades també el tenen buit. **SUPERADA PER aquesta correcció** qualsevol interpretació anterior que les classificava com a incorrectes o n'atribuïa l'exclusió a ENTITAT sense traçar el migrador. No s'ha de substituir el camp per Asso, SL ni cap altre valor. L'entitat emissora de cada factura es verifica independentment.

## Eina nova: reconstrucció d'un snapshot auditat en una BD de prova

`historical_replay.py` resol una necessitat diferent de transformar el llegat: conservar i tornar a carregar de manera comprovable el resultat dels passos locals, inclosos UUID, IDs numèrics, cobraments, assignacions, snapshots i resolucions registrades.

- Llegeix un dump phpMyAdmin SQL o ZIP amb un sol SQL; **no executa el SQL del dump**.
- Exigeix SHA-256 de font i SHA del codi de referència; genera paquet privat JSONL amb SHA-256, fingerprint material, columnes, tipus i recompte per taula.
- Verifica el paquet complet abans de cap escriptura.
- Només admet una allow-list de taules històriques. Rebutja activitat fiscal/cues/correus i qualsevol altra taula amb dades no reconeguda.
- Explicita l'omissió del ledger DDL, seqüències, cadena i estat de versió. No els restaura ni els fa passar per validats.
- `replay` és lectura per defecte. L'execució exigeix test/local, schema `sif_test_rebuild_*`, UUID de servidor exacte, credencial pròpia i confirmació. No crea ni buida esquemes, ni fa DDL, UPDATE, TRUNCATE o DROP.
- Preflight sobre taules ja creades: InnoDB, foreign keys actives, famílies de tipus coincidents, cap nova columna obligatòria sense valor i cap dada aliena. Una taula amb dades diferents provoca conflicte; no s'ignoren ni sobreescriuen files.
- Una transacció per tot el paquet i lock de sessió per esquema. El segon replay només reutilitza taules idèntiques; una excepció durant l'aplicació fa rollback de les insercions noves.
- Verificació posterior de totes les files inserides. JSON s'ordena canònicament i imports es comparen amb Decimal; strings identificadors conserven zeros inicials. Això no comprova l'evidència bancària externa.

### Preparar sense connexió a BD

Python 3 estàndard; no es necessita PyMySQL per preparar/verificar. Guardar font i resultat fora del repositori i del webroot.

```bash
python scripts/migration/historical_replay.py prepare \
  --source=/private/sif-reviewed.zip \
  --output=/private/sif-replay.zip \
  --expected-source-sha256=SHA256_DE_LA_FONT \
  --baseline-sha=SHA40_DEL_CODI_REVISAT

python scripts/migration/historical_replay.py verify \
  --package=/private/sif-replay.zip \
  --expected-package-sha256=SHA256_RETORNAT
```

Els hashes són valors reals a calcular, no literals a reutilitzar. El paquet conté dades personals; no es puja a GitHub. L'eina no dedueix que totes les files del snapshot han estat validades externament.

### Assaig en MySQL 8

1. Crear **un esquema nou** `sif_test_rebuild_...` i usuari exclusiu. No reutilitzar sif_dev, sif_pre o factures.
2. Aplicar l'estructura revisada pels procediments UC-010; cap SQL del paquet crea taules. No reutilitzar sense comprovació el bootstrap històric de 60 migracions com si fos el main de 99.
3. Disposar de PyMySQL a l'entorn CLI. Definir SIF_ENV=test, SIF_REBUILD_DB_HOST/PORT/USER/PASSWORD al gestor de secrets; cap contrasenya a la línia d'ordres.
4. Fer preflight amb la identitat exacta del destí:

```bash
python scripts/migration/historical_replay.py replay \
  --package=/private/sif-replay.zip \
  --expected-package-sha256=SHA256_RETORNAT \
  --schema=sif_test_rebuild_assai1 \
  --expected-server-uuid=UUID_REAL_DEL_SERVIDOR
```

5. Després del preflight conforme, la mateixa comanda amb `--execute --confirm=REPLAY_REVIEWED_SNAPSHOT_IN_ISOLATED_TEST` executa l'assaig en aquell esquema.
6. Repetir i comprovar recompte/fingerprint idèntics. Fer una prova de fallada tardana/rollback amb dades sintètiques MySQL abans de considerar qualificat l'adaptador.
7. Reconciliar la identitat legacy UC-011 després de la càrrega quan la font no tenia la taula de claims; usar el contracte i preflight existent, no falsificar el ledger.
8. Auditar el pont WEB amb els UUID conservats, els 306 documents pendents, els 112 cobraments sense fons i la custòdia. Les seqüències de numeració es planifiquen separadament; la seva omissió no és un checkpoint de cutover.

**No connectar l'aplicació a l'esquema d'assaig com si fos un SIF operatiu.** La resposta sempre indica production_ready=false i els passos posteriors requerits.

## Reconstrucció des de zero a partir de l'origen: feina encara necessària

La ruta final ha d'encadenar: origen complet al mateix tall → còpia/separació → classificacions revisades → factures → cobraments evidenciats/assignacions → fons/procedència → projecció WEB → auditoria. La preparació actual no substitueix els scripts locals absents d'aquesta revisió.

Cal recuperar del Codex local els scripts exactes, l'ordre d'execució, les versions i els manifests privats de revisió/evidència. Versionar **el codi i el format**, mai les dades reals o secrets. La prova és executar-los sobre un destí nou i comparar-lo amb un resultat aprovat, incloent reexecució i interrupció. No transformar UNKNOWN en deute ni generar nous càrrecs, correus o enviaments AEAT per importar història.

## Proves i límits

- [Proves de l'eina i evidència agregada](../05-proves-i-evidencies/MIGRACIO/2026-10-16-replay-tests.json).
- Proves Python/SQLite són evidència de parsing, fingerprints, rollback i idempotència en aquell motor, **no MySQL 8**.
- DDL sobre schema nou, MySQL amb FK/triggers reals, comptadors, PRE/PROD, scripts locals de transformació i recuperació productiva: pendents.
- Cap canvi a les quatre BD d'aplicació, cap merge ni desplegament en aquesta tasca.
