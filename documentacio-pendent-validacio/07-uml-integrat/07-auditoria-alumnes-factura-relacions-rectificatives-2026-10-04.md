# /alumnes/factura/ · auditoria SIF, relacions i rectificatives — 2026-10-04

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base auditada:** `main`  
**Branca de correcció:** `audit/alumnes-factura-sif-relations-2026-10-04`  
**UC principals contrastats:** UC-007, UC-004, UC-005, UC-074, UC-080.  
**Relacionats:** UC-016, UC-042, UC-044, UC-055, UC-078, UC-011.

## 1. Criteri de tancament

- **DOCUMENTAT**: hi ha contracte funcional, UML o decisió explícita al repositori.
- **IMPLEMENTAT**: existeix codi executable a la branca.
- **VERIFICAT**: hi ha contrast estàtic i/o prova automatitzada que acredita el comportament.
- **PENDENT**: requereix CI del head final, preproducció, storage/certificat/configuració real, E2E o una política de canal encara no implementada.

La pantalla final es tracta com una **consulta SIF principalment de només lectura**. No és propietària d'emissió, rectificació, anul·lació, cobrament ni regeneració fiscal.

## 2. Troballa crítica: rectificativa → inscripció original

### Abans

`ManualRectificationPayloadBuilder` crea una relació directa:

- `SOURCE_TYPE=RECTIFICATIVA`;
- `SOURCE_ID=<ID intern factura original>`;
- `RELATION_TYPE=RECTIFIES`.

`factura_rectificacio` conserva la relació UUID original ↔ rectificativa.

En canvi, `InvoiceReadRepository::search()` només cercava `fact_rels` de la **mateixa factura**. Per tant:

1. la factura original apareixia en cercar `INSCRIPCIO/<ID_INSC>`;
2. el detall de l'original podia mostrar la rectificativa per `factura_rectificacio`;
3. però la rectificativa **no apareixia necessàriament** en la consulta econòmica de l'alumne perquè no tenia una fila `INSCRIPCIO` pròpia.

Això incomplia el requisit de navegació i consulta simètrica.

### Decisió aplicada

No es dupliquen físicament les relacions d'origen a cada rectificativa.

`fact_rels` conserva les relacions documentals directes i `factura_rectificacio` continua sent el vincle fiscal canònic. El read model resol les relacions efectives de la rectificativa a través de l'original:

`rectificativa -> factura_rectificacio -> original -> fact_rels`.

Això té dos avantatges:

- cobreix rectificatives **ja existents**, no només les futures;
- evita desnormalitzar i duplicar relacions `INSCRIPCIO`, `IDPAG`, `DS_ORDER` o `FACTURA_RELACIONADA`.

S'afegeix `InvoiceReadRepository::findResolvedRelations()` amb `RELATION_RESOLUTION=DIRECT|RECTIFIED_ORIGIN`.

La cerca per `SOURCE_TYPE/SOURCE_ID` i per `FACTURA_RELACIONADA` també resol la rectificativa a través de l'original.

## 3. Visibilitat d'empresa/grup

`VISIBLE_ALUMNE` és un senyal de relació, no una autorització universal.

Els builders de grup creen relacions de participants amb `VISIBLE_ALUMNE=0`. Per això el vincle tècnic `RECTIFIES` no pot concedir visibilitat per si mateix.

**Canvi aplicat:** `ManualRectificationPayloadBuilder` passa `visible_alumne` del vincle `RECTIFIES` de `1` a `0`.

La consulta resol després les relacions de l'original i conserva el seu `VISIBLE_ALUMNE=0/1`.

**Límit actual:** el pont intern de la intranet resol `FULL/MINIMAL` per rol autenticat i és adequat per operador intern. La política final de consulta directa d'alumne/empresa per objecte, receptor, representació i `ID_INSC` continua corresponent als canals externs/UC-102/126 i no queda certificada per aquesta auditoria.

## 4. Read model final de factura

