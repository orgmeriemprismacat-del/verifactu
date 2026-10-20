# UC-112/71 · AP: no reutilitzar REVIEW/CANCELLED, exigir rebut signat i DS_ORDER literal

**20/10/2026 · PR propietària [#1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), OPEN/DRAFT/NO MERGED · UC-112 global PARCIAL/NO-GO E2E.** No s'han activat flags, migracions, banc, SMTP ni despliegaments.

## Problema reproduït sobre la font real

El lector `PrismaStudentCourseCheckoutService::assertNoUnsettledIntent()` és una barrera del checkout Alumne PrisMa dins de la transacció SIF i bloqueig de matrícula (UC-020/UC-112).

1. Després de distingir les retirades verificades `CANCELLED` sense prova posterior, acceptava un reintent amb el **mateix DS_ORDER** fins i tot quan la intenció era `REVIEW` o `CANCELLED` **no verificada**, sense cap notificació ni pagament. També acceptava una fracció anterior amb `REVIEW` o `CANCELLED` **si existia una notificació VALIDATED i un CHARGE**. L'estat administratiu contradictori requereix conciliació, no un nou TPV.
2. La condició de fracció anterior acceptava `redsys_notifications.STATUS='VALIDATED'` amb `CONFIRMED_RECEIPTS=1`, **sense validar `SIGNATURE_VALID` ni l'IDPAG de la notificació**. El lector canònic de la UC-063 ja exigeix aquests dos controls.
3. Els JOIN/SUBSELECT de `DS_ORDER` no imposaven comparació binària. L'esquema inicial d'intents té collation `utf8mb4_unicode_ci`, però `DS_ORDER` és una identitat bancària opaca que no es pot normalitzar per majúscules/minúscules.

**Evidència de reproducció (PHP 8.4.24):** mètode original exacte (`PrismaStudentCourseCheckoutService.php@6fada70db5d7c6c3f7c30ce7ea90b51a81547b76`, 3.164 caràcters, FNV-1a `74b3df01`), extret a classe de prova amb `PDO/PDOStatement` sintètics: **14 PASS / 4 FAIL** en els casos d'estat. Després d'endurir l'estat, quatre comprovacions negatives de signatura/titularitat continuaven fallant; no és una hipòtesi basada només en un grep.

## Correcció de codi selectiva a #1181

- Commit [`d3538bb9`](https://github.com/orgmeriemprismacat-del/verifactu/commit/d3538bb9cbfbe6b6d28a3dbfdb7c3e83b1644bb5): quan la retirada verificada no s'ha reconegut abans, **només** es pot continuar amb una intenció `PENDING`. `REVIEW`, `CANCELLED` no verificat, estats desconeguts o incongruents ⇒ 409 i conciliació, tant per un mateix DS_ORDER com per una altra fracció.
- Commit [`ddab85a8`](https://github.com/orgmeriemprismacat-del/verifactu/commit/ddab85a8297772d1f1b5edfa0b5a51a642df81b0): a les fraccions anteriors CURS notificades requereix simultàniament **notificació VALIDATED, `SIGNATURE_VALID` [1/'1'/true], `IDPAG` canònic i exacte si és present, un sol CHARGE confirmat en SIF i un DS_ORDER literal**. SQL afegeix `BINARY n.DS_ORDER = BINARY i.DS_ORDER` i `BINARY p.DS_ORDER = BINARY i.DS_ORDER`. El `IDPAG=NULL` històric només es permet a un rebut igualment signat; el `IDPAG` de la matrícula mai no es dedueix d'aquest NULL.
- **Preservació explícita:** primera matrícula sense intents, reintent d'una intenció `PENDING` idèntica, fracció CURS anterior signada i liquidada, retirada `CANCELLED` bancàriament verificada i neta. **No** es cancel·la una matrícula impagada (UC-106) ni s'emet una factura o càrrec fictici. La barrera general de cinc fonts, el guard transcanal i el settlement continuen operant independentment.

**Fonts noves:** `sif/src/Service/PrismaStudentCourseCheckoutService.php@7e077fd139c2ba7e28eb51c907b7107105a71223`. Regressió afegida al **runner propietari existent**, no duplicat: `sif/tests/run-uc112-specialized-bank-reuse-no-db.php@9214ee8f99a804353992af349bd6700f038e8496` (commits [`45fe55e7`](https://github.com/orgmeriemprismacat-del/verifactu/commit/45fe55e7c906357b36ab4a25531c5ede8afea677) i [`cfcf7fe4`](https://github.com/orgmeriemprismacat-del/verifactu/commit/cfcf7fe4a98522abfcfcf24dadcbd7b67f3ae81b)). Tres noves regles al gate `sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs@ed65f8abe78a1d90e22b912064d0b6ab73cdd660` (commit [`4fc57993`](https://github.com/orgmeriemprismacat-del/verifactu/commit/4fc57993a2767a21b59d8a6186fc952af58101ab)).

## Proves realment executades

| Prova | Resultat | Què acredita |
| --- | --- | --- |
| PHP 8.4.24 natiu, mètode de 4.935 caràcters/FNV `709d461c` igual al blob GitHub | **28 PASS / 0 FAIL**, `exit 0`, lint PASS | 24 casos funcionals amb PDO fals i 4 condicions SQL de font |
| Mutació que elimina `SIGNATURE_VALID` | **2 FAIL esperats** | La regressió detecta rebut no signat |
| Mutació que elimina comprovació IDPAG notificació | **2 FAIL esperats** | Detecta titularitat incorrecta/no canònica |
| Mutació que elimina barrera REVIEW/CANCELLED | **4 FAIL esperats** | Reprodueix els quatre errors inicials |
| Mutació que elimina `BINARY` de cobrament | **1 FAIL esperat** | Detecta absència del predicat literal, no simula MySQL |
| Restauració dels mètodes exactes | **28 PASS / 0 FAIL** | Sense cap mutant al codi publicat |
| Gate JavaScript de contractes sobre 20 blobs de GitHub | **55 PASS / 0 FAIL** i **6/6 fixtures** | Codi i regressions referenciades, executats en V8 amb lectura simulada |
| Gate pre-TPV vigent | **11 PASS / 0 GAP** | Predicats estàtics del checkout CURS |

[Evidència de fonts SHA, fingerprints, resultats i límits](../../05-proves-i-evidencies/UC-112/2026-10-20-ap-signed-receipt-native-check.json).

**Comprovació funcional complementària del guard transcanal compartit:** `RedsysPaymentIntentService::assertNoCompetingUnnotifiedCourseIntent()` extret exactament del blob GitHub `0ebf89678cdcd29866acf2025b1debfc327a13c3` (1.763 caràcters, FNV `07ff4108`) ha passat **17/17 casos PHP natius**, amb repositori d'intencions i PDO simulats. Els mutants que ometen la coincidència d'UUID, PENDING o la transacció fallen respectivament **1, 2 i 1** casos esperats; la restauració retorna 17/17 PASS. Aquest resultat és del **mètode real extret**, no de la classe genèrica completa ni de MySQL.

**NO EXECUTAT / NO-GO:** runner PHP especialitzat complet amb totes les classes, suite de 37 subprocessos al checkout íntegre, JOIN de `BINARY` en MySQL real i concurrència, Redsys i banc amb signatura, worker CHARGE, AEAT/PDF/SMTP, DEV/PRE/PROD i paquet físic. CI de GitHub havia informat `failure` amb jobs sense passos/amb logs no accessibles en aquesta infraestructura; això no acredita ni PASS ni FAIL del codi PHP.

## Procedència i dependències

`main` inicial `2e896a69ed75921cf65d157b1264f8590341eec5`, rellegit més recentment `d195e5a2b8d5057ab6bccd0eb3c6e5841db9341a`; sis commits/5 documents UC-116, **sense solapament** amb els tres fitxers d'aquesta correcció. La PR #1181 és la candidata d'integració selectiva de #1096, #1098 i #976. El repositori compartit `RedsysPaymentIntentRepository::findUnnotified()` encara usa LEFT JOIN sense `BINARY`, i és propietat també de #976/#856: defecte de codi potencial advertit al [comentari #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6282800215), sense crear-ne una versió competidora a #1181.

**SUPERADA PER aquest dossier** la conclusió que `VALIDATED + CHARGE` o `DS_ORDER` igual per collation són suficients per desbloquejar una altra fracció AP; no supera la decisió de recuperació [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md): reemissió només amb tancament bancari definitiu sense càrrec, documentat. UC-115 PAUSADA; F-01/F-03 no activats.

**Implementat en candidata #1181, NO MERGED i NO desplegat; UC-112 PARCIAL / NO-GO E2E.**
