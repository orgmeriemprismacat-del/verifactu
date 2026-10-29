# UC011: perfil propietari i prerequisit de claims abans d'importar

Coordinació de #1410 amb la PR propietària
[#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870), font revisada
[`90b2a1e20dba4ef2d6188da97973ea9b986df0ce`](https://github.com/orgmeriemprismacat-del/verifactu/commit/90b2a1e20dba4ef2d6188da97973ea9b986df0ce).
És una ref concreta en branca, no integració a main, importació autoritzada o
validació al hosting. La política i el writer continuen al seu propietari.

## Què ha canviat al propietari

El perfil de335c85c7 ja acreditava codi de rectificatives, propagació estricta
de `data_pagament` i reconciliació tècnica per ID d'origen/UUID. La ref90b2
conserva aquestes interfícies i afegeix el prerequisit efectiu de claims:

- `HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport()`
  només admet inspecció canònica neta, de lectura, estat `APPLIED`, entrada
  aplicada i recomptes de bloqueig estrictament enters zero, amb mapa no buit.
- `HistoricalInvoiceMigrationService::importHistoricalInvoice()` inspecciona
  aquest estat dins de la transacció abans del preflight d'importació i del
  repositori que insereix factures. El servei protegeix totes les entrades;
  no depèn d'escollir el trial CLI.
- `uc011-historical-dev-trial.php` exposa l'estat de claims en preview i rebutja
  l'execució si no és net/aplicat. `process-historical-invoice-migration.php`
  exigeix entorn DEV, DSN i BD efectiva `sif_dev`, confirmació exacta i un únic
  payload privat, sense symlink i fora de checkout/DocumentRoot. Els errors
  públics són sanititzats.

La mera existència de `historical_invoice_legacy_coverage` no prova backfill,
procedència o registre canònic. Un CREATE autònom sense entrada corresponent
al ledger continua sent estat parcial. Aquesta actualització reforça el
bloqueig: no l'elimina ni autoritza reparar el ledger manualment.

Fonts exactes de la revisió: inspector, servei, dos CLI, migració canònica
`2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` i
[dossier propietari10](https://github.com/orgmeriemprismacat-del/verifactu/blob/90b2a1e20dba4ef2d6188da97973ea9b986df0ce/documentacio/04-casos-us/UC-011/10-preflight-claims-entrades-cli-2026-10-29.md).
El dossier també documenta les proves del servei/MySQL i l'evidència material
que el propietari encara no ha acreditat al seu HEAD.

## Integració del contracte a #1410

`prepare_uc011_material_handoff.py` incorpora un perfil explícit de20 fitxers
amb SHA verificats. Inclou els12 fitxers de la revisió anterior, amb el nou
SHA del servei, i vuit fonts addicionals del gate/CLI/migració/proves/dossier.
La selecció nova exigeix checkout i ref complets explícits:

```text
--uc011-owner-checkout /privat/uc011-90b2-revisat
--uc011-owner-ref 90b2a1e20dba4ef2d6188da97973ea9b986df0ce
```

Els perfils335c85c7 i3cd6e2c6 es conserven. La constant anterior no s'ha
reassignat i no es reetiqueten paquets ja generats. La modificació o absència
d'un fitxer del perfil nou es rebutja abans d'emetre material privat; altres
refs continuen amb contracte desconegut.

No s'afegeix un quart indicador de capacitat que es pugui confondre amb
aprovació d'importació. Les tres capacitats existents continuen descrivint
codi revisat; `ready_for_import=false`, `eligible_for_import=false`,
`evidence={}`, cap payload fiscal i zero connexions/escriptures es mantenen.
El preparador no carrega PHP del propietari ni invoca el servei, el preflight
amb PDO real o els CLI d'importació. No es duplica el seu gate en Python.

## Proves i límits

Les proves del handoff cobreixen20 fonts pinades, preservació dels gates,
deriva de l'inspector/CLI/migració i absència d'una entrada requerida. També
es verifica amb el checkout privat real que el perfil90b2 coincideix i que
no es pot atribuir el nou servei al perfil335 anterior.

S'han executat les classes propietàries exactes amb PHP8.4 sense xarxa:
17 casos purs del criteri de readiness i8 del seu inspector amb PDO simulat.
La migració real del perfil només es llegeix per comprovar-ne el SHA; no
s'executa. Els nou casos negatius del CLI fan servir configuració i autoload
sintètics, sense serveis disponibles ni connexió; un error sanititzat comú
no equival a una prova d'importació real o del servei complet.

No s'han executat `HistoricalInvoiceMigrationServiceTest`, assaigs MySQL
del gate, benchmark del preflight agregat, importació històrica o E2E WEB/SIF.
L'estat actual dels claims i ledger reals, les rectificatives, dates divergents,
originals/PDF i relacions materials continuen pendents del propietari i de
l'aplicació controlada posterior. El SIF manté els bloquejos estructurals
del [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
