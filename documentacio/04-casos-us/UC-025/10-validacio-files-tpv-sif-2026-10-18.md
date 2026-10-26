# UC-025 — Validació independent de files signades al SIF (18/10/2026)

**Estat:** canvi de codi + regressions preparades a #916; sense merge ni autorització de desplegament.

## Baselines i propietat

- `main`: `72f26c10384dd79ba25aebb4b1a819aaa8b26ae0` (18/10/2026). #916: `7a1399c3bdfdc9f7b008432c768893724fad8a7c` abans d'aquest canvi, DRAFT. #927: `1753c435c067dd1785e5679d4e4717f8e1a0bbf1`, DRAFT; conserva propietat de `reconcile.php`, `TransactionRunner`, `PaymentActionGateway` i `PaymentActionEventRepository`.
- `AGENTS.md`, registre DEC-GOV, DEC-FRAC, decisió IDPAG compartit i dossiers UC-025 00–09: no es canvien decisions fiscals o comercials. `original/` i `codi-drive/` intactes.

## Defecte C-025-SIF-ROW-01

El parser INTRANET `REDSYS13-EXACT-V2` valida `DS_ORDER` alfanumèric i data real. Tanmateix el servei SIF també es pot cridar directament des d'un client intern amb HMAC/rol. La `normalizeRow()` anterior només limitava la llargada de l'ordre i convertia `movement_date` a text lliure (fins i tot un valor buit o una data impossible). Això podia guardar un diagnòstic immutable amb origen que el parser hauria rebutjat i falsejar-ne l'equivalència de replay.

**Canvi del servei en #916:** exigeix `ds_order` string ASCII alfanumèric d'1 a 40 caràcters (conserva zeros); `movement_type` string CHARGE/REFUND sense valors implícitament convertits; `movement_date` string `YYYY-MM-DD` de calendari real, també amb anys de traspàs; `source_line` manté enter positiu i índex per defecte, amb import en cèntims segons `DecimalAmount`. Validació abans d'obrir transacció o crear `reconciliation_run/item`. Les files invàlides fallen 422 sense diagnòstic `MATCHED` ni mutació fiscal.

## Tests

- `sif/tests/Unit/TpvReconciliationContractTest.php`: prova nova `testSignedTpvRowsRejectMalformedOrdersAndDates`, incloent un ordre amb caràcters especials, arrays, números, data absent, 29/02 no vàlid, any de traspàs vàlid i codificació errònia. Les proves de `source_line` mantindran data explícita.
- `sif/tests/run-uc025-sif-row-boundary-no-db.php`: executable PHP aïllat de `normalizeRow()` de la **classe productiva exacta**, sense MySQL ni SQLite.
- Adaptació de les fixtures directes del workflow PHP, composició #927, runner de transacció única, HTTP SQLite i integració MySQL (data explícita). No es toquen les classes de #927 ni els resultats històrics.
- **PASS aïllat i reproduït (PHP CLI 8.4.24): 32 proves / 0 FAIL** sobre el mètode `normalizeRow()` extret exactament del blob candidat `b39847665cb70f8bc37011d3328a3881b2fa54c2` (2.401 caràcters; FNV32 `ad8d6439`). El runner versionat `sif/tests/run-uc025-sif-row-boundary-no-db.php` té blob `2f72765b1c27e53b7360abc472c09f9059428dbc`, idèntic als bytes executats segons `git hash-object`. `php -l` del runner i de la classe reduïda del banc de proves: PASS. Els suport tècnics (`SifException`, `DecimalAmount` i `money()`) s'han reconstruït de manera aïllada per executar la funció, **no són un checkout PHP complet**. No atribuir aquest PASS a la suite de la classe íntegra o als tests MySQL.

**NO EXECUTAT** en aquest tall: runner amb la classe de producció íntegra i autoload canònic, PHPUnit/no-DB complet, HTTP, MySQL/concurrència ni proves d'entorn; cal executar-los contra els HEAD publicats. Les evidències anteriors no acrediten automàticament aquest canvi.

## Gates

Permisos/ACL, HMAC, relació amb WEB, export Redsys bancari real i concurrència/commit incert continuen NO EXECUTAT. El tancament de la UC no es dedueix d'aquest canvi. SUPERADA PARCIALMENT la descripció del servei als dossiers anteriors que acceptava dates arbitràries; conservar-los com a històric.
