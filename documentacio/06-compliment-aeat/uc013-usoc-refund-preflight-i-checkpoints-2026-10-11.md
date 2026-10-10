# UC-013 / UC-006 — Preflight fiscal-econòmic abans de baixa USOC

**Data:** 2026-10-11 · **Estat:** implementació de la branca apilada sobre PR #545, DRAFT / NO-GO fins executar regressions MySQL i AEAT TEST.

## Objectiu i dependència

USOC pot compartir una `ID_INSC` entre **dues factures i dos pagadors**. Un saldo agregat d'inscripció no autoritza una devolució de l'entitat des dels diners de l'alumne. La PR #545 reforça el **writer** `EnrollmentFundMovementRepository` perquè `REFUND_EXIT` només consumeixi lots `EXTERNAL_ALLOCATION` de la **mateixa factura**, sense assumir autoritzacions d'A→B→C ni titularitat bancària. Aquesta PR afegeix l'orquestració que faltava.

### Seqüència amb checkpoints

1. UC-013 verifica actor, sol·licitud, dues factures i dues decisions fiscals/econòmiques.
2. `UsocCancellationRefundPreflightService::assertReady` agrupa només els pagadors que han sol·licitat `REFUND`.
3. En **una transacció de preflight** reconcilia les assignacions confirmades de la factura de cada pagador al ledger de l'inscripció, usant `EnrollmentCancellationFundReconciliationService`. És materialització d'atribució existent, **no un cobrament nou**.
4. Abans de conciliar el ledger, el preflight valida també el payload econòmic (clau, import, assignació, referència, banc i data estricta) de tots dos pagadors, evitant emetre una R si el segon refund ja era invàlid. Cada devolució ha de trobar, a la **seva pròpia factura**, prou lots `EXTERNAL_ALLOCATION` no revertits, descomptant les arestes `CONSUMES` actives. Si el lot és insuficient, error **abans de la primera nova rectificativa**. El control de preflight no substitueix els locks transaccionals de #545 quan realment s'escriu el `REFUND_EXIT`.
5. `executePayer` envia `source_enrollment_id` i una correlació estable a `ManualRefundService`, que crea `payment_transaction(REFUND)` + `enrollment_fund_movement(REFUND_EXIT)` en una transacció PDO. La font de la devolució es torna a validar al writer.
6. Si falla un pas d'un pagador després d'altres commits, la petició queda `REVIEW_REQUIRED`, amb rol fallit i `payer_progress` per pagador, inclosa la R del **mateix pagador que falla després d'emetre-la**; no es retorna `COMPLETED` ni es repeteix automàticament el primer pas. L'operació requereix una recuperació manual o una futura saga amb etapes per rol.

## Proves incorporades (no executades en MySQL)

* Cas inicial 75€ alumne / 25€ factura entitat amb 10€ cobrats: s'esperen 2 `EXTERNAL_ALLOCATION`, 2 `REFUND_EXIT` i dues arestes `CONSUMES` on factura origen=destí, sense duplicats en reintent.
* A→B després d'usar 10€ dels 75€ de l'alumne: el preflight ha de denegar el refund íntegre d'alumne **abans de generar cap R**; el `CHARGE` continua existint, però el lot disponible ja és menor.
* Si el refund del segon pagador té una referència massa llarga, error 422 abans de cap rectificativa o devolució.
* Si la segona factura té un snapshot fiscal incoherent després que s'hagi finalitzat l'operació de l'alumne, el procés ha de quedar `REVIEW_REQUIRED`, amb constància de la rectificativa i el refund de l'alumne, no `COMPLETED` ni reexecució cega.

## Limitacions explícites

- La transacció de preflight **no abraça les emissions fiscals**: `InvoiceService` obre i confirma transaccions pròpies. Un altre procés podria consumir fons entre preflight i refund; el guard de #545 ha de continuar sent l'autoritat final i obligar a fer rollback de `REFUND` si falla el `REFUND_EXIT`.
- Els pagaments `ESTAT=CONFIRMED` a MySQL **no són evidència bancària independent** de transferència ni de devolució executada. `refund_reference`, data i banc aportats per la intranet tampoc acrediten per si sols que el proveïdor hagi completat l'operació. Cal prova externa i conciliació per afirmar `REFUND_CONFIRMED`.
- El preflight és deliberadament estricte: si els diners procedeixen de `INTERNAL_TRANSFER`, saldo compensat, regal o canvis de titular, **requereix un flux aprovat diferent**; no es consumeixen com a fonts directes USOC.
- Encara falta completar el flux fiscal UC-074/UC-005 abans de declarar suport integral a R1/R4, I/S i correccions R sobre R. Aquesta PR no modifica ni inventa la classificació fiscal de les baixes.
- Es tracta d'una PR **apilada sobre #545**, no integrable de manera aïllada a main. La PR #550 cobreix una variant de guard similar sobre una base antiga; reconciliar les dues per evitar canvis duplicats.
- No hi ha SQL de migració nou. Cal verificar que `enrollment_fund_movement_provenance` està aplicada a `sif_test` i `sif_pre`. `sif_dev/sif_test/sif_pre` i intranet no han estat modificades.

## Gates de validació

1. PHP lint del codi exacte i tests, runner `sif/tests/run-uc006-tests.php` i test `UsocCancellationExecutionServiceTest` sobre MySQL 8 controlat.
2. Provar reconcilació directa, saldo compartit d'USOC, sobreconsum, reintents, concurrència, rellançament després de fallada del segon pagador.
3. E2E fiscal i conciliació bancària/TPV amb prova externa, inclosa la diferència entre sol·licitud, ordre i devolució confirmada.
4. Evidència d'execució amb SHA i resultat abans d'habilitar qualsevol despliegue.

**Conclusió:** el nou preflight i la propagació d'`ID_INSC` corregeixen la frontera econòmica de l'orquestrador, però el procés complet continua **NO-GO** fins a runtime, conciliació externa i política de recuperació aprovada.

## Incidència de CI del HEAD de la PR

GitHub registra tres workflows fallits per al commit inicial d'aquesta PR (`UC-004 SIF secure flow checks`, `SIF checks`, `SIF PHP MySQL tests`). Les consultes de `job_steps` han retornat llistes buides i la descàrrega de logs un 404 `BlobNotFound`: **no és possible atribuir el resultat al codi nou ni acreditar execució de PHP/MySQL**. No marcar els tests com PASS. Comprovar-ho de nou al SHA final.
