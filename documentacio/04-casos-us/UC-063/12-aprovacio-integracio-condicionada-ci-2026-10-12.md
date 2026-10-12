# UC-063 — Aprovació d'integració a main amb CI no operativa (2026-10-12)

## Decisió explícita i abast

**Aprovació de la responsable del projecte, 12/10/2026:** «no funciona el github com hem dit. de moment es fusiona aixi o fes els checks». S'aplica com a **autorització condicionada d'integració de desenvolupament** de la PR #652 a `main`, sense afirmar que GitHub Actions passi i **sense autorització per desplegar a PRE o PROD**.

La decisió substitueix el NO-GO d'integració exclusivament per aquesta PR i aquestes evidències. No és una dispensa global de proves MySQL per a altres PRs o un GO funcional/fiscal.

## Correcció que s'accepta a main

- Dos competidors poden veure el mateix `DS_ORDER` absent abans d'intentar l'INSERT.
- Recuperar **només** l'error MySQL `PDOException` `23000/1062`.
- Rellegir la intenció confirmada amb `SELECT ... FOR UPDATE` (lectura actual malgrat una instantània anterior `REPEATABLE READ`).
- Si no hi ha registre per al `DS_ORDER`, propagar l'error original perquè podria correspondre a una altra clau UNIQUE.
- Comparar exactament l'identificador `DS_ORDER` (inclosa caixa), identificadors comercials, import, moneda, terminal, snapshot canònic, creador i venciment: coincidència → reutilitzar `UUID_INTENT` original i estat; divergència → `409`.
- No exposar snapshot privat/PII en el replay; preservar el càlcul de PACK amb cèntims enters (#650) i la seva semàntica de replay comercial canònic.

## Comprovacions disponibles i limitacions

- `main@5dd50b55f2926b7142ef2780cd04bfedf3c3749b` comparat amb `#652@a0bb67a9bebb8ca166cba954e0fa9fb873a8b638`: 0 commits pendents de main (behind=0), 7 fitxers de canvi, `mergeable=true`.
- **11/11 comprovacions estàtiques PASS** sobre fitxers reals del head: captura selectiva, relectura bloquejant, altra UNIQUE, `sameIntent`, comparació estricta de caixa, resposta limitada, cèntims exactes PACK, presència de les 11 proves simulades i de les 7 MySQL i dues connexions amb `REPEATABLE READ`. **No es tracta d'execució de tests.**
- Històric #293/#652: runner offline PDO simulat amb 11/11 proves PASS sobre els blobs documentats al dossier 07; no prova un entorn MySQL real ni equival a reexecutar el head actual.
- GitHub Actions [run 38181549994](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38181549994): PHP 8.2, PHP 8.4 i MySQL 8.4 informen failure amb `steps=[]`; no han executat proves. No es classifiquen com un error demostrable de l'aplicació ni com PASS.
- Entorn de revisió: PHP CLI 8.4.24 + PDO; **sense `pdo_mysql` ni servidor MySQL**, i accés directe de repositori per Git no disponible en aquest entorn. No s'han executat ara els 7 tests MySQL, ni el checkout/callback E2E.

## Risc residual i validació posterior obligatòria

**PENDENT per PRE/PROD:** executar en MySQL 8 InnoDB descartable `sif_test*`, amb dues connexions PDO independents, `SIF_ENV=test` i `SIF_UC063_ALLOW_RESET=1`, `php sif/tests/run-uc063-mysql-races.php`; exigir 7/7 PASS, conservar stdout, versions i SHA. El runner reinicialitza/trunca taules i no es pot executar mai sobre `sif_dev`, `sif_pre`, `factures` ni bases compartides.

La prova ha de demostrar un únic registre `DS_ORDER` tant en la repetició idèntica (mateix UUID) com en la divergència (409), dues connexions amb instantània `REPEATABLE READ` antiga, col·lació `utf8mb4_unicode_ci` i replay canònic PACK. També resten verificacions integrades CURS/PACK/GRUP/REGAL/USOC, E2E Redsys/worker i desplegament controlat.

**Estat:** GO excepcional d'**integració de codi a main** per la instrucció expressa, **NO-GO de desplegament i de qualificació funcional/fiscal** fins a proves reals. No ocultar el risc ni marcar CI verda.
