# UC-090 — Descompte validat després de la compra

## Integració main verificada — #1295, 28/10/2026

**DESENVOLUPAMENT COMPLET A MAIN (codi UC-090) — PR #1295 fusionada i validada a GitHub.** Commit de fusió `114f744b19020754465f27495a38a13b940c0ad1`, pares `ab65afea8a6fbf55f2415f5cb43deccd30980f7a` i `544ac314d3beb69a3205c792d737745afefb4d53`; arbre `dec93fd4b7575a0063a8ab2a7b1690253712807e`. Lectura de la branca `main` després de merge: el mateix SHA. El compare `main@114f744` contra aquest commit és idèntic (0 ahead/0 behind). GitHub confirma `merged=true`.

**Proves natives efectuades abans del merge:** 168/168 PASS PHP 8.4.24 en 9 runners del codi de la candidata, 9/9 blobs de tests comparats amb main; el writer monetari `b2cf43603172a2d6905bef78cf3becfee0eed1cb` i el test `1cbe178d1acba33c09991dd8aed8705521f874bc` coincideixen a `main`. El guard de replay `257c011c2232c6ac786874d90813e562a777a0bc` i test `0b7d50a1d2f508d9334dbefa36ee625f04b37f6c` també. No s'han reexecutat 168 tests després del merge: el seu codi SHA és idèntic. El wiring de 12 contractes d'entrada/servei/migració ha estat inspeccionat (no HTTP real).

**NO desplegat; entorn ajornat a #1403:** MySQL8/DDL, host, PSP/banc, SMTP, HTTP E2E, AEAT; la CI remota presenta `failure` sense logs fiables; cap PASS remot afirmat. Sense FTP, execució de migracions, flags, credencials, transferències, correus o factures reals. Casuística especial: **PENDENT VALIDACIÓ FISCAL**. [Acta postmerge](42-integracio-main-2026-10-28.md), [evidència nativa](../../05-proves-i-evidencies/UC-090/2026-10-28-tancament-codi-natiu.md).

---

## Estat històric anterior al tancament de codi, 28/10/2026

**Integració tècnica de main a la branca: COMPLETADA. Desenvolupament funcional global UC090: PENDENT. PR #1295 no fusionada a main. Sense desplegament.**

L'estat funcional no es bloqueja per les proves d'entorn ajornades. Es manté pendent perquè encara hi ha recorreguts de codi limitats a una factura F1 completa i un pagador directe. No s'ha reclassificat aquesta limitació com a mera QA pendent.

## Reconciliació publicada

El main `ebc252d5fbe687741405b14262c1feddb821b272` s'ha incorporat a la branca UC090 mitjançant la PR inversa **#1385**, amb destí `integrate/uc090-main-20261028`, no main. Merge `7f3051eee724a1d8fe7d382512c622063691cb2b`; restauració del codi combinat `e54ba085fe27e4bb8194ec1a09c70ea649632fd6`; ajust del test de dependències `ea4adb44beee3340efbb933846dff75f3cc97e3c`.

La branca funcional s'ha avançat per fast-forward amb comprovació del SHA esperat, sense force. **0 commits per darrere del main revisat**. Queda superada la manca d'integració dels 815 commits que es citava als talls anteriors; no tornar-la a presentar com un bloqueig vigent sense una nova comparació.

[Dossier 34 — canvis, pares i límits de la integració](34-reconciliacio-main-2026-10-28.md).

Canvis funcionals reconciliats:
- El builder de saldo usa la implementació decimal exacta de main i la identitat pròpia de cada compensació. No hi ha una segona implementació monetària per a UC090.
- `CreditBalanceService` incorpora els controls actuals de main i conserva el rebuig d'un saldo de replay amb precisió invàlida. Respecte del main revisat només queda aquest canvi específic d'una línia.
- `RedsysPaymentIntentService` conserva els circuits per receptor UC088, els snapshots bancaris i `SensitiveDiscountPaymentFence` actuals. S'hi afegeix el guard UC090 abans de crear o reutilitzar una intenció CURS/USOC. El diff verificat respecte de main és una única substitució local de la crida de persistència; no s'ha sobreescrit el servei amb una versió antiga.
- S'han conservat els guards de curs, PACK/GRUP i enllaços UC090, el fingerprint fiscal aprovat i el registre de decisions. La resta de desenvolupaments de main procedeixen de la fusió normal de Git.

## Recorrreguts presents al codi

