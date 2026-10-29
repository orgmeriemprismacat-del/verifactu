# UC-003 — Abast fiscal SIF, acceptació i evidències (29/10/2026)

**Base Git auditada:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Aquest document es limita a la responsabilitat **indirecta fiscal** d'UC-003 (orquestrar i garantir la procedència d'un cobrament bancari que pot provocar emissió/assignació SIF); el **registre fiscal, hash, cadena, AEAT, PDF/QR i declaració responsable pertanyen al SIF global i les seves UC especialitzades**. Sense execució actual de PHP, MySQL, Redsys ni AEAT. [Auditoria UC-003](24-auditoria-documental-i-tracabilitat-2026-10-29.md) · [UML](25-uml-vigent-2026-10-29.md).

## 1. Diferenciar obligació legal, control tècnic i política PrisMa

| Punt | Naturalesa | Responsabilitat i evidència | Estat audit |
|---|---|---|---|
| Integritat, inalterabilitat, traçabilitat, conservació i registre de facturació d'alta/anul·lació | **REQUISIT SIF** si aplica normativa al sistema | SIF central: InvoiceService, model fiscal/seqüència/hash/registre; UC-003 no emet un registre d'alta des del callback HTTP | COMPARTIT, proves fiscals E2E no verificades |
| Empremta/encadenament, format de registres, AEAT i mode de remissió | **REQUISIT SIF** amb matisos segons modalitat VERI*FACTU o NO VERI*FACTU | UC fiscal del SIF, no RedsysCallbackQueueRepository | COMPARTIT, entorn/mode real no verificats |
| Registre d'esdeveniments específic de NO VERI*FACTU | **CONDICIONAL**: AEAT FAQ indica que no és exigible amb la mateixa regla per VERI*FACTU | Verificar mode SIF global; no imposar falsa obligació a UC-003 per si sola | PENDENT contrast de mode |
| Declaració responsable del productor i versions del SIF | **REQUISIT GLOBAL SIF**, art. 13 RD 1007/2023 i art. 15 Ordre HAC/1177/2024 | **Esborrany de declaració candidata 1.0.0 existent** a documentació històrica pendent de validar; vincular UC-003 al sistema/versió, no emetre declaració individual | **ESBORRANY PRESENT, NO SUBSCRIT**; signatura, versió efectiva i accessibilitat al SIF no acreditades |
| Informació i QR a la factura | **REQUISIT DOCUMENTAL FISCAL** de la factura, segons modalitat i format | UC d'emissió/PDF/QR, no resposta de callback ni retorn navegador | COMPARTIT, no verificat per UC-003 |
| DS_ORDER exacte, HMAC, idempotència, lock/reaper, journal signat, redacció de secrets, transicions terminals | **ENGINYERIA/SEGURETAT del projecte** que sosté integritat i traçabilitat; no substituir per ell els requisits fiscals | callback, validator, repositories, worker, CLI, migracions | IMPLEMENTAT EN CODI MAIN; validació entorn pendent |
| Fraccionament, exempcions, receptor mixt, factura anterior, devolució distinta de rectificativa | **REGLES DE NEGOCI + TRACTAMENT FISCAL CONDICIONAL** | DEC-FRAC, UC-001/002/004/014/015/016/088 i UC rectificatives; validació fiscal quan cal | COMPARTIT, no certificar totes les variants |

