# UC-002 — Frontera explícita d'accions del controlador (20/10/2026)

**Baseline comprovat:** main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, branca propietària #903 (`2a98c995d5735b2c6c26bdba57957f7bbefdb55f` abans d'aquest canvi). **IMPLEMENTAT EN BRANCA / NO-GO**, no integrat a main ni desplegat.

## Defecte reproduïble per lectura del controlador real

`intranet/ajax/alumnes/efectuarPagament.php` llegia `action` del JSON i executava `ISSUE_AND_PAY` quan concordava; **tota la resta** continuava cap al flux genèric, fins i tot `REFUND`, `CLAIM_PAYMENT`, `CANCEL`, acció buida o tipus no textual. Aquests valors explícits no poden degradar-se a `REGISTER_PAYMENT` i crear un CHARGE. La validació posterior de `operation` a `SifPaymentWorkspace` protegeix un camp diferent i **no** corregeix aquest defecte del selector d'acció.

## Contracte i canvi executiu

Nova classe pura `intranet/Uc002PaymentActionPolicy.php`, consumida pel controlador **després** dels guards obligatoris de sessió, Same Origin, CSRF i JSON, però **abans** de construir el client SIF:

- Camp absent → `REGISTER_PAYMENT` per compatibilitat explícita amb el controlador existent.
- `REGISTER_PAYMENT` i `ISSUE_AND_PAY` textuals, insensibles a majúscules/espais → el seu camí canònic anterior; els guards de factura, idempotència, saldo i rol continuen obligatoris.
- Qualsevol altre valor explícit, inclosos `null`, array, booleà o nombre → `InvalidArgumentException` 422 abans de fer cap petició SIF.
- No es crea una nova acció fiscal; el gestor `ISSUE_AND_PAY` continua exigint esborrany servidor i guard UC-023 de primera F1. No es modifica el `movement_type`, la signatura HMAC, la persistència o el resultat d'un cobrament confirmat.

**Rutes i estats intactes:** la pàgina i el POST romanen HTTP 503 incondicional (no s'executa el nou cos en hosting); dos GET mutadors antics, HTTP 410. Les dependències #929 (fraccions), #1167/#1130 (modal), #969 (notificacions) i #946 (lectures WEB) no se substitueixen.

## Procedència i comprovacions

Fitxers del lot: adaptats `intranet/ajax/alumnes/efectuarPagament.php`, `intranet/tests/run-uc002-tombstones.sh`, aquest índex; nous `intranet/Uc002PaymentActionPolicy.php`, `intranet/tests/uc002-action-policy-test.php`, aquest dossier. `original/` i `codi-drive/` intactes.

**PASS local PHP 8.4.24** sobre font pura i fixture de controlador aïllada: 25 casos del runner (7 admesos, 17 rebutjats i 1 prova estàtica de cablejat amb fixture); 2 lints PHP. La comprovació posterior de blob de GitHub i d'ordre de codi real és **revisió estàtica**, no execució E2E de l'endpoint darrere 503. La suite sobre checkout complet, MySQL8, navegació, CI acreditada i PRE/PROD continuen **NO EXECUTAT**.

```bash
php -l intranet/Uc002PaymentActionPolicy.php
php -l intranet/ajax/alumnes/efectuarPagament.php
php intranet/tests/uc002-action-policy-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

**SUPERADA PARCIALMENT:** la possibilitat de seleccionar silenciosament el flux genèric mitjançant una acció desconeguda. **No superat** el bloqueig 503, l'acceptació funcional conjunta ni el NO-GO global. Cap merge, FTP, DDL/migració, flag, correu, CHARGE, factura o desplegament.
