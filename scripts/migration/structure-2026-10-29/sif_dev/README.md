# SIF — export històric d'estructura i via vigent

**Entrada vigent:** [procediment consolidat de les quatre BDs](../../../../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
El paquet actual conserva **148 SQL canònics, 58 migracions registrades al
snapshot i 90 pendents**. Aquesta carpeta exporta el tall històric anterior
de 146 SQL i 88 pendents; els seus manifests i fragments es conserven sense
reescriure'ls com si fossin l'inventari actual.

La integració estructural ja existeix al mateix
[`MigrationRunner`](../../../../sif/src/Database/MigrationRunner.php), amb
`planStructurePrefix()` i `migrateStructurePrefix()`. La CLI
[`apply-structure-migration-prefix.php`](../../../../sif/scripts/apply-structure-migration-prefix.php)
selecciona un prefix contigu d'1 a 90, conserva el ledger canònic i comprova
les postcondicions; aquesta ruta no executa seeds. Els SQL exportats aquí
continuen sent fonts de revisió i no s'han d'importar directament.

**Límit d'aplicació:** els prefixos superiors a 14 continuen restringits als
laboratoris `migration_lab_*`, d'acord amb les autoritzacions documentades.
La preparació del codi no concedeix autorització per executar cap SQL a DEV
o producció, completar revisions materials, importar factures o activar
circuits fiscals. No s'ha executat aquesta ruta sobre bases reals en l'encàrrec.

El comprovador offline descrit a continuació continua verificant l'export
històric de 88 fitxers. El seu resultat no qualifica l'aplicació dels 90 actuals.

<details>
<summary>Lliurament estructural original de 88 pendents, conservat com a antecedent</summary>

# SIF — fitxers d'estructura pendents

Aquest lliurament mostra el SQL estructural que falta respecte del dump aportat:
**95 taules, 58 migracions registrades, 88 fitxers canònics pendents**. No certifica
la migració de dades ni la conciliació de factures. No conté dades del dump.

## Fitxers

- `STRUCTURE.md`: taules, camps i restriccions de tots els 88 fitxers, amb els
  29 casos de revisió descrits individualment.
- `structure_manifest.json`: inventari complet, SHA256 canònics, línies d'origen,
  noms de columnes, índexs, restriccions i FK. Distingeix objectes absents al dump,
  objectes ja presents i prerequisits que crearà un fitxer anterior.
- `59_additive_sources/`: les 59 fonts additives assajades prèviament en un clon
  **d'estructura buit** de laboratori. Inclou la font immutable de l'ALTER de UUID;
  la seva aplicació depèn de `UsocFundScopeMigrationGuard`, que conserva la
  col·lació de la factura pare.
- `29_review_fragments/`: fragments CREATE/ALTER/INDEX sense DML ni DROP dels
  fitxers pendents mixtos o que requereixen revisió. Un ALTER que combina DROP i
  ADD s'omet íntegrament: extreure'n només l'ADD canviaria el contracte original.
  Els triggers substituïts i canvis no separables tenen referència i SHA al
  manifest; no es dissimulen com a canvis completats.
- `00_prepostflight_readonly.sql`: metadades i ledger de només lectura compatibles
  amb phpMyAdmin. No consulta documents, identitats ni files de negoci.
- `pending_baseline.json` i `snapshot_structure.json`: fotografia estructural
  sense registres personals; permeten reproduir l'exportació sense reobrir el dump.

Tots els SQL exportats són **SOURCE ONLY, per revisió**. No són punts d'entrada
d'execució i no s'han d'importar directament amb phpMyAdmin o un client MySQL.
No s'ha modificat cap SQL canònic ni s'hi ha escrit cap registre de ledger.

## Verificació reproduïble, sense base de dades

Des de l'arrel del checkout de #1410:

```sh
PYTHONDONTWRITEBYTECODE=1 python scripts/migration/structure-2026-10-29/sif_dev/export_structure_sources.py --check
PYTHONDONTWRITEBYTECODE=1 python -m unittest discover -s scripts/migration/structure-2026-10-29/sif_dev -p 'test_*.py'
```

El comprovador rebutja SHA canònics diferents, exports alterats, exports que
falten i SQL obsolet afegit als directoris generats. No connecta a MySQL.

## Ordre i bloquejos de l'aplicació posterior

1. Comparar el dump i el ledger amb el servidor autoritzat mitjançant diagnòstics
   de lectura, i verificar les definicions físiques dels objectes preexistents.
2. Revisar els 29 fitxers indicats, els prerequisits dins de la sèrie i els
   preflights UC010/UC011. La presència al ledger i l'existència d'una taula són
   comprovacions diferents.
3. Resoldre la integració d'una fase exclusivament estructural dins del runner
   canònic, amb selecció explícita i sense seeds, abans d'aplicar aquest paquet.
4. Assajar aquella ruta completa sobre un clon amb dades existents i repetir-la.

**Aplicació SIF: NO-GO en aquest lliurament.** El `MigrationRunner::migrate()`
actual recorre tots els pendents i després crida `seed()`. Executar-lo aquí
inclouria DML i DROP prohibits; executar els SQL per fora i afegir-los al ledger
manualment tampoc és admissible. No es dona una ordre d'aplicació que eludeixi
aquests límits. L'inventari i els fragments fan concret el treball estructural
pendent; no substitueixen aquell pas d'integració.

L'assaig anterior dels 59 fitxers va acabar amb 161 taules, 2.125 columnes,
207 relacions FK i 119 CHECK; el ledger buit de laboratori va quedar buit. Això
acredita un assaig DDL parcial, **no** l'acceptació dels 88 pel runner ni una prova
amb totes les dades del servidor. Evidència:
`documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/` i el dossier
`MIGRACIO-AUDITORIA-SIS-DUMPS-2026-10-29.md`.

UC011/#870 conserva la propietat de la importació de factures històriques.
UC090 conserva els seus prerequisits i revisions; crear taules no aprova ni
activa decisions, concessions, cobraments, devolucions, notificacions o emissions.

</details>
