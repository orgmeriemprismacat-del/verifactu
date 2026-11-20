# Crear factura manual — INTRA DEV · primer circuit complet en branca

**URL prevista:** https://intranet-dev.prisma.cat/facturacio/factures/crear-factura-manual/  
**PR:** https://github.com/orgmeriemprismacat-del/verifactu/pull/1812  
**Decisió:** DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.  
**Estat:** implementació candidata, NO desplegada. No activar emissió fiscal sense autorització i proves.

## Què és executable en codi
- Pantalla completa de quatre passos amb menú i gateway públic fix, sessió i ACL de lectura/escriptura d'Intranet, CSRF propi i comprovació d'origen.
- Cerca d'entitats, responsable actiu separat del receptor fiscal, fiscalitat complementària (província, país i identificador) sense modificar columnes originals de les entitats.
- Alta i edició d'entitats via writer INTRA DEV dedicat, control de CIF duplicat, escriptura transaccional InnoDB, històric del contacte, revisió esperada i auditoria idempotent. Flag OFF fins a preparar les taules.
- Múltiples conceptes i imports amb càlculs exactes, E1 per defecte i tractaments IVA subjectes a verificació, previsualització sense reserva de número fiscal.
- API SIF HMAC nova amb PREVIEW, ISSUE i STATUS, per a la família INDEPENDENT amb transferència BBVA/Caixa revisada humanament. L'emissió utilitza InvoiceService i PaymentActionGateway, mai un escriptor fiscal d'Intranet, amb registre auditat i referència bancària única. Flag OFF.
- Resultat després d'emissió amb número i UUID SIF, estats AEAT/PDF i accés a consulta autoritzada UC-007. Comanda amb idempotència i comprovació de resultat d'ACK incert.
- Famílies CURS, PACK i GRUP NO utilitzen aquest emissor independent; queden derivades al seu circuit de cobertura fiscal UC-023/088. Factura abans de cobrar = UC-004; cobrament posterior a F1 existent = Passar pagaments.

## SQL preparat, NO aplicat
1. intranet/database/migrations/2026_11_15_000002_manual_invoice_menu_dev.sql — apartats / ACL
2. intranet/database/migrations/2026_11_16_000003_manual_invoice_entity_writer_dev.sql — dades fiscals complementàries / auditoria
3. sif/database/migrations/2026_11_16_000201_manual_independent_invoice_bank_audit_dev.sql — idempotència i auditoria F1 + CHARGE

Aplicar únicament després de backup, preflight i comprovació que entitats/entitats_resp utilitzen InnoDB; validar CIF duplicats, responsables actius i escriptors llegats concurrents. Exemples privats (sense secrets reals) a intranet/config/manual-invoice.runtime.example.ini i sif/config/manual-invoice.runtime.example.ini.

## Proves per executar sobre checkout complet PHP 8.4 / Node 22
- php -l intranet/app/ManualInvoiceEntityWriter.php
- php -l intranet/app/ManualInvoiceEntityReadModel.php
- php -l intranet/app/ajax/facturacio/facturaManual.php
- php -l sif/src/Service/ManualWorkspaceIndependentInvoiceBuilder.php
- php -l sif/src/Service/ManualWorkspaceIndependentIssueService.php
- php -l sif/public/api/factures/manual-workspace.php
- php intranet/tests/manual-invoice-draft-preview-no-db.php
- php intranet/tests/manual-invoice-entity-and-journal-pure.php
- php sif/tests/manual-workspace-boundary-pure.php
- node --check intranet/public/js/facturacio-crear-factura-manual.js

**No executades encara nativament**; comprovat únicament parse JavaScript amb motor V8. Pendents de validar en MySQL8, Apache, sessió/CSRF/ACL, banc, SIF, PDF/QR, AEAT, SMTP i FTP.

## Gates abans de GO
- Emissió independent continua amb SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED=0. No posar a 1 sense verificar resolució fiscal, idempotència concurrent, transaccions, evidència de banc, PDF/QR/AEAT i remissió obligatòria a resguard.
- Writer d'entitats amb INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=0 fins a comprovar migracions, credencials i historials.
- L'enviament automàtic a resguard.gestio@formacio.prisma.cat i l'opció responsable/gestio@prisma.cat requereixen un contracte de notificació autoritzat i proves: **encara no s'envia cap correu nou**.
- La pantalla no habilita la primera factura de CURS/PACK/GRUP, ni elimina els hard-503 de UC023/UC004, ni permet F1 sobre diners ja assignats. Respectar les plantilles de correu existents.
- IVA no formatiu i règims mixtos amb flags propis OFF fins a validació fiscal.

**NO-GO** a PRO/PRE, cap DDL aplicat, cap FTP, cap SMTP ni factura real emesa en aquest treball.
