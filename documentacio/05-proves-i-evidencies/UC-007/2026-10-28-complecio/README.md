# UC-007 · proves de la compleció del 28/10/2026

**208 casos nous PASS / 0 FAIL** en PHP 8.3.6 de 64 bits i Node 24.22.1. Proves de codi amb dobles locals, sense sessió real, BD, HTTP/HMAC, navegador, document bytes, SMTP, AEAT, Redsys o hosting. [Resultats agregats i hashes](results.json) i [dossier funcional](../../../04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md).

## Ordres executades

Des de l'arrel del repositori, amb PHP 8.3 compatible i Node:

```sh
php intranet/tests/run-uc007-query-proxy-no-db.php
node intranet/tests/uc007-query-ui.test.cjs
node intranet/tests/uc007-invoice-entry.test.cjs
php intranet/tests/uc007-invoice-entry-tag-no-db.php
php intranet/tests/uc007-intranet-preflight-no-db.php
```

| Prova | PASS | Evidència |
|---|---:|---|
| Proxy exacte, auth/client/input sintètics | 68 | [candidata](proxy-candidate-results.json), [baseline 46/22](proxy-baseline-results.json), [fonts i lint](proxy-consolidation.json) |
| Controller real amb DOM/jQuery/AJAX i transicions sintètics | 55 | [candidata final](ui-candidate-results.json), [baseline 10/45](ui-baseline-results.json), [cursa amb markup antic 52/3](ui-fade-reproduction-results.json) |
| Adapter nou de Consulta alumne | 25 | [casos Node](entry-js-results.json) |
| Tag PHP i composició | 19 | [sortida PHP](entry-tag-results.log) |
| Preflight Intranet i gates reals en fixtures | 41 | [resultats, fonts, lint i INI](intranet-preflight-results.json) |

El [registre del propietari UI](ui-owner-evidence.json) conserva la passada anterior amb la pàgina `0b07ff1b…`; la reexecució de root a `ui-candidate-results.json` fixa la pàgina final `a5003916…`, després del pin/cachebuster i comentari de composició. El JS és idèntic `1e76bf117b086e248a9b384dee3f0ea72a2945d1`. No s'atribueix un PASS a un markup diferent per inferència. El model sintètic de transicions reprodueix `show` ignorat durant `hide`; no és Chromium ni Bootstrap executat al navegador.

Lints canònics: **9 PHP + 3 Node PASS**, distribuïts entre el [registre de root](root-syntax-results.json), el del proxy, el de preflight i el del propietari UI. [Composició de pàgines propietàries](owner-page-composition.json): mateix delta UC007 sobre dues baselines diferents, inversió byte per byte i 2 lints PHP addicionals de les variants #945; no execució funcional d'aquestes branques antigues.

La [revisió independent](independent-review.json) és estàtica i separa clarament les execucions de cada agent. Revisa també imports transitius, font Bootstrap, entrada/modal, plantilla, diagnòstic i límit HISTORY DEV/TEST.

## Preparat, sense executar

- `intranet/tests/uc007-historical-document-availability-no-db.php`: comprovar només READY/ARCHIVED amb lector real i metadades sintètiques. **NO EXECUTAT**, inclòs lint, per #1376.
- `test-uc001-invoice-page-cutover.php` i `test-uc001-page-browser-assets.php`: [recompte adaptat, procedència exacta i prova inversa](cutover-counts-prepared.json), **NO EXECUTATS**, sense lint.
- Suites integrades de relacions #444, UC080/documentals i regressions #1376, i crash #696: **NO EXECUTAT / AJORNAT EXPRESSAMENT**.
- El test antic `Uc007IntranetBoundaryTest` encara apunta a codi-drive i el harness global encara el selecciona. No es declara prova del nou consumidor canònic ni PASS.

Els commits de lliurament duen `[skip ci]` per evitar les suites globals ajornades. Els checks/Actions efectius es consulten després de publicar; absència d'execució no significa PASS. No es modifiquen workflows, flags d'entorn ni pins de release.

## Proves d'entorn posteriors

Sobre el SHA integrat i amb autorització, verificar rutes Apache, identitat/sessió/rols revocats, process env CLI/HTTP, FULL/MINIMAL i ACL per objecte, HMAC/clock/replay/ACK, MySQL/esquema/índexs/dades, cerca i selecció ràpida en navegador i accés documental privat/journal. Cap fixture d'aquest lot substitueix aquestes evidències ni habilita HISTORY PRE/PROD.
