# UC-112/52 · Reús CURS: només col·lisió MySQL 1062, mai error d'integritat genèric

> **19/10/2026 — COHERÈNCIA D'ESTAT I PUNTER BANCARI DEL CURS (BRANCA #1096, NO MAIN).** `CoursePaymentCommercialStager.php` passa de `b7d58ff9bd9b3bbcca5f0a5bef0b7b7cb3226adb` a **`199970d1217543f5f30ff684262428f27803157c`** (commit `461432ae`). Ara `stage()` i `attachIntent()` bloquegen registres parcials: `INTENT_CREATED` sense `UUID_INTENT` i `READY_FOR_PAYMENT` encara enllaçat. Només el circuit de retirada bancàriament verificada pot tornar atòmicament a `READY_FOR_PAYMENT + UUID_INTENT NULL`, preservant el règim de no reemissió per silenci/caducitat. Regressió fakePDO ampliada **en 6 casos** (blob `ed2a4cb00c57ba5a3481c51da0d73d2f804abf8a`) i source gate **52/52 PASS** (`707bb4eb0bf7390eaa77fd358d8cd88b0161ffdf`), fixtures JS 6/6 PASS. PHP 8.4.24 sobre els dos mètodes literals extrets i comparats per longitud/FNV amb GitHub **8/8 PASS**, mutacions READY i INTENT_CREATED **4 FAIL esperats** cadascuna, restauració **8/8 PASS**; el mètode complet `attachIntent()` (1.396 caràcters / FNV `82943f1c`, exactament igual al blob GitHub) en classe aïllada amb PDO/repositori simulats **12/12 PASS**, amb eliminació intencionada del guard **10 PASS / 2 FAIL** i restauració **12/12 PASS**; mutacions de gate JS **51/52 amb FAIL esperat** cadascuna i restauració 52/52. **SUPERADA PER aquesta nota només l'atribució dels 20.379 PASS natius històrics al blob vigent**: aquells eren vàlids per `b7d58f...`; el **runner PHP complet fakePDO amb el nou blob `199970d...` NO EXECUTAT** en aquest lot. [Evidència exacta](../../05-proves-i-evidencies/UC-112/2026-10-19-commercial-intent-state-pointer-coherence.json). No són proves MySQL real, TPV, AEAT, SMTP ni DEV/PRE; UC-115 PAUSADA; UC-112 PARCIAL / NO-GO E2E.


> **VERIFICACIÓ POSTERIOR AL NOU BLOB — 18/10/2026.** Les afirmacions històriques de «runner PDO complet NO EXECUTAT» de més avall queden **SUPERADES PER** aquesta reexecució focalitzada: PHP **8.4.24**, servei CURS complet `CoursePaymentCommercialStager@b7d58ff9bd9b3bbcca5f0a5bef0b7b7cb3226adb`, validador `CourseIntentSnapshotValidator@b4a64958d7106a5db00baf982f6c37377f9eb90f` i repositoris originals: **57/57 PASS** de replay i integritat SQL simulada, més **10.183/10.183 PASS** del validador i **10.139/10.139 PASS** de saldos; **12/12 lints**, totals **20.379 PASS / 0 FAIL**. Els 12 PHP s'han reconstruït de GitHub amb blobs exactes (`git hash-object`); tres processos amb `exit 0`, `stderr` buit i `stdout_sha256` publicat a [l'evidència post-1062](../../05-proves-i-evidencies/UC-112/2026-10-18-php84-three-runners-updated-stager-20379-pass.json). **Prova addicional post-1062:** els tres runners complets s'han executat també en **UTC, Europe/Madrid i Asia/Tokyo**: **9 processos PASS, 0 FAIL, 61.137 assercions repetides**, stdout de SHA-256 exactament igual per runner en les tres zones. És *smoke* de congelació comercial (no prova específica de TTL/expiració). Prova de mutació red/green local: reintroduir temporalment l'antic `if ((string) $exception->getCode() !== '23000')` provoca **54 PASS / 3 FAIL, exit 1** a les tres regressions de FK/SQLSTATE ambigu; restituir el blob Git correcte provoca de nou **57 PASS / 0 FAIL, exit 0**. La mutació només ha afectat una còpia local i el blob final s'ha verificat. **Limitació:** PDO sintètic, sense MySQL8 real ni suite global completa; la política de recuperació bancària no canvia, UC-115 continua PAUSADA, no merge ni desplegament.

**Estat (18/10/2026): CODI PUBLICAT A #1096, NO INTEGRAT A MAIN · PROVES PARCIALS · NO-GO E2E.**

## Fonts, SHAs i propietat

