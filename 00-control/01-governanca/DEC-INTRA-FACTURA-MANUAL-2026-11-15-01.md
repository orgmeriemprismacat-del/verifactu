# DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 — Pantalla de creació manual

**Aprovació funcional:** responsable del projecte, conversa de novembre 2026. **Estat:** acordada, desenvolupament incremental en branca, no desplegada.

## Acords
- Pantalla Intranet a /facturacio/factures/crear-factura-manual/, quatre passos, diverses línies, consulta/alta/edició d'entitats amb contacte separat, província, país i NIF confirmats.
- Curs, pack, grup o factura independent. L'exempció E1 és inicial, no acredita exempció de qualsevol servei. IVA qualificat al SIF i correcte al PDF.
- Només el SIF emet F1 i CHARGE, numera, encadena, registra AEAT i custodia PDF. Previsualitzar no reserva res. No duplicar cobertura ni cobrament.
- Factura abans de cobrar a UC-004; pagaments posteriors a «Passar pagaments», issue #1233; fraccions segons DECISIONS-FRACCIONAMENT-2026-10-11-01.
- CURS/PACK/GRUP conserven fluxos i plantilles de correu, sense modificar-les. Còpia automàtica a resguard.gestio@formacio.prisma.cat; lliurament optatiu al responsable o a gestio@prisma.cat després de PDF llest, amb autorització de destinatari.
- Transferències revisades per operador i referència bancària real; cap checkbox és prova criptogràfica d'un banc. TPV només DS_ORDER legítim i reconciliació.

## Lliurament parcial
- Codi Intranet: pantalla, rols, lectura, previsualització i writer d'entitats auditat amb migració i flags OFF.
- Codi SIF: endpoint HMAC DEV per a INDEPENDENT + transferència revisada + import total exacte, amb InvoiceService canònic, PaymentActionGateway i consulta per comanda si es perd l'ACK. Flags OFF.
- **No habilitat encara:** first-F1 de CURS/PACK/GRUP, facturació abans de cobrar per aquest endpoint, correu resguard i enviament optatiu, fiscalitat aliena no qualificada, execució de suites i desplegament. Es mantenen les barreres UC023/UC004. Activació separada després de proves i aprovació.
- No restaura l'escriptor fiscal antic de la Intranet ni crea un worker que dupliqui els existents.

## Traçabilitat
PR #1812: https://github.com/orgmeriemprismacat-del/verifactu/pull/1812  
Runbook: ../../documentacio/04-casos-us/FACTURA-MANUAL/2026-11-15-primera-integracio-intra-dev.md  
Issue pagaments posteriors: https://github.com/orgmeriemprismacat-del/verifactu/issues/1233

**DOCUMENTAT:** sí. **IMPLEMENTAT:** parcial i en branca. **PROVAT:** només parser JS V8; suites natives pendents. **VERIFICAT/DESPLEGAT:** no.

## Aclariment i continuació 20/11/2026

**URL pública correcta:** PAY és `https://pay.prisma.cat/` a producció, `https://pay-pre.prisma.cat/` a PRE i `https://pay-dev.prisma.cat/` a DEV. La carpeta de repositori `sif/` no és un prefix HTTP. Amb `sif/public/` de DocumentRoot, l'API és `https://pay-dev.prisma.cat/api/factures/manual-workspace.php`, no `/sif/api/...`.

**Continuació autoritzada:** recuperar la PR #1812 sobre el `main` del 19/11, sense importar versions antigues d'Intranet ni reactivar UC-002/004/023. Prioritzar l'origen INDEPENDENT per evitar un emissor equivocat. El motiu/referència de la factura és obligatori i forma part del fingerprint SIF i de l'auditoria de la revisió bancària. No substituir les dades fiscals per una referència introduïda al navegador.

**Situació dels altres circuits:** `Passar pagaments` i `Factura abans de pagar` segueixen amb 503 a `main`. No es poden declarar implementats en aquesta pantalla ni eliminar els bloquejos sense integració/acceptació dels seus emissors canònics. El resguard automàtic i enviament opcional continuen pendents: l'emissió no s'activa sense aquestes peces i proves.

**Codi reconciliat:** branca `feat/manual-invoice-main-reconcile-20261120`, amb manifest PAY revisat. Les proves d'entorn, DDL, SMTP i desplegament continuen independents.


## Continuació aprovada 20/11/2026 — notificacions i recuperació de sessió

La responsable ha encarregat resoldre els bloquejos de la creació manual sobre el main vigent. S'ha implementat EN BRANCA el subflux que ja té un contracte segur: **INDEPENDENT + transferència BBVA/Caixa revisada + import íntegre**.

