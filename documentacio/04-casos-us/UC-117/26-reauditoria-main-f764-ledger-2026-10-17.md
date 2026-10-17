# UC-117 — Reauditoria del tall main f76463b7 i contracte executable del ledger (17/10/2026)

**Abast:** cicle de vida del codi promocional i del dret comercial GIFT, des de les consultes WEB fins a SIF i els consumidors necessaris. **No inclou reimplementar** UC-014, UC-020c/d, UC-017/018 o UC-106/107 ni canviar els seus escriptors compartits. Revisió estàtica sense cap desplegament, DDL, FTP, canvi de flag ni merge.

> **RECTIFICACIÓ D'ABAST, 17/10/2026 — REGALA/REGAL APARCAT.** Aquesta auditoria va revisar tècnicament GIFT, però **aquest recorregut està suspès per decisió prèvia i reiterada de la responsable** (registre de decisions de main, apartat UC-107: «REGAL/AMICS continuen aparcats»). No s'ha de reprendre l'emissió, bescanvi, proves d'entorn, documentació d'acceptació ni integració GIFT fins a una nova decisió expressa. La #1128 es conserva DRAFT/PAUSADA com a **antecedent**, no candidata a fusionar ara. L'abast **actiu** d'UC-117 són els codis i les promocions no REGALA i les dependències imprescindibles, sense reimplementar UC-020c/d ni altres fronts. La documentació de GIFT, la matriu i les proves que segueixen són **històriques**, no una llista de feines prioritzades. **SUPERADA PARCIALMENT** tota recomanació posterior d'integrar GIFT o d'exigir el seu E2E per concloure el tram promocional actiu.


## 1. Fonts i SHAs fixats

