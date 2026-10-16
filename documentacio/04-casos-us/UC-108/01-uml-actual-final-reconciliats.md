# UC-108 — UML ACTUAL (codi desenvolupat) i FINAL (objectiu)

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-108.** L'alta gratuïta no genera factura ni cobrament; consentiment, confirmació i matrícula continuen essent estats diferenciats. Les PR de recuperació i bloqueig d'altes no es donen per integrades.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Codi contrastat:** `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078` (09/10/2026). **ACTUAL** significa estàtica del codi a `codi-drive/web-actual/`, NO producció real; **FINAL** és disseny objectiu, NO implementació. Els diagrames històrics de `documentacio-pendent-validacio/07-uml-integrat/uc-108-*.md` es preserven sense validesa automàtica.

## 1. Superfícies i accions

| Pàgina | Apartats | Fitxers/accions acreditables al codi | Límits |
|---|---|---|---|
| P-TAS-01 `/tastets` | A portada, B gratuïtat, C llista/targetes, D modal avisos UC-125 | `pagina_tastets.php`, `Tastets.php`, `ajax/mostrar_pagina_tastets.php`, `mostrarTastets.min.js` | HTML i JS no modificats respecte ORIGINAL; modal UC-125 requereix auditoria separada |
| P-TAS-02 `/tastets/{slug}` | A títol, B portada, C presentació, D botó alta, E curs original/previsualització | `pagina_tastet.php`, `Tastet.php`, `ajax/mostrar_pagina_tastet.php` i JS de fitxa | `Tastet.php` desenvolupat evita dependència dura de curs original |
| P-TAS-03 `/inscripcions/tastets/{slug}` | A càrrega, B dades/doc/email, C comentaris/mailing, D errors/duplicat, E submit | `pagina_inscripcions_tastets.php`, `InscripcioTastet.php`, `mostrarInscripcionsTastets.min.js`, `obtenirCodiTastet.php`, `buscarSiHaRealitzatElTastet.php`, `enviarInscripcioTastet.php` | B01–B04 i B07/B09 bloquegen tancament |
| P-TAS-04 `/tastets/confirmacio/{slug}#token` | A token, B petició i confirmació, C incidència/contacte | `pagina_confirmacio_tastets_automatic.php`, `mostrarConfirmacioInscripcioTastetAutomatic.min.js`, `mostrar_confirmacio_inscripcio_tastet_automatic.php`, `PaginaConfirmacioTastet.php` | B05–B06: token sensible GET, v2 no validat en endpoint |

## 2. Classes ACTUALS — codi versionat, no runtime

```mermaid
classDiagram
direction LR
class Tastets {
 +retornarPaginaTastets()
 -__mostrarTastets()
}
class Tastet {
 +__construct(idUrl, dispositiu)
 +obtenirEstat()
 +mostrarBlocTastet()
 +retornarPaginaUnTastet()
}
class InscripcioTastet {
 +__construct(idUrl, tipus, dispositiu)
 +mostrar()
 +mostrarInput(...)
 +mostrarSelect(...)
}
class PaginaConfirmacioTastet {
 +__construct(id)
 +mostrarPaginaConfirmacio()
}
class Uc108Validation {
 +normalitzarNifNie(doc)$
 +validarNifNie(doc)$
 +validarEmail(email)$
 +validarContractePost(request)$
}
class Uc108ConfirmationToken {
 +issue(id, url, key, iat)$
 +verify(token, url, key)$
 +verifyLegacy(token, key)$
}
class MailSMTPComvive {
 +__construct(...)
 +enviat()
 +obtenirError()
}
class ConnexioBBDDSTMT
Tastets ..> Tastet
Tastet ..> ConnexioBBDDSTMT
InscripcioTastet ..> ConnexioBBDDSTMT
PaginaConfirmacioTastet ..> ConnexioBBDDSTMT
MailSMTPComvive ..> PHPMailer : adapter
```

**Advertiment de versió:** `validarContractePost()` existeix només a `web/Uc108Validation.php` d'aquesta branca, no a `codi-drive/web-actual/Uc108Validation.php`. No és cridat encara per cap controlador.\n\n**Advertiment:** els controladors `ajax/*.php` són procedurals, no inventar classes inexistents. Encara que el handler importi `Uc108ConfirmationToken`, no invoca `verify()` en el verificador actual. No inferir cap servei transaccional a partir d'aquest diagrama.

## 3. Classes FINAL proposades (encara no implementades)

