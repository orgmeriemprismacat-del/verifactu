> **AMPLIACIÓ DOCUMENTAL UC-001 · 29/10/2026 · PR #1414 DRAFT**  
> **Documents nous preparats:** [53 · fitxa funcional vigent](53-fitxa-funcional-vigent-2026-10-29.md) · [54 · contracte API/HMAC](54-contracte-api-issue-2026-10-29.md) · [55 · matriu fiscal normativa](55-matriu-fiscal-traçabilitat-2026-10-29.md) · [56 · ER i UML estats/recuperació](56-uml-estats-i-dades-2026-10-29.md) · [57 · matriu de proves i acceptació](57-matriu-proves-i-acceptacio-2026-10-29.md) · [58 · arquitectura tècnica i operació](58-arquitectura-tecnica-i-operacio-2026-10-29.md) · [59 · migracions, claus i backfills](59-bd-migracions-i-traçabilitat-2026-10-29.md).  
> **Estat:** DOCUMENTACIÓ PREPARADA **a la branca documental**, no integrada a `main`; **el veredicte de main continua DOCUMENTACIÓ PARCIAL** fins a revisió, integració i resolució de contradiccions. Fitxers llegits a `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; tests/MySQL/HTTP/AEAT/hosting i dades migrades **NO EXECUTATS / NO VERIFICATS** per aquesta auditoria. La cobertura 20% del [dossier 51](51-auditoria-documental-main-2026-10-29.md) descriu el **main anterior a aquesta PR**, no s'ha recalculat fictíciament incorporant els nous documents.

> **AUDITORIA DOCUMENTAL VIGENT · 29/10/2026 · main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7**  
> [**51 — Auditoria documental, inventari, riscos i matriu requisit/document/UML/codi/prova**](51-auditoria-documental-main-2026-10-29.md) · [**52 — Addenda UML postintegració, seqüència de l'emissor i ER focal**](52-uml-delta-main-2026-10-29.md).  
> **VEREDICTE: DOCUMENTACIÓ PARCIAL (criteri estricte 2/10 = 20%).** La PR [#939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939) **JA ÉS MERGED** a main des del 18/10/2026 (merge `185da4b8fea1d680ebc603ff665e6b5c47ddecc5`): les afirmacions antigues que «#939 encara DRAFT/no merge» queden **SUPERADES PEL TALL ACTUAL**, sense eliminar l'històric. #999, #1015 i #936 encara figuren obertes individualment, però part del seu contingut fou recuperat a #939; no confondre estat PR amb presència del codi.  
> Els documents 00–50 són evidències històriques de talls diferents, no una certificació del HEAD; les proves de PHP/MySQL/HTTP/browser/AEAT i l'entorn efectiu **NO S'HAN EXECUTAT** per aquesta auditoria. Les notes 51/52 són **preparades en branca documental** fins a integrar la PR corresponent; tampoc autoritzen desplegament, migracions ni activar flags.

> **18/10/2026 · integració a main autoritzada, fotografia premerge:** [lot 49 · reconciliació actual i límits](49-premerge-main-2026-10-18.md) i [manifest 50](50-manifest-premerge-main-2026-10-18.json). La responsable ha autoritzat expressament la fusió de la #939; la PR és la font per confirmar-ne l'efectivitat. El nou arbre es compon sobre `main@1c505ade36545099fe0d16251016ed2ef7b9fa7f`, preservant els 36 commits concurrents i el registre additiu de decisions. **SUPERADES PARCIALMENT** les notes de divergència dels talls anteriors només quant a la base Git. No activa cap flag, no fa DDL, FTP ni deploy; proves del HEAD nou i verificació d'entorn continuen pendents.

> **18/10/2026 · Correcció de la dependència física dels cercadors (PR #939, encara DRAFT):** `Uc001LegacyInvoiceLookup::assertFullReader` reutilitza `Uc001HistoricalFullReadGate` local sense carregar `sif/src` al servidor INTRANET. La pantalla incorpora el helper com a prerequisit: **44 fitxers en lectura UC-007; 46 amb UC-005 activada** (l'inventari 43/45 anterior queda **SUPERAT PARCIALMENT** quant a aquesta dependència). El test offline aïllat comprova rols FULL/MINIMAL, denegacions 401/403/503, tres rutes de lectura i absència física de PAY. [Justificació, recorregut, comparació i límits](45-consolidacio-codi-2026-10-17.md#7--correccio-de-la-dependencia-fisica-dels-cercadors-18102026). **Provat només en fixture local, no en checkout complet del nou HEAD ni en hosting; sense merge, flags o desplegament.** El manifest 46 continua essent la fotografia de la candidata anterior a aquest increment.

# UC-001 · Emetre o reutilitzar factura

> **Contracte funcional TANCAT el 18/10/2026 — [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md):** `inscripcions.FACTURA_RELACIONADA` i `factures.factura_relacionada` **tenen la mateixa semàntica**. `NULL`, `0` i `''` signifiquen absència legítima de factura relacionada/pagament al legacy; `abc`, `-7` i números fora de rang són dades **invàlides (503 fail-closed)**. El guard valida les dues columnes amb el mateix parser decimal i exigeix sempre la primera consulta SIF per origen. La decisió #444 ja no és pendent; només resta diagnòstic de BD i verificació de les proves. **SUPERADES PER aquesta nota** les afirmacions històriques anteriors sobre incertesa funcional d'aquestes columnes. Nova font [#1015](https://github.com/orgmeriemprismacat-del/verifactu/pull/1015) (no merge a main, no desplegament).

> **Actualització UC-001 · 18/10/2026:** [DEC-UC001-INSC-FACTREL-2026-10-18-01](../../../00-control/01-governanca/DEC-UC001-INSC-FACTREL-2026-10-18-01.md) **ACORDADA**: `inscripcions.FACTURA_RELACIONADA` amb SQL `NULL`, `0` o `''` és un valor normal de matrícula sense factura relacionada ni pagament legacy, **no un error 503**. Les regressions s'han preparat en la propietària #1015 i es consoliden a la candidata #939. **SUPERADA PARCIALMENT** només l'antiga falta de decisió d'aquests tres marcadors en #444; la resta de #444 continua oberta. La primera consulta SIF no es pot ometre. Cap merge, flags ni desplegament.


> **Candidata de consolidació 17/10/2026 (no merge):** [dossier 45 — implementació de codi](45-consolidacio-codi-2026-10-17.md) i [manifest 46 — procedència/SHAs per fitxer](46-manifest-integracio-2026-10-17.json). Reuneix la candidata #939, el lector/retirada legacy de #999 i el guard/diagnòstic de #1015 sobre el `main` revisat. El lector històric ara no requereix un arbre local `sif/src` a INTRANET. **IMPLEMENTAT EN CANDIDATA / NO FUSIONAT, NO VERIFICAT EN ENTORN, NO DESPLEGAT.** Proves locals noves: 14/14 de rols FULL, 12 comprovacions estàtiques i 8 guàrdies 410; el runner conjunt del HEAD i les proves reals continuen NO EXECUTATS. La issue #444 segueix **PENDENT DE DECISIÓ**. **SUPERADES PER 45 únicament** les fotografies de recompte d'absències, pendents de promoció i estat d'integració dels talls 12–16/10; el detall funcional, UML i les evidències històriques es preserven sense atribuir-ne els PASS al nou SHA.

> **Correcció de consulta 16/10/2026:** [revisió exacta dels dos predicats de modal històric](39-revisio-resposta-modals-2026-10-16.md). La paraula «Error» dins de dades legítimes ja no invalida una resposta 200; el JS reconeix els contenidors de detall i llistat autoritzats, i la cerca només rebutja el prefix d'error real després de comprovar-ne el tipus. El llistat històric incorpora els botons Detall i Resum. Nou SHA staged `80f805aecb14823ff73788acb8626c626d9ab8ec`, pinat al gate i a la pàgina. Proves de contracte afegides; **pendent d'E2E de navegador i rol real**.


> **Actualització de desenvolupament 16/10/2026:** la #838 (outbox i writer WEB–SIF) **ja està fusionada a main**. La [candidata #939](37-integracio-conjunta-2026-10-16.md) s'ha reconciliat amb el main posterior, sense duplicar #838. La [nova pantalla staged de lectura i detall històric](38-pantalla-lectura-historic-2026-10-16.md) incorpora helpers propis, modals i consultes GESTIO de només lectura; el PDF llegat continua retirat amb 410. **UC-001 OBERTA i NO-GO** fins a proves de servidor, MySQL i document immutable. No hi ha flags activats ni desplegament.


> **Candidata conjunta de 16/10/2026 — SENSE MERGE / NO-GO:** [reconciliació #879 + #936 + #838 i dependència UC-007 #876](37-integracio-conjunta-2026-10-16.md). Manté el nucli fiscal main, correccions de frontera i document, outbox WEB amb flags OFF, proves locals offline i les verificacions de BD/HTTP/CI encara no acreditades. No substitueix les fotografies 09–15/10 que es conserven sota aquesta capçalera.

## Estat contrastat el 14/10/2026

[35 — Auditoria i consolidació acotada](35-auditoria-consolidacio-2026-10-14.md) · [evidència nova](../../05-proves-i-evidencies/uc001-2026-10-14/resultats.json) · [34 — Reconciliació de la PR #809](34-reconciliacio-pr809-main-2026-10-13.md).

**Main revisat:** `78e6878c15b86092f80fc294c69df74a97a77d6c`. La #809 està **fusionada** (merge `fb8cd13e93bf3a2d5e19d0d20017eb02f1d04c20`); no presentar aquell lot com a exclusivament local. La nova correcció de la frontera genèrica `issue.php` queda **en aquesta branca**, pendent d'integració: rebutja rectificatives sense alterar l'emissor compartit d'UC-005.

**Proves d'aquesta auditoria:** 11 mètodes de política PHP PASS, 6 casos CLI de les dues rutes retirades PASS i 8 fitxers PHP lint PASS. Mostra local amb blobs d'origen verificats; no és un checkout complet, HTTP, MySQL, PDF, SMTP, AEAT ni E2E. Les proves antigues següents no s'han reexecutat ni es traslladen al nou SHA.

**UC-001 NO TANCADA.** Cinc absències de pantalla confirmades; dependències de projecció WEB, callbacks i avisos en PR separades. El dossier 35 separa codi, decisions i qualificació d'entorn. Cap merge, desplegament, migració de BD o activació autoritzats per aquest lot.

**SUPERADA PER aquesta revisió, només quant a vigència/integració:** la lectura de les notes del 09–12/10 com a estat actual i l'afirmació que el lot #809 continua només local. Es preserven íntegres les notes i evidències anteriors; no se'n deroguen globalment les regles funcionals.

<details>
<summary>Històric conservat del 09–12/10/2026 — fotografies, no estat actual</summary>

**Última represa (12/10/2026):** [cercadors i històric WEB/GESTIO separat](32-cercadors-i-historic-separat-2026-10-12.md), [manifest de fitxers i evidències](33-manifest-cercadors-i-historic-2026-10-12.json). **128 comprovacions de canal, 185 assertions de quatre regressions i 10 lints PASS locals.** Part del lot observada al commit remot `4a828e2`; delta final i fixture encara locals, sense publicació per Codex. Resten5/42 dependències directes; detall/PDF, entorn, fiscalitat i producció pendents. Nou export històric localitzat amb procedència pendent de confirmar. **UC-001 NO TANCADA.** Reserva pròpia alliberada; nou abast de codi pendent de recuperar el xat cloud actiu amb abast no llegible. Les notes següents són fotografies històriques.

**Estat vigent després de resoldre concurrència (12/10/2026):** [formulari restringit i precisió reconciliada](30-continuacio-formulari-i-precisio-2026-10-12.md), [manifest i proves](31-manifest-formulari-precisio-2026-10-12.json). Concurrència descartada amb llistat/read/wait, sense interpretar «No ho sé» com aprovació. Nou delta local: 126 tests SIF, 63 canal, 349 assertions i 9 CLI PASS; 8/39 prerequisits encara absents. **UC-001 NO TANCADA; cap commit/push/PR nou ni deploy.** Els estats següents conserven fotografies anteriors.

**Represa de context posterior (12/10/2026):** [dependències transitives i bloqueig de concurrència](28-recuperacio-context-i-dependencies-transitives-2026-10-12.md), [refs/blobs/evidència estàtica](29-inventari-context-transitiu-2026-10-12.json). El lot anterior ja consta al commit `332de31c7` de la branca remota, encara fora de main; en aquesta passada només es recupera context, sense canvis de codi ni nova publicació. Main ha avançat fins a `b74071358`; preservar deltes compartits i revalidar abans de qualsevol integració. UC-001 continua oberta.

**Continuació local 12/10/2026 (vigent):** [canal, sessió i cobertura per fitxer/acció](24-canal-sessio-i-dependencies-2026-10-12.md), [fiscalitat i cerca de traça productiva](25-fiscalitat-i-traça-produccio-2026-10-12.md), [UML del canal](26-uml-canal-actual-final-2026-10-12.md) i [manifest](27-manifest-canal-local-2026-10-12.json). #770 ja fusionada; aquest nou lot queda **local, sense commit/push**, per revisió i pujada manual. 10/38 dependències de pantalla absents; canal MySQL/HTTP 48/48 PASS i SIF 121/121 PASS. **UC-001 NO TANCADA; producció i desplegament no acreditats.** Les afirmacions següents són fotografies anteriors.

**Represa individual 12/10/2026:** [fitxa i matriu per acció](20-represa-cobertura-i-fitxa-2026-10-12.md), [UML de quatre perspectives](21-uml-quatre-perspectives-2026-10-12.md), [proves i pendents](22-proves-evidencies-i-pendents-2026-10-12.md), [manifest de fonts i dependències](23-manifest-fonts-i-dependencies-2026-10-12.json). **UC-001 NO TANCADA:** 91 tests SIF locals PASS, inclòs HTTP loopback signat; 324 assertions intranet i 9 camins CLI PASS. Falten 23/33 dependències de pàgina, sessió real i proves de canal/entorn. Producció PENDENT; cap desplegament acreditat. Les seccions següents conserven les fotografies dels lots anteriors.

**Reconciliació canònica:** 09/10/2026; base inspeccionada `main@3951b6a0d2e4513b7b65e92f855929c87371e8f8`.

- [00 — Fitxa funcional i quatre estats](00-fitxa-i-estat-2026-10-09.md)
- [01 — Inventari codi, originals i matriu d'accions](01-inventari-i-tracabilitat-2026-10-09.md)
- [02 — UML ACTUAL codi desenvolupat / FINAL](02-uml-actual-desenvolupat-i-final.md)
- [03 — Proves, evidències, riscos, CI i gates](03-proves-evidencies-i-gates-2026-10-09.md)
- [04 — Primer lot executable: autorització de factura llegada](04-lot-autoritzacio-intranet-2026-10-09.md)
- [05 — Segon lot: frontera compartida actor / client / guard SIF](05-frontera-compartida-intranet-sif-2026-10-09.md)
- [06 — Tercer lot: consumidors AJAX, accions, riscos i gate de cutover](06-consumidors-ajax-i-gate-cutover-2026-10-09.md)
- [07 — Quart lot: helper CSRF de sessió preparatori, UML i gates](07-csrf-preparacio-i-integracio-2026-10-09.md)
- [08 — Cinquè lot: writers profunds, concurrència G-003 i nou gate estàtic](08-writers-concurrencia-i-gate-2026-10-09.md)
- [09 — Sisè lot: flag del guard SIF fail-closed i regressions](09-guard-configuracio-fail-closed-2026-10-09.md)
- [10 — Setè lot: coherència del contracte count/has_more del guard SIF](10-g013-contracte-resposta-sif-2026-10-09.md)
- [11 — Vuitè lot: retirada preparada dels dos endpoints llegats (HTTP 410)](11-tall-endpoints-legacy-http410-2026-10-09.md)
- [12 — Novè lot: consumidors JS, tres bloquejos i gate estàtic NO-GO](12-consumidors-js-gate-no-go-2026-10-09.md)
- [13 — Desè lot: JS staged sense anul·lació llegada i gate de diff exacte](13-js-staging-sense-anullacio-legacy-2026-10-10.md)
- [14 — Onzè lot: pàgina staged amb preflight 503 i validació UC-005/007](14-pagina-cutover-fail-closed-2026-10-10.md)
- [15 — Dotzè lot: consulta UC-007 només lector, UC-005 segregada i pàgina GET-only](15-rol-lector-vs-editor-i-get-only-2026-10-10.md)
- [16 — Tretzè lot: flags UC-007/UC-005 independents, preflight 25/27 fitxers](16-flags-uc007-uc005-independent-2026-10-10.md)
- [17 — Catorzè lot: recursos JS/CSS i AJAX d'inicialització al preflight 33/35](17-gate-assets-navegador-2026-10-10.md)
- [18 — Quinzè lot: aprovació explícita SHA del bootstrap de sessió i context de lectura](18-pins-sessio-context-read-2026-10-10.md)
- [19 — Setzè lot: inventari SHA dels 33 prerequisits, sense duplicar codi](19-inventari-33-dependencies-2026-10-10.md)

**Estat:** documentació nova contrastada parcialment amb el core, **implementació core localitzada**, proves dels helpers **36/36 locals** (client SIF simulat), suite SIF/MySQL i E2E **NO EXECUTADES** en el head, desplegament **NO VERIFICAT**, **NO-GO de producció**. Les figures marcades ACTUAL són del desenvolupament a `main`, no d'una fotografia acreditada del servidor desplegat.

**Històric:** [fitxa anterior](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md) i [revalidació 07/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-001-revalidacio-2026-10-07.md). No modificar ni esborrar el passat.

**No duplicar SIF:** `sif/` conserva implementació; `original/` immutable; `codi-drive/` provinença; cap promoció cega als quatre portals.

**Avanç posterior:** `intranet/LegacyInvoiceMutationAuthorization.php` s'ha incorporat com a helper endurit no consumit per les rutes actuals de `intranet/`, amb test CLI local 13/13. Els dos endpoints AJAX i dependències continuen a `codi-drive/`, no migrats; aquesta prova **no** verifica cap flux HTTP ni resol el bloqueig CI general.

**Segon lot (09/10):** les classes compartides `SifAuthenticatedActor`, `SifInternalApiClient` i `SifLegacyInvoiceMutationGuard` han estat preparades a `intranet/` (les dues primeres bit a bit; el guard amb comprovació `ok=true`). Proves locals del guard amb client simulat: 23/23; en total 36/36 amb primer lot. **NO** equival a desplegar ni a traslladar els AJAX; client SIF real i end-to-end encara no verificats.

**Tercer lot (09/10):** inventariats els consumidors de la pantalla de factures i de la fitxa alumne, les rutes AJAX i les diferències GET/POST. S'han identificat els bloquejos de token CSRF de sessió, concurrència/TOCTOU i acoblament entre lectura i guard de mutació. **No es mouen endpoints ni JS; només queda documentat el gate amb els tests pendents.**

**Quart lot (09/10):** preparat `IntranetMutationCsrf` sense cap endpoint consumidor, amb prova CLI local específica **17/17**, hash Git contrastat i runner ampliat. És una peça de seguretat **inerta** fins a la integració de pàgina/JS/POST. **No** tanca G-001/G-002 end-to-end ni G-003 (TOCTOU), CI ni desplegament.

**Lot 5 (09/10):** inspeccionat `codi-drive/intranet-actual/Intranet.php` íntegre, `ConnexioWeb.php` i els dos AJAX. Set bloquejos estàtics confirmats i riscos nous de doble rectificativa/refund (G-010/011). Eina diagnòstica fail-closed a `intranet/tests/` i **15/15 proves locals de fixtures**; els writers/endpoint/JS reals **no han estat modificats ni executats**. Cap prova MySQL, CI, HTTP ni deploy.

**Lot 6 (09/10):** el guard SIF invocat ja no retorna silenciosament amb `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=0`/absent/invàlida: 503 als tres mutadors. Suite existent actualitzada: **28/28 PASS** local amb client stub, SHA exactes contrastats. Component desenvolupat **encara sense endpoints integrats**; G-003/G-010/G-011, HTTP, MySQL i producció continuen NO-GO.

**Lot 7 (09/10):** G-013: el guard SIF ja exigeix `count` enter coherent amb `results` i `has_more` booleà obligatori; respostes incompletes/contradictòries donen 503. Suite de casos de resposta ampliada (10 negatius/positius nous), encara sense execució PHP/MySQL/HTTP del HEAD. No hi ha AJAX ni JS migrats; G-003/G-010/G-011 oberts i producció NO VERIFICADA.

**Lot 8 (09/10):** ja consta `original/intranet/Intranet.php` al repositori: es comparen per fi els writers profunds originals (línies 14811 i 14931) amb el desenvolupament. Preparats dos tombstones independents en `intranet/ajax/alumnes/`, HTTP 410 per GET/POST/PUT, sense BD/SIF/invocació d'escriptura; test PHP CLI local 6/6, sintaxi i SHA blobs contrastats. **NO DESPLEGAR sols**: faltaria adaptar UI/JS i flux de rectificació SIF, validar MySQL/HTTP/PREPROD i acceptació conjunta UC-001/005/007. Ni una PR 410 no tanca G-003 ni acredita producció.

**Lot 9 (09/10):** contrastat original / desenvolupat de `alumnes-factura.js` i consumidor de fitxa alumne. Tres residus de cancel·lació a `codi-drive/intranet-actual/js/alumnes-factura.js` (línies 1029, 1053, 1067). Nou gate read-only i unit tests **22/22 locals**, hashes Git contrastats, JSON/exit 2 si bloquejos o 3 si pendent E2E; mai 0. **No** s'ha migrat JS, no s'ha executat el CLI real sobre checkout complet ni hi ha navegador/MySQL/PREPROD: NO-GO.

**Lot 10 (10/10):** nova versió a `intranet/js/alumnes-factura.js` preparada a partir de `codi-drive/` amb el bloc de cancel·lació llegada de 100 línies suprimit i la resta byte-idèntica, preservant UC-005 i UC-007. Auditor de diff estricte sobre SHA de procedència, fixtures **25/25 PASS locals PHP 8.4.24**. Encara no s'ha promogut la pàgina ni validat JS complet amb Node, E2E, MySQL o PREPROD. **NO-GO de deploy i cutover**.

**Lot 11 (10/10):** `intranet/alumnes-factura.php` candidata (503 de fàbrica), helper `Uc001InvoicePageCutoverGate.php` amb 3 flags, manifest JS aprovat, 26 fitxers/3 SHA fixats; si totes les dependències són completes fa lectura autenticada UC-007 i exigeix rol UC-005 abans de generar CSRF. Smoke local GET/POST/PUT **3/3 PASS** amb PHP 8.4.24, SHA local=GitHub del PHP i helper, sense HTML ni dades de sessió en estat bloquejat. Unit tests addicionals escrits per executar amb el checkout complet; no s'han executat E2E. **El canal continua NO-GO per a PREPROD i PROD.**

**Lot 12 (10/10):** corregit l'accés a la pàgina per a rols amb consulta UC-007 sense edició UC-005; ara reben HTML read-only, `enabled=false`, CSRF buit, i es revalida el dret de lectura després del refresc de rols. Només GET quan la porta estàtica passa; la pàgina segueix 503 per defecte. `Uc001InvoicePageActorMode.php` i prova **21/21 PASS PHP local amb SHA Git idèntic**, més test amb mocks de pàgina real **escrit però pendent d'execució**. Gate passa de 26 a 27 dependències. Encara NO-GO de desplegament.

**Lot 13 (10/10):** corregit l'acoblament global dels flags: UC-001+UC-007 són prerequisits per consultar, UC-005=0/absent/buit passa a ser mode lectura sense carregar `SifRectificationAccess` ni generar CSRF; UC-005=1 activa requisits addicionals. Valors ambigus no passen el preflight. Gate 25 fitxers només lectura i 27 quan rectificació activa, 3 SHA fixats; proves de fixtures i runtime mock ampliades. **Main/producció encara no acreditats, no desplegar.**

**Lot 14 (10/10):** el gate del lot 13 ometia 8 recursos consumits realment per la pàgina i el JS (`ajax/mostrarMain.php`, `js/general.js` i 6 CSS locals). Ara són obligatoris: **33 fitxers per consulta UC-007 / 35 amb UC-005**; inspecció de l'arbre: **9/33 presents, 24 absents**. Test d'inventari i no-vacuitat **35/35 PASS PHP local**, gate i test amb SHA Git exactes (JS de prova per al marcador mostrarMain, marcador contrastat amb el JS real de GitHub). No s'ha executat el runner complet ni E2E; **NO-GO de deploy**.

**Lot 15 (10/10):** dues aprovacions de SHA Git blob explícites per `inc/comprovarSessio.php` i `LegacyInvoiceReadContext.php`, sense valors automàtics procedents de les PR draft UC-007 #409/#417. Fitxers absents, pins incorrectes i deriva posterior mantenen el **NO-GO**; el recompte 33/35 no canvia. Test local de fixtures **28/28 PASS PHP 8.4.24** amb SHA idèntic al publicat; execució completa de l'altre test i de MySQL/HTTP/PREPROD pendents. Els hashes no són una auditoria de seguretat. 

**Lot 16 (10/10):** inventari automàtic contrastat dels 33 prerequisits de la pàgina: **9 presents a `intranet/`, 10 dependències històriques idèntiques, 10 deltes respecte d'`original/` i 4 components nous només a `codi-drive/`**. Decisions per SHA complet al [manifest de procedència](../../../00-control/03-inventaris/uc001-dependencies-sha-2026-10-10.json). Els 10 recursos sense canvis no es dupliquen en aquesta reorganització; cal verificar la distribució base a cada entorn. `SifInternalApiClient.php` a `intranet/` ja ha avançat respecte de la còpia de contrast: **no sobreescriure**. Cap prova de producció, **NO-GO**.

</details>
