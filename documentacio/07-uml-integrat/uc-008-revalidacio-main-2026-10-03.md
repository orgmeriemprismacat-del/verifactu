# UC-008 · Revalidació exhaustiva contra main · 03/10/2026


> **VIGÈNCIA:** document històric del tall 03/10/2026. Per a l'estat actual, usar [UC-008 · Revalidació i hardening de la frontera d'entorn · 08/10/2026](uc-008-revalidacio-main-2026-10-08.md). Els estats `CODE_COMPLETE`/proves que consten aquí descriuen aquest baseline, no acrediten per si sols el HEAD del PR #236.

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Branca de revisió:** `audit/uc-008-revalidacio-2026-10-03`  
**Main revalidat:** `b0e8ff7150c5a8b415cc109d298d82f0db1f68df`  
**Baseline de tancament anterior:** merge PR #116 `549d7ef9280df3cd5249340e3785a4bf23a14b78`  
**Diferència entre baseline i main:** 44 commits.  
**HEAD executable del hardening revalidat:** `4cf80e429a07334caea02d4c52c4de8bb41fdc01` (els commits posteriors fins al HEAD documental només reconcilien documentació).

## 1. Conclusió

L'UC-008 continua **AUDIT_CLOSED + CODE_COMPLETE**. No s'ha detectat cap fitxa, diagrama ACTUAL/FINAL, PHP, JS, API, repositori o prova específica d'incidències absent.

El `main` actual no es pot descriure globalment com a `CI_GREEN`: el HEAD del PR #118 havia executat la suite SIF amb **917 passed / 6 failed**. Aquesta branca va corregir l'expectativa antiga de `payload_hash` al test de signatura Redsys i va passar a **918/5**; després del hardening del gate de preproducció, els runs `37153699701` i `37153699719` acrediten **920 passed / 5 failed**. Les cinc fallades restants són contractes PACK/UC-015. Les proves UC-008, inclosos els nous controls de host i entorn, passen.

## 2. Paquet documental comprovat

Els fitxers següents existeixen a `main` i, abans d'aquesta revalidació, mantenien exactament el mateix blob SHA que al merge del PR #116:

| Peça | Fitxer | Blob SHA verificat |
| --- | --- | --- |
| Fitxa funcional | `documentacio/06-fitxes-funcionals/uc-008.md` | `af56132fd3cb821ae9fa540d45365768b7c84ede` |
| Fitxa/UML integrada | `documentacio/07-uml-integrat/uc-008-gestionar-incidencia-sif.md` | `9e515f5074dc670894a8fbe65c4563de901a4a8a` |
| Classes ACTUAL/FINAL | `documentacio/07-uml-integrat/uc-008-classes-actual-final.md` | `e395c94c3520bf55ba2e97ab93f138e149cda1df` |
| Seqüències ACTUAL/FINAL | `documentacio/07-uml-integrat/uc-008-sequencies-actual-final.md` | `6216720dc19b2c958b84aad0a17c9ecf6ef586e1` |
| Activitats per pàgina/apartat | `documentacio/07-uml-integrat/uc-008-activitats-pagines-incidencies-actual-final.md` | `80eb1cc06b8be3afbc3634f93f608c461833da11` |
| Auditoria detallada | `documentacio/07-uml-integrat/04b-auditoria-detallada-uc-008-2026-09-30.md` | `c60af5adc3ef03e13df1e0b870a5ea1e54646c0d` |
| Proves/acceptació | `documentacio/07-uml-integrat/05-proves-pendents-uc-008-implementacio.md` | `041f957aa38d4fea14f889680866b1c3378f36f0` |
| Acta de tancament | `documentacio/07-uml-integrat/09-tancament-auditoria-uc-008-2026-10-02.md` | `44977d8a2629ce42527b7c369f2de304df8bdde4` |

Per tant, **sí que disposem de totes les peces principals** que demana l'auditoria: fitxa, classes, seqüències i activitats ACTUAL/FINAL, auditoria, proves i tancament.

## 3. Cobertura de diagrames

### Classes

La fitxa de classes manté:

- `CL-008-ACTUAL` · backend executable;
- inventari de classes actuals;
- `CL-008-FINAL` · arquitectura objectiu reconciliada;
- diferència ACTUAL/FINAL;
- frontera funcional i pendent d'entorn.

### Seqüències

Es mantenen documentades:

1. Redsys → incidència atòmica;
2. AEAT → integritat/dead-letter;
3. acció manual autenticada;
4. reintent després d'una transició;
5. concurrència idempotent;
6. panell llistat/detall;
7. reparació explícita i tancament;
8. resum intranet read-only.

### Activitats per superfície

La cobertura RM-037 continua incloent:

- `P-INC-01` llistat;
- `P-INC-02` detall;
- `P-INC-03A` assignació/triage;
- `P-INC-03B` evidència;
- `P-INC-03C` resolució/dismissal;
- `P-INC-03D` reobertura;
- `A-INC-05` obertura automàtica;
- `A-INC-06` derivació a reparació;
- `P-INC-04` resum VERI*FACTU de la intranet.

