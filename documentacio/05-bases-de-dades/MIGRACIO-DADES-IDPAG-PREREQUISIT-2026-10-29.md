# IDPAG: prerequisit del procediment de migració de dades

La responsable atura les correccions dels SQL manuals i demana «resol-ho a la
migració de dades». [Regla07](../../00-control/01-governanca/EXEC-MIGRACIO-IDPAG-PREREQUISIT-DADES-2026-10-29-07.md).
No es publiquen els esborranys de correcció manual. La preparació i les proves
següents no són execució al hosting ni autorització de SQL a DEV/producció.

El hosting comunicat és WEB/MySQL8.0.40. Les consultes retornades no mostraven
columnes ni restriccions d'`idpag_sequence`: la taula no era visible. El SQL
manual exigia que ja existís i generava el bloqueig
`PRISMA_WEB_REVIEW_REQUIRED_IDPAG_SCHEMA`. Les metadades buides no certifiquen
per si soles permisos o estat físic complet del servidor.

## Ordre incorporat al preparador

`prepare_four_db_migration.py`, en abast `all`, emet el contracte privat
`web_data_execution_sequence.json` i l'inclou al resum. Continua sent **offline**,
sense connexions o SQL executat. El manifest descriu fases separades i els seus
requisits; no les executa ni certifica haver-les completat.

1. Llegir metadades actuals i revisar possibles canvis parcials anteriors.
2. Generar un pla nou amb `prepare_idpag_sequence_schema.py`; revisar-lo abans
   d'aplicar l'estructura sota quiescència i el lock compartit de l'assignador.
   Els altres plans estructurals WEB també es resolen abans dels lots.
3. Fer dry-run, revisar conflictes i aplicar els lots autoritzats, conservant
   els identificadors originals i els IDPAG compartits d'inscripcions/GRUP.
4. Executar `verify` sobre tot l'abast WEB del paquet i conciliar el destí,
   sense absents, divergències o conflictes pendents. Dry-run, `max-batches` o
   selecció parcial no equivalen a aquesta verificació.
5. Generar un **pla nou posterior al backfill** amb
   `finalize_web_data_migration.py`, que reutilitza el verify fresc del paquet
   i `reconcile_idpag_highwater.py`. Només eleva el comptador al màxim original
   necessari; no el redueix, reserva IDs ni habilita l'assignador. La verificació
   del paquet no substitueix el postflight de les files preexistents fora dels lots.

No es crea estructura dins de la transacció de cada lot ni es modifica el
comportament d'escriptura del runner no fiscal.

## Pla estructural V2

| Estat visible | Acció | Efecte sobre dades |
| --- | --- | --- |
| Taula absent | `CREATE_TABLE` | Crea taula canònica buida, amb PK, InnoDB i CHECK. |
| Compatible sense CHECK singleton | `ADD_SINGLETON_CHECK` | Manté files i comptador. |
| Equivalent completa | `NONE` / `ALREADY_PRESENT` | Cap DDL. |
| VIEW, definició/dades divergent, trigger desconegut o col·lisió | `REVIEW` | Bloqueig sense sobreescriure. |

El [CREATE estructural versionat](../../web/database/migrations/2026_10_29_idpag_sequence_missing_table.sql)
és equivalent al CREATE canònic del14/10; n'exclou l'INSERT de highwater.
Els SHA del CREATE i del CHECK formen part del pla. Cal regenerar els plans V1
anteriors; un canvi d'estat/plans/dades es rebutja abans del DDL.

Crear una taula absent exigeix la confirmació explícita
`APPLY_REVIEWED_IDPAG_SCHEMA` amb el pla `CREATE_TABLE`; la confirmació antiga
de CHECK no pot crear una taula. Els escriptors han d'estar aturats i la sessió
ha de ser autocommit dedicada. Exemple només per preparar un pla en laboratori:

```sh
python scripts/migration/4bd-2026-10-29/prepare_idpag_sequence_schema.py \
  --mode plan --schema migration_lab_web \
  --private-plan /ruta/privada/idpag-schema-plan.json
```

## Evidència i fronteres

[Proves locals del prerequisit, finalitzador i ordre](../05-proves-i-evidencies/migracions-4bd-2026-10-29/consolidacio-postauditoria.json).
MySQL8.0.40, network=none, només `migration_lab_*` i dades sintètiques. Es prova
taula absent→estructura buida→històric sintètic amb IDPAG compartits→verificació
dels originals→pla nou→highwater monòton→replay, així com objectes divergents,
col·lisions, plans obsolets i preparació offline sense connexions.

SIF segueix exclòs del runner no fiscal i manté la revisió canònica del ledger.
Un assaig separat en8.0.40 coincideix amb les96 empremtes i95 DDL SIF d'8.4.13;
no hi ha evidència que la versió expliqui l'error del hosting. Falta el missatge
SIF concret i el seu estat real. No eludir aquell error, executar seeds o
escriure el ledger manualment. UC011/#870 conserva les factures històriques.

Això resol el prerequisit al flux preparat. No certifica la migració integral,
la conciliació de tot l'històric, el hosting, activació fiscal o desplegament.
El [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
detalla la prova de coincidència actual de l'acord09: també s'ha assajat la
finalització sintètica amb conflictes inicials que ara coincideixen, sense
modificar l'índex. Les divergències reals continuen sense resoldre o validar al hosting.
