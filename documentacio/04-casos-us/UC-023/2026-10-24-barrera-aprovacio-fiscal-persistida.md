# UC-002/023/047/058 · Aprovació fiscal immutable obligatòria abans de la primera F1 manual

**Data:** 24/10/2026. **Decisió de context:** DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01. **Tancament d'aquest tall:** barrera de consumidor de l'emissor, no pas alta d'un nou emissor fiscal.

## Defecte existent i correcció executable

L'entrada `ManualFirstFractionApprovedSettlement::executeHumanReviewed()` i `ManualFirstFractionFiscalPayloadAssembler` comprovaven un snapshot marcat amb `origin=SIF_FROZEN_APPROVED`, però aquesta etiqueta i uns camps fiscalment plausibles **no acrediten per si sols una confirmació persistent feta per Secretaria**. Cal separar la declaració de la seva custòdia SIF i del rastre d'auditoria.

Ara `ManualFirstFractionTrustedReceiptGate::prepareApprovedFiscalFromFrozenScope()` invoca **dins la mateixa transacció PDO de primera F1**, abans de materialitzar el payload, `Uc023FrozenFiscalApprovalRepository::assertApprovedLocked()`. Aquesta funció exigeix:
- Operació UUID, matrícula i IDPAG exactes, import decimal de rebut, receptor complet amb província confirmada si país ES, producte i fiscalitat E1/article 20.Uno.9, i actor identificat;
- Exactament una fila `uc023_fiscal_approval` **bloquejada amb `FOR UPDATE`** per operació, estat `APPROVED`, hash SHA-256 sobre snapshot canònic, contingut JSON íntegre, identitat/actor/rol/sol·licitud i import concordants;
- Exactament un esdeveniment `sif_audit_event` **bloquejat** amb tipus `UC023_FISCAL_APPROVAL`, acció `CONFIRM_UC023_FISCAL_RECEIVER`, estat `SUCCEEDED`, mateix hash, actor, rol i request ID.

Totes les absències, revocacions, lectures corruptes, dos registres, imports diferents, productor no identificat o evidència fiscal sense auditoria generen conflicte abans de la F1/CHARGE. **Un checkbox, un objecte `SIF_FROZEN_APPROVED` construït ad hoc o l'avís de revisió humana de banc no són suficients.**

## Migració versionada, NO aplicada

`sif/database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql` prepara una taula immutable per operació amb referències, DECIMAL exacte, JSON/hash, actor/rol, request id, índex per matrícula i aprovació, i restriccions. No s'ha aplicat DDL, configurat cap rol de BD, habilitat una ruta, ni creat dades reals.

**Encara falta el productor de l'aprovació:** construir una confirmació de receptor després d'una vista prèvia signada, lectura autoritzada de l'entitat original/guardada o dades alternatives, país/província/NIF i producte SIF, actor de Secretaria; el SIF ha de custodiar atomitzadament la fila i l'auditoria. Aquesta barrera **falla tancada** fins que existeixin aquest productor, el migrador i una aprovació real. No s'inventa una font fiscal ni s'introdueix un `INSERT` en el consumidor.

## Proves i abast de l'acceptació

`sif/tests/run-uc023-durable-fiscal-approval-no-db.php` porta PDO/statement fakes per assajar cas coherent i errors: sense aprovació/auditoria, revocació, doble registre, hash divergent, import fals, rol diferent, snapshot alterat, zero, transacció absent. **Tests escrits però no executats**: cal incorporar-los a la validació conjunta ajornada #1239, incloent `php -l`, MySQL8 real, dues sessions, replays, locks i sessió/HTTP/HMAC/ACL/CSRF.

No modificar `503/410` dels punts d'entrada, flags OFF, FTP, correu, AEAT, PDF o cobrament real. Aquesta PR reforça seguretat real del **codi de l'emissor**, no acredita encara **implementació completa** del recorregut conjunt.
