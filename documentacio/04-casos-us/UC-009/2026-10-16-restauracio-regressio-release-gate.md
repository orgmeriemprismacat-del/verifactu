# UC-009 — recuperar prova de release gate dins la suite principal (16/10/2026)

**Base canònica:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` · dossier de prova de cobertura de regressions, **sense cap canvi funcional ni activació**.

## Defecte de cobertura

El runner històric de la font #213 (`9a583db69eeaddf02b343050e1c833fdc752df71`) incloïa `Prisma\\Sif\\Tests\\Unit\\AeatReleaseGateTest::class`. Al `main` actual, `sif/tests/run-uc009-tests.php` (blob `525ada0ec0762d86bb4daef21484e00f6d488b23`) no el convocava. La classe segueix existent amb blob `9cfda12addfcc1196eab48bbb3d3b3dd4c34f40b`.

Aquesta classe comprova el gate de publicació AEAT: bloqueig amb entorn/release incorrectes, transport PROD sense autorització i **revocació d'un release després de construir `SoapTransport`**. La nova suite `run-uc009-release-gate-pure.php` cobreix layouts privats, permisos i revocació del fitxer, però no substitueix de manera acreditada tots els escenaris de la classe històrica.

**No s'infereix que el comportament de producció sigui defectuós:** el forat detectat és la manca de convocatòria d'una prova existent al runner focalitzat.

## Canvi selectiu

- `sif/tests/run-uc009-tests.php`: recupera **únicament** `AeatReleaseGateTest::class` entre les unitàries de context de release; preserva totes les proves incorporades posteriorment, lock d'execució i la barrera `TestDatabase::fresh()`.
- `.github/workflows/uc-009-audit.yml`: lint explícit del fitxer de test recuperat; conserva el filtre de migracions `sif/database/migrations/**` i tots els passos preexistents.
- Aquest dossier documenta font, criteri i evidència. No modifica ni recupera de manera massiva la PR #213 o `codi-drive/`.

La classe i `SoapTransport::send()` han estat contrastats estàticament: el transport revalida el release abans de llegir payload o iniciar xarxa. No s'ha afegit cap fitxer d'un altre front.

## Fronts i límits

#877 cobreix diagnòstic de menú (intranet); #924 cobreix alerta de capçal REVIEW al preflight; #922 cobreix read-model d'integritat. No s'editen els seus paths. La PR #975 tracta exclusivament la distinció visual SENT vs ACCEPTED i també resta independent. Issues #723/#732 encara obertes; aquest lot només reconcilia un delta de suite.

La pàgina i el bridge AEAT d'intranet mantenen HTTP 503 incondicional. Cap merge, DDL, migració aplicada, cert/secret, release autoritzat, flag, AEAT TEST o desplegament.

## Proves

**Revisió estàtica:** presència de la classe i tres escenaris crítics; convocatòria exactament una vegada; filtre i passos de workflow preservats. **PASS estàtic**.

**PASS de sintaxi (PHP 8.4.24):** `php -l` sobre còpia de `sif/tests/run-uc009-tests.php` amb blob **exacte** `c3301a6f77bbb911d9f0094df1f859a58a240e6e`, verificat amb `git hash-object`. Resultat: `No syntax errors detected`. No equival a executar els tests.

**Pendent d'executar al checkout adequat:** `php -l sif/tests/Unit/AeatReleaseGateTest.php`, `php sif/tests/run-uc009-release-gate-pure.php`, `php sif/tests/run-uc009-tests.php` amb MySQL 8 de proves i extensions necessàries. Aquest canvi no acredita execució de tota la suite. Separar CI amb passos, verificació PRE i prova AEAT real.

**Estat:** candidata de desenvolupament DRAFT. UC-009 NO TANCADA. PRE/PROD NO-GO.
