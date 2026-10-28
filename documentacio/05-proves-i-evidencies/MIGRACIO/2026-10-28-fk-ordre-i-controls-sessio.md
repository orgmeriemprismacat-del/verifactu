# Migracions WEB/GESTIO/SIF — continuació de seguretat 28/10/2026

**Estat:** implementat a la PR #1405 (DRAFT); comprovació local limitada. **NO SQL APPLIED**.
**Tall base de main:** `ab65afea8a6fbf55f2415f5cb43deccd30980f7a`.
**Àmbit:** generadors de SQL de replay de snapshot 13/10, controls de backfill UC011 i IDPAG.
Cap connexió MySQL, AEAT, Redsys, TPV, HTTP, SMTP, ni migració de producció.

## Prova real reproduïda

Es varen reconstruir en un directori temporal extern a Git dos fitxers recuperats
del GitHub i es varen contrastar amb els identificadors de blob Git:

- `scripts/migration/snapshot_delta_fk_planner.cjs`, blob
  `5c6bd7ca1cbf2c47fc4a32b43a300437ae5e355e`.
- `scripts/migration/tests/snapshot_delta_fk_planner.test.cjs`, blob
  `620f54d5ebfe0ffb87ab051c3886a7089c9c053c`.

**Node.js v22: 7 PASS / 0 FAIL** (execució local):
ordre sense dependències, pare abans de fill, FK cross-schema rebutjada,
referència a pare exclòs rebutjada, cicle/autoreferència rebutjats,
metadata absent o malformada rebutjada, metadata de FK de l'origen
separada de la dependència destí.

Aquests 7 tests només acrediten el mòdul pur FK i els dos blobs citats.
**NO acrediten** que el conjunt de suites del repositori s'hagi executat
en aquest tall, ni parseig/execució SQL amb MySQL8. Els recomptes
anteriors (63 tests purs i 59 comprovacions SQL) pertanyen a un tall previ.

## Canvis de codi traçats a la mateixa candidata

- Guard de `STRICT_ALL_TABLES`, `NO_AUTO_VALUE_ON_ZERO`,
  `foreign_key_checks=1` i `unique_checks=1` als INSERT de delta.
- 15 exports CSV obligatoris amb `TABLE_SCHEMA` per fila, incloent
  metadades de claus foranes, i bloqueig d'exports d'esquema equivocat.
- Ordre `application_order` al manifest de deltes; bloqueig de
  dependències de FK no resoltes o cíclices.
- Backfill IDPAG amb mode SQL estricte. Backfill UC011 amb classificació
  fiscal comprovada de forma NULL-safe i refusos d'identitats incompletes.
- Controls estàtics associats i runbook d'ús actualitzats.

## Pendents per poder afirmar reproducció real

1. Restauració privada i congelada del dump original del 13/10, SHA256
   verificat independentment i backups verificats.
2. Exports físics `information_schema` del snapshot i WEB/GESTIO reals:
   **15 CSV** sense dades personals, encara no facilitats a aquesta sessió.
3. Reexecució del conjunt de proves de la PR amb checkout Node/PHP real,
   validació MySQL8 de l'ordre DDL/data i reexecució idempotent contra
   esquemes de prova descartables.
4. Reproducció fiscal SIF del dump històric amb la PR #1005 separada,
   encara DRAFT. No deduir cap CHARGE, hash, número o registre AEAT.
5. Conciliació pre/post de dades WEB/SIF/IDPAG, UUID de factura i
   vinculacions històriques; decisions explícites sobre cada discrepància.

**Restricció permanent del lot:** no aplicar a DEV/PROD, no crear
factures ni diners, no fer merge com a resultat d'aquesta prova.