- Resguard obligatori: una notificació d'outbox amb destinatari fix resguard.gestio@formacio.prisma.cat s'encola dins el mateix COMMIT que F1+CHARGE i la revisió bancària. Una fallada de staging impedeix confirmar l'emissió. El worker UC058 existent envia només postcommit, després de trobar PDF READY/ARCHIVED i verificar el hash; una SMTP incerta NO es repeteix.
- Correu opcional: acció SIF HMAC SEND_OPTIONAL per a la mateixa factura, actor emissor i CONTACT fiscal congelat o gestio@prisma.cat. Requereix PDF llest, no accepta correus lliures ni registra diners/factures. Idempotència separada per comanda+destinatari. El resultat QUEUED_OR_REUSED és un estat de cua, mai prova de recepció.
- Recuperació: la comanda DISPATCHED o COMPLETED es pot recuperar des de la mateixa sessió/actor (TTL 2 h) mitjançant CURRENT_ISSUE i consultar STATUS, sense reemissió; es preserva la preferència d'enviament voluntari. Nova factura només des de pantalla reinicialitzada després d'ACK ISSUED.
- Entorns: URL PAY en arrel; SIF/ és carpeta de Git, no una subruta pública. El codi de la candidata continua limitada a DEV; PRE/PROD no s'activen automàticament.
- Configuració: SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED=0, SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED=0, INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=0. SMTP generic del worker amb política de redirecció DEV existent. Els dos compositors/avisos nous són part del manifest PAY.

**No superats per aquesta continuació:** UC-004 factura prèvia de matrícula, UC-002 Passar pagaments, UC-023 primer F1 manual CURS/PACK/GRUP, cas INDEPENDENT sense cobrar, règims IVA no qualificats, prova real de MySQL8/AEAT/PDF/SMTP i desplegament. L'emissor UC-004 exigeix origen INSCRIPCIO i continua amb 503; usar-lo per a una factura independent sense aquesta vinculació seria un bypass fiscal, no una solució. Cap modificació dels hard-503 ni dels writers legacy.

**Proves incorporades, no executades en runtime:** sif/tests/manual-workspace-boundary-pure.php, intranet/tests/manual-invoice-entity-and-journal-pure.php i intranet/tests/manual-invoice-mail-workspace.test.cjs. Inspeccions estàtiques específiques i compilació JS V8 PASS (27+13 comprovacions); no són proves PHP CLI, MySQL ni E2E. PENDENT VALIDACIÓ FISCAL i autorització del desplegament.


## Completació del correu manual en branca · 20/11/2026

**Codi:** un únic worker UC058 amb scope fix MANUAL_INVOICE_CODES, amb llançador privat sif/scripts/comvive-manual-invoice-mail.php i àlies de cron sif/scripts/cron/correus-factures-manuals.php. No s'utilitza el sender genèric com a segon consumidor competidor. El worker genera heartbeat propi MANUAL_INVOICE_SMTP_QA (manual-invoice-mail-last.json) amb estat i recomptes, sense dades personals.

**Activació:** flag SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED=0 a la plantilla i verificació SMTP QA, només SIF_ENV=development. Cap crontab Comvive programat ni cap correu enviat. S'ha inclòs el runner en el manifest PAY. L'outbox admet només el resguard i correu opcional de factura manual; continua amb exclusió de CURS/PACK/GRUP i sense mutacions fiscals.

**UC049:** contacte fiscal opcional revalidat abans d'encolar i abans de SMTP mitjançant Uc049FiscalMailRecipientResolver::revalidate. Exigeix ALTA congelada, destinatari immutable i evidència UC069_OPERATOR_SNAPSHOT_CONFIRMED. El checkbox de la pantalla no suposa automàticament aquesta evidència. **Cal integrar/provar aquest registre per a la factura independent; CONTACT queda bloquejat si manca.** La còpia interna opcional a gestio@prisma.cat conserva el destinatari fix.

**Proves preparades, no executades:** sif/tests/manual-workspace-boundary-pure.php i intranet/tests/manual-invoice-mail-workspace.test.cjs, incloent guard de SMTP sense flag i scope de cron. Requereix MySQL8/HTTP, concurrència, PDF/QR, AEAT, SMTP QA i acceptació abans d'activació. UC002, UC004, UC023 i independent pendent mantenen fronteres actuals i hard-503.


## Resolució candidata de la confirmació fiscal UC069 · 20/11/2026

