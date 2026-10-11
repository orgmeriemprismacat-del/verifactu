# PENDENT — migració i consulta de factures històriques NO VERI*FACTU (WEB/gestio → SIF)

**Data:** 11/10/2026  
**Estat:** PENDENT / NO IMPLEMENTAT / NO-GO en DEV, PRE i PROD.  
**Abast d'aquesta PR #558:** documentar el requisit i la separació de responsabilitats; **no** migrar dades, **no** activar nous serveis, **no** modificar la base de dades SIF.

## 1. Objectiu i semàntica

Conservar i consultar des del nou sistema l'històric de factures **emeses abans del tall al SIF VERI*FACTU**, sense perdre la vinculació a inscripcions, grups de facturació, rectificatives o documents originals.

**Classificació funcional obligatòria proposada: `LEGACY_NO_VERIFACTU`**. És un valor **pendent d'implementar al model destí**, no un camp existent avui. Cal diferenciar de manera inequívoca:

1. **Factura històrica existent** importada/consultada: document antic, amb emissió ja produïda, **NO VERI*FACTU per la importació**; preservar data i número originals i estat de verificació de l'origen. No executar `issueInvoice`, no reservar números de la sèrie fiscal nova, no generar nous registres de facturació, QR ni hash de cadena fiscal pel simple trasllat documental, i **no enviar automàticament res a l'AEAT**.
2. **Factura nova SIF** emesa pel flux fiscal ordinari: sotmesa a les regles del seu règim i als controls d'emissió/cua tributària.
3. **Rectificació nova d'una factura històrica**: cas diferent de migrar l'històric. Cal resolució fiscal i funcional específica abans d'implementar el flux; no etiquetar la nova rectificativa com a històrica per evitar controls. Igualment, "no VERI*FACTU" no vol dir que l'original mai no tingués altres obligacions tributàries.

La classificació és una declaració de **procedència i tractament de la migració**, no una certificació automàtica sobre la validesa tributària de cada factura antiga. La política final s'ha de revisar amb la normativa aplicable abans de desplegar.

## 2. Fonts d'origen: no confondre `facts_rels` antiga amb `fact_rels` nova

