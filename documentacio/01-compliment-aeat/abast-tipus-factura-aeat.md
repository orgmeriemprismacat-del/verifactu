# Abast de tipus de factura AEAT — exclusió funcional de F3

**Decisió:** DEC-AEAT-F3-2026-10-04  
**Versió SIF afectada:** candidata 1.0.0  
**Estat:** ACORDADA — exclusió funcional documentada

## 1. Context normatiu

El catàleg tècnic de l'AEAT contempla, entre altres, el tipus de factura `F3`, corresponent a una factura expedida en substitució o canje de factures simplificades prèviament expedides i declarades. Aquest procediment no s'ha de confondre amb una factura rectificativa.

Fonts oficials de contrast:

- AEAT, aplicació gratuïta VERI*FACTU — classificació de la factura: https://sede.agenciatributaria.gob.es/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/aplicacion-gratuita-verifactu-aeat/emision-facturas.html
- AEAT, FAQ tècniques VERI*FACTU per a desenvolupadors: https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/FAQs-Desarrolladores.pdf
- Reglament de facturació, Reial decret 1619/2012.

## 2. Declaració d'abast de PrisMa

Associació PrisMa declara, per a l'abast funcional de la versió candidata `1.0.0`, que:

1. no ofereix als seus canals de venda, intranet ni processos interns un procediment per substituir o canviar factures simplificades ja expedides i declarades per una factura de tipus `F3`;
2. a data 2026-10-04, segons l'operativa de facturació coneguda i declarada per l'entitat, **no ha emès factures de tipus `F3`** ni identifica cap cas de negoci ordinari en què s'hagi d'emetre una factura `F3`;
3. en conseqüència, `F3` queda **fora de l'abast funcional declarat** del SIF PrisMa 1.0.0;
4. aquesta exclusió no implica que `F3` no existeixi al catàleg AEAT, ni permet afirmar que el motor implementa tot el catàleg de tipus de factura de l'AEAT.

Aquesta declaració d'abast recull la decisió funcional expressa de l'entitat sobre l'absència d'ús de `F3`. La frase anterior és una **declaració interna de l'operativa coneguda**, no una auditoria exhaustiva de tot l'històric comptable. Si es vol elevar l'afirmació a evidència d'auditoria, cal executar i conservar una consulta/reconciliació de l'històric que acrediti l'absència de registres `F3`.

## 3. Coherència amb el codi

El validador `sif/src/Service/InvoicePayloadValidator.php` admet actualment:

`F1`, `F2`, `R1`, `R2`, `R3`, `R4`, `R5`.

No admet `F3`. Per a la versió 1.0.0 aquesta absència es considera **intencionada i coherent amb l'abast funcional**, no un defecte de cobertura bloquejant.

Per tant:

- cap DTO, API, pantalla o orquestrador ha d'oferir `F3`;
- una petició amb `type=F3` ha de ser rebutjada mentre aquesta decisió continuï vigent;
- la documentació comercial, tècnica o de conformitat no ha d'afirmar “cobertura completa del catàleg AEAT”.

## 4. Tipus coberts per la versió candidata

| Tipus | Estat 1.0.0 | Observació |
| --- | --- | --- |
| F1 | En abast | Factura ordinària/completa segons el flux aplicable. |
| F2 | En abast tècnic | Factura simplificada quan el flux aplicable ho requereixi. |
| F3 | **Fora d'abast** | Substitució/canje de factures simplificades ja expedides/declarades. |
| R1 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R2 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R3 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R4 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R5 | En abast tècnic | Rectificativa de factura simplificada; no equival a F3. |

“En abast tècnic” no equival a “verificat en producció”: cada tipus continua sotmès a les proves, evidències i porta de release corresponents.

## 5. Condició per incorporar F3 en el futur

Si PrisMa decideix oferir en el futur la substitució/canje de factures simplificades, abans d'usar `F3` caldrà, com a mínim:

1. obrir una nova decisió de cobertura i associar-la a una versió del SIF;
2. modelar i conservar les factures simplificades substituïdes i les referències exigides;
3. ampliar el mapper fiscal i la generació XML AEAT;
4. ampliar `InvoicePayloadValidator` i qualsevol DTO/API/pantalla afectats;
5. definir la semàntica d'imports i la prevenció de duplicitats fiscals;
6. afegir proves unitàries, integració, XML/XSD i prova real en l'entorn que correspongui;
7. actualitzar aquesta documentació, la matriu de cobertura i, si afecta la descripció funcional de la versió declarada, la declaració responsable;
8. superar la porta de release abans d'habilitar el procediment en producció.

Fins que aquests passos no s'hagin completat, `F3` continuarà rebutjat pel SIF PrisMa.


## 6. Relació amb rectificatives i subsanacions

La separació entre F3, factures rectificatives R1–R5, subsanacions de registre i anul·lacions queda fixada a [decisio-rectificatives-subsanacions-i-recuperacio.md](decisio-rectificatives-subsanacions-i-recuperacio.md). F3 no s'utilitza com a via de correcció d'una factura ni d'un registre AEAT.


## 6. Evidència reproduïble de l'absència de F3

La verificació de dades es realitza amb `sif/scripts/audit-f3-scope.php`, que consulta en mode només lectura la distribució de `factura.TIPUS_FACTURA`. El tancament probatori de l'absència històrica requereix executar-lo sobre la BD autoritativa o una còpia completa i controlada i conservar el JSON amb `f3_count = 0` i `f3_absent = true`.

Vegeu `documentacio/09-evidencies/AEAT-F3/README.md`.
