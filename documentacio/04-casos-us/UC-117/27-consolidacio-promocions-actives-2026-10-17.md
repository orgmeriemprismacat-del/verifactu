# UC-117 · Consolidació selectiva de promocions actives (17/10/2026)

**Abast vigent:** previsualització personal, UNIQUE, MEETING, aplicació comercial de la promoció i barrera contra endpoints llegats. **REGALA/REGAL, UC-017, UC-018 i cicle GIFT associat: APARCAT**, per decisió ja registrada i reiterada per la responsable. No és una dependència que bloquegi aquest tram.

## 1. Fonts, SHA i autoritat

- `main` de partida: `f76463b7fedddbd566518c9fcb2b9967f3ba12f6` (arbre `27a7a148fa88ace8700ba1a0ec749fa740cebf3f`).
- AGENTS.md, registre de decisions i protocol de l'11/10 consultats. **DEC-UC020C-2026-10-17-02** acordada i integrada funcionalment amb [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097), merge `951ab95ad370c952e0da47983b0f9afeaa68876b`.
- Font de preview [#1091](https://github.com/orgmeriemprismacat-del/verifactu/pull/1091), head `25b2870c97b841b568ab7ad5d27290b9c8ae4e00`. Promocionats **els tres blobs exactes** del helper i tests: `9716be157fc9d48aef69172344ab796a247d53e0`, `7eabbb394fde1e8817e8b66ba6dc54e832bc1fb8` i `ad24971530b3597f5590254541741ab766567e13`.
- Font de guard de release [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106), head `d5f5cd52e403bd881d76c622833c33fe1f6fb2d1`, blob `0b41754d6af2a5afde21d66fc34c6cf0186b6097`. Adaptat **només l'exemple sintètic** de `src/Service/GiftRedemptionService.php` a `src/Service/InvoiceService.php` per mantenir GIFT fora del tram actiu: blob provat `2fd90e33d56ba8e1479c3caebb94f0572a68ae19`. No canvia el verificador.
- [#953](https://github.com/orgmeriemprismacat-del/verifactu/pull/953) queda com a **font històrica**, no per fusionar: el helper MEETING de la seva branca té blob `341fb01574170b2dfed72e61010948508168ccde`, **idèntic a main**; l'endpoint de main és més nou i no s'ha substituït.
- Altres propietaris UC-020c/d/#1052/#978/#967 i #963: no s'han modificat `web/ajax/enviarInscripcio.php`, `web/js1619773569/mostrarInscripcions.min.js`, `CourseRegistrationPriceGuard`, `CourseRegistrationPromotionGuard`, `sif/` ni migracions.
- Les fitxes històriques de `documentacio-pendent-validacio/` **no s'han promocionat** sense revalidació. La fitxa original UC-117 V1.1 segueix esborrany global i no defineix el GO d'aquest perímetre.

## 2. Recorregut confirmat al codi de main i canvi mínim

### Previsualització personal UNIQUE
1. `mostrarInscripcions.min.js` envia `POST /ajax/obtenirDadesPromo.php` amb `promo,codi,hores,edicio,document`.
2. L'endpoint existent (blob `38688a5f45cf5749a903896f2632a24bad4c7697`) exigeix POST, consulta preparada amb coincidència de codi i exigeix exactament una fila de `promocions`. **MySQL decideix la vigència** mitjançant `VALID_NOW` / `CURRENT_TIMESTAMP`; un veredicte absent falla tancat.
3. `PersonalPromotionPreview::render()` valida titular, curs/hores/edició, `USED=0`, tipus de càlcul i import. La resposta té **11 camps**; el camp 3 (DNI) és buit, el camp 10 reflecteix `ACUM=0|1`. El canvi promocionat resol la incoherència de main, que denegava qualsevol `ACUM=1`.
4. La previsualització **no** acredita identitat, no reserva `IDPAG`, no canvia `USED`, no autoritza stacking i no genera factura ni correu. Qualsevol error comercial torna una resposta neutra `0` (les entrades HTTP invàlides es rebutgen).

### Previsualització MEETING i alta autoritativa
1. `GET /ajax/obtenirCodisPromo.php?codi=...` (blob main `ba7e2623c9902dd76aa278206a1a19b9f6e44c21`) consulta `trobades` per curs exacte, usa calendari `Europe/Madrid`, `MeetingPromotionPreview` (blob `341fb015...`) i retorna la llista de codis visibles. **És GET, no POST**.
2. La UI pot calcular un pressupost preliminar; si `ACUM=1`, consulta el primer net al WEB. Amb `ACUM=0` el codi substitueix el descompte temporal anterior i una pujada de preu exigeix reconfirmació.
3. `POST /ajax/enviarInscripcio.php` (blob `1268f890a1018eb9e694fc6420eb4a186c57c9d9`) i els serveis `CourseRegistrationPriceGuard` (`a93838b21c45f6adc4bb965477bf85d80811e935`) i `CourseRegistrationPromotionGuard` (`dafb92f3216ce27de2c1fef523d5559caca3f7e6`) tornen a llegir **dades de servidor**, preu, titular i vigència.
4. **UNIQUE:** dins la transacció WEB, relectura `FOR UPDATE`, verificació de fingerprint i `ACUM`, claim condicional `USED=1`, inserció de matrícula i prova comercial immutable; fallada => rollback. L'única combinació suportada actualment és temporal admissible + UNIQUE `ACUM=1`; un codi `ACUM=0` reemplaça la reducció temporal.
5. **MEETING:** fila i abast de `trobades` revalidats, prova de preu; no es consumeix `promocions.USED` com si fos UNIQUE.
6. **UC-106/107:** una matrícula acadèmica pot persistir sense cobrament; `USED=1` de UNIQUE correspon a matrícula comercial confirmada, no al callback bancari. Redsys KO **no** autoritza desmarcar automàticament el cupó. PAY/SIF només ha de facturar amb evidència econòmica apta; verificació de pagament i cadena fiscal general **fora d'aquestes proves offline**.

### Errors, recuperació i documentació correlacionada
- Titular equivocat, codi expirat/usat, combinació no prevista, fingerprint canviat o preu inconsistent: resposta neutra en preview o fallada/reconfirmació de l'alta amb rollback.
- Col·lisió concurrent de claim: una sola transacció pot reclamar el codi; execució real de dues connexions **pendent d'entorn**, no acreditada per tests sintètics.
- Un error de SMTP o retorn de navegador després del commit necessita recuperació UC-106/107, no reexecutar un cobrament.
- La [fitxa i UML UC-020d integrats](../UC-020/uc-020d-uml-integrat-main-2026-10-17.md) cobreixen el checkout ja a main; [UML complementari d'UC-117](28-uml-promocions-actives-2026-10-17.md) fixa la frontera de preview i la prova de release. Hi ha una **imprecisió documental puntual** al diagrama d'activitats UC-020d que diu «POST obtenirDadesPromo.php o obtenirCodisPromo.php»; la segona ruta real és GET. No hem reobert el fitxer compartit del front UC-020d, la correcció figura en aquest dossier i l'UML UC-117.

## 3. Guard de codi retirat

`web/tests/uc117_retired_legacy_endpoint_guard.cjs` llegeix l'arbre WEB i els tres arrays `sifFiles`, `webFiles`, `webRuntimeFiles` de `sif/config/pay-domain-deployment.json`. Rebutja reintroduir quatre endpoints històrics:
- `ajax/obtenirCorreusValidsPromo.php` (alta massiva històrica a `promocions`);
- `ajax/obtenirCorreusPromoU.php` (extracció de mailing/promocions);
- `ajax/obtenirDadesPromoProva.php` (GET personal amb identitat);
- `ajax/enviarInscripcio_prova_promojasom.php` (escriptor legacy GET).

També denega incloure `original/` o `codi-drive/` al manifest. **No** modifica ni esborra aquestes fonts històriques, ni afegeix un executor de drets, ni amplia el cicle GIFT.

## 4. Proves realment executades (17/10/2026)

| Test | Resultat | Prova i límit |
| --- | --- | --- |
| `php -n web/tests/uc117_personal_promotion_preview_test.php` | **PASS 31/31** | PHP 8.4.24; helper i test rehidratats amb **SHA Git idèntic** a #1091 |
| `php -n web/tests/uc117_personal_preview_endpoint_simulated_test.php` | **PASS 13/13** | Endpoint main **exacte** amb connector en memòria; sense HTTP ni MySQL real; SHA de test idèntic a #1091 |
| `php -n web/tests/uc117_personal_timestamp_contract_test.php` | **PASS 1/1** | Prova UTC existent al main, SHA idèntic |
| `node web/tests/uc117_retired_legacy_endpoint_guard.cjs --self-test` | **PASS 13/13** | Node 22.16.0; guard d'#1106 amb **única adaptació de fixture** i SHA del blob confirmat |
| `php -n -l` helper, endpoint i tests; `node --check` guard | **PASS** | Sintaxi offline, no validació de serveis |
| Contrast de manifest i `web/ajax` de `main` | **PASS estàtic** | 956 SIF / 124 WEB / 673 WEB-runtime, quatre rutes retirades absents del manifest i dels 116 fitxers `web/ajax` |
| MySQL de dues connexions, HTTP/navegador, SMTP, Redsys, PDF/QR, AEAT | **NO EXECUTAT** | Verificació d'entorn compartida expressament ajornada |
| GitHub Actions, migracions, desplegament i flags | **NO EXECUTAT** | Actions no és font de validació en aquest tall; no autoritzat activar res |

**Execució local:** proves en un checkout parcial aïllat, amb els fitxers PHP de GitHub rehidratats i verificats per SHA, sense secrets ni accessos reals. No són la suite completa del repositori. `--self-test` crea fixtures temporals pròpies i les retira.

## 5. Inventari/estat i criteri de lliurament

| Fitxer o grup | Classificació |
| --- | --- |
| `web/inc/PersonalPromotionPreview.php` i dos tests PHP | **PROMOCIONATS SELECTIVAMENT EN BRANCA** des de #1091, blob idèntic |
| `web/tests/uc117_retired_legacy_endpoint_guard.cjs` | **ADAPTAT EN BRANCA** des de #1106 (fixture de prova, sense canvi d'invariant) |
| `obtenirDadesPromo.php`, `obtenirCodisPromo.php`, `MeetingPromotionPreview.php` | **JA CONSOLIDATS A MAIN**, no tocar |
| `enviarInscripcio.php`, JS, guards comercials, snapshots i serveis SIF | **JA CONSOLIDATS A MAIN** per #1097/UC-020c/d i dependències; no competir |
| Endpoints promo històrics sota `original/` i `codi-drive/` | **SUBSTITUÏTS** en els canals canònics; conservar per comparació, NO promocionar |
| Família REGAL/GIFT de #1128 | **APARCADA / NO PROMOCIONADA**, no és bloquejant d'aquest tram |
| Verificació d'entorn de UNIQUE/MEETING | **PENDENT DE VERIFICACIÓ**, no equival a manca de codi comprovada |

**Estats independents:** regla `ACUM` ACORDADA; codi de checkout IMPLEMENTAT A MAIN; canvis de preview/guard IMPLEMENTATS EN BRANCA; tests offline PROVATS segons taula; E2E i desplegament NO EXECUTATS. Cap fusió automàtica, DDL, FTP, secrets, flag ni escriptura a `original/` o `codi-drive/`.

**SUPERADA PARCIALMENT** qualsevol frase de les PR #1091/#1106 i dossiers previs que afirmi que #1097 no és a `main`, o que GIFT s'ha de completar abans del tram promocional actiu. Es preserva íntegre l'històric original en les PR d'origen.
