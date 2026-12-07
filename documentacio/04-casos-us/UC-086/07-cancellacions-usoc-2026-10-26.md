# UC-086 · Cancel·lacions USOC per fases

Continuació del 26/10/2026, DEC-UC086-IMPLEMENTACIO-2026-10-26-01.
Encàrrec «continuem» registrat al registre canònic. Implementació local,
sense activació ni desplegament.

## Fronteres implementades

`usoc/manage.php`, acció `execute_cancellation`, inicia REQUESTED amb identitat
HMAC abans dels permisos, validacions i gates. La denegació queda REJECTED.
El servei admet un context i un intent ja iniciat; els callers antics sense
context conserven el contracte anterior.

USOC té commits fiscals, checkpoints i fases econòmiques independents. El procés
complet usa `PaymentProcessPhaseAudit` amb `INDEPENDENT_COMMITS`: el seu resultat
no declara una transacció global ni equival a verificació bancària. Cada devolució
per pagador s'envolta amb el gateway, acció LINK_REFUND, scope de pagador i frontera
ATOMIC. REFUND, sortida/procedència dels fons i terminal comparteixen transacció.

Si falla el terminal d'una devolució, aquella devolució es reverteix i el circuit
existent marca revisió; la rectificativa ja confirmada es conserva. Si falla el
terminal general després de completar totes les fases, es conserven els efectes
i el checkpoint COMPLETED. El reintent recupera el mateix resultat com a REUSED,
sense tornar a emetre rectificatives o retornar diners.

`PaymentActionAttempt::startIndependentWork` impedeix reutilitzar l'intent o
executar el procés amb una altra connexió. La traça no copia sobres, dades
bancàries, decisions fiscals completes o missatges privats d'excepció.
El `lifecycle_request_id` enllaça procés i devolucions amb la cancel·lació;
cada devolució identifica també la factura autoritativa i el rol del pagador.

Els flags i rols de cancel·lació, devolució i UC-005 continuen separats i
desactivats per defecte. No es crea una aprovació fiscal nova ni es canvia cap
import, titular, tipus R o regla de recuperació.

## Proves i límits

Sis proves noves a `UsocCancellationAuditTest` comproven:

- Cancel·lació de dos pagadors, terminals per devolució i reús sense duplicació.
- Fallada del terminal REFUND: diners revertits, fiscal anterior conservat i revisió.
- Fallada del terminal general: efectes i checkpoint conservats, recuperació REUSED.
- Fallada de REQUESTED: cap fase de pagador o mutació del lifecycle.
- HTTP/HMAC: permisos i entrada invàlida auditats; signatura invàlida sense atribució.
- Prohibició d'executar dues vegades un procés amb el mateix intent.

Les proves econòmiques invoquen el servei real amb MySQL i fixtures fiscals
sintètiques aprovades pels serveis de test. Les proves HTTP són de frontera i
denegació, sense activar l'API econòmica. No constitueixen una aprovació fiscal
real, comprovació bancària ni acceptació HTTP completa de producció.

També s'executen els 30 tests existents del servei USOC. Les fixtures s'han
corregit: request UC-074 amb alfabet admès, línies atribuïdes a la inscripció 880
del cas i recompte dels sis documents del generador UC-013 separat dels documents
del generador PDF fiscal general. No es relaxa cap validador de runtime.

Resultats: **43 proves unitàries + 181 del runner MySQL/HTTP/CLI = 224 mètodes
diferents**, incloent 6 nous i 30 existents incorporats en aquest tall. El runner
inclou contractes de font; no tots els mètodes són E2E bancaris. Sintaxi de 80 PHP
correcta, 22 controls de composició correctes i paritat de manifest PAY correcta.
PHP 8.4.27, MySQL 8.4.13, 109 migracions en BD efímera `sif_test_uc086`, sense
ports publicats. Triggers de fallada temporals retirats en `finally`.

```sh
php sif/tests/run-payment-audit-tests.php
SIF_ENV=test php sif/tests/run-payment-audit-mysql.php
php sif/tests/run-uc002-uc023-composition-no-db.php
node sif/tests/run-pay-main-manifest-parity-no-db.cjs
```

[Evidència i hashes](evidencia-cancellacions-usoc-2026-10-26.json).
Scope: execució de cancel·lació USOC; consulta d'estat/inspecció, canvis de curs
USOC i altres executors directes no es declaren coberts per aquest lot.
**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT; no hosting ni desplegament.**
