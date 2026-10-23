# UC-002 — Recuperació fail-closed de respostes HTTP no tipificades (20/10/2026)

**Branca propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). Fonts canòniques sobre `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Implementació només en branca; **NO-GO global**.

## Defecte i correcció

Un error HTTP `403`/`422` rebut després de l'enviament d'un cobrament no prova per si mateix que no hi hagi hagut un COMMIT. El JavaScript anterior esborrava el bloqueig de la factura en aquests casos sense exigir `mutation_performed=false`. Igualment, una resposta `done` contradictòria podia indicar simultàniament `mutation_performed=false` i `recovery_required=true`, i ser considerada sense mutació.

Ara la funció pura `sifUc002DefinitiveNoMutation()` comprova `ok===false`, `mutation_performed===false`, `recovery_required!==true` i `command_confirmed!==true`. Només aleshores un HTTP 2xx/4xx pot alliberar la comanda. Per un `503`, cal a més la marca **exacta pre-dispatch** `UC002_PRE_DISPATCH_503`, `status=UNAVAILABLE` i `recovery_required===false`. La resta dels 5xx, errors de xarxa, 4xx genèrics i respostes contradictòries retenen `command_id` i bloquegen un nou CHARGE fins a reconciliació al SIF. La branca `done` també exigeix la mateixa comprovació.

Aquest canvi no prova ni presumeix rollback fiscal, no emet cobrament nou, no canvia HMAC, pagador, clau, fons, SMTP ni regles DEC-FRAC. `SifPaymentCommandResult` i el 503/410 PHP no es modifiquen.

## Fitxers i proves

- Adaptat: `intranet/js/alumnes-pagaments.js`, guard i branques `done/fail`.
- Adaptat: `intranet/tests/uc002-ambiguous-payment-ui.test.cjs`, política pura extreta del JS canònic, contradiccions i ordre de desbloqueig.
- Actualitzat: `documentacio/04-casos-us/UC-002/README.md`; aquesta nota. El runner existent `intranet/tests/run-uc002-tombstones.sh` ja executa el test.
- **Evidència local acotada:** Node 22, 15/15 casos de la política aïllada PASS amb fitxer de prova temporal, sense xarxa. El test de la branca amb el JS complet necessita execució en checkout íntegre; no s'afirma PASS de CI/HTTP/DOM/MySQL.
- **SUPERADA PARCIALMENT:** només la classificació insegura de 403/422 genèrics. No supera el NO-GO ni les decisions pendents.

**Dependències no duplicades:** #929 (UC-023, font bancària i F1), #1167 (notes), #1130 (modal i assets), #969 (worker), #946 (WEB). Pendents MySQL8/dues sessions, sessió+HMAC/CSRF HTTP, navegador, dades, PRE/PROD, SMTP i fiscalitat. No s'han executat proves d'entorn ajornades.

```bash
node --check intranet/js/alumnes-pagaments.js
node intranet/tests/uc002-ambiguous-payment-ui.test.cjs
bash intranet/tests/run-uc002-tombstones.sh
```

**Sense merge, deploy, FTP, migracions, secrets, flags, diners ni enviaments.**
