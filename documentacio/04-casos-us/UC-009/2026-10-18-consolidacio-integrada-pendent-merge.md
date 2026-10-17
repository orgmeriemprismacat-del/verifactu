# UC-009 — Consolidació única de desenvolupament sobre main (18/10/2026)

**Estat exacte:** CODIFICAT EN BRANCA D'INTEGRACIÓ · NO FUSIONAT A MAIN · ENTRADES INTRANET DESACTIVADES PER 503 · NO DESPLEGAT. El desenvolupament del subrecorregut de cua AEAT, intent, evidència, consulta i conciliació és candidat complet en aquesta branca; **la UC global encara no pot declarar-se integrada ni operativa**. Cap canvi de configuració real, secret, DDL, flag, FTP, certificació PRE o transport AEAT live.

## 1. SHA, decisions i procedència

- **Repositori:** orgmeriemprismacat-del/verifactu
- **main fixat com a pare de la candidata:** 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6 (18/10/2026). No inferir que cap commit posterior de main queda incorporat.
- **Branca integrada:** integration/uc009-consolidacio-selectiva-20261018. Consultar el HEAD real i el [manifest exacte](2026-10-18-manifest-integracio-selectiva.json); l'índex fixa la procedència de cada blob, no diu que el codi sigui a main.
- **PR font, totes preservades sense merge:** #1026 (integritat terminal, FK i darrera attempt), #995 (accés preparat/release/plantilles), #979 (runner release gate), #975 (SENT ≠ ACCEPTED), #877 (diagnòstic de menú), #924 (readiness amb REVIEW, propietària UC-054) i #922 (incidències de cua, propietària UC-077).
- **63 fitxers font:** 58 blobs Git exactes dels heads d'origen, 5 adaptats. Adaptacions: plantilla development AEAT amb flags UC020c/d OFF de main preservats; read model d'operacions i test d'UC-077 ampliats només amb dos tipus UC005 que bloquegen l'enviament. Les altres dues adaptacions són l'índex README UC-009 (estat actual sense eliminar històric) i el runner pur UC-054 (fixtures de sis estats coherent amb el servei). S'afegeixen tres fitxers propis: aquest dossier, el workflow de gate conjunt i el verificador de blobs/procedència. El manifest documenta els blobs de font i cada adaptació. Cap port en bloc d'original ni de codi-drive.
- **Governança vigent:** AGENTS.md; registre-decisions.md; DEC-AEAT-F3-2026-10-04 (F3 exclòs de 1.0.0); DEC-AEAT-UC009-2026-10-12-01 (destí/RELEASE_ID/ancoratge/recuperació sense SOAP); DEC-PR-HYGIENE-2026-10-12-01 (fonts preservades); DEC-GOV-UC-DEV-2026-10-16-01 (desenvolupament separat de proves). No es redefineix criteri fiscal ni s'aprova l'enviament PROD.
- **Històric SUPERAT només com a foto del main del seu moment:** dossiers 09/10 i 10/10 que indiquen absència de migració RELEASE_ID, worker schema/F3, API read model i pàgina adaptada. Els serveis corresponents ja són a main al tall 18/10; el nou lot continua **en branca**. Es conserven les fitxes/UML originals, així com #213, #313, #316, #324 i #331. La subsanació/anul·lació de #723 **no** es dona per implementada pel fet d'existir el transport.

## 2. Recorrregut executable auditat

