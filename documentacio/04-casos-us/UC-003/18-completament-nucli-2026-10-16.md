# UC-003 — Completament de la implementació del nucli asíncron

> **Revalidació posterior del lliurament:** [19 — dependències del paquet PAY](19-release-closure-2026-10-16.md) identifica tres omissions reals del manifest compartit. L'estat «nucli implementat en branca» es manté acotat al codi; **la composició del paquet té un pendent d'integració de codi en altres fronts**, separat de les proves d'entorn. El nou contracte de release és FAIL sobre els manifests observats, no s'inclou als 109 PASS històrics.

**Encàrrec:** «continuem fins a accabar d'implementar el cas d'ús», 16/10/2026. Continuació de [17 — auditoria amb procedència i dependències](17-reauditoria-consolidacio-2026-10-16.md), a la mateixa PR #994; no es crea un worker competidor.

**Main revalidat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, sense canvis respecte de la primera passada. **Punt de partida de la branca:** `dd7a8e9acc178d7072e6b9bb1b0225734eec32d3`. AGENTS/decisions del tall anterior continuen aplicables. Aquest canvi completa el contracte tècnic de resultat que el classificador canònic ja exigia; no introdueix una política fiscal o comercial nova.

## Estat de desenvolupament i abast exacte

**NUCLI UC-003 IMPLEMENTAT EN BRANCA — PENDENT D'INTEGRACIÓ A MAIN.** L'abast és el processament asíncron comú PAY/SIF: entrada signada, custòdia, correlació, cua, claim, preflight abans d'efectes, dispatch als handlers, retorn de liquidació/postcommit i terminal PROCESSED/RETRY/INCIDENT amb traçabilitat. Dins de la frontera revisada no s'ha identificat cap altre pendent propi de codi després de corregir el contracte terminal.

Això **no certifica** el desenvolupament complet de les UC de compra, multireceptor, notificacions, interfície de retorn o operació manual d'incidències. Els seus canvis no s'han importat ni reimplementat. El nucli consumeix els handlers existents; els casos que un handler no pot liquidar continuen fallant tancats, sense prometre que hi hagi executor fiscal per a totes les variants. La presència d'una classe no acredita aquell altre recorregut.

La integració a main resta pendent perquè l'encàrrec original prohibeix fer merge sense autorització expressa, que no s'ha afegit en aquesta continuació. Una implementació completada en branca no s'etiqueta com integrada ni desplegada. MySQL/CI/E2E pendents continuen a l'eix de verificació, sense convertir-se automàticament en desenvolupament absent.

## Defecte final i correcció executable

La primera correcció de #994 separava la matriu fiscal de l'estat de cua. Quedava una escletxa comuna: un processador podia retornar `ok=true` i UUIDs amb `status='DONE'`, `RETRY`, `INCIDENT`, un nombre o un objecte; el worker persistia PROCESSED i el CLI rebutjava després el resultat. Si arribaven dues projeccions fiscals incompatibles, se sobreescrivia `fiscal_status`.

Ara `RedsysCallbackWorker::completedWorkerResult()` aplica aquesta seqüència, **abans de markProcessed**:

1. Manté el guard `ok===true`, `uuid_factura` i `uuid_payment` no buits.
2. Conserva la projecció fiscal de `status` a `fiscal_status`; dues projeccions presents i diferents produeixen conflicte, no sobreescriptura silenciosa.
3. Rebutja tipus de status incompatibles, sense convertir objectes/nombres a text.
4. Executa el mateix `RedsysWorkerResultClassifier` que consumeix el CLI. Una incompatibilitat es converteix en conflicte funcional del worker i passa per INCIDENT amb fencing/journal, en lloc de persistir un fals terminal i fallar fora del worker.
5. Només retorna el resultat compatible a `markProcessed`. Els resultats ja normalitzats de #962, inclosos `fiscal_documents`, es preserven íntegrament.

La validació és posterior al handler i als consumidors postcommit. **No desfà un cobrament/factura que el handler ja hagi confirmat.** Un resultat incompatible reclama conciliació de la feina i del DS_ORDER; no autoritza tornar a cobrar, crear una segona F1, esborrar efectes ni reencuar manualment. Les claus/rebuts persistits continuen sent l'autoritat per a recuperació.

No es modifiquen `InvoiceService`, `PaymentService`, cua SQL, callback, bridge compartit ni wiring CLI. La signatura del worker i les transicions amb LOCKED_BY/ATTEMPTS no canvien.

## Errors i recuperació comprovats amb codi real i PDO simulat

Nou runner `sif/tests/run-uc003-worker-recovery-no-db.php`: worker, queue repository, IncidentRepository, IncidentActionRepository, redactor, validador d'idempotència i classificador **originals**, amb dobles només de PDO i processador econòmic. Parteix d'un claim adquirit; l'adquisició la cobreixen els runners existents.