```mermaid
classDiagram
class FreeSampleRequestService {
 +submit(command, idempotencyKey)
 +lookupStatus(requestId)
 +unlockExpired(personId, sampleId)
}
class SampleCatalogRepository {
 +activeBySlug(slug)
}
class SampleRequestRepository {
 +findLocked(person, sample)
 +insertOrReplay(command, key)
 +recordActivation(requestId, activatedAt, expiresAt)
}
class MailingSubscriptionPort {
 +ensureWithoutResubscribeOnRetry(requestId, person)
 +checkSuppression(person)
}
class NotificationOutbox {
 +enqueueAfterCommit(requestId, kind)
 +claimAndComplete(messageId)
}
class ConfirmationTokenService {
 +issueVersioned(requestId, route, expiryPolicy)
 +verifyVersioned(token, route)
}
class CampusManualOperation {
 +activateSevenDaysFromEffectiveStart(requestId)
 +extendAfterCredentialIncident(requestId)
}
class CommercialOperationPort {
 <<optional DEC-108-06>>
 +createNonBillableSample(requestId)
}
FreeSampleRequestService --> SampleCatalogRepository
FreeSampleRequestService --> SampleRequestRepository
FreeSampleRequestService --> MailingSubscriptionPort
FreeSampleRequestService --> NotificationOutbox
FreeSampleRequestService --> ConfirmationTokenService
FreeSampleRequestService ..> CommercialOperationPort : només si decisió
CampusManualOperation ..> SampleRequestRepository
```

**Condicionants:** DEC-108-01 (TTL/legacy), DEC-108-06 (SIF), política A→baixa→B. La notificació operacional no equival a lliurament SMTP acreditat.

## 4. Activitats ACTUAL per pàgina (lectura del desenvolupat)

```mermaid
flowchart TD
 A1[01.A/B Mostrar portada i gratuïtat] --> A2[01.C SELECT reptes actius i targetes]
 A2 --> A3{Acció?}
 A3 -->|Obrir tastet| B1[02.A/B/C carregar fitxa del slug]
 A3 -->|Modal d'avisos| AV[01.D UC-125 separat]
 B1 --> B2{Tastet actiu?}
 B2 -->|No| NE[No disponible]
 B2 -->|Sí| B3[02.D botó inscripció / 02.E curs original opcional]
 B3 --> C1[03.A formulari i codi asíncron]
 C1 --> C2[03.B/C validacions JS i mailing]
 C2 --> C3[03.D errors i precheck no autoritatiu]
 C3 --> C4[03.E POST amb omissions B02]
 C4 --> BUG[Handler B01 B03 B04 sense confirmació executable]
 BUG --> D1[04.A confirmació prevista però verificació B05/B06 incoherent]
 D1 --> D2[04.B/C pàgina textual o error]
 classDef danger fill:#fff1f1,stroke:#bb4444,color:#662222
 class BUG,D1 danger
```

**No equival a un flux provat:** es dibuixen també les ruptures observades. Els blocs de llistat no modificats tenen evidència de blob, no de publicació.

## 5. Seqüència ACTUAL de formulari i confirmació (defectes visibles)

```mermaid
sequenceDiagram
 autonumber
 actor U as Participant
 participant JS as Form JS
 participant H as enviarInscripcioTastet.php
 participant DB as MySQL legacy
 participant MAIL as MailSMTPComvive
 participant JSC as Confirmation JS
 participant HC as mostrar_confirmacio...php
 U->>JS: Completa DNI, email i email_conf
 JS->>H: POST nom,cog,dni,email,... sense email_conf/tipus_doc
 Note over H: $request assignat; $input i $esPost no assignats localment
 H->>DB: precheck INSC_CURS=1
 H->>DB: INSERT inscripcions_reptes no atòmic
 H->>MAIL: intents correu després INSERT
 H-->>JS: echo token (apareix dues vegades al fitxer)
 JS-->>JSC: navega #token
 JSC->>HC: POST amb token també a query string GET
 HC->>HC: base64 + HMAC CBC legacy manual (no verify v2)
 HC-->>U: confirmació o error no acreditat
```

## 6. Activitats FINAL separades per pàgina

