# UC-086 · Validacions HTTP abans del negoci

26/10/2026. Continuació de **DEC-UC086-IMPLEMENTACIO-2026-10-26-01**,
amb l'encàrrec «continua» documentat al
[registre canònic](../../../00-control/01-governanca/registre-decisions.md).
S'apliquen les regles de procedència DEC-FRAC-2026-10-11-05.

## Buit reproduït

La prova nova d'una petició amb HMAC vàlid i rol insuficient a
`payments/register.php` trobava **un sol REJECTED**, sense REQUESTED.
Altres camins de validació retornaven l'error abans del gateway i no produïen
cap parella: JSON invàlid, veto REFUND, pilot no habilitat, permisos de rebut
bancari i permisos/forma de la compensació. A TPV faltava cobrir la configuració
de rols absent i les metadades d'auditoria invàlides.

## Contracte implementat

| Entrada | Validació inclosa en la frontera auditada |
| --- | --- |
| `payments/register.php` | JSON, rol, rutes econòmiques dedicades, identitat del rebut, metadades, pilot i atribució de fons. |
| `payments/bank-receipt.php` | JSON, operació, rol i registre/reús de rebut extern. |
| `credits/apply.php` | Configuració de rols, permís, JSON, acció, selectors, metadades i compensació. |
| `payments/reconcile.php` | També configuració de rols absent i metadades invàlides, a més de les comprovacions ja auditades. |

L'HMAC continua precedint l'auditoria atribuïda de pagament. Es descodifica el
JSON i es prepara el context abans d'iniciar REQUESTED; la validació que pot
rebutjar el negoci s'executa dins `PaymentActionGateway::run()`. No hi ha una
segona transacció de negoci ni REQUESTED duplicats. El terminal d'èxit comparteix
commit amb cobrament, atribució, compensació o conciliació, segons l'entrada.

Si les metadades opcionals no caben al contracte del ledger o tenen tipus
invàlid, es prepara un context de rebuig amb els identificadors HMAC fiables.
L'excepció es conserva i es rellança dins la frontera auditada. No es trunquen ni
s'accepten les metadades malformades, i no es copia el cos de petició al changeset.
La identitat del rebut bancari conserva el seu contracte anterior d'auditoria.

Els nous rebutjos del registre genèric són **CREATE / REQUESTED → REJECTED**,
vinculats al UUID real de REQUESTED. Substitueixen, per als intents nous, els
singletons ACCESS_DENIED/VALIDATION_REJECTED. Els events històrics no es modifiquen
ni s'hi fabriquen peticions retroactives. El reason code de registre és
`UC002_PAYMENT_REGISTRATION`; el context de metadades invàlides usa
`UC002_INVALID_AUDIT_METADATA`. No es copia el missatge privat de l'excepció.

Es conserven els codis/respostes comercials dels casos provats, l'actor HMAC,
rol efectiu atorgat, correlació vàlida, claus d'idempotència i regles econòmiques.
En una indisponibilitat del ledger, la petició queda bloquejada abans del negoci,
també si el payload hauria estat rebutjat. Un HMAC invàlid continua donant 401
sense atribuir cap event de pagament a aquell actor no autenticat.

## Pilot i dependències

La fence estàtica UC-002 s'ha alineat amb la nova frontera: el veto d'una
`derive_enrollment_order` no habilitada continua precedint qualsevol
`registerPaymentInTransaction`, ara després d'iniciar l'auditoria. La condició,
política d'opt-in, entorns admesos i veto productiu es preserven. La prova HTTP
confirma 409 i absència de diners per aquest cas amb el pilot OFF.

No es relaxen REFUND genèric, Redsys, compensació o reclamació per la ruta
ordinària, identitat de rebut, banc, ni atribució explícita d'inscripció.
La fixture positiva de registre aporta el pla de fons original necessari;
no es retira el guard per fer-la passar.

El router de reclamacions conserva el seu 503 de predispatch i queda fora
d'aquesta modificació. Cap activació de primera F1, projecció WEB, claim, correu,
rol o flag del hosting. Les dependències ja consten al manifest PAY: no s'afegeix
cap classe de runtime ni migració.

## Proves locals

`PaymentRegistrationHttpAuditTest` afegeix **10 mètodes** amb HTTP/HMAC i MySQL
reals locals. `PaymentApiHttpServer` inicia només un servidor loopback amb
credencials sintètiques i el retira en `finally`.

Es proven permisos i JSON a les quatre entrades; metadades invàlides; vetos de
ruta/pilot; èxit, reús i conflicte del registre; reús del rebut bancari; absència
de configuració; HMAC invàlid i indisponibilitat de REQUESTED. Els triggers
temporals de la BD de prova refusen terminals seleccionats i comproven:

- Rollback de CHARGE, assignacions i lot de fons, amb factura encara pendent.
- Rollback també del claim extern del rebut bancari.
- Rollback de COMPENSATION, balanç del crèdit i moviments de fons; el reintent
  correcte consumeix el saldo una sola vegada i el següent retorna REUSED.

Els triggers de fallada s'eliminen en `finally`. Al final no en queda cap.
Només s'han usat dades sintètiques de `sif_test_uc086`, amb els guards i lock
del runner, 109 migracions, PHP 8.4.27 i MySQL 8.4.13. Xarxa Docker interna,
sense ports publicats ni connexió a serveis bancaris o legacy.

| Comprovació | Resultat |
| --- | --- |
| Unitats d'auditoria/transaccions | 43 PASS, 0 FAIL |
| Runner MySQL/HTTP/CLI i contractes de productors | 112 PASS, 0 FAIL |
| Composició UC-002/023 | 22 controls correctes |
| Fence estàtica del nucli compartit UC-002 | 17/17 correctes |
| Sintaxi PHP modificat/nou | 69 fitxers correctes |
| Paritat del manifest PAY i `git diff --check` | PASS |

Les dues primeres suites sumen **155 mètodes diferents**: les 138 del tall
anterior, 10 de noves i 7 contractes estàtics existents d'API/rebut bancari.
No es presenten els contractes estàtics com proves bancàries E2E. Els controls
de font continuen sense autoritzar activació de runtime.

```sh
php sif/tests/run-payment-audit-tests.php
SIF_ENV=test php sif/tests/run-payment-audit-mysql.php
php sif/tests/run-uc002-uc023-composition-no-db.php
php sif/tests/run-uc002-shared-core-release-fence-no-db.php
node sif/tests/run-pay-main-manifest-parity-no-db.cjs
```

[Resultats, baseline, hashes de fonts i logs](evidencia-validacions-http-2026-10-26.json).
Els talls anteriors es conserven. **DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT**
per a les entrades descrites; sense merge, hosting, SMTP, Redsys real, AEAT,
construcció de paquet o desplegament. Els altres consumidors directes de domini
i les operacions compostes no es declaren coberts per aquesta evidència.
