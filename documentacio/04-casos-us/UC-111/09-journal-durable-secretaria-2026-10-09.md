# UC-111 · A111-03 — journal durable de decisions de secretaria (candidat NO-GO)

**Tall:** 09/10/2026. **Branca:** `feat/uc-111-secretary-decision-journal-v2-2026-10-09` (inici des de `main@89e3341338cf867b220754b5c4e20081ab60bf1a`).  
**Estat:** DESENVOLUPAT EN BRANCA / MYSQL 8 NO EXECUTAT / NO INTEGRAT / NO DESPLEGAT. Issue [#311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311) **P0 NO-GO**.

## 1. Àmbit i antecedents que NO dupliquem

| Peça | Contracte real | Estat |
| --- | --- | --- |
| `sif/src/Service/NovicePromotionSecretaryDecisionProjector.php` | Projecta `recent_titulat.VALIDAT=1/2` al SIF després de commit legacy; conserva el titular i obre pas a pagament | MAIN, no s'ha modificat |
| `sif/src/Service/NovicePromotionDecisionReconciler.php` | Revisa decisions legacy ja gravades per a operacions JASOM pendents i les projecta idempotentment | MAIN, no reimplementat |
| `sif/src/Repository/NotificationOutboxRepository.php` | Cua durable amb claus úniques i conflictes quan canvia el payload | MAIN, no duplicat |
| `sif/src/Service/NoviceSecretaryDecisionJournalPolicy.php` | Estats i prohibició de saltar fases; 3 tests/14 assertions locals PHP 8.4.24 | MAIN per [PR #359](https://github.com/orgmeriemprismacat-del/verifactu/pull/359) |
| `intranet/LegacyNoviceValidationLookup.php` | Lectura de `VALIDAT` en la BD WEB del writer legacy | MAIN per PR #335 |
| `intranet/LegacyNoviceDecisionWriter.php` | Candidat sense SMTP de mutació 0→1/2 amb SELECT FOR UPDATE i CAS | **DRAFT PR #349**, no activat |
| `sif/src/Service/NovicePromotionSecretaryNotificationService.php` | Candidat de dos avisos en outbox només després de concordar BD WEB i SIF | **DRAFT PR #327**, no activat |
| `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | Handler candidat amb crida a legacy SMTP abans de SIF | **DRAFT PR #290**, NO MERGE |

## 2. Registre durable nou a SIF

**Migració additiva:** `sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql`, taula `novice_secretary_decision_journal`.

Un registre únic per `REQUEST_ID`, `ID_INSC` i `UUID_OPERATION`. Camps: `UUID_JOURNAL`, lligam SIF/legacy, estat, actor, decisió immutable (`DESIRED_VALIDAT=1/2`), fingerprint SHA-256 que lliga request/actor/id/operació/decisió, hora de cada checkpoint i identitats UUID dels dos avisos.

**No** desa email, NIF/DNI, proves docents, tokens promocionals, noms, credencials, PDFs o missatges SMTP. No se suposa que aquesta taula existeixi a producció. Aquesta migració només s'ha creat a la branca DRAFT.

## 3. Repository: transaccions SIF i observació de l'estat real

`sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php`:

1. `begin(sifDb, requestId, uuidOperation, idInsc, desiredValidat, actorId)`: comprova format i operació CURS/JASOM en `PENDING_VALIDATION`, crea intenció única. Repetició exacta → reutilitza; mateixa inscripció o request amb actor/decisió/operació divergents → 409; cap mutació legacy.
2. `confirmLegacy(sifDb, legacyDb, requestId, actorId)`: reconsulta `recent_titulat`+JASOM i exigeix 1 o 2 coincident abans de `LEGACY_COMMITTED`. Pendent o oposada → 409, sense avançar.
3. `confirmProjection(sifDb, legacyDb, requestId, actorId)`: rellegeix legacy i `commercial_operation` + `discount_validation` SIF, bloqueja la fila, exigeix decisió idèntica i estat postprojecció, llavors `SIF_PROJECTED`. No invoca el projector.
4. `confirmOutbox(sifDb, legacyDb, requestId, actorId, secretaryEmail)`: rellegeix legacy **i també torna a verificar SIF**; exigeix dos avisos preexistents amb claus idempotents, tipus ALUMNE i SECRETARIA, template, payload de decisió, inscripció i correlació concordants. Després registra els UUID i `OUTBOX_QUEUED`. No envia correus.
5. `requireManualReview(sifDb, requestId, actorId, reason)`: estat terminal bloquejant i codi de motiu sense PII; replays només amb el mateix motiu. No permet reobrir sense procés separat auditat.
6. `findOpen(sifDb,limit)`: inventari de REQUESTED, LEGACY_COMMITTED o SIF_PROJECTED; **no executa res**, és una font per a futures eines internes de reconciliació autoritzades.

Totes les transicions escrites són transaccions **només SIF** amb `FOR UPDATE` i rollback. **NO** existeix transacció distribuïda, i una lectura concordant entre dues BD no impedeix que una altra via legacy modifiqui l'estat després. No interpretar checkpoints com a certesa immutable del món exterior.

### UML de seqüència · DESENVOLUPAT / CANDIDAT

```plantuml
@startuml
title UC-111 / A111-03 · checkpoints després d'evidència observable
actor "Operador secret. / coordinador futur" as O
database "SIF: novice_secretary_decision_journal" as J
database "BD WEB: recent_titulat" as W
database "SIF: operation + validation" as S
database "SIF: notification_outbox" as Q
O -> J : begin(requestId, actor, JASOM, 1/2)
J --> O : REQUESTED (o replay idèntic)
note right of O
Codi no activat:
autenticació, decisió legacy i retry
requereixen futur coordinador.
end note
O -> W : [futur] aplicar decisió sense SMTP i fer commit
O -> J : confirmLegacy()
J -> W : SELECT VALIDAT i unicitat JASOM
J --> O : LEGACY_COMMITTED o 409
O -> S : [projector existent] projectDecision()
O -> J : confirmProjection()
J -> W : revalidar VALIDAT
J -> S : revalidar operació, descompte i decisió FOR UPDATE
J --> O : SIF_PROJECTED o 409
O -> Q : [servei #327 pendent] encolar avisos
O -> J : confirmOutbox()
J -> W : revalidar VALIDAT
J -> S : revalidar decisió SIF FOR UPDATE
J -> Q : revalidar 2 avisos per key i payload
J --> O : OUTBOX_QUEUED o 409
@enduml
```

### Enduriment addicional — verificacions d'identitat i destinatari (09/10, PR #364 DRAFT)

En la revisió dels blobs de la branca s'han corregit tres mancances, sense alterar els serveis compartits:

- **Titular canònic:** `confirmLegacy`, `confirmProjection` i `confirmOutbox` rellegeixen `inscripcions.DNI` i el comparen, normalitzat, amb `commercial_operation_party.NIF_CIF` del participant; una fila absent/duplicada o identitat divergent acaba en conflicte **409**. Les fases de projecció/outbox també exigeixen que `discount_validation.SUBJECT_PARTY_KEY` coincideixi amb la `PARTY_KEY` del participant canònic.
- **Destinataris:** la signatura de `confirmOutbox` ara exigeix `secretaryEmail`, que **ha de provenir de configuració interna de confiança, MAI del navegador**. Compara `RECIPIENT_HASH` de l'alumne amb la normalització SHA-256 de `inscripcions.CORREU`, i el hash de secretaria amb l'adreça configurada; també comprova `TEMPLATE_VERSION=v1`, codi i origen JASOM, `recipient_resolution` i absència de secrets al payload.
- **Transport prematur:** mentre el journal avança per primer cop a `OUTBOX_QUEUED`, els dos registres `notification_outbox` han de continuar en `PENDING`; `SENDING`/`SENT`/`FAILED` anticipats fan **409**, sense reconciliació automàtica. Un replay d'un journal que ja era `OUTBOX_QUEUED` no torna a enviar.
- **Regressions incorporades:** el test MySQL `NovicePromotionSecretaryJournalRepositoryTest.php` incorpora derives de DNI i `PARTY_KEY`, hash d'adreça manipulat, canvi del correu de l'alumne, adreça de secretaria divergent, i `SENDING` anterior al checkpoint. **Tests escrits, NO executats amb MySQL**.

**Limitació de cursa:** cap doble lectura legacy/SIF substitueix la transacció distribuïda. El futur worker de notificacions ha d'estar explícitament condicionat al journal i a la configuració de destinatari; l'absència de connexió entre worker i journal és motiu de **NO-GO**. Aquests canvis continuen únicament a la PR #364 i no habiliten cap notificació.

## 4. Proves i matriu d'evidències

| Escenari | Desenvolupat | Execució demostrada |
| --- | --- | --- |
| Política de fases i recuperació estricta | Test `NovicePromotionSecretaryJournalPolicyTest.php` a MAIN | **3 tests / 14 assercions PASS** PHP 8.4.24; SHA exactes i lint |
| Intent unívoc / retry / actor + payload divergents | `NovicePromotionSecretaryJournalRepositoryTest.php` a DRAFT | **NO EXECUTADA: MySQL 8 absent** |
| Llegat pendent, commit després, projecció fallida, continuar després | Casos d'integració DRAFT | **NO EXECUTATS** |
| SIF projectat, 2 avisos idempotents, no SMTP ni concessió | Cas d'integració DRAFT | **NO EXECUTAT** |
| SIF divergent abans del checkpoint de l'outbox | Prova de regressió DRAFT | **NO EXECUTADA** |
| Review requerida bloqueja avançar; actor intrús denegat | Casos DRAFT | **NO EXECUTATS** |
| Dos workers concurrents, error injection entre 2 commit | **PENDENT DE DESENVOLUPAR** | **NO EXECUTAT** |
| HTTP/CSRF/permisos, clau HMAC i errors asíncrons | **PENDENT** | **NO EXECUTAT** |
| Producció, versions AEAT, qualsevol email SMTP real | Fora d'aquest tall | **NO VERIFICAT / NO DEPLOY** |

### Riscos i gates de merge

- **G0:** revalidar la migració nova contra l'índex i els noms de migracions actuals, sense editar cap SQL antic i respectant la taula `sif_schema_migration`. L'execució no és una autorització de migració a producció.
- **G1:** executar test real MySQL 8 amb `sif_test*` a localhost (i schema legacy sintètic); revisar índex únic `ID_INSC`, col·lisions amb operacions existents i durada de transaccions.
- **G2:** dos clients simultanis amb el mateix/diferent requestId, fallada abans/després de commit, retry després de timeout i reversió/identitat canviada.
- **G3:** l'actor passat és només una cadena validada pel repositori: **l'autenticació real, els rols, la consulta de documents i el CSRF són obligació del controlador futur**. No acceptar-lo des del browser com a prova.
- **G4:** `findOpen` és per a un operador intern autoritzat; encara falta worker operatiu que reconciliï amb dos stores, registres i alarma per `REVIEW_REQUIRED`. No reutilitzar directament l'actor enregistrat per saltar-se permisos de reconciliació.
- **G5:** PR #290 no es pot integrar mentre enviï SMTP abans de projecció SIF. La #327/#349 són candidates separades i encara no satisfan E2E.
- **G6:** accedir als dos stores dins la transacció SIF pot provocar retards/deadlocks; mesurar locks i definir límit de temps/retry. Cap garantía de lliurament únic d'SMTP per si sol.

**Veredicte:** journal funcional de checkpoints desenvolupat com a candidat, sense consumidor activat; **NO-GO** per a cutover, merge funcional i desplegament.