1. Productors SIF d'altres UC creen el snapshot fiscal immutable, factura_registres, fiscal_queue i hash. No s'invoquen API fiscals legacy com a alternativa d'enviament.
2. **CLI remissió:** sif/scripts/run-aeat-worker.php exigeix exactament --send-test o --send-production, SIF_ENV/AEAT_MODE/endpoint canònics, gate privat i RELEASE_ID només en PROD, AeatPreflight, MigrationRunner::inspect i auditoria d'exclusió F3 abans del processador.
3. **Worker serial:** SerialWorker aplica GET_LOCK a l'emissor/BD, head ordenat no SENT i fencing CLAIM_TOKEN. REVIEW/PROCESSING/DEAD_LETTER/retry no vençut no se salten. FlowControlledTransport guarda HOLD persistent abans de xarxa: si no pot persistir-se, no s'envia. Si es perd la capacitat d'actualitzar el temps d'espera després de resposta, conserva resposta terminal i HOLD per recuperació manual.
4. **Abans de SOAP:** FiscalQueueProcessor valida payload/hash encadenat, guard fiscal UC005, i crea l'aeat_submission_attempt amb registre, cua, ENVIRONMENT, ENDPOINT_CODE, RELEASE_ID, request hash i EVIDENCE_ID. Desacord fiscal o error tècnic → REVIEW i incidència específica; resultat incert → UNCERTAIN + REVIEW; corrupció d'integritat → quarantena. No reintentar un resultat potencialment enviat sense conciliació.
5. **Transport:** SoapTransport torna a consultar el release gate abans de cada HTTP PROD, fa SOAP mTLS només contra endpoint AEAT permès, desa request/response privats ancorats i valida XML/XSD, emissor, identitat de factura i estat de línia. SENT vol dir resultat processat, no ACCEPTED.
6. **Consulta/operació:** API sif/public/api/aeat/operations.php només POST HMAC, actor/rol, READ i READ+RECONCILE; summary, list, detail, preflight. API preflight incorpora schema, àmbit fiscal i alerta de cua REVIEW/DEAD_LETTER/due/stale; no filtra secrets, XML privat o gate file. Lector d'incidències inclou AEAT_*, FISCAL_PAYLOAD_CONFLICT i les dues excepcions exactes UC005 pre-SOAP; altres incidents UC005 queden fora.
7. **Conciliació protegida:** dues rutes separades. Terminal exigeix darrera attempt no ambigua, estat persistit coherent amb estado_registro/RESPONSE_CODE/CSV, resposta HTTP 200 SHA ancorada i hash de request immutable. UNCERTAIN llegeix el bundle privat verificat amb endpoint/mode/ENVIRONMENT/RELEASE_ID i resultat AEAT. Ambdues comproven FACTURA_REGISTRE_ID ↔ UUID_FACTURA/fiscal_order i hash-chain sota lock; dues attempts amb mateix màxim ATTEMPT_NO bloquegen totes dues. Qualsevol contradicció → 409/REVIEW, sense segon SOAP i sense actualització fiscal; èxit → cua/registre i event d'auditoria en una transacció.
8. **INTRANET preparada però OFF:** intranet/sif-registres-aeat.php i intranet/ajax/sif/sifAeat.php conserven HTTP 503 incondicional **abans de sessió i configuració**, sense bypass per flag. El cos preparat empra LegacyInvoiceReadContext + SifAuthenticatedActor, SifAeatAccess, CSRF en mutacions, SifInternalAeatClient HMAC same-origin, assets locals i marcador SENT neutre. Preflight de menú és exclusivament de consulta, no insereix apartats ni activa la pantalla. La integració de notificacions #825 continua sense acreditar entrega SMTP o sincronització efectiva.

**Persistència principal:** factura, factura_registres, fiscal_queue, aeat_submission_attempt, aeat_worker_state, errors_verifactu i operational_event, més fitxers d'evidència en directori privat. Les migracions són **codi existent**; aquest canvi no n'executa cap.

## 3. Matriu de consolidació i dependències

| Àmbit | Candidat i procedència | Estat |
| --- | --- | --- |
| Worker, ledger, preflight schema/F3, evidència | Versions vigents de main, no sobrescrites per històric #213 | Integrats a main abans d'aquest lot |
| Controls nous de conciliació | Blobs exactes #1026: AeatTerminalResponseConsistency, AeatReconciliationRecordGuard, AeatLatestSubmissionAttemptGuard, serveis i tests | **En candidata**, no a main |
| Permisos/release, plantilles i UI preparada | #995, inclosa adaptació DEV que conserva UC020c/d OFF | **En candidata**, 503 intacte |
| Menú | #877 exacte, només lectura | **En candidata**, no menú activat |
| Estado SENT/ACCEPTED | #975 JS/test exactes | **En candidata**, no visible amb 503 |
| Prova de release | #979 exacta, runner principal + lint | **En candidata**, encara no executada contra MySQL |
| Readiness REVIEW | Servei i API #924 exactes; runner offline UC-054 adaptat perquè els casos positius incloguin les sis categories de cua | **En candidata**, no canvia worker real |
| Incidències UC-077 i UC-005 | #922 preservat + 2 exclusions UC005 específiques afegides, test adaptat | **En candidata**, no obre un altre lector |
| Històric fiscal no resolt | #723 i #732 (mapper/subsanació/anul·lació, AEAT release i evidències) | **Pendent del seu front**, no inventar cobertura |

