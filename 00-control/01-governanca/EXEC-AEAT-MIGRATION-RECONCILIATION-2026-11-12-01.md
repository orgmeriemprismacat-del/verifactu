# EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01 — Conciliació acreditable del bloqueig SCHEMA_AUDIT de DEV

**Data:** 12/11/2026. **Estat:** continuació de l'encàrrec tècnic de [DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01](DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01.md). La responsable demana continuar expressament el diagnòstic aportat al xat: 85 migracions sense registre i un seed sense registre vàlid, sense utilitzar `root`, inventar assentaments ni afeblir PRE/PROD. **No és una aprovació d'una excepció al gate d'enviament.**

## Evidència de codi i límits

Tall revisat: `main@7f04499ca111e4c7aa64cf507727a54f02a599f6`. El bootstrap `sif/database/bootstrap/sif_dev_full_2026-10-11.sql` inclou exactament 60 assentaments de migració; tots els SHA256 coincideixen amb les fonts actuals. Dels 145 SQL actuals, els altres 85 no hi estan registrats. El bootstrap conté el text del seed fiscal però no un INSERT al ledger de seeds. Aquesta és una explicació contrastable del patró informat, **no prova que el servidor s'importés amb aquest fitxer** ni que les seves instruccions s'executessin correctament.

Les 16 definicions estàtiques finals de triggers són de governança UC010. No hi ha definicions de triggers a `factura`, `factura_registres` o `fiscal_queue` en aquest catàleg. El gate actual del preflight/worker crida `MigrationRunner::inspect()` i no l'inventari de triggers. No s'atribueix als triggers el recompte de 86 fallades.

Els informes del servidor i els seus recomptes provenen del context aportat; no s'han recuperat els JSON originals ni obert la BD del hosting en aquesta execució. Les comprovacions de codi/font i les proves locals són independents d'aquesta limitació.

## Concreció tècnica de l'encàrrec

1. Ampliar el diagnòstic privat existent `comvive-sif-migration-drift-inspect.php`, amb el mateix nom de sortida, per conservar les fallades originals i obtenir procedència del ledger, riscos de replay per fitxer, definicions visibles dels triggers i estat físic del seed.
2. Separar presència, correspondència textual, execució històrica i garanties operatives. Ni taules/columnes presents ni 60 files al ledger autoritzen a donar una migració per executada.
3. Limitar el diagnòstic a CLI sense arguments, `SIF_ENV=development`, configuració development i BD exacta `sif_dev`. Consultes de lectura, sense locks ni aplicació de DDL/DML. El `SET NAMES` de la connexió canònica només configura la sessió. Resultat privat atòmic amb permisos `0600`.
4. Mantenir `ready_to_send=false`, `auto_apply_allowed=false`, `repair_authorized=false` i `operational_contract_verified=false`. Preflight, worker, `MigrationRunner`, SQL històrics, factures i cobraments es conserven sense modificacions.
5. La comprovació de seed examina la fila única i la correspondència amb el final de `factura_registres`, en una sola instrucció de dades sobre InnoDB i amb aïllament compatible. No recomputa tots els hashes, no prova predecessors ni autoritza reconstruir una cadena.

## Alternatives descartades en aquesta continuació

- Marcar les 85 migracions o el seed com a aplicats sense execució/evidència pròpia.
- Reexecutar el bootstrap sobre una base amb dades o executar automàticament tots els SQL pendents. Hi ha ALTER no idempotents, canvis de dades i reemplaçaments de triggers; DDL parcial no és reversible per una transacció ordinària.
- Excloure governança o altres migracions del gate AEAT abans d'acreditar un contracte operatiu complet. La distinció entre governança i enviament no prova per si sola que es pugui obrir el gate.
- Confondre definicions de triggers que coincideixen amb proves del seu comportament, dels permisos o de SQL dinàmic.

## Traçabilitat i estat

Continuació de la PR #1688, reconciliada amb el tall actual de main; no es crea un segon worker ni un segon inspector operatiu. [Procediment i lectura del resultat](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-AEAT-SCHEMA-RECONCILIATION-2026-11-12.md).

**DOCUMENTAT i IMPLEMENTAT:** diagnòstic en branca. **PROVAT:** execució nativa local de proves de fonts, casos adversos i PDO simulat; resultats exactes al procediment. **VERIFICAT AL HOSTING / DESPLEGAT:** no. No s'han utilitzat credencials privilegiades ni activat AEAT, crons de remissió, SMTP o migracions. No canvia cap criteri fiscal ni s'emet una certificació del SIF.

## Pas posterior

Obtenir un informe V3 de PAY-DEV; comparar cada diferència amb el contracte real. El seed canònic preserva una fila existent, però reparar-ne el registre només és admissible amb execució real i estat fiscal coherent, mai amb un INSERT històric fictici. La conciliació dels altres 85 fitxers i qualsevol excepció DEV del gate queden pendents d'aquesta evidència. Una PR de diagnòstic no autoritza aquests canvis de dades.
