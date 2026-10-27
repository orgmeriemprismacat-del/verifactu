# UC-049 · Evidència de contacte fiscal de UC-069 sense permís d'enviament (24/10/2026)

> **ADDENDA 25/10 (més recent):** el nou test aïllat `run-uc049-contact-evidence-pdo-no-db.php` sí que s'ha executat en PHP natiu sobre classes SHA-idèntiques: **19 PASS / 0 FAIL**. Vegeu [dossier 15](15-evidencia-prova-php-nativa-contacte-2026-10-25.md). La frase «PHP natiu no executat» de la resta d'aquest annex es manté certa per al runner ALTA+PDF i la suite conjunta, però queda **SUPERADA PARCIALMENT** pel lector UC-069 aïllat. La suite actual preveu **29**, no 27, invocacions.

> **ESTAT:** implementat únicament a la PR #1188, DRAFT, NO-GO d'enviament i previsualització pública. Complementa els dossiers 01–13 i no els substitueix. Cap nova decisió de dret a rebre PDF queda aprovada en aquest document.

## 1. Problema resolt parcialment

La previsualització UC-049 comprovava l'ALTA immutable i `BILLING_EMAIL`, però no consultava l'evidència de la confirmació fiscal feta per un operador a UC-069. Això impedia distingir entre un correu procedent simplement de la fila de factura i un correu coherent amb el perfil fiscal expressament confirmat.

**Nova classe runtime:** `sif/src/Service/Uc049FiscalContactEvidenceReader.php`. Es crida a través de `Uc049InvoiceMailInspectionService` al servei intern signat. Consulta exclusivament:
- `billing_profile_history` per `SUBJECT_TYPE='FACTURA'`, `SUBJECT_ID=UUID_FACTURA`, `VERSION_NO=1` i `CHANGE_REASON='UC069_CONFIRMED_BEFORE_ISSUE'`. Exigeix una sola versió admissible.
- `SNAPSHOT_HASH` respecte a `PayloadIdempotencyValidator::calculateHash()` sobre `BILLING_SNAPSHOT_JSON` i comprovació de nom, NIF i email respecte al bloc `billing` de l'ALTA immutable que retorna `InvoiceDocumentSnapshotRepository::loadFrozen()`.
- `sif_audit_event`: una sola confirmació `CONFIRM_FISCAL_SNAPSHOT/SUCCEEDED` associada al mateix UUID de factura i `AFTER_HASH`.

La consulta és **read-only** sense `FOR UPDATE`, `INSERT` o cap altre escriptor. No modifica factures, contactes, perfils, cues ni auditories. El perfil malformat, duplicat, amb hash canviat, NIF/nom/email diferent o sense la seva confirmació auditada provoca **409** abans de la lectura del PDF privat.

**Si no existeix un perfil UC-069** (per exemple, una factura emesa per un altre circuit), no es pressuposa que el contacte està verificat. Retorna `NO_OPERATOR_CONFIRMATION_RECORD` i permet només la revisió tècnica del document que ja autoritzava el lector, sense habilitar correu.

## 2. Què significa i què NO significa

La resposta privada de previsualització pot mostrar el camp sanititzat `fiscal_contact_evidence` amb:
- `UC069_OPERATOR_SNAPSHOT_CONFIRMED`: coincidència íntegra del perfil, el receptor fiscal i l'auditoria de confirmació UC-069.
- `NO_OPERATOR_CONFIRMATION_RECORD`: cap confirmació d'aquest tipus vinculada a la factura.
- `NOT_EVALUATED`: el lector opcional no s'ha connectat (ús intern de QA).

**Cap d'aquests estats autoritza SMTP**. Tant amb evidència positiva com absent continuen `mailbox_authorization=NOT_PROVEN`, `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, `outbox_queued=false`. La identitat fiscal confirmada **no prova** que un correu de l'empresa, alumne o representant tingui dret a rebre el PDF. És una evidència necessària en alguns recorreguts, no una credencial reutilitzable d'enviament ni un permís de descàrrega.

L'API `POST /api/notifications/uc049-preview.php` continua HMAC, FULL, DEV/TEST i OFF per defecte, sense adjunts, emails, identificadors fiscals ni tokens retornats. PRE/PROD segueixen 503.

## 3. Regressions i límits

El runner PHP `sif/tests/run-uc049-frozen-snapshot-bridge-no-db.php` s'ha ampliat amb PDO simulat per cobrir les dues lectures UC-069 addicionals. El cas amb perfil vàlid exigeix un registre d'auditoria coincident i retorna encara `NOT_PROVEN` en el permís d'enviament. Els casos negatius retiren el PDF temporal i verifiquen que es rebutja abans de bytes un email diferent, hash/evidència incoherents, confirmació sense audit i NIF/nom fiscal substituït encara que es recalculi un hash de perfil vàlid.

**Proves estructurals CJS executades en V8 amb blobs Git exactes:** 35 + 21 + 23 = **79 PASS / 0 FAIL**. [Evidència i SHAs](../../05-proves-i-evidencies/UC-049/2026-10-24-uc069-contact-evidence-v8.json).

La suite local actualitzada preveu **27 invocacions** (12 lints PHP, 5 runners PHP, 5 comprovacions de sintaxi Node i 5 contractes Node). La xifra històrica de 26 invocacions del dossier 13 queda **SUPERADA** per la incorporació del nou lector de contacte fiscal al lint. No s'ha executat aquesta suite real.

**NO executat:** la suite PHP i Node nativa en checkout complet, proves MySQL, HMAC/HTTP real, PDF/QR òptic, SMTP, hosting i GitHub Actions efectiva. La suite `sif/tests/run-uc049-offline-suite.cjs` inclou el nou fitxer PHP en el lint i és independent de la CI, però encara no s'ha executat de manera nativa.

## 4. Fronteres de desplegament i pendents

- El contracte read-only `uc049-preview-manifest-readonly.cjs` exigeix ara **7 fitxers runtime UC-049**; el manifest compartit `sif/config/pay-domain-deployment.json` de main encara no els declara. **No s'ha modificat** des d'aquesta PR: propietat transversal de #976.
- #1017 és propietària del bloqueig del PDF fiscal indegut GRUP, #976 de la comprovació d'adjunts fiscals PACK, i #969/#1020 del transport/worker/conciliació UC-058.
- La UC-049 encara necessita el contracte d'enviament o reenviament manual i autorització efectiva del contacte fiscal, amb plantilla versionada, idempotència, auditoria d'enviament i integració al sistema d'outbox existent, **sense inventar un SMTP alternatiu**.

**Resultat:** evidència fiscal de contacte implementada **en branca**, però UC-049 continua **PARCIAL / NO-GO**. Cap merge, canvi de DDL, FTP, flags, SMTP, correu extern o desplegament.
