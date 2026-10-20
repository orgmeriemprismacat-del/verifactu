# UC-002 — Resultats de cerca SIF incomplets només de lectura (20/10/2026)

**Branca propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). Base `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Sense cap canvi fiscal, de pagaments, de dades o de flags.

## Defecte contrastat

`intranet/js/alumnes-pagaments.js::renderSearchResults()` mostrava l'avís d'una cerca truncada `has_more=true`, però continuava presentant `sif-payment-open` per als resultats parcials, contradient la instrucció d'afinar la cerca abans de cobrar.

## Correcció aplicada a la vista

La pantalla només ofereix `Obrir situació econòmica` quan `has_more === false` és booleà, `count` és enter segur i coincideix exactament amb el nombre de factures retornades. Si la cerca és incompleta o malformada, es mostren les factures per consulta, sense botó de continuar cap al cobrament i amb un avís explícit. L'absència de factures en un resultat incomplet **no demostra** que no existeixi factura SIF. Les cerques completes conserven el comportament anterior. El controlador ja retorna camps tipificats i continua sent el límit autoritatiu; aquesta mesura és un guard UX, no una autorització de backend.

**Procedència:** adaptat només el JS canònic de #903 (sense copiar `codi-drive` o `original`); nous tests `intranet/tests/uc002-search-incomplete-ui.test.cjs`, addició al runner existent i aquest dossier/índex. #929 UC-023, #1167 notes, #1130 modal, #969 notificacions i #946 journal intactes. **SUPERADA PARCIALMENT** només la incoherència de la vista. Els endpoints UC002 continuen 503 i els GET retirats 410, sense emissió, recuperació automàtica ni CHARGE.

## Proves

Test pur Node amb renderer real extret de `intranet/js/alumnes-pagaments.js`, DOM simulat sense AJAX: cerca completa, truncada, `has_more` absent/no booleà, `count` absent/no numèric/incoherent, cerca buida i resultat d'error. Prova de sintaxi JS i 10 casos. **No equival a prova DOM/browser o HTTP reals**; full suite, MySQL, HMAC, permisos i PRE/PROD no executats.

```bash
node --check intranet/js/alumnes-pagaments.js
node intranet/tests/uc002-search-incomplete-ui.test.cjs
bash intranet/tests/run-uc002-tombstones.sh
```

**UC-002 global PARCIAL / NO-GO** fins a completar dependències, proves integrades i autoritzacions. Sense merge, deploy, DDL, FTP, flags, SMTP, dades reals ni AEAT.