`InvoiceQueryService`/UI projecten o mostren:

- factura normal;
- factura emesa abans de cobrament (`EMESA_ABANS_COBRAMENT`);
- factura rectificativa;
- factura original rectificada;
- factura històrica no VERI*FACTU (`HISTORICAL` / `NO_VERIFACTU` / migració);
- receptor i imports del snapshot immutable;
- `ESTAT_FACTURA`;
- `ESTAT_COBRAMENT`;
- `ESTAT_AEAT` de factura i últim registre, inclosa divergència;
- `payment_transaction` + `payment_allocation`;
- relacions SIF directes i resoltes;
- relació original ↔ rectificatives;
- documents PDF/QR/XML disponibles a `factura_documents`;
- jobs documentals pendents en projecció FULL.

S'afegeixen flags explícits de lectura:

- `is_before_payment`;
- `is_rectificative`;
- `is_rectified_original`;
- `is_historical`.

## 5. Navegació original ↔ rectificatives

El backend ja retornava `factura_rectificacio` en ambdues direccions, però la UI només mostrava text.

**Canvi aplicat:** el detall SIF mostra la família original ↔ rectificatives i permet obrir l'altre UUID des del mateix modal, sempre passant de nou per `view` i la política d'autorització.

No s'utilitza `FACTURA_RELACIONADA` com a identitat fiscal de la família; és només una referència llegada/històrica.

## 6. Pantalla /alumnes/factura/ com a consulta

### SIF

- `alumnes-factura.php` carrega una única implementació canònica.
- la UI mostra explícitament `SIF · només lectura`;
- es mostren classificació, relacions, pagaments, estats, documents i navegació entre factures relacionades;
- no hi ha edició directa ni anul·lació legacy; l'única acció fiscal excepcional és UC-005, separada de la lectura i condicionada a feature flag, CSRF, autorització, decisió UC-74 executable, preview i confirmació per fingerprint.

### Fallback llegat

El fallback continua sent necessari mentre quedin factures no migrades.

**Canvi aplicat:**

- es retira de la llista el control d'anul·lació;
- el modal de detall retira controls d'edició/desament;
- es mantenen consulta, previsualització i descàrrega;
- la descàrrega legacy continua generant una representació temporal amb `marcaGenerada=false`, sense convertir una lectura en emissió.

El fitxer obsolet `js/alumnes-factura-sif.js` s'elimina perquè duplicava tota la consulta i ja no era carregat per la pàgina. La part funcional encara necessària d'UC-005 (`preview/confirm`) es migra al mòdul canònic `alumnes-factura.js`, sense reintroduir edició directa.

## 7. Documents i UC-080

El camí SIF de descàrrega queda separat de la consulta:

`alumnes/factura -> sifDocument.php -> API interna signada -> InvoiceDocumentAccessService -> PrivateDocumentStore`.

Controls acreditats en codi:

- POST;
- sessió/actor server-side;
- HMAC intern i anti-replay;
- autorització de factura/document;
- storage privat;
- `realpath` dins l'arrel privada;
- mida màxima;
- hash SHA-256 abans de servir;
- auditoria a `fiscal_document_access`;
- `Cache-Control: no-store`;
- `X-Content-Type-Options: nosniff`;
- filename sanititzat;
- PDF/XML/QR servits per tipus.

`InvoiceReadRepository` no exposa `PATH_FITXER` ni el hash intern a la UI. La integritat correspon a UC-080.

El fallback PDF llegat també usa directori temporal privat per petició, nom allowlisted, `realpath`, lectura en memòria i eliminació abans de respondre.

## 8. Contrast UC

