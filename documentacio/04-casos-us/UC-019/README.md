# UC-019 / UC-019a / UC-019b · USOC

## Reauditoria posterior de la implementació · 17/10/2026

**VEREDICTE: IMPLEMENTADA I INTEGRADA A MAIN (abast DEV aprovat).** [Reauditoria del codi funcional, els SHAs i les fronteres WEB/PAY/SIF](2026-10-17-reauditoria-main-estat-implementacio.md). **Proves ajornades:** [matriu de comprovacions posterior a la publicació](../../05-proves-i-evidencies/UC-019/2026-10-17-proves-pendents-postpublicacio.md). La manca d'execució del CI/host no converteix el codi en parcial.

**Nota de cutover:** la via nova de secretaria i `usoc2` continua bloquejada expressament fora de DEV per les gates/decisió de 16/10. Per a PRE/PROD cal un cutover específic autoritzat; no suposar que només executar tests habilita ja producció. Aquest punt es tracta separadament de la implementació UC-019 en l'abast DEV.

**Tasca futura documentada:** [#1081 · Promoció d'UC-019 a PRE/PROD](https://github.com/orgmeriemprismacat-del/verifactu/issues/1081) — checklist de cutover de secretaria/`usoc2`, entorns i dominis, migracions, proves i autoritzacions. **PRE PENDENT · PROD PENDENT; no és feina d'implementació DEV pendent.**

## Estat vigent després del merge a main · 17/10/2026

**IMPLEMENTACIÓ DE CODI: COMPLETADA I INTEGRADA A `main`.** [PR #1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076) **MERGED** el 17/10/2026, commit `013171efcc02ba0974211900107cf104375399a1`; codi de WEB/PAY/SIF i dependències d'UC-019/019a/019b integrats selectivament de #1060, #996 i l'hook d'afiliació de #978. El manifest real conserva **904 SIF / 124 WEB / 653 WEB-runtime**.

**VALIDACIÓ I DESPLEGAMENT: PENDENTS I INDEPENDENTS DE LA IMPLEMENTACIÓ.** El merge no aplica cap DDL, no activa flags, no executa FTP ni crea pagaments. Falta executar les suites integrades quan el CI torni a iniciar jobs i, quan es pugi el codi, els tests d'host/BDD, Redsys, correus, factures i AEAT. **NO-GO d'activació**, no pas «codi parcial». Un defecte futur reobre només la feina concreta de codi afectada.

**SUPERADA PER AQUEST MERGE** tota afirmació històrica més avall que situï el writer d'afiliació #978, el guard PAY #996 o els policies de #1060 «pendents de programar» o «només en branca». Les PR originàries continuen sent fronts històrics/altres UCs i no es fusionen automàticament una altra vegada.

---

**ESTAT D'IMPLEMENTACIÓ: COMPLETA EN BRANCA D'INTEGRACIÓ #1076 (codi).** La validació al hosting i el desplegament són passos posteriors, **no són tasques de programació pendents**. Integració a `main`: encara PENDENT DE MERGE. [Criteri i traça del tancament de codi](2026-10-17-tancament-implementacio-separat-validacio.md).

**ESTAT DE VALIDACIÓ:** suites integrades pendents d'execució (runners GitHub fallen abans de steps); dades/DDL/SMTP/Redsys/AEAT/DEV/PRE pendents fins a tenir els entorns. **NO-GO d'ACTIVACIÓ**, sense rebaixar l'estat de codi. Si es detecta un defecte funcional nou, cal apuntar la classe/ruta exacta i reobrir la implementació d'aquell defecte.

> Les anotacions històriques «implementació parcial», «hook del writer pendent», «guard PAY pendent» i «NO-GO funcional» dels tall previs són **SUPERADES PEL codi de la PR #1076** en la branca d'integració, no pel desplegament.


## Integració selectiva iniciada · PR #1076

- **Branca candidata per a main:** [integration/uc019-postmerge-20261017 / PR #1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076), creada sobre `main@489c2bcff4a1dae1b95c369c171e817f199a1142`; [dossier d'integració, SHAs, dependències i proves](2026-10-17-integracio-candidata-main-1076.md).
- **Integració de codi en branca:** fonts UC-019 de #1060 i guards de #996 més *només* hook UC-019 del writer WEB propietari de #978, sense promocionar tot UC-020c. Manifest scoped 904 SIF / 124 WEB / 653 WEB runtime, tots amb font física comprovada.
- **Proves:** 34 comprovacions estructurals **PASS** sobre 16 fonts del primer commit integrat; els jobs de GitHub Actions han acabat amb error **abans d'executar passos**, sense logs disponibles. Suites PHP/Node integrades i entorn **PENDENTS, NO-GO**. Ni merge, ni DDL, ni flags, ni deploy.

## Tall revalidat 17/10/2026 — main postmerge i prova en branca

- **Main revisat:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Els components de #900/#937/#938/#985/#1025/#991/#1033/#1036/#867/#1004/#1057 ja tenen integracions a main; les afirmacions antigues «només en branca» estan **SUPERADES PER** els merges corresponents, no les seves decisions funcionals.
- **Nou dossier vigent:** [Reauditoria postmerge, recorregut, procedència, defectes, proves i dependències](2026-10-17-auditoria-postmerge-prova-denegacio.md). [Consolidació prèvia de codi al main](2026-10-17-integracio-codi-main.md).
- **Nova prova read-only en branca (NO merge):** `sif/src/Service/UsocDeniedOfferCheckoutProof.php` + runner independent, **55 PASS** amb PDO simulat; s'ha comprovat l'omissió legítima de `USOC_PAYMENT_MODEL` al lector CURS. Sense activació de checkout.
- **Nou dossier de preu afiliat immutable:** [Writer WEB preparat, lector SIF adaptat, migració additiva NO executada, provenances, 46 PHP WEB + 48 PHP SIF + 16 Node PASS, gates i crida pendent del front #978](2026-10-17-afiliacio-preu-immutable-codi-gates.md). **NO fusionar ni desplegar aïlladament:** el lector exigeix snapshot i el writer compartit encara no l'insereix.
- **Denegació AP/ordinària:** [elegibilitat AP a l'instant de denegació, barrera de crides internes, lector de curs únic i policy de tarifa ordinària amb zero deute USOC](2026-10-17-denegacio-ap-reconciliacio-data.md). Runners executats: AP 33, AP state 46, ordinària 39 i proof 64 PASS; els hooks del checkout #996 no són integrats.
- **Checkout de denegació desenvolupat als fronts propietaris:** [WEB usoc2, preu immutable, guard SIF/WEB, consentiment separat de facturació i proves executades](2026-10-17-checkout-denegacio-codi-coordinat.md). #978 i #996 ja contenen els **hooks codificats en les seves branques**, no en main ni aïlladament desplegables. En aquesta continuació: **19 PHP consentiment + 36 PHP WEB mysqli simulat + 14 Node preflight PASS**, i 13 PASS de revisió estàtica de wiring interbranques (no CI/full E2E). Helper WEB amb `ANY` SQL escapat i proves exactes per SHA.
- **Reconciliació posterior de packaging/concurrència:** [manifest additiu #978 + #1060 (909 SIF / 124 WEB / 656 WEB runtime) i restauració dins #996 dels panys de pending intents i validador estricte DS_ORDER de main](2026-10-17-reconciliacio-manifest-locks-owner.md). Guard WEB extra per no cobrar `TIPUS_DESC=4` pendent en POST directe; regressions versionades en #996, **NO EXECUTADES nativament**. Les fonts en una altra PR no es consideren integrades.
- **NO-GO:** #1058; guard PAY de denegació AP/ordinària CODIFICAT A LA BRANCA #996 però PENDENT d'integració amb les classes de #1060 i validació; quotes WEB des de #978 i hook de la congelació d'afiliació al writer WEB de #978 pendent de coordinar; helper/lector/DDL només en aquesta branca. Migracions, entorns, SMTP, Redsys i E2E NO EXECUTATS. **No confondre codi en branca, integració main i deploy.**

**Nota històrica de l'índex, 16/10/2026 (SUPERADA PARCIALMENT pel tall de main del 17/10/2026).** Les fonts històriques i les fitxes/UML originals es conserven; aquest índex no prova que el hosting estigui desplegat.

## Contracte funcional vigent

- **Afiliació ordinària:** `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT`. USOC acredita l'afiliació, secretaria aprova/denega `VALID_DESC`, l'alumne paga el 100% del preu reduït, sense deute de l'entitat.
- **Curs personalitzat finançat:** `ENTITY_FINANCING`. USOC també acredita l'afiliació i secretaria aprova/denega; WEB congela preu base, descompte contractual i net de `descomptes`, amb 10 € d'alumne i la resta USOC. No inferir import d'entitat a partir de `TIPUS_DESC=4`.
- **UC019a/UC019b (potes tècniques):** comercial `USOC_ALUMNE` i `USOC_ENTITAT` del mateix cas; comprovar les definicions de les fitxes històriques per no confondre la numeració amb els dos models d'alta.

## Documents vigents per problema

- [Denegació: oferta ordinària o Alumne PrisMa](2026-10-16-denegacio-oferta-ordinaria-ap.md): regla original ratificada, preu íntegre alumne, traça immutable i accés segur; dependència de cobrament AP #996 pendent.

- [Continuació implementada de secretaria, comunicació i accés segur](2026-10-16-secretaria-implementacio-comunicacio.md): cua paginada, revalidació pre-SMTP, token xifrat de 24 h, receptor PAY i regeneració sense diners. Resultats i pendents diferenciats.
- [Integració coordinada #900/#937/#938 (16/10)](2026-10-16-integracio-coordinada-938.md): separació comercial, lector PAY/SIF, cèntims exactes i límits E2E.
- [Tarifa USOC a descomptes #985](2026-10-16-tarifa-conveni-descomptes.md): preu contractual i cotització immutable a WEB, DDL i administració de tarifes.
- [Secretaria DEV — nova integració protegida](2026-10-16-secretaria-dev-segura.md): sessió, CSRF, HMAC, journal, CAS WEB, reintents i NO-GO de desplegament.
- [Reauditoria operativa prèvia](2026-10-16-reauditoria-operativitat-no-go.md): tall anterior; les frases «#900/#938 només en branca» queden **SUPERADES PER** els merges documentats, però la manca de cutover secretaria i E2E continua correcta a main.
- [Decisió de preus](../../../00-control/01-governanca/DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01.md) i [proposta de cutover secretaria](../../../00-control/01-governanca/DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md).

## Estat per capa

| Capa | Estat |
| --- | --- |
| Classificació WEB, tarifa finançada, quota immutable i lector PAY | Integrat a main (#900/#938/#985). DDL real/hosting encara no acreditats |
| Validació de secretaria | Port segur implementat en branca amb flag DEV OFF; no està integrat ni activat |
| Reintents i persistència SIF | Journal en main; API + CAS i sessió/web preparats en aquesta branca |
| Notificacions postdecisió | Outbox idempotent i consumidor QA-only DEV implementats en branca; cap SMTP executat, sense correu llegat |
| Accés a matrícula abans del pagament | Implementat en branca: token xifrat de 24 h, emissió al worker QA i regeneració per secretaria; receptor PAY rellegeix WEB. No és autorització bancària ni PaymentLink comercial |
| Denegació i oferta alternativa documental | Repricing AP/ordinari, oferta congelada, avís/accés implementats en #1004; guard AP de #996 pendent de prova de VALID_DESC=2. Confirmació/entorn final pendents; #963 no implementa USOC |
| Factures/payments USOC, denegacions, refunds | Segueixen les UCs fiscals/econòmiques respectives |
| Proves d'entorn, MYSQL HTTP, navegació i E2E | Pendents per al final del desenvolupament |

**NO-GO funcional PRE/PROD.** Cap activació amb simplement eliminar el 503 o amb la fusió del codi.