El perímetre directe implementat inclou sol·licitud i justificants de Secretaria, preu autoritzat, concessió comercial, correcció fiscal amb decisió humana UC074 i emissor UC005, conciliació postfiscal, petició d'elecció, identitat i mandat, consentiment privat, saldo canònic UC029, registre UC028 d'una devolució ja confirmada externament, certificat terminal, outbox i worker SMTP de DEV. Els flags i les credencials reals no s'han activat.

La recuperació del saldo després d'un ACK incert usa l'acció `status` i el REQUEST_ID original, sense crear un identificador nou ni reenviar una confirmació. [Dossier 33](33-recuperacio-saldo-status-2026-10-27.md).

Els guards d'intents/enllaços són presents tant als productors especialitzats com als accessos genèrics CURS/USOC i a l'emissió/ús de tokens. Després de la fusió coexisteixen amb els guards de preu aprovat/denegat de main. [Dossier 32](32-barrera-impagament-reintents-intents-enllacos-2026-10-27.md).

## Protecció contra downgrade de contractes familiars · 28/10/2026

La lectura canònica de preu original comprova, també amb el flag de família **OFF**, si hi ha una captura immutable ja existent. Quan s'ha capturat, rebutja la degradació al lector d'una sola F1; una fallada en consultar metadades també falla tancat. Manté compatibilitat amb instal·lacions anteriors que encara no tenen la taula additiva. Codi i test: `sif/src/Service/LateDiscountOriginalQuoteAuthority.php` i `sif/tests/Unit/LateDiscountOriginalQuoteDisabledFenceFakePdoTest.php`. [Dossier 35](35-proteccio-downgrade-familia-2026-10-28.md).

Aquesta protecció **no** converteix el flux N:M en executable: calen encara consentiment per titular, liquidació separada i recuperació acreditada. S'aplica només a la branca #1295, sense activar flags ni migracions.

## Avenç 28/10 — reserves globals de lot i previsualització per pagador

Codi en PR #1295, no fusionat: `LateDiscountFamilyPayerLotReservationJournal` incorpora una reserva per `UUID_MOVEMENT` amb PK global i la grava en la mateixa transacció que l'assignació familiar. Replay i `status` exigeixen les reserves originals i el hash immutable. DDL `000109` preparada, **no aplicada**.

`LateDiscountFamilyPayerAllocationApplication` i la ruta staff HMAC existent admeten `payer-preview`, que després de l'autorització d'expedient retorna només els lots i cèntims del pagador seleccionat. `LateDiscountFamilyPayerSlicePolicy` contrasta totals, pagadors i hashes. Indica explícitament que **no** hi ha identitat de client autenticada, consentiment, revisió bancària actual ni cap liquidació autoritzada.

Proves PHP 8.4 CLI amb PDO simulat: **52 PASS / 0 FAIL** sobre tres runners de preu, reserves i separació, fonts/tests amb hashes Git contrastats. [Dossier 36](36-reserves-i-scope-per-pagador-2026-10-28.md) · [Evidències](../../05-proves-i-evidencies/UC-090/2026-10-28-reserves-i-slices-php.md).

**Resten mancances de desenvolupament:** consentiment i mandat individuals N:M, execució de saldo UC029/refund UC028 amb selecció exacta de lots (el resolver F1 i el FIFO actual no ho permeten), i confirmació externa bancària; no són merament QA. El canal de reconciliació SMTP incert ja existeix en branca. PR DRAFT / sense merge, DDL, flags, diners o desplegament.

## 28/10 — consentiment familiar per pagador: implementació en branca, sense liquidació

**Continuació sobre PR #1295:** nous registres `uc090_family_payer_case` / `uc090_family_payer_consent` amb migració additiva `000110` preparada, **no aplicada**. Un pagador original té un CASE_ID estable derivat del REQUEST_ID i la seva clau verificada, separat d'altres pagadors del mateix contracte; la resposta REFUND / CREDIT_BALANCE no té valor predeterminat i és immutable amb REQUEST_ID. El SIF comprova mandat i representació vigents via identitat verificada del campus, prova privada, font familiar congelada i reserves dels lots originals, i conserva l'empremta exacta dels fons dins la prova. Sense cap moviment econòmic.

Els canals queden connectats de forma additiva: Secretaria `uc090-mandat-pagador-familia.php` amb CSRF, rol separat, custòdia privada i recuperació; API interna `family-payer-allocation.php` (`mandate-open/status`) amb grant `UC090_AUTHORIZE_PAYER`; Moodle `uc090-eleccio.php` amb nova ruta HMAC específica `/api/late-discount/family-payer.php`, sense canviar la d'una F1 directa. Els flags nous `SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED` i rols de mandat estan a `sif/config/uc090-fiscal.env.example`, tots OFF.

