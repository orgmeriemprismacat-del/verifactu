# Lot 6 — estats registrats i coherència del detall consultat

**Data:** 25/10/2026 (Europe/Madrid). **Base:** `bc009c2d8f2cc308e4e81351aa2ab20c5a140ca3`; branca `feat/intranet-invoice-treatment-review-20261024`. Continuació expressament demanada («continua»), dins el mateix front. Corregeix la informació perduda a la pantalla consumidora, sense modificar UC-074 ni serveis compartits.

## Comportament i defectes corregits

`InvoiceQueryService::invoiceProjection` ja retorna estat de factura, estat de cobrament, estat AEAT de factura, estat AEAT de l’últim registre i senyal de divergència. El JS canònic de Consulta els mostra separats. La nova revisió n’ometia els tres últims i el cobrament; això amagava una divergència declarada per SIF. Amb MINIMAL, el registre és ocult però l’estat AEAT de factura continua autoritzat: també es perdia aquesta informació.

Ara es mostren els eixos **per separat**, conservant els valors retornats: factura, cobrament, AEAT de factura i AEAT de registre. No es converteix cobrament en saldo disponible, ni estat AEAT en confirmació fiscal, ni discrepància en causa o tractament. L’avís apareix només quan `estat_aeat_divergent === true` al servei; **no es recalcula** comparant textos al backend consumidor o al navegador. `false` no genera una afirmació de coherència; absència, `null` i tipus no booleans queden desconeguts.

Per preservar la projecció MINIMAL s’utilitza `estat_aeat` únicament quan **no existeix** la clau canònica `estat_aeat_factura`. Un `null` explícit en aquesta clau es manté desconegut, sense substituir-lo amb l’àlies. No s’utilitza el registre, la família o els pagaments per completar informació redactada.

El detall exposat de l’últim registre mostra estat, tipus, data de creació i data d’enviament registrats. Absència/`null` es presenten com `NOT_EXPOSED`, que no acredita inexistència del registre. No es retorna XML, resposta AEAT, errors, hashes o informació de cua. Una data d’enviament no es presenta com a acceptació per AEAT.

També es corregeix una incoherència del lector propi: abans acceptava línies o un registre d’un altre UUID i podia ometre silenciosament files malformades. Les consultes canòniques `findLines` i `latestFiscalRecord` ja retornen `UUID_FACTURA`. Cada línia i registre exposats exigeixen ara UUID vàlid i igual al consultat; col·leccions/files malformades, propietari absent o aliè → **502 abans de retornar cap detall**. Línies `[]`/absents/`null` continuen buides; registre absent/`null` continua desconegut. Es preserven ordre i duplicats, sense càlcul ni normalització monetària nova.

La decisió consultada es titula **«Última classificació fiscal exposada»**, perquè el servei retorna l’últim esdeveniment, no tot l’historial. `executed` conserva tres estats: booleà `true`, booleà `false` o desconegut. Abans, absència o tipus incorrecte es convertien silenciosament en `false`. Ara no s’afirma manca d’execució quan la resposta no ho exposa; quan és `false` s’explica només que la consulta no retorna una execució associada a aquella classificació. El detall d’execució només es mostra amb `executed === true`, sense inferir-lo d’altres objectes. Això no acredita pagament, devolució, resultat acadèmic, comunicació ni permís per executar de nou.

## Traçabilitat i límits del front

És una adaptació del bloc de consulta de [«Revisar tractament de la factura»](pantalles-i-contracte.md), dins les decisions canòniques de 02/06 i 18/06/2026, no una nova decisió fiscal ni una proposta de classificació. [Matriu actualitzada](matriu-metodes.md), [identitat de peces del lot](implementacio-lot6-fonts.json). Els hashes dels cinc mètodes originals es conserven: cap monòlit s’ha modificat.

Reconsultats abans d’editar: `main` `175bb506144a2b13223f310a83e5a79e8eb4536f`, #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, #880 `ce3f64160f71cb7ff30f89475e36744d76fcb600`, #905 `35a2034ca0f7aedef40b892c0a2b28eb3ed9e9b0` i #908 `8372ecb0cb490743ac89d3965de600f250e8a756`: sense canvi. Diffs coneguts sense solapament als fitxers propis. Inventari global de PR **OPEN no verificat** per la limitació API ja documentada; una ref no demostra estat obert.

No es modifiquen SIF, clients, permisos, gates/pins, proxy documental, JS compartit fixat per SHA, `Intranet.php`, `original/` ni `codi-drive/`. Els fixtures previs s’actualitzen perquè continguin els UUID de propietari presents al contracte real; les files malformades es proven explícitament com a denegacions, sense relaxar el lector per adaptar-lo a fixtures antics.

Proposta/aprovació UC-074 continuen pendents del contracte propietari; baixa/canvi no s’integren aquí. La consulta de baixa exigeix rol de gestió i actor de l’operació; l’estat de canvi necessita un contracte de vinculació/autorització d’esdeveniment abans d’exposar-lo a un lector de factures. Cap dels dos es substitueix pel permís UC-007. No es crea un consumidor competidor d’aquests fronts.

## Proves i estat

```sh
php intranet/tests/test-invoice-treatment-status.php
node intranet/tests/invoice-treatment-status.test.cjs
PHP_BINARY=/workspace/cloud-setup/bin/php python3 intranet/tests/test-invoice-treatment-review-http.py
```

Amb PHP 8.4 del wrapper de l’entorn i Chromium real. També reexecutades les quatre suites PHP anteriors i les dues suites Chromium de revisió/documents. [Evidència local consolidada](implementacio-lot6-proves.log).

| Prova | Resultat | Abast real |
| --- | --- | --- |
| Estats, identitat i execució | **82 PASS / 0 FAIL** | PHP sense BD/HTTP; MINIMAL canònic real, precedència `null`/àlies, no inferència, propietari, tipus malformats i allowlist. |
| Regressions PHP | **90 + 58 + 41 + 83 PASS / 0 FAIL** | Cerca, context, família i documents; fixtures ajustats al contracte real. |
| Chromium d’estats | **11 grups PASS / 0 FAIL** | Eixos independents, divergència estricta, metadades hostils, redacció i execució desconeguda; cap acció fiscal habilitada. HTTP simulat. |
| Regressions Chromium | **40 + 14 grups PASS / 0 FAIL** | Consulta/família/esborrany i descàrrega documental/protecció de sortida. |
| HTTP i composició | **65 PASS / 0 FAIL + composició PASS** | Gates/proxies/pàgina/CSP reals; sessió i clients SIF de fixture. Inclou propietari aliè, estats independents i MINIMAL al navegador. |
| Lint | **4 PHP PASS; JS PASS** | Adaptador, pàgina i proves PHP afectades; sintaxi del renderer i test nou. |

**FAIL pendent de resolució:** cap en les proves executades. **NO EXECUTAT / AJORNAT D’ENTORN:** rols/sessió PrisMa, HMAC/ACL/BD/auditoria reals PAY-DEV, custòdia i PDF/QR reals, concurrència distribuïda, hosting, UC-074/005 operatius, Moodle/SMTP/Redsys/AEAT. Les proves de fixture no certifiquen aquests entorns. Creació de PR draft pendent de l’accés API GitHub documentat.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT:** sí. **ACTIVAT / DESPLEGAT:** no. Cap merge, FTP, migració ni canvi de flags/pins operatius; només publicació de la branca de revisió.
