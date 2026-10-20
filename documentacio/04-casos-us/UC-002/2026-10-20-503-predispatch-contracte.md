# UC-002 — 503 de barrera predispatch versus resultat ambigu (20/10/2026)

**Àmbit:** només la branca propietària [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). Main verificat: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Prohibit confondre rebut no confirmat amb rollback. No es canvien DEC-IDEMP, DEC-FRAC, fiscalitat o permisos.

## Defecte i contracte

El JS `sifUc002RequiresReconciliation()` considerava que **qualsevol** HTTP 503 amb JSON `status: UNAVAILABLE` era una barrera anterior al POST i, per tant, permetia alliberar el `command_id`. Un servei que hagi fet dispatch/COMMIT i després retorni 503 amb el mateix estat genèric **no és evidència** que no s'hagi creat el CHARGE.

El bloqueig de `intranet/ajax/alumnes/efectuarPagament.php` continua al començament del fitxer i **sempre retorna HTTP 503 abans de sessió, HMAC o escriptures**. Se n'endureix exclusivament el cos JSON:
- `status: UNAVAILABLE`, `boundary: UC002_PRE_DISPATCH_503`
- `mutation_performed: false` (booleà real)
- `recovery_required: false` (booleà real)

El frontend reconeix com a predispatch només la combinació completa d'aquests valors tipificats i de l'HTTP 503. Una resposta genèrica `UNAVAILABLE`, amb camps absents, falsos textuals o `recovery_required=true` **obliga a conciliació**, conserva la comanda i bloqueja segon POST. No hi ha cap flag de bypass ni s'activa l'endpoint.

La millora complementa el registre per factura `IN_FLIGHT/UNKNOWN` del dossier `2026-10-20-bloqueig-reobertura-comanda.md` (per una pàgina, no durable entre pestanyes ni navegadors). SIF conserva l'autoritat per idempotència i confirmació de rebuts.

## Evidència

Canvis a `intranet/ajax/alumnes/efectuarPagament.php`, `intranet/js/alumnes-pagaments.js`, `intranet/tests/uc002-ambiguous-payment-ui.test.cjs` i documentació UC-002. Original/codi-drive i fronts #929/#1167/#1130/#969/#946 intactes.

- **PASS PHP 8.4.24 en còpia aïllada de la nova capçalera:** lint i execució de 503 amb JSON booleà i marcador específic; no executa cos econòmic.
- Regressió versionada amplia el guard JS per 503 genèric/ambigu, marker incomplet i coercions; inspecciona que el marcador està **abans del return i dels serveis**.
- L'execució efectiva de la prova del HEAD publicat és evidència independent; no deduir PASS del simple commit. Proves HTTP de servidor, HMAC real, MySQL, navegació, SMTP, PRE/PROD, CI de checkout complet **NO EXECUTADES**.

```bash
php -l intranet/ajax/alumnes/efectuarPagament.php
node --check intranet/js/alumnes-pagaments.js
node intranet/tests/uc002-ambiguous-payment-ui.test.cjs
```

**SUPERADA PARCIALMENT** la classificació permissiva del 503 a la UI. La UC global manté **PARCIAL / NO-GO**, sense merge, migració, FTP, dades reals, flags, correus, CHARGE ni desplegament.