- Base revalidada abans del canvi: `main@2e896a69ed75921cf65d157b1264f8590341eec5`.
- [PR #1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096), única propietària del preparador CURS. El servei `sif/src/Service/CoursePaymentCommercialStager.php` passa del blob `38222f95354951cc766f6aae8e7e0d6de003ab4a` al **`b7d58ff9bd9b3bbcca5f0a5bef0b7b7cb3226adb`** (commit `b2e280d5a7a1dd439d5a896551af881e4b17b6e9`).
- La regressió `sif/tests/run-uc112-course-staging-replay-fakepdo.php` passa de `2f5fda65454247a1657b3e359a79da63f3c3ef84` a **`581b06de8fa035747922e0fe2a8e49005450e32b`** (commits `b14a2007af74bd32ad952d244f234e06793d85c4` i `198f7d25de4b7b8e96baac7562c79cc37f48db22`).
- La decisió [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) resta **ACORDADA** i intacta: no renovar una ordre perquè caduqui o no arribi un callback; només amb evidència bancària definitiva d'impagament. DEC-UC106 conserva la matrícula; UC-115 places continua **PAUSADA**. No és una nova decisió fiscal.

## Defecte i correcció funcional

Al `stage()` de CURS, el primer `SELECT … FOR UPDATE` pot no trobar una operació perquè un altre checkout concurrent està creant la mateixa clau idempotent. L'`INSERT commercial_operation` pot retornar MySQL **ER_DUP_ENTRY / 1062**, i aleshores és correcte **rellegir** l'operació guanyadora sota lock i comprovar íntegrament `SOURCE_ID`, classe/estat, identitat del participant, línia, preu, saldo i tax snapshot abans de considerar-la reutilitzable.

**Defecte observat al codi precedent:** el `catch (PDOException)` recuperava qualsevol codi genèric `23000`. Aquest SQLSTATE no és exclusiu de la clau duplicada: també acompanya violacions de FK o altres restriccions. Si es feia una relectura d'operació existent després d'una fallada d'integritat diferent, es podia amagar la causa original com a replay. La protecció genèrica de `RedsysPaymentIntentService::isDuplicateKeyViolation()` ja exigia 1062; CURS no era coherent amb ella.

**Canvi selectiu:** `CoursePaymentCommercialStager::isDuplicateKeyViolation(PDOException)` exigeix `errorInfo[0] === '23000'` i `errorInfo[1] === 1062`. Qualsevol altre error es propaga sense segon `SELECT`. Una col·lisió 1062 legítima continua fent relectura bloquejada i validació immutable; una 1062 sense operació concordant es propaga. Es preserva la transacció del caller, la clau `ID_INSC|IDPAG|PAID_BEFORE`, el `CAS` d'intenció, la custòdia del banc i les millores de main. No s'han restaurat `codi-drive/` ni `original/`.

## Regressions afegides al PDO sintètic

| Simulació | Resultat exigible |
| --- | --- |
| `23000/1452` (FK) amb operació preexistent | Llançar `PDOException`, **sense rerelectura ni escriptura** |
| `23000` sense errno natiu | Llançar `PDOException`, no suposar 1062 |
| `23000/1062` amb la mateixa clau congelada | Rellegir i reutilitzar sense nova operació/línia |
| `23000/1062` en una altra fracció `PAID_BEFORE` sense match | Llançar excepció original, no reutilitzar un altre rebut |
| Replay amb preu/receptor/estat fiscal alterats | Continua rebutjat pels guards existents |

La prova modificada forma part de `php sif/tests/run-uc112-selective-offline.php`, que conserva estats diferenciats `0=PASS`, `1=FAIL`, `2=NO EXECUTAT/incomplet` i 34 subprocessos previstos. **No atribuir un resultat executat a la nova prova sencera fins executar-la sobre checkout complet.**

## Proves i evidència del lot

- **PASS PHP 8.4.24, 8/8 casos purs:** el mètode exacte del nou blob ha estat executat en una classe aïllada amb excepcions sintètiques (1062, FK 1451/1452, CHECK 3819, codi absent i altres SQLSTATE); `php -l` de la prova aïllada PASS. **No és execució del servei complet.**
- **PASS V8 amb les fonts exactes de GitHub:** gate estructural UC-112 **50/50** (ampliat des del 48/48 inicial amb dues guardes de SQLSTATE 1062 i regressió PDO), gate pre-TPV **11/11**, i 9 comprovacions estàtiques específiques efectuades també de manera independent. Les dues proves JS s'han executat amb adaptadors de lectura, **no Node CLI sobre checkout físic**.
- **NO EXECUTAT en el nou blob:** runner PHP íntegre amb PDO sintètic, suite pare de 34 processos, concurrència MySQL8 amb dues sessions, Redsys/banc/HMAC, CHARGE, factura/AEAT, PDF/QR, SMTP/outbox, paquet real, DEV/PRE/PROD.
- Els **20.373 PASS** natius del dossier [51](51-runners-php-natius-curs-2026-10-18.md) corresponen al blob CURS anterior: continuen com a històric, **no** acrediten aquest canvi.
- [Evidència JSON reproduïble i límits](../../05-proves-i-evidencies/UC-112/2026-10-18-cur-sqlstate-1062-failclosed.json).

## Criteri de tancament i operació posterior

1. Executar el runner PDO complet i després els 34 subprocessos sobre la branca exacta, corregint qualsevol FAIL real. No confondre manca de checkout amb FAIL funcional.
2. Abans d'integrar, tornar a confrontar `main`, els dos PHP propietaris, els guards UC-063/116 i el manifest PAY; no fusionar la PR sense autorització expressa.
3. Posteriorment, i només en entorn autoritzat: prova de dues sessions MySQL8 (`1062` concurrent, FK i rollback) i els circuits Redsys/worker/fiscal/documental, sense alterar la decisió de recuperació bancària. UC-115 continua fora de l'abast.

**SUPERADA PER aquest dossier únicament** la interpretació que qualsevol `SQLSTATE 23000` pot ser recuperat com un reintent idempotent CURS. No se supera cap decisió funcional/fiscal aprovada, ni es declara la UC acabada. Aquest lot no ha fet merge, DDL, migració, flags, FTP, cobrament ni desplegament.
