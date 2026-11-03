# Verificació de completesa del paquet de lots no fiscals — 03/11/2026

**Branca:** PR #1410 `feat/4bd-migracions-incrementals-2026-10-29`.  
**Abast:** paquet privat generat per `prepare_four_db_migration.py`, no emet SQL ni es connecta a cap base.  
**No modifica** el generador de dades, el runner d'aplicació, cap migració SQL canònica, cap registre fiscal ni els contractes UC-011 de la PR #870.

## Consolidació amb C37

Recuperat de la PR #1410, commit
`2dfad43bb0aed18dea643da2b8c656bae53c914a`, conservant els seus onze
casos. L'adaptació C37 permet també el journal privat
`source_update_execution_log.jsonl`: només aquests dos noms de journal
al directori arrel, com a fitxers regulars sense symlinks. Cap JSONL
desconegut ni un journal amb el mateix nom dins una subcarpeta queda exempt.
Els journals no formen part dels chunks ni acrediten que les files s'hagin
aplicat; el runner les torna a llegir i verificar.

La suite consolidada executada amb el runner real del checkout conté
**14/14 proves correctes**: els onze casos recuperats i tres regressions
d'aquesta compatibilitat. Les evidències de simulació i dels sis dumps
que segueixen es conserven com a registre del tall de la branca propietària;
no s'han de confondre amb comprovacions noves d'un servidor.

La menció històrica a `subscriptors` sense DDL queda superada pel contracte
C31. Les 976 divergències tenen ara el
[pla revisable C37](MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md);
la seva aplicació real continua pendent. Les tres configuracions mantenen
la revisió separada. Aquesta comprovació offline continua sense autoritzar
execució, impostos ni activacions.

## Problema i correcció implementada

El preparador unificat genera `batches/manifest.json` amb SHA-256 i
lots JSONL per taula; el runner contrastava els chunks seleccionats
durant el processament. Faltava una prova **independent de tots els
chunks del paquet** abans d'entrar en la fase d'aplicació.

Nou script [`verify_nonfiscal_batch_bundle.py`](../../scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py).

En mode exclusivament offline comprova:

1. Format del contracte, estat preparat, `uc011_data_migrated=false` i `no_implicit_permissions=true`.
2. Tots els IDs de batch **consecutius**, ordre determinista de taules,
   numeració per taula i paths sense duplicats/symlinks.
3. Nombre total de files, límit per batch, sumatori d'ítems,
   SHA256 de **cada** fitxer JSONL i SHA del manifest extern opcional.
4. Cada registre conserva exactament les columnes, PK declarada del
   `verified_pk_map.json`, valors literals que descodifica el
   runner i cap PK repetida entre chunks.
5. Destins permesos `web_dev`, `gestio_dev`, `intra_dev`
   amb llistes d'exclusió d'UC011, factures, SIF, outboxes i ACL;
   cap reclassificació `REVIEW` → `CORE`.
6. Coincidència entre els recomptes de divergències originals
   a la matriu global de conflictes i cada batch.

**No acredita** la fidelitat dels dumps originals al servidor, FK,
integritat funcional ni autoritat sobre els camps preexistents. Els
SHA d'origen són metadades de procedència, no una segona lectura dels
dumps. El retorn té `application_allowed=false` sempre.

## Com executar-ho

Des de l'arrel del checkout de la PR #1410, amb la preparació privada
**ja generada** per l'eina unificada:

```sh
python3 scripts/migration/4bd-2026-10-29/verify_nonfiscal_batch_bundle.py \
  --bundle /privat/preparacio-20261103/batches
```

Per vincular-ho a l'informe privat preparat prèviament, recuperar
`batch_manifest_sha256` de `preparation_report.json` i
passar-lo com `--expected-manifest-sha256=<sha256>` en un entorn
protegit. No reconstruir ni editar el manifest durant una represa;
qualsevol variació obliga a una revisió i una nova preparació.

Codi d'execució: **0** si la integritat offline és completa,
**2** si falta un chunk, falla un hash, un recompte, una PK, un
contracte o el tipus de lot. El resultat no conté dades personals.
No es conserven errors de fila ni literals en logs públics.

## Proves i límits

`test_verify_nonfiscal_batch_bundle.py`: 11 casos sintètics amb
origen mínim, incloent omissions centrals/finals, hash manipulat,
PK repetida malgrat recalcular hash, fitxer JSONL no llistat, canvi de schema a SIF,
downgrade de REVIEW, conflictes desalineats, JSON amb clau
duplicada i manifest SHA extern.

**Resultat local d'aquest tall:** 11/11 tests PASS amb una versió
compatible/simulada de les funcions bàsiques del runner; s'han
versionat els tests que importen el runner real del repositori.
Aquesta prova local no substitueix reexecutar la suite sobre
el checkout íntegre de #1410 ni el CI. La nova suite s'ha
inclòs al workflow `4bd-migration-static.yml`, però no es
declara executada en GitHub Actions.

**En el diagnòstic original de #1410 continuaven pendents:** 976 files divergents de còpia, tres
configuracions i decisions de subscriptors WEB sense DDL
canònic, staging opcional GESTIO, cobertura històrica SIF,
rols/consentiments/retorns propietaris i validació MySQL
8 sobre clon descartable abans de qualsevol DEV/PROD.

**Qualificació:** codi i proves versionats, assaig sintètic
local; cap SQL real, importació de factures UC011, modificació
de bases o fusió de la PR.


## Contrast de sis dumps originals encara disponibles

El 03/11/2026 s'han rellegit els sis fitxers originals disponibles al
contenidor de treball d'aquesta conversa, sense extreure'n PII ni
executar SQL. **6/6 SHA256 coincideixen** amb
`scripts/migration/4bd-2026-10-29/source_snapshots_2026_10_29.json`:

| Font congelada | Bytes | SHA fixat |
| --- | ---: | --- |
| gestio (2).sql | 169.476.482 | Coincideix |
| web_dev (5).sql | 127.730.808 | Coincideix |
| gestio_dev (5).sql | 72.962.530 | Coincideix |
| intra_dev (2).sql | 20.876 | Coincideix |
| intranet_prisma (3).sql | 882.203 | Coincideix |
| sif_dev (5).zip | 152.561.977 | Coincideix |

Això comprova **el tall històric** fixat al manifest, no l'estat viu
de les BDs actuals ni la compatibilitat dels valors amb MySQL 8.
Per aplicar a DEV cal reexportar i comparar un tall actual autoritzat.
Les proves sintètiques locals actualitzades del verificador són
**11/11 PASS**, amb helpers equivalents simulats; CI del checkout
íntegre pendent. El cas nou rebutja JSONL no llistats al manifest,
preservant `batch_execution_log.jsonl` com a journal legítim.
