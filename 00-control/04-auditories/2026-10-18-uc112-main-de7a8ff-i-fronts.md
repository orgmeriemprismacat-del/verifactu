# UC-112 · Reauditoria selectiva de main i fronts propietaris (18/10/2026)

**Tall verificat:** `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`. **Objectiu:** traçabilitat del recorregut de congelació pre-TPV, reús immutable i recuperació bancàriament verificada, sense copiar el codi d'altres fronts. Aquesta auditoria és estàtica de GitHub i no és una certificació d'entorn o desplegament.

## Decisions i límits d'acceptació

- Llegits `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, registre de decisions, protocol d'11/10, `DEC-UC112-RENEWAL-2026-10-16-01@df79bd23b0ca882f40330ec87be2b6e4878c01cd`, dossier `UC-112/README@e6d8d293a8eaeb14fcee4489ca3c0633160fc59d` i dossier 42.
- No s'emet una segona ordre per absència de callback, KO del navegador o caducitat. Cal verificació bancària explícita de tancament definitiu i cap cobrament, evidència privada i retirada auditada. La matrícula/IDPAG no desapareixen (DEC-UC106); la reserva de places UC-115 continua PAUSADA.
- Aquesta auditoria no activa F-01 multireceptor ni F-03 escola: part del codi F-03 fou incorporat a main per #1151, però això no autoritza el seu ús ni prova el seu E2E. No s'ha adoptat una regla nova de capacitat, preu o fiscalitat.

## Traça de codi i errors

WEB/pàgina de confirmació i accés a pagar → PAY API HMAC `sif/public/api/redsys/intents/create.php` o endpoint específic CURS/GRUP/PACK → stager comercial, snapshot i `redsys_payment_intent` → Redsys → callback signat, journal, notificacions i cua → worker i conciliació/CHARGE → `InvoiceService`/assignacions/comprovant fiscal i outbox dels canals respectius. La creació de l'intent **no** implica factura, plaça reservada, correu o document enviat.

- `DS_ORDER`, terminal, moneda/import i origen es comparen al reús; PENDING caducat, no PENDING, snapshot divergent, custòdia bancària o journal incoherent no són un èxit idempotent. MySQL 1062 només autoritza relectura i verificació del vencedor, no un segon assentament.
- Primera autorització tardana: `RedsysCallbackService` reté `REVIEW` i evita processar-la com una confirmació ordinària. El lector d'estat i el journal signat poden també retenir `REVIEW`; errors SQL no han de convertir-se en PENDING.
- Recuperació: `VerifiedCourseIntentRetirementService` i `VerifiedSharedIntentRetirementService` utilitzen locks i verificació bancària; registre `redsys_verified_intent_retirement` preparat. CLI privada DEV/TEST, preview per defecte, sense nou càrrec; revalidació de les condicions originals en tornar al checkout.
- Canvis posteriors al cobrament, les notificacions, el document fiscal i la coherència de `payment_transaction`/`payment_allocation` són dependències d'altres UC; no s'acrediten a partir del servei d'intenció.

## Matriu de procedència verificada, no de diferències automàticament incorrectes

| Fitxer / frontera | Blob exacte | Estat i acció |
| --- | --- | --- |
| `sif/src/Service/RedsysPaymentIntentService.php` | `516fd963e7b4d9b43b50977a4219a53ed23cd01c` | Adaptat i integrat a main (#1077 + #1151); preservar protecció de custòdia/F-03, no tornar a promocionar #852 |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | `b763365cd0ca8178dc6988b0a43c029d7bc9c5c7` | Adaptat/integrat a main; #976 conserva altre desenvolupament GRUP, no copiar-ne el conjunt |
| `sif/src/Service/RedsysPackPaymentIntentService.php` | `6dd4ecb02d8889fd2ee755cce871e967713dbbe3` | Ja consolidat a main per a UC-112; #856 conserva F-01 i altre codi en branca |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | Ja consolidat, inclosa correlació del callback #875; no reintroduir callback legacy |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | `f648618e9255a8a7a27aba44d4fe32b8328ff205` | Integrat amb guards UC-116 posteriors; preservar en reconciliar #1096 |
| `sif/src/Service/CourseIntentSnapshotValidator.php` | `da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1` | **Pendent de promoció de #1096**, candidata `b4a64958d7106a5db00baf982f6c37377f9eb90f`: saldo congelat, alias, contracte i rebuts |
| `sif/src/Service/CoursePaymentCommercialStager.php` | `a0ab69ce8be17fd3a87f80b97d6f305ed43366c8` | **Pendent de promoció de #1096**, candidata `38222f95354951cc766f6aae8e7e0d6de003ab4a`: transacció obligada, contracte i replay fiscal |
| `sif/src/Service/VerifiedIntentRetirementService.php` | `698585c38ab158ac98e9f1f7cb609c59b2ae238a` | Ja consolidat a main; no fer retirada sense prova bancària |
| `sif/src/Service/VerifiedCourseIntentRetirementService.php` | `60b25b66ce8aae52022557544fdb85835ca675f0` | Ja consolidat a main; CLI DEV/TEST i DDL pendents d'entorn |
| `sif/src/Service/VerifiedSharedIntentRetirementService.php` | `7513656a93da9d78ac3a526f24021829b150ee03` | Ja consolidat a main; preservar cobrament i factura previs |
| `web/realitzaPagamentAutomatic.php` | `25dec43354acb7d369650c93e8800129b2ee87d4` | **Adaptat** a WEB, no restaurar via fiscal legacy; tall incoherent 503 / retirada 410 |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` | `ac648c72925675afa451a1c80a940a9ce0329171` | Font de procedència, no promoció directa |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | Històric substituït; no copiar el callback ni les mutacions fiscals antigues |
| `web/ajax/enviarInscripcio.php` | `1268f890a1018eb9e694fc6420eb4a186c57c9d9` | Adaptat, preservar canvis actuals i els fronts d'alta UC-106/107 |
| `codi-drive/web-actual/ajax/enviarInscripcio.php` | `8bbb14c764ca4e576ef5da61812e7a3775a5c970` | Procedència, no aplicable en bloc |