```mermaid
flowchart TD
 P01A[01.A/B Portada i condicions] --> P01C[01.C Només tastets actius]
 P01C --> P02A[02.A/B/C Fitxa de slug i informació verificats]
 P02A --> P02D[02.D Formulari; 02.E enllaç curs comercial separat]
 P02D --> P03A[03.A Resolució autoritativa de tastet]
 P03A --> P03B[03.B Identitat i confirmació email al servidor]
 P03B --> P03C[03.C Informació mailing obligatori i baixa posterior]
 P03C --> P03D{03.D Estat/idempotency sota lock}
 P03D -->|Pendent / actiu| SAME[Reutilitza estat sense SMTP duplicat]
 P03D -->|Caducat| UNLOCK[Requereix desbloqueig i nova petició]
 P03D -->|Alta permesa| P03E[03.E Commit petició + outbox]
 P03E --> P04A[04.A POST token sense query i verify route/TTL]
 P04A --> P04B[04.B Confirmar petició, NO accés campus]
 P04B --> P04C[04.C Contacte i incidències]
```

## 7. Seqüència FINAL — sol·licitud, confirmació i secretaria

```mermaid
sequenceDiagram
 autonumber
 actor U as Participant
 participant WEB as Web
 participant S as FreeSampleRequestService (objectiu)
 participant DB as Repositori MySQL
 participant O as Outbox
 participant T as TokenService
 actor SEC as Secretaria
 participant M as Moodle
 U->>WEB: POST dades + email_conf/tipus_doc + clau idempotència
 WEB->>S: submit(command)
 S->>DB: TX SELECT/lock estat persona+tastet i validar oferta
 alt duplicat/actiu/bloquejat
 DB-->>S: estat existent
 S-->>WEB: resultat tipificat sense nous efectes
 else petició admesa
 S->>DB: INSERT o REPLAY únic + registres duradors
 S->>O: enqueue després commit / mateix TX si outbox
 S->>T: issue per ruta i política TTL aprovada
 S-->>WEB: REQUEST_RECEIVED + identificador
 WEB-->>U: confirmació de recepció
 end
 SEC->>M: activació MANUAL quan correspon
 M-->>SEC: activació efectiva timestamp
 SEC->>DB: venciment = activació + 7 dies exactes
 Note over SEC,M: incidència credencials que impedeix accés: 7 dies des resolució
```

## 8. Estat de verificació per tipus de diagrama

| UML | Documentat en aquest fitxer | Fonts contrastades | Provat en runtime |
|---|---|---|---|
| Classes desenvolupat | Sí | PHP principals i sha de blobs a auditoria | NO |
| Classes FINAL | Sí, proposta | Decisions funcionals UC-108 | NO, no implementat |
| Activitats P-TAS-01..04 | Sí | PHP/JS i PR #8/#9/#10 | NO |
| Seqüència actual alta+confirmació | Sí | AJAX/JS i SQL literals | NO |
| Seqüència FINAL i secretaria | Sí, proposta | Decisions i flux campus manual | NO |
| Estats (PENDING/ACTIVE/EXPIRED/BLOCKED) | Definits com a política, no esquema | `INSC_CURS` real sense semàntica completa | NO, pendent esquema |

**Criteri:** substituir els diagrames de desenvolupat només després de corregir els bugs B01–B06, revalidar tots els endpoints i executar proves. Els 32 subdiagrames PlantUML històrics són antecedents, NO un paquet nou validat.


## 9. Tall verificat posterior — validació pura P-TAS-03 (09/10/2026)

A la branca `audit/uc-108-contracte-post-2026-10-09`, `web/Uc108Validation.php` incorpora `validarContractePost(request)` amb 20 assercions unitàries i lint PHP correcte. **És codi desenvolupat que encara no és invocat pel handler**; la seqüència ACTUAL de §5 segueix essent la mateixa i els defectes B01–B06 continuen bloquejant el camí d'alta/confirmació. Referència: `03-validacio-contracte-post-2026-10-09.md`. No extrapolar els tests purs a HTTP, BD, SMTP o producció.


## 10. Tall frontend posterior — B02/B06 (branca 09/10/2026)

`web/js1619773569/mostrarInscripcionsTastets.min.js` ja inclou `email_conf` i `tipus_doc` en el POST de P-TAS-03; `web/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` transporta `keyEncr` només al body POST de P-TAS-04. Les crides AJAX utilitzen `window.location.origin`. Són **candidats desenvolupats, encara no servits**; la seqüència ACTUAL anterior continua essent la del `codi-drive` integrat a main. El diagrama de comparació i els SHA estan al document `04-transport-frontend-post-i-token-2026-10-09.md`. El backend de B01/B03/B04/B05 no és compatible i no s'ha provat cap servei real. No alterar les classes FINAL sense demostrar el consumidor.


