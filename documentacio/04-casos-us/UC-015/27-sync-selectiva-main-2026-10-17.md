## Reconciliació posterior al reforç de privacitat HTTP — 17/10/2026

**SUPERADA PER AQUEST TALL** la fotografia de 69 fitxers anteriors: després d'introduir els errors públics segurs de l'API PACK i el runner negatiu HTTP, el main ha avançat més. S'ha tornat a reconciliar la branca #1006 sense merge:

- `main@8d903b28153c158827b72cdb220baea7fa833452` com a parent de la reconstrucció.
- HEAD abans del refresc `00a9fcb6290f6f2b05826d0936bc475e418755e3`, conservat a `backup/uc015-before-safe-sync-20261017-00a9fcb6`; nou commit únic `439b901e6047f28c94dbc6562d1192859e5c086c`. Les addendes documentals posteriors queden publicades en la mateixa candidata sense fusió.
- Contrast sobre el main de tall: **113 commits / 37 fitxers** posteriors al parent precedent `eedccad5`; **72 paths de #1006**, amb **0 solapaments**, sense eliminació de fitxers del candidat. `create_tree` ha reutilitzat els 72 blobs Git exactes i `update_ref` ha exigit el SHA anterior.
- Comparació postrefresc `main@8d903b...` vs `#1006@439b901e...`: **1 ahead, 0 behind, 72 fitxers**; GitHub retornava `mergeable=true`, que **no** autoritza ni acredita una release.
- Nou contracte sanititzat de l'endpoint en el blob `bd6fe80138354a5bf1cf67a104b12d47fb325236`; runner HTTP de privacitat `@9883b89b469ee1362ff4eaf1f8904719cc471c09` reexecutat localment **33/33 PASS**, inclosa excepció del servei després d'actor simulat. Contraprova amb catch anterior i marcador sintètic: FAIL esperat; nou catch PASS.
- Suites natives prèvies no alterades: ingress 405/413 **21/21**, política F1 **49/49**, manifest sintètic **18/18**. Suites PHP d'integració amb MySQL, Redsys, HMAC real, SMTP/AEAT/PDF/QR/HTTP hosting i E2E NO EXECUTADES.

Aquest refresc només reconstrueix codi de la PR sobre main; **NO** resol #976 (4 rutes PACK al manifest SIF), #1051 (checkout compartit), #856 (executor fiscal multireceptor i validació). No tocar aquests fronts ni afirmar funcionament en PRE/PROD. Sense merge, FTP, DDL, activacions, pagaments ni desplegaments.

## Reconciliació posterior amb main després dels reforços UC-015 — 17/10/2026

**SUPERADA PER AQUEST TALL** la lectura del HEAD que només arribava a `847ec3fc...`: després d'integrar a la PR #1006 el guard del `NUM_VISIBLE`, la barrera de 4 KiB/HTTP i la consolidació #1079, s'ha refrescat la candidata.

- **Main de tall:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`.
- **Antic HEAD preservat:** `156e42e539a888b2243f5c735c2c389db4e3bd83`, còpia `backup/uc015-before-main-sync-20261017-156e42e`.
- **Nou commit que reconstrueix els 69 blobs de #1006:** `25c68ad611af14fb6ea82a68c778686a891e656c`, parent únic al main de tall (sense merge).
- **Preflight contra main anterior:** 4 commits/23 paths nous en main, 69 paths UC-015, **intersecció = 0**; sense paths eliminats ni reanomenats. La pujada del ref de #1006 s'ha fet amb expected SHA/fencing; main no s'ha modificat.
- **Validació postreconstrucció:** `main@eedccad5...#1006@25c68ad6` = **ahead 1 / behind 0 / 69 fitxers**; PR encara `OPEN/DRAFT`, GitHub retorna `mergeable=true`, però **això és només elegibilitat tècnica del diff**, no una ordre ni autorització de merge, fiscalitat o desplegament.
- **PASS executats i vinculats a blobs exactes:** 49/49 controls PHP de número fiscal immutable i 21/21 controls Node/HTTP de mida de petició PACK, més 18/18 controls Node del contracte de release. Test canònic 22/22 és estàtic contra main i s'ha incorporat a la mateixa candidata.
- **NO EXECUTAT:** runner PHP complet integrat amb el nou main, Actions amb passos reals, MySQL8 transaccional, Redsys, HTML/cookies, SMTP/outbox, PDF/QR/AEAT, preproducció i E2E.

El manifest SIF de #976 encara requereix la reconciliació dels quatre fitxers PACK, i el checkout compartit de #1051 i l'executor fiscal multireceptor de #856 no s'han substituït. **Estat global de la UC-015: PARCIAL / NO-GO.** Els SHAs i resums precedents d'aquest document es conserven com a històric, no com a HEAD vigent.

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
