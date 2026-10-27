# UC-049 · Integritat de la identitat fiscal actual davant l'ALTA (26/10/2026)

> **ESTAT:** implementat en [PR #1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188), DRAFT i **no integrat a main**. Evidència PHP nativa acotada, **NO-GO** d'enviament i de desplegament.

## Defecte corregit al recorregut real

El lector UC-049 comprovava que el correu de la factura coincidís amb el correu congelat de l'ALTA i, quan hi havia evidència UC-069, també contrastava el perfil confirmat amb l'ALTA. Però una modificació posterior de `factura.BILLING_NOM_RAO` o `factura.BILLING_NIF_CIF` podia passar sense comprovar-se explícitament contra la identitat fiscal immutable abans d'obrir el PDF.

Ara `Uc049InvoiceMailInspectionService` crida `Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen()` quan el lector de contacte està connectat. La regla és **pura i read-only**: exigeix nom i NIF textuals, presents i concordants amb el bloc `billing` de l'ALTA; normalitza només espais extrems i majúscules del NIF; retorna 409 davant diferència o tipus malformat. S'executa abans de `PrivateDocumentStore::readVerified()` i no concedeix permís d'enviament.

El runner integrat `run-uc049-frozen-snapshot-bridge-no-db.php` incorpora regressions per a nom/NIF canviats a la fila mutable, inclòs NIF array, amb PDF temporal retirat. **Aquest runner integrat encara NO ha estat executat nativament**.

## Proves natives reproduïdes

```bash
php -l sif/src/Service/Uc049FiscalContactEvidenceReader.php
php -l sif/tests/run-uc049-immutable-receiver-equality-pure.php
php sif/tests/run-uc049-immutable-receiver-equality-pure.php
```

**PHP 8.4.24; 15 PASS / 0 FAIL / exit 0.** Codi de la classe, autoloader, `SifException` i fitxer de prova copiats byte a byte dels blobs de GitHub i contrastats amb `git hash-object`. [Registre JSON amb SHA exactes](../../05-proves-i-evidencies/UC-049/2026-10-26-immutable-recipient-native-php.json).

Els 15 casos cobreixen coincidència correcta, normalització controlada, nom/NIF canviats, arrays, camps buits, ALTA absent i caràcters Unicode confusables. Els warnings PHP es converteixen en errors en el test. **No s'ha simulat que aquesta execució inclogui MySQL ni PDF**: és la regla pura amb font exacta.

L'actualització del contracte estructural `uc049-invoice-mail-boundary-no-db.cjs` supera **37 PASS / 0 FAIL** sobre blobs exactes, interpretat en V8, **no Node natiu**. Els contractes d'API i d'auditoria continuen amb blobs sense canvis i evidències pròpies.

La suite offline UC-049 incorpora aquest test: **31 execucions previstes** (14 `php -l`, 7 PHP, 5 `node --check`, 5 Node), però la suite completa continua **NO EXECUTADA**.

## Consolidació i límits

Revisat `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`: havia avançat 32 commits respecte de la base de la #1188, sense solapaments de paths detectats en la comparació. **No** s'ha rebasat ni fet merge sense reconciliació final de dependències.

Per acabar la UC-049 manca una política operativa provada de drets de contacte fiscal per correu, una comanda idempotent d'enviament/reenviament via outbox UC-058, guards PACK #976 i GRUP #1017, manifest PAY, proves natives integrades i QA DEV/TEST. **La confirmació UC-069 no prova la titularitat d'una bústia.** Es manté `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, flags de previsualització OFF, sense SMTP, DDL, FTP ni deploy.