- `main`: `f76463b7fedddbd566518c9fcb2b9967f3ba12f6`.
- Candidata UC-117 [#1128](https://github.com/orgmeriemprismacat-del/verifactu/pull/1128): font abans d'aquesta ampliació `6ea1503a71c2a4c64d84bcafc1ab7bebbbdaba20`; base original `999286dba23351ee60692858e8bd337fc643520b`. El nou test és al commit `8ca64ef86989d85dc3f3d7c88c053e15530569e6`.
- Governança llegida a `main`: `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DEC-UC020C-2026-10-17-02.md` i la fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` (encara `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`).
- `main` avança **24 commits** des de la base de #1128, però la comparació de l'arbre final detecta **11 fitxers alterats a main, cap dels quals coincideix amb els 67 fitxers alterats a #1128**. Els onze són d'UC-020d (documentació/proves) i UC-116/consulta intranet. Aquesta constatació **no equival a prova de merge futur** ni autoritza modificar-los.
- Fonts històriques/alternatives: #943, #953, #1091, #1092, #1113, #1115; #1097 **ja integrada** a `main` (merge `951ab95ad370c952e0da47983b0f9afeaa68876b`); #1106 protegeix vies legades retirades i #963 és propietària del tractament de dades de `calcularPreu.php`. No s'ha recuperat res d'aquestes dues últimes PR.

## 2. Recorregut real i límits

### A. Consultes promocionals: informatives, no drets consumits

1. `WEB POST /ajax/obtenirDadesPromo.php`: entrada `promo,codi,hores,edicio,document` en cos POST. Consulta exactament un codi a `promocions`, valida titular/edició/curs/hores/vigència/ús/tipus; els errors tornen `0`. `PersonalPromotionPreview` preserva el format de 11 camps, amb la posició DNI **sempre buida**. No fa claim ni reserva; no s'han d'enviar aquestes consultes a logs com a identitat verificada.
2. `WEB GET /ajax/obtenirCodisPromo.php?codi=...`: consulta pública de `trobades` amb curs exacte i calendari `Europe/Madrid`; `MeetingPromotionPreview` filtra la finestra i retorna el contracte visual existent sense reservar.
3. El JS `web/js1619773569/mostrarInscripcions.min.js` presenta el pressupost, però `web/ajax/enviarInscripcio.php` aplica `CourseRegistrationPriceGuard`, `CourseRegistrationPromotionGuard`, el claim i la prova/snapshot de preu sota transacció. **Decisió vigent DEC-UC020C-2026-10-17-02:** `ACUM=1` s'aplica sobre el net anterior; `ACUM=0` calcula sobre tarifa original i substitueix. El canvi de preu requereix reconfirmació i la fallada de claim/snapshot bloqueja o desfà l'alta, no s'accepta el preu del navegador.
4. **Bretxa real main vs branca:** `web/inc/PersonalPromotionPreview.php` de main rebutja `ACUM=1` encara que sigui un únic codi vàlid; #1128 n'accepta els valors estrictes `0,1` per a consulta i retorna el valor a la darrera posició del contracte. No autoritza stacking ni substitueix les validacions del checkout.

### B. Regal prepagat: dret SIF amb evidència immutable

```mermaid
flowchart TD
  A[Compra regal WEB] --> B[Intent i callback signat Redsys]
  B --> C[Worker: cobrament i factura SIF]
  C --> D[GiftEntitlementIssuerService]
  D --> E[commercial_entitlement i ISSUE immutable]
  E --> F[Consulta o alta WEB de bescanvi]
  F --> G[API PAY signada: gifts/redemption/redeem.php]
  G --> H[ContextResolver: matrícula i dret reals]
  H --> I[GiftEnrollmentStager: CLAIM i RESERVE]
  I --> J[GiftRedemptionService: consum i assignació]
  J --> K[CONSUME i operació destí al SIF]
  K --> L[Reconciliació legacy i notificacions/outbox]
```

- Emissió: `sif/public/api/redsys/callback.php` només ingressa la notificació signada. El worker/handler `RedsysGiftInvoiceService` consumeix pagament comprovat i resultat de factura; `GiftEntitlementIssuerService::issue` crea/reutilitza l'operació comercial i el dret de tipus `GIFT` amb `ISSUE/SUCCESS` dins de la seva transacció. Reintentar un dret existent ara exigeix l'event original, no només la fila o l'estat.
- Bescanvi: `web/ajax/enviarInscripcioBescanvia.php` crea la matrícula i usa `SifGiftRedemptionClient`; `POST /api/gifts/redemption/redeem.php` exigeix autenticació interna signada, rol admès i `enrollment_id,gift_code`. `GiftRedemptionTrustedContextResolver` deriva titular, valor, curs, edició i fiscalitat de registres servidor, no del preu enviat pel navegador.
- `GiftRedemptionOrchestrator`: stage de l'operació acadèmica i `CLAIM → RESERVE` amb transacció SIF; `GiftRedemptionService`: `RESERVE → CONSUME`, atribució econòmica, i commit posterior. La reconciliació de `regal.USAT` es fa **després** del commit SIF. És una frontera amb dues BDs; una resposta HTTP perduda o un error de conciliació necessita reintent/idempotència i no és una transacció distribuïda automàtica.
- La previsualització `GiftRedemptionService::preview` és de només lectura i comprova `ISSUE`; `redeem` ho torna a comprovar **amb bloqueig i transacció**. Consum repetit de la mateixa destinació exigeix `CONSUME` i la `RESERVE` originals; consum per una altra destinació és conflicte.
- `RELEASE` només després d'una causa explícita, append-only; no allibera automàticament el dret per un Redsys KO. Caducitat GIFT: guard UTC idèntic per lectura i mutació, CAS també comprovat per MySQL.
- Persistència: `commercial_operation`, `commercial_operation_party`, `commercial_entitlement`, `commercial_entitlement_event`, `enrollment_fund_movement`/atribució, factura i pagament SIF originals, `inscripcions` i `regal` WEB. DDL de referència: `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql`; existeix **a Git**, no es presumeix aplicat a cap BD.
- Sortides documentals/fiscals del pagament de regal pertanyen a UC-017 i als serveis factura/PDF/QR/AEAT; la confirmació i correus passen per `GiftPaymentNotificationService`, `GiftRedemptionNotificationBundleService` i outbox. Existència del productor **no acredita** entrega SMTP ni generació fiscal E2E.

### C. Errors i recuperació

- Codi desconegut, titular/edició diferent, dates malformades, dret expirat, `ISSUE` absent/duplicat, `CLAIM` inconsistent, `RESERVE/CONSUME` sense causació original: **fail-closed**, sense inventar events.
- Doble ús o reserva paral·lela: la transacció, `FOR UPDATE`, CAS i prova append-only són barreres de codi; **cal encara MySQL real de dues connexions**.
- Fallada abans de commit de `issue/redeem/stage`: rollback SIF. Error HTTP entre stage i consume: el reintent s'ha de provar per idempotència, sense crear drets ni factures duplicades. Error posterior de sincronització legacy o outbox: és una incidència de recuperació, no permís per recuperar l'antic escriptor fiscal.
- Política d'expiració, cancel·lació, restitució/transferència i consum parcial **per famílies diferents de GIFT** encara no està resolta per una decisió aprovada. No projectar automàticament la lògica de GIFT a UNIQUE, MEETING, descomptes de novell o PACK.

## 3. Inventari selectiu i comparació amb `codi-drive` / `original`

| Fitxer/grup canònic | Estat al tall |
| --- | --- |
| `web/ajax/obtenirDadesPromo.php` | **Ja consolidat a main** (SHA blob `38688a5f...`): POST sense DNI públic. Substitueix l'original/codi-drive GET (`be54e211...`), que no s'ha de restaurar. |
| `web/ajax/obtenirCodisPromo.php` i `web/inc/MeetingPromotionPreview.php` | **Ja consolidats a main** (`ba7e2623...` / `341fb015...`), substitueixen la consulta antiga `LIKE` (`89a77887...`). |
| `web/inc/PersonalPromotionPreview.php` | **Adaptat en #1128**, no a main: `4920c1e7...` → `9716be15...`, ACUM1 només informatiu. |
| `web/ajax/enviarInscripcio.php`, `CourseRegistrationPriceGuard.php`, `CourseRegistrationPromotionGuard.php`, JS de matrícula | **Ja consolidats a main** per UC-014/020 i altres, no importar del llegat ni competir amb els fronts propietaris. |
| `sif/src/Repository/CommercialEntitlementRepository.php` | **Adaptat en #1128**: `89741eb9...` → `1deeb4f6...`; prova original i guards transaccionals GIFT. |
| `GiftEntitlementIssuerService.php`, `GiftEnrollmentStager.php`, `GiftRedemptionService.php` | **Adaptats en #1128**: nou proof del ledger i replay, no integrats. |
| `sif/src/Domain/CommercialEntitlementReplayEvidence.php`, `GiftEntitlementTransitionGuard.php`, auditor read-only, proves | **Pendents de promoció a main**; implementats a #1128 amb proves pures. |
| `sif/config/pay-domain-deployment.json` i overlay UC117 | **Adaptat additivament en #1128**: 956/124/673 de base → 960/124/673, sense eliminar entrades de main al tall de base. |
| `sif/public/api/gifts/redemption/redeem.php`, `RedsysGiftInvoiceService`, `GiftRedemptionOrchestrator`, `GiftPaymentNotificationService` | **Ja consolidats a main** com a consumidors/infraestructura; no són evidència suficient que el cicle nou de #1128 hi estigui desplegat. |
| `sif/tests/uc117_ledger_schema_contract.cjs` | **Nou a #1128** (`8ca64ef...`): comprova l'esquema persistit i els consumidors. |
| `codi-drive/web-actual/ajax/obtenirCorreusValidsPromo.php`, `obtenirCorreusPromoU.php` | **Substituïts / només referència històrica**, SQL massiu PROMONOV antic; no promocionar com a nous emissors de codis. La protecció de vies retirades correspon a #1106. |
| `web/ajax/calcularPreu.php` | **Front aliè #963** pel tractament del document via GET; no modificar aquí. |
| Cicle no GIFT de cancel·lació/restitució/transferència | **Pendent de determinar** a partir de decisions aprovades i prova de l'escriptor real; no es resol copiant el llegat. |

La diferència amb `original` o `codi-drive` no és una errada per si sola: els canvis de mètode HTTP, protecció de dades, transaccions, càlcul acumulat i separació fiscal són intencionats.

## 4. Proves i evidències

| Categoria | Resultat | Límits |
| --- | --- | --- |
| Revisió estàtica de `main`, candidata, esquemes, fonts antigues i PR | **PASS** per correspondència de rutes i absència de solapament de fitxers entre el delta revisat de main i #1128 | No és una prova d'execució |
| **Nova** prova `sif/tests/uc117_ledger_schema_contract.cjs` | **18 PASS / 0 FAIL**: cos JS executat amb les fonts exactes de GitHub i adaptadors de lectura en memòria | Execució de contracte estàtic; no s'ha invocat Node des d'un checkout complet |
| Proves natives documentades prèviament a #1128 | **53 PASS / 0 FAIL històrics** (31 de preview personal i 22 de transicions GIFT, més 6 lint) amb SHA exactes, segons `2026-10-17-main-clean-native-php-53-pass.json` | Evidència preexistent; **NO REEXECUTAT** en aquesta reauditoria |
| Suites PHP/Node completes contra arbre integrat, MySQL dues connexions, HTTP, navegador | **NO EXECUTAT** | No es declara PASS per manca d'execució |
| SMTP/outbox, Redsys sandbox, pagament/assignació, factura/PDF/QR/AEAT | **NO EXECUTAT** | Proves d'entorn i validació fiscal separades |
| Migracions, configuració secrets, flags, FTP, merge o desplegament | **NO EXECUTAT per prohibició expressa** | No activar res a partir d'aquest dossier |

**Prova manual reproduïble (no destructiva):** `node sif/tests/uc117_ledger_schema_contract.cjs`. No necessita BD ni secrets. Les suites de GIFT `sif/tests/run-uc117-*.php` amb sufix `-no-db` es poden executar en un checkout preparat amb PHP/PDO; la prova `sif/tests/run-uc117-gift-integration-mysql.php` requereix fixture segregada autoritzada.

## 5. Estat i següents portes

1. **REGALA APARCAT:** no proposar merge, rebase, promoció o continuació de la #1128 com a paquet GIFT, ni nova bateria d'E2E GIFT. La branca i les proves es conserven sense tocar `main` ni els onze fitxers més nous d'UC020d/UC116. El preview personal `ACUM=1` s'ha de tractar en el seu front promocional específic (#1091), separadament de GIFT.
2. **Altres propietaris:** revisar dependències #963 i #1106 sense duplicar-ne els canvis. #1092/#1113/#1115 són fonts/alternatives, no tres merges necessaris.
3. **Decisions:** aplicar la ja acordada DEC-UC020C-2026-10-17-02; les polítiques comercials no GIFT segueixen **PENDENT DE DECISIÓ**, no inventar ACUM genèric, restitució ni transferibilitat.
4. **Validació posterior del tram actiu:** només proves WEB de codi personal, MEETING i UNIQUE, claim atòmic, preu/ACUM i snapshots UC020c/d en entorn segregat, quan pertoqui. Les proves de Redsys/outbox/factura/QR/AEAT **específiques de REGALA/GIFT** queden **APARCADES**, no són gate del tram promocional. Les altres proves conjuntes WEB/PAY/SIF tenen la seva propietat i agenda generals, no s'han executat aquí.
5. **Estat lliurament UC117:** tram promocional actiu **PARCIAL** en `main` + PRs promocionals pròpies, verificació de checkout i entorn pendent; **#1128 GIFT APARCADA**, no es considera necessària per tancar el tram actiu. Les 18 comprovacions del ledger són només evidència de la feina aparcada. La UC global no s'ha declarat acabada.

**SUPERADA PARCIALMENT** la fotografia de `main` i el catàleg de proves dels dossiers 21–25; preservem íntegres la seva procedència, decisions i resultats datats. Cap document pendent de validació es promociona automàticament.
