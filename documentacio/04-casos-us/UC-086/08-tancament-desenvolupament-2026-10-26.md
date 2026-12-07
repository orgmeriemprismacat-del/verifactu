# UC-086 · Tancament del desenvolupament

26/10/2026. DEC-UC086-IMPLEMENTACIO-2026-10-26-01, continuació expressa
«implementa fins a tenir el cas d'us acabat» registrada al registre canònic.

**IMPLEMENTAT i PROVAT LOCALMENT per al perímetre operatiu PAY revisat.**
El treball de codi identificat en aquest dossier queda completat. Hosting,
acceptació amb integracions reals i desplegament són estats separats, pendents.

## Resultat final

Cada nou intent cobert té REQUESTED durable i terminal vinculat al UUID real
d'aquell event. Els errors, denegacions, reús i resultats parcials es distingeixen.
Les mutacions atòmiques comparteixen commit amb el terminal; si falta, es
reverteixen. Els processos amb commits propis declaren INDEPENDENT_COMMITS i
conserven efectes anteriors i checkpoints recuperables. No es dedueix cap
resultat econòmic a partir de l'absència d'un terminal.

Aquesta continuació completa:

- Consultes autenticades de comprovant compartit, recuperació llegada i revisió
  GRUP V1: el gateway envolta permisos, entrada i lectura; no allibera el report
  sense terminal. Es preserven els vetos d'host, entorn, signatura i configuració.
- Estat i inspecció de recuperació de cancel·lació USOC, incloent denegacions i
  validació. Es manté el control de propietari de l'execució.
- 29 CLI amb `PaymentCliReportAudit`: inspeccions, previews, verificacions de
  diners, recuperadors, cinc comandaments manuals compostos i cua privada de
  rebuts manuals. El buffer reté el JSON fins al terminal, també si REQUESTED
  falla i el comandament captura l'excepció. Es preserven bytes i exit code en
  les execucions auditades; una fallada del ledger descarta stdout i acaba amb 1.
- Emissió conjunta de factura i cobrament via API i cinc CLI manuals. El hook
  existent abans del commit persisteix el terminal en la mateixa transacció que
  factura, número, registre fiscal, cua, PDF, cobrament i assignacions. Reús sense
  nou document ni cobrament. Les projeccions/entitlements posteriors continuen
  tenint els seus commits i la traça general del procés no els presenta atòmics.
- Fraccionament manual: vincle v1 exacte en èxit, reús, denegació, validació i
  fallada tècnica; hora UTC i motiu de rebuig estructurat sense missatge privat.
  Els events històrics continuen amb el tractament conservador anterior.

Els informes marcats `read_only`/`dry_run` continuen sense mutacions econòmiques;
ara escriuen la traça obligatòria. L'usuari SQL del canal necessita INSERT al
ledger d'auditoria; un compte només SELECT no permet alliberar aquests informes.
Cap report, argument CLI, dades bancàries o contingut fiscal complet es copia
al changeset del nou adaptador. Només scope, frontera i identificadors admesos.

## Inventari i criteri de completitud

L'[inventari versionat](inventari-runtime.json) recull 66 punts d'entrada sota
`sif/public/api` i `sif/scripts`:61 amb adaptador d'auditoria explícit,2 que el
construeixen/deleguen,1 endpoint tancat amb 503 abans del dispatch,1 comprovació
interna de sendabilitat UC-058 i el reconciliador de la mateixa auditoria.
Aquests dos últims no són comandaments econòmics nous: la comprovació de cua
no retorna dades de pagament a un actor i el reconciliador només crea
incidència/journal, mai diners ni terminals artificials.

`run-payment-audit-entrypoints-no-db.py` comprova patrons de constructors,
queries de ledger i adaptadors coneguts, hashes de les fonts revisades, entrades
noves/retirades i bypassos directes del buffer als CLI adoptats. És un control
estàtic acotat; no és un analitzador formal del graf de crides ni una garantia
sobre codi futur o eines externes al repositori canònic.

La revisió de callers corregeix dos pendents atribuïts anteriorment a la UC:
`UsocCourseChangeExecutionService` només apareix com a comprovació de disponibilitat
al preflight, i `NovicePromotionRootRefundExecutionService` no té caller operatiu.
Aquest últim tracta conseqüències promocionals després d'una devolució verificada,
no executa una devolució bancària. No s'activen aquests fluxos per tancar UC-086.
El control estàtic exigeix revisar l'adopció si apareix un consumidor als canals.

**SUPERATS PER aquest dossier 08** els pendents d'adopció dels talls 02–07 per a
les consultes, CLI i productors operatius revisats. Els talls i hashes anteriors
es conserven com a històric. No queda una tasca de codi identificada pendent
dins aquest perímetre. Els diagnòstics d'esquema/configuració, la preparació d'una
factura sense cobrament i els fluxos de negoci encara inactius no s'activen ni
es converteixen en comandaments de pagament.

## Verificació

**43 proves unitàries + 219 mètodes del runner MySQL/HTTP/CLI/contractes = 262
mètodes diferents correctes.** Inclouen 9 mètodes nous de tancament,8 del gateway
de fraccionament i 21 de l'emissor de factura, a més de la cobertura anterior.
El recompte no equival a 262 recorreguts E 2 E bancaris: inclou contractes de font
i dobles PDO.

Les proves noves comproven JSON i denegacions HTTP amb HMAC, privacitat del
changeset, bytes/exit code dels CLI, execució del CLI real d'inspecció, fallada
de REQUESTED i de terminal, rollback físic de factura/cobrament i reús, i
classificació exacta dels intents de fraccionament incloent MARK_ERROR.

Comprovacions addicionals correctes:

- 22 controls de composició UC-002/023 i 18 de l'entrada central UC-069.
- 15 controls del payload fiscal UC-023; fixture corregida amb província fiscal
  obligatòria, sense relaxar el validador.
- 20 casos del CLI UC-052 amb dades/dobles aïllats: arguments, ordenació de
  l'adaptador i redacció. La barrera durable real es prova amb MySQL al runner.
- Manifest de notificació manual, 30 dependències del contracte de release UC-003,
  paritat del manifest PAY i inventari de 66 entrades.
- Sintaxi de tots els PHP modificats/nous i `git diff --check`.

```sh
php sif/tests/run-payment-audit-tests.php
SIF_ENV=test php sif/tests/run-payment-audit-mysql.php
python3 sif/tests/run-payment-audit-entrypoints-no-db.py
php sif/tests/run-uc002-uc023-composition-no-db.php
php sif/tests/run-uc069-central-entry-no-db.php
php sif/tests/run-uc023-first-manual-fiscal-payload-no-db.php
php sif/tests/run-uc052-inspect-cli-no-db.php
php sif/tests/run-uc002-manual-notice-manifest-no-db.php
php sif/tests/run-uc003-release-manifest-contract.php
node sif/tests/run-pay-main-manifest-parity-no-db.cjs
```

PHP 8.4.27 i MySQL 8.4.13; 109 migracions existents en BD efímera local
`sif_test_uc086`, xarxa Docker interna sense ports publicats. Triggers de fallada
sintètics retirats en `finally`. [Evidència i hashes finals](evidencia-tancament-2026-10-26.json).

## Estat de lliurament

DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT: sí, per l'abast indicat.
VERIFICAT AL HOSTING / DESPLEGAT: no. Arbre local, sense commit/fusió o paquet
construït en aquesta tasca. No s'han executat Redsys real, AEAT, SMTP ni operacions
amb dades reals; els gates/rols continuen com estaven. Les propostes fiscals i
comercials pendents de la fitxa històrica no es converteixen en aprovacions.
