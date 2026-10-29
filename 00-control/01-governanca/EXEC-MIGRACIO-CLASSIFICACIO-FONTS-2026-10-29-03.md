# EXEC-MIGRACIO-CLASSIFICACIO-FONTS-2026-10-29-03

**Data:** 29/10/2026. **Estat:** ACORDADA pel mètode de treball encarregat expressament.
**Font:** instrucció de la responsable: «primer [...] tenir clar les taules que s'han
de migrar copiant, les taules que s'han de dividir i a on revisant les decisions i
el codi [...] estructura i despres scripts per migracions complexe».
**Abast:** continuació de #1410; cap autorització de SQL a DEV/PROD, desplegament,
fusió, emissió, cobrament nou, AEAT, hash fiscal o modificació d'una factura històrica.

## Ordre i font de veritat

1. Classificar les 81 + 14 taules amb decisions, camps físics i consumidors PHP:
   còpia, còpia amb derivació, transformació propietària, exclusió o revisió.
2. Fixar destins i regles camp a camp, PK, valors nous no acreditats i dependències
   de codi. Una taula nova de runtime no implica un backfill històric obligatori.
3. Preparar estructura i còpia directa; després els scripts de transformació que
   les regles acrediten, amb paquets privats de revisió quan falten proves.
4. Diferenciar scripts implementats, proves locals, dades conciliades i hosting.

## Correccions d'interpretació dins les regles ja aprovades

**SUPERADA PARCIALMENT** l'atribució genèrica de `gestio.cobraments`,
`dates_cobraments` i `bestretes` a UC011 a la regla 3 de
[DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01](DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01.md).
La [decisió de propietat 11/10, §2](../../documentacio/05-bases-de-dades/PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md)
ja les defineix com remuneració/liquidacions de col·laboradors, dates de liquidació
i bestretes, expressament **no ingressos d'alumnes**. El DDL i els consumidors
originals ho acrediten. La correcció resol un error de classificació pel nom;
no aprova una regla econòmica nova ni un writer de cobraments.

Aquestes tres taules es preparen com còpia administrativa homònima a GESTIO,
amb forma física exacta, PK original, comparació completa, conflictes en revisió,
gate de dades sensibles i sense cap efecte a SIF/PAY, llibre d'alumnes o Redsys.
`factures` i `facts_rels`, la descomposició fiscal, claims i documents continuen
sota UC011/#870. Es mantenen les altres prohibicions de la regla 3.

Els snapshots promocionals/temporals/cupó/afiliació que prohibeixen backfill
històric al DDL canònic es classifiquen com **runtime nou sense càrrega històrica**,
no com transformadors històrics pendents. Els cohorts USOC/PACK que manquen de
prova es preparen per revisar; no s'inventa versió de tarifa, consentiment,
classificació de conveni, marcatge monetari, pagament o estat fiscal.

## Alternatives i dependències

Es rebutja classificar taules pel nom, confondre mapa d'inventari amb auditoria de
camps, fabricar història per omplir taules noves o duplicar el builder UC011.
La base WEB i GESTIO no es tornen a unir per acomodar SQL monolític: els consumidors
amb connexió errònia es registren com dependència de cutover, no com motiu per
copiar la mateixa taula a dos mestres.

La matriu executable, els components d'evidència, els scripts i les proves es
versionen a la mateixa candidata. La qualificació econòmica/material i les anomalies
no queden aprovades per aquesta preparació. **DESPLEGAT: NO.**

Traça: [matriu de 95 taules i 903 camps](../../documentacio/05-bases-de-dades/MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md),
[procediment classificat i scripts](../../documentacio/05-bases-de-dades/MIGRACIO-CLASSIFICACIO-I-PROCEDIMENT-2026-10-29.md),
`audit_components/*.json` i `table_migration_plan.json` a `scripts/migration/4bd-2026-10-29/`.
