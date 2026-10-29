# UC-063/20 · Un únic lector de recuperació CURS/USOC i journal signat

**Tall 16/10/2026.** Main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; fronts abans de consolidar: #993 `1a8c7a4cc246d554912ddefede5ec62a6807f3dc`, #1001 `ef5ad7bf543b2d78fe17466710091ace9adaab72`, #998 `e828ec241dec1dd746ed9db7d4aa3e47e6e3d00c`. #998 havia avançat des de `15ecf726...`; els dos blobs de lector/runner eren idèntics, i es construeix sobre el HEAD nou per preservar el treball d'accés als canals. #852 ara `f2f4227942982356e3f63481d3d7e1eee382c88d`, preserva la reconnexió GRUP; #856 `b60bcc7e8040c741872f428c2a6f050d4156f3a3`, #862 `a876f93e44c43fbddb2c61458db3963ba12c49db`, #962 `477a20406560a09c3128502e1ec09039702ba989`: tots en branca, no main.

## Defecte i resultat

El journal append-only pot conservar un callback signat en REVIEW_REQUIRED després d'una fallada o d'un replay conflictiu sense modificar la notificació/job antics. Lector anterior: PENDING/CONFIRMED/REJECTED incorrectament aparentment normals. El probe original del front #993 reexecutat sobre el seu lector exacte dóna **8 PASS / 8 FAIL**. Aquest és un pendent de codi real, no una prova d'entorn ajornada.

S'amplia **el lector existent del front propietari #993** i es reutilitza byte a byte a #1001/#998. Cap quarta variant. Es combinen identitat literal i rebuig d'espais de #1001, CURS/USOC_ALUMNE de #993, rellotge opcional intern i fallback estricte de #998. USOC_ENTITAT/GRUP/PACK/REGAL continuen fora d'aquesta capacitat. Cap nou pagament, matrícula, factura ni renovació automàtica.

## Recorregut i dependències

1. `RedsysCoursePaymentStatusService::status` valida ordre/IDPAG i rellegeix l'intent. Identitat literal, IDPAG o canal incorrectes: 404 abans de consultar notificacions o custòdia d'un altre intent.
2. Llegeix notificació i quatre metadades del journal `redsys_signed_callback_evidence` per ordre exacta/binària, LIMIT 3. No carrega SIGNED_PAYLOAD_JSON, signatures o secrets. No demana locks, transacció ni writes.
3. Cap fila: compatibilitat amb rebuts anteriors al journal, amb les regles actuals. Una o més files en quarantena, múltiples rebuts o dades invàlides: REVIEW amb UUID fiscal/econòmic a NULL; no es presenta un job antic com a cobrament vigent. Una fila CAPTURED ha de concordar en hash, import exacte i codi amb una notificació signada i estat VALIDATED/ERROR corresponent. Custòdia sense notificació: REVIEW, no inferir impagament. KO coherent: REJECTED. Error SQL o taula absent: es propaga l'error; no fallback a PENDING ni capturar-lo com a banc buit.
4. Quan el journal és coherent o històricament buit, estat d'intenció/notificació/cua conserva el recorregut. CANCELLED sense callback roman CANCELLED; amb callback, REVIEW. VALIDATED conserva PROCESSING/CONFIRMED malgrat el TTL. Només PENDING no autoritzat aplica el termini. NULL històric no inventa caducitat; termini explícit buit, absent, no string, invàlid o amb sufix/espais exigeix REVIEW, igual que el fallback de #998. Aquesta precisió supera l'antic test #1001 que acceptava buit com a NULL; no canvia la matrícula ni allarga la intenció.
5. L'estat és presentació, no autorització de reemissió. `VerifiedIntentRetirementService` de #1001 continua refusant qualsevol evidència/callback i exigeix comprovació bancària real del tancament definitiu impagat. Es conserven DEC-UC112-RENEWAL, DEC-UC106 i l'ajornament UC-115.

El journal i els repositoris de notificacions/cua ja són canònics a main. El lector mínim replica la restricció observable de `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle` per a quarantena/conflictes però no l'invoca: aquell mètode és un guard de settlement que rebutja també KO legítim i consulta revocacions, no un projector d'estat. El status no decideix si un worker pot cobrar.

## Consolidació, proves i límits

| Peça | Classificació |
|---|---|
| Lector d'estat compartit | Adaptat de #993/#998/#1001; un sol blob exacte als tres fronts. |
| Journal, notificacions, cua i custòdia al callback/worker | Ja consolidats a main; reutilitzats sense modificar writer ni fiscalitat. |
| Probe signat de #993 | Adaptat/ampliat de 16 a 36 casos i incorporat als workflows offline. Ja no és una prova roja deixada fora de CI. |
| Fixtures d'estat #993/#998/#1001 | Adaptades només per la nova lectura real i identitat retornada; cap servei o mètode substituït. |
| Workflows | Adaptats només en regressions offline; job MySQL de #993 conservat literalment. |
| Fonts original/codi-drive | No es promociona codi antic per corregir aquest projector nou del SIF. No modificades. |

**PASS PHP 8.3.6:** UC-112, **175 casos × 3 zones = 525 execucions**, incloent els 36 del journal (108 execucions dins les 525). UC-063, pas offline exacte **124 × 3 = 372 PASS**, amb els mateixos 36 casos de journal repetits; no sumar-ho com a requisits diferents. UC-106, runner real de rellotge/fallback **81 PASS** internament en tres zones. Cinc PHP modificats lint PASS i dos YAML parsejats; job MySQL #993 intacte. Classes completes i PDO SELECT-only, no BD real. El reader no fa mutacions ni consulta preus vius.

**NO EXECUTAT:** MySQL 8/col·lació/motors/grants/concurrència/lectura consistent, banca/signatura real, HTTP/autenticació E2E, CLI --apply, worker complet, PDF/QR/SMTP/AEAT i entorns. Respectat l'ajornament de les proves d'entorn. Un resultat de CI sense passos no acredita execució; consultar els checks dels SHA publicats.

## Estat i pendents

Pendent de codi del projector signat **resolt en branques coordinades**, no main. La recuperació ordinària té motor, entrades CLI, connexions de checkout i lector completats dins l'abast offline documentat. Falta integració de candidates i reconciliació dels serveis GRUP/outbox (#852/#862) i bridge (#962); no es força un merge d'un front escolar/multireceptor per obtenir un hunk. Les variants fiscals plurals/F-01, escola/F-03, REGAL i places limitades conserven els seus propietaris i NO-GO. No donar-les per implementades a partir del lector.

**SUPERADA PER aquest dossier** la manca de projecció del journal assenyalada a UC-063/19 i qualsevol afirmació anterior d'UC-112 segons la qual revisar només intenció/notificació/cua era suficient. Els PASS previs continuen històrics amb el seu SHA. No s'edita el README UC-063 propietat #955 ni es promociona la fitxa històrica sense revalidar-la.

DOCUMENTAT/IMPLEMENTAT i PROVAT offline; no VERIFICAT d'entorn ni DESPLEGAT. UC global encara pendent d'integració i validació; cap merge, FTP, DDL, migració, flag o cobrament.
