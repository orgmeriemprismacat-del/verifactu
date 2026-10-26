# UC-025a — Inspecció d'IDPAG BIGINT i cursor exacte (20/10/2026)

**Estat:** codi en #916 DRAFT, no integrat ni desplegat. Cap merge, FTP, DDL, flags, dades reals, escriptures econòmiques, ni canvis a `original/` o `codi-drive/`.

## Baselines, procedència i regla

- `main` inicial d'aquesta continuació: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` (mutable).
- #916 abans d'aquesta correcció: `1075c7a917b626e711757edac3edbe61f9ee383e`; #927 UC-086 `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` DRAFT, propietària de l'auditoria causal compartida, intacta.
- DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01 integrada a main: `web/database/migrations/2026_10_14_idpag_sequence.sql` defineix `LAST_IDPAG BIGINT UNSIGNED`. La prova/cutover físic #887 segueix pendent.
- Els dossiers UC-025 00–12 i UML històrics continuen vigents o històrics segons les respectives notes; cap promoció global.

## Defecte C-025A-IDPAG-32BIT

El servei d'inspecció read-only limitava `idpag` i `after_idpag` a `2.147.483.647`, mentre que l'assignador canònic utilitza BIGINT UNSIGNED. Això podia bloquejar consultes legítimes i cursors de pàgina; el cast a `int` de `next_after_idpag` podia truncar números superiors a `PHP_INT_MAX`. El formulari acceptava com a màxim deu dígits.

## Canvis acotats

- `IdpagInspectionService::idpagIdentifier` valida strings decimals sense signes, zeros inicials, notació exponencial, espais ni decimals, entre 1 i `18446744073709551615`; zero només en cursors inicials.
- Retorna `int` si el valor hi cap i string decimal exacte si supera `PHP_INT_MAX`. El mateix criteri s'aplica al cursor retornat, sense pèrdua de bits.
- `IdpagInspectionRepository` rep `int|string` en consultes PDO preparades a WEB i SIF, sense interpolar l'ID ni barrejar hosts. `limit` continua restringit a 1–50.
- Formulari intranet ampliat al màxim de 20 dígits, sense decidir una font de veritat des del navegador.
- Cap escriptura a inscripcions, factures, pagaments o comptador IDPAG. L'inspector continua només de diagnòstic i no atribueix doble càrrec per un IDPAG compartit.

## Proves i gates

- Runner `sif/tests/run-uc025a-idpag-boundary-no-db.php`: servei PHP sencer carregat per autoload, 8 entrades vàlides, 15 invàlides, sense connexió SQL.
- Regressió de contracte `testInspectorAcceptsUnsignedBigintAndPaginatesWithoutTruncation`: SQLite sintètic per a IDs 2147483648/2147483649 i inspecció read-only del màxim BIGINT UNSIGNED.
- **Pendent** comprovar esquema físic `inscripcions.IDPAG` de cada WEB, `PDO MySQL`, permís SELECT-only i l'execució dels tests E2E després del tall d'entorns #887. No es dedueix desplegament ni política econòmica de l'acceptació d'un cursor.
- **SUPERADA PARCIALMENT** qualsevol descripció anterior que limités el lector als enters de 32 bits; la documentació antiga es conserva.


## Execució nativa focalitzada — 20/10/2026

**23 PASS / 0 FAIL** al runner exacte `run-uc025a-idpag-boundary-no-db.php`, PHP CLI 8.4.24. El fitxer del servei complet (`b411ddf145cb8227586b23af5dee35081eb62d73`), el runner (`7e8f7ab362c834f2b7145a3d9e64d6190cebffd6`) i `SifException` (`666b776e462322f5112b52908a178e9a026cc979`) coincideixen amb els hashes GitHub via `git hash-object`. `php -l`: 3 PASS. S'ha usat només un autoloader de suport reduït, sense BD. Evidència: [UC-025 · 20/10](../../05-proves-i-evidencies/UC-025/2026-10-20-idpag-hardening-local.json). Les regressions SQLite/MySQL del contracte global **NO EXECUTADES**.
