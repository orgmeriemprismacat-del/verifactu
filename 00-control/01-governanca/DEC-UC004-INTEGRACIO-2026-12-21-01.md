# DEC-UC004-INTEGRACIO-2026-12-21-01 — Consolidar PR de factura abans de pagar

**Estat:** ACORDADA expressament per Meriem el 21/12/2026 a la conversa de revisió UC004: «a veure integra tote les prs que tenim doncs amb el main i comencem avaluant a partir d'allà».

**Motiu:** partir del codi vigent complet del front i no reimplementar els controls existents. Conciliar #1143 i #1436 amb main; #1125 ja absorbeix les fonts UC069. Alternativa descartada: merge cec de branques històriques amb controls superats o incorporar fronts aliens sense revisió. No autoritza cap nova regla fiscal ni activació. #1954 independent continua en el seu front.

**Abast:** FAC-009/037, UC004/069; no modificar els 503/410, els flags, la classificació fiscal o el mode transitori. No desplegar, executar DDL, contactar AEAT/Redsys/SMTP ni crear factures/pagaments. Conservar les fonts i els tests històrics. Revisió funcional posterior en #1982.

**Traça:** [dossier d'integració](../../documentacio/04-casos-us/UC-004/2026-12-21-integracio-1143-1436.md); [PR #1143](https://github.com/orgmeriemprismacat-del/verifactu/pull/1143), [PR #1436](https://github.com/orgmeriemprismacat-del/verifactu/pull/1436). Estat separat: codi conciliat, verificació estàtica; proves natives i entorns NV, NO-GO d'activació. La fusió s'acredita per l'estat i ref de GitHub, no per aquesta decisió.
