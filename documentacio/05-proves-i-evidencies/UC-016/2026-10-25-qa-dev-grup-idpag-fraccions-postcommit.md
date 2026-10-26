# UC-016 · Matriu d'acceptació a WEB-DEV/PAY-DEV (25/10/2026)

**Tipus:** protocol pendent d'executar, no evidència de PASS. Aplicar únicament a DEV després de la integració selectiva autoritzada (#1099 + #1312) i del desplegament FTP efectiu. Ni PR oberta ni tests purs permeten marcar GO.

## Precondicions obligatòries

- [ ] Registrar SHAs desplegats de WEB, PAY/SIF, manifest i codi del worker; identificar les BD d'entorn i acreditar que WEB-DEV apunta a PAY-DEV, no a producció.
- [ ] Confirmar `SIF_ENV=development`, serveis compartits i flags en estat explícit, sense alterar PRE/PROD.
- [ ] Executar `php -l` i els runners PHP versionats des del checkout complet (no confiar en Actions amb jobs buits).
- [ ] Validar en el hosting les taules/restriccions i la capacitat real de transaccions i locks: `commercial_operation`, `commercial_operation_line`, `factura`, `factura_linia`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `shared_receipt_fund_ownership`, `redsys_payment_intent`, `redsys_notifications` i outbox.
- [ ] Preparar dades **sintètiques** d'un GRUP ordinari (`IDPAG` compartit, tres inscripcions, un receptor fiscal legítim), sense dades personals reals ni banc productiu.

## Regressions PHP sense MySQL que cal reexecutar

```sh
php -l sif/src/Service/GroupConfirmedReceiptFundAttributionService.php
php -l sif/src/Service/SharedReceiptLegacyProjectionService.php
php -l sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
php -l sif/tests/run-uc016-grup-postcommit-ledger-no-db.php
php -l sif/tests/run-uc016-shared-projection-caller-no-db.php
php -l sif/tests/run-uc016-group-fiscal-source-id-no-db.php
php -l sif/tests/run-uc016-group-attribution-exact-money-no-db.php
php sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
php sif/tests/run-uc016-grup-postcommit-ledger-no-db.php
php sif/tests/run-uc016-shared-projection-caller-no-db.php
php sif/tests/run-uc016-group-fiscal-source-id-no-db.php
php sif/tests/run-uc016-group-attribution-exact-money-no-db.php
```

**Condició:** zero FAIL reals en els runners exactes del checkout. Amb `php -n`, els runners amb `PDO` no són necessàriament executables perquè l'extensió pot no carregar; no registrar-ho com una fallada funcional.

## Casos d'integració a executar en DEV

| ID | Entrada / acció | Resultat exigible |
|---|---|---|
| G01 | GRUP amb 3 inscripcions de 100 € cadascuna, un sol receptor | Un `IDPAG` comercial comú; cap IDPAG artificial per alumne |
| G02 | Un cobrament conjunt signat de 300 € | Un `DS_ORDER` / `UUID_PAYMENT` / CHARGE confirmat; 100 € verificats per inscripció |
| G03 | Factura prèvia vàlida de 300 € i cobraments successius 80+120+100 € | Tres pagaments bancaris diferents, sense factures fictícies; assignació final 100+100+100 € |
| G04 | Després només del primer cobrament de 80 € | WEB reflecteix exclusivament 80 € acreditats, GRUP no complet |
| G05 | Reenviar el mateix callback signat / repetir processament | Cap segon CHARGE, F1, lot ni comunicació duplicada |
| G06 | Fallada de connexió/escriptura WEB després del COMMIT SIF | El pagament SIF es conserva; error recuperable; el reintent actualitza WEB sense duplicar cobrament |
| G07 | Dues sessions competint per la mateixa obligació de pagament | Locks i reserves impedeixen doble cobrament/assignació del mateix `DS_ORDER`; evidència de concurrència |
| G08 | Enviar `IDPAG` equivocat o un identificador de matrícula no canònic en punt d'entrada controlat | Denegació abans d'atribuir imports; cap canvi de WEB o SIF |
| G09 | Línia fiscal `SOURCE_ID` aliena o amb format invàlid en fixture tècnica | Fail-closed abans de materialitzar fons, amb rollback |
| G10 | Llegir un `DECIMAL` com a float/bool per injecció controlada a test | Denegació; no normalització silenciosa ni arrodoniment |
| G11 | Factura/inscripció/operació no coincidents, titularitat absent o lot duplicat | No projectar saldo WEB, deixar incidència revisable |
| G12 | Devolució/rectificació històrica encara no reconciliada | No projectar com a CHARGE ordinari; derivar a tractament aprovat |
| G13 | Confirmació fiscal/pagador vàlida i contacte de responsable | Notificació `GROUP_RECEIPT_CONFIRMED` coherent amb el pagament confirmat, sense exposar PDF a receptor inadequat |
| G14 | Confirmació fiscal o contacte absent/incoherent abans d'obrir Redsys | Denegació prèvia al banc, sense obrir cobrament |
| G15 | Mateix `IDPAG` amb diversos receptors fiscals | Guard UC-088 continua fail-closed; mai un CHARGE multireceptor accidental |
| G16 | Build del manifest `--require-complete` i validació de rutes WEB/PAY | Zero dependències de runtime absents, cap URL de PROD incrustada al DEV |

## Evidències mínimes de cada cas

- Data i entorn, SHA real desplegat, identificadors sintètics `IDPAG`/`DS_ORDER`/`UUID_PAYMENT`/`UUID_FACTURA` (sense PAN ni secrets).
- Resultat HTTP/callback, hash de la notificació validada, files abans/després de les taules afectades i estat del worker/cua.
- Import total i atribució per inscripció en cèntims exactes; factura emesa o prèvia; nombre de CHARGE i de correus/outbox.
- PASS / FAIL / NO EXECUTAT amb logs sanititzats i incidència referenciada. Diferenciar `implementat`, `pass local`, `validat host` i `desplegat`.

## Límits i propietaris

La PR integradora **#1099** continua essent propietària de la composició global; **#976** conté parts de GRUP/manifest, **UC-047** la projecció i retorn, **#1017** la política pre-SMTP. La PR **#1312** únicament endureix els límits d'identitat i d'import i versiona regressions. La UC-088 multireceptor queda en el seu front separat.

**Estat a 25/10/2026:** tots els casos G01–G16 i el checkout complet són **NO EXECUTAT EN DEV** en aquest tall. Sense merge, DDL, FTP, flags o desplegament.