No s'ha detectat cap pàgina o apartat UC-008 executable sense activitat ACTUAL/FINAL corresponent.

## 4. Codi PHP/JS revalidat

El nucli següent és byte-a-byte igual al baseline de tancament:

| Component | Blob SHA |
| --- | --- |
| `sif/src/Service/IncidentLifecycleService.php` | `1def8ffda4662433af23926052ef1bdc07a8b629` |
| `sif/src/Repository/IncidentRepository.php` | `f10abc38d1048dfb19e360e2499a6b98331b956f` |
| `sif/src/Repository/IncidentActionRepository.php` | `afab9cae71f585526c7c27835f4a0385c9b9d786` |
| `sif/public/api/incidents/manage.php` | `0cdb49140f8eaa9ae5c45febd11a4bc3bde55773` |
| `sif/public/sif/incidencies/index.php` | `c85255ee5df1937e11043533c868e9b387939c6b` |
| `sif/public/sif/incidencies/app.js` | `fbc5a23ef80e5dfee913f16beeb5091ce6820e9f` |
| `sif/src/Service/RedsysCallbackWorker.php` | `122f305eec4303619ad53d0a647b07c201e9b409` |
| `sif/tests/Integration/RedsysCallbackWorkerTest.php` | `d53c1cfad7f5cf913434879b5bc75b84f179fd40` |

El lifecycle continua exposant `list`, `summary`, `view`, `open`, `assign`, `addEvidence`, `resolve`, `dismiss` i `reopen`, amb permisos read/manage fail-closed, transaccions, idempotència, bloqueig `FOR UPDATE`, journal append-only i rol gestor efectiu.

La intranet continua sent frontera **read-only** i el panell SIF és la superfície de mutació, amb sessió pròpia, CSRF i handoff autenticat.

## 5. Canvis posteriors que comparteixen frontera amb UC-008

Entre PR #116 i el `main` actual s'han modificat peces Redsys compartides, entre elles:

- `RedsysCallbackService`;
- `RedsysSignatureValidator`;
- `RedsysNotificationRepository`;
- workflows SIF.

En canvi, `RedsysCallbackWorker` i la seva suite específica d'incidències no han canviat.

### 5.1. Configuració compartida `sif/config/sif.php`

`sif/config/sif.php` sí ha evolucionat després del PR #116 per altres UC, però la revalidació línia a línia confirma que el bloc UC-008 es conserva funcionalment sense canvis:

- `SIF_INCIDENT_READ_ROLES`;
- `SIF_INCIDENT_MANAGE_ROLES`;
- `SIF_INCIDENT_QUERY_MAX_RESULTS`;
- `SIF_PANEL_LAUNCH_KEY_ID`;
- `SIF_PANEL_LAUNCH_SECRET`;
- `SIF_PANEL_INCIDENTS_PATH`;
- `SIF_PANEL_LAUNCH_MAX_SKEW`;
- `SIF_PANEL_SESSION_NAME`.

El canvi visible immediatament posterior al bloc és l'addició de `merchant_code` a la configuració Redsys. No s'ha detectat cap eliminació, canvi de nom ni relaxació fail-open dels paràmetres d'incidències/panell.

La suite actual mostra PASS per:

- seguretat API interna d'incidències;
- autenticació del launch del panell;
- preflight del panell;
- E2E read-only;
- rollback si falla la inserció de la incidència;
- redacció de dades sensibles;
- conversió a incidència després del cinquè error tècnic;
- callback Redsys denegat sense efectes fiscals/econòmics.

Això manté acreditada la frontera UC-008 dins del `main` actual.

## 6. Estat de CI actual

Evidència de CI revalidada:

- `37060976805` · HEAD PR #118 · **SIF PHP MySQL tests** → **917 passed / 6 failed**;
- `37060976877` · HEAD PR #118 · **SIF checks** → **917 passed / 6 failed**;
- `37128490337` · PR #123 després del fix Redsys → **918 passed / 5 failed** (històric intermedi);
- `37128490285` · **SIF checks** del mateix executable → **918 passed / 5 failed** (històric intermedi);
- `37153699701` · **SIF PHP MySQL tests** després del hardening → **920 passed / 5 failed**;
- `37153699719` · **SIF checks** després del hardening → **920 passed / 5 failed**;
- `37153699737` · **Intranet AO batch checks** → **SUCCESS**.

Les cinc fallades que **resten després de la correcció** són:

1. `PackEnrollmentIdempotencyBoundaryTest::testEnrollmentReusesSingleAuthoritativePriceSnapshot`;
2. `PackEnrollmentTransportBoundaryTest::testPackEnrollmentMutationUsesPostAndDoesNotReadGetParameters`;
3. `PackPaymentPrivacyBoundaryTest::testPackRedsysPayloadUsesNameNotDniAndOmitsEmailFromReturnUrls`;
4. `PackPaymentPrivacyBoundaryTest::testPaymentResponsePagesTreatEmailAsOptionalEscapedHint`;
5. `PackPublicEnrollmentBoundaryTest::testPublicPackEnrollmentHasSameSiteRequestBoundaryBeforeInputProcessing`.