**Prova local nova reproduïda:** 20 PASS / 0 FAIL del test versionat `LateDiscountFamilyPayerLiveSourceGuardFakePdoTest.php`, amb els SHA exactes del servei i test de PR, PHP 8.4.24, `php -l` PASS i PDO simulat; la signatura HMAC familiar es va contrastar amb 3 comprovacions locals sobre el blob del signer exacte. El test versionat de registre/consentiment amb FakePDO continua **no executat** en aquest tall i no es pot imputar un PASS fictici. [Dossier 37](37-consentiment-familiar-per-pagador-2026-10-28.md) · [Evidència](../../05-proves-i-evidencies/UC-090/2026-10-28-consentiment-familia-i-lots.md).

**DESENVOLUPAMENT GLOBAL PENDENT:** queda implementar l'executor monetari canònic amb selecció exacta de lots per pagador i diverses factures, saldo UC029, REFUND UC028 només després d'atestat bancari independent, certificat terminal per pagador i outbox recuperable. `CreditCreationSourceResolver` encara rebutja F1 compartida; `EnrollmentFundMovementRepository` usa FIFO. La reserva candidata i el consentiment no autoritzen utilitzar aquests writers com si ja fossin compatibles. `main` ha avançat respecte de la branca; la conciliació de SHA final continua pendent. Validacions MySQL8/HTTP/E2E/hosting a #1403, separades del codi absent.

## 28/10 — pla monetari exacte i barrera FIFO persistent

Codi additiu en PR #1295, **sense merge a main**. La reserva UC090 es comprova ara al repartidor genèric de procedència `EnrollmentFundMovementRepository`: un cobrament congelat per a un pagador familiar no pot ser escollit per un altre consumidor FIFO. La comprovació funciona fins i tot si el flag de captura es desactiva posteriorment, sempre que existeixi la taula additiva. Si el flag s'activa sense migració, o una consulta de metadades falla, el repartidor falla tancat. La nova classe és `LateDiscountFamilyReservedLotFence`.

`LateDiscountFamilySettlementPartsPolicy` obté la distribució exacta d'un pagador autenticat per F1 i moviment original, verifica les reduccions fiscals per línia i el total en cèntims, i produeix **només un pla immutable no executable**. `LateDiscountFamilyPayerSettlementPreviewApplication` connecta el servei de consentiment real, la custòdia privada, la titularitat, les correccions UC005 de tota la família i el certificat de lots encara no consumits amb els mutex FLOW SIF. Nova API staff HMAC `/api/late-discount/family-settlement-preview.php` i pantalla read-only `intranet/uc090-pla-liquidacio-familia.php`. Flag `SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED=0` per defecte. La recuperació d'un consentiment ja registrat no queda invalidada únicament per la caducitat posterior del termini per triar.

Proves locals PHP 8.4: **16 PASS / 0 FAIL** barrera de reserves (FakePDO) i **25 PASS / 0 FAIL** política de distribució N:M (aïllada amb helpers equivalents), amb sintaxi PHP correcta de les fonts i tests locals. **No** s'han executat els endpoints HMAC ni la integració completa contra MySQL 8 o el hosting; no comptar-los com a validats. [Dossier 38](38-barrera-fifo-i-pla-liquidacio-2026-10-28.md).

**DESENVOLUPAMENT COMPLET ENCARA PENDENT:** la previsualització no grava un saldo, no registra una devolució, no crea un certificat terminal ni una notificació; cal executar cada efecte amb els `UUID_MOVEMENT` seleccionats, sense FIFO, a través dels writers canònics UC029/UC028, amb comprovació d'ACK/reintents i prova externa de devolució. El col·lector bancari independent no s'ha connectat. La revisió de dependències de `main` també continua pendent. No declarar la UC desenvolupada per aquest nou pla.

## Tall 28/10 — execució canònica familiar N:M en branca, pendent de verificació de codi

L'avanç posterior **supera les mancances històriques d'absència d'executors** descrites més avall. S'han publicat a #1295 els serveis `LateDiscountFamilyCreditSettlementService` (saldo UC029), `LateDiscountFamilyAttestedRefundSettlementService` (registrar UC028 d'una sortida bancària independent ja confirmada), `LateDiscountFamilyExactFundExitWriter` (sortides i procedència exacta dels `UUID_MOVEMENT` per F1), terminals per CASE_ID, notificació familiar SMTP amb claim un sol cop i reconciliació de l'ACK incert amb prova privada. El col·lector independent disposa d'entrada HTTPS HMAC/Ed25519 sense SSH, separada de les credencials de Moodle i Secretaria. Les pantalles mantenen REQUEST_ID per recuperació i el verificat bancari no s'infereix de formularis.

