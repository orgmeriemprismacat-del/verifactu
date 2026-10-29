# UC-063/24 · Concordança bancària i resultat terminal del retorn CURS/USOC

> **AMPLIADA / SUPERADA PARCIALMENT PER [UC-063/25 · Errors HTTP segurs i estats desconeguts](25-api-estats-i-dependencia-intent-generic-2026-10-17.md)**: nou contracte read-only d'estats i prova executable de la frontera HTTP. Les afirmacions i proves del tall /24 es conserven com a històric sense atribuir-les al nou HEAD.

**Tall del 17/10/2026.** Continuació del mateix front propietari, [PR #1019](https://github.com/orgmeriemprismacat-del/verifactu/pull/1019) (`audit/uc063-status-request-identity-20261016`). Baseline de main rellegit `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`, i revalidacions posteriors del mateix dia. #1019 continua DRAFT, no fusionada ni desplegada.

> **AMPLIA / SUPERA PARCIALMENT** les conclusions de [UC-063/23](23-finalitzacio-contracte-estat-curs-usoc-2026-10-17.md) únicament quant a les darreres garanties del lector i el recompte de regressions. Els resultats 44 + 36 estàtics i 64 microfixture del dossier anterior continuen identificats pel seu tall; no són proves natives d'aquest HEAD. Es conserva l'històric i no s'edita el README reservat al front #955.

## Situació abans de la correcció

El callback canònic `RedsysCallbackService::assertMatchesIntent` ja compara `DS_ORDER`, import, divisa i terminal abans de registrar un nou rebut. Però la **projecció read-only** de `RedsysCoursePaymentStatusService` podia llegir un rebut persistent històric o inconsistent i projectar-ne l'estat terminal sense contrastar `redsys_notifications.IMPORT` amb `redsys_payment_intent.EXPECTED_AMOUNT`. La política de retorn GRUP ja refusava imports i divises discordants; el lector CURS/USOC no tenia la mateixa barrera. Un job `PROCESSED` amb `UUID_FACTURA` i `UUID_PAYMENT` informats però `RESULT_JSON` nul, `ok=false` o contradictori també podia semblar `CONFIRMED`. El worker ja integrat a main (#994 i #1014) exigeix resultat terminal vàlid en noves escriptures, però el lector ha de fallar tancat quan inspecciona dades persistides.

**No s'ha comprovat cap frau, activitat bancària, error MySQL d'entorn ni cobrament real.** Els defectes són de coherència del contracte de lectura i s'han contrastat estàticament amb les fonts persistents.

## Correccions implementades a #1019

1. **Signatura/identitat:** es conserven els guards previs del dossier /23: HMAC i rol `PAYMENT_CHANNEL` a l'API; `DS_ORDER` literal i `IDPAG` canònic; lectura de journal signat; notificació de la mateixa ordre, IDPAG i signatura; cua `UUID_INTENT`/`NOTIFICATION_ID` coincident, errors a `REVIEW`.
2. **Imports congelats:** per notificacions signades `VALIDATED` o `ERROR`, el lector comprova import original i bancari **DECIMAL exacte** amb cèntims, sense float ni arrodoniment, i `EUR` a la intenció. Un import buit, numèric float, subcèntim, no canònic o diferent fa `REVIEW` abans de mostrar el resultat. Els camps bancaris opcionals `CURRENCY_CODE` i `TERMINAL` dels rebuts **històrics** continuen acceptant `NULL`; si estan informats han de coincidir amb `978` i el terminal congelat. Si `RESPONSE_CODE` està informat ha de ser literal (1–4 dígits) i coherent amb `VALIDATED` (0..99) o `ERROR` (100+). No s'altera l'evidència persistent ni s'interpreta un KO de navegador com a cobrament.
3. **Resultat terminal auditable:** per `PROCESSED`, a més dels dos UUID, el lector exigeix `RESULT_JSON` JSON vàlid, objecte, `ok===true` i UUID de factura/pagament exactament iguals als camps del job. Sense resultat o amb `ok=false`, errors JSON o identitats diferents → `REVIEW` sense exposar UUIDs fiscals com a èxit. És una verificació **read-only** de la mateixa fila del worker; no fa cap segon CHARGE, factura, reintent, compensació ni actualització.
4. **Compatibilitat i estats:** `PENDING` sense callback conserva la regla temporal UTC; `CANCELLED` sense callback es conserva; `REVIEW` i quarantena continuen prioritaris; `REJECTED` només per KO signat amb termes coherents; `PROCESSING` per callback validat i feina no completada. Una resposta `CONFIRMED` **només cobreix aquest intent CURS/USOC_ALUMNE**, no acredita tota la inscripció, el document PDF, ni correus.

## Fitxers i propietaris

| Fitxer | Acció |
| --- | --- |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | **ADAPTAT** al mateix lector #1019 amb `matchesFrozenBankTerms` i comprovació de `RESULT_JSON`. |
| `sif/tests/run-uc063-course-status-offline.php` | **ADAPTAT**: termes econòmics i JSON amb negatius; PDO SELECT-only i dos canals. |
| `sif/tests/run-uc063-signed-status-probe.php` | **ADAPTAT**: journal coherent i incoherent, rebuts històrics amb imports discordants i JSON terminal contradictori. |
| `sif/tests/run-uc106-course-status-no-db.php`, `sif/tests/Unit/Uc112CoursePaymentStatusExpiryTest.php` | **ADAPTATS només els fixtures** dels camps de MySQL i `RESULT_JSON`; sense alterar regles d'UC-106/112. |
| `sif/tests/Integration/RedsysCoursePaymentStatusServiceTest.php`, `sif/tests/run-uc063-mysql-races.php` | **ADAPTATS**: dos nous casos d'import/divisa i un de resultat de worker; total **13 casos MySQL** sota gates originals de test. |
| `.github/workflows/uc063-offline-idempotency.yml` | **ADAPTAT**: manté la matriu PHP 8.2/8.4 i tres zones, les regressions UC-106/112, i el job MySQL aïllat actualitzat a 13. |
| `sif/config/pay-domain-deployment.json` | **DEPENDÈNCIA d'un altre front, #976**; no modificat per #1019. |
| `documentacio/04-casos-us/UC-063/README.md` | **FRONT PROPIETARI #955**. Comentaris a la PR, sense editar en competència. |

Els altres components de creació d'intencions, callback, evidència, worker, fiscalitat, `original/` i `codi-drive/` es reutilitzen tal com estan a main. Aquest lot no afegeix migrations ni flags.

## Proves i evidència separades

| Àmbit | Resultat d'aquest tall | Què acredita |
| --- | --- | --- |
| Revisió estàtica de blobs exactes de GitHub | **45/45 PASS**, abans de l'última ampliació de fixtures; revisió final amb SHA en evidència nova | Guards, ordre dels passos, SELECT-only, fixtures i workflow. **No executa PHP canònic.** |
| PHP 8.4 local, rèplica sintètica de controls bancaris | **22 PASS / 0 FAIL**, `php -l` PASS | Contracte pur d'import/divisa/terminal/response; **no** classe real. |
| PHP 8.4 local, rèplica sintètica del resultat del worker | **14 PASS / 0 FAIL**, `php -l` PASS | Coherència `ok` i UUID JSON; **no** classe real. |
| PHP 8.4 local, rèplica anterior d'identitat | **64 PASS / 0 FAIL**, reexecutada, amb `php -l` PASS | Regles anteriors; **no** classe real. |
| Runners canònics UC-063/106/112 complets | **NO EXECUTAT** | Queden versionats a la mateixa PR per a execució amb checkout complet. |
| MySQL 8 (13 casos) i prova de concurrència | **NO EXECUTAT** | Runner només autoritzat amb `SIF_ENV=test`, `SIF_UC063_ALLOW_RESET=1`, BD local `sif_test*` i lock; mai sobre dades reals. |
| HTTP HMAC, TPV Redsys, worker complet, PDF/QR, SMTP, AEAT, hosting | **NO EXECUTAT / fase d'entorn ajornada** | Cap pagament ni desplegament efectiu. |

L'evidència de SHA, comprovacions i límits es conserva a [UC-063/24](../../05-proves-i-evidencies/UC-063/2026-10-17-concordanca-bancaria-resultat-worker.json). Les CI `failure` sense `steps` verificables no acrediten FAIL de codi; revisar per HEAD abans de atribuir èxit.

## Estat de desenvolupament

**Dins l'abast propi auditat** —alta i reús genèrics, wrapper CURS/USOC, resposta privada, correlació amb callback signat, estat read-only, journal, notificació, cua, imports i resultat del worker— existeix implementació canònica a main + candidat acotat #1019. No s'ha identificat cap altre buit executable reproduït d'aquest lector després d'aquesta ampliació. Les funcionalitats d'altres canals conserven fronts propis i gates fiscals/de PAY; no s'han duplicat. Aquest resultat no certifica tota la UC-063 com desplegada o E2E completada.

**DOCUMENTAT/IMPLEMENTAT:** en branca per les noves correccions. **REVISIÓ ESTÀTICA/PHP MICROFIXTURES:** PASS per les comprovacions indicades. **EXECUCIÓ PHP COMPLETA / MYSQL / ENTORN:** NO EXECUTAT. **INTEGRAT A MAIN:** no per #1019. **DESPLEGAT:** no. **NO-GO fins a integració autoritzada i validació posterior.**

## Addenda final — 17/10/2026, SHA i regressions

El HEAD de codi de la passada ha estat revalidat amb **57/57 PASS estàtics** sobre els 10 blobs GitHub exactes (vegeu evidència JSON /24), incloent el guard de `RESULT_JSON` i els canvis del runner MySQL. El fitxer final del servei és `428ee0501b9e51aaca50eba08768f89b77891585`; l'endpoint HMAC és `4bf54aed61da9bc1a4c87ae37f9123345fae15e7`; el workflow és `62a2af6b9792d1db87b7a7125506a2132272ffb2`.

Els **64 + 22 + 14 PASS de PHP local** corresponen a tres exercicis de contractes **sintètics**, no a les classes del checkout GitHub. El `php -l` és dels tres arxius sintètics. La nova execució GitHub Actions [38980116096](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38980116096), sobre head de PR anterior a aquesta nota `b940db412a0cc18052c572cc37d1f40dfd9822ab`, registra 3 jobs completed/failure però `runner_id=null` i `steps=null`; per tant **CI_BLOCKED/NO EXECUTAT**, no pas fallada PHP/MySQL demostrada. No s'ha fet cap canvi fiscal, escrit a BD real, rebase, merge, FTP, activació ni desplegament.

**Classificació de desenvolupament:** sense altres pendents executables **propis demostrats** al perímetre contrastat d'aquest lector. Els tests natius, el manifest/clients d'altres propietaris, l'entorn i el merge autoritzat continuen fora d'aquest tancament de codi. No equivale a UC-063 desplegada, GO ni proves bancàries realitzades.
