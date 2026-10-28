# UC-035 · Publicació i comprovació remota · 28/10/2026

> **HISTÒRIC DEL PRIMER LOT — SUPERADA PARCIALMENT PER** [desenvolupament v2](04-desenvolupament-canal-intern-2026-10-28.md), [proves actuals](06-proves-desenvolupament-2026-10-28.md) i [publicació actual](05-publicacio-desenvolupament-2026-10-28.md). Les execucions i SHA següents corresponen al codi v1 publicat, no substitueixen l'evidència v2.

**PR:** [#1394 — consulta fiscal auditada i consolidació de només lectura](https://github.com/orgmeriemprismacat-del/verifactu/pull/1394), **OPEN / DRAFT**.

**Branca:** `audit/uc035-consulta-fiscal-20261028`.

**Commit de codi i proves publicat:** [`33586683f87909274945c70abdd9b36b75d4806b`](https://github.com/orgmeriemprismacat-del/verifactu/commit/33586683f87909274945c70abdd9b36b75d4806b). Parent i main reconsultat després de publicar: `ebc252d5fbe687741405b14262c1feddb821b272`, sense canvis.

## Verificació del contingut publicat

El compare remot del commit de codi mostra **41 fitxers nous, 3 ampliacions documentals, zero supressions i un únic commit sobre main**. S'han rellegit els metadades Git de **44/44 fitxers** i els blobs coincideixen amb els de la candidata local. No s'ha publicat el commit inicial de reconstrucció parcial ni les dependències copiades per executar proves.

Aquesta nota i l'evidència de CI són una ampliació documental posterior al mateix canvi. Les fonts runtime i les proves continuen amb els mateixos hashes del commit de codi; no es presenta el commit documental com una nova execució funcional.

## CI observada al commit de codi

GitHub retorna **26 checks completed/failure**. S'han inspeccionat explícitament:

| Job | ID | Passos retornats |
| --- | --- | --- |
| sif-tests | 122553639294 | `[]` |
| static-contract | 122553639596 | `[]` |
| pay-domain | 122553639148 | `[]` |

El run SIF `40608417480` retorna `failure`, `steps=null` i sense URL de log al resum. La descàrrega específica del log del job SIF respon **404 BlobNotFound**. No es disposa d'evidència que aquests jobs hagin executat el codi. **La causa no s'ha determinat; CI no és PASS.** No es converteix aquesta metadada en una fallada d'assert d'UC035 ni s'hereten explicacions de runs antics.

[Evidència de publicació i CI](../../05-proves-i-evidencies/UC-035/2026-10-28-publicacio-ci.json). Les 353 comprovacions locals i els dos FAIL del panell compartit mantenen el seu abast separat. La comprovació del paquet PAY complet continua pendent de consolidar el manifest propietari, encara que la CI observada no demostri que n'hagi executat el checker.

No s'han reexecutat jobs ni editat workflows/proteccions. Els fronts compartits de CI i QA continuen separats; no s'ha duplicat #979/#1309.

## Estat de lliurament

Codi i documentació **publicats en candidata**, sense merge. No desplegat ni activat, sense DDL operativa, FTP, AEAT o SMTP. Es conserva l'ajornament d'entorn i els pendents funcionals/dependències del dossier. **UC035 no es declara acabada.**
