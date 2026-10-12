# UC-015/016 — Evitar projeccions WEB obsoletes en PACK/GRUP legacy

Data: 2026-10-12. Incidència #791. Implementació en branca separada, **sense activar flags, executar migracions ni desplegar**.

## Troballes confirmades a main

- `LegacySyncRepository::syncPackFullPayment` assignava `inscripcions.PAGAMENT=A_PAGAR` sense comprovar els moviments fiscals SIF. Un replay antic podia tornar a deixar una matrícula com completament pagada.
- `LegacySyncService::syncGroupPaymentProjection` rebia `paid_total` calculat al worker **abans** d'adquirir els locks WEB; aquest import no garanteix actualitat.
- En ambdós casos WEB és una projecció, no l'autoritat econòmica, i l'atribució original de fons no es pot deduir del saldo ni del navegador.

## Canvis preparats

### PACK legacy d'una factura F1 original i íntegrament pagada

1. `RedsysLegacySyncingProcessor` transmet la connexió SIF, `UUID_FACTURA` i `UUID_PAYMENT` del resultat del cobrament a `LegacySyncService`.
2. S'exigeixen SIF fora de transacció antiga i transacció WEB **pròpia**. Es bloquegen totes les inscripcions `TIPUS_INSC='P'` per `ID` ascendent abans de consultar SIF.
3. `LegacyPackLedgerProjectionGuard` comprova factura original `A/F1/ISSUED` no rectificada, línies fiscals amb `ID_INSC` únic, SUM de línies igual al total, `payment_allocation` de tots els `CHARGE CONFIRMED` de la factura i `enrollment_fund_movement` amb `EXTERNAL_ALLOCATION` d'origen.
4. Rebutja lots absents, imports parcials, pagaments no confirmats, altre destí/IDPAG, altres factures, reemborsaments i moviments transformadors sense projector explícit, inclosos moviments confirmats de l'IDPAG **sense assignació de factura**.
5. Exigeix correspondència dels imports fiscals per matrícula amb `A_PAGAR` de WEB; el nou repositori només actualitza mitjançant `syncVerifiedPackTarget`, mai mitjançant `PAGAMENT=A_PAGAR` incondicional. L'antic mètode directe falla tancat.
6. Tots els registres WEB es canvien en una transacció; una fallada reverteix les actualitzacions. No s'altera la factura SIF, els `CHARGE` o els lots originals.

**Limitació explícita:** només s'accepta la família legacy simple d'una F1 íntegrament coberta amb lots originals verificables; fraccionaments, més d'una factura, crèdit/compensacions, baixes, devolucions i rectificatives complexos s'han de tractar als circuits actuals amb traçabilitat completa, no amb aquesta projecció.

### GRUP legacy

1. Es bloquegen totes les inscripcions WEB en ordre ascendent abans de llegir l'import.
2. `paid_total` rebut com a dada prèvia s'ignora per calcular el nou valor; s'obté el net fiscal **després dels locks** via `ConfirmedInvoicePaymentBalanceReader`.
3. S'exigeix factura `ISSUED`, suma dels contractes WEB igual al total de la factura, sense moviments SIF confirmats sense assignació a aquesta factura.
4. Es distribueix el nou net per ordre numèric d'ID_INSC. Si WEB ja té un valor superior al net atribuïble, es rebutja i es deixa al circuit especial de devolució/reconciliació: `MAX(PAGAMENT)` amagaria el refund, i reduir imports sense traçabilitat tampoc és segur.
5. Una errada fa rollback de la transacció WEB; no es canvia el pagador ni el destinatari fiscal.

### Marcadors i resum

En el worker `RedsysLegacySyncingProcessor`, `syncAfterSifSuccess` es desplaça després del projector del mode PACK/GRUP: no escriu marcadors de sincronització si abans ha fallat la projecció econòmica. El replay s'ha de mantenir retryable i idempotent al worker SIF.

## Proves de codi preparades

`php sif/tests/run-legacy-pack-projection-pure.php`

- PACK: dos lots correctes, segon lot absent, refund sense assignació, refund assignat, destí fiscal equivocat, transacció SIF antiga i F1 rectificada.
- GRUP: lectura neta després de bloquejar ambdues matrícules, reintent antic després de devolució que ha de fallar sense recuperar saldo, moviment confirmat fora de l'abast de factura.
- Aquestes proves utilitzen dobles PDO; **no són una prova amb dues sessions MySQL reals**.

**Execució acreditada a l'host de l'assistent:** no s'ha executat la suite de la nova branca ni `php -l` remot encara. No declarar tests PASS sense logs.

## Validació MySQL 8 obligatòria per sortir de DRAFT

Usar dues bases aïllades descartables amb esquema validat i amb permisos limitats; no fer proves de concurrència destructives a `sif_dev` / `web_dev` reals ni en producció. Documentar en logs els dos `CONNECTION_ID()` i `@@transaction_isolation`.

| Cas | Resultat esperat |
| --- | --- |
| PACK 60+40, CHARGE 100, lots 60+40 | WEB projecta 60+40; replay idempotent |
| PACK 100 confirmat però només lot 60 | Conflicte abans de qualsevol UPDATE WEB |
| PACK pagat i després REFUND confirmat | Replay antic no restaura pagament complet; necessita projector de devolució |
| PACK factura rectificada o lot d'altra matrícula | Conflicte, sense canvis parcials |
| GRUP rebuts successius 40+60 amb locks | Valor final WEB 100, independentment de l'ordre de workers |
| GRUP refund posterior amb `paid_total` antic | Saldo antic no reescrit; REVIEW fins a conciliació autoritzada |
| Worker A lent vs worker B, dues connexions WEB | Lectura fiscal només després de tots els locks; sense sobreescriptura stale |
| Error després de la primera matrícula | ROLLBACK de totes les files, sense nou CHARGE o F1 |
| Deadlock/lock wait timeout | Retry operatiu, sense duplicar cobrament ni marcador de resultat |
| Canvi, baixa, crèdit, compensació | Fail-closed fins al projector de lifecycle corresponent |

## Seguiment i NO-GO

- Aquest canvi tracta **solament PACK/GRUP legacy** i està separat de la correcció CURS #789.
- `SharedReceiptLegacyProjectionService` dels circuits atòmics es manté intacte; també necessita validació concurrent MySQL i E2E pròpia.
- Cal revisar les vies legacy amb `legacy_sync` sense mode: no atribuir-los automàticament cobertura del nou guard.
- Falta executar lint, runner, dos workers MySQL 8, callback signat Redsys TEST, FTP i PRE. **PRE/PROD NO-GO** fins que existeixi evidència; no activar flags ni migracions per aquesta PR.