## 11. Tall backend P-TAS-03 — frontera pura de l'alta (09/10/2026)

S'ha incorporat Uc108SubmissionBoundary::parse(method, post) a web/Uc108SubmissionBoundary.php, amb 21/21 proves de PHP sobre l'entrada POST i el slug. És una **classe DESENVOLUPADA, no cridada pel handler actual**, i reutilitza Uc108Validation::validarContractePost. No reetiquetar les seqüències ACTUAL de MySQL ni SMTP com a verificades. UML de detall: 05-frontera-backend-post-2026-10-09.md, §4. Per a les pàgines P-TAS-03 i P-TAS-04 continuen pendents els components mutadors B01/B03/B04/B05 i les portes de dades/SMTP/confirmació.


## 12. Tall de bloqueig/transacció separat — B04 (09/10/2026)

S'ha afegit `web/Uc108AtomicEnrollment.php` amb `lockName()` i `run()`. Té contracte de `ConnexioBBDDSTMT` per a `reserveNamedLock`, `beginTransaction`, `commitTransaction`, `rollbackTransaction` i `releaseNamedLock`. SHA font `20ef20a1ddde1070ab98d99ab3a5651b93602fc1`. No instància la connexió ni invoca SQL, SMTP o Moodle. Les 22 comprovacions unitàries amb fake DB estan provades, però **no** demostren serialització MySQL ni unicitat B04. No canviar els diagrames ACTUAL de l'endpoint legacy. UML de classes, seqüència FINAL i activitat d'error: `06-frontera-transaccional-i-proves-2026-10-09.md`.


## 13. Correcció de contracte de ruta JS/POST (09/10/2026)

A la seqüència DESENVOLUPAT de P-TAS-03, `window.location.pathname=/inscripcions/tastets/{slug}` es transforma en `urlPagina=/tastets/{slug}` pel JS (`vectUrlPagina[2]/[3]`). `Uc108SubmissionBoundary::parse()` ha de validar aquesta **ruta abreujada** i després derivar `tastetRoute=/tastets/{slug}`. El parser de #319 era incompatible amb el frontend i s'ha corregit amb proves PHP 24/24 i comprovació estàtica JS 11/11; vegeu fitxa `07-contracte-ruta-real-post-2026-10-09.md`. El handler actual no invoca encara el parser; la seqüència ACTUAL de producció continua no verificada.


## 14. Gate de metadades MySQL abans del SQL adapter (09/10/2026)

La classe DESENVOLUPADA `Uc108LegacySchemaReadiness` no participa en el flux de POST ni modifica dades; un CLI separat consulta exclusivament INFORMATION_SCHEMA i invoca `evaluate(tables, columns, indexes)`. Els diagrames de classes/seqüència d'aquesta precondició read-only es documenten a `08-inventari-esquema-legacy-readonly-2026-10-09.md`. `Uc108AtomicEnrollment` continua pendent d'adaptador SQL i prova de concurrència real. La vista FINAL incorpora el gate de DDL abans del desplegament; no s'afegeix cap aresta a la seqüència ACTUAL del navegador.


## 15. Model SQL de consulta P-TAS-03, sense cutover (09/10/2026)

Nova classe DESENVOLUPADA `web/Uc108LegacyRegistrationReadModel.php`: `inspect(db, command)` resol `amigable.URL`, `reptes.ID_URL/ESTAT=1` i `inscripcions_reptes` amb statements preparats, sense INSERT ni mailing. Distingeix `INSC_CURS=1` com a duplicat actiu i `0` com a revisió pendent; absència de registre retorna `CANDIDATE_UNVERIFIED`, **mai** autorització. Els diagrames de classes i seqüència FINAL estan a fitxa 09. No s'ha connectat amb `Uc108AtomicEnrollment`, ni amb el handler PHP actual. Original i producció no verificats.


## 16. Integració segura, aïllada, del recheck dins de lock (09/10/2026)

Nou `Uc108EnrollmentReadCoordinator::inspect(db,command)` a `web/`. Consulta `Uc108LegacyRegistrationReadModel` primer sense lock per resoldre el curs servidor; si no hi ha coincidències, executa `Uc108AtomicEnrollment::run`, revalida tastet i duplicitat amb la mateixa connexió mentre manté GET_LOCK/TX i retorna una decisió tipificada `writeAllowed=false`. La classe és DESENVOLUPADA, no cridada pel handler actual; la seqüència ACTUAL de `codi-drive/` continua defectuosa. UML classes + seqüència + activitats: fitxa `10-revalidacio-transaccional-doble-lectura-2026-10-09.md`. Els estats inesperats i el canvi de curs passen a revisió, no a alta.


