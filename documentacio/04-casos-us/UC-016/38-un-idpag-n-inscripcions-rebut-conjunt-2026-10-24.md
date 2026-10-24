# UC-016 · GRUP ordinari: un IDPAG, N inscripcions i cobrament conjunt (24/10/2026)

**Regressió de consolidació executable; no és una decisió nova ni un canvi de negoci.** Branca derivada de la integradora [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) `f05287b257afea0bb4854f8f66803c8380446d44`. Sense canvis a `main`, `original/`, `codi-drive/`, serveis de producció, esquemes o configuració.

## Contracte aprovat i perímetre

Un `IDPAG` identifica l'operació comercial conjunta del GRUP i es pot reutilitzar com a vincle de **N inscripcions**. **No s'ha de crear automàticament un IDPAG, receptor o factura per cada inscripció.** El GRUP ordinari amb **un únic receptor fiscal legítim** pot cobrar conjuntament l'import pendent de les N inscripcions. La factura comuna és possible quan correspon fiscalment i hi ha la cobertura adient; **la política anterior de «factura única obligatòria per IDPAG» està SUPERADA PER** `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`: una mateixa compra pot tenir successius cobraments i diferents factures vàlidament emeses quan falta cobertura. Cada cobrament Redsys té la seva identitat `DS_ORDER`/`UUID_PAYMENT`; això **no divideix l'IDPAG comercial**.

La UC-088 de diferents destinataris per un mateix `IDPAG` té un perímetre funcional separat i **no bloqueja aquesta prova del GRUP ordinari**. El seu guard `SharedSingleRecipientWorkerBoundary` es conserva; no obrir el checkout per a repartiments fiscals no implementats. Casos de tercers o obligacions especials: **PENDENT VALIDACIÓ FISCAL**.

## Recorregut i regressió publicada

Nou runner `sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php` amb 8 casos:

- Escenari de referència: `IDPAG=1500`, tres matrícules `701/702/703` de `100.00 EUR`, un únic UUID de factura anterior vàlida.
- Cobrament íntegre `300.00`: exactament tres assignacions `100.00` a les inscripcions, totes sobre la **mateixa factura**.
- Cobrament fraccionat `80 + 120 + 100`: 701 rep `80+20`, 702 rep `100` i 703 rep `100`; tots els imports sumen `300.00` sense nova factura fictícia.
- `150+150`: mateix saldo final i dues distribucions parcials legítimes.
- Ordre de visualització dels membres independent del repartiment canònic.
- Reexecució del mateix pla pur determinista; **no** demostra que Redsys/worker impedeixin un segon CHARGE.
- Delta zero no es converteix en nova assignació de cobrament.
- Excés d'un cèntim, matrícula duplicada, identificador invàlid i formats monetaris exponent/subcèntim rebutjats.

La font de diners d'aquesta prova és **una factura ja emesa i una família d'imports congelats**: `GroupPaymentAllocationPlanner` i `GroupPaymentAllocationPayloadAdapter` són funcions pures i no creen pagaments, factures, `fact_rels` o `IDPAG`. No presentar el test com a validació de la cardinalitat efectiva a MySQL ni del contracte complet del checkout.

## Resultat executable i procedència

Es van llegir els fitxers reals de GitHub i copiar byte-idèntics al runtime PHP 8.4.24. Hashes Git blob verificats:

- Runner nou: `d5da94555e41c71f480c05d222ecdf2cfc125ea0`
- `GroupPaymentAllocationPlanner.php`: `f68b507afe64b0cf991944999ed808514d5600b1`
- `GroupPaymentAllocationPayloadAdapter.php`: `85d117d15a24e45e1cc87167eb637b0eab568d84`
- `SifException.php`: `666b776e462322f5112b52908a178e9a026cc979`

**PHP 8.4.24: 8 PASS / 0 FAIL** (execució normal); **8 PASS / 0 FAIL** amb `php -n`. `php -l` de fitxers executats PASS. Còpia local amb autoloader mínim equivalent, no el bootstrap complet de SIF. [Evidència JSON](../../05-proves-i-evidencies/UC-016/2026-10-24-one-idpag-multi-enrollment-php84.json).

Reexecutar amb el checkout complet quan estigui disponible:

```bash
php sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
php -n sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
```

## Què continua pendent d'implementació i integració

**No duplicar els fronts propietaris.** GRUP `#976/#1099` té els serveis, el postcommit SIF→WEB pertany a UC-047, la composició de correu pre-SMTP està a #1017, els fragments de checkout a #1051/#1078/#1163. El manifest del candidat encara necessita la conciliació física de `web/inc/SifLegacySummaryReader.php` coordinada per [#1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142).

Abans de declarar la UC-016 implementada a `main`, falta integrar de manera selectiva el codi candidat propietari, comprovar que el primer cobrament i els següents comparteixen `IDPAG` comercial i reconcilien les inscripcions amb cobertura de factura prèvia/descoberta, i confirmar que outbox, postcommit i retorn són consumits realment. **NO EXECUTAT**: MySQL amb dues sessions, emissió F1 i CHARGE reals, callbacks Redsys, cues, SMTP, PDF/QR, AEAT, E2E i empaquetat estricte. Github Actions amb jobs buits no substitueix aquestes proves.

**Resultat:** regressió pura provada i documentada; UC-016 encara PARCIAL. Cap merge, FTP, DDL, flag ni desplegament.
