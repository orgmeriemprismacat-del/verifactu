# Estructura primer: fitxers separats per BD

**SUPERADA la via d'aplicació dels lliuraments05/06 pel [procediment consolidat08](../../../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).** Aquesta carpeta conserva fonts, paquets i SQL autònoms per traçabilitat. El DDL SIF autònom no es coordina amb guards/ledger; no aplicar-lo ni executar després el runner per intentar reparar-lo. El contingut següent descriu els lliuraments anteriors.

Lliurament de la candidata #1410, segons
[EXEC-MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29-05](../../../00-control/01-governanca/EXEC-MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29-05.md).
No és una migració de dades ni una certificació del paquet global.

| BD | Fitxers i delta respecte dels dumps aportats | Aplicació preparada |
| --- | --- | --- |
| [WEB](web_dev/README.md) | 21 taules noves, 9 columnes noves, DNI fins a mínim 30, índexs/CHECK/FK i 8 triggers; CHECK IDPAG separat. | Executors guardats existents, pla previ i postflight. |
| [GESTIO](gestio_dev/README.md) | `estat` MyISAM → InnoDB. Staging UC011 opcional, separat. | Executor guardat existent; preservació de dades i metadades. |
| [INTRA](intra_dev/README.md) | 5 CHECK, `notificacions.ORIGEN_UPDATED_AT` i índex. 10 taules UC130 opcionals, separades. | Preflight de dades SELECT-only i executor guardat existent. |
| [SIF](sif_dev/README.md) | Inventari dels 88 fitxers pendents; 59 fonts additives i DDL revisable dels altres 29. | **Aplicació bloquejada:** cal fase canònica sense seeds i resolució dels gates/ledger. |

Els noms `SOURCE_ONLY` i `REVIEW_ONLY` identifiquen SQL concrets per inspeccionar
el delta. **No importar-los en bloc:** `IF NOT EXISTS` no compara contingut ni
defineix equivalència. WEB/GESTIO/INTRA utilitzen els executors inclosos que
rebutgen estructures divergents, objectes parcials i plans obsolets. No s'hi
inclouen imports de dades, seeds, highwater IDPAG, activació fiscal ni escriptura
manual del ledger. Els camps que són NULL per història es mantenen NULL.

L'[informe i ordre de treball](../../../documentacio/05-bases-de-dades/MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29.md)
detalla els límits i les proves. No s'ha aplicat res a DEV/producció ni s'ha
fusionat a main. `gestio.intranet` queda fora d'aquest circuit.

## Generar els quatre ZIP des del repositori

```sh
python scripts/migration/structure-2026-10-29/web_dev/build_package.py --check
python scripts/migration/structure-2026-10-29/gestio_dev/export_package.py --check
python scripts/migration/structure-2026-10-29/intra_dev/export_package.py --check
python scripts/migration/structure-2026-10-29/sif_dev/export_structure_sources.py --check
python scripts/migration/structure-2026-10-29/build_archives.py --output-dir /ruta/fora-del-repo/estructura
```

Els ZIP són deterministes i contenen només els SQL/manifests del domini,
documentació i dependències operatives revisades, amb les mateixes rutes que
al repositori. No inclouen dumps ni dades personals. Cada ZIP s'extreu en una
carpeta pròpia; no barrejar els quatre `RELEASE_MANIFEST.json`.

## Comprovar un ZIP extret

Des de la seva arrel:

```sh
python scripts/migration/structure-2026-10-29/verify_release.py --root .
```

Aquesta comprovació verifica mides i SHA256 de tots els fitxers lliurats; no es
connecta a cap BD. Els exportadors i proves de desenvolupament es mantenen al
repositori complet; no són dependències d'aplicació dels ZIP. Per als assaigs
WEB/GESTIO/INTRA cal Python3 i `PyMySQL==1.1.2`; els exemples dels README usen
exclusivament esquemes descartables `migration_lab_*`. Les variables i plans
de connexió es guarden fora del repositori, sense posar credencials al SQL.
