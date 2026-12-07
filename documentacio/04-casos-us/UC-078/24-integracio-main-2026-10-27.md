# UC-078 — Integració del circuit intern al main (27/10/2026)

**Estat de desenvolupament:** `DESENVOLUPAMENT_COMPLET_INTEGRAT_MAIN_PERIMETRE_INTERN`.
**Estat d'entorn:** `VERIFICACIO_HOSTING_PENDENT`; **desplegament:** `NO DESPLEGAT`.

## Fusions verificades

- PR [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) fusionada en `b97250c3007ea6686fef71985165450e91dea53e`: policy PDF-only, coherència UUID document/factura i FULL de tipus estricte.
- PR [#1369](https://github.com/orgmeriemprismacat-del/verifactu/pull/1369) fusionada en `3b9dadb5014a99cb8006ab7ed13ee553b8e04c01`: 57 fitxers amb descàrrega HMAC, auditoria durable, control `%PDF-` i `%%EOF` després de SHA de custòdia, proves i decisions reconciliades.
- PR #1288 tancada com a superada sense fusió pròpia: 11/11 blobs de fitxers de QA integrats via #1369 són idèntics.
- PR #1363 continua OPEN/DRAFT com a UC-080 global: els fitxers de runtime de descàrrega i proves del tall seleccionat s'han integrat, però no s'han aprovat drets externs.

## Fonts contrastades a main

- `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php@4044d82d5f908e7110de404be353c1b9c7ea6cdc`.
- `sif/src/Service/InvoiceDocumentAccessService.php@138cf2ff6b9d8a08e5c61285a8f84256e4a7247a`.
- `sif/tests/run-uc080-pdf-signature-no-db.php@c63a28a166ce907083d9c8ea62338d81f56fb928`.
- Manifest PAY amb ruta document, policy i repositoris requerits: comprovat; no modificat per aquestes PR.

## Portes pendents independents

Les proves locals documentades no certifiquen una E2E amb MySQL8, auditoria i HMAC HTTP entre hosts, permisos de hosting o lectura òptica del QR del PDF fiscal final de 30–40 mm. Els jobs de GitHub Actions amb `steps=[]` no demostren l'execució de PHP; no s'atribueix CI PASS. La simulació de crash físic #696 segueix expressament ajornada.

La DEC-UC078-FORMATS-2026-10-16-01 aprova exclusivament PDF amb QR incrustat al destinatari i XML com a transport de registres AEAT; no hi ha Facturae/PNG QR independent aprovat. L'accés extern d'alumne, empresa o representant amb identitat/representació verificada i grants revocables és un altre perímetre. Cap activació de flags/503, DDL, FTP, SMTP, AEAT ni desplegament real.

**Decisió d'integració:** [DEC-UC078-INTEGRACIO-MAIN-2026-10-27-01](../../../00-control/01-governanca/DEC-UC078-INTEGRACIO-MAIN-2026-10-27-01.md), confirmada al registre canònic.
