# UC-076 — auditoria i consolidació independent, 26/10/2026

> **SUPERADA PARCIALMENT PER la [implementació backend posterior](03-implementacio-reconstruccio-snapshot-2026-10-26.md):**
> font autoritativa, ingrés natiu, control de correcció, execució auditada i
> recuperació ara implementats a #1316. Aquest document conserva el tall inicial,
> els FAIL i els SHA de l'auditoria; no representa per si sol l'estat posterior.

## Tall i abast

Repositori `orgmeriemprismacat-del/verifactu`. Base revisada:
**`main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`**. Branca de lliurament
`audit/uc076-consolidacio-20261026`; codi corregit:
**`d1125b2344fd5e2eb8f278b3dbdb1730d0284059`**.

Abast: UC-076, dependència classificadora UC-074/acció UC-031, motor compartit
UC-075, cua UC-077/054, consulta UC-007/009, documents UC-078 i revisió/incidències
UC-008/081 només en les fronteres necessàries. Cap nova implementació de baixa,
canvi de curs, emissió ordinària, rectificativa o moviment de diners.

S'han consultat `AGENTS.md`, els README arrel/documentació/SIF, protocol i registre
de decisions, la política de correccions de 10/10, inventaris de consolidació,
fitxa/UML històrics UC-076, codi, migracions com a text i PR relacionades.
Inventari per fitxer i blobs:
[provenance.json](../../05-proves-i-evidencies/UC-076/2026-10-26/provenance.json).