| UC | DOCUMENTAT | IMPLEMENTAT | VERIFICAT | PENDENT |
| --- | --- | --- | --- | --- |
| UC-007 consulta factura | sí | sí | estàtic + tests existents + tests nous escrits | CI head + E2E preprod |
| UC-004 factura abans de cobrar | sí | sí parcial avançat | contracte/query contrastats | E2E i dependències ja declarades a la fitxa UC-004 |
| UC-005 rectificativa | sí | parcial | builder/servei/relació auditats; visibilitat fail-closed corregida | productor UC-074/E2E segons fitxa UC-005 |
| UC-074 classificació fiscal | sí | parcial | read model de decisió existeix | productor/classificació completa i preprod |
| UC-080 document fiscal | sí, amb fitxa antiga parcialment desalineada | sí en codi per intranet interna | proves existents de hash/path/auditoria | storage/config real + E2E |
| UC-044 fact_rels | sí | consulta parcial | resolució nova coberta per tests nous | manteniment/reparació auditable de relacions continua pendent |
| UC-016 grup/empresa | sí/parcial | builders grup existents | `VISIBLE_ALUMNE=0` contrastat | política externa per subjecte/receptor |
| UC-011 històriques | sí | importador existent + fallback | classificació de consulta coberta per test nou | migració/dades reals per entorn |

## 9. Proves afegides

### InvoiceQueryServiceTest

S'afegeix cobertura perquè:

1. una original amb `INSCRIPCIO=777` sigui cercable;
2. una rectificativa de la mateixa original també aparegui en la cerca per `INSCRIPCIO=777`;
3. el mateix passi amb `FACTURA_RELACIONADA`;
4. `relations` de la rectificativa continuï mostrant només el vincle directe `RECTIFIES`;
5. `resolved_relations` afegeixi l'origen de l'original amb `RECTIFIED_ORIGIN`;
6. `VISIBLE_ALUMNE=0` es conservi;
7. històriques i factures abans de cobrament es classifiquin explícitament.

### Contractes UI UC-007 / UC-005

Els contractes `RectificationIntranetProxyContractTest` i `IncidentPanelUiContractTest` passen a validar el mòdul canònic `alumnes-factura.js`, evitant dependències sobre el JS duplicat eliminat.

### Uc007IntranetBoundaryTest

S'afegeix cobertura estàtica perquè la pantalla:

- tingui títol de consulta;
- exposi les relacions resoltes;
- tingui navegació original ↔ rectificativa;
- no vinculi anul·lació legacy;
- no vinculi edició/desament legacy.

### ManualRectificationPayloadBuilderTest

S'afegeix l'assert que el vincle tècnic `RECTIFIES` és `VISIBLE_ALUMNE=0`.

## 10. Estat final de l'auditoria

### DOCUMENTAT

**Sí.** UC-007 ja definia consulta immutable, separació d'estats, pagaments, relacions, rectificatives i UC-080. UC-044 documenta especialment que `VISIBLE_ALUMNE` no és autorització universal i que les factures de grup no s'han d'exposar al participant per simple pertinença.

### IMPLEMENTAT

**Sí per la consulta interna SIF, amb les correccions d'aquesta branca.** La rectificativa queda resoluble des de la inscripció original, la UI mostra relacions i família fiscal, el fallback legacy queda funcionalment read-only i UC-005 queda com a acció fiscal separada/gated, no com a edició de factura.

### VERIFICAT

**Parcial.** Hi ha contrast estàtic exhaustiu, proves automatitzades prèvies al repositori i proves noves escrites. El resultat de CI del head d'aquesta branca s'ha de conservar com a evidència abans del merge.

### PENDENT

1. CI del head final.
2. E2E en preproducció amb BD SIF real.
3. Prova amb factura individual, factura abans de cobrament, rectificativa, històrica i grup/empresa.
4. Prova real PDF/QR/XML contra storage privat.
5. Validar canal extern alumne/empresa amb autorització per objecte; el scope intern per rol no és el contracte final d'un portal extern.
6. Manteniment/reparació auditable de `fact_rels` (UC-044) continua fora de l'abast de la consulta.
7. UC-005/074 conserven els pendents de producció/classificació ja declarats a les seves fitxes; aquesta auditoria no els dona per tancats.
