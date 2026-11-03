# Verificació de completesa del paquet de lots no fiscals — 03/11/2026

**Branca:** PR #1410 `feat/4bd-migracions-incrementals-2026-10-29`.  
**Abast:** paquet privat generat per `prepare_four_db_migration.py`, no emet SQL ni es connecta a cap base.  
**No modifica** el generador de dades, el runner d'aplicació, cap migració SQL canònica, cap registre fiscal ni els contractes UC-011 de la PR #870.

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

**Continuen pendents:** 976 files divergents de còpia, tres
configuracions i decisions de subscriptors WEB sense DDL
canònic, staging opcional GESTIO, cobertura històrica SIF,
rols/consentiments/retorns propietaris i validació MySQL
8 sobre clon descartable abans de qualsevol DEV/PROD.

**Qualificació:** codi i proves versionats, assaig sintètic
local; cap SQL real, importació de factures UC011, modificació
de bases o fusió de la PR.
