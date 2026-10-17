# UC-117 — Reauditoria del codi després del merge #1097 i conciliació de #1113 (17/10/2026)

> **SUPERADA PARCIALMENT PER [DOSSIER 23](23-consolidacio-post-main-5e201-2026-10-17.md) — 17/10/2026.** Aquest dossier fixa main `0fe8a34a...`, mentre que la candidata #1113 ja conserva **per contingut** els nous blobs de `main@5e201bf307a53944bf8139250bd1d4f06792aa26` (UC116 inclosa), i el manifest ara conté **960 SIF / 124 WEB / 673 WEB-runtime** amb 1.757/1.757 rutes. No s'ha fet merge ni rebase; les proves PHP natives addicionals han passat 22+25 casos. L'estat general UC117 segueix PARCIAL / NO-GO. Les dades històriques de sota es conserven com a evidència del tall previ.

**Tall canònic revisat:** `main@0fe8a34a516c545f144fc0d2263bf378d7dc6a1d` (inclou el merge `951ab95ad370c952e0da47983b0f9afeaa68876b` de [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097)). Fonts GIFT [#1092](https://github.com/orgmeriemprismacat-del/verifactu/pull/1092)@`16bf31e96df7a24b9257b1f0948898784f842b73`; candidata de consolidació [#1113](https://github.com/orgmeriemprismacat-del/verifactu/pull/1113). [#1115](https://github.com/orgmeriemprismacat-del/verifactu/pull/1115) és una candidata solapada **no fusionada**. **No merge, desplegament, FTP, DDL, flags, secrets ni dades reals** en aquest lot.

> **SUPERADA PARCIALMENT PER AQUESTA REVALIDACIÓ** la fotografia del [dossier 21](21-integracio-1092-1097-main-2026-10-17.md) que tractava #1097 com a OPEN, `ACUM=0` com a no integrat o `TIPUS=15` com a rebuig sistemàtic. L'històric es conserva; la integració real de #1097 està descrita també a [UC-020/2026-10-17-uc020cd-integracio-atomica-main-pr1097.md](../UC-020/2026-10-17-uc020cd-integracio-atomica-main-pr1097.md).

## 1. Estats estrictament diferenciats

- **INTEGRAT A `main`:** previsualització personal POST sense DNI (no autenticació formal); `obtenirCodisPromo.php` amb coincidència exacta per trobades; el writer WEB `enviarInscripcio.php`, preu/claim CAS `promocions.USED=1` sota lock UC107 i proves temporals, dues instantànies WEB d'acumulació, lectors/guards fiscals SIF i fraccions de #1097. Inclou `ACUM=1` sobre net anterior i **`ACUM=0` substitutiu** amb reconfirmació quan passa de 80 a 90; `TIPUS=15` elegible segons els cinc indicadors documentals del contracte WEB original, no un percentatge per defecte. **Integrat no implica activat ni verificat en entorn.**
- **EN BRANCA #1113, NO INTEGRAT:** proves originals GIFT d'`ISSUE`, `CLAIM`, `RESERVE`, `CONSUME` i `RELEASE` amb causa i idempotència; auditor read-only d'esdeveniments; `PersonalPromotionPreview.php` accepta `ACUM=1` en consulta d'un sol codi, mai com a autorització; 29 fitxers SIF nous al delta actual, i 11 fitxers SIF/WEB que difereixen del blob de `main` (inclòs el manifest). **No adjudicar-los a `main`**.
- **PENDENT DE DETERMINAR O DECISIÓ:** transferència, caducitat, restitució/cancel·lació per família de dret diferent del GIFT especialitzat; anti-enumeració/autenticació del preview públic; compatibilitat d'altres famílies/combinacions; dades històriques i polítiques de reversió; certificació fiscal/operativa. La fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` continua en `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`, no es promociona en bloc.
- **UN ALTRE FRONT:** [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106) manté la barrera de les quatre rutes promocionals legades retirades; [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963) tracta fallback Alumne PrisMa i comparteix JS. No s'ha creat un guard ni escriptor competidor. `web/ajax/calcularPreu.php` encara passa `doc` per GET: incidència de privadesa no resolta en aquest lot.

## 2. Regressions reproduïdes per comparació de blobs i corregides a #1113

Les versions de #1113 i #1115 partien d'abans del merge #1097 i contenien **quatre regresions respecte al main real**. S'han restaurat a #1113 els blobs exactes de `main@0fe8a34...`, sense canviar la propietat d'#1097:

| Fitxer | Blob vigent de main recuperat | Risc evitat |
| --- | --- | --- |
| `web/inc/CourseRegistrationPromotionGuard.php` | `dafb92f3216ce27de2c1fef523d5559caca3f7e6` | No reinstaurar bloqueig general `COURSE_STACKED_TYPE15_PRECEDENCE_PENDING` |
| `web/js1619773569/mostrarInscripcions.min.js` | `433c953c896c786c361d2f935fe314741e26bb25` | No perdre modal de substitució `ACUM=0` i augment 80→90 |
| `web/tests/uc020cd_browser_quote_synthetic_test.cjs` | `89e0ce90423533df3bb588e9d20e88d5fb1f8537` | Conservar regressions ACUM0 i TIPUS15 a la UI |
| `web/tests/uc020cd_stacked_claim_mysqli_offline_test.php` | `5212d42847c1f1828011eb7efef6ea490f372adf` | Conservar cas legítim TIPUS15 + ACUM1 i absència de claims en el preview |

**No s'han substituït** els fitxers fiscals compartits, el writer ni els guards PRICE de `main` amb versions antigues de #1092; aquests es consideren `JA CONSOLIDATS`. El manifest PAY s'ha regenerat **partint del JSON de main en el seu ordre original** i afegint només les quatre fonts GIFT de l'overlay. Tot fitxer GIFT/preview diferent està identificat a l'[evidència de procedència completa](../../05-proves-i-evidencies/UC-117/2026-10-17-reauditoria-postmerge-1097-procedencia.json), amb SHA canònic i SHA candidat, sense copiar branques globals.

## 3. Contrast codi-drive / original

| Font de contrast | SHA / classificació | Destí canònic |
| --- | --- | --- |
| `original/web/ajax/obtenirCodisPromo.php` i `codi-drive/web-actual/ajax/obtenirCodisPromo.php` | Ambdós `89a7788773248f5b717df682ee159339ef5ad26a`; **SUBSTITUÏTS**: `LIKE` ambigu | `web/ajax/obtenirCodisPromo.php` a main, `ba7e2623c9902dd76aa278206a1a19b9f6e44c21` |
| `original/web/ajax/obtenirDadesPromo.php` i `codi-drive/web-actual/ajax/obtenirDadesPromo.php` | Ambdós `be54e211f7f05af64d3de3232140925b7af00d61`; **SUBSTITUÏTS**: GET/DNI | `web/ajax/obtenirDadesPromo.php` a main, `38688a5f45cf5749a903896f2632a24bad4c7697` |
| `original/web/ajax/enviarInscripcio.php` | `2c730d9193ff36b698d341e329a8f77273e3f089`; **HISTÒRIC/SUBSTITUÏT** amb GET | `web/ajax/enviarInscripcio.php` a main, `1268f890a1018eb9e694fc6420eb4a186c57c9d9`, no sobreescriure |
| `codi-drive/web-actual/ajax/enviarInscripcio.php` | `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; **REFERÈNCIA, NO CÀNONICA** | Revalidat funcionalment a `main` amb UC106/107, lock i fiscalitat #1097 |

Una diferència respecte de l'origen no prova un error. No s'ha modificat `original/` ni `codi-drive/`, ni restaurat GET fiscal/inscripció antics.

## 4. Recorregut i recuperació

1. **Consulta:** modal JS consulta codi personal amb POST, `PersonalPromotionPreview` exigeix titular, àmbit, `USED=0`, modes i `VALID_NOW` de MySQL, no retorna DNI. Trobades via GET separat amb codi/curs exactes. El preview **no reserva ni cobra** i la declaració del document no és autenticació.
2. **Alta WEB:** `CourseRegistrationPriceGuard` i `CourseRegistrationPromotionGuard` rellegeixen base i descompte segons decisió DEC-UC020C; revaliden import presentat, codi i titular. En transacció UC107: locks → claim CAS `USED=1` → `inscripcions` + snapshots originals/codi → journal → COMMIT. Errors de prova, lock o DDL ⇒ rollback; IDPAG i correu preparats abans poden requerir recuperació UC107 pròpia. **Redsys KO no esborra matrícula impagada ni reobre el codi automàticament.**
3. **PAY/SIF:** des de `LegacyCourseSnapshotRepository` s'exigeixen les proves WEB/snapshots originals i les dues reduccions; els builders de factura/aplicació manual o Redsys no revaliden lliurement `promocions`; congelen línies fiscals, cobertura de pagaments i fraccions sense recalcular des del navegador. Flags de bridge WEB/SIF i DDL continuen per validar separadament.
4. **GIFT UC017/018:** compra facturada i pagada → ISSUE/event immutable → preview read-only amb comprovació ISSUE → claim titular sota lock → RESERVE amb causa/idempotència → CONSUME per matrícula i prova d'esdeveniment + cobrament → notificacions via outbox. Si hi ha replay o excepció es comprova la causa original; `RELEASE` només per transició explícita i event nou, mai per KO automàtic. Les classes i diagnòstic nous són **encara #1113** i no acrediten el recorregut universal per altres famílies.

## 5. Proves executades ara i gates ajornats

- **PASS (PHP 8.4.24 real, còpia literal de blobs Git verificats amb `git hash-object`):** `php web/tests/uc117_personal_promotion_preview_test.php` **31/31**, helper `9716be157fc9d48aef69172344ab796a247d53e0` i prova `7eabbb394fde1e8817e8b66ba6dc54e832bc1fb8`. `php -l` dels dos **PASS**.
- **PASS (PHP 8.4.24, endpoint real en subprocessos, connector sintètic):** `php web/tests/uc117_personal_preview_endpoint_simulated_test.php` **13/13**, endpoint main blob `38688a5f45cf5749a903896f2632a24bad4c7697` i test candidate blob `ad24971530b3597f5590254541741ab766567e13`; `php -l` dels dos **PASS**. No són peticions HTTP ni MySQL reals.
- **PASS (Node 22 real, font Git exacta):** `node --check sif/tests/uc117_uc020cd_manifest_union_gate.cjs` i `node sif/tests/uc117_uc020cd_manifest_union_gate.cjs --self-test`: **10/10 fixtures offline**, blob `9cc4567223f8bc1f458f3932d6012315ec02e71d`. Detecta overlay incomplet, duplicats, pèrdues de main, traversal, metadades, fitxers absents i dependències SIF/WEB. No és execució del paquet complet.
- **PASS (revisió estàtica remota):** els tres arrays PAY **919 SIF / 124 WEB / 662 WEB-runtime** (total 1.705 rutes), tots presents a l'arbre Git candidat, sense duplicats ni pèrdues de `main` (915/124/662); camp `environment/kind/webScope` i ordre de main preservats. Quatre proves de regressió de merge restaurades bit a bit.
- **NO EXECUTAT** en aquest lot: checkout sencer de #1113, suites natives PHP/Node GIFT+UC020, MySQL dues sessions, navegador real, HTTP/SMTP, Redsys sandbox, AEAT, factura/PDF/QR, conciliació de dades històriques, DEV/PRE/PROD i DDL/flags. GitHub Actions amb jobs sense `steps` no acrediten PASS; no s'han rellançat.
- **FAIL observat i corregit:** pèrdua de les quatre proteccions de `main` a la candidata. **No hi ha FAIL funcional MySQL/HTTP atribuïble** sense executar els entorns.

## 6. Pendents abans d'integrar o donar GO

- #1113 segueix basada en un ancestre antic, **no és un merge/rebase del main actual**. Cal reconciliar exhaustivament i revisar `main` nou abans de sol·licitar integració; #1115 encara és solapada i manté les quatre regressions si no s'actualitza.
- Promocions i GIFT no són una política genèrica de dret. Per cada família s'han de decidir explícitament emissió, transferibilitat, titularitat, termini, reserva, alliberament, cancel·lació i restitució; cap canvi silenciós a events o factures emeses.
- Configuració: `web_dev`/`web_pre` i `sif_dev`/`sif_test`/`sif_pre` amb grants i DDL InnoDB reals; entorns WEB/PAY coincidents, flags WEB/SIF separats OFF fins a comprovació formal, cap secret al repo.
- Proves quan siguin permeses: fixture synthetic de promocions i GIFT; dues transaccions de claim, replays i excepcions; comparació modal/POST, correu i outbox; Redsys KO/reintent; pagaments fraccionats, línies fiscals, PDF/QR i AEAT; privacitat/rate-limiting logs; resultat de rollback o recuperació documentat. La verificació d'entorns s'ha ajornat fins al lot conjunt, no es declara acabada.

**Estat UC-117: CODI PARCIAL (promocions UC020 integrades; garanties GIFT addicionals en branca) / PROVES AÏLLADES PARCIALMENT PASS / VERIFICACIÓ FINAL PENDENT / NO DESPLEGADA / NO-GO.**
