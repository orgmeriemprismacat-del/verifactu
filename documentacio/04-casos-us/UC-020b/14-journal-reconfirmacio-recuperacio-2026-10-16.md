# UC-020b · Journal durable, reconfirmació i recuperació inter-BD

**Tall:** 16/10/2026 · `main@23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c` · PR #973, DRAFT, sense merge ni activació.
**Abast:** codi executor exclusivament al SIF i classificació pura de recuperació; cap mutació WEB, factura, pagament, correu o document personal.

## Estat i contractes reutilitzats

- UC-116 #958/#972 conserva l'única custòdia. #972 aporta `discount_evidence_work` (`WORK_KIND=REVIEW`, estat `PENDING_PROJECTION`), resolució manual, autenticació HMAC i migració `2026_10_16_000116` **encara en branca/no aplicada**. Aquest lot reutilitza la mateixa taula per a un segon treball `WORK_KIND=PRICE_PROJECTION` sense tocar el codi d'UC-116 ni crear migracions.
- #996 continua sent l'únic propietari dels controls de pagament WEB/SIF; no està integrat ni valida encara l'estricte fence `PRICE_PROJECTION/DONE`. Fins aleshores **no** pot activar-se cap escriptura a `WEB.inscripcions.VALID_DESC` ni oferir cap enllaç de pagament.
- Regles de compatibilitat, elegibilitat, imports, text fiscal, rols i política de retenció segueixen `PENDENT DE DECISIÓ` / `PENDENT VALIDACIÓ FISCAL`. Cap callback de prova s'ha convertit en permís real de producció.

## Components nous i modificats

| Component | Contracte executable |
| --- | --- |
| `SensitiveDiscountProjectionJournal` | Transacció SIF de preparació `PRICE_PROJECTION/WAITING_RECONFIRMATION`; bloqueig OPERATION→CASE→REVIEW→PROJECTION, comprovació hash/quote/evidència READY, permís per cas i idempotència estricta, sense modificar WEB. Replay amb mateixa petició, conflicte amb nova ID per la mateixa evidència. `requireExisting=true` impedeix que la reconfirmació creï un treball accidentalment. |
| `SensitiveDiscountProjectionReconfirmation` | Només després de petició persistent i prova de reconfirmació validada pel servidor: `WAITING_RECONFIRMATION → READY_FOR_WEB` en SIF, guardant hash del comprovant i hora UTC, mai el comprovant o URL. Reintents idèntics i rollback en error. No canvia `REVIEW`, WEB, factures ni habilita pagament. |
| `SensitiveDiscountProjectionPayload` | Esquema allowlisted, SHA-256 dels camps canònics de les fases `WAITING_RECONFIRMATION`, `READY_FOR_WEB` i `DONE`. Admet reordenació/whitespace del tipus JSON de MySQL, però rebutja camps privats afegits, hash adulterat o salt de fases. Té constructor de payload amb rebut WEB únicament per a un futur consumidor **autoritzat**; no l'autentica ni marca res com fet. |
| `SensitiveDiscountProjectionRecoveryPolicy` | Classificació de recuperació purament de lectura: `WAITING_RECONFIRMATION`, `READY_FOR_WEB`, `WEB_APPLIED_AWAITING_RECEIPT`, `RECONCILED` o `REVIEW_REQUIRED`. Compara quotes i imports exactes, identitat operació/inscripció, estats i hash. La sortida `payment_enabled` és sempre false; la classificació no és un commit ni permís de cobrament. |
| `SensitiveDiscountPublicLineFactory` | Contracte fiscal endurit: exigeix **dos** registres durables verificats `REVIEW/DONE` + `PRICE_PROJECTION/DONE`, rebut WEB SHA-256, prova de reconfirmació, operador/expedient coincidents i imports exactes abans de preparar text neutre. Ni `APPROVED` ni `READY_FOR_WEB` són suficients. |

## Seqüència d'estats (sense activar)

1. `SensitiveDiscountProjectionPreflight` (existent a la branca) llegeix SIF i WEB, valida proposta però no dona permís de pagament.
2. `SensitiveDiscountProjectionJournal::prepare` exigeix `REVIEW/PENDING_PROJECTION`, evidència privada `READY/RESTRICTED`, cotització i permís del servidor, i crea `PRICE_PROJECTION/WAITING_RECONFIRMATION` al SIF. El `PAYLOAD_JSON` només guarda hashes, codi de contracte i flag de reconfirmació.
3. Un adaptador autenticat ha de verificar la reconfirmació explícita; `SensitiveDiscountProjectionReconfirmation::acknowledge` la lliga a la mateixa proposta i deixa `PRICE_PROJECTION/READY_FOR_WEB` sense efectes WEB.
4. **PENDENT D'IMPLEMENTACIÓ I COORDINACIÓ AMB #996:** consumidor WEB que revalida amb locks les dues bases, escriu un rebut WEB durable/idempotent, fa CAS del preu/tipus/estat i impedeix tot cobrament durant la finestra inter-BD. Ha de conciliar caigudes, ofertes denegades i doble operador.
5. **PENDENT:** amb rebut WEB autoritatiu verificat, servei finalitzador SIF que signi l'empremta de recepció i marqui `REVIEW/DONE` i `PRICE_PROJECTION/DONE` en una sola transacció; només llavors el factory fiscal retornarà un component neutre. Cap dels nous serveis salta de READY a DONE.