| Font | Contingut/funció | Política |
| --- | --- | --- |
| `gestio.factures` (PROD llegat) | Capçaleres i numeració, data, destinatari, conceptes, import, forma de pagament històrica | Inventari i lectura/ETL amb integritat; no reemetre |
| `gestio.facts_rels` (PROD llegat) | Relacions antigues entre factures i agrupacions/inscripcions; confirmar camps reals | Inventariar i reconstruir atribució, sense esborrar-la |
| `gestio.inscripcions` / futur `web.inscripcions` | `ID`, `FACTURA_RELACIONADA`, altres referències de matrícula | Correlació de grup i inscripcions després d'ETL validat |
| **nova** `web.fact_rels` (candidat PR #558) | **Projecció** `FACTURA_RELACIONADA` → `SIF_UUID_FACTURA`, una fila per grup i document | **No és l'origen històric**; no inventar UUID ni poblar-la sense representació verificable al SIF |
| `sif.fact_rels` (SIF existent) | Relació granular `UUID_FACTURA` / `SOURCE_TYPE` / `SOURCE_ID` i línia | Només per documents representats legítimament al SIF, amb claus coherents |

**Nota:** `gestio_dev.factures` és un esquema de prova; el candidat `gestio_dev` no crea `facts_rels` històrica. No assumir que té dades de producció. Tampoc assumir que tots els números `FACTURA_RELACIONADA` són únics entre anys/entitats. Identificar el domini de clau real abans de crear enllaços.

## 3. Possibles taules SIF implicades — model definitiu PENDENT

- `sif.factura` i `sif.factura_linia`: les taules existents són del **flux d'emissió fiscal** i requereixen `ESTAT_AEAT`, `IDEMPOTENCY_KEY`, numeració de sèrie i altres dades. **No fer INSERT directes d'històric** ni simular `ESTAT_AEAT='PENDING'` o `ISSUED` sense definir un mode d'arxiu compatible.
- `sif.fact_rels`: és canònica per matrícula/línia; definir si ha d'enllaçar només documents fiscals nous o també identitats d'arxiu, en funció del disseny de destí.
- `sif.factura_rectificacio`: conservar les relacions de rectificació **antigues** quan es puguin acreditar, sense inventar modalitat fiscal o canviar l'històric.
- `sif.factura_documents` o un catàleg d'arxiu privat a dissenyar: conservar PDF/XML originals, identificador i hash de custòdia, diferenciant **hash documental de custòdia** de l'encadenament fiscal VERI*FACTU.
- `sif.payment_transaction` / `payment_allocation`: **no crear moviments de diners ficticis** des del camp antic `forma_pagament` o `data_pagament`. Reconstruir només moviments acreditats i traçables, amb marca d'origen i conciliació; si no, mantenir estat històric desconegut/pendent.
- **Alternativa preferent per estudiar:** arxiu històric SIF separat de l'emissor (p. ex. catàleg de factures i relacions `LEGACY_NO_VERIFACTU`), amb API de consulta unificada i prohibició d'accions fiscals. **Nom i DDL pendents**, no crear aquesta taula ara.

Les claus UUID d'arxiu, si s'introdueixen, han de tenir semàntica i espai de noms inequívocs: mai prendre-les com a prova que l'original va ser emès pel SIF. Revisar també si la nova `web.fact_rels` pot representar correctament aquesta categoria sense trencar el seu contracte actual de **factura ja emesa/confirmada pel SIF**.

## 4. Mapa de dades que s'ha de preparar

- Identitat original: BD d'origen, taula, PK, sèrie, exercici, número complet, entitat, data d'emissió, tipologia, idioma/tipus document, E_FACT; conservar-ne l'original i registre de procedència.
- Dades de capçalera/línies: destinatari, CIF/NIF, conceptes, descomptes, base, quota i total quan realment existeixin; **no inferir IVA/exempció** d'un import únic sense evidència.
- Vincles: `FACTURA_RELACIONADA`, `ANY`, `ENTITAT`, ID d'inscripció, possibles canvis de curs, agrupacions i factura rectificada, amb cardinalitats N:N quan correspongui.
- Estat de pagament: rebut, retornat, reassignat, pendent o desconegut; imports i extractes comprovats, separats de la rectificació fiscal.
- Documents: PDF/XML efectivament conservats, origen, integritat, ruta privada, checksum de custòdia, data de càrrega i permisos.
- Auditoria i deduplicació: clau estable composta de l'origen + PK/sèrie-any-número/entitat, batch, estat, hash del registre importat, recompte d'intents i errors. Una importació repetida no pot duplicar documents ni moviments.
- Registre de cobertura: enllaços no trobats, factures sense línies, factures de grup parcial, anys/entitats homònims, documents absents, retencions i incidències.

## 5. Criteris d'acceptació (tots PENDENTS)

- [ ] Inventariar l'esquema i les files reals de `gestio.factures`, `gestio.facts_rels`, `inscripcions` i relacions existents al SIF. Només lectura, sense dades personals al repositori.
- [ ] Decidir el període/criteri de tall, procedència `LEGACY_NO_VERIFACTU`, règim fiscal i validació de la semàntica amb responsable tributari.
- [ ] Aprovar el model d'arxiu SIF i l'API de consulta, **sense encavalcar estat AEAT / fiscal_queue / hash de cadena** ni col·lisions amb numeració nova.
- [ ] Dissenyar ETL repetible i de només lectura en origen, còpies segures, evidències de custòdia i registre de procedència reversible.
- [ ] Reconstruir relacions factura–inscripció–grup sense assignar automàticament totes les factures d'un grup a totes les matrícules; controlar un mateix grup en anys/entitats diferents.
- [ ] Preservar factures originals/rectificatives i documents sense generar registres fiscals nous; definir per separat rectificacions futures de documents històrics.
- [ ] Conciliar imports/totals amb l'origen i els cobraments acreditats, sense derivar pagaments de metadades incertes.
- [ ] Reconciliar registres 1:1 / 1:N / N:1, duplicats, omesos, conflictes i reintents idempotents; report d'excepcions.
- [ ] Provar DEV amb dades sintètiques/anonimitzades, PRE amb autorització i permisos, després pla de tall/reversió; cap càrrega productiva sense aprovació.
- [ ] Comprovar que les factures arxivades es consulten a INTRANET amb permisos, retenció i distinció visual clara **HISTÒRICA — NO VERI*FACTU (migrada)** i que **no** entren a `fiscal_queue`.

## 6. Restriccions de seguretat i desplegament

- **NO-GO:** cap `INSERT` a `sif.factura`, `factura_linia`, `fact_rels`, `fiscal_queue` ni `payment_transaction` per dades històriques a través d'aquesta PR.
- No suprimir ni modificar `gestio.factures` ni `gestio.facts_rels` de producció; conservar origen i còpies abans de qualsevol tall.
- No carregar dades reals d'alumnat al DEV; aplicar minimització, pseudonimització o dades sintètiques.
- No anunciar aquesta migració com a feta ni com a certificació de VERI*FACTU; és **una tasca pendent diferenciada**.
