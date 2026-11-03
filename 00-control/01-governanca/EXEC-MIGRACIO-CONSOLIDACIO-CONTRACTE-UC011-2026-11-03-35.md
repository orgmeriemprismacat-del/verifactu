# EXEC-MIGRACIO-CONSOLIDACIO-CONTRACTE-UC011-2026-11-03-35

**Estat:** continuació tècnica ACORDADA de #1410/#1441.
**Font:** responsable, 03/11/2026: «si no pots onar el conjunt per correcte
doncs continua amb el que tocaria», després de la revisió de C34.
Abast vigent: preparació; aplicació real i accés a DEV ajornats.

## Problema i fonts verificades

El paquet C34 és íntegre per a faf691b0, però no incorpora els tres commits
667be16d2, f5487166e i fcb701398 de la branca responsable #1410.
Aquests actualitzen el contracte de transport UC011, el digest immutable
del productor i la seva regressió. El contracte de nou fonts passa
d'a44e77e6 a l'snapshot afcda232; canvia el pin del publisher que valida
privacitat imbricada i es conserven les altres vuit fonts.

El dossier49 del propietari #870, a 06d895f0, identifica aquests canvis i
les proves de composició encara pendents. #1440 ofereix el checkout
e46618f7 i la suite propietària existent de146 casos/13 pins.
Integritat de pins, execució de proves i conciliació material són diferents.

## Consolidació autoritzada

Incorporar els tres fitxers de #1410 amb els bytes exactes de fcb701398,
sense substituir la resta de la continuació ni fusionar branques.
Registrar procedència, hashes de codi i comparació amb la base comuna.
Conservar els contractes, comparadors, quiescència, idempotència i guards.

El contracte dels cinc CSV i les seves nou fonts és independent del perfil
d'importació de factures126b54e3/32 pins; aquest perfil seleccionat no canvia.
No es crea un reconstructor, publicador, importador o writer UC011 paral·lel.

Qualificar la suite propietària existent en checkout privat revisat, amb
PHP CLI i fixtures/HMAC exclusivament sintètics; cap clau o dada real.
Conservar els13 pins abans/després i no atribuir PASS a casos no executats.
La suite sense BD no valida MySQL, fiscalitat, dades històriques o hosting.

Regenerar prepare/postflight amb els pins actuals, comparar els artefactes
i comprovar el ZIP i la seva extracció amb verify-package.
El paquet anterior es preserva amb els seus rebuts; no s'editen els reports
per convertir-los en una execució del codi nou. Sidecar extern separat,
vinculat al commit real. Dades, dumps, deltes i hashes de dades fora de Git.

## Coordinació i límits

Reutilitzar el mateix preparador, productors i MigrationRunner/ledger.
Conservar148 SQL, classificació86/4 i prefix SIF>14 només laboratori.
Rebase SIF només de les referències exactes de registre afectades i annex35;
cap canvi de política de població o de propietari. Conservar C34 com a fixture.
Revisions de còpia, factures administratives, ACL, UC090 i FK continuen obertes.
Cap SQL real, ledger manual, factura modificada/reemesa, cobrament, grant/seed,
registre/hash fiscal, AEAT, activació, desplegament o merge a main.