Totes cinc corresponen a PACK/UC-015. `RedsysSignatureValidatorTest::testValidNotificationDecodesAndNormalizesSignedPayload`, que era la sisena fallada al PR #118, ara passa.

Per això l'estat correcte és:

- **UC-008 regression:** PASS dins la suite actual;
- **global SIF suite vigent de la revalidació:** **920/5**, RED fins corregir els cinc contractes PACK restants;
- **baseline 844/0 del 02/10:** evidència històrica vàlida, però no s'ha d'usar per afirmar que el `main` actual és globalment verd.

## 7. Classificació final

| Dimensió | Estat 03/10/2026 |
| --- | --- |
| Documentat | **COMPLET** |
| Implementat | **COMPLET dins l'abast UC-008** |
| Verificat | **UC-008 REGRESSION PASS; revalidació global 920/5, cinc fallades PACK** |
| Pendent UC-008 | **Acceptació real de preproducció (`pay-pre` / `intranet-pre`)** |
| Pendent extern a UC-008 | **5 fallades PACK de la suite global** |

## 8. Acceptació d'entorn que continua pendent

No es fabriquen evidències. Per declarar `ENVIRONMENT_CLOSED` continuen faltant:

1. `uc-008-preproduction-evidence.json`;
2. `uc-008-menu-evidence.json` amb `ALREADY_PRESENT`;
3. `uc-008-manager-e2e-evidence.json`;
4. `uc-008-closure-validation.json` amb `ok=true`.

Aquests punts necessiten preproducció, rols/secrets reals i la BD real del menú.

## 9. Veredicte

**L'auditoria UC-008 continua tancada.** No es reobre codi funcional ni UML. Aquesta revalidació actualitza la traçabilitat al `main` actual, corregeix un test compartit Redsys desfasat i separa de forma explícita:

- la salut específica UC-008, que continua verificada;
- la salut global del repositori, actualment vermella per cinc fallades PACK alienes al cas;
- l'acceptació operativa d'entorn, encara pendent.


## 10. Estat final del PR #123

- PR: **mergeable** i sense conflictes.
- Comparació amb `main`: **0 commits per darrere** en el moment de la revalidació final.
- Reviews: cap review oberta.
- Review threads: cap fil pendent.
- Comentaris de PR: cap comentari pendent.
- HEAD executable del hardening revalidat: `4cf80e429a07334caea02d4c52c4de8bb41fdc01`; els commits posteriors són documentals.
- `SIF PHP MySQL tests` run `37153699701`: **920 passed / 5 failed**.
- `SIF checks` run `37153699719`: **920 passed / 5 failed**.
- `Intranet AO batch checks` run `37153699737`: **SUCCESS**.
- Les cinc fallades són exclusivament PACK/UC-015; no s'ha observat cap fallada UC-008.

No hi ha reviews, threads ni comentaris oberts que bloquegin documentalment l'auditoria UC-008. La decisió de merge s'ha de separar de les cinc regressions globals PACK que continuen actives.


## 11. Hardening addicional de l'acceptació operativa

En continuar l'auditoria sobre el bloc `ENVIRONMENT_ACCEPTANCE_PENDING` s'han detectat tres mancances que no afectaven el lifecycle, però sí la fiabilitat de l'evidència de preproducció:

1. l'E2E acceptava qualsevol URL HTTPS si el procés local declarava `SIF_ENV=preproduction`;
2. l'evidència del menú no identificava l'entorn de la BD consultada;
3. el runbook no enumerava al costat SIF `SIF_INTERNAL_API_KEY_ID/SECRET`, tot i que el preflight els exigeix.

Correccions aplicades al PR #123:

- `e2e-incidents-panel.php`: `SIF_E2E_INCIDENT_EXPECTED_HOST` obligatori en preproducció + bloqueig de `SIF_PRODUCTION_HOST`;
- `preflight-sif-verifactu-menu.php`: camp `environment` derivat de `SIF_ENV` / `PRISMA_ENV`;
- `validate-uc008-evidence.php`: `menu_environment_valid` exigeix `preproduction`;
- noves proves fail-closed per host i evidència de menú;
- runbook explícit per `pay-pre.prisma.cat` i `intranet-pre.prisma.cat`.

Aquests canvis endureixen el **procés de tancament d'entorn** i no alteren cap mutació fiscal/econòmica ni el contracte funcional del lifecycle.

**CI del hardening:** `SIF PHP MySQL tests` run `37153443142` → **920 passed / 5 failed**. Passen `testPreproductionE2eRejectsProductionOrUnexpectedHostBeforeHttpCall`, `testMenuEvidenceFromProductionCannotCloseGate` i el contracte de menú amb `environment`; les cinc fallades restants són PACK/UC-015.

Vegeu [10 · runbook d'acceptació operativa](10-acceptacio-operativa-uc-008-preproduccio-2026-10-03.md).