**Main reconciliat dins la branca** a `main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a`, merge `01d82312f395f4fb8f72ea6dc957c2f92b0bc4a6`. Preservades totes les peces alienes, les decisions, les proteccions UC028 i la reserva UC090; la ruta `RefundRegistrationMonetaryLineage` també evita escollir lots reservats per la UC090. Comparació: 0 commits darrere en el tall verificat. **Aquesta és una fusió main→branca, NO UC090→main.**

Noves migracions SQL **només preparades**: 000111 (terminal/outbox/credit grant), 000112 (atestat bancari), 000113 (contacte privat), 000114 (reconciliació provider). Flags DEV OFF. [Dossier 39](39-executors-familiars-i-reconciliacio-main-2026-10-28.md).

**No s'ha declarat DESENVOLUPAMENT COMPLET ni s'ha executat el merge a main:** els executors monetaris, les rutes i dues proves PHP noves estan publicats però no s'han executat sobre els seus blobs finals amb PHP/MySQL. La comprovació estructural de 14 fonts detecta delimitadors balancejats, però **no és un PHP lint ni un test d'integració**. És un paquet de codi candidat que requereix com a mínim revisar sintaxi/regressions de PHP i els contractes compartits, de forma separada de MySQL/HTTP/E2E de l'entorn (#1403). No activar diners, SMTP, DDL ni flags. [Evidència de límits](../../05-proves-i-evidencies/UC-090/2026-10-28-executors-familiars-pendent-proves.md).

## 28/10 — regressions bancàries natives amb codi exacte

**PR #1295, increment de font i proves real, no només auditoria:** la lectura `LateDiscountFamilyExternalRefundAttestation::locked` contrasta també `CASE_ID` retornat amb el cas sol·licitat, a més del filtre SQL `WHERE CASE_ID=?`; no accepta un registre que es presenti com a un altre pagador. Prova nova `LateDiscountFamilyExternalRefundLockedCaseFakePdoTest.php`. El test nou `LateDiscountFamilyRefundImporterFakePdoTest.php` executa l'importador real amb PDO simulat, incloent INSERT confirmat i replay idempotent, origen bancari, consentiment anterior al moviment, flags i incompatibilitats; **no** registra cap devolució.

**Proves verificades sobre SHA GitHub idèntics amb PHP 8.4.24 CLI:** **7 runners / 120 PASS / 0 FAIL** de font original, cobrament verificat, plans/reserves i banc. Inclou **21 PASS** de signatura Ed25519, **9 PASS** de custòdia bloquejada nova i **18 PASS** de l'importador. Els fitxers d'aquesta ampliació passen `php -l`; no són MySQL8 ni proves HTTP. [Dossier 40](40-proves-bancaries-php-2026-10-28.md).

**Estat global encara NO declarat complet:** els serveis monetaris `LateDiscountFamilyCreditSettlementService`, `LateDiscountFamilyAttestedRefundSettlementService` i `LateDiscountFamilyExactFundExitWriter` tenen codi però **no disposen encara de regressions PHP natives completes executades** en aquest tall; la CI remota falla abans dels passos, sense logs concloents. No fer merge de la PR econòmica només perquè la custòdia bancària ara tingui cobertura. Continuar diferenciant codi/no-codi de les proves d'entorn separades a #1403.

## Històric de mancances de codi (fotografia anterior, SUPERADA pel tancament de codi)

La llista següent queda conservada per procedència, no representa l'estat després del dossier 41.

1. ~~Recorregut fiscal familiar incomplet~~ — captura, classificador per F1 i ACK verificable implementats.
2. ~~No hi ha liquidació N:M per pagador~~ — executors UC028/029 amb procedència exacta i terminal implementats.
3. ~~No hi ha recuperació externa~~ — atestat bancari independent, notificació once-only i conciliació d'acceptació implementats.

## Mancances històriques originals, ja superades en codi

1. **Recorregut fiscal familiar:** ja hi ha captura de contracte complet, assignació per línia/F1, UC074 per factura i lectura dels ACK UC005 en branca; encara falten les variants que no encaixen a les fonts familiars revisades i la recuperació global de canvis postfiscals.
2. **Liquidació per pagador:** ja hi ha reserves exclusives de lots i previsualització per titular. Falta registrar mandat/consentiment de cadascun i un executor econòmic idempotent que consumeixi exactament aquests lots; els serveis UC028/029 actuals només accepten F1 directa i procedència FIFO.
3. **Recuperació externa:** ja hi ha ruta de reconciliació SMTP incert per evidència privada, pendent validació d'entorn. La devolució bancària directa disposa d'importador Ed25519, però falta una font independent real de sortida de diners i la variant per múltiples pagadors. No s'autoritza PAY a simular moviments.

