# UC-012 — Inventari verificat, quatre estats i riscos d'integració

Data: 09/10/2026. Base d'aquest paquet: `main@f237ad44d5728f9ee6a0f530fe60087fd363307b`. La comparació de les PR es va fer sobre `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`: tornar a calcular divergències abans de fusionar.

## 1. Fonts examinades
| ID | Font i revisió | Resultat i límit |
| --- | --- | --- |
| F01 | `original/intranet/ajax/facturacio/updDadesPrimeraReclamacio.php` a main, blob `9ef43273851f188b7164a81d838ba2a205dde25b`, línies 11-27 | Deserialitza sessió i crida `__updateSendMsg_Facturacio_Primera_Reclamacio($idInsc)` amb `$_POST['idInsc']` sense guard explícit dins el fitxer |
| F02 | 15 AJAX de `original/intranet/ajax/facturacio/` i homòlegs de `codi-drive/intranet-actual/ajax/facturacio/` a main | Igualtat de SHA dels 15 fitxers homòlegs comparats, inclosos els sis writers de reclamació. No atribuir-los canvis inexistents |
| F03 | JS de les quatre pantalles a `original/intranet/js/` vs `codi-drive/intranet-actual/js/` a main | Tres fitxers iguals; `facturacio-recordatori-pagament-final.js` DIFERENT: original `0c2baedef8c2dcf9c0b4645646666aaaf9224cf0`, còpia main `0f9c512411e22fe9758e414a5fdb7bf40742344d`. El primer vincula també `#upd-baixes` des de `requestMain.done`; el segon no. Requereix prova de comportament i comprovació de minificat |
| F04 | `codi-drive/intranet-actual/ClaimLegacyMutationGuard.php` PR #224, blob `d920247d8fbd9875307219f2551f7cf2b9bc0fa0`, línies 41-94 | Guard POST, same-origin, CSRF, permís de pàgina obtinguda del Referer, ID positiu. Implementat només a la branca |
| F05 | `codi-drive/intranet-actual/ClaimLegacyMutationExecutor.php` PR #224, blob `144e8bc70c8ac5f3d8ba06c0af7849aaa7f0df38`, línies 16-186 | Flag, prepare, at-most-once claim, writer, complete; si el resultat és ambigu, bloqueja retry sense assumir èxit |
| F06 | `sif/public/api/debt-claims/manage.php` PR #224, blob `bded1471defe77bfc4931c51cfd804a622efc46a`, línies 25-105 | POST, autenticació interna signada, flag, guard pròrrogues `LEGACY_NONE`. Cap prova MySQL/preproducció acreditada |
| F07 | `sif/src/Service/DebtClaimPolicy.php` PR #224, blob `845636590b29500940a0736851d41f9d3e1d1ade` | Fases FIRST, COURSE_END, FINAL, DEFAULTER; repetir morositat segons termini configurable (30 dies per defecte) |
| F08 | `sif/database/migrations/2026_10_03_000033_add_debt_claim_case.sql` PR #140, blob `82b71f133cb9b4f2bc4e86c850a295d83b6c3bd8`, línies 1-52 | Esquema claim per factura, PK ID i UUID_CLAIM |
| F09 | `sif/database/migrations/2026_10_08_000001_add_debt_claim_case.sql` PR #224, blob `31b85dbbe432f08ccbd4a0975462e11283c6b962`, línies 5-80 | Esquema claim per origen, UUID_CASE, estat STATE; incompatible amb F08 |
| F10 | `sif/database/migrations/2026_10_08_000002_add_notification_cancellation.sql` PR #224, blob `e43c6cde0ca5571ad92dbb0d93f1b1062a3a6978` | Afegeix CANCELLED_AT i CANCEL_REASON a notification_outbox; migració additiva amb preflight pendent |
| F11 | `intranet/LegacyInvoiceMutationAuthorization.php` main, blob `214e56495463059d426261cc20d1877fa2601944`, línies 20-69 | Helper compartit endurit d'UC-001: rebutja Origin i Referer simultàniament buits. No és idèntic a la còpia `codi-drive` main, blob `ecaa201f0c55ee776ac048afac13f330ea6d3799` |
| F12 | Workflow runs del head #224 `1de72fc81b3ecca094cf9d43c182307cb9e6a180` | `SIF checks` run 37805231331 i `SIF PHP MySQL tests` run 37805231180: conclusions failure, jobs consultats amb `steps=null`; no equival a test funcional fallit ni superat |

