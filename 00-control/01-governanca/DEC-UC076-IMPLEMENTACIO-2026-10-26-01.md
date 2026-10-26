# DEC-UC076-IMPLEMENTACIO-2026-10-26-01 — executar la implementació UC-076

- **Estat:** ACORDADA pel que fa a l'encàrrec d'implementar; cap aprovació nova de causes fiscals o activació.
- **Origen:** instrucció expressa de la responsable en aquest xat el 26/10/2026: «hauries de realitzar la implementació del cas uc-076».
- **Abast:** completar el recorregut backend UC-076 reutilitzant UC-074 i el motor de registres existent. Es mantenen totes les prohibicions de merge, desplegament, FTP, migracions i flags.
- **Regla fiscal conservada:** política canònica de correccions de 10/10/2026. El registre corrector manté la mateixa identitat de factura; no modifica la factura emesa ni produeix diners.
- **Materialització tècnica revalidada:** reconstruir els camps de registre amb `FiscalMapper` a partir del `fiscal_snapshot` immutable, verificat i vinculat a l'ALTA original. Aquesta font ja existeix al writer canònic `InvoiceRepository`; no s'inventa una taula, perfil mutable o corrector fiscal del navegador.
- **Variant implementada:** correcció del registre perquè reflecteixi la factura immutable correcta. Si és errònia la factura o el snapshot mateix, aquesta font no ho corregeix: retornar conflicte/revisió al classificador UC-074, que decidirà el tractament corresponent.
- **Alternatives descartades:** segon executor de registres; acceptar `corrected_fields` des del canal; modificar l'original; afegir una migració; deixar únicament un verifier que retorni 503.
- **No competència:** continuació al front propietari #1316; incorporació dels tres commits propis de #1325 sense reescriure el seu contingut. #1325 queda administrativament substituïda quan es publiqui aquesta continuació. No es modifica el projector `InvoiceQueryService` de #1296 ni es duplica la pantalla comuna.
- **Traçabilitat:** [implementació, contracte i límits](../../documentacio/04-casos-us/UC-076/03-implementacio-reconstruccio-snapshot-2026-10-26.md), codi `de479894352dc6b3d0e8036d987b1a198352bb9b`.
- **Proves:** 22 casos SQL amb SQLite en memòria, 32 comprovacions prèvies, 7 runners UC-074 i 5 de consumidors compartits; tots PASS. No són MySQL ni HTTP real.
- **Pendent de decisió/configuració:** causes admeses, permisos/identificadors reals de rol, habilitació i validació fiscal d'entorn. Les llistes i flags es mantenen buits/OFF per defecte. Cap causa sintètica de test és política de producció.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT segons el perímetre anterior;
MAIN, verificació d'entorn i desplegament continuen separats. L'encàrrec no
aprova una segona via per corregir dades d'una factura emesa ni permet classificar
qualsevol causa com a subsanació.