Les classificacions fiscals especials continuen subjectes a revisió humana. La fusió de main aporta les dependències canòniques actuals: no considerar-les absents únicament perquè una PR històrica relacionada continuï oberta.

## Proves i activació: estat independent

Els recomptes PASS dels dossiers anteriors descriuen els seus SHA. **No s'ha reexecutat una suite completa sobre l'arbre reconciliat en aquest tall.** S'ha actualitzat `LateDiscountExactCreditMoneyPureTest` perquè carregui les dependències canòniques amb l'autoloader i rebutgi floats; aquest ajust està publicat, no es declara executat.

La comparació de commits i la inspecció dels diffs acrediten la incorporació de main i la conservació del delta revisat, no MySQL8, concurrència, HTTP interhost, SMTP, Redsys, AEAT ni hosting. Aquestes validacions continuen ajornades i no es presenten com a mancances de desenvolupament.

No s'han executat migracions, configurat secrets, activat flags, enviat correus ni efectuat operacions econòmiques. No s'ha fusionat UC090 a main.

## 28/10 — Tancament del desenvolupament de codi i condició d'integració

**Estat d'aquest tall (supera les fotografies històriques inferiors): DESENVOLUPAMENT COMPLET EN CANDIDATA #1295, amb proves locals de codi. Integració a main encara per executar/comprovar en aquesta mateixa continuació.** No vol dir PROVAT a MySQL/HTTP ni DESPLEGAT.

La ruta directa F1 i els contractes N:M estan implementats: fixació de preu abans de pagar, sol·licitud excepcional de descompte postpagament, preu i concessió aprovats, reducció UC074/UC005 per F1, selecció de lots externs per pagador original, elecció privada autenticada, crèdit canònic UC029 o registre UC028 d'un retorn bancari que ja està confirmat i signat independentment, sortides exactes de fons sense FIFO, terminal immutable per CASE_ID, SMTP one-shot i reconciliació d'ACK incert. Les sortides de diners no les ordena PAY.

S'han corregit dos defectes de codi rellevants de l'últim perímetre: (1) la captura d'un repartiment familiar congelat es recupera idempotentment després de liquidar el primer pagador, sense recalcular els fons consumits; (2) la verificació terminal requereix que cada lot d'origen reservat tingui **exactament un** consumer amb UUID, ordre i import correctes, i rebutja un consum addicional aliè. Els seus tests nadius estan versionats i executats amb els blobs exactes.

**Evidència de codi:** 9 runners PHP 8.4.24, 168 PASS / 0 FAIL (inclou 20 PASS del replay i 28 PASS del writer, en la mateixa execució local). 9/9 fitxers de test identificats pel SHA de GitHub; `php -l` dels quatre fitxers font/test nous correcte; 12/12 comprovacions estàtiques addicionals d'endpoints, serveis i DDL. La prova de writer usa PDO simulat i comprova UC029/UC028 amb dues F1, duplicats, replays i consum aliè. No s'ha provat tot el conjunt contra MySQL real ni s'ha executat l'orquestració HTTP: **QA d'entorn i desplegament ajornada a #1403**, amb cap PASS inventat de CI. [Dossier 41](41-tancament-codi-uc090-2026-10-28.md) i [evidència](../../05-proves-i-evidencies/UC-090/2026-10-28-tancament-codi-natiu.md).

**Reconciliació:** `main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a` és avantpassat de la candidata; `behind=0`, sense eliminar integracions UC028 ni altres UCs. La fusió expressament autoritzada per la responsable és únicament del codi complet; abans de declarar-la feta s'han de revalidar el HEAD de main i el SHA resultant.

**Límits obligatoris:** ni desplegament, ni FTP, ni DDL, ni activació de flags, ni credencials, ni SMS/SMTP real, ni diners/TPV, ni AEAT. Les excepcions fiscals segueixen **PENDENT VALIDACIÓ FISCAL**.

## Contracte i històric

La [decisió UC090 vigent](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md) exigeix preguntar al pagador legítim entre devolució i saldo només quan existeix superàvit real, sense opció predeterminada ni refund sense sortida externa confirmada.

[README anterior a aquesta reconciliació](README-historic-abans-reconciliacio-2026-10-28.md), preservat amb el blob exacte `3d2a005266e6b12426f9a96cbcc410993fd4dadd`. Conté els dossiers i recomptes històrics; les afirmacions d'integració pendent de main queden superades per aquest tall. [Històric anterior del 27/10](README-historic-2026-10-27.md).
