# Lot 5 — documents immutables i protecció de sortida

**Data:** 25/10/2026 (Europe/Madrid). **Base:** `25672535e7b0ece5b4de5bd02b6e9a3ee9addc0b`; branca `feat/intranet-invoice-treatment-review-20261024`. Continuació expressament demanada per la responsable («continua») dins del mateix encàrrec. No canvia cap regla fiscal, permís o executor compartit.

## Comportament implementat

La pantalla de revisió mostra l’estat de generació del PDF retornat per UC-007 i les metadades dels documents vinculats. Es cobreix el bloc documental previst al [contracte de pantalla](pantalles-i-contracte.md); no es genera ni es regenera cap document.

La projecció accepta únicament files amb `UUID_FACTURA` igual a la factura consultada i ID decimal positiu fins a `2147483647`, amb el mateix límit del canal documental existent. Conserva ordre i duplicats, transporta l’ID com a text i exposa només ID, UUID propietari, tipus, estat i data. Una identitat aliena o una col·lecció malformada provoca 502. No exposa fitxers, URLs, hashes, XML, errors del worker ni `document_jobs`.

Es mantenen `NOT_EXPOSED`, `EMPTY_PROJECTION` i `ROWS_EXPOSED`. La política canònica MINIMAL buida `documents` i pot conservar `pdf_status`; ni una projecció buida ni l’estat `READY` proven absència de documents, custòdia, disponibilitat o permís de descàrrega.

El botó de descàrrega apareix només per a **PDF en estat `READY` o `ARCHIVED`**. `CREATED` són metadades encara no publicades. XML, QR i estats/tipus desconeguts es poden consultar com a metadades, sense botó de descàrrega en aquesta pantalla. Es preserva [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md), inclosa l’addenda d’integració de #1170/#1177; no s’amplia el lliurament a formats independents.

Cada clic envia exclusivament `{document_id}` per POST al **proxy existent** `ajax/alumnes/sifDocument.php`. Aquest conserva el flag UC080, el gate/pins, la sessió i origen revalidats i el client signat. SIF resol la factura pel document, exigeix projecció FULL, comprova estat/custòdia/hash i registra l’accés. Les metadades no concedeixen permís i el consumidor no altera el proxy, el client o la política.

**Escriptura existent del recorregut documental:** el servei SIF afegeix auditoria d’accés `ALLOWED`, `DENIED` o `FAILED` a través de `FiscalDocumentAccessRepository`. No és una mutació de factura, registre fiscal, pagament, inscripció o saldo; no s’afirma que una descàrrega operativa no escrigui absolutament res. Les proves d’aquest lot simulen el client i no executen aquesta escriptura de BD.

El consumidor rebutja redireccions, MIME incorrecte, cos buit i mida superior a 20 MiB; usa un nom segur derivat de l’ID i no obre el contingut en línia. La custòdia i integritat continuen sent responsabilitat del servei canònic. La URL temporal es revoca. Un sol document pot estar en curs; canviar/netejar la consulta avorta la descàrrega i invalida respostes tardanes, també durant la lectura del cos. Errors de permisos, integritat o servei es mostren sense missatges interns. Descarregar no envia ni descarta els fets locals.

També es corregeix la pèrdua d’esborrany en sortir mitjançant els enllaços de Consulta o el navegador: l’avís natiu `beforeunload` s’instal·la només mentre hi ha fets o referència d’operació. Rebutjar conserva factura/esborrany; acceptar produeix un únic avís. Descartar o esborrar els camps retira la protecció. Aquesta protecció depèn del suport normal del navegador; no introdueix persistència local ni recuperació després d’un tancament forçat.

## Procedència, fronts i límits

Els SHA dels cinc mètodes i les tres còpies originals continuen a la [matriu](matriu-metodes.md); cap monòlit ha canviat. Els hashes de les peces d’aquest lot i de les dependències documentals consumides es registren al [manifest de procedència](implementacio-lot5-fonts.json), sense copiar-les ni aprovar-ne l’activació.

