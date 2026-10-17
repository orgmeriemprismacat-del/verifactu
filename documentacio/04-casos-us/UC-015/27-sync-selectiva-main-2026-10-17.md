# UC-015 — Reconciliació neta de la candidata PACK amb main (17/10/2026)

**Tall verificat:** antic `main@489c2bcff4a1dae1b95c369c171e817f199a1142`; candidat pre-sincronització `#1006@ecf36e321390cdd2b6cc15747197fcd6a731e3da`; nou tall `main@8e66340da13426a296a35e1fc04d853c82222223`; commit reconciliat `847ec3fc72b915ed7a77b7dd850f0b4f2dd0315b`. La branca pre-rebase/històric queda a `backup/uc015-projection-before-sync-20261017-ecf36e3`.

## Motiu i comprovació de no-regressió

Mentre es completava el guard de projecció del worker, main va incorporar 134 commits nous des del tall antic, amb 112 fitxers al diff. A la comparació immediatament anterior a la sincronització, la PR #1006 modificava **61 fitxers**; la intersecció exacta entre les rutes modificades a main i les de #1006 era **0**. Els 61 estaven classificats com `added` o `modified`, cap supressió/rename. Aquests 61 blobs exactes s'han reproduït per Git tree sobre l'arbre del nou main, amb **un sol parent main**, no un merge. L'actualització del ref ha estat `force-with-lease` amb el SHA previ exacte i només de la branca de #1006. Ni el ref de main ni els manifests propietaris #976 s'han modificat.

Reconsulta de la comparació després de la reconstrucció: `main@8e66340da13426a296a35e1fc04d853c82222223...#1006@847ec3fc72b915ed7a77b7dd850f0b4f2dd0315b` = **1 commit ahead, 0 behind i 61 fitxers**; els blobs de política, classe nova, runners, release gate i dossier 26 preservats byte-idèntics. **La coincidència d'arbre no certifica compatibilitat d'entorn ni les proves PHP de tot el checkout.**

A la reconsulta posterior, main va avançar un commit fins `66495067d3dc8b65868de3b5e1a017ceb46eca06`, amb 20 fitxers nous i **0 solapaments** amb els 61 de la candidata; aquesta és una fotografia addicional, no una segona fusió. El mergeability calculat per GitHub mostrava `null/unknown` (càlcul pendent); no s'ha declarat que la PR sigui mergeable o apta per producció.

## Propietat i límits que romanen vigents

- **#1006:** retorn PACK, confirmació per IDPAG, fraccions i validació `RESULT_JSON ↔ payment_allocation`. Nou guard `PackReturnFiscalProjectionPolicy` i tests PHP sintètics 39/39 PASS; contracte Node de release 18/18 PASS, amb hashes al dossier 26.
- **#976:** manifest SIF `pay-domain-deployment.json`; calen quatre rutes PACK, sense perdre cap ruta actual de main. El fitxer no s'ha editat aquí.
- **#1051:** ruta de pagament PACK/GRUP compartida; mantenir els seus guards GRUP en una consolidació posterior, sense copiar l'arxiu antic sencer.
- **#856:** consentiment/planificació de PACK multireceptor; N F1/1 CHARGE i validació fiscal encara no executats/autoritzats. **No** activar la frontera fiscal per haver sincronitzat codi.

## Execució vs verificació pendent

**PASS:** verificació GitHub de 61 paths sense solapament, 61 blobs reproduïts per Git tree i comparació post-sync 1 ahead/0 behind sobre el main de tall; comprovacions natives 39 PHP + 18 Node documentades al dossier 26 amb les mateixes versions de blob. **NO EXECUTAT:** tests complets PHP de #1006 després del nou main, runner CI real, MySQL8 dues connexions, Redsys sandbox, callback HTTP, SMTP/outbox, PDF/QR/AEAT, navegador/hosting, builder PAY complet, PRE/PROD/E2E. Cap migració, activació de flags, FTP o desplegament.

**UC-015 incompleta.** La PR continua DRAFT / NO-GO i no s'ha fusionat. Abans de qualsevol fusió cal refrescar main, comprovar de nou intersecció de rutes i executar regressions conjuntes amb #976/#1051 i els fronts fiscals corresponents. Conservar els dossiers històrics i les referències **SUPERADA PER** a #868/#1003, sense interpretar la sincronització com a decisió fiscal nova.
