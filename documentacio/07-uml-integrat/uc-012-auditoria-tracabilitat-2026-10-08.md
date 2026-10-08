# UC-012 — Auditoria i traçabilitat consolidada — 08/10/2026

## 1. Resultat executiu

**Estat documental:** COMPLETAT PER A REVISIÓ TÈCNICA.

**Estat d'implementació de la branca:** IMPLEMENTAT DARRERE FEATURE FLAG.

**Estat de verificació:** NO VERIFICAT EN EXECUCIÓ.

La branca `fix/uc-012-entrega-2026-10-08` cobreix el cicle de reclamació amb model canònic, política versionada, idempotència durable, outbox, cobrament i separació dels efectes acadèmics. No es marca `VERIFIED` perquè no hi ha evidència d'una suite MySQL/CI executada en verd ni E2E/preproducció conservada sobre aquest commit.

## 2. Abast auditat

| Àrea | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Primera reclamació | Sí | Sí, flag | Estàtic/tests escrits | E2E |
| Recordatori fi de curs | Sí | Sí, flag | Estàtic/tests escrits | E2E |
| Reclamació final | Sí | Sí, flag | Estàtic/tests escrits | E2E no-mutació acadèmica |
| Morositat entitat | Sí | Sí, flag | Estàtic/tests escrits | E2E destinatari |
| Morós sense certificat | Sí | Sí, flag | Estàtic/tests escrits | E2E |
| Morós amb certificat | Sí | Sí, flag | Estàtic/tests escrits | E2E |
| Claim case | Sí | Sí | Tests escrits | MySQL/CI |
| Política terminis | Sí | Sí | Unit tests escrits | Execució |
| Idempotència writers | Sí | Sí | Boundary/integration escrits | Execució |
| Outbox/attempt | Sí | Sí | Integration tests escrits | SMTP/preproducció |
| Cancel·lació obsoleta | Sí | Sí | Tests escrits | Execució |
| Cobrament real | Sí | Sí | Tests existents | CI/preproducció |
| Cobrament → case | Sí | Sí | Tests escrits | Execució |
| FINAL sense Moodle/baixa/certificat | Sí | Sí, flag | Boundary test escrit | E2E |
| Pròrrogues UC-096 | Sí, guard transitori | Fail-closed | Preflight escrit | Integració registre real |

## 3. Superfície executable per pàgina

| Pàgina | Writer AJAX | Fase SIF | Writer legacy executat amb flag | Efectes autoritzats |
| --- | --- | --- | --- | --- |
| `facturacio-primera-reclamacio-pagament.php` | `updDadesPrimeraReclamacio.php` | FIRST | `__updateSendMsg_Facturacio_Primera_Reclamacio` darrere gate | traça legacy + comunicació |
| `facturacio-recordatori-pagament-final.php` | `updDadesRecordatoriPagament.php` | COURSE_END | `updateSendMsg_Facturacio_Recordatori_Pagament` darrere gate | traça legacy + comunicació |
| `facturacio-reclamacio-final.php` | `updLastClaimPay.php` | FINAL | `updateSendMsg_FinalClaimEconomicOnly` | traça de reclamació + comunicació neutral |
| `facturacio-control-morosos.php` | `updEntityClaimPayDefaulter.php` | DEFAULTER | writer entitat darrere gate | traça + comunicació |
| `facturacio-control-morosos.php` | `updAlumnNoCertClaimPayDefaulter.php` | DEFAULTER | writer sense certificat darrere gate | traça + comunicació |
| `facturacio-control-morosos.php` | `updAlumnCertClaimPayDefaulter.php` | DEFAULTER | writer amb certificat darrere gate | traça + comunicació |

Tots sis endpoints comparteixen `ClaimLegacyMutationGuard` per POST, same-origin, CSRF, permís i `idInsc` positiu, i `ClaimLegacyMutationExecutor` per lifecycle/idempotència/outbox quan el flag és actiu.

## 4. Model canònic i persistència

### 4.1. Expedient

`debt_claim_case` conserva:

- un únic `OPEN_CASE_KEY` per origen mentre el case és obert;
- origen i inscripció legacy;
- factura opcional;
- tipus/hash del pagador;
- `STATE`, `CURRENT_STAGE`, `POLICY_VERSION`, `REASON_CODE`;
- `LAST_NOTICE_AT`, `NEXT_ACTION_AT`, correlació i lock version.

### 4.2. Events

`debt_claim_event` conserva:

- UUID d'event i case;
- `IDEMPOTENCY_KEY` única;
- request ID;
- tipus/fase/resultat;
- hash + JSON del payload canònic;
- actor/canal/correlació;
- timestamps de petició/completat.

Reús amb la mateixa clau i payload diferent és conflicte. Un event `REQUESTED` amb transport ja `SENDING` es considera ambigu i no es repeteix automàticament.

### 4.3. Outbox

UC-012 reutilitza `notification_outbox` i `notification_delivery_attempt`.

- clau d'outbox: `NOTIFY|UC012|<UUID_EVENT>`;
- plantilla: `UC012_DEBT_CLAIM_<STAGE>`;
- destinatari identificat per tipus + hash, sense correu en clar al payload;
- claim de transport abans del writer SMTP;
- `SENT` només després de completar l'intent;
- `SENDING` ambigu bloqueja reenvio;
- `FAILED` exigeix revisió;
- `CANCELLED` evita enviar un avís obsolet;
- `CANCELLED_AT` i `CANCEL_REASON` preserven evidència.

## 5. Política de negoci implementada

La política es calcula server-side amb context legacy recarregat immediatament abans de preparar l'event.

| Fase | Regla implementada |
| --- | --- |
| FIRST | estat actiu `1`; saldo > 0; pagat = 0; cap reclamació prèvia; >6 dies des de l'inici i >3 dies des de matrícula |
| COURSE_END | estat actiu `1`; saldo > 0; recordatori encara no registrat; entre 3 dies abans i 7 dies després de la fi |
| FINAL | estat actiu `1`; saldo > 0; més de 7 dies després de la fi |
| DEFAULTER | estat `M`; saldo > 0; reclamació prèvia; branca pagador/certificat coherent; mínim 30 dies des de l'últim avís |

La pròrroga és **fail-closed**. L'activació transitòria només permet `extension_guard_mode=LEGACY_NONE` mentre es pugui acreditar que no hi ha un registre UC-096 amb concessions actives.

## 6. Idempotència i concurrència

### Writer/reclamació

1. JS manté un UUID per fila+fase durant l'intent.
2. El bridge deriva una clau `UC012|LEGACY|<STAGE>|INSC:<id>|REQ:<uuid>`.
3. El SIF compara hash del payload.
4. Mateixa clau + payload diferent → conflicte.
5. Mateix event + outbox `PENDING` → es pot reprendre abans del transport.
6. Outbox `SENDING` → resultat ambigu; no es repeteix.
7. Event aplicat → la mateixa fase no es torna a executar excepte DEFAULTER, subjecte als 30 dies.

### Cobrament

- el browser no controla factura, UUID fiscal ni actor SIF;
- `claim_case_id` legacy és derivat server-side com `LEGACY-INSC:<id>:<fase>`;
- l'API comprova que la referència correspon a la mateixa inscripció;
- el rebut extern té identitat pròpia;
- el ledger i la factura es bloquegen abans d'un nou CHARGE;
- sobrecobrament és conflicte;
- el mateix rebut equivalent es reutilitza;
- fallada de projecció legacy després del commit no autoritza un segon cobrament.

## 7. Cobrament i tancament del case

Amb lifecycle actiu, després del cobrament:

- es recalcula el saldo des del ledger SIF;
- es crea un event idempotent `PAYMENT_LINK` per `UUID_PAYMENT`;
- saldo > 0 → case obert; es preserva `NEXT_ACTION_AT`;
- saldo <= 0 → case `CLOSED`, s'allibera `OPEN_CASE_KEY`;
- un retry del mateix `UUID_PAYMENT` reutilitza el mateix event/case;
- una notificació `PENDING` d'un case tancat es cancel·la abans de qualsevol SMTP.

## 8. Separació acadèmica del FINAL

Amb lifecycle actiu `updLastClaimPay.php` **no** crida el writer històric que podia donar de baixa Moodle o canviar l'estat acadèmic.

