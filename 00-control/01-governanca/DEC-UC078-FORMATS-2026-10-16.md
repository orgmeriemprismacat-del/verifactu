# DEC-UC078-FORMATS-2026-10-16-01 · PDF amb QR com a document del destinatari

- **Estat:** ACORDADA.
- **Data i aprovació:** 16/10/2026, Meriem selecciona explícitament «PDF amb QR» en la pregunta «Quins documents ha de poder obtenir el destinatari dins del UC-078?», durant la continuació de la implementació.
- **Abast:** UC-078; document fiscal destinat al receptor, generació, custòdia i descàrrega.
- **Regla:** completar PDF amb QR fiscal incorporat. L'XML continua sent el de comunicació dels registres a AEAT, pel seu transport existent.
- **Fora de l'abast aprovat d'aquesta implementació:** factura XML independent per al destinatari (inclòs Facturae) i PNG QR independent descarregable. Cap consumidor XML/QR s'activa per aquesta decisió. Això no elimina ni migra files històriques de document_job o factura_documents.
- **Alternatives no escollides:** ampliar ara el lliurament a factura XML o a PNG QR separat. No és una aprovació de formats ni de la seva fiscalitat.
- **Motiu:** concretar el lliurament necessari, sense confondre XML AEAT amb factura electrònica de destinatari ni exigir un artefacte QR separat del PDF.
- **Regles preservades:** DEC-DOC-PDF-2026-10-12-01 (job atòmic), DEC-DOC-RETRY-2026-10-12-01 (bytes originals), DEC-DOC-2026-10-12-01 (lectura òptica del PDF final), HMAC/ACL/custòdia immutable.
- **SUPERADA PER aquesta decisió:** la qualificació als dossiers UC-078 anteriors de «decidir XML/QR independents» com a bloqueig de tancament del lliurament ara acordat. Els antecedents es preserven; no es declara resolta una funcionalitat independent que no s'ha implementat.
- **Lliurament:** documentat a #928; PDF/QR implementat a main amb correccions candidates #928/#977/#876/#921/#923. Proves locals i d'entorn es qualifiquen per separat. No autoritza merge, desplegament, FTP, flags, migracions ni proves de crash ajornades.
- **Traçabilitat:** PR #928, dossier UC-078 i continuació tècnica del 16/10/2026.
