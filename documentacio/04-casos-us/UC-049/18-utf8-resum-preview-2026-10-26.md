# UC-049 · Validació de UTF-8 i controls del resum privat (26/10/2026)

> En PR #1188, DRAFT, **no integrat** ni activat. Complement del dossier 17, no una decisió d'enviament.

## Correcció implementada

`Uc049PreviewSummaryPolicy::assertSafe()` s'executa abans que `Uc049PreviewAuditService` registri `PREVIEW/ALLOWED`. S'han afegit validacions sobre l'assumpte i el text per refusar seqüències UTF-8 malformades, caràcters de format invisibles, controls no permesos i delimitadors `<>`. El cos admet salts de línia normals però no controls opacs. Els camps amb tipus erroni continuen denegats. No es tornen PDFs, bústies ni tokens ni s'escriu cap outbox.

El test `run-uc049-preview-summary-pure.php` cobreix casos nous d'UTF-8 invàlid, format invisible, delimitadors i ESC. Davant un error del resum, el servei d'auditoria conserva l'efecte conservador: `REQUESTED` seguit de `FAILED`, no `ALLOWED`.

## Proves i límits

El contracte estructural `uc049-preview-audit-boundary-no-db.cjs` s'ha executat amb els blobs GitHub exactes a V8 i lectura in-memory: **27 PASS / 0 FAIL**, [evidència JSON](../../05-proves-i-evidencies/UC-049/2026-10-26-preview-utf8-structural-v8.json).

**NO EXECUTAT des d'aquest canvi:** PHP natiu del resum actualitzat, suite offline completa, MySQL, HTTP/HMAC, PDF final, SMTP i DEV/TEST. Les proves PHP natives del dossier 17 són d'un SHA anterior i no certifiquen aquest nou HEAD.

El manifest PAY compartit i les proteccions d'adjunts de PACK/GRUP continuen a les seves PR. `send_allowed=false`, `recipient_authorization=NOT_PROVEN`, flags OFF. **Sense merge, DDL, SMTP ni deploy.**
