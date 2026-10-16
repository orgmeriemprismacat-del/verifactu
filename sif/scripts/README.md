# Scripts operatius del SIF

Aquesta carpeta conté utilitats executables per preparar, validar i operar fluxos del SIF.

Per a la separació WWW/PAY:

- `preflight-pay-domain.php`: comprova fitxers i variables, sense escriure a BD
  ni contactar el hosting; rebutja un checkout parcial. No certifica un E2E.
- `build-pay-dev-overlay.cjs`: amb Node.js, genera un paquet opcional a
  `.codex-temp/` a partir de les fonts `web/` i `sif/`. No puja ni activa res.
  Es prova amb `web/tests/pay_domain_release_test.cjs`. FileZilla és un possible
  client de transferència, no una dependència del codi.

## Famílies

- `preflight-*.php`: comproven prerequisits i bloquejos abans d'activar un flux.
- `preview-*.php`: calculen o mostren una operació sense executar-ne els efectes finals.
- `process-*.php`: executen operacions de negoci controlades.
- `run-*.php`: workers o processos continus/puntuals.
- `reconcile-*.php`: reconciliació entre estats o sistemes.
- `verify-*.php` / `test-*.php`: verificació dirigida i evidència.
- `run-migrations.php`: aplica migracions només per CLI amb `SIF_ENV=development`, `local`, `test` o `preproduction`; `production` queda bloquejat.
- `go-no-go-preproduction.php`: agregador tècnic de preproducció.
- `local-test.ps1`: helper de l'entorn local.

## Regla d'ús

Els scripts no són dreceres per saltar-se els serveis del SIF. Han d'usar les mateixes regles de domini, validacions, transaccions i auditoria que l'API.

## Preflight i GO/NO-GO

Un `GO` tècnic significa que les comprovacions codificades han passat. No equival a:

- autorització de producció;
- homologació AEAT;
- prova de restauració;
- verificació de secrets/configuració reals;
- validació manual de totes les pantalles.

Cada script nou hauria d'indicar entorns admesos, efectes, dependències, sortides i proves associades.

## Worker AEAT: TEST / PROD

`run-aeat-worker.php` exigeix seleccionar exactament un objectiu:

- `--send-test`: amb `SIF_AEAT_MODE=test` i `SIF_ENV=development`, `test` o `preproduction`.
- `--send-production`: només amb `SIF_ENV=production`, `SIF_AEAT_MODE=production` i porta de release oberta.

No existeix fallback automàtic de TEST a PROD ni selecció per hostname. L'endpoint configurat ha de coincidir exactament amb el canònic del mode.

Abans de producció, executar sempre `preflight-aeat-worker.php`. La seva sortida inclou el mode AEAT actiu i `production_release_gate_ready`, però no exposa el path del fitxer privat, contrasenyes ni contingut del certificat.

La porta productiva és deliberadament doble: el script worker valida l'autorització i `SoapTransport` la revalida. Un preflight verd, per si sol, no obre producció.


## UC-058 · inspecció de notificació CURS (candidata)

`process-course-notification-outbox.php [UUID] [--dry-run]`:

- Sense --dry-run, conserva el consumidor CLI existent, subjecte als guards d'entorn/DEV i al claim. No invocar-lo com una consulta.
- Amb --dry-run, només llegeix SIF/WEB i valida versió v1, destinatari/hash i renderitzadors; retorna DRY_RUN_READY sense PHPMailer, credencials SMTP, claim, complete, intents ni enviament.
- Local/TEST no permeten enviament; sí inspecció explícita. Sense UUID es mira el següent PENDING del selector; amb UUID es mira aquella notificació.
- Els estats SENT/SENDING/FAILED/CANCELLED es consulten abans de requerir WEB/SMTP. Una versió no suportada en PENDING falla abans de WEB i sense crear intent.
- DRY_RUN_READY té abast TEMPLATE_AND_RECIPIENT_ONLY: no comprova PDF, acceptació SMTP, venciment sota lock ni autoritza l'enviament. No exposa l'email ni el payload.

Canvis en candidata #969, no desplegats. [Dossier i proves ajornades](../../documentacio/04-casos-us/UC-058/2026-10-16-implementacio-versio-dry-run.md). Regressió CLI aïllada prevista: `php sif/tests/run-uc058-worker-preflight-pure.php` (NO EXECUTADA).

**Continuació aprovada UC-058 (16/10):** sense UUID explícit es selecciona un lot fixat de fins a 20 PENDING vençuts. Un error preclaim informa PRECLAIM_FAILED i continua, sense alterar la fila; qualsevol fallada des de l'inici del claim atura el lot. La sortida automàtica és BATCH_COMPLETED/BATCH_STOPPED amb selected/processed/failed/results i codi no-zero si hi ha fallades. Amb UUID explícit es conserva el resultat individual. El correu identifica la fotografia històrica del cobrament. [Decisions i límits](../../documentacio/04-casos-us/UC-058/2026-10-16-decisions-lot-rebut-historic.md). L'afirmació anterior «sense UUID es mira el següent» queda **SUPERADA PER aquest lot limitat**.
