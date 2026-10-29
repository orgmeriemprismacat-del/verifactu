# DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01

> **SUPERADA PARCIALMENT la regla 3, només per la classificació de tres taules administratives de col·laboradors:**
> [EXEC-MIGRACIO-CLASSIFICACIO-FONTS-2026-10-29-03](EXEC-MIGRACIO-CLASSIFICACIO-FONTS-2026-10-29-03.md).
> `cobraments`, `dates_cobraments` i `bestretes` conserven la propietat GESTIO del 11/10;
> no representen ingressos d'alumnes. Factures/claims/docs continuen sota UC011 i totes
> les prohibicions d'emissió, pagaments nous, AEAT i hashes fiscals es mantenen.

**Estat:** ACORDADA per a la preparació de codi i SQL; NO AUTORITZADA per a execució sobre MySQL real, desplegament, activació o fusió.  
**Data:** 29/10/2026. **Font:** instrucció expressa de la responsable: completar la migració de quatre bases a la PR #1410, conservar claus originals, separar UC-011, i generar SQL/scripts per lots amb represa, idempotència, errors i verificació.  
**Abast:** `web_dev`, `gestio_dev`, `intra_dev` i estructura canònica `sif_dev`; dades originals no fiscals de `gestio` i `intranet_prisma`.  
**Font GitHub:** PR [#1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410). Contracte UC-011 PR [#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870).

## Regles acordades

1. No reconstruir ni buidar les bases DEV actuals. No sobreescriure files divergents i no inferir l'autoritat d'un camp a partir d'una coincidència de PK, IDPAG o grup.
2. Preservar la PK original i les correspondències de `inscripcions.ID`, `curs.ID_CURS`, `cursos.(id_Curs,ANY,MES,CURS)`, `packs.ID`, `respGrups.ID`, `intra.motiu_canvi.ID`. `IDPAG` pot repetir-se vàlidament entre membres d'un grup o pack.
3. Migrar només registres originals no fiscals. Fonts `gestio.factures`, `cobraments`, `dates_cobraments`, `bestretes`, `facts_rels` i documents/claims econòmics = **UC-011 PR #870**, no ingressen al motor no fiscal. No crear CHARGE, REFUND, factures, fiscal_queue, saldos, AEAT, hash, ni ponts WEB-SIF per reproduir història.
4. Les taules originals `calendari_moduls`, `model_calendaris` i `xerrades` queden **excloses de còpia**, no de custòdia: no fer DROP a l'origen.
5. El generador s'executa offline amb SHA256 fixats dels dumps. Només exporta deltes privats amb claus verificades, i SHA256 individual de cada SQL privat. L'executor prepara lots deterministes, manté journal privat sense PII, bloqueja errors, valida la PK física i les dades existents sota locks i transaccions, i permet reprendre/verificar després de tall.
6. Les sis taules noves operatives d'INTRA no obtenen registres retroactius inventats. Els rols desconeguts i les expressions malformades no generen permisos. Conservar usuaris amb password inactiu en DEV i paràmetres de configuració sense secrets de producció.
7. SIF: conservar `sif_schema_migration` i els SQL canònics; una absència al ledger **no prova** absència física de DDL. No tocar `course_change_event` per model inferit. La migració pendent de CHECKs del dashboard és DDL canònic, no autoritza imports.
8. Qualsevol nova taula d'històric econòmic requereix decisió conjunta amb UC-011; no duplicar models.

## Alternatives rebutjades

- Copiar dumps sencers directament a les quatre BD: duplicaria identitats i registres.
- Fer UPSERT/REPLACE o `UPDATE` massiu dels registres amb divergències: faria perdre correccions a DEV i podria alterar evidència original.
- Crear permisos, identificadors fiscals o relacions de factures per heurística: sense prova d'autoritat.
- Versionar SQL amb valors personals, dumps o credencials a GitHub: vulnera la separació de custòdia.

## Evidència i proves

- [Generador comercial](../../scripts/migration/4bd-2026-10-29/generate_private_commercial_delta.py) i [generador INTRA](../../scripts/migration/4bd-2026-10-29/generate_private_intra_delta.py).
- [Executor per lots](../../scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py), [proves sintètiques](../../scripts/migration/4bd-2026-10-29/test_nonfiscal_batch_runner.py).
- [Verificador d'enllaços d'origen](../../scripts/migration/4bd-2026-10-29/reconcile_nonfiscal_source_lineage.py), [proves](../../scripts/migration/4bd-2026-10-29/test_reconcile_nonfiscal_source_lineage.py).
- [Contracte machine-readable UC-011](../../scripts/migration/4bd-2026-10-29/uc011_handoff_nonfiscal_contract.json).
- [Runbook de quatre BD](../../documentacio/05-bases-de-dades/MIGRACIONS-4BD-LOT-REPRENIBLE-2026-10-29.md).

**Qualificacions separades:** documentació i implementació de codi en PR; proves locals sintètiques parcials; validació de MySQL 8, DDL/índexs/FK, pressupòsit fiscal, dades materials i entorn real pendents. **NO-GO** d'execució/desplegament i integració a main.
