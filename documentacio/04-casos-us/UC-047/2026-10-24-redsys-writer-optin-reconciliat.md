# UC-047 · Redsys postcommit amb writer WEB separat i pilot OFF

**Tall:** 24/10/2026. **Base:** main `63a721d6194ffbe8e98f7fd6d978ff2c9e736e48`. **Font de contractes:** #946 i decisió conjunta `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`.

## Canvis de codi i preservació de la ruta antiga

- `LegacySyncRepository.php` reutilitza literalment el blob de #946 `845b91751e871d5e9a4d8ccba6126533a2e0ac86` després de comprovar que main corresponia a la mateixa versió base. Corregeix el marcador per estat i comprova errors SQL.
- `LegacySyncService.php` conserva sense modificacions el mètode públic antic `syncAfterSifSuccess()`, i afegeix, sense una segona font fiscal, el `refreshPaymentSummaries()` de #946 basat en `LegacySummaryRecoveryService`. Les consultes d'assignacions provenen exclusivament de `payment_allocation` i `payment_transaction.CONFIRMED`.
- `RedsysLegacySyncingProcessor.php` accepta un sisè PDO opcional `summaryWriterDb`; el nou journal està completament darrere `SIF_UC047_WEB_WRITE_ENABLED === '1'`. Fa un preflight de COMMIT SIF i connexions abans d'efectes WEB, conserva les quatre rutes existents (curs, rebut compartit, deute retirat, general), i després del legacy sync normal afegeix una projecció versionada recuperable. Sense bandera, no canvia el resultat dels fluxos actuals.
- `process-redsys-callback-queue.php` crea el writer independent amb `Uc047LegacyWebWriterConnection::open` exclusivament si la flag anterior és `1`, i el passa com a sisè argument. No hi ha secret incorporat al codi ni accés en producció.
- `run-uc047-redsys-optin-wiring-no-db.php` és una regressió estàtica escrita i **no executada** sobre la composició, el default OFF i els límits del nou writer.

## Límits vigents

**IMPLEMENTAT EN CODI (quan es fusioni aquesta PR):** connector condicional de worker amb journal i creds separades. **NO EXECUTAT:** PHP lint, suite UC047, MySQL8/locks, dos processos, Redsys, SMTP, HTTP, E2E i entorns. La migració del journal WEB/SIF segueix versionada, no aplicada; la flag ha de continuar OFF, i les credencials no s'han provisionat per aquest canvi. Cap emissió, cobrament, ALTER, FTP o desplegament.

Les altres CLI manuals i les seves variants explícites `--sync-legacy` del front #946 encara s'han de reconciliar; aquest lot centra només el worker Redsys canònic perquè pugui coexistir amb UC-002, UC-023 i UC-058 sense alterar la via productiva. No atribuir un GO o una prova al fet que el servei sigui a main.