`updateSendMsg_FinalClaimEconomicOnly`:

- rellegeix inscripció i curs;
- comprova saldo pendent;
- actualitza exclusivament `reclamat`, `data_reclamacio` i `pag_observacions` a través del writer de traça;
- envia una plantilla neutral de reclamació;
- no crida `__donarBaixaMoodle*`;
- no crida `updCampInscripcioBaixaMorosBD`;
- no afirma al correu que una baixa/suspensió acadèmica ja s'hagi produït.

## 9. Seguretat

**Implementat:**

- POST per mutacions;
- same-origin;
- CSRF;
- permís server-side;
- actor/rol derivats de sessió;
- peticions internes HMAC;
- replay guard de request intern;
- HTTPS obligatori excepte localhost explícit;
- destinatari d'outbox hashat;
- no acceptació de secrets/signatures des del browser.

**No acreditat en execució:** configuració real de secrets/rols/URL a preproducció i producció.

## 10. Traçabilitat tècnica

| Requisit | Implementació principal | Proves |
| --- | --- | --- |
| Case/event | `DebtClaimCaseRepository`, migració 000001 | `DebtClaimSchemaTest`, `DebtClaimLifecycleServiceTest` |
| Política | `DebtClaimPolicy` | `DebtClaimPolicyTest` |
| API interna | `/api/debt-claims/manage.php` | `DebtClaimInternalApiContractTest` |
| Bridge legacy | `SifInternalDebtClaimClient`, `ClaimLegacyMutationLifecycle` | contract/boundary tests |
| Idempotència writer | `ClaimLegacyMutationExecutor` + event hash | `DebtClaimLifecycleServiceTest` |
| Outbox | `DebtClaimNotificationService`, `NotificationOutboxDeliveryService` | lifecycle + outbox delivery tests |
| Cancel·lació | migració 000002 + `cancelPending` | `NotificationOutboxDeliveryServiceTest` + lifecycle test |
| FINAL segur | `updateSendMsg_FinalClaimEconomicOnly`, template neutral | `ClaimPaymentLegacyBoundaryTest` |
| Claim payment | `claim-payments/register.php` + serveis ClaimPayment | `ClaimPayment*Test` |
| Pagament → case | `resolveAfterPayment`, `recordPaymentLink` | `DebtClaimLifecycleServiceTest` |
| Preflight | `sif/scripts/preflight-debt-claim.php` | execució d'entorn pendent |

## 11. Mancances reals després de la implementació

### Bloquejants de VERIFICACIÓ

1. No hi ha execució CI/MySQL en verd sobre el commit d'entrega.
2. No hi ha evidència E2E/preproducció conservada.
3. No s'ha acreditat configuració real de feature flags, rols, secrets/URLs i migracions a l'entorn objectiu.
4. No existeix integració amb un registre canònic de pròrrogues UC-096; per això el guard és fail-closed i `LEGACY_NONE` és només una excepció transitòria controlada.
5. Cal provar SMTP real/transport i els casos de timeout després d'un possible enviament.
6. Cal provar que el FINAL actiu no produeix cap canvi de Moodle/baixa/certificat en un entorn integrat.

### No bloquejants de codi UC-012, però pendents operatius

- reconciliació d'incidències/alertes amb panell operatiu;
- eventual substitució del transport SMTP legacy per un transport SIF natiu;
- política de retry automàtic futura: avui es prefereix revisió manual davant resultat ambigu per evitar duplicats.

## 12. Criteri per passar a VERIFIED

Només marcar `VERIFIED` quan hi hagi evidència conservada de:

- migracions i preflight satisfactoris;
- suite unit/integration MySQL en verd;
- doble clic/retry equivalent sense duplicat;
- mateixa clau amb payload diferent → conflicte;
- timeout/ambigüitat SMTP → cap reenviament automàtic;
- pagament abans d'enviar → avís cancel·lat;
- cobrament parcial → case obert;
- cobrament total → case tancat;
- retry de cobrament → mateix UUID_PAYMENT/event;
- sync legacy fallit → cobrament persistent + reconciliació, sense segon CHARGE;
- FINAL → cap baixa/Moodle/certificat implícit.