No s'han tocat els heads d'origen. La candidata proposa una integració única; si s'arriba a autoritzar una fusió cal reconciliar o tancar administrativament les fonts després de comprovar els deltes per evitar integracions paral·leles.



### Comprovació addicional del contracte UC-054

En compondre els fronts, el runner pur de #924 tenia fixtures «healthy» amb només DEAD_LETTER i REVIEW, però l'AeatQueueOperationalAlerts exacta de la mateixa PR exigeix els sis comptadors PENDING/PROCESSING/RETRY/REVIEW/SENT/DEAD_LETTER. Aquesta contradicció fa que el runner antic llanci InvalidArgumentException en el primer cas positiu. S'ha corregit **només al candidat d'integració**, amb cinc casos nominals i deu adversarials, cadascun amb les dades necessàries per provar la seva dimensió. El servei i el contracte de readiness d'UC-054 no es modifiquen. PR propietària #924 informada amb fitxer, SHA i prova. El nou runner és CODIFICAT, **NO EXECUTAT sobre el checkout compost**.

### Verificació de procedència integrada

Nou script PHP sense BD ni xarxa: [check-integrated-manifest.php](../../05-proves-i-evidencies/UC-009/check-integrated-manifest.php). Recalcula el SHA Git dels bytes (blob + mida + NUL + contingut) dels 63 fitxers font i dels tres fitxers auxiliars propis; compara les 58 còpies exactes i cinc adaptacions amb el manifest, comprova que no s'han promocionat fitxers d'original/codi-drive, que les dues entrades retornen 503 abans d'accés i que la plantilla PROD conserva PRODUCTION_ENABLED=0. S'executarà abans de les proves offline del workflow conjunt. **És CODI DE VALIDACIÓ ESCRIT, NO PROVA EXECUTADA** en aquesta sessió; si les fonts canvien, revisar i repinnar el manifest justificadament.


### Gate de proves preparat però no acreditat

Workflow nou: .github/workflows/uc009-integration-offline.yml. Exercita sintaxi PHP/JS, barrera 503, cos de pàgina/bridge preparat en fixtures, HMAC/actor/menu amb dobles, controls purs de release/cua/conciliació i proves Python HTTP exclusivament en loopback. No executa MySQL, AEAT extern, migracions ni canvis de producció. **No declarar PASS** fins a disposar de jobs Actions amb passos reals o executar-los en un checkout complet i identificat. La incidència transversal d'Actions amb steps=[] continua separada.

## 4. Evidència disponible i pendents separats

**Revisió estàtica nova en aquesta branca:** comprovats els 503 incondicionals, access shared, JS SENT neutre, menu read-only, release gate revocable, readiness queue, visibilitat dels dos bloquejos UC005, test de gate, PROD disabled i els flags comercials DEV preservats: **11/11 contractes de font PASS**. Les comprovacions de text no són execució PHP, HTTP ni MySQL.

**PASS històrics, només pels seus SHA:** #1026 aporta 47/47 proves pures offline PHP 8.4.24 i 8/8 lint en còpia byte-exacta. #995, #975, #877 i #924 aporten les proves locals descrites als seus dossiers; el candidat conjunt **no** hereta els resultats com a suite conjunta verda. El JSON d'evidència de #1026 es preserva exacte.

**NO EXECUTAT en aquesta consolidació:** suite PHP integració/MySQL sobre el commit compost, concurrència dos workers, proves navegador/sessió/CSRF/HMAC, certificat/test SOAP real, inspecció de dades/migracions de sif_test i sif_pre, notificacions i publicació de menú. GitHub Actions històric retorna failure amb jobs sense passos; la conclusió és «CI no executat funcionalment», no FAIL de codi ni PASS. Aquests tests d'entorn es mantenen ajornats expressament i no són una excusa per ocultar manca de codi.

**PENDENTS de codi/decisió del cas global:** revalidar els requisits fiscals separats dels productors #723, procediments d'anul·lació/subsanació sota les seves UC, i resoldre #732 amb la fotografia actual de main; estudiar permisos/menú i l'ordre de cutover en entorn real abans de treure el 503. Encara no es pot certificar el desenvolupament global a main segons DEC-GOV-UC-DEV-2026-10-16-01.

**Límits d'autorització:** aquesta branca no és release. No fer merge, desplegament, FTP, DDL, activació de flags, retirada de 503, enviament AEAT TEST/PROD o modificació de credencials/certificats sense autorització expressa. PROD NO-GO.
