# UC-025/025a — composició amb UC-086: transacció única (18/10/2026)

**Estat: IMPLEMENTAT EN BRANCA #916 / REVISIÓ ESTÀTICA / NO-GO d'integració i entorn.** Aquest tall no autoritza merge, FTP, desplegament, migració, flags, cobrament ni reparació.

## Referències i propietat

- `main` verificat: `f6bb6fc926494f4ce4bb77bff9c37a749f186116`. #916 abans d'aquest canvi: `8b341d91e3eb3b1bb0d31348bc45c1e7db89ace4` (DRAFT, 15 commits ahead / 1227 behind). #927: `1753c435c067dd1785e5679d4e4717f8e1a0bbf1`, DRAFT.
- Documents de #927: `08-gate-transaccio-unica-2026-10-17.md` i `06-commit-incert-i-recuperacio-2026-10-17.md`. La seva `TransactionRunner.php` té blob `9ef5cfe3a78a7d519f0a3a0a6302ee0a4b29a426`; `PaymentActionGateway.php` té blob `5fdd91fbda190edc72625a2fcb220ff564b62c02`.
- Decisions ja vigents: DEC-GOV, DEC-FRAC, reserva persistent IDPAG WEB i prohibició de considerar un diagnòstic TPV com a prova de liquidació. `original/` i `codi-drive/` es mantenen immutables.

## Defecte de composició C-025-UC086-TX-01

El servei `TpvReconciliationService::reconcile()` de #916 obria **una segona transacció automàtica** quan detectava 1062 de `IDEMPOTENCY_KEY`, 1213 o 1205. El nou `runService()` de #927 entrega un runner `withSingleUse()` que prohibeix expressament qualsevol segona execució en la mateixa petició auditada, encara que la primera s'hagi desfet. El segon intent fallava abans de BEGIN amb `LogicException` i es perdia la resposta tipificada de conflicte transitori.

**Correcció local de #916:** una sola crida a `reconcileAttempt()` per petició. Un 1062 de la clau pròpia, 1213 o 1205 **precommit** passa a `SifException::unavailable(503)`, sense segon BEGIN. Un 1062 d'una altra clau i els errors de connexió no tipificats no es tracten com una idempotència correcta. Després de corregir/revisar la causa, l'operador pot fer **una petició signada nova** conservant exactament el fitxer, el `review_id` i la clau; no es reescriu ni es reinterpreta el run històric.

Un COMMIT físicament incert a #927 propaga `CommitOutcomeUnknownException`; el gateway no registra un `FAILED` fictici. És necessari llegir l'estat durable abans de qualsevol decisió operativa. La recuperació de revisions TPV continua sent diagnòstica, mai un cobrament ni una liquidació automàtica.

## Canvis i proves

- `sif/src/Service/TpvReconciliationService.php`: elimina reintent intern incompatible amb lease UC-086, preserva validació, comparació de files/cèntims i protections postcommit.
- `sif/tests/Contract/Uc025DiagnosticWorkflowTest.php`: errors transitoris 503 amb 1 BEGIN i 1 rollback, i nova invocació amb mateixa clau.
- `sif/tests/Contract/Uc025AuditCompositionTest.php`: dues peticions auditades separades, `REQUESTED/FAILED` i `REQUESTED/SUCCEEDED` amb causes diferents; COMMIT incert no certifica un `FAILED`.
- `sif/tests/run-uc025-single-use-no-db.php`: cinc casos amb PDO/writer sintètics, sense SQLite/MySQL; requereix una còpia **verificada** del source #927 indicada per `UC025_TEST_UC086_SOURCE_ROOT`. El shim opcional `mb_strlen` és ASCII-only i només de tests.
- Els runners workflow/HTTP afegeixen `Exception/CommitOutcomeUnknownException.php` a les classes exactes externes carregades de #927. `04-configuracio-i-acceptacio` queda **SUPERADA PARCIALMENT** només quant a la llista anterior de quatre dependències; la resta de gates roman vigent.

Comandes previstes en un checkout complet i amb #927 fixat:

```sh
UC025_TEST_UC086_SOURCE_ROOT=/ruta/copia/verificada/uc086 php sif/tests/run-uc025-single-use-no-db.php
UC025_TEST_UC086_SOURCE_ROOT=/ruta/copia/verificada/uc086 php sif/tests/run-uc025-workflow-no-mysql.php
UC025_TEST_UC086_SOURCE_ROOT=/ruta/copia/verificada/uc086 python sif/tests/uc025-http-sqlite-test.py
```

**Evidència d'aquesta intervenció:** revisió estàtica de les classes exactes de les dues branques i `php -l` PASS del runner no-DB redactat localment (PHP 8.4.24). La suite completa contra els PHP de GitHub, SQLite/MySQL, HTTP, navegador, concorrència, CI i entorns **NO EXECUTADA** en aquest tall; no presentar els PASS històrics de #916 com si fossin reexecutats amb l'últim HEAD de #927. Vegeu el manifest d'evidència d'aquesta continuació.

## Pendents de qualificació

1. Obtenir checkout verificat de #916 i #927, executar regressions exactes i prova de composició amb el connector actual; reconciliar la divergència respecte de `main` preservant PR alienes.
2. Revisar SIF_WEB/legacy DB real: només inscripcions WEB del mateix entorn i compte SELECT-only; contrastar esquema `reconciliation_run/item`, permissions de `payment_action_event` i HMAC/anti-replay.
3. MySQL 8 amb dos clients simultanis, 1062/1213/1205, recuperació amb clau original, commit incert i consulta segura; sessió/ACL i origen al canal.
4. Validar capçalera i moneda de CSV Redsys real anonimitzat, custòdia privada, navegació/cursor, pagaments compartits i prova bancària independent. Sense provar banc real ni validar taxes/comissions, `MATCHED` mai és prova de liquidació.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA; PROVAT aquí: lint focalitzat; verificació integrada i entorn: NO. UC-025/025a continua PARCIAL i NO-GO.**