**Fonts històriques de lectura, no canòniques:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md`, `documentacio-pendent-validacio/07-uml-integrat/uc-012-morositat-reclamacio.md`. Fitxa desenvolupada #224: `documentacio/06-fitxes-funcionals/uc-012.md@fix/uc-012-entrega-2026-10-08`, blob `2858a937c24e948c743fe4f8385813de68d872e5`.

## 2. Comparació dels quatre estats
| Superfície | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT | FINAL / condició |
| --- | --- | --- | --- | --- |
| Pàgines de reclamacions | No hi ha les quatre pàgines PHP al nivell arrel de `original/intranet/` examinat: **original incomplet** per a aquestes pàgines | NO VERIFICAT | Pàgines a `codi-drive/intranet-actual/` main; canvis a #224 | Pantalla intranet revisada, permisos de servidor, confirmació i estat del SIF |
| Sis endpoints POST | Versions ORIGINAL disponibles; iguals a codi-drive/main per SHA | NO VERIFICAT | Mutació protegida a #224 (`ClaimLegacyMutationGuard` i executor), no a main | Únicament codi necessari i justificat a `intranet/`, sense copiar còpies històriques |
| Client JS | Original per quatre pantalles; tres iguals a codi-drive/main i un diferent | NO VERIFICAT | RequestId + CSRF a #224; dependències de JS compartit | Contracte coherent AJAX/servidor, minificats actualitzats, proves per ordenació/doble clic |
| Cobrament real UC-024 | No acredita cicle de reclamació | NO VERIFICAT | Serveis `ClaimPayment*` de `sif/` a main; ampliacions #224 | Factura existent, import ingressat efectiu, saldo coherent i idempotència |
| Claim-case, política i notificació | No acreditat com a orquestració SIF a original | NO VERIFICAT | Dues implementacions candidates #140 i #224; cap integrada a main | **Una** arquitectura i migració canònica, traça idempotent, cancel·lació, retry ambigu i separació acadèmica |
| MySQL 8 i cues SMTP | No verificat | NO VERIFICAT | SQL i tests escrits a les PR | Migració única aplicada en BD controlada, read-back, worker/SMTP validat i rollback provat |

## 3. Superfície accionable, versions desenvolupades
| Pàgina a `codi-drive/intranet-actual/` | Writer `ajax/facturacio/` | Fase desenvolupada #224 | Referència |
| --- | --- | --- | --- |
| `facturacio-primera-reclamacio-pagament.php` | `updDadesPrimeraReclamacio.php` | FIRST | F01, F04-F07 |
| `facturacio-recordatori-pagament-final.php` | `updDadesRecordatoriPagament.php` | COURSE_END | F02-F07 |
| `facturacio-reclamacio-final.php` | `updLastClaimPay.php` | FINAL | F02, F04-F07 |
| `facturacio-control-morosos.php` | `updEntityClaimPayDefaulter.php` | DEFAULTER entitat | F02, F04-F07 |
| `facturacio-control-morosos.php` | `updAlumnNoCertClaimPayDefaulter.php` | DEFAULTER alumne sense certificat | F02, F04-F07 |
| `facturacio-control-morosos.php` | `updAlumnCertClaimPayDefaulter.php` | DEFAULTER alumne amb certificat | F02, F04-F07 |

Les etiquetes P-MOR-01..05 de l'inventari anterior agrupen més de sis operacions de pantalla; **no** s'assumeix correspondència unívoca sense rastrejar cada botó/modal.

## 4. Bloqueig SQL que impedeix un merge mecànic
- #140: `debt_claim_case(ID, UUID_CLAIM, UUID_FACTURA NOT NULL UNIQUE, STATUS, VERSION_NO, OUTSTANDING_AMOUNT...)`; events `UUID_CLAIM_EVENT`, `UUID_CLAIM`, `VERSION_NO`.
- #224: `debt_claim_case(UUID_CASE, OPEN_CASE_KEY, SOURCE_TYPE, SOURCE_ID, UUID_FACTURA NULL, STATE, LOCK_VERSION...)`; events `UUID_EVENT`, `UUID_CASE`, `RESULT`, `STAGE`.
- Els dos fitxers utilitzen `CREATE TABLE IF NOT EXISTS`: el segon pot no modificar la taula que necessita el seu propi repository, provocant errors posteriors a la migració. **No executar-los junts**. No es coneix l'estat de BD real; abans de qualsevol migració, introspecció read-only de `information_schema` i backup/pla de rollback.
- #140 `DebtClaimCoordinator::recordNotice()/reconcileAfterPayment()` (blob `49d6584d768866c867252dee78471461731a251e`); #224 `DebtClaimLifecycleService::prepareNotice()/resolveAfterPayment()` (blob `4e7f36f36e9f08f07a966712f49c09f685da42f4`). No són APIs equivalents sense adaptació.

## 5. Decisions de fitxers
1. **CONSERVAR sense tocar:** tot `original/`, `sif/` main i `documentacio-pendent-validacio/`.
2. **NO COPIAR:** 15 AJAX idèntics original/codi-drive a main. La pròpia existència de còpia no acredita desenvolupament.
3. **RECONCILIAR abans de promoció:** sis writers + quatre JS de #224 a `intranet/`, revisant includes, rutes, CSRF, sessió i `intranet/LegacyInvoiceMutationAuthorization.php` actual (no reprendre cegament còpia desfasada de codi-drive).
4. **SELECCIONAR UNA implementació:** #140 vs #224 per al claim-case. Conservar `sif/` com a únic nucli; valorar opcions i proves, no duplicar serveis.
5. **NO PROMOURE A PRODUCCIÓ:** ni migracions, ni `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED=1`, ni transport SMTP, ni FINAL amb implicació acadèmica fins als gates de `02-proves-evidencies-i-merge-gates.md`.

## 6. Dependències transversals
- **UC-001/002:** helper d'autorització i estat de factura/cobraments compartits.
- **UC-024:** enregistrament de cobrament real (no emetre una factura de nou).
- **UC-058:** transport, plantilles i reconciliació de notificacions.
- **UC-072:** baixa acadèmica separada de morositat.
- **UC-074:** classificació fiscal, sense rectificar pel sol fet de reclamar.
- **UC-096:** pròrrogues i venciments autoritatius; `LEGACY_NONE` és una excepció transitòria que només pot acceptar-se amb evidència de negoci/operació.
- **UC-082:** projecció i conciliació legacy/SIF posterior al commit.

**Revisió de seguretat pendent:** comprovar amb proves HTTP que Origin/Referer, CSRF, referer-page permission, mateix requestId/payload, fallada de sessió i transport ambigu bloquegen sense efecte parcial. No donar el guard #224 per validat només perquè el codi existeix.
