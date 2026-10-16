# DEC-UC087-DADES-FACTURACIO-2026-10-16-01 · Dades del receptor i país per defecte

**Data:** 2026-10-16. **Estat:** ACORDADA PARCIALMENT (dades i valor inicial); classificació fiscal d'identificadors estrangers, política de documents admissibles i nous camps no aprovats encara. **Font d'aprovació:** declaració directa de la responsable durant la revisió d'UC-087: «les dades que necessitem de facturació: dni, nom fiscal, direcció, població, provincia i estat fiscal. Per defecte, l'estat fiscal és espanya». La pregunta «no necessitem més no?» **no constitueix aprovació** de nous camps suggerits.

## Regla funcional expressament confirmada

El perfil de facturació del **receptor fiscal real** recull:
1. Identificació, denominada «DNI» al formulari existent (identificador fiscal del receptor, que no es pot tractar sempre com un NIF espanyol).
2. Nom fiscal o raó social.
3. Direcció/adreça de facturació.
4. Població.
5. Província.
6. Estat/país fiscal: **Espanya per defecte** en la captura inicial, modificable quan el receptor declara un altre país.

**Aclariment determinant:** preseleccionar Espanya en un formulari nou és el comportament volgut, **no un defecte**. Aquest valor no prova, per si sol, que un document sigui espanyol o que una identitat estrangera s'hagi validat. No sobreescriure el país declarat ni utilitzar una dada implícita per dissimular incoherències reals. La comprovació del subjecte real (participant ≠ pagador ≠ receptor fiscal) es manté.

## Diferenciar dades fiscals del receptor i camps operatius

- **Codi postal:** es recomana conservar-lo com a part de l'adreça estructurada, especialment per a domicilis espanyols; està present al runtime, però **la seva incorporació explícita a la llista de camps aprovada resta pendent de confirmació**. L'aplicació gratuïta VERI*FACTU de l'AEAT indica que «Província» i «Codi postal» no són obligatoris quan el país del domicili no és Espanya.
- **Tipus d'identificador estranger:** és un requisit de representació tècnica segons el tipus de document per a l'AEAT (NIF o altra identificació). No s'ha aprovat un nou camp visible de captura universal ni una matriu per país: determinar-ho al contracte d'integració i només demanar-ho quan sigui necessari.
- **Correu electrònic:** es pot necessitar per a avisos o lliurament del PDF, però no és un camp general obligatori del contingut fiscal d'una factura completa. No eliminar cap requisit operatiu del codi sense auditar-lo.
- **Número/sèrie, dates, línies, impostos, imports i emissor:** els resol el procés de factura del SIF, no són camps extra del perfil del receptor.

**Base normativa consultada:** article 6 del RD 1619/2012 (BOE, https://www.boe.es/eli/es/rd/2012/11/30/1619/ ) i «Emisión de facturas», aplicació gratuïta VERI*FACTU AEAT (https://sede.agenciatributaria.gob.es/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/aplicacion-gratuita-verifactu-aeat/emision-facturas.html). Aquesta decisió interna no substitueix l'assessorament fiscal per una operació internacional.

## Impacte sobre l'auditoria, alternatives i dependències

**SUPERADA PARCIALMENT** qualsevol interpretació de l'auditoria inicial d'UC-087 que qualifiqui el mer valor inicial `ES` de defecte. **No queda superada** la necessitat de preservar un país estranger declarat, distingir NIF d'altres identificadors, garantir un receptor fiscal no ambigu i congelar les dades abans d'emetre. Rebutjat inferir que «DNI» de participant equival sempre a identificació fiscal del pagador o de l'empresa receptora.

Al tall `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`, `LegacyCourseInvoicePayloadBuilder::billing()` i `InvoiceRepository` tenen fallback `ES`. `InvoicePayloadValidator` comprova presència de nom/NIF, no país/tipus. `LegacyCourseInvoicePayloadBuilder::confirmedBilling()` exigeix `cp` i `email` en la confirmació UC-014; aquests requisits operatius actuals no són, per això sol, obligacions fiscals generals. Cal verificar l'entrada signada, notificacions i consumidors abans de tocar-ne cap.

**Traça:** [UC-087, dossier d'auditoria](../../../documentacio/04-casos-us/UC-087/00-auditoria-frontera-receptor-estranger-2026-10-16.md); PR #942 (documentació en branca). Relacions UC-069 (confirmació), UC-074/093 (correcció després d'emetre); no encavalcar PR #856.

**Lliurament:** DOCUMENTAT EN BRANCA; IMPLEMENTACIÓ nova: NO; proves automàtiques: NO EXECUTADES; entorn/hosting: NO VERIFICAT; DESPLEGAT: NO. Cap migració, flag, desplegament o fusió autoritzat.
