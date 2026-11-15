# DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 — Pantalla de creació manual

**Aprovació funcional:** responsable del projecte, conversa de novembre 2026. **Lliurament:** incremental en branca, no desplegat. **Validació fiscal i d'entorn:** pendent.

## Requisits aprovats
- Ruta /facturacio/factures/crear-factura-manual/, pantalla sencera, 4 passos (destinatari, conceptes/operació, revisió, emissió/resultat) amb l'estil de la Intranet, no una finestra modal.
- Cercar i seleccionar entitats d'intra_dev.entitats, amb responsable actiu d'entitats_resp com a CONTACTE i no com a destinatari fiscal. Permetre alta i edició des del procés; les dades específiques de factura poden ser una instantània confirmada independent de la fitxa. Validació explícita de nom fiscal, CIF, adreça, CP, població, província, país i identificació fiscal.
- Curs, pack, grup o factura independent; múltiples conceptes, unitats i imports. Exempció educativa E1 seleccionada per defecte però no imposada a operacions no educatives; altres tractaments fiscals han de passar validació i reflectir-se correctament al PDF.
- Si es vol una factura per inscripcions abans de cobrar, usar UC-004; si la factura està emesa i arriba un pagament posterior, usar «Passar pagaments» (UC-002/023; issue #1233); els fraccionaments segueixen DEC-FRAC-2026-10-11-01. No duplicar F1, CHARGE ni comunicacions.
- La Intranet no emet, numera ni custodia factures; només el SIF pot fer-ho via API autenticada, revalidant cobertura econòmica/receptor i idempotència. Previsualització sense reservar número fiscal ni PDF definitiu.
- Després d'emetre, factura i PDF originals, estats AEAT/PDF diferenciats i enviament voluntari al responsable o a gestio@prisma.cat. Còpia obligatòria a resguard.gestio@formacio.prisma.cat segons la política de l'entorn. Conservar les plantilles originals de CURS/PACK/GRUP, sense canviar-les.
- Redsys únicament amb DS_ORDER verificat, transferències amb referència bancària i revisió humana auditable; un checkbox no prova el pagament. No enviar correus ni emetre si manca evidència.

## Front d'implementació i barrera
Primer lliurament implementa navegació real, consulta d'entitats i composició/previsualització NO FISCAL sota sessió, ACL i CSRF; no reactiva les barreres hard-503 d'UC-004 ni d'UC-023. El pas ISSUE requereix un contracte SIF de resolució comercial/transferència i proves HTTP/MySQL8, amb conciliació de COMMIT incert. Igualment, les altes i edicions persistents d'entitat requereixen un writer INTRA separat del lector SELECT-only i verificació de l'esquema vigent. Cap concessió implícita de permisos.

## Alternatives descartades
- Reactivar l'antic generador de factura d'Intranet, o emetre pel navegador.
- Usar l'API genèrica issue.php directament amb imports/referències de l'operador per a CURS/PACK/GRUP.
- Inventar notificacions de pagament o canviar plantilles existents.
- Publicar la ruta fiscal en PRE/PROD sense acceptació.

## Traçabilitat
- Fiscals: UC-004, UC-023, UC-049, UC-058, UC-069, UC-078, UC-088.
- Cobraments posteriors: https://github.com/orgmeriemprismacat-del/verifactu/issues/1233
- Fraccionament: DECISIONS-FRACCIONAMENT-2026-10-11.md.
- Correus originals: PR #1754 i PR #1756, a preservar.

**DOCUMENTAT:** sí en branca. **IMPLEMENTAT:** en curs. **PROVAT:** només les suites que constin executades. **VERIFICAT/FTP/DESPLEGAT:** no.