| Font | SHA revisat | Situació al tall |
| --- | --- | --- |
| main | `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` | Integrat; no equival a producció |
| [#1316](https://github.com/orgmeriemprismacat-del/verifactu/pull/1316) | `404dfe239e5ec9ad9e8279b8d7bf524839007cde` | OPEN/DRAFT; aprovació de registres, protecció legacy i font absent |
| [#1296](https://github.com/orgmeriemprismacat-del/verifactu/pull/1296) | `77adaea33b8486e056159073189d4f3dee6d2c5c` | OPEN/DRAFT; política d'aprovació rectificativa |
| [#1313](https://github.com/orgmeriemprismacat-del/verifactu/pull/1313) | `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` | OPEN/DRAFT; altra sortida UC-074, sense font funcional |
| [#995](https://github.com/orgmeriemprismacat-del/verifactu/pull/995) | `d9c956e28458d3d1eb1dbc32e26bf8f136df7161` | OPEN/DRAFT; UC-009, antecedent de #1297 |
| [#1297](https://github.com/orgmeriemprismacat-del/verifactu/pull/1297) | `df7e75fd7999b27dd4f0858853d5a93aa7a155d7` | OPEN/DRAFT; integració panell, intents, cua i reconciliació |
| [#922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922) | `c0b0b9353e3ea1a88b2dc05b97514030f313ab56` | OPEN/DRAFT; visibilitat d'incidències UC-077 |
| [#924](https://github.com/orgmeriemprismacat-del/verifactu/pull/924) | `c034f93a19641e6efd4a215a75f6943739363d84` | OPEN/DRAFT; diagnòstic UC-054, inclòs en integradora |
| [#180](https://github.com/orgmeriemprismacat-del/verifactu/pull/180) | `7701368e9783d13f0a6cc144d7f0ea9674c0bf03` | CLOSED, NO MERGED; procedència, no candidata per copiar |

També s'ha llegit la decisió comuna UC-074 de 26/10 a la branca local
`feat/intranet-invoice-treatment-review-20261024@7b29731d544cb33d945731b5d9a22ca4e6efe74a`.
**No consta a la base main d'aquest lot**: es registra com a dependència coneguda,
no com a integració. Exigeix cas autoritatiu → proposta → confirmació → executor
canònic → evidència recuperable, amb verificació d'entorn quan es pengi el codi.
No s'ha inventat el contracte general d'UC-074 en aquesta UC.

## Regla vigent i fitxa funcional revalidada

Preval la [política canònica de 10/10](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md),
que reconcilia l'històric del registre de decisions. La nota antiga de 23/09 que
associa `SIN_REGISTRO_PREVIO` a rebuig previ és **SUPERADA PER la taula del §4 de
la política de 10/10**: X exigeix PENDING/PENDING/0 intents. No es modifica una
regla fiscal en aquest lot. La selecció de causes de negoci i els rols reals
continuen **PENDENT VALIDACIÓ FISCAL / CONFIGURACIÓ AUTORITZADA** al front UC-074.

Objectiu: afegir un registre corrector immutable a la mateixa factura. No editar
la factura emesa, emetre una R, efectuar un CHARGE/REFUND ni modificar matrícula.
Un operador amb permís específic ha de consumir una classificació autoritzada;
el worker comunica posteriorment el snapshot congelat a AEAT.

| Modalitat interna | Subsanacion / RechazoPrevio | Precondició tècnica integrada |
| --- | --- | --- |
| SUBSANACION | S / N | Últim registre ACCEPTED o ACCEPTED_WITH_ERRORS |
| RECHAZO_PREVIO | S / S | Últim registre REJECTED |
| SIN_REGISTRO_PREVIO | S / X | Registre PENDING, cua PENDING, ATTEMPTS enter 0 |
| SUBSANACION_RECHAZADA | S / S | Estat anterior REJECTED; enum tècnic, no classificador de causes |

En totes: factura existent amb registre local anterior, no HISTORICAL/NO_VERIFACTU
ni CANCELLED. REVIEW/PROCESSING impedeixen una nova correcció oficial.
`RecordFactory::correct()` conserva emissor, número i data de factura. XML/XSD,
indicadors, temps i huella es regeneren en un snapshot nou, conservant l'anterior.

El builder exigeix motiu i modalitat, i `corrected_fields` si hi ha original AEAT.
**Correcció del lot:** motiu, modalitat i camps de traça/explicació textuals
rebutgen arrays, objectes, booleans i números amb 422; `null` opcional i àlies
textuals es conserven. No s'aprova cap font de `corrected_fields` amb aquesta
validació de tipus.

## Recorregut executable integrat

1. `sif/scripts/preview-fiscal-record.php` i `process-fiscal-record.php` comparteixen
   `Cli/FiscalRecordArguments`. Accepten UUID o número visible, motiu, modalitat,
   referència estable i, per CLI, JSON local limitat a 1 MiB. No accepten URLs.
   Tots dos rebutgen producció. A main, el procés encara permet escriure en altres
   entorns sense aprovació UC-074: el tall d'aquesta via pertany a #1316.
2. El preview llegeix factura, últim registre, cua i cadena; comprova idempotència
   i transició. Prepara XML/XSD consultiu sense INSERT/UPDATE. Ordre, temps i
   huella són provisionals. **No és una confirmació ni un token de pantalla.**
3. `FiscalRecordService::createSubsanationByUuid/ByNumVisible` usa
   `TransactionRunner`, bloqueja factura/últim registre/cua, genera payload i
   `request_hash`, consulta `AEAT|SUBSANACIO|...` i retorna el resultat ja existent
   només si coincideix el hash de petició. El fingerprint inclou la factura.
4. Per una petició nova, valida transició i invoca `FiscalRecordRepository::create`.
   Bloqueja `fiscal_chain_state`, calcula següent ordre i `HASH_FACT_ANT`, recupera
   el snapshot AEAT de la cadena global i genera `RegistroAlta` amb
   `RegistrationSnapshot`/`RecordFactory`/`RecordHash`/`XmlCodec`/XSD.
5. Dins de la mateixa transacció insereix `factura_registres` i `fiscal_queue`, i
   actualitza `fiscal_chain_state`. Amb SUBSANACIO **no** escriu
   `factura.ESTAT_FACTURA`, línies, receptor, imports, pagaments o documents.
   El resultat aporta UUID, número, ordre, hash i clau de cua.
6. Un duplicat SQLSTATE 23000 provoca una nova lectura transaccional amb la mateixa
   clau/hash; no executa un segon INSERT fiscal. Referència reutilitzada amb dades
   diferents → 409. Un error de COMMIT no és un resultat positiu ni prova de rollback.
7. El worker `run-aeat-worker.php` → `SerialWorker` → `FiscalQueueProcessor`
   reclama en ordre amb CLAIM_TOKEN; verifica payload immutable i prerequisits,
   registra `aeat_submission_attempt`, assigna evidència abans del transport i
   envia el snapshot congelat mitjançant `FlowControlledTransport`/`SoapTransport`.
   `ResponseParser` correlaciona també tipus i indicadors, no només identitat.
8. `FiscalQueueRepository::complete` marca cua SENT i projecta XML/resposta/estat
   al registre i `factura.ESTAT_AEAT`; conserva payload i hashes fiscals.
   **SENT no significa ACCEPTED:** també pot correspondre a REJECTED.

## Entrada/consulta de pantalla, documents i comunicacions

| Pàgina o frontera | Ruta real | Estat revisat |
| --- | --- | --- |
| Consulta de factures Intranet | `intranet/js/alumnes-factura.js` → `ajax/alumnes/sifFactures.php` → client HMAC → `POST /api/factures/query.php` | Lectura condicionada pels gates UC-001/007, sessió, origen i permisos. No executa UC-076 |
| Detall fiscal | `InvoiceQueryGateway`/`InvoiceQueryService`/`InvoiceReadRepository` | Exposa últim `fiscal_record`, documents i jobs; no acredita historial de totes les correccions ni recuperació d'una aprovació UC-076 |
| Panell AEAT | `intranet/sif-registres-aeat.php`, `ajax/sif/sifAeat.php` | main manté 503 de cutover. #1297 n'és el front integrador |
| Escriptura fiscal de registres aprovada | `POST /api/factures/fiscal-record-correction.php` | **Absent a main**, desenvolupada a #1316; SUBSANACIO retorna 503 abans d'executar per falta de font |
| Antiga anul·lació | `ajax/alumnes/anularFactura_Factures.php` | 410; no és una entrada alternativa per subsanar |

El repositori de correccions no crea `document_job` ni `notification_outbox`.
UC-076 produeix XML per AEAT; el PDF/QR existent correspon a la factura i té el
seu circuit UC-078. No s'ha implementat ni autoritzat un nou PDF o correu de
subsanació. Avisos operatius: incidències AEAT de revisió/dead-letter, amb
visibilitat/gestió UC-009/008/081 dependents dels seus fronts. No s'ha enviat SMTP.

## Errors i recuperació

| Punt | Comportament revisat / acció requerida |
| --- | --- |
| Selector desconegut, dades obligatòries o tipus textual invàlid | Rebuig abans de crear registre; errors de domini 422 |
| Històrica/cancel·lada, estat AEAT incompatible, REVIEW/PROCESSING | Rebuig 422/409; no inventar una nova alta, R o anul·lació |
| Referència repetida | Relectura de la mateixa clau i fingerprint; canvi → 409 |
| XML/XSD, identitat o cadena global invàlids | Excepció abans de completar el graf; rollback si la transacció continua activa |
| BEGIN=false | **Corregit:** 503 sense invocar callback/escriptor |
| COMMIT=false | **Corregit:** 503, resultat no confirmat; reconciliar clau/registre/cua abans de qualsevol represa |
| COMMIT llança excepció abans/després de durabilitat | Es propaga l'error; cap reintent automàtic del callback; durabilitat real desconeguda |
| Rollback també falla | **Corregit:** no substitueix l'error de callback/COMMIT. No certifica que s'hagi desfet res |
| Timeout, resposta incerta, evidència incompleta o lock caducat | REVIEW/HOLD i reconciliació, mai tractar-ho com zero intents |
| Error inequívocament reintentable | RETRY/backoff del mateix job; pressupost esgotat → DEAD_LETTER/revisió |
| Resposta terminal o ACK d'enviament perdut | Usar intents/evidències; no crear un altre SUBSANACIO per resoldre transport |

Les proves locals injecten errors PDO; **no reprodueixen una xarxa MySQL real**.
La recuperació de consumidor/consulta per decisió UC-076 encara és codi pendent.

## Consolidació i procedència

No hi ha un motor SIF alternatiu sota `codi-drive/` o `original/` per promocionar.
Els components PHP, XSD i dependències necessàries ja són canònics a `sif/`.
La comparació inclou SHA per fitxer i casos de canal al manifest, amb dependències
i acció. L'inspector existent `inspect-sif-code-release.php` confirma presència
i sintaxi dels fitxers declarats; no demostra completitud funcional.

| Classificació | Acció d'aquest lot |
| --- | --- |
| Ja consolidat | Conservar motor, parser, transicions, fàbrica/XML, cua, intents, recursos i consultes existents |
| Adaptat | `FiscalRecordPayloadBuilder.php` i `TransactionRunner.php`, amb regressions reproduïdes i correcció acotada |
| Pendent de promoció | Fitxers UC-074 de #1316 i deltes UC-009/077 dels fronts propietaris; no copiats |
| Substituït | Escriptura `anularFactura_Factures.php` d'original/codi-drive per 410 canònic; conservar retirada |
| Pendent de determinar | Font real de dades corregides, contracte comú/consumidor, variants/rols i política de comunicació si cal |

`codi-drive/intranet-actual` conté una anul·lació protegida per POST però encara
invoca `anularFactura`; `original/intranet` ho feia per GET. Cap és un substitut
d'UC-076. La diferència respecte d'aquests orígens és intencionada; no es restaura.
No s'han modificat `original/`, `codi-drive/`, configuració de flags o migracions.

## Troballes traspassades sense implementació competidora

| ID / prioritat | Fitxer / prova | Dependència i desbloqueig |
| --- | --- | --- |
| U076-01 / P1 | `FiscalRecordService.php` i CLI main permeten mutadors directes sense decisió. #1316 els denega per defecte; 7 runners de la branca PASS | Conciliar #1316 amb main i el circuit comú UC-074. No es copia aquí el servei ni la seva protecció |
| U076-02 / P1 | #1316: `FiscalRecordUc074SubsanationSourceUnavailable` i `FiscalRecordUc074ApiRequest` mantenen 503. Prova pura de font PASS | Falta **implementació** de font autoritativa i connexió a aprovació/execució, no només configuració ni prova de hosting |
| U076-03 / P1 | #1316: helpers de `AeatWorkflowTest::service` i `FiscalLifecycleCoverageTest::fiscalRecordService` construeixen servei sense capacitat TEST; sonda reprodueix 403 abans de BD | Adaptar regressions al front #1316 juntament amb el seu canvi de constructor. No relaxar default-deny ni canviar helpers en aquesta PR |
| U076-04 / P1 | `InvoiceQueryService::correctionDecisionProjection` exigeix `correction_fingerprint` rectificatiu; esdeveniment `REGISTER_SUBSANATION` de #1316 queda ocult (sonda retorna null) | Contracte/projector tipificat i resultat d'execució del front comú UC-074/consumidor Intranet; no fabricar un snapshot rectificatiu |
| U076-05 / P2 | `FiscalRecordRepository::create` no escriu `factura_registre_control`; el model té camps de correcció i l'ALTA sí els omple via `InvoiceRepository` | Revalidar/integrar el control de correccions amb el propietari del repositori #1316. **Constatació estàtica**, no fallada MySQL executada ni autorització d'un schema nou |
| U076-06 / P1 | Rols reals, causes per modalitat, política d'aprovació i vincle amb cas autoritatiu sense verificació completa | UC-074 / responsable fiscal. PENDENT VALIDACIÓ FISCAL; no triar motius ni variants des de navegador |

La [sonda reproduïble](../../05-proves-i-evidencies/UC-076/2026-10-26/probe-owner1316.php)
detecta tres buits; el seu exit 0 significa **buit reproduït**, no funcionalitat PASS.
Cap comentari extern ni missatge a altres equips s'ha enviat.

## Proves i lliurament

Evidències i ordres exactes al [registre de proves](../../05-proves-i-evidencies/UC-076/2026-10-26/README.md).

| Verificació | Resultat |
| --- | --- |
| Bateria UC-076 final | **32 PASS / 0 FAIL**: 30 mètodes runtime sense BD + 2 contractes estàtics |
| Regressions inicials conservades | Tipus: 23 PASS / 2 FAIL → 25/0. Transacció: 28 PASS / 4 FAIL → 32/0; no sumar aquests talls |
| Compatibilitat de composició amb #1316 | **32/0**, snapshot de prova separat amb només 6 fitxers del commit de codi d'aquest lot superposats; no integrat |
| Runners purs #1316 exacta | **7/7 runners PASS**, 74 casos declarats pels runners; proven guards/contractes, no execució fiscal autoritzada |
| Consumidors compartits de TransactionRunner | **5/5 runners PASS**, 5 + 29 + 23 + 7 + 254 comprovacions; PDO/dades sintètiques, no MySQL |
| Lint del delta PHP | **6/6 PASS** |
| Inspector canònic existent | **PASS estàtic**, 913 PHP declarats, sense absències/errors de sintaxi |
| MySQL, concurrència real, HMAC/HTTP, navegador, AEAT TEST, SMTP/hosting | **NO EXECUTAT** |
| CI publicada a #1325, HEAD documental `d914b8f09` | **12 workflows FAIL**; 3 jobs examinats sense passos, log UC055 404. Causa desconeguda, sense assert funcional acreditada |

No s'ha executat la suite general: `TestDatabase::fresh()` fa migracions/TRUNCATE.
L'usuari prohibeix migracions en aquest lot. Es respecta igualment la verificació
d'entorn ajornada; #1239 afecta el recorregut conjunt de cobrament i no s'ha
reobert. Cap resultat verd d'aquesta UC certifica aquelles suites.

**DOCUMENTAT:** dossier, UML, matriu de procedència i errors. **IMPLEMENTAT EN
BRANCA:** dues correccions + runner/proves. **PROVAT LOCALMENT:** abast anterior.
**INTEGRAT A MAIN:** només el motor de la base, no les correccions ni #1316.
**VERIFICAT EN ENTORN / DESPLEGAT:** no. **UC-076 completa:** no.

Posteriorment: font autoritativa i contracte UC-074, reconciliació dels fronts,
rols/política reals, dades sintètiques autoritzades, esquema/grants/immutabilitat
i dos processos MySQL8, perduda d'ACK, HTTP/CSRF/HMAC, XML/CSV/evidència AEAT TEST,
consulta del resultat, i verificació al hosting després de penjar codi. Cadascuna
requereix el seu abast/autorització; aquest canvi no activa cap flag ni fa merge,
FTP, DDL, migració, enviament fiscal o desplegament.
