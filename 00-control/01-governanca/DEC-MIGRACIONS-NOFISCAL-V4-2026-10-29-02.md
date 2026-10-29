# DEC-MIGRACIONS-NOFISCAL-V4-2026-10-29-02

**Data:** 29/10/2026. **Estat:** ACORDADA (abast, preparació; NO execució).
**Font d'aprovació:** «fes i assegura't de tenir a preparació dels SQL additius i de les dades no fiscals mentre en un altre xat tractare el uc-011».
**Abast:** WEB_DEV / GESTIO_DEV / INTRA_DEV i el DDL canònic SIF; exclou el backfill UC-011 i la reproducció fiscal.

## Regla i motiu

Separar completament la preparació d'esquemes (DDL), la còpia de
dades històriques no fiscals i la conciliació fiscal UC-011.
El paquet de 88 SQL V3 és un artefacte de referència, NO el paquet
que cal aplicar en bloc. V4 conserva 84 SQL no fiscals, classifica
identitats/autoritzacions, catàlegs comercials i motor de GESTIO com
a candidats de revisió, i exclou 4 DML econòmics legacy.

Exclusió sense destrucció de les tres taules originals:
`calendari_moduls`, `model_calendaris`, `xerrades`.
No es confon `gestio.facts_rels` amb `web.fact_rels`,
ni es creen factures, cobraments, hash, saldo, registres AEAT,
PDF/QR o cues des d'aquest paquet.

**DDL WEB:** es reutilitzen les 26 migracions SQL originals de main,
amb SHA de blob fixat, per les 21 taules/9 camps que faltaven al
dump; no es renumeren ni es reescriuen fitxers aplicats.
**DDL SIF:** 145 originals, 87 candidats no registrats al ledger
del dump; mai equivalent a afirmar que 87 ALTER siguin pendents
físicament. Operació UC-011 de factures històriques independent.

## Alternatives

- Reexecutar 88 scripts V3 indiscriminadament: **descartat**,
  barrejaria el perímetre fiscal/econòmic i no controlaria ACL.
- Reescriure tots els CREATE/ALTER a partir dels dumps: **descartat**,
  duplicaria les identitats del ledger i ignoraria DDL parcial.
- Retargetar SQL de producció o alterar l'origen: **descartat**.

## Evidència, condicions i límits

[Implementació V4](../../documentacio/05-bases-de-dades/IMPLEMENTACIO-MIGRACIONS-ADDITIVES-DADES-NO-FISCALS-2026-10-29.md).
[Manifest DDL WEB](../../scripts/migration/2026_10_29_nonfiscal_web_canonical_additive_manifest.json).
[Manifest DDL SIF](../../scripts/migration/2026_10_29_sif_additive_schema_only_canonical_manifest.json).
[Manifest partició V4](../../scripts/migration/2026_10_29_nonfiscal_partition_manifest.json).

**DOCUMENTAT** a la PR; **IMPLEMENTAT** com a generador/SQL
preparats i prova Python 8/8 del paquet offline; **PROVAT EN MYSQL
8** no; **VERIFICAT AL HOSTING** no; **DESPLEGAT** no.
No hi ha autorització per DDL real, dades, permisos, facturació o
fusionar PR. Sense els dumps congelats, preflight físic, backup/restore
i aprovació operativa separada, estat NO-GO.
