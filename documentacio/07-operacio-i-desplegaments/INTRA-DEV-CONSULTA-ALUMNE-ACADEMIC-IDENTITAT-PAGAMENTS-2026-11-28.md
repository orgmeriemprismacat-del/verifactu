# Consulta alumne · Continuació #1956 (28/11/2026)

**DOCUMENTAT / DIAGNÒSTICS VERSIONATS / NO IMPLEMENTAT EL NOU EDITOR NI EL FILTRE SIF / NO PROVAT EN MY SQL / NO-GO.** Base revisada: `43b582d1ce75874bb3158c65754416950e4b47de`. Cap canvi de main, permisos, dades, flags, AEAT o desplegament.

Governança consultada: AGENTS.md, registre de decisions (entrades aplicables), PROTOCOL-DECISIONS-2026-10-11, DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01, DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01 i DEC-PAY-ACCESS-OTP-2026-11-14-01. No s'aprova implícitament una regla nova ni es retira cap funcionalitat de manera definitiva.

## #2024 — inventari de paritat i impacte

Fonts contrastades: original/intranet/js/alumnes-mostrar-alumne.js (línies 1095–1170 i validInsc), original/intranet/ajax/alumnes/guardarDadesPersonals_ConsultaInformacio.php, IntranetStudentPersonalEditor, IntranetEnrollmentAcademicReader i IntranetAcademicCertificateService de la branca. El JS original valida INSC CURS, PERENNE i INSC_MAILING amb el mateix conjunt 0/1/C/D/X (majúscules); això **no acredita** que totes les transicions siguin correctes per als tres camps. El GET original remetia els 22 valors al writer; la branca manté POST amb scope, ID, DNI, valors anteriors i canvis explícits. El monòlit Intranet.php no ha retornat contingut amb el connector; falta traçar els consumidors legacy i actuals (Moodle, mailing, certificació i baixa).

