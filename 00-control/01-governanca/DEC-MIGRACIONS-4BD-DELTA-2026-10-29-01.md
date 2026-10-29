# DEC-MIGRACIONS-4BD-DELTA-2026-10-29-01

**Estat:** ACORDADA parcialment per la responsable, 29/10/2026.
**Origen:** instruccions «aquestes tres taules que falten s'eliminen», «construeix els sqls additius i deltes de dades» i «fes».
**Abast:** WEB_DEV, GESTIO_DEV, INTRA_DEV i SIF_DEV, amb fonts històriques gestio i intranet_prisma.
**Aprovació operativa:** NO CONCEDIDA. Cap SQL aplicat a MySQL, cap autorització DDL, cap ús de fitxers reals al hosting.

## Regles aprovades

1. **Exclusió de migració, NO destrucció:** `calendari_moduls`,
   `model_calendaris`, `xerrades` no es copien als nous
   esquemes. No s'eliminen ni es modifiquen a les fonts originals.
2. Les bases DEV ja poblades es preserven: implementació
   **incremental**, no es reinicialitzen ni es buiden.
3. Preparar SQL additius i diferencials, amb prova de clau
   primària, verificació de l'origen, idempotència, detecció de
   conflictes i separació de sistemes.
4. No deduir drets, identitats fiscals, quotes, descomptes ni
   pagaments des de dades amb evidència incompleta. No crear
   activitat fictícia SIF/AEAT/REDSYS.

## Precisions tècniques (implementades, no noves decisions de negoci)

- L'export actual `gestio (2).sql` té 81 taules MyISAM; l'origen
  per copiar ha de ser una restauració **privada i congelada**.
- `gestio_dev.estat` és MyISAM al dump: requereix revisió
  d'una conversió a InnoDB abans de cap INSERT transaccional.
- `gestio_dev.factures.import` és DECIMAL(12,2) amb
  FLOAT(10,2) en origen: exigeix comprovació monetària
  independent abans de traspàs de dades.
- `intranet_prisma.apartats_` té 91 registres diferents dels
  109 d'`apartats`. El seu eventual arxiu segregat queda
  **PENDENT DE DECISIÓ**; no és una quarta taula descartada
  ni autoritza escriure sobre el menú o els rols.
- `intra_dev` té sis taules operatives modernes: importació
  històrica no equival a crear assignacions de rols,
  permisos, notificacions o registres SIF.

## Alternatives descartades

- Reinstal·lar les DEV ja poblades des de zero i perdre dades:
  descartada per a aquesta operació.
- Copiar `gestio.factures` cap a `sif.factura` amb nous
  IDs, número fiscal, hash, CHARGE o registre AEAT: prohibit.
- Atribuir rols no definits automàticament: no aprovat.

## Traçabilitat i estats

- PR #1405, branca `audit/migracions-web-sif-incremental-20261028`.
- `scripts/migration/plan_verified_four_db_20261029.cjs` i
  `build_verified_four_db_package_20261029.cjs`.
- Dades i scripts V2 privats generats localment; en GitHub
  només codi de planificació, diagnòstics, documentació i
  SQL candidats amb controls.
- Proves: 7 casos purs en V8 amb substitució de Node crypto
  PASS; 8 proves Python natives dels SQL V2 PASS.
- **No provat** a MySQL8 amb els destins, no verificat a
  hosting, no desplegat i no integrat a main.

**PENDENT DE DECISIÓ:** polítiques de permisos INTRA,
arxiu `apartats_`, conversió de tipus monetari, i qualsevol
excepció de dades històriques divergents.
