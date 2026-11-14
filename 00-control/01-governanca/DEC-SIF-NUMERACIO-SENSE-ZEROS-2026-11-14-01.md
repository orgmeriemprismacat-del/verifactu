# DEC-SIF-NUMERACIO-SENSE-ZEROS-2026-11-14-01 — Recuperar la numeració visible sense zeros inicials

**Data:** 14/11/2026  
**Origen de l'aprovació:** indicació expressa de la responsable: «Surt A2026/002934 i hauria de ser A2026/2934».  
**Estat de la decisió:** ACORDADA per a **noves emissions**, conservant el format històric de PrisMa.  
**Estat tècnic:** implementació candidata en branca; no equival a test MySQL, integració a `main`, publicació FTP o validació real.  
**PENDENT VALIDACIÓ FISCAL:** valoració de les factures ja emeses amb número de sis dígits; aquesta decisió **no** n'autoritza la renumeració.

## Problema i causa

El camí canònic `InvoiceRepository::createInvoiceGraph()` construïa `NUM_VISIBLE` amb `sprintf('%s%d/%06d', ...)`. El format `%06d` hi introdueix zeros per forçar sis dígits. La seqüència real `NUM_SEQ` de 2.934 és correcta; l'error és la representació alfanumèrica fiscal.

`NUM_VISIBLE` no és una etiqueta temporal de pantalla: s'escriu a `factura`, es congela a `FiscalSnapshotFactory`, participa en l'ALTA/hash i alimenta `NumSerieFactura` d'AEAT, el PDF i els accessos per identificador. Per tant, eliminar els zeros només al navegador, al PDF o al correu seria incorrecte.

## Contracte aprovat i abast

1. **Noves factures:** `NUM_VISIBLE = TIPUS_SERIE + ANY_FACT + '/' + NUM_SEQ`, amb `NUM_SEQ` decimal **sense zeros inicials**. Exemples: `A2026/1`, `A2026/2934`, `A2026/1000000`, `R2026/12`.
2. **Únic punt d'emissió:** centralitzar el format al domini i utilitzar-lo dins `InvoiceRepository::createInvoiceGraph()` abans de congelar el registre. No alterar els altres punts de presentació ni reformatar nombres emesos.
3. **Integritat:** no canviar `fiscal_sequence.LAST_NUM`, `NUM_SEQ`, `FISCAL_ORDER`, bloquejos, hash chain, idempotència, import, data, relacions ni contingut fiscal. El número visible nou es grava una sola vegada a factura i ALTA.
4. **Replays / documents:** reintents d'emissions ja fetes retornen l'identificador original congelat (sigui amb zeros o sense); els PDF i la cua AEAT d'una factura anterior mantenen l'identificador antic.
5. **Factures ja emeses:** **prohibit** executar `UPDATE factura SET NUM_VISIBLE = ...`, canviar `PAYLOAD_JSON`, regenerar el hash o substituir el PDF immutable per «arreglar» l'aspecte. Un canvi retroactiu de número identificatiu exigeix una valoració específica dels registres, estats AEAT i via fiscal adequada. No es pressuposa que una rectificativa, cancel·lació o subsanació sigui automàticament procedent.
6. **Col·lisions:** abans de desplegar cal comprovar en lectura el `NUM_SEQ` vigent i els possibles identificadors històrics no emplenats, per evitar col·lisions del número visible sense tocar seqüències o factures.

## Evidència i verificació exigida

- **Causa localitzada:** `sif/src/Repository/InvoiceRepository.php`, únic punt de construcció de `NUM_VISIBLE` a l'emissió central.
- **Codi candidat:** `sif/src/Domain/FiscalInvoiceNumber.php` i crida des de `InvoiceRepository.php`.
- **Proves afegides:** `sif/tests/run-invoice-visible-number-format-pure.php` (4 casos, sense BD); `sif/tests/Integration/IssueInvoiceTest.php` (primera factura `A2026/1`, seqüència preexistent 2933→2934, persistència, ALTA immutable i número AEAT).
- **Diagnòstic sense escriptures:** `sif/database/diagnostics/2026_11_14_invoice_visible_number_audit_readonly.sql`.
- **A executar abans de publicar:** `php -l` dels fitxers PHP, `php sif/tests/run-invoice-visible-number-format-pure.php`, suite `IssueInvoiceTest` amb MySQL8 descartable, i comprovació del PDF/QR/AEAT construïts a partir de la mateixa ALTA en DEV.
- **A comprovar a PAY-DEV real:** seqüència i col·lisions amb SQL de només lectura, idempotència d'una factura ja existent, emissió de prova autoritzada, cerca per `NUM_VISIBLE`, PDF i camps `NumSerieFactura`.

No s'ha executat cap `UPDATE`, no s'han reemès factures, no s'ha reservat cap nova seqüència real, no s'ha invocat AEAT ni Redsys i no s'ha canviat producció.

## Traçabilitat

`DEC-SIF-NUMERACIO-SENSE-ZEROS-2026-11-14-01` → emissió central SIF / UC-001 / UC-014 / UC-023 / documents UC-004 / AEAT UC-009 → `FiscalInvoiceNumber::format` → `InvoiceRepository::createInvoiceGraph` → comprovacions d'integració i SQL de lectura → PR candidata.

**No substitueix** la decisió de seqüència atòmica ni les garanties de registre fiscal immutable. Corregeix exclusivament el format visible de les noves emissions.
