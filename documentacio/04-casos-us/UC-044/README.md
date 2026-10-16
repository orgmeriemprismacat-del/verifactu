# UC-044 · Consulta i manteniment de relacions d'origen

**Vista vigent (reauditoria de main, 16/10/2026):** [SHAs, procedència, recorregut, dependències, regressions i NO-GO](02-reauditoria-main-d86dbe-2026-10-16.md).
**Contracte de la candidata:** [implementació de consulta, mapping WEB i recuperació](01-manteniment-mapping-web-2026-10-16.md).
**Estat:** CODIFICAT EN BRANCA #930; proves locals acotades; NO verificat a MySQL/HTTP/hosting ni desplegat. Cap tancament global acreditat.

- [Auditoria i procedència, amb addendes històriques](00-auditoria-consolidacio-2026-10-15.md).
- [Evidència d'execució local](../../05-proves-i-evidencies/UC-044/2026-10-16-maintenance-local.log).
- [Contracte grup↔document WEB](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md).

UC-044 permet a l'operador autoritzat consultar les relacions SIF i mantenir el **vincle documental WEB** amb motiu, preview, confirmació i historial. No és un editor de la factura emesa, una assignació d'euros per matrícula ni una autorització de descàrrega per a un alumne.

Els vincles WEB absents continuen corresponent al writer/outbox integrat de #838. Els errors de font fiscal real es classifiquen amb UC-074; la conciliació de lots i les projeccions del resum llegat són UC-053/082 i UC-047. No es reimplementen aquests fronts.