Abans dels canvis s’han contrastat de nou `main` `175bb506144a2b13223f310a83e5a79e8eb4536f` i les refs #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, #880 `ce3f64160f71cb7ff30f89475e36744d76fcb600`, #905 `35a2034ca0f7aedef40b892c0a2b28eb3ed9e9b0` i #908 `8372ecb0cb490743ac89d3965de600f250e8a756`, sense canvi. Els diffs coneguts no afecten els fitxers modificats. L’API GitHub continua fora de l’accés disponible: **inventari global d’OPEN no verificat**; l’existència d’una ref no acredita l’estat obert.

No s’editen SIF, `sifDocument.php`, clients interns, rols, gates/pins, JS compartit fixat per SHA, monòlit, `original/` ni `codi-drive/`. El test HTTP copia el proxy original a un directori temporal i substitueix només la identitat i els clients SIF per fixtures; els flags del router temporal no activen l’entorn operatiu.

Proposta/confirmació segueixen pendents del contracte UC-074; baixes/canvis i adaptador UC-005 segueixen als fronts propietaris. Els botons fiscals continuen deshabilitats, inclòs quan hi ha un PDF descarregable o una classificació històrica.

## Proves i evidències

```sh
php intranet/tests/test-invoice-treatment-review.php
php intranet/tests/test-invoice-treatment-context.php
php intranet/tests/test-invoice-treatment-family.php
php intranet/tests/test-invoice-treatment-documents.php
node intranet/tests/invoice-treatment-review.test.cjs
node intranet/tests/invoice-treatment-documents.test.cjs
PHP_BINARY=/workspace/cloud-setup/bin/php python3 intranet/tests/test-invoice-treatment-review-http.py
```

PHP 8.4 mitjançant el wrapper de l’entorn; Chromium real i HTTP loopback. [Log local consolidat](implementacio-lot5-proves.log).

| Prova | Resultat | Abast real |
| --- | --- | --- |
| Backend de consulta/context/família | **90 + 58 + 41 PASS / 0 FAIL** | Regressions pures, sense BD/HTTP. |
| Documents i estat PDF | **83 PASS / 0 FAIL** | IDs, propietari, allowlist, files malformades, política MINIMAL real, integració del DTO i absència d’inferències. |
| Chromium de revisió | **40 grups PASS / 0 FAIL** | Regressions del circuit de consulta, esborrany i família. |
| Chromium documental i sortida | **14 grups PASS / 0 FAIL** | Descàrrega PDF, MIME/mides, doble clic, respostes tardanes, errors, URL temporal, dades hostils i avís de sortida únic. Transport sintètic. |
| HTTP | **55 PASS / 0 FAIL** | Gates/origen/proxies reals de consulta i descàrrega; identitat i clients SIF de fixture. |
| Composició Chromium→PHP | **PASS** | Pàgina/CSP, descàrrega PDF amb esborrany, denegació posterior, família i absència de fets en el POST documental. |
| Lint | **4 PHP PASS** | Projector, adaptador, pàgina i test nou; JS comprovat sintàcticament. |

**FAIL intermedi:** la primera composició es va executar durant l’ajust del filtratge de formats i va trobar dos botons (PDF/XML) on s’exigia només PDF. La versió final restringida a PDF s’ha reexecutat amb PASS. **FAIL final pendent de resolució:** cap en aquestes proves.

**NO EXECUTAT / AJORNAT D’ENTORN:** sessió/rols PrisMa, HMAC i ACL reals de PAY-DEV, MySQL/auditoria real, custòdia/hash sobre fitxers reals, lectura òptica del QR/PDF final, hosting, UC-074/005 operatius, Moodle/SMTP/Redsys/AEAT. El fitxer PDF sintètic només verifica transport/descàrrega; no acredita validesa fiscal o renderització. Inventari global de PR obertes i creació de PR draft: pendents de l’accés GitHub documentat.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT:** sí, amb els límits indicats. **ACTIVAT / DESPLEGAT:** no. Cap merge, FTP, migració ni canvi de flags/pins operatius. Es publica únicament la branca de revisió.
