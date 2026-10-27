# UC-049 · Refús de metadades fiscals malformades abans de custòdia (24/10/2026)

> **EN BRANCA PR #1188, DRAFT, NO-GO**. Complement dels dossiers 09 i 10. No equival a permís d'enviament, integració a main ni desplegament.

## Defecte i correcció

El servei `Uc049InvoiceMailInspectionService::inspect()` havia incorporat denegacions abans de `readVerified()`, però encara transformava directament a text camps que, si la BD o un repositori retornaven un tipus imprevist (p. ex. array), podien produir un warning PHP abans de denegar la lectura. S'eliminen aquestes conversions ambiguës en els camps crítics.

Ara el servei exigeix tipus textuals als camps d'identitat congelada `uuid_factura`, `num_visible`, hash del registre immutable `ALTA` i correu fiscal, als estats `ESTAT_FACTURA`/`ESTAT`/`TIPUS` i a la referència d'emmagatzematge. `STORAGE_REF=NULL` encara permet el `PATH_FITXER` legítim; si el camí efectiu no és una cadena vàlida, es denega **409** abans dels bytes. Es conserva `PrivateDocumentStore::readVerified()` com a única lectura de custòdia, amb defenses pròpies contra travessia/symlinks/hash.

No es modifica l'evidència fiscal congelada, no es genera un altre PDF ni s'intervé en el compositor o worker d'UC-058.

## Casos afegits

El runner natiu existent `sif/tests/run-uc049-invoice-mail-preflight-pure.php` incorpora **nou regressions addicionals** sobre un PDF de fixture retirat temporalment:
- estat fiscal de tipus array;
- número visible de tipus array;
- email congelat de tipus array;
- UUID fiscal congelat de tipus array;
- hash ALTA de tipus array;
- estat de document de tipus array;
- tipus de document de tipus array;
- referència d'emmagatzematge de tipus array;
- camí legacy de tipus array.

A la secció es converteixen els warnings PHP en `ErrorException` i es restaura el handler a `finally`. Si la comprovació arriba prematurament a custòdia o provoca warnings, no s'obté el 409 esperat. En total, el bloc cobreix **15 regressions amb PDF absent** incloent les sis prèvies dels dossiers 09/10.

## Resultat executat i límits

Contractes CJS de la PR interpretats amb el motor V8 sobre els blobs GitHub exactes i shims de lectura en memòria, **26 + 20 + 21 = 67 PASS / 0 FAIL**. Evidència: [JSON amb SHA](../../05-proves-i-evidencies/UC-049/2026-10-24-fiscal-row-type-guard-v8.json).

**NO ACREDITAT:** execució nativa dels 15 casos PHP, lints en checkout del HEAD, MySQL, HTTP/HMAC real, lectura PDF/QR final, SMTP, manifest de release, navegador, GitHub Actions efectiva, DEV/TEST/FTP. Les proves CJS revisen invariants estructurals i presència de regressions; no demostren el runtime PHP.

## Límits funcionals vigents

- `INTERNAL_ROLE/FULL` permet la previsualització tècnica signada, **no** atribueix a una bústia el dret de rebre PDF fiscal.
- `BILLING_EMAIL` confirma consistència amb el snapshot immutable, **no** autoritza per si sol un enviament.
- GRUP #1017, PACK #976 i UC-058 #969/#1020 continuen amb les seves fronteres i PR, sense copiar codepaths ni fer fixes competidors.
- Per declarar la UC-049 implementada cal una ordre d'enviament autoritzada que utilitzi el productor/outbox/worker existent, la política del destinatari i les plantilles aprovades; després separar validació d'entorn i desplegament.

**Cap merge, SMTP, DDL, flag, deploy o FTP.**
