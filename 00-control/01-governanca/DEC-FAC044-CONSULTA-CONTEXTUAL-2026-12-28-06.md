# DEC-FAC044-CONSULTA-CONTEXTUAL-2026-12-28-06

## Sol·licitud i abast

28/12/2026. Meriem demana solucionar el bloqueig de la revisió real de FAC-044 abans de la demostració del 29/12, en mode transitori, cap flag activat, cap simulació. Continuació de les decisions -03, -04 i -05; no reemplaça els controls d'escriptura.

## Observació i decisió

A DEV es veien quatre expedients QA només de consulta i la pàgina informava `invoiceQuery=0`, `invoiceDocument=0`, `invoiceEntry=0`, tot i disponibilitat general de reconciliació i registre. Els expedients no tenien permisos de gestió/decisió. El tall general UC001/UC007 i l'ACL dels expedients són causes independents. No es converteixen mostres en fets econòmics ni es pressuposa una baixa, duplicat o excés per l'existència d'un CHARGE.

- FAC044 conserva el visor UC007 quan el seu preflight és READY. Si no ho és, oferim únicament la consulta contextual DEV de matrícula del canal UC042 ja existent (mateixes configuracions i transport PAY, triple ACL READ FAC044/Consulta alumne/factures, origen i CSRF de lectura propi).
- El servidor torna a consultar els expedients visibles: UUID, versió, índex documental, una única matrícula i DNI exactes. WEB abans i després, resposta SIF FULL SELECTED_DOCUMENTS, número i tipus exactes i relació fiscal real per línia/relació resolta. Rebuig d'absència o ambigüitat. Només es retornen línies directes de la matrícula, metadades limitades i total del document; no es dedueix saldo ni s'exposa cap ruta privada. No hi ha reintent contextual en cas de denegació UC007.
- PDF READY/ARCHIVED només pel canal UC080 independent si està preparat; sense generar PDF, obrir flags, modificar pins, relaxar ACL o executar pagaments/rectificatives.
- Diagnòstics acotats de configuració; la pantalla explica que les incorporacions històriques no són requisit per a expedients natius ordinaris.

## Verificació

Lint PHP WASM de cinc fitxers, Node --check i 16 assercions focalitzades PASS. No hi ha connexió PHP/MySQL/FTP a DEV des de les proves de codi. La nova ruta no s'ha verificat físicament a DEV; cap operació bancària ni expedient creat. Es manté pendent la creació real dels 15 expedients mitjançant les accions natives, amb fets legítims i saldo disponible. Casos multimarícula, arrels històriques complexes i devolucions conjuntes amb diversos titulars no coberts pel fallback contextual.

[Desplegament i verificació](../../documentacio/07-operacio-i-desplegaments/FAC044-CONSULTA-CONTEXTUAL-DEV-2026-12-28.md).
