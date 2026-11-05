# Estructura GESTIO — delta de 29/10/2026

Aquest paquet compara el dump aportat `gestio_dev (5).sql` amb el DDL canònic.
El SHA del dump figura a `manifest.json`; el dump i les dades no formen part del
paquet. No pressuposa una BD buida. És preparació en la candidata #1410, sense
execució a DEV/producció ni autorització per fer-la.

| Fase | Fitxer | Canvi |
| --- | --- | --- |
| Diagnòstic | `00_prepostflight_readonly.sql` | SELECT de motor, columnes, índex i recompte de `estat`; compatible amb phpMyAdmin. |
| Obligatòria | `01_estat_engine_SOURCE_ONLY.sql` | Només `estat`: MyISAM → InnoDB; preserva files, ID, columnes, col·lació, índex, comentaris i AUTO_INCREMENT. |
| Opcional, revisió UC011 | `90_optional_uc011_staging_REVIEW_ONLY.sql` | Crear `legacy_facts_rels_snapshot` només si l'owner de #870 la necessita i n'aprova l'estructura. No entra en l'execució obligatòria. |

No falten columnes d'origen en les taules GESTIO del circuit segons el dump
aportat. Ja existeixen els eixamplaments de `estat` (DNI20, SITUACIO400 i TEXT),
`factures.import DECIMAL(12,2)`, els tres índexs de consulta de factures i les PK
d'`info_pack`, `reptes_enquestes` i `informe_tutor`: no es tornen a aplicar.
`gestio.intranet` és d'un altre sistema retirat: queda fora; cap DDL o esborrat.

## Procediment executable

Els SQL de canvi són fonts per revisar el delta. **No s'importen directament:**
el runner existent valida el contracte físic, calcula una empremta privada de
totes les files de `estat`, atura divergències, comprova que el pla no ha canviat
i verifica dades i metadades després de la conversió. Un replay compatible no
executa DDL. MySQL fa commit implícit del DDL.

Executar des de l'arrel del repositori/paquet amb Python3 i PyMySQL. Exemple
només per a un clon descartable amb nom `migration_lab_*` i socket de laboratori;
no canviar-lo per un esquema real durant aquesta preparació:

```sh
python scripts/migration/structure-2026-10-29/verify_release.py --root .
python scripts/migration/4bd-2026-10-29/prepare_gestio_estat_engine.py \
  --mode plan --schema migration_lab_gestio \
  --private-plan /ruta/privada/estat-plan.json
```

Primer revisar el diagnòstic i el pla, disposar de còpia de seguretat i aturar
tots els escriptors de `estat`. Si el pla detecta dates històriques amb zeros,
queda en revisió: només després de revisar la preservació d'aquells valors
generar un pla nou afegint `--zero-date-policy preserve-legacy`. No es corregeixen
ni normalitzen dates de forma implícita.

Només per a l'assaig autoritzat en el clon, o una aplicació futura separadament
autoritzada amb les mateixes garanties:

```sh
PRISMA_MIGRATION_DDL_APPROVED=YES \
PRISMA_MIGRATION_ESTAT_WRITERS_QUIESCED=YES \
python scripts/migration/4bd-2026-10-29/prepare_gestio_estat_engine.py \
  --mode apply --schema migration_lab_gestio \
  --private-plan /ruta/privada/estat-plan.json \
  --confirm APPLY_REVIEWED_ESTAT_ENGINE
```

Després repetir els SELECT i generar un **pla nou** en una altra ruta privada:
ha d'indicar `ALREADY_PRESENT` i mantenir recompte/empremta/comentaris/counter.
El pla antic correspon a l'estat anterior i no es reutilitza després del DDL.
Si hi ha divergència, conservar l'evidència privada i deixar en revisió; no
restaurar un motor anterior ni escriure cap ledger manualment.

La fase opcional UC011 només lliura el SQL per revisió; `IF NOT EXISTS` no acredita
que una taula preexistent sigui compatible. No s'ha d'executar automàticament ni
utilitzar com a certificat d'importació o conciliació de factures.

## Verificació del lliurament

Al ZIP, `verify_release.py --root .` comprova la integritat del lliurament.
Al checkout complet, `export_package.py --check` comprova sense connexió que els
SQL i el manifest corresponen a les fonts canòniques i als seus SHA. El manifest
enumera les dependències del runner que han d'acompanyar el paquet. `--write`
és una eina de desenvolupament per regenerar els exports després d'una revisió
versionada. Aquest lliurament no transforma dades ni modifica factures.

`test_mysql_delivery.py` és només del checkout complet: rep `--snapshot` amb el
dump privat pinat i `--private-evidence` fora del repositori. Amb el socket de
laboratori, reconstrueix únicament el DDL en un esquema nou `migration_lab_*`,
afegeix una fila sintètica, prova preservació/empremta i replay de zero operacions.
No importa dades originals ni esborra esquemes o taules.
