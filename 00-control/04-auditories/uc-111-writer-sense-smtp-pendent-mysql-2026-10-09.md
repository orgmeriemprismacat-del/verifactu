# UC-111 / A111-03 — Seguiment candidat writer sense SMTP · 09/10/2026

Branca: `feat/uc-111-legacy-decision-writer-inert-2026-10-09`. Base inicial: `main@c87108f8420071bd2427594c2cd5c130f2c3378e`.

### Coordinació amb altres xats / Codex

- **MAIN:** PR #300 helper de sessió, PR #309 scanner NO-GO de SMTP i PR #335 lector sobre BD WEB ja integrades. No tocar aquests components.
- **DRAFT #290:** handler antic encara invoca `sendMsgValidatCurosProfessorNovell()` i envia correus prematurs. NO FUSIONAR.
- **DRAFT #327:** SIF encolament de notificacions només després de projecció, sense E2E MySQL. NO FUSIONAR.
- **ISSUE #311:** P0 continua obert; cap tall a producció fins retirar SMTP legacy i implementar coordinador/journal durable.

### Codi i proves noves

- `intranet/LegacyNoviceDecisionWriter.php`: writer WEB transaccional i sense enviaments, amb `SELECT ... FOR UPDATE`, només una fila JASOM, `UPDATE ... WHERE VALIDAT=0`, conflicte 409, replays de mateixa decisió `REUSED`.
- `intranet/tests/uc111-legacy-decision-writer-structural-test.php`: guàrdia de contracte, 21 assercions estàtiques; prova de fitxer completa pendent de checkout.
- `documentacio/04-casos-us/UC-111/08-writer-validacio-sense-smtp-2026-10-09.md`: fonts, UML, matriu de 4 estats, limitacions i pla de QA.

### Evidència acreditada i manca de proves

- PHP 8.4.24 `php -l` sobre blob Git exacte `b2228533264d90439ee3cd4d79cda455644e312a`: PASS.
- PHP -n amb `mysqli` simulat: **18 comprovacions PASS**, incloent 0→1/2, replay, oposat/409, duplicats/manca, invalid state, CAS, rollback, IDs invàlids.
- **NO són MySQL 8 reals:** falta dues connexions + anàlisi d'interacció amb l'UPDATE existent, preproducció, CI executable, integració amb el SIF i SMTP; un mock no prova locking cross-process.

### Abans de qualsevol merge funcional

1. Fer preflight MySQL 8 amb BD WEB test i dades JASOM sintètiques, lock de dues sessions i error injection.
2. Garantir que l'aplicació proporciona una connexió ConnexioWeb DEDICADA, sense transacció prèvia i amb permisos mínims.
3. Coordinar un journal durable actor+idInsc+decision+requestId amb SIF, retries postcommit i outbox; cap email mentre projecció pendent.
4. Comparar la branca amb main i altres PR abans de la integració; fins llavors DRAFT i sense deploy.