## Privacitat, errors i recuperació

Les taules i documents SIF no reben diagnòstics ni nom de justificant. El payload persistent no inclou causa, categoria descriptiva, document, nom, DNI, correu, preu personal, token ni URL. Només IDs de cas/evidència sota ACL, actor auditable i hashes de versió/consentiment. El payload JSON no exposa la identificació del beneficiari.

Reintents idèntics conserven un sol treball. Un altre `REQUEST_ID` sobre la mateixa evidència, una cotització diferent, més d'una evidència, falta de rol o de prova, canvis postpagament, un salt d'estat o un digest diferent acaben en 403/409/422/503 amb rollback i **sense fallback a escriptures legacy**. La política de recuperació distingeix WEB intacte de WEB potencialment actualitzat: no prova un commit, no reenvia notificacions i no modifica l'estat econòmic. Un estat `WEB_APPLIED_AWAITING_RECEIPT` obliga a comprovar el rebut i reconciliar, mai a repetir cegament un CAS.

## Fitxers SHA i proves executades

Font pròpia exacta publicada i provada, codis SHA dels Git blobs:
- `sif/src/Service/SensitiveDiscountProjectionPayload.php` — `97d1c929c124b74bf6b9ad771488eb4643420bfb`
- `sif/src/Service/SensitiveDiscountProjectionJournal.php` — `63a400666e46f57866d53ac2449e3b9b619243ee`
- `sif/src/Service/SensitiveDiscountProjectionReconfirmation.php` — `39b5be52e5426e3348feba41391f6fa3d2782f28`
- `sif/src/Service/SensitiveDiscountProjectionRecoveryPolicy.php` — `ce07ce7ce64732b9f0f114bb5288419d63426140`
- `sif/src/Service/SensitiveDiscountPublicLineFactory.php` — `f4adfe3ca840ad0ba599fb951dbef63ac7b70bc0`
- `sif/tests/run-uc020b-projection-payload-pure.php` — `89eb0c13ac981d96e53114587372f4b8e10c0332`
- `sif/tests/run-uc020b-projection-journal-fakepdo.php` — `f5d4b0dc2ce22d12464ba0c18f5b09d4213cdc19`
- `sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php` — `f9f2f0ee56f845ae287983e8c04cded0118bddaa`
- `sif/tests/run-uc020b-projection-recovery-pure.php` — `912728e398d882f47641ee4ca52d671ee2c4e400`
- `sif/tests/run-uc020b-public-line-pure.php` — `6589fbd27259b75f218d1bae64c2d9374b350b30`

PHP 8.4.24 CLI, còpia local exacta dels blobs de `main` per `DecimalAmount`, `SifException` i `UuidGenerator`. Nou lot complet de 9 runners:

| Runner | PASS | FAIL | Tipus |
| --- | ---: | ---: | --- |
| `run-uc020b-case-registration-fakepdo.php` | 25 | 0 | PDO simulat |
| `run-uc020b-approved-amount-fakepdo.php` | 27 | 0 | PDO simulat |
| `run-uc020b-denial-offer-pure.php` | 20 | 0 | Pur |
| `run-uc020b-projection-preflight-fakepdo.php` | 41 | 0 | PDO simulat |
| `run-uc020b-public-line-pure.php` | 26 | 0 | Pur, amb requisit de rebut |
| `run-uc020b-projection-journal-fakepdo.php` | 32 | 0 | PDO simulat: locks, reintents, rollback |
| `run-uc020b-projection-reconfirmation-fakepdo.php` | 25 | 0 | PDO simulat: consentiment, canvis, rollback |
| `run-uc020b-projection-payload-pure.php` | 22 | 0 | Pur: JSON MySQL reordenat i estats |
| `run-uc020b-projection-recovery-pure.php` | 26 | 0 | Pur: fallades entre BD i classificació |
| **Total** | **244** | **0** | **9 runners** |

També `php -l` dels 9 serveis i 9 runners: **18 PASS**, verificació local. Els 27 PASS anteriors de la contenció WEB/consulta fiscal són una altra passada i no s'han recomptat. Resultats amb dades sintètiques; la simulació PDO **no** avala locks reals, durabilitat, seguretat HTTP o esquema desplegat.

**NO EXECUTAT:** MySQL 8 amb dues connexions/processos, DDL real 000004/000116, permisos/grants/roles, signatura HTTP/HMAC, navegador/sessió/CSRF, SMTP/outbox, workers Redsys, PDF/QR, AEAT, PRE/PROD i E2E. Cap merge, DDL, FTP, cron o flags activats.

## Pendents d'implementació / decisió que impedeixen donar la UC per acabada

Productor autoritzat des del WEB/INTRANET i creació d'operació/inscripció prèvia; permisos d'expedient i política de tipus real; endpoint signat de `prepare`/`acknowledge`; productor real de confirmació d'oferta; guard de cobrament inter-BD a #996 i mutació WEB amb un rebut durable, finalitzador SIF `DONE`, reintegrament documental amb UC-116 #958/#972, notificacions postcommit sense causes privades, decisions i fiscalitat aprovades. El P05 canònic segueix en 503. No crear una implementació competidora sobre fitxers dels fronts propietaris.

**Estat:** codi de preparació/consentiment/recuperació **implementat en branca** i provat aïlladament; UC-020b completa **PARCIAL / NO-GO**, ni integrada ni desplegada.