**SUPERADA PARCIALMENT EN CODI, NO EN EXECUCIÓ:** el ManualWorkspaceIndependentIssueService genera l'evidència UC069 de la previsualització fiscal SIF confirmada per l'actor autoritzat. Congela el destinatari, línies i totals verificats, la petjada de la previsualització, l'origen INDEPENDENT i el hash del motiu, sense inventar ID_INSCRIPCIO. InvoiceBeforePaymentFiscalConfirmationRepository::record crea el registre billing_profile_history FACTURA/1 i l'auditoria sif_audit_event de confirmació UC069 dins la mateixa transacció F1+CHARGE, amb assertRecorded abans del COMMIT. Només s'invoca després del control expected_fingerprint i confirmació expressa. El replay no fabrica acceptacions retroactives.

L'enviament opcional CONTACT continua bloquejant-se si falta UC069 o si ALTA no coincideix, i revalida abans de SMTP. La còpia a Gestió i el resguard són fixos i separats. Una confirmació fiscal no acredita control de la bústia ni recepció de correu.

**PENDENT PROVA REAL:** billing_profile_history, sif_audit_event, permisos INSERT, ALTA vs UC069, primera F1+CHARGE, replay, rollback del resguard, PDF READY, AEAT i SMTP QA. Sense execució MySQL/HTTP, no declarar la confirmació validada. Els 503 UC002/004/023 i el cas INDEPENDENT pendent continuen no resolts en aquesta PR.


## Continuació 20/11/2026 — F1 independent pendent i saldo de consulta

**Interpretació de l'acord de "factura manual pagada o pendent":** queda codificat en branca un segon subflux independent, sense confondre'l amb la UC004 (reservada als orígens INSCRIPCIO). Només per a un servei **ja realitzat**, amb data d'operació real no futura i confirmació humana explícita. No s'emeten factures proforma ni avançaments de serveis futurs sense cobertura fiscal qualificada. **PENDENT VALIDACIÓ FISCAL** de l'aplicabilitat real a cada tipus de servei.

La previsualització Intranet continua sense efectes fiscals. L'emissor SIF valida els mateixos conceptes, receptor i imports, confirma fingerprint i actor/rol i, per al mode NONE, emet una F1 amb EMESA_ABANS_COBRAMENT=1, ESTAT_COBRAMENT=PENDING i **cap bloc payment, UUID_PAYMENT, CHARGE o payment_allocation**. El callback de COMMIT registra la mateixa evidència fiscal UC069, una auditoria pròpia append-only a manual_invoice_independent_pending_audit (comanda, UUID F1, data, motiu, import, actor i hash) i una única notificació obligatòria de resguard. La sèrie, numeració, hash, PDF/QR i AEAT segueixen en InvoiceService central; l'endpoint UC004 no es toca.

L'email de resguard i l'opcional reutilitzen el worker i els controls UC049. Per a F1 pendent comproven l'auditoria d'emissió i no exigeixen un cobrament que no existia en emetre; el text identifica l'estat **en el moment de l'emissió**, encara que més tard s'aboni la factura. Els correus continuen amb estat independent i PDF READY/hashing.

**Consulta del saldo**: STATUS re-llegeix únicament les assignacions SIF confirmades i retorna total, cobrat i pendent exactes en cèntims; no autoritza ni executa cap cobrament. La UI distingeix PENDING, PARTIAL i PAID sense reemetre la F1. Per a factures independents no hi ha A_PAGAR/PAGAMENT de matrícula; les matrícules continuen aplicant la preferència legacy d'aquells camps quan es pugui.

