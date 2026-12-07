# DEC-UC087-DADES-FACTURACIO-2026-10-16-01 · Dades del receptor i país per defecte

> **ADDENDA D'INTEGRACIÓ (18/10/2026 · VIGENT):** el nucli pur UC-087 #1063 i la decisió #1065 ja eren a main; els cinc fitxers fiscals centrals `FiscalMapper`, `InvoicePayloadValidator`, `FiscalSnapshotFactory`, `RegistrationSnapshot` i `FiscalTextXmlGuard` **també són a main per [#1146](https://github.com/orgmeriemprismacat-del/verifactu/pull/1146)**, merge `f6bb6fc926494f4ce4bb77bff9c37a749f186116`. **SUPERADA PARCIALMENT** la fotografia inferior «mappers/guards només a #942», no la regla funcional ni els bloquejos de fiscalitat internacional. #942 ha estat **TANCADA SENSE MERGE** després de verificar **13/15 blobs PHP idèntics i 2 adaptats només pel fallback UTF-8 UC069**; #945 captura PAY, #928 PDF, #880 rectificatives i #856 multireceptor continuen sense promoció global. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` **OFF per defecte**; cens NIF, tipus 07, CP no-ES i elegibilitat internacional **PENDENT VALIDACIÓ FISCAL**. **NO EXECUTAT / ajornat:** proves nadiues completes, MySQL/AEAT/HTTP/Redsys/PDF/SMTP/entorns; cap deploy, DDL, FTP o flag autoritzat.

> **Estat d'integració a main (17/10/2026):** nucli pur del guard UC-087, catàleg AEAT, XML i diagnòstic NIF promoguts per #1063 a main; els mappers i comprovacions integrades #942 i els formularis #945 segueixen en branca. IDOtro continua OFF, sense validació fiscal de classificació estrangera, tipus 07 o NIF censal.


> **Revalidació tècnica posterior 16/10/2026:** [contracte 01 NIF/IDOtro](../../documentacio/04-casos-us/UC-087/01-contracte-identificacio-nif-idotro-2026-10-16.md) **SUPERADA PARCIALMENT** la versió inicial del guard que rebutjava qualsevol país no-ES. El país fiscal no és el tipus de document: s'ha implementat en branca el mapatge tècnic pur `NIF`/ `IDOtro`; la via `IDOtro` encara té el flag OFF i **NO està fiscalment aprovada ni activada**. Els confirmadors PAY/SIF han quedat reservats a UC-128/#945 (sense codi competidor en #942). Codi pur del guard: 22/22 PASS local; prova mapper/XSD en checkout complet NO EXECUTADA.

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

## Desenvolupament defensiu (sense aprovar una nova política fiscal)

L'auditoria de `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1` acredita una incompatibilitat: els confirmadors fiscals PAY/SIF acceptaven identificadors de 5 a 20 caràcters, però el mapper oficial AEAT únicament emet `Destinatarios.IDDestinatario.NIF` i exigeix nou caràcters. No classifica documents estrangers amb `IDOtro/IDType`.

La PR #942 introdueix el guard pur `FiscalRecipientIdentificationBoundary`, usat abans de la intenció PAY/SIF, al validador de factura i abans de congelar i registrar l'AEAT. Manté `ES` per defecte si falta el país; mai sobreescriu un país declarat. Si és no-ES, bloqueja temporalment la **via protegida de facturació/cobrament** fins que hi hagi classificació fiscal aprovada. **És un límit d'implementació provisional, NO una exclusió funcional aprovada de residents estrangers**: un resident a França amb NIF espanyol legítim podria resultar blocat, perquè avui no hi ha dada autoritativa del tipus de document. No s'infereix mai que una residència estrangera implica tenir un document estranger.

**Límit addicional:** un document estranger alfanumèric de nou caràcters amb el país deixat al valor inicial ES pot superar el filtre de forma. Aquest control tampoc valida la lletra de control ni acredita la identitat fiscal.

Aquest guard no implementa el suport a receptors estrangers. El disseny de `NIF` espanyol amb residència exterior versus `IDOtro`, el valor del tipus documental i el contracte de dades estan **PENDENTS DE DECISIÓ / VALIDACIÓ FISCAL**. Les factures i els intents Redsys existents són immutables, i els pagaments ja realitzats es concilien separadament; cap devolució fictícia.

**Proves**: test pur del guard i lint PHP 8.4.24 **13/13 PASS**, byte a byte amb blob de Git `10263056decb6caf5126380fd0925bafe211be2d`. Runner integrat sense executar. El workflow #38830609691, job #116748277700, conclou `failure` però sense cap `step` executat: incidència CI, **NO EXECUTAT** el PHP. MySQL, HTTP, Redsys, PDF, AEAT, SMTP, PRE i PROD continuen NO EXECUTATS.

**Traça:** [Dossier UC-087](../../documentacio/04-casos-us/UC-087/00-auditoria-frontera-receptor-estranger-2026-10-16.md), [evidència parcial](../../documentacio/05-proves-i-evidencies/UC-087/2026-10-16-frontera-identificacio-no-db.md), [PR #942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942). No tocar fronts #944 (UC-069), #945 (UC-128), #856 (F-01). Correccions postemissió UC-074/093.

**Estat:** documentat i **codi defensiu en branca**, no integrat. Sense merge, desplegament, flags, BD ni FTP. UC-087 NO ACABADA.