El SIF canònic no té un homòleg 1:1 als callbacks d'original. Les diferències de seguretat i fiscalitat respecte a `original`/`codi-drive` són adaptacions deliberades, no motiu per tornar a copiar.

## PR verificades i propietat

- **A main:** #875 (correlació), #981 (guards temporals GRUP/PACK), #984 (CURS/USOC + `DS_ORDER`), #989 (proves/documentació), #993/#998/#1001 (lectors i retirada), #962 (frontera monoreceptor), #1077 (guards bancaris i recuperació), #1151 (consolidació selectiva UC-063 i codi F-03 NO-GO).
- **Oberta DRAFT, no integrada:** [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096) HEAD `ef50d741a63be0f26580b31cfd2ad2fc3bbf5739`, 26 paths, dels quals només dos PHP productius són els guards CURS indicats. També conté proves, dossier 47/48 i l'antic lot #1155, tancat sense merge; no generar un tercer compositor ni una PR competidora.
- **Oberta DRAFT d'altre abast:** #976 (GRUP/outbox/release), #856 (PACK/F-01); no declarar-les integrades per #1077. #852 es tancà sense merge propi després de la composició selectiva #1151: mirar els blobs de main, no només l'estat de la PR.
- **Documentació en branca:** `UC-112/47` i `/48` són a #1096 i no existeixen encara a main. El dossier main `UC-112/42` reflecteix el tall #1077, no resol la regressió CURS de #1096; lectura extensiva «tot el codi UC-112 tancat» **SUPERADA PER aquesta revalidació**.

## PASS / FAIL / NO EXECUTAT en aquesta auditoria

- **PASS estàtic:** HEAD main i PRs consultats a GitHub; 15 fonts amb SHA/traçabilitat; diferències de procedència WEB; els dos guards CURS absents de main però existents a #1096; identificat canvi F-03 post-#1077.
- **FAIL de cobertura main:** congelació i replay CURS encara sense els guards explícits de saldo/transacció de #1096. És un GAP de codi integrat, **no** un pagament indegut reproduït en entorn.
- **NO EXECUTAT per aquest lot:** PHP sobre checkout complet, runner Node del candidat, CI, MySQL de dues sessions, callback HMAC HTTP, prova bancària, CHARGE/F1, AEAT/PDF/SMTP, DEV/PRE/PROD. Les xifres PASS d'antics dossiers són evidència del seu SHA, no d'aquest tall.
- **Proves ajornades intencionadament:** banc i E2E d'entorn, migracions, flags, desplegament. No han d'esdevenir un FAIL fals de GitHub Actions amb `steps=[]`.

## Següent porta de tancament

Integració de #1096 **només amb autorització de merge** i revalidació dels 2 PHP originals/concurrència amb el main del moment; executar les suites ja preparades i el gate de 11 contractes sobre el checkout real quan es disposi d'entorn local. Després: MySQL8 locks/1062 en dues sessions, fallades entre commit/journal/job, Redsys sandbox signat i tardà, CHARGE/assignacions sense duplicació, identitat fiscal i documents, outbox, host DEV/PRE i DDL autoritzat. Cap d'aquests resultats no està certificat aquí.
