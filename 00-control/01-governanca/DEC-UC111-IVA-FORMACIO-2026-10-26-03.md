# DEC-UC111-IVA-FORMACIO-2026-10-26-03 — exempció del curs JASOM

**Data:** 26/10/2026. **Estat:** ACORDADA expressament per la responsable quant
al tractament aplicat a JASOM. **Origen:** a la pregunta «a les factures actuals
de JASOM, el curs està exempt d'IVA com a formació o s'hi aplica IVA?», respon
literalment **«Està exempt d’IVA com a formació»**.

## Aplicació concreta

- JASOM usa el tractament de formació exempta existent: `regime=EXEMPT`,
  `rate=0.00`, `tax_amount=0.00`, causa AEAT `E1`.
- La correspondència tècnica E1 i l'exempció de formació de l'article 20 LIVA
  reutilitzen el contracte existent de `CoursePaymentCommercialStager`,
  `LegacyCourseInvoicePayloadBuilder` i DEC-FRAC-2026-10-11-06. No es dedueix
  l'exempció d'un preu zero ni de la mera existència d'un builder legacy:
  l'aplicabilitat a JASOM prové de la confirmació expressa anterior.
- Es versiona la regla `UC111_JASOM_TRAINING_EXEMPT_E1_V1`, vinculada a aquest
  ID de decisió, al registre tancat d'`Uc111JasomFiscalPolicy`. Només els records
  exactament autoritzats es poden congelar o llegir. Un flag, JSON, etiqueta o
  hash extern no poden aprovar una regla nova.
- Les noves ofertes guarden aquesta regla junt amb els imports originals en
  la transacció de matrícula/outbox. Un snapshot històric amb fiscalitat NULL
  no s'enriqueix automàticament amb la confirmació d'avui. No hi ha backfill,
  migració de dades ni modificació de snapshots emesos.

**SUPERADA PER aquesta confirmació** la manca de dada sobre IVA/exempció de
JASOM documentada als talls anteriors de #1173/#1109 i el registre fiscal buit
provisional. La font de preu/factory ja estava implementada a `995193977`.
La identitat DNI/NIE aprovada i les regles comercials del saldo no canvien.

**Alternatives descartades:** mantenir una consulta ja contestada com a
bloqueig, deduir fiscalitat del navegador, aplicar IVA general, tractar una
exempció com a operació subjecta al 0%, o reconstruir ofertes històriques.

## Límits i traça

L'aprovació de la responsable acredita el tractament indicat; no és un nou
dictamen tributari extern. **PENDENT VALIDACIÓ FISCAL d'entorn/documentació quan
pertoqui**, separada de la implementació de la regla aprovada. No s'inventa una
validació de l'assessor ni s'estén l'exempció a productes diferents de JASOM.

No autoritza DDL/migracions, flags, cron, desplegament, merge a main, correus,
Redsys, factures ni operacions fiscals reals. #1018 i les proves d'entorn
continuen com a dependències separades. DOCUMENTAT/IMPLEMENTAT/PROVAT localment
segons el commit i l'evidència del lot, mai DESPLEGAT.

PR #1109; issue #1173; `Uc111JasomFiscalPolicy`, snapshot comercial, lector i
factory reals. [Dossier de la regla i proves](../../documentacio/04-casos-us/UC-111/2026-10-26-exempcio-confirmada-i-factory-real.md).