| Camp | Tipus al bootstrap WEB | Impacte observat o a verificar | Proposta pendent de validació |
|---|---|---|---|
| DATA_INSC | datetime NOT NULL | determina la fitxa general més recent, amb desempat ID; pot reordenar el perfil | acció acotada a matrícula amb relectura i auditoria |
| INSC CURS | varchar(1), default 0 | elegibilitat INSCRIT 0/1 i final 1; baixa/reactivació pot alterar operativa | conservar transicions aprovades, no baixa indirecta (#2007/#2008) |
| PERENNE | varchar(1), default X | camp de cerca, Aula oberta; efectes de Moodle no verificats | recuperar editor després de confirmar semàntica i dependències |
| INSC_MAILING | varchar(1), default 0 | bandera de mailing; no demostrat si estat de sincronització o preferència | no equiparar a consentiment ni activar enviaments automàticament |
| CERTIFICAT | varchar(50), nullable | elegibilitat PDF final: resultat no buit i diferent de no aprovat | corregir resultat amb rol/traça, sense inventar estat acadèmic |
| OBS CERT | varchar(150), nullable | journal D/P/A/I després de PDF; append condicional i límit de 150 | correcció específica, preservació del journal, mai truncament |
| GENERAT | int, default 0 | llegit pel servei; cal inventariar writers/consumidors | separar correcció de regeneració real |
| DATA_BAIXA | datetime nullable | filtre i historial | separar correcció de data de baixa real |
| MOTIU_BAIXA | longtext nullable | historial de baixa | corregir motiu sense canviar estat/economia, amb traça |
| QUI_BAIXA | text nullable | atribució històrica | preservar actor i motiu de correcció |

Bootstrap WEB legacy latin1 i MyISAM; el greenfield declara utf8mb4. Verificar esquema físic real, no assumir transaccionalitat. Per auditar canvis durables de manera atòmica cal un disseny compatible amb l'engine real; no prometre rollback MyISAM amb BEGIN/FOR UPDATE. Conservar editor actual i camps pendents en lectura fins a completar verificació. Proves: valors vàlids/invàlids, NULL, dates, conflicte concurrent, permisos, efectes Moodle/mail, elegibilitat i journal PDF, baixa/reativació, no tocar SIF ni factures.

## #2023 — DNI i correu acadèmic

DNI és criteri de cerca i agrupació; ID és la matrícula. DATA_INSC+ID determina quina matrícula s'edita a fitxa general. Original edita una matrícula; no propagar canvi a tot l'històric. El bootstrap declara DNI varchar(10), CORREU varchar(80). Verificar formats de document admesos i col·lació; no restringir a DNI espanyol. Distingir correcció tipogràfica, nou document i fusió (aquesta última no és una edició ordinària). Investigar USUARI, Moodle, descomptes, observacions, certificats, IDPAG, PACK/GRUP, relacions i saldos. No modificar snapshots fiscals ni inferir rectificació sense el circuit.

DEC-PAY-ACCESS-OTP estableix CORREU acadèmic com a fallback del contacte PAY quan no hi ha contacte alternatiu actiu; canvi de correu pot afectar OTP i accés a dades fiscals. Revalidar/challenge i sessions existents quan pertoqui; conservar contacte alternatiu autoritzat i pagador/receptor fiscal independents. No acceptar un canvi genèric de correu abans de comprovar l'efecte i el circuit de revocació. Provar DNI existent d'altra persona, correu compartit, dues matrícules, pagador tercer, accessos pendents, factures originals immutables. Cap canvi de credencials o e-mail d'OTP en aquest lot.

## #2005 — filtre Com ha pagat

La branca actual, consulta.php action=search, cerca exclusivament `inscripcions.FACTURA_RELACIONADA = factures.factura_relacionada` i igualtat exacta `factures.forma_pagament`. Té intersecció per DNI amb resta de filtres i límit final 2000; no comptar una factura com a evidència d'un cobrament nou. El bootstrap SIF confirma `payment_transaction` (METODE, TIPUS_MOVIMENT, ESTAT, IDPAG), `payment_allocation` (UUID_PAYMENT, UUID_FACTURA), `fact_rels` (SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, ID_FACTURA_LINIA, IDPAG), `enrollment_fund_movement` (UUID_PAYMENT, ID_INSC_ORIGEN, ID_INSC_DESTI, MOVEMENT_TYPE).

No és suficient unir una factura amb totes les matrícules relacionades: en PACK/GRUP o fraccions, l'assignació pot ser parcial. Tampoc atribuir per DNI de pagador, ni IDPAG compartit. Localitzar el contracte de lectura existent a main i validar la procedència explícita de matrícula/assignació. Si cal ampliar-lo, contracte intern autenticat per lots, sense obrir SIF a consultes directes INTRA ni fer N+1. Distingir CHARGE confirmat d'altres moviments, verificar enums i equivalències legacy, decidir tractament de compensacions i de devolucions sense falsos positius. Mantenir ruta legacy només quan correspon a històric no migrat, deduplicar i no transformar error SIF en resultat buit. Intersecció final amb la resta i mateix límit 2.000; no aplicar LIMIT previ si pot perdre coincidències. Proves: històric, pagament confirmat, devolució, múltiples mètodes, PACK/GRUP, pagador tercer, errors, 300/2.000, permisos.

## Diagnòstics executables per separat (només SELECT, no dades personals)

- [WEB: camps, identitats i relacions legacy](../../web/database/diagnostics/CONSULTA_ALUMNE_ACADEMIC_IDENTITAT_READ_ONLY_20261128.sql).
- [SIF: mètodes i cobertura de les assignacions](../../sif/database/diagnostics/CONSULTA_ALUMNE_METODE_COBRAMENT_READ_ONLY_20261128.sql).

Executar primer metadades i aturar-se si l'esquema no coincideix. Consultes d'agregats, no exportar DNI/correus/UUID/notes. No s'han executat a MySQL, no s'ha provat rendiment. Resultats necessaris per orientar les proves, no substitueixen una auditoria de codi. La cerca de codi del connector no ha retornat resultats i els dos Intranet.php han retornat contingut buit; no es declara inventari complet. Sense merge/deploy. Els tres issues continuen oberts.

## Continuació: monòlits recuperats i lector SIF d'evidència directa

**IMPLEMENTAT PARCIALMENT en branca:** `sif/src/Repository/EnrollmentDirectChargeMethodReader.php`, amb prova CLI sense BD. La lectura del blob Git original `b4b3ee742c705d823f79533bdf295a61484daf4b` i canònic `bd0345a56a962f5b690e1c7f235cbbbc5ae87dfe` supera el bloqueig de contingut buit del connector; no supera la manca de proves reals.

- Legacy `Intranet.php` 499–509, 1073–1074: PERENNE=0 és candidat a pujada AO amb INSC CURS=1; writer updPujadaAO posa 1. Línia 920: PERENNE=1 intervé en selecció de cursos. Línies 1042–1045, 33604: canvi i baixa alteren PERENNE i inscripció; baixa AO Moodle separada. Línies 538/675: GENERAT=1 s'usa per determinar curs ja realitzat; 1065: updCertInscr escriu CERTIFICAT i GENERAT junts. CERTIFICAT ALTA/GTAF i valors buits intervenen en llistats 798–907. Línies 7473–7510: writer antic converteix les dues dates a datetime, després UPDATE de 22 camps per ID sense comprovar resultat d'execució. Cal preservar semàntica; no restaurar aquest writer. INSC_MAILING encara necessita consumidors WEB/mail.
- #2005: `CourseEnrollmentFundAllocationService`, `InstallmentEnrollmentFundAllocationService`, `GroupConfirmedReceiptFundAttributionService` i `EnrollmentFundMovementRepository` confirmen la procedència explícita de fons: EXTERNAL_ALLOCATION apunta a ID_INSC_DESTI i UUID_PAYMENT. El lector retorna exclusivament parells matrícula/mètode de CHARGE CONFIRMED amb imports positius, per lots de fins a 500 IDs interns, amb paràmetres, deduplicació i validació de resultats. No retorna DNI, UUID, imports ni dades del pagador. No atribueix un cobrament a altres participants només per compartir factura o IDPAG. No inclou compensacions, transferències internes de saldo, reversions ni devolucions com a nous cobraments directes. Això és evidència històrica positiva, NO saldo actual ni cerca completa.
- No s'ha connectat a cap ruta HTTP, no s'ha ampliat ACL, no s'ha substituït el filtre legacy. L'API students/economics existent treballa amb scope i porta UI desactivable; queda pendent decidir/reutilitzar un contracte de cerca per lots, resoldre l'abast de la cerca sense altres filtres, cobertura de migracions i pagaments sense atribució directa, mapatge de mètodes reals i deduplicació WEB/SIF. No inferir absència de SIF a partir d'un resultat buit del lector; preservar error tècnic.
- Proves CLI preparades per pla SQL, validació, límit, diverses fraccions i no atribució per IDPAG. Pendent execució PHP i prova SQL real (inclòs GROUP i PACK), rendiment i integració. No hi ha nou editor acadèmic/identitat ni cap canvi de DDL, flag, AEAT, main o desplegament. PR DRAFT, NO-GO.


## #2005 — transport intern de l'evidència directa (candidat, 28/11/2026)

- Acció POST signada `direct_charge_methods` de `/api/students/economics.php`, mateixa autenticació HMAC i protecció contra replay, només DEV i projecció FULL del resolver econòmic existent. No concedeix rols nous. Lots de 1–500 IDs de matrícula; no retorna dades personals, imports ni identificadors fiscals. Error del lector és 503, mai un lot buit fictici.
- Client `SifInternalApiClient::readEnrollmentDirectChargeMethods()` amb ruta HTTPS exacta PAY-DEV, validació de resposta, pertinència dels IDs al lot i deduplicació. `DIRECT_CONFIRMED_ONLY` és un contracte de cobertura positiva, no classificació de l'històric.
- Encara **no connectat al cercador**: la via legacy no es pot barrejar sense un marcador fiable de projecció/migració i el desplegable original deriva les opcions de WEB.factures. Cal completar classificació a nivell d'evidència, equivalències de mètodes, cerca autònoma sense límit previ, compensacions si escau, i conciliació de rols READ amb FULL. No es pot inferir absència SIF a partir d'un lot buit ni declarar resolta #2005.
- Proves i GitHub Actions ajornats a la fase final. Sense merge, flags, DDL, canvi de dades o desplegament.


## #2005 — cerca transitòria connectada (candidat, 28/11/2026)

- `consulta.php` conserva la validació, intersecció de DNI i límit final 2.000. Aplica el mètode l'últim per reduir l'abast, sense exigir que els altres filtres coincideixin a la mateixa matrícula. `IntranetStudentPaymentMethodFilter` resol IDs/DNI per lots; en cerca autònoma, PAY pagina candidats per ID, sense escanejar totes les matrícules ni truncar abans de deduplicar DNI.
- `payment_method_search` reutilitza el POST HMAC i l'scope FULL de students/economics, només DEV. Lector `EnrollmentPaymentMethodSearch`: CHARGE CONFIRMED + EXTERNAL_ALLOCATION; COMPENSATION CONFIRMED + COMPENSATION_ALLOCATION és una categoria separada, no cobrament nou. No REFUND/REVERSAL, ni atribució per DNI del pagador o IDPAG compartit. No imports ni PII a la resposta PAY.
- Legacy: selecciona rebuts ordinaris positius amb data de pagament, exigeix identitat documental i relació WEB exacta amb estat original; exclou documents amb numeració SIF o claim HISTORIC_WEB_FACTURES. Si no es pot verificar l'origen, retorna 503, no resultats parcials. Aquesta política és una proposta conservadora a validar amb l'històric real: pot deixar fora documents sense data o numeració i necessita la taula historical_invoice_legacy_coverage. No canvia dades ni migracions. Un document SIF no prova cobrament.
- Equivalències proposades: TPV/REDSYS; Transferència inclou TRANSFERENCIA i els bancs originals Caixa/BBVA; filtres específics de banc segueixen sent exclusivament legacy, no inferir banc de SIF.METODE. Manual i Compensació separats. Es preserva el desplegable original i s'afegeixen les opcions noves.
- Cobertura d'atribució explícita; manca acreditar pagaments antics migrats sense moviments de fons o altres procedències no directes, i reconciliar permisos de consulta READ/FULL, preflight SQL, disponibilitat, rendiment i paritat històrica a DEV/PRE. NO-GO: cap merge, activació, flags, DDL, desplegament o proves d'entorn. No donar per completa la fase integral #2001.

- Enduriment posterior: un CHARGE/COMPENSATION confirmat amb assignació a factura d'inscripció però sense cap moviment explícit de fons fa fallar el filtre amb **409 conciliació pendent**, no s'atribueix mitjançant fact_rels ni factura_linia. Els errors SQL/transport continuen 503; el missatge 409 indica explícitament que el resultat no es pot garantir. Això detecta cobertura totalment absent, però no acredita tots els casos de repartiment parcial ni orígens sense factura. Proves de selecció/identitat preparades (`sif/tests/enrollment_payment_method_search_no_db.php`), contractes estàtics actualitzats i preflight INTRA ampliat. Encara no executats.


### Continuació de cobertura #2005 (28/11/2026)

- La migració UC-011 (`HistoricalInvoiceMigrationRepository::importHistoricalInvoice`) crea factura/línies/relacions i document, no payment_transaction. No equiparar migració fiscal a migració de cobrament. El lector conserva l'evidència WEB original en un document HISTORICAL/NO_VERIFACTU amb claim coherent amb la numeració, sense CHARGE/COMPENSATION confirmats registrats en aquella factura, una única matrícula al grup WEB i relació SIF explícita amb aquesta matrícula. Si hi ha cobraments SIF addicionals o repartiment ambigu i no hi ha coincidència SIF directa, 409 per conciliació; mai deduir mètode des del document migrat. Proposta conservadora, no decisió fiscal nova.
- Cobertura SIF: comprova total de les assignacions del pagament, suma de lots per factura (no només existència d'un lot), destí, tipus de moviment, línia de factura i relació específica, i lots orfes. Una fracció correcta no amaga una altra factura parcialment atribuïda en una cerca global. Atribució positiva només amb línia/relació i assignació. SQL de diagnòstic agregat pendent d'execució. Cal provar també cohorts sense factura, pagaments mixtos i col·lacions. Sense canvis de dades, flags, main o desplegament.


### Continuació #2005 — banc i rebuts sense assignació (29/11/2026)

- Rectificació del mapatge anterior: la migració `2026_10_05_000001_add_payment_bank_name.sql` ja incorpora `payment_transaction.BANK_NAME`, i `PaymentRepository` conserva el banc declarat del payload. Caixa i BBVA inclouen CHARGE TRANSFERENCIA/MANUAL només amb BANK_NAME explícit (igualtat normalitzada majúscules/espais), amb la mateixa validació d'assignació i lots. No s'infereix banc des de METODE, referència o IDPAG. Caixa/BBVA disponibles al desplegable fins i tot sense històric WEB. No ampliar àlies bancaris no acreditats. Transferència genèrica continua sent TRANSFERENCIA + etiquetes legacy.
- Rebuts no assignats: 409 quan hi ha lot orfe amb matrícula explícita, o cobrament confirmat sense assignació positiva amb IDPAG que existeix en l'abast WEB. IDPAG només és un senyal d'incertesa, mai una coincidència positiva. Cerca combinada verifica grups de les matrícules candidates; autònoma pagina només els grups de rebuts no assignats. No bloquejar per un rebut d'altre producte sense matrícula WEB. Rebuts sense IDPAG ni lot verificable no permeten atribució i requereixen inventari operatiu independent. ID de matrícula retornat pel SIF però absent a WEB passa a 409 (abans podia desaparèixer silenciosament).
- Es mantenen DEV-only, HMAC, READ INTRA i FULL SIF; no convertir MINIMAL en FULL ni autoritzar per configuració nova. L'ACL real de rols i la disponibilitat de BANK_NAME a DEV es validen en preflight d'entorn. Proves de selecció adaptades, no executades. Sense dades modificades, migracions, merge o desplegament.
