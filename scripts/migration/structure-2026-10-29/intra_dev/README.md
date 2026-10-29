# Estructura INTRA — delta de 29/10/2026

Delta sobre les **17 taules existents** de `intra_dev (2).sql`, amb SHA al
manifest. Els SQL lliurats no seleccionen cap BD. Les dades i el dump privat
no formen part del paquet. Preparat en la candidata #1410; no desplegat.

| Fase | Fitxer | Canvi |
| --- | --- | --- |
| Preflight/postflight | `00_prepostflight_readonly.sql` | SELECT compatibles amb phpMyAdmin: definicions i valors que vulnerarien els CHECK. |
| Obligatòria | `01_core_delta_SOURCE_ONLY.sql` | 5 CHECK en 4 taules; columna nullable `notificacions.ORIGEN_UPDATED_AT DATETIME(6)` i índex `(ORIGEN_SISTEMA,ORIGEN_UPDATED_AT)`. |
| Opcional, revisió owner/DBA | `90_optional_uc130_REVIEW_ONLY.sql` | 10 taules candidates UC130; mantenir fora de la fase bàsica fins revisar contractes, col·lació i permisos. |

CHECK nous: `chk_intra_apartat_permission`, `chk_intra_permission`,
`chk_intra_sif_action_status`, `chk_intra_notif_severity` i
`chk_intra_notif_action`. No s'afegeixen files, permisos, usuaris, notificacions,
UUID ni timestamps històrics. La columna nova queda NULL a les files anteriors.
Després del delta bàsic continuen 17 taules; amb UC130 serien 27.
`gestio.intranet` no és una font d'INTRA ni forma part d'aquest circuit.

## Procediment executable

Els SQL de canvi són fonts per revisió. **No importar-los en bloc:** el runner
existent compara columnes, índexs, FK i CHECK amb el contracte físic, comprova
col·lisions de noms, atura objectes parcials/divergents abans del primer DDL i
salta els objectes compatibles. Comprova el pla de nou abans d'aplicar-lo i
verifica l'estat final. MySQL fa commit implícit del DDL.

Des de l'arrel del repositori/paquet, amb Python3 i PyMySQL, exemple només en
un clon descartable `migration_lab_*` amb socket de laboratori:

```sh
python scripts/migration/structure-2026-10-29/verify_release.py --root .
python scripts/migration/structure-2026-10-29/intra_dev/preflight.py \
  --schema migration_lab_intra
python scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --domain intra --mode plan --schema migration_lab_intra \
  --private-plan /ruta/privada/intra-core-plan.json
```

El preflight executa només SELECT: exigeix metadades compatibles i zero valors
invàlids per als cinc CHECK. Si hi ha incidències, deixar-les en revisió sense
normalitzar-les ni sobreescriure-les. Revisar el pla, còpia de seguretat i
finestra de manteniment; repetir el preflight amb els escriptors aturats abans
del DDL. L'ALTER també rebutja files que vulnerin els CHECK.

Per a l'assaig autoritzat en el clon, o una aplicació futura separadament
autoritzada:

```sh
PRISMA_MIGRATION_DDL_APPROVED=YES \
python scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --domain intra --mode apply --schema migration_lab_intra \
  --private-plan /ruta/privada/intra-core-plan.json \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL
```

Després repetir els SELECT/preflight i generar un **pla nou**, en una altra
ruta privada, que ha d'indicar cinc operacions `ALREADY_PRESENT`. Un replay
compatible amb el pla nou aplica zero operacions. No reutilitzar el pla anterior
ni crear files al ledger.

## Fase UC130 separada

Taules: `uc130_commercial_group`, `uc130_membership`, `uc130_commercial_line`,
`uc130_commercial_draft`, `uc130_confirmation_journal`, `uc130_audit_event`,
`uc130_owner_checkout_request`, `uc130_payment_handoff`,
`uc130_payment_handoff_request` i `uc130_uc107_association`.

La creació no activa el circuit ni pobla snapshots. Després d'aprovar el contracte
owner/DBA, executar el mateix preflight i pla amb `--include-optional`; revisar
les 15 operacions totals. A l'aplicació calen també `--include-optional` i
`PRISMA_MIGRATION_DBA_APPROVED=YES`. Els dos flags són un gate de l'executor,
no una aprovació obtinguda en aquest lliurament. La col·lació efectiva ha de
coincidir amb el contracte; no fer conversions globals per silenciar un error.

## Verificació del lliurament

Al ZIP, `verify_release.py --root .` comprova la integritat del lliurament.
Al checkout complet, `export_package.py --check` contrasta els SQL exportats i
el manifest amb les fonts i els SHA del contracte, sense connexió. El manifest
conté les definicions físiques exactes i les dependències necessàries per al
runner. `--write` només regenera exports durant desenvolupament després d'una
revisió versionada. L'aplicació a DEV/producció continua prohibida en aquest encàrrec.

`test_mysql_delivery.py` és només del checkout complet: rep `--snapshot` amb el
dump privat pinat i `--private-evidence` fora del repositori. Amb el socket de
laboratori, reconstrueix el DDL en un esquema nou `migration_lab_*`, prova una
fila sintètica preexistent, rebutja el valor CHECK invàlid en preflight, aplica
els cinc passos bàsics i els deu UC130 i verifica replay de zero operacions.
No importa dades originals ni esborra esquemes o taules.
