# DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01

Data: 27/12/2026. Acord de Meriem: acabar reassignacions lliures de l'entitat USOC, noves factures USOC des de FAC-044 i traspassos conjunts de diversos alumnes; integrar main en mode transitori, sense activar cap flag.

## Implementació parcial i invariants

- Nou propietari `StudentWalletMultiOriginTransfer`: destí únic, de dos a deu orígens seleccionats per matrícula i document, abast WEB comprovat individualment; mateixa concessió FAC044 i abast econòmic complet. Les famílies comercials, les arrels físiques entre orígens i les factures d'origen han de ser disjuntes. Es valida la capacitat acumulada de cada factura de destí i el preu pendent global. No es pot gastar una mateixa correcció o reclamar el mateix destí fiscal V2 des de dos orígens.
- Es reutilitzen els escriptors segellats existents, amb UUID fill determinista, transacció SIF i savepoint únics, bitàcola immutable del pare i una projecció WEB conjunta. El fill no té recuperació independent. La recuperació valida tots els fills i l'ACK original, inclosos els consums posteriors. Un error en qualsevol fill impedeix el commit conjunt.
- `draft_wallet_multi_origin` és només proposta; el signant fiscal independent ha de publicar al directori privat d'autoritzacions existent el fitxer `multi-transfer-<request_id>.json` amb `payload` (base64 JSON) i `signature` (base64 signatura SHA-256). El JSON signat conté exactament `schema: FAC044_MULTI_ORIGIN_APPROVAL_V1`, `request_id`, `actor_id`, `destination` (matrícula int) i `children` (mapa per ID d'origen de les autoritzacions natives V1/V2 completes, inclòs el UUID fill de la proposta). La validesa, consentiment, abast, lots i cobertura es revaliden abans del commit. No es publica ni es genera una firma des de l'aplicació; no s'emeten noves F1/rectificatives dins de la transacció monetària.
- Consulta alumne → Gestió de diners incorpora proposta, revisió, confirmació i recuperació del traspàs conjunt; mostra imports i romanents per origen.
- `Fac044UsocEntityInvoice` incorpora previsualització, confirmació i recuperació de F1 de l'entitat USOC amb el propietari de factura manual natiu UC086 (`ManualWorkspaceSpecialistCommand` → `UsocEntityInvoiceService`). Només finançament d'entitat amb pagament de l'alumne acreditat i obligació fiscal pendent. No accepta import, factura, cas o cobrament inventats. Es preserven els rols natius reals (sense elevar les concessions FAC044), els gates existents, la selecció explícita del destinatari del correu i el vincle immutable del comandament al cas.
- La comprovació de F1 d'alumne USOC exclou només la factura de l'entitat vinculada pel cas natiu i la relació USOC_ENTITY exacta, no altres documents amb una línia INSCRIPCIO.

## Proves i límits

- PHP WASM: sintaxi dels PHP canviats; StudentWalletDirectTransfer SQLite 199 comprovacions; multi-origen 20; entrada UC086 13; Node --check del JS. No són execucions de moviments monetaris o emissió fiscal en MySQL.
- Pendent: propietari monetari de reassignació lliure de l'entitat USOC (compte de factura, crèdits i compensacions no atribuïbles al saldo d'alumne), nova F1 d'alumne USOC sense rebut natiu preexistent i reassignació automàtica de la quota d'entitat a partir de la rectificativa; orígens dins d'una mateixa família comercial/arrel física i preparació fiscal V3 coordinada multiorigen. No es declara paritat funcional ni GO.
- No s'ha modificat cap flag, runtime-secrets, migració o desplegament; no s'ha executat cap operació física a DEV/PRE/PROD. MySQL, ACL HTTP, QA visual, comprovació de correus i execució física continuen NV.

**SUPERADA PARCIALMENT** la disjunció absoluta d'arrel/família/factura per [DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01](DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01.md), només per lots i línies de membres acreditats; es mantenen tots els altres límits i pendents.
