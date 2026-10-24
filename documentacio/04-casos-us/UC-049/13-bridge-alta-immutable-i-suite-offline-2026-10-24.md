# UC-049 · Bridge ALTA immutable real i execució offline sense GitHub Actions (24/10/2026)

> **ESTAT: CODI EN BRANCA #1188 / DRAFT / NO MERGE / NO-GO.** Aquesta continuació no integra el productor d'enviament ni autoritza rebre PDFs fiscals per correu. Amplia els dossiers 01–12, que preserven les seves evidències històriques i límits.

## 1. Forat de cobertura resolt en el codi de proves

El runner anterior `run-uc049-invoice-mail-preflight-pure.php` substituïa `InvoiceDocumentSnapshotRepository::loadFrozen()` per una closure sintètica. Això comprovava bé el preflight, però no demostrava que el lector **canònic** del registre ALTA i el servei UC-049 s'entenguessin: queries, hash fiscal, factura congelada i email havien quedat desacoblats dins el test.

**Runner nou versionat:** `sif/tests/run-uc049-frozen-snapshot-bridge-no-db.php`.

- Instancia `Uc049InvoiceMailInspectionService` sense override del frozen reader. Per tant, crida **l'objecte real** `InvoiceDocumentSnapshotRepository::loadFrozen()`.
- Utilitza `HashCalculator::calculate()`, `DocumentAccessRepository`, `InvoiceReadRepository`, `Uc049InvoiceEmailPreflight` i `PrivateDocumentStore::readVerified()` reals. Només els `PDO/PDOStatement` són sintètics, sense driver o socket MySQL.
- L'escenari vàlid crea una factura F1/ALTA sintètica coherent, un PDF temporal amb SHA-256 correcte i una relació d'inscripció. El resultat ha de continuar `REVIEW_REQUIRED`, `recipient_authorization=NOT_PROVEN`, `send_allowed=false` i `outbox_queued=false`.
- Quatre errors conservadors: `HASH_FACT` manipulat, ALTA absent, correu de factura diferent de l'ALTA i discrepància entre `payload.billing` i `payload.fiscal_snapshot.invoice.billing` encara que el nou hash sigui coherent. Les proves retiren el PDF abans de repetir aquests casos: un intent de lectura prematur dóna un error diferent i falla.
- El PDO sintètic accepta exclusivament consultes parametrizades de document, factura, ALTA i relacions, i rebutja qualsevol SQL mutador. No desa dades fiscals.
- La fixture reconeix tant el SELECT de factura d'una sola línia com el SELECT multiline del lector ALTA mitjançant un patró que permet espais i salts de línia; preserva l'obligació de passar el mateix UUID parametritzat.

**IMPORTANT:** el codi de prova està **ESCRIT / NO EXECUTAT NATIVAMENT**. No declarar que les asserts PHP siguin PASS ni que s'hagi provat MySQL, el PDF real o HTTP.

## 2. Suite offline executable independent de la CI

Fitxer nou: `sif/tests/run-uc049-offline-suite.cjs`. És un executor local seqüencial, sense composer, DB o Gmail, que combina:
- PHP `-l` de 6 fitxers runtime UC-049 i 5 runners PHP.
- Els 5 runners PHP del cas (inclòs el bridge nou).
- `node --check` i execució nativa dels 5 contractes CJS, en mode diagnòstic o estricte.

Per executar-lo **des d'un checkout complet** amb PHP 8.4+ i Node 22+:

```bash
node sif/tests/run-uc049-offline-suite.cjs
node sif/tests/run-uc049-offline-suite.cjs --strict
```

La suite força `SIF_UC049_PREVIEW_ENABLED=0`, `SIF_UC049_INSPECTOR_ENABLED=0`, `SIF_NOTIFICATION_SMTP_ENABLED=0` i `SIF_NOTIFICATION_ALLOW_PRODUCTION=0` als subprocessos, amb `shell=false`, timeout i exit no-zero davant fallades. El mode `--strict` executa els contractes estrictes de PDFs PACK/GRUP i de manifest PAY: **ha de bloquejar l'acceptació mentre faltin les proteccions de #976/#1017 i el manifest compartit**.

Un resultat no estricte verd **NO** és autorització de PREVIEW, SMTP, fusió ni desplegament. El mode estricte tampoc substitueix MySQL/HMAC/QR/SMTP d'entorn.

## 3. Evidència exacta executada

- Els tres contractes CJS llegits de blobs GitHub exactes i interpretats en V8 amb shims de lectura `fs/path` han retornat **31 + 20 + 23 = 74 PASS / 0 FAIL**. És revisió estructural, no Node natiu.
- La suite offline nova ha estat analitzada pel parser V8 i simulada amb `spawnSync` fals: **26 invocacions previstes**, 2 `--strict` en mode estricte, flags sensibles OFF i propagació correcta de l'error d'un subprocess. **No és una execució dels 26 processos reals.**
- Evidència SHA [JSON](../../05-proves-i-evidencies/UC-049/2026-10-24-frozen-alta-offline-runner-contract.json).

## 4. Dependències encara no resoltes

- **UC-049:** falta ordre d'enviament fiscal amb política verificable de destinatari i plantilla versionada, sense deduir el dret d'enviament de `BILLING_EMAIL` o del rol de descàrrega `FULL`.
- **PACK #976:** la bústia comercial d'una inscripció no prova dret al PDF fiscal de l'empresa. El compositor compartit ha de verificar cada adjunt o ometre'l.
- **GRUP #1017:** un `UUID_FACTURA` espuri al tram compartit no pot acabar adjuntat al missatge de rebut del responsable.
- **UC-058 #969/#1020:** un únic sistema d'outbox, worker, claim, intents, reintents i conciliació de correus.
- **Manifest PAY:** declarat pel front transversal; no s'ha modificat des de #1188.
- **QA real:** PHP/Node natius a checkout, MySQL, HTTP/HMAC/ACL, PDF final amb QR òptic, SMTP amb mailbox de prova, navegador/hosting/FTP, GitHub Actions efectiva.

Aquests canvis només han creat proves i runner locals dins la PR draft. **Sense merge, deploy, canvis de BD, flags o SMTP.**
