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

## Recuperació UC-023 de múltiples F1, sense segon cobrament

`recover-uc023-web-family.php` és una CLI privada, sense ruta HTTP ni scheduler. Fa només SELECT a SIF per defecte (`--list`, `--list --after=ID_INSC` o `ID_INSC`). Per executar `ID_INSC --apply` cal una autorització operativa separada, `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED=1`, parella d'entorn development/test/preproduction i writer WEB privat amb permisos mínims. Producció està bloquejada.

`--apply` reutilitza `CourseInstallmentFamilyWebProjection`; només revalida F1 i lots confirmats i substitueix el resum de pagament WEB. **No crea ni reintenta CHARGE, F1, PDF, correu o moviments de fons.** Errors => `PENDING_OR_REVIEW` i `retry_payment=false`. Regressions sense BD: `bash sif/tests/run-uc023-family-recovery-args.sh`; proves de polítiques i PDO simulat en els tres runners descrits al [dossier](../../documentacio/04-casos-us/UC-002/2026-10-18-projeccio-familia-f1-uc023.md). MySQL real i permisos d'entorn segueixen NO EXECUTATS.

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

