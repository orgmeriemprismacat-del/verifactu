# UC-008 · Registre de reconciliació entre auditories simultànies · 09/10/2026

**Responsable lògic:** xat d'auditoria UC-008. **Fonts GitHub:** main `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` observat a l'inici; #236 head `9ea52829f4b98d676e47fc973f17d45d3e8fd385`; #214 supersedida; #116/#123 fusionades.

## Resultat material

- Nova documentació contrastada: [README/fitxa funcional](../../documentacio/04-casos-us/UC-008/README.md), [traçabilitat](../../documentacio/04-casos-us/UC-008/01-tracabilitat.md), [UML](../../documentacio/04-casos-us/UC-008/02-uml-actual-final.md) i [proves](../../documentacio/04-casos-us/UC-008/03-proves-evidencies.md).
- **No s'han modificat** `original/`, `sif/`, `codi-drive/` ni els scripts de GitHub Actions. Aquest PR només crea documentació i control: no altera runtime, secrets ni producció.
- Confirmat que el codi/diagrames històrics s'han conservat sota `documentacio-pendent-validacio/`. No copiar-los al nou espai sense revisar-los.
- #236 és DRAFT; 66 fitxers, merge-base `8beb42d9582febcaacebf6aea1b50a69f8478c92`, branca 193 commits behind / 221 ahead respecte del main de la primera observació. La PR també indica un HEAD obsolet al cos i modifica rutes `documentacio/06-*` i `documentacio/07-*` que ara són històriques. **No fusionar directament**.
- Diferença material: els links JS/estils de la intranet de `main` apunten a producció, mentre #236 introdueix same-origin, host/path per entorn, revisió d'evidències, atomicitat d'obertura i controls de gestor. Requereix extracció selectiva i proves.
- CI observada #236: run `37793593091`, `sif-tests` failure amb `steps=null`; no equivalent a execució de tests. No s'ha provat ni desplegat en aquesta auditoria.

## Contracte de coordinació amb Codex i altres UC

1. No reobrir com a nou projecte la UC-008: partir de #236 i de les fonts que detalla aquesta acta.
2. No fer cherry-pick massiu de #236 ni copiar automàticament `codi-drive/` a `intranet/`; les dependències de menús, css, sessions, HMAC i hosts s'han de reconciliar.
3. Els canvis sobre `IncidentRepository`, `IncidentLifecycleService`, `IncidentActionRepository`, `RedsysCallbackWorker`, `FiscalQueueProcessor` i reconciliació AEAT són **compartits** amb UC-081 i diverses UC: coordinar amb PR actives i no tocar-los sense regressió.
4. Obrir PR de codi **per perímetre** (frontera intranet i entorns / atomicitat+idempotència / AEAT i workers / preflight i evidències). Cap merge sense provar el delta contra main vigent.
5. Els documents d'aquesta auditoria són **parcials i revisables** fins que passin gates: CI executada, E2E real PRE, fingerprint deploy i evidències JSON. No declarar «UC finalitzada» ni «PROD».
6. Quan `main` es mogui, registrar el nou SHA abans de tocar components compartits; el main ha avançat després del tall inicial durant aquesta mateixa sessió.

**Ruta pròpia UC-008:** `documentacio/04-casos-us/UC-008/` (no `UC-001/`). Aquesta correcció de ruta evita interferir amb l'auditoria UC-001.

**Estat:** DOCUMENTACIÓ PARCIAL CREADA; CANDIDATA #236 PENDENT REBASE/EXTRACCIÓ; CI I ACCEPTACIÓ PENDENTS; NO DEPLOY.
