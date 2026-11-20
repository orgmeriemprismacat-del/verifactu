# DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 — Pantalla de creació manual

**Aprovació funcional:** responsable del projecte, conversa de novembre 2026. **Estat:** acordada, desenvolupament incremental en branca, no desplegada.

## Acords
- Pantalla Intranet a /facturacio/factures/crear-factura-manual/, quatre passos, diverses línies, consulta/alta/edició d'entitats amb contacte separat, província, país i NIF confirmats.
- Curs, pack, grup o factura independent. L'exempció E1 és inicial, no acredita exempció de qualsevol servei. IVA qualificat al SIF i correcte al PDF.
- Només el SIF emet F1 i CHARGE, numera, encadena, registra AEAT i custodia PDF. Previsualitzar no reserva res. No duplicar cobertura ni cobrament.
- Factura abans de cobrar a UC-004; pagaments posteriors a «Passar pagaments», issue #1233; fraccions segons DECISIONS-FRACCIONAMENT-2026-10-11-01.
- CURS/PACK/GRUP conserven fluxos i plantilles de correu, sense modificar-les. Còpia automàtica a resguard.gestio@formacio.prisma.cat; lliurament optatiu al responsable o a gestio@prisma.cat després de PDF llest, amb autorització de destinatari.
- Transferències revisades per operador i referència bancària real; cap checkbox és prova criptogràfica d'un banc. TPV només DS_ORDER legítim i reconciliació.

## Lliurament parcial
- Codi Intranet: pantalla, rols, lectura, previsualització i writer d'entitats auditat amb migració i flags OFF.
- Codi SIF: endpoint HMAC DEV per a INDEPENDENT + transferència revisada + import total exacte, amb InvoiceService canònic, PaymentActionGateway i consulta per comanda si es perd l'ACK. Flags OFF.
- **No habilitat encara:** first-F1 de CURS/PACK/GRUP, facturació abans de cobrar per aquest endpoint, correu resguard i enviament optatiu, fiscalitat aliena no qualificada, execució de suites i desplegament. Es mantenen les barreres UC023/UC004. Activació separada després de proves i aprovació.
- No restaura l'escriptor fiscal antic de la Intranet ni crea un worker que dupliqui els existents.

## Traçabilitat
PR #1812: https://github.com/orgmeriemprismacat-del/verifactu/pull/1812  
Runbook: ../../documentacio/04-casos-us/FACTURA-MANUAL/2026-11-15-primera-integracio-intra-dev.md  
Issue pagaments posteriors: https://github.com/orgmeriemprismacat-del/verifactu/issues/1233

**DOCUMENTAT:** sí. **IMPLEMENTAT:** parcial i en branca. **PROVAT:** només parser JS V8; suites natives pendents. **VERIFICAT/DESPLEGAT:** no.

## Aclariment i continuació 20/11/2026

**URL pública correcta:** PAY és `https://pay.prisma.cat/` a producció, `https://pay-pre.prisma.cat/` a PRE i `https://pay-dev.prisma.cat/` a DEV. La carpeta de repositori `sif/` no és un prefix HTTP. Amb `sif/public/` de DocumentRoot, l'API és `https://pay-dev.prisma.cat/api/factures/manual-workspace.php`, no `/sif/api/...`.

**Continuació autoritzada:** recuperar la PR #1812 sobre el `main` del 19/11, sense importar versions antigues d'Intranet ni reactivar UC-002/004/023. Prioritzar l'origen INDEPENDENT per evitar un emissor equivocat. El motiu/referència de la factura és obligatori i forma part del fingerprint SIF i de l'auditoria de la revisió bancària. No substituir les dades fiscals per una referència introduïda al navegador.

**Situació dels altres circuits:** `Passar pagaments` i `Factura abans de pagar` segueixen amb 503 a `main`. No es poden declarar implementats en aquesta pantalla ni eliminar els bloquejos sense integració/acceptació dels seus emissors canònics. El resguard automàtic i enviament opcional continuen pendents: l'emissió no s'activa sense aquestes peces i proves.

**Codi reconciliat:** branca `feat/manual-invoice-main-reconcile-20261120`, amb manifest PAY revisat. Les proves d'entorn, DDL, SMTP i desplegament continuen independents.