**Fonts oficials contrastades el 29/10/2026 (BOE i AEAT):**
- [BOE — Reial decret 1007/2023, text consolidat](https://www.boe.es/eli/es/rd/2023/12/05/1007/con), especialment arts. 8–13 i 15–16. El text consolidat és informatiu; per efectes jurídics preval la publicació oficial.
- [BOE — Ordre HAC/1177/2024](https://www.boe.es/eli/es/o/2024/10/17/hac1177/con), especificacions dels registres, hash, QR i formats.
- [AEAT — FAQ sobre registre d'esdeveniments, actualitzada a 21/10/2026](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html): exigència específica dels SIF NO VERI*FACTU.
- [AEAT — FAQ de declaració responsable del productor](https://sede.agenciatributaria.gob.es/Sede/eu_es/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html): una declaració per **versió del producte SIF**, llegible i accessible dins del sistema; conservar declaracions de versions anteriors.

No inferir terminis normatius de notes de premsa. Abans de l'activació, verificar text BOE publicat que resulti aplicable i la modalitat exacta del SIF. Cap conversa ni aquesta matriu és dictamen fiscal.

### Estat real de la declaració responsable comuna (verificació de document del repositori)

Hi ha un **fitxer Markdown i còpies DOCX** a `documentacio-pendent-validacio/01-compliment-aeat/`, inclòs [l'esborrany de declaració responsable SIF PrisMa](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md). El primer paràgraf l'identifica com a **«BORRADOR DE LA VERSIÓN CANDIDATA 1.0.0. NO SUSCRIBIR TODAVÍA»**, i hi ha controls de representació, evidència, versió, tipus i desplegament expressament pendents. **No** és absent, però tampoc és una declaració formal acabada, aprovada o publicada.

La versió i activació es descriuen en fitxes històriques [UC-046](../../../documentacio-pendent-validacio/07-uml-integrat/uc-046-activar-versio-declaracio-responsable.md) i [UC-083](../../../documentacio-pendent-validacio/07-uml-integrat/uc-083-registrar-activar-versio-declaracio.md), qualificades **DISSENY/BLOQUEJANT** al seu tall. La presència de taules `sif_version` i `sif_declaration` no acredita document signat, hash del document en custòdia, ni paritat de la versió a hosting. La verificació d'aquests punts pertany a l'expedient **global SIF**; UC-003 només hi ha d'aportar una relació amb les seves versions de codi i evidències.

**Criteri documental:** `EXISTEIX BORRADOR` → `PENDENT VALIDACIÓ/FORMALITZACIÓ GLOBAL`; cap acció d'aquest dossier no autoritza signar ni afirmar conformitat jurídica de la versió.


## 2. Factura, cobrament, registre i efecte fiscal

1. El callback autenticat **no emet ni modifica factura**: grava custòdia i notifica a la cua. El terminal bancari tampoc és el registre fiscal d'alta.
2. Després de claim segur, el handler de variant invoca les UC de factura i/o de cobrament. La decisió **factura nova o reutilització** depèn de cobertura fiscal prèvia, regles de fraccionament, receptor, tipus de factura i estat del registre original. No inventar `F1` universal: fiscalitat de cada operació en les UC propietàries.
3. Emissor, receptor, sèrie, número, dates, descomptes, exempció quan legalment pertoqui, fraccions i imports exactes provenen de l'emissor SIF i de les dades autoritzades congelades. La distinció temporal anticipat/posteriors i les excepcions no es decideixen al worker genèric.
4. Rectificatives, anul·lacions i recuperació de registre fiscal **no** són un retry del callback bancari; tampoc una devolució econòmica implica automàticament una rectificativa. Les decisions i rutes pertanyen a les UC corresponents.
5. Un `PROCESSED` exigeix `uuid_factura` i `uuid_payment`; aquests identificadors són una **postcondició tècnica**, no prova per si sols de hash correcte, AEAT acceptada, PDF generat, fiscalització vàlida, no duplicat entre orígens o pagament liquidat externament.
6. La cua AEAT, errors de remissió, reintents de transport, conservació de registres, declaració responsable, versionat i documents PDF/QR són **compartides**. Enllaç documental: [compliment AEAT](../../06-compliment-aeat/README.md), [diccionari SIF](../../05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md), [fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [entorns](../../../sif/config/ENVIRONMENTS.md). No duplicar definicions globals.

**Risc de compliment:** si es perd la relació exacta `DS_ORDER → notificació → intent → UUID_JOB → UUID_PAYMENT → UUID_FACTURA → registre fiscal`, la reconstructibilitat funcional de l'operació es deteriora. La custòdia durable signada i els retries idempotents sostenen aquesta traça, però la verificació normativa del registre fiscal és de l'SIF global.

## 3. Contractes API/CLI i observabilitat

| Frontera | Entrada | Sortida / error | Garantia o límit |
|---|---|---|---|
| `POST /api/redsys/callback.php` | tres camps Redsys signats, payload intern signat amb DS_ORDER/import/merchant/terminal | JSON `ok,duplicate,ds_order,status,queue_status,uuid_job?`; 405 no POST; errors 4xx intencionats o 500 genèric; `status=REVIEW` si quarantena | No emetre factura; arxiu signat commit separat i audit gateway; no interpretar `ok=true` d'ingrés com a cobrament |
| `RedsysCallbackService::receiveAuthorizedCallbackInTransaction` | PDO amb transacció activa + dades verificades | VALIDATED + job, ERROR sense job, REVIEW/no job, DUPLICATE existent | FOR UPDATE, DS_ORDER/intenció exactes; no cridar amb dades no autenticades |
| `php sif/scripts/process-redsys-callback-queue.php` | `--worker-id=<id>`, `--limit=1..100`, `--ds-order=<alfanum>` opcional | cada resultat classificat PROCESSED/RETRY/INCIDENT; errors i ús invàlid rebutjats | CLI només, parser fail-closed, gates de producció; opció dirigida sense consumir altres DS_ORDER |
| `RedsysCallbackQueueRepository::markProcessed` | id, resultat, data, workerId, attempts | UPDATE d'una fila o excepció stale | Dos UUID + ok + classificació, WHERE status/owner/generació |
| Projector WEB/UC047 | resultat SIF compromès i origen autoritzat | sincronització/outbox; pot requerir retry | mai substituir el pagament SIF per projecció legacy; gate `SIF_UC047_WEB_WRITE_ENABLED` |

**Operació:** `sif/scripts/inspect-redsys-callback-queue.php` i `sif/scripts/preflight-redsys-callback-queue.php` són eines d'inspecció/preflight versionades. No declarar health real per la seva presència. El worker no s'ha de llançar sobre cap BD real sense entorn/credencials i autorització explícites; `SIF_REDSYS_WORKER_ALLOW_PRODUCTION` és un gate, **no** permís de desplegament.

## 4. Matriu de proves funcionals i evidències

| Test | Escenari i oracle | Prova versionada relacionada | Evidència disponible | Execució pendent per tancament |
|---|---|---|---|---|
| T01 | POST no vàlid, array, oversized, MAC/merchant/moneda/transaction incorrectes → cap liquidació | RedsysCallbackTest; RedsysSignatureValidatorTest; proves HTTP de receptor UC051 | Codi/proves existents; cap nova execució | HTTP real TEST, valors límit |
| T02 | V2 vàlid → journal durable i job únic, cap factura dins HTTP | RedsysCallbackTest; RedsysSignedCallbackEvidenceTest | Existent al repo | MySQL TEST i interrupció postcommit |
| T03 | Clau retirada V1 → quarantena permanent, sense autojob fiscal | RedsysIngressRecoveryTest | Existent al repo | Reproduir en TEST amb secrets sintètics |
| T04 | Intenció expirada/no PENDING → REVIEW, incident, replay sense autoemissió | RedsysCallbackTest | Existent | MySQL, caducitat i incidència |
| T05 | DS_ORDER existent amb diferència només de caixa → no confondre pel collation | run-uc003-notification-order-exact-no-db.php | **#1112: 11/11 PASS i 2 lint**, històric PHP amb PDO simulat | Reexecució SHA actual + MySQL col·lació real |
| T06 | 1062 de duplicat exacte retorna mateixa notificació/job; contradicció entra a quarantine/incident | RedsysCallbackTest; runner T05 | Tests escrits; #1112 només parcial | MySQL concurrència i HTTP |
| T07 | Denegació bancària → ERROR, cap job fiscal | RedsysCallbackTest | Test existent | Sandbox Redsys |
| T08 | Claim A/B i generació caducada; B protegeix efectes, A no els modifica | RedsysCallbackWorkerTest; RedsysIngressRecoveryTest | Tests existents | MySQL8 dues sessions i GET_LOCK real |
| T09 | Worker amb resultat incomplet o status ambigu → mai PROCESSED | RedsysCallbackWorkerTest; run-uc003-queue-terminal-contract.php | Tests existents | Reexecutar sobre SHA release |
| T09b | `PROCESSED` conté factura i pagament **realment existents i correctament assignats** (inclòs multi-origen) | [issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368); comprovació SQL/cobertura UC-002 | **PENDENT**: dos UUID no buits no són integritat referencial | MySQL8 verificable amb consulta de `factura`, `payment_transaction`, assignacions i relacions origen |
| T10 | RELEASE_LOCK falla abans del terminal: queda PROCESSING; després: preserva PROCESSED | run-uc003-postterminal-release-no-db.php | **#1043: 10/10 PASS**, històric sobre dobles | Reexecució i falla de connexió/lock real |
| T11 | Fallada funcional 409/422 o esgotament → INCIDENT, journal i redacció sense canviar terminal d'altri | RedsysCallbackWorkerTest | Tests existents | Integració DB real |
| T12 | Error transitori → RETRY 1/5/15/60; reaper 15 minuts i lock viu protegits | RedsysCallbackWorkerTest; RedsysIngressRecoveryTest | Tests existents | MySQL TEST/reaper físic |
| T13 | Abans/després de commit SIF i timeout de projecció: replay DS_ORDER, sense doble F1/CHARGE | RedsysCourseEndToEndSimulatedTest; regressions variants | Presència de tests, no certificació de circuit global | E2E WEB+PAY, fallades injectades |
| T14 | CURS/PACK/GRUP/fraccions/USOC/multireceptor → exactitud, cobertura i assignacions | Tests RedsysCourse/Pack/Group/Usoc + UC-002/004/015/016/088 | Fonts a main i altres PR; integració parcial | Decisió de cada UC, proves comercials i fiscals |
| T15 | Cua fiscal, hash/AEAT, PDF/QR, custòdia del document, emissió i recuperació | Tests de les UC emissores i fiscals, no del callback | No evidenciat aquí | Validació SIF compartida per factura, TEST/PRE |
| T16 | Manifest, entorns, migracions, CLI i cron reals + GO/NO-GO | run-uc003-release-manifest-contract.php; preflight | **Només declaració estàtica**; no bundle ni hosting | Build complet, esquema read-only, permisos i autorització de release |

**Comandes de reproducció de prova** (no executades en aquest tall, requereixen preparar i verificar l'entorn):
- `php sif/tests/run-uc003-notification-order-exact-no-db.php`
- `php sif/tests/run-uc003-postterminal-release-no-db.php`
- `php sif/tests/run-uc003-worker-recovery-no-db.php`
- `php sif/tests/run-uc003-queue-terminal-contract.php`
- `php sif/tests/run-uc003-release-manifest-contract.php`

Els tests amb `TestDatabase::fresh` poden recrear esquemes: executar només en DB de proves aïllada i amb autorització. **No** fer-los servir sobre `sif_dev` ni entorns productius.

## 5. Evidència i qualitat dels resultats

- **Revisat estàticament ara:** SHA de main, rutes i signatures principals del callback, worker, repositoris, dispatcher, CLI, SQL i manifest; fitxers de test presents.
- **Provat històricament en PR:** #1112, 11/11 + 2 lint i #1043, 10/10 amb PDO/dobles segons descripció de PR; aquests resultats no impliquen que s'hagi reexecutat la suite amb el SHA 29/10.
- **No executat en aquesta auditoria:** PHP lint, PHPUnit, MySQL8, proves de càrrega/concurrència de processos, servidor web, HMAC real amb sandbox, XML/AEAT, PDF/QR, cron, DEV/TEST/PRE, cap acció sobre BD o diners.
- **CI:** sense lectura de passes verdes sobre aquest SHA; errors de runner sense passos no equivalen per si sols a FAIL funcional.
- **Release:** manifest actual `sif/config/pay-domain-deployment.json` llistat amb 1337 paths `sifFiles`; runner versionat d'UC-003 declara 30 core + 2 projecció. Només confirma cobertura de **rutes declarades** si s'executa; no construeix el paquet i no demostra paritat del runtime. Recompte del 18/10 (23+2) és històric.

## 6. Gates i punts pendents / criteris d'acceptació

**DOCUMENTAT:** aquest dossier i la [fitxa](24-auditoria-documental-i-tracabilitat-2026-10-29.md) expliquen el comportament revisat i les seves fronteres.  
**IMPLEMENTAT (nucli):** codi principal a `main@6a92f061...` per consulta de Git.  
**PROVAT:** evidència parcial històrica; no una campanya integral del SHA actual.  
**VERIFICAT:** lectura Git del codi, documents i noms de tests. **No** entorn/efectes.  
**DESPLEGAT:** no verificable.

**Risc referencial obert #368:** la taula `redsys_callback_queue` disposa de FK a notificació i intenció, **no** té FK declarades per `UUID_FACTURA`/`UUID_PAYMENT`; un resultat terminal correcte sintàcticament no pot substituir una prova econòmica d'existència, vinculació i imputació. Aquesta prova és exigible també en relacions N:M i cobraments fraccionats. L'issue #368 resta oberta; l'actualització documental no resol el control en runtime.

**NO-GO** per elevar UC-003 o la seva documentació a «compliment SIF acreditat» mentre faltin: (a) execució/auditoria dels tests pertinents sobre checkout exacte del SHA, (b) MySQL8 i callback/worker concurrents, (c) comparació read-only del DDL físic i migracions aplicades, (d) composició física de release i gates per entorn, (e) proves de liquidació comercial i fiscal de les UC consumidores, (f) expedient global de declaració responsable i versions del SIF, (g) evidència TEST/PRE autoritzada i sign-off operatiu/fiscal. Aquestes portes són de **validació**, no una atribució automàtica de defecte a cada component.

**Documents complementaris nous:** [contracte runtime 27](27-contracte-runtime-estats-i-recuperacio-2026-10-29.md), [pla de proves 28](28-pla-acceptacio-i-evidencia-reproduible-2026-10-29.md) i [contrast resumit de 32 oracles històrics 29](29-reconciliacio-documental-pr211-pr156-2026-10-29.md), desplegat mètode per mètode a la [matriu 30](30-matriu-32-oracles-historics-vs-main-2026-10-29.md). Estan en branca, no a main.

**Issue propietària de QA d'entorn:** [#1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135). Conservació d'evidència: referenciar comanda, data, PHP, MySQL, SHA, DB aïllada, fixtures, resultat PASS/FAIL/SKIP, artefactes i owner; no pujar secrets o dades reals.
