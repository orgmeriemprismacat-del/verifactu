# UC-074 · Auditoria i consolidació acotada · 24/10/2026

## 1. Tall auditat i jerarquia

- Repositori `orgmeriemprismacat-del/verifactu`; `main` congelat per a aquesta revisió a **`62755589d449ea8ba2ce49a43f37bf2987e4bd74`** (24/10/2026, arbre `afe6797798249234698bcf44f61077af77222dbc`).
- Llegits `AGENTS.md` (blob `8ece6077a291e927a528219a3fc70a4564fadaef`), `README.md`, `documentacio/README.md`, `sif/README.md`, `sif/config/README.md`, registre i protocol de decisions, UC-005 i fitxa/UML pendents UC-074.
- Fonts #218 (`e6d16eb4383e01e738e0bd1897eab4c500f4e022`, tancada sense merge), #541 (`ab2ad45567ae7fb5b407155b282ed5d5934d7547`, tancada sense merge), #815 (`569351addbc677a7e1afe5f48e435ef72aa01b0c`, tancada sense merge), #824 (`66e60fd347dc8190dc18315b6b5cf505e39357f4`, **fusionada**), #677 (**fusionada**, guard del worker) i #880 (**oberta**, responsable de proxy d'intranet, payload/README UC-005). No assimilar material de PR no integrada.
- [Issue #734](https://github.com/orgmeriemprismacat-del/verifactu/issues/734) manté deltes d'origen #218/#541, inclòs el F3 no resolt. L'afirmació del seu primer tall «productor absent de main» ha quedat **SUPERADA PARCIALMENT PER #824**, però no les mancances de negoci ni els deltes sense reconciliar.

## 2. Què és realment executable a main

### Via A · Productor dedicat d'aprovació de rectificativa
`POST /api/factures/classify-correction.php` → configuració `fiscal_correction.enabled` (defecte OFF) → HMAC/nonce `InternalApiAuthenticator` → rols `InternalFiscalCorrectionScopeResolver` independents d'UC-005 → `FiscalCorrectionClassifier::approveRectification()` → transacció i `FOR UPDATE` sobre factura/registre immutable d'ALTA → coherència de tipus `R1/R3/R4`, imports, receptor i mode → fingerprints de correcció i font → persistència a `sif_audit_event` i `operational_event`, o reutilització d'aprovació equivalent per factura, motiu, fingerprints, entorn, versió, tipus i mode. Cap cobrament, devolució ni R creada per la mera classificació.

La política és propietat del SIF mitjançant `SIF_UC074_POLICY_VERSION`; l'API no admet una versió arbitrària del client. No inferir aprovació de tipus a partir d'un refund.

### Via B · Aprovació dins l'API de rectificació
`POST /api/factures/rectify.php`, `action=approve_classification` → HMAC, flag UC074, rol fiscal → `FiscalCorrectionApprovalService::approve()` → `approval_request_id`, base jurídica/fets justificatius, lock de sessió MySQL per petició, original/ALTA bloquejats, fingerprint i registre `FISCAL_CORRECTION_CLASSIFIED`.

**Defecte delimitat en aquest lot:** aquesta segona via rebia `classification.policy_version` del client i la persistia sense exigir que coincidís amb `fiscal_correction.policy_version` de servidor. A continuació, el consumidor estricte UC-005 podia rebutjar-la com a obsoleta. Això no equival a una versió fiscal aprovada: afegit `FiscalCorrectionPolicyVersionGuard`, rebuig **409** de versió absent/incorrecta i **503** si el servidor no té política configurada, abans de registrar cap aprovació per aquesta branca. Es mantenen HMAC, actor, permisos, flags OFF i el contracte d'evidències; no es modifica el productor de la via A.

**Diferència no reconciliada entre productors:** la via A fa preflight específic `RECIPIENT_CORRECTION` amb exigència R4, substitució i neutralitat monetària; la via B no queda acreditada com a equivalent per tots els escenaris. No unificar ni canviar aquesta regla sense proves/decisió fiscal.

### Consumidors i recuperació
L'aprovació retorna `decision_event_uuid`; UC-005 `rectify.php` executa `preview` i `confirm` a través del `FiscalCorrectionDecisionResolver` amb coincidència estricta de factura, policy, entorn, `correction_fingerprint` i `source_fingerprint`. `RectificationCommandService` compara el preview esperat i revalida la font sota lock dins la transacció; en conflicte 409 obliga a nova previsualització i, si escau, **nova aprovació humana**, no a reutilitzar-la amb un original diferent. `ManualRectificationService` crea la R, les relacions fiscals, auditoria/cua i document jobs dins el seu contracte transaccional. Després, UC-009 verifica totes les originals abans de l'intent AEAT i pot derivar a REVIEW; l'enviament no és part de l'aprovació UC074. PDF amb QR, custòdia i lliurament tenen els seus propis workers i permisos. No es confon rectificació amb devolució bancària, compensació o baixa acadèmica.

La INTRANET té proxy `intranet/ajax/alumnes/sifRectificarFactura.php` de preview/confirm (flag UI OFF), però **no hi ha un recorregut complet de pantalla i preflight UC-074 verificat**. Les baixes UC-027/072 i USOC UC-013/006 poden consumir decisions rectificatives; `NO_FISCAL_EFFECT` exigeix evidència separada, i el guard de baixa la rebutja si manca. No activar el canal sobre un esdeveniment improvisat.

### Errors, reintents i invariants
- 405 mètode diferent de POST; 400/422 JSON/camps invàlids; 401/403 autentificació/rol/flag; 409 tipus, fingerprint, original canviat, petició idempotent amb evidència diferent o policy obsoleta; 503 configuració de política absent en la via B.
- Rollback del productor davant excepció i cap aprovació confirmada; si ACK HTTP es perd, reconsultar/recuperar el mateix `decision_event_uuid` amb la mateixa identitat i evidència; no autoritzar doble R ni un nou moviment econòmic.
- Un event `FISCAL_CORRECTION_CLASSIFIED` no és evidència de `NO_FISCAL_EFFECT` si el seu `classification.decision` és `RECTIFICATION`. L'enllaç multi-original requereix fingerprints de **totes** les originals: l'absència del mapa és fail-closed pre-AEAT.
- L'autenticació HMAC pot registrar nonce/request abans de fallar: no afirmar que un 409/503 implica zero escriptures auxiliars; sí evitar una nova aprovació fiscal en la via B amb versió invàlida.

## 3. Classificació de fitxers, origen i fronteres

| Fitxer o família | Revisió de main vs origen | Estat / acció |
| --- | --- | --- |
| `sif/src/Service/FiscalCorrectionClassifier.php` (`361a5c17...`) i `sif/public/api/factures/classify-correction.php` (`4cbe6479...`) | Blobs a main; coincideixen amb l'origen productor identificat a #218 / dossier 06 | **JA CONSOLIDAT** per #824; no recopiar |
| `sif/src/Service/InternalFiscalCorrectionScopeResolver.php` (`ac0f7dbd...`), `FiscalCorrectionSourceGuard`, `FiscalCorrectionSourceFingerprint`, `FiscalRectificationTypeCompatibility` | Guards ja a main | **JA CONSOLIDAT**; preservar |
| `sif/src/Service/FiscalCorrectionApprovalService.php`, `FiscalCorrectionDecisionResolver.php`, `RectificationCommandService.php`, repositori i `rectify.php` | Adaptacions de main, no declarades errònies per divergir de fonts #541/#815 | **ADAPTAT** només `rectify.php`: guard de policy abans d'aprovació; resta intacta |
| `sif/src/Service/FiscalCorrectionPolicyVersionGuard.php`, `sif/tests/run-uc074-policy-version-no-db.php` | No existien al tall main | **NOU EN BRANCA**; no integrat |
| `intranet/SifRectificationAccess.php` i `codi-drive/intranet-actual/SifRectificationAccess.php` | Mateix SHA Git `cf6b4c0...` | **JA CONSOLIDAT** |
| `intranet/ajax/alumnes/sifRectificarFactura.php` vs `codi-drive/intranet-actual/ajax/alumnes/sifRectificarFactura.php` | Canonical `28e95b...`, origen `f285ae...`: diferents, amb evolució de validació | **PROPIETAT #880 / NO TOCAR**; no retrocedir a codi-drive |
| `intranet/js/alumnes-factura.js` vs `codi-drive/intranet-actual/js/alumnes-factura.js` | Blobs `80f805...` vs `967395...` | **PENDENT DE DETERMINAR** la pantalla UC074 completa; no substituir el JS canònic |
| `original/intranet/alumnes-factura.php` (`ce505f9...`) | Via històrica, no autoritat per a mutacions fiscals | **SUBSTITUÏT / NO PROMOCIONAR** |
| Fitxa i UML `documentacio-pendent-validacio/.../uc-074*` | Cobreixen cinc alternatives, però descriuen l'absència total del classificador en un tall antic | **PENDENT DE REVALIDAR**, històric preservat; aquesta fitxa canònica en limita l'actualització |
| `documentacio/04-casos-us/UC-005/README.md`, payload, proxy i scripts | Codi/documentació sota PR #880 | **NO TOCAR**; evitar PR competidora |

**No es modifica** `original/`, `codi-drive/`, el worker fiscal, mapper AEAT, esquema ni dades. Els fitxers font diferents no són, per això sol, incorrectes.

## 4. Funcionalitat absent, política i dependències

La fitxa UC074 completa preveu classificar entre `RECTIFICATION`, complementària, registre `ANULACIO`, `SUBSANACIO` o `NO_FISCAL_EFFECT`. El productor executable auditat només classifica `RECTIFICATION`, amb R1/R3/R4. Els executors de registres UC075/076 són altres fronteres, **no demostren** que UC074 els seleccioni/aprovi; no hi ha productor certificat de `NO_FISCAL_EFFECT` per a baixa. Complementària sense contracte fiscal aprovat; F2/F3/R2/R5, R sobre R i originals històriques continuen exclosos o pendents segons les polítiques vigents. **PENDENT VALIDACIÓ FISCAL**, no implementar per heurística. També cal revisar el cas de dos productors de rectificativa i política específica de receptor sense desenvolupar vies competidores.

Dependències sense resoldre dins aquesta PR: pantalla intranet de revisió/aprovació, inventari d'actors/rols en dades reals, signatures HMAC per canal, MySQL8/InnoDB i índex `2026_10_11_000001_index_uc074_approval_lookup.sql` (**no executada ací**), accés a snapshots AEAT, política/versió d'entorn, proves UC005/009/027/072/013, documents PDF/QR final i notificacions de les UC consumidores. Les comunicacions i els diners pertanyen als seus fluxos, no a una side effect de la classificació.

## 5. Proves i estat d'aquest lot

- **PASS LOCAL LIMITAT:** PHP CLI 8.4.24, `php -l` al guard nou i al runner nou. Runner amb autoload mínim i `SifException.php` blob `666b776e462322f5112b52908a178e9a026cc979` igual a main: **7 PASS / 0 FAIL** (vàlida, espais, obsoleta, servidor sense política, absent, buida i no string). No és suite de checkout integrada.
- **PASS REVISIÓ ESTÀTICA:** lectura de `main` i verificació que la nova crida al guard precedeix `FiscalCorrectionApprovalService::approve()` a `rectify.php`. `SIF_UC074_CLASSIFICATION_ENABLED` i `SIF_UC005_RECTIFICATION_ENABLED` mantenen defecte OFF.
- **NO EXECUTAT:** `php -l` i test suite sobre el checkout complet del HEAD candidat, suites UC-005/074 MySQL/FakePDO/HTTP, HMAC/ACL/CSRF real, dos processos/idempotència/recovery, classificació→preview→confirm→R, AEAT TEST, PDF/QR final, SMTP, banc, navegador, i verificació del hosting i desplegament. No atribuir PASS a GitHub Actions ni a un document.
- Aquesta PR és **DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCAL LIMITAT / NO VERIFICAT ENTORN / NO DESPLEGAT**. UC074 **PARCIAL / NO-GO**; cap merge, FTP, DDL, dades, flags ni activació.

## 6. Criteri per reprendre

Amb autorització i entorn aïllat, comprovar versions de política via ambdues entrades, rebuig 409/503 abans d'aprovació, equivalència/retorn de decision UUID i índex, reintents concurrent/ACK perdut, original ALTA acceptable, identitat/receptor, imports exactes, decisió caducada entre preview i confirm, aïllament de UC005/009, NO_FISCAL_EFFECT i dependències acadèmiques en FAIL CLOSED. Decidir fiscalment les vies alternatives i documentar qualsevol aprovació segons `AGENTS.md` abans d'implementar-la. Mai usar `sif_pre`/`factures` per a suites destructives.