## 17. Outcomes transaccionals observables a l'atomic boundary (10/10/2026)

`Uc108AtomicEnrollment` incorpora `Uc108AtomicOutcomeException(outcome, cause)` sense tocar la connexió compartida. L'activitat FINAL d'un futur INSERT/outbox no ha de reintentar cegament `COMMIT_OUTCOME_UNKNOWN` ni `COMMITTED_RELEASE_FAILED`: cal rellegir un ledger idempotent verificat. Diagrama de seqüència de COMMIT/RELEASE i límits de l'adaptador a `11-classificacio-outcome-commit-rollback-release-2026-10-10.md`. Les classes de lectura i el handler ACTUAL continuen desconnectats. Estat DESENVOLUPAT amb 38/38 proves fake, no MySQL real.


## 18. Adaptador de sessió MySQL amb RELEASE verificat (10/10/2026)

Afegida a la vista DESENVOLUPAT `Uc108StrictReadSession` (`web/`) que adapta la *mateixa* instància `mysqli` accessible via `ConnexioBBDDSTMT::connexio`, amb validació de resultat GET_LOCK i RELEASE_LOCK, true de begin/commit/rollback i només quatre SELECT coneguts a `prepare`. **Encara no cridada al runtime**; `Uc108EnrollmentReadCoordinator` consumeix la interfície compatible amb aquesta classe en una futura integració. Diagrames de classes i seqüència del probe de dos clients a la fitxa 12. Prova amb MySQL real pendent; la classe legacy i l'endpoint actual continuen inalterats.


## 19. Test conjunt de les cinc classes i adaptador estricte (10/10/2026)

La seqüència DESENVOLUPAT de `Uc108EnrollmentReadCoordinator` cap a `Uc108LegacyRegistrationReadModel` i `Uc108AtomicEnrollment` sobre `Uc108StrictReadSession` s'ha provat sense substituir cap de les cinc classes de negoci. Test `web/tests/uc108_strict_composed_transaction_test.php`, 25/25 PHP 8.4 local, només `mysqli` i statements simulats. Diagrama a la fitxa `13-prova-integrada-cinc-classes-2026-10-10.md`. La seqüència ACTUAL de l'endpoint original i el camí FINAL d'INSERT/outbox romanen pendents; no hi ha cutover ni autorització `writeAllowed`.


## 20. Decisió del probe GET_LOCK sense falsos positius (10/10/2026)

La seqüència DESENVOLUPAT de prova de dos clients ara diferencia `GET_LOCK=0 → CONTENDED` de `GET_LOCK=NULL → UNKNOWN` i de les excepcions SQL. L'script opt-in només accepta CONTENDED per demostrar que el lock mantingut per la primera sessió impedeix l'adquisició de la segona. No hi ha test real MySQL; diagrama i casos a la fitxa 14.


## 21. Seqüència d'instrumentació MySQL read-only opt-in (10/10/2026)

Eina desenvolupada `web/tools/uc108_mysql_controlled_read_flow_probe.php` que prepara una sessió `mysqli` única, un document `Altres` aleatori i el flux `Uc108EnrollmentReadCoordinator::inspect()` sobre `Uc108StrictReadSession`. La sortida només declara `READ_FLOW_VERIFIED` amb `writeAllowed=false`, mai una alta. El diagrama de seqüència i gates de seguretat consten a la fitxa 15. No s'ha executat contra MySQL real ni connectat a l'endpoint.


## 22. Auditoria de restricció UNIQUE i nullabilitat (10/10/2026)

La classe `Uc108LegacySchemaReadiness::evaluate` distingeix ara `UNIQUE(CURS,DNI)` de `UNIQUE(CURS,DNI,INSC_CURS)`; la segona no impedeix un registre d'alta i un de baixa per al mateix alumne. A més, llegeix `IS_NULLABLE` de `CURS`/`DNI` i exigeix informació coneguda de `NOT NULL` per comptar l'índex cru com a candidat. Els diagrames i la taula de decisions, a la fitxa 16, reflecteixen DESENVOLUPAT i no una modificació de la BD ACTUAL. El resultat general continua `NO_GO`.
