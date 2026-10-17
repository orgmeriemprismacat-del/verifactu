# UC-036 · Generar / consultar PDF, QR o XML

**Estat de la revisió del 15/10/2026:** auditoria sobre `main` `6f72def5b5b638e0582733a174190da7717bd9c6`, amb una correcció limitada en branca. **PARCIAL / NO-GO funcional i operatiu**; documentar o publicar una PR no equival a acabar la UC.

- [Auditoria contrastada i consolidació](01-auditoria-i-consolidacio-2026-10-15.md): versions, flux real, classificació main/codi-drive/original, excepcions, decisions, dependències, proves i entorns.
- [Evidència de regressió PHP pura](02-evidencia-proves-pures-2026-10-15.md): què s'ha executat i què no.

## Fronteres

- **UC-036:** estat, generació/consulta de metadades i identificació de l'artefacte documental.
- **UC-078 / UC-055:** job, renderer, custòdia, reintents, recuperació i incidències.
- **UC-080:** autenticació, autorització FULL, bytes immutables i auditoria d'accés.
- **UC-007:** consulta de la factura i metadades; **UC-001/004/005:** emissió/rectificació, no modificades per aquesta auditoria; **UC-009:** transport AEAT, independent de l'XML de factura electrònica.
- **UC-049:** enviament de comunicacions, no acreditat com a part executable automàtica d'aquest recorregut.

No revalidem en bloc l'històric: [fitxa UC-036](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md) i [UML UC-036](../../../documentacio-pendent-validacio/07-uml-integrat/uc-036-generar-consultar-documents.md) continuen consultables com a antecedents. Les afirmacions de «generador/worker/endpoint no existeixen» queden **SUPERADES PER** la implementació contrastada a `main` descrita a l'auditoria. No implica que XML/QR independents estiguin implementats.
