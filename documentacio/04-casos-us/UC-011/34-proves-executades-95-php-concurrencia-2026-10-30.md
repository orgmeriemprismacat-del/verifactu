# UC-011 — 95 proves PHP reals i concurrència entre lots

**Data:** 30/10/2026. **Propietari:** [PR #870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870), DRAFT. **Estructura, DDL, claims, ledger i ordre de migració:** [PR #1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410), intacta.

## Defecte real reproduït i corregit

El runner de publicació de lots tenia **37 casos** però el seu exit continuava exigint **33**. Executat amb el blob GitHub original 8519a0af5c551df65ee4081c22d27727009707e9: **37 PASS / 0 FAIL / exit 1**. Aquesta fallada hauria deixat la CI en vermell malgrat passar totes les assercions.

S'ha corregit només el llindar del runner a 37 (commit [e1a76fc](https://github.com/orgmeriemprismacat-del/verifactu/commit/e1a76fc27f611ca431eb98d0a9f808a2e29981e4), blob nou ede8981adca6c9bea3d874857f661fa4b7ee8c6c), **reprovat 37 PASS / 0 FAIL / exit 0**. Cap regla fiscal ni assert de negoci s'ha relaxat.

## Execució de codi exacte del GitHub

PHP CLI **8.4.24**, Linux x86_64, sense connexió de BD. Cada fitxer s'ha reconstruït a partir del paquet antic de UC-011 i els deltes GitHub, o directament des de la font GitHub; **tots els git hash-object locals coincideixen amb els blobs actuals de la PR #870**. També s'han executat **10/10 php -l** sense errors.

| Runner | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| run-uc011-student-economic-history-no-db.php | 21 | 0 | 0 |
| run-uc011-student-economic-batch-no-db.php | 34 | 0 | 0 |
| run-uc011-private-batch-pair-no-db.php | 37 | 0 | 0 |
| **Nou:** run-uc011-cross-batch-source-binding-no-db.php | 3 | 0 | 0 |
| **Total de proves diferents** | **95** | **0** | **0** |

El runner nou executa fins a **vuit processos PHP simultanis amb números de lot diferents** i tres escenaris: mateix origen amb replay segur, vuit orígens incompatibles amb un únic guanyador del binding immutable, i symlink del fitxer de binding rebutjat sense publicar. S'ha repetit **10 vegades (3/3, exit 0 cada vegada)**. Les altres nou repeticions són estrès i no es compten com 27 casos nous.

Els quatre runners utilitzen fonts sintètiques i temporals privats; cap dels resultats acredita moviments de diners, factures originals, saldo autoritatiu o remissió AEAT.

**Evidència JSON, hashes exactes dels 10 fitxers i dels logs:** [2026-10-30-95-verified-php-and-cross-batch-concurrency.json](../../05-proves-i-evidencies/UC-011/2026-10-30-95-verified-php-and-cross-batch-concurrency.json). L'evidència indica també l'error previ reproduït, la correcció i totes les verificacions no executades.

## Comandes reproduïbles en checkout autoritzat

- php sif/tests/run-uc011-student-economic-history-no-db.php
- php -d memory_limit=1024M sif/tests/run-uc011-student-economic-batch-no-db.php
- php sif/tests/run-uc011-private-batch-pair-no-db.php
- php sif/tests/run-uc011-cross-batch-source-binding-no-db.php

## NO-GO fiscal i de desplegament

**PROVAT LOCALMENT:** únicament reconstrucció econòmica, integritat dels lots i concurrència local de fitxers privats. La suite no té MySQL8 ni certifica el filesystem del hosting. Els lots anteriors al nou fingerprint del dossier 33 s'han de conservar intactes i reconstruir en un **directori privat nou** si cal.

**PENDENT:** integració selectiva de #870 amb main, migracions i gates de #1410, proves transaccionals MySQL8, custòdia de PDF originals, conciliació bancària real, 293 rectificatives R sense prova fiscal individual, 495 orígens sense vincle SIF, 49 atribucions no unívoques, cinc dates discrepants, i autorització fiscal dels casos materials. No importar els 17 àlies D com a noves factures.

**No executat:** INSERT, UPDATE, DDL, backfill, CHARGE, REFUND, emissió, AEAT, FTP, hosting, merge o activació. **GO per migració real: NO.**

Aquesta acta supera només les afirmacions històriques «runners 34/37 no executats» del dossier 33; no canvia els seus criteris de prudència o els bloquejos fiscals.