| Escenari | Resultat comprovat |
| --- | --- |
| Error tècnic als intents 1, 2, 3 i 4 | RETRY amb 1/5/15/60 minuts, missatge redaccionat i sense incident terminal. |
| Conflicte 409 o validació 422 | INCIDENT i acció OPEN del journal dins la mateixa transacció de cua. |
| Cinquè error tècnic | INCIDENT amb missatge redaccionat, actor SYSTEM i commit conjunt. |
| Sis resultats incompatibles: estat desconegut, fals RETRY/INCIDENT d'èxit, nombre, objecte o projecció fiscal contradictòria | Cap PROCESSED; INCIDENT comptable pel CLI. |
| Falta UUID de pagament o ok=false retornat pel processador | Guard existent rebutja l'èxit; INCIDENT. |
| Fallada injectada a INSERT del journal | Rollback conjunt de cua i incidència; es propaga l'error i la feina queda PROCESSING recuperable pel reaper existent. |
| Canvi de propietari/generació abans del terminal | StaleRedsysJobClaimException; no es modifica el claim del nou propietari ni es crea incidència en nom seu. |
| Intent revocat | INCIDENT abans d'invocar el processador econòmic. |
| Resultat ja normalitzat amb projecció fiscal i documents | Persistència i sortida idèntiques; classificació PROCESSED. |

Els locks alliberats i l'absència de transacció pròpia oberta s'asserten a la sortida de cada cas. La simulació comprova l'ordre dels efectes i les crides del codi, **no** l'aïllament/rollback real d'InnoDB ni els assentaments fiscals. Cap classe productiva s'ha reemplaçat per una versió simplificada.

El runner ingress anterior carrega ara també `RedsysWorkerResultClassifier`, dependència nova del worker que aquell runner incloïa amb una llista explícita. L'error transitori del fixture s'ha corregit; no s'ha retirat el cas ni relaxat el guard.

## Evidència executada

PHP CLI 8.3.6. [JSON complet: control negatiu, stdout/stderr, sintaxi i blobs](evidencia-completament-nucli-2026-10-16.json).

| Prova | Estat |
| --- | --- |
| Nou runner sobre worker del primer commit #994 | **13 PASS / 6 FAIL**, regressió reproduïda. |
| Nou runner sobre worker corregit | **19 PASS / 0 FAIL**. |
| Guard existent | **12 PASS / 0 FAIL**. |
| Frontera CLI existent | **36 PASS / 0 FAIL**. |
| Classificador existent | **12 PASS / 0 FAIL**. |
| Claim pur existent | **16 PASS / 0 FAIL**. |
| Ingress/reaper offline existent | **8 PASS / 0 FAIL**. |
| Contracte pur de factura coberta | **6 PASS / 0 FAIL**. |
| Sintaxi PHP del subconjunt local materialitzat | **68 PASS**; no és lint de tot el repositori. |
| Workflow guard YAML | **Parse PASS**; inclou runner nou i ingress, sense BD ni secrets. |
| Suite MySQL, dues sessions, HTTP/Redsys sandbox, documents, AEAT, SMTP, hosting | **NO EXECUTAT**, ajornats. |

Total final **109 comprovacions locals PASS**, de granularitats diferents, sense sumar-hi el control negatiu ni les sintaxis. Els 90 PASS de la primera passada són històrics, no un total addicional. El test GRUP amb `fiscal_status.payment` continua només validat sintàcticament; la seva execució MySQL no s'ha fingit.

## Coordinació i integració

La llista vigent de PR obertes s'ha reconsultat. #994 i #966 continuen obertes, no fusionades. Contrastades també les llistes de paths noves de #993/#998 (estat CURS) i #996 (gate documental): no es toquen aquests fitxers. Les reserves anteriors #962/#976/#969/#902/#885/#919 es mantenen; els heads poden avançar i no es presenten com main.

| Àmbit | Pendent real |
| --- | --- |
| Nucli UC-003 | Revisió i integració de #994; no resta un nou fitxer runtime propi identificat per desenvolupar en l'abast contrastat. |
| Certificació #966 | Reconciliar la conclusió antiga amb #994 i amb #960 ja promoguda. No s'editen els seus fitxers de governança/README en una branca competidora. |
| Variants i canals | #962 multireceptor/representació documental, #976 GRUP/outbox, #885 retorn CURS, #993/#998 estat/caducitat, #996 gate documental, notificacions #902/#969. No convertir els seus pendents en un executor absent del nucli ni declarar acabades les UC consumidores. |
| Operació manual d'incidències | No s'afegeix un bypass INCIDENT→RETRY; correspon a l'operació autoritzada i al contracte pendent de la UC responsable. |
| Configuració i dades | Preflight d'esquema instal·lat, configuració per entorn, credencials privades, cutover/drenatge, cron/supervisor i flags. Cap actuació aplicada. |
| Verificació posterior | MySQL/concurrència/replay després de commit, projeccions, sandbox Redsys i consum real PDF/AEAT/SMTP. No són autorització de desplegament. |

**SUPERADA PER aquest increment** la conclusió de la primera passada que encara deixava la validació terminal pròpia incompleta en branca. Es conserven el defecte, l'evidència inicial i les limitacions històriques. La certificació sobre main només es podrà actualitzar al SHA resultant d'una integració expressament autoritzada.

**Sense merge, desplegament, FTP, migracions, activacions de flags, correus ni operacions econòmiques. NO-GO d'explotació fins a la verificació posterior.**