**Bloqueig pendent important:** el cobrament bancari posterior d'aquesta F1 s'ha de registrar com a CHARGE/assignació per la via única «Passar pagaments» (UC002/issue #1233), encara desactivada al main. No hem afegit un segon escriptor dins la pantalla de crear factura. Els fluxos CURS/PACK/GRUP, fraccions, UC002/UC004/UC023 i els hard-503 associats romanen separats.

**Flags i migracions additius, tots OFF:** SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED=0, SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED=0, SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED=0; nova migració sif/database/migrations/2026_11_20_000202_manual_independent_pending_invoice_dev.sql, NO APLICADA. Cal verificar integració MySQL8, concurrència, UC069, factura fiscal real, cobrament posterior, PDF/AEAT/SMTP i auditoria. Les proves PHP natives i E2E no s'han executat.

**Proves de font executades:** 82 assercions de contracte JS V8 amb fitxers GitHub actuals, incloses separació de paid/unpaid, mode sense CHARGE, saldo read-only i manifest. No equivalen a proves natives PHP/SQL ni acceptació operativa.


## Continuació 20/11/2026 — cobrament posterior via UC002, sense escriptor nou

L'encàrrec de continuar les factures manuals inclou preparar la liquidació posterior de la F1 independent original, sense emetre una altra factura ni duplicar un cobrament.

- «Passar pagaments» incorpora la confirmació humana d'ingrés a BBVA/Caixa. Intranet signa el camp bank_reviewed=true amb HMAC i l'identificador de l'operador. És una comprovació de secretaria, no una signatura emesa pel banc.
- El SIF central reutilitza api/payments/register.php, PaymentService::registerPaymentInTransaction i PaymentRepository. La nova classe ManualIndependentPendingPaymentScope, sota bloqueig de la F1 i l'auditoria, exigeix F1/A independent, data de servei comprovada, factura encara vàlida, absència de relacions acadèmiques i de rectificatives, transferència BBVA/CAIXA i referència estable, confirmació humana i exactament una allocation INVOICE_PAYMENT sobre la F1 original.
- Uc002ManualInvoiceScopeGuard és qui distingeix la factura real a la BD; no accepta que un flow_variant proporcionat pel navegador concedeixi autorització. A l'entorn Intranet el text «Sense matrícula (pendent de validar al SIF)» evita afirmar incorrectament que sempre és un CURS.
- Un cop validat, l'únic registre econòmic el fa PaymentService, amb els locks, l'outstanding i payment_external_receipt_claim ja existents. El terminal d'auditoria afegeix MANUAL_INDEPENDENT_PENDING_SETTLEMENT, la identificació humana, el banc i el SHA256 de la referència; no s'afirma verificació criptogràfica del banc.
- Cap projecció acadèmica WEB ni correu original de CURS: una F1 independent no és una inscripció. El cobrament parcial o complet actualitza el mateix saldo SIF; no genera cap segona F1. L'ACK dubtós requereix conciliació.

**NO-GO operatiu:** SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED=0 i també caldria el gate separat SIF_UC002_ORDINARY_CORE_ENABLED. Els hard-503 de la pàgina i el handler UC002 segueixen intactes fins que es validi i autoritzi el conjunt UC002, sense reactivar escriptures antigues. La part UC004 i CURS/PACK/GRUP manté titularitat pròpia.

**Proves pendents en entorn real:** MySQL8/HTTP, concurrència de dos operadors, dues referències i una mateixa F1, col·lisió de referència, pagament fraccionat (imports inferiors al pendent), import excedit, replay, error de projecció, F1 rectificada, origen especial, actor sense permís, HMAC i UI. Cap DDL/FTP/cobrament real executat; proves de codi de la branca no són acceptació econòmica.


## Preflight executable de només lectura a Comvive — 20/11/2026

El llançador privat DEV sif/scripts/cron/factures-manuals-preflight.php és CLI-only, sense arguments i per execució manual. Reutilitza PostPaymentCronResultRecorder amb la nova identitat MANUAL_INVOICE_PREFLIGHT, que produeix un fitxer privat manual-invoice-preflight-last.json i un àlies llegible factures-manuals-preflight. L'script està inclòs al manifest de PAY, però no està programat ni executat al hosting.

Comprova el runtime SIF DEV, la connexió SELECT a intra_dev, l'existència de classes/fitxers, la coherència del manifest, les taules InnoDB requerides, les columnes crítiques i l'estat dels flags SIF d'emissió/cobrament/SMTP. No modifica la base de dades, no crea F1 ni CHARGE i no dispara AEAT/PDF/correus. Safe_to_deploy és sempre false i un resultat READY_FOR_TEST_ONLY només indica que es poden preparar proves; falta l'acceptació MySQL8, PHP, HTTP i fiscal.

Important: la configuració de la Intranet és privada i separada; el preflight PAY no afirma haver-ne verificat els flags actius. Aquest control s'ha de contrastar a Intranet DEV. Les migracions, el 503 d'UC002, els flag i els crons de correus no s'activen per la sola execució del preflight.

Comprovacions de codi dirigides de la nova ruta UC002/preflight: 16+24 invariants estàtics PASS, sense execució de dades MySQL ni tests PHP natius; no representen GO.


## Enduriment de contractes fiscals i QA PHP pura — 20/11/2026

S'han revisat els camps contra l'esquema del SIF, no només la previsualització HTML: la taula factura_linia té CONCEPTE VARCHAR(180) i DETALL TEXT. L'emissor independent ara valida el concepte màxim de 180 i persisteix el detall a la columna separada; les UI/preview segueixen el mateix límit. El formulari de dades fiscals limita l'adreça a 150, com la classe de manteniment d'entitats; el builder SIF també impedeix gravar en factura una adreça legacy de més de 180 caràcters. Aquesta validació s'executa abans del número fiscal.

Data fiscal d'una F1 independent: si el servei ja s'ha prestat, la seva data real confirmada; si encara no s'ha prestat però existeix una transferència declarada, s'utilitza el dia del moviment bancari declarat per a la previsualització d'avançament, **que només pot emetre's després de comprovació humana del rebut**. La previsualització no acredita que el banc l'hagi confirmat. No s'accepta una data de servei prestada quan la casella de servei realitzat és falsa, ni una F1 pendent sense servei realitzat. Els règims fiscals no educatius segueixen amb flags OFF i PENDENT VALIDACIÓ FISCAL.

La política del SIF per a F1 independent pendent és ManualIndependentPendingInvoiceIssuePolicy. Comprova el rol HMAC, l'origen INDEPENDENT, servei prestat, data, cap INSCRIPCIO i cap bloc payment **abans** de preparar el flag server-owned emesa_abans_cobrament. La política genèrica InternalInvoiceIssuePayloadPolicy conserva la barrera d'UC004 per a dades del client; no s'ha eliminat ni rebaixat.

**QA pura en hosting:** s'ha afegit sif/scripts/cron/factures-manuals-qa-pura.php al manifest PAY. Es llança manualment sense arguments en SIF_ENV=development i executa cinc grups d'assercions PHP amb classes SIF reals i PDO fals. No requereix sif/tests/ en el desplegament, no obre connexió SQL ni envia SMTP, ni emet factures. Report privat: MANUAL_INVOICE_PURE_QA / manual-invoice-pure-qa-last.json. El resultat correcte només acredita aquests contractes purs; safe_to_deploy sempre false. No s'ha executat al hosting ni s'ha programat com a cron recurrent. Proves natives d'Intranet i SQL/HTTP/PDF/AEAT/SMTP encara obligatòries.

**Evidència actual:** 20 invariants addicionals d'integritat i desplegament passats en JS V8, no són resultats natius PHP. El 503 d'UC002 i UC004 i tots els flags fiscals/SMTP continuen sense modificar.


## 20/11/2026 · Continuació de control fiscal, auditoria de correus i QA realista

**Motiu i descripció AEAT:** el motiu obligatori, limitat a 80 caràcters i contrastat al SIF, es congela també com a operation_description. Així, una factura amb 30 conceptes no genera una DescripcionOperacion AEAT concatenada que excedeixi el màxim de 500 caràcters. ManualIndependentPendingInvoiceIssuePolicy comprova que el motiu fiscal sigui exactament el que va confirmar l'operador; no s'accepta una descripció substituïda a posteriori.

**Auditoria i destinataris:** el compositor del resguard verifica tant la vinculació entre la factura i l'auditoria d'emissió com la coincidència entre l'actor emisor guardat a factura.CREATED_BY i el camp ACTOR_ID de l'auditoria de la F1 pagada o pendent. L'actor HMAC no pot superar els 80 bytes abans de la previsualització fiscal, evitant truncaments a la columna CREATED_BY.

**QA pura PHP sense dades econòmiques:** s'han afegit casos no-DB per construir el payload SIF complet amb una entitat/responsable simulats, 30 línies i detall separat, i verificar la descripció fiscal i l'avançament. El cron privat factures-manuals-qa-pura.php executa set grups de comprovacions, incloent TOKEN_PARSE de 11 fitxers PHP desplegats. Les fallades produeixen només un codi QA_* de l'etapa fallida al heartbeat privat; errors PHP fatals no es registren com a èxit en aquests crons. Els tests del directori sif/tests continuen per a checkout, mentre el cron és autocontingut per a Comvive.

**Preflight de configuració:** la comprovació read-only verifica ara les columnes emprades en F1, factura_linia, notification_outbox, payment_transaction, claims, evidències UC069 i la custòdia privada del document PDF, a més de manifest/flags/entorns. Una configuració documental incorrecta retorna REVIEW_REQUIRED, mai un fals READY_FOR_TEST_ONLY. No comprova el runtime separat de la Intranet.

**Provat només en inspecció de font**: 18 invariants de la versió actual PASS en motor V8, a més de verificació local de compatibilitat del doble PDOStatement amb PHP 8.4; no són execució dels fitxers PHP complets de GitHub. Encara cal executar cron QA i preflight al hosting o en checkout, proves MySQL8, HTTP, AEAT i SMTP. **No s'ha fet desplegament, migració, cap factura ni cobrament**. Els flags i els hard-503 segueixen OFF.

