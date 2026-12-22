# Crear factura manual — INTRA DEV · primer circuit complet en branca

**URL prevista:** https://intranet-dev.prisma.cat/facturacio/factures/crear-factura-manual/  
**PR:** https://github.com/orgmeriemprismacat-del/verifactu/pull/1812  
**Decisió:** DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.  
**Estat:** implementació candidata, NO desplegada. No activar emissió fiscal sense autorització i proves.

## Què és executable en codi
- Pantalla completa de quatre passos amb menú i gateway públic fix, sessió i ACL de lectura/escriptura d'Intranet, CSRF propi i comprovació d'origen.
- Cerca d'entitats, responsable actiu separat del receptor fiscal, fiscalitat complementària (província, país i identificador) sense modificar columnes originals de les entitats.
- Alta i edició d'entitats via writer INTRA DEV dedicat, control de CIF duplicat, escriptura transaccional InnoDB, històric del contacte, revisió esperada i auditoria idempotent. Flag OFF fins a preparar les taules.
- Múltiples conceptes i imports amb càlculs exactes, E1 per defecte i tractaments IVA subjectes a verificació, previsualització sense reserva de número fiscal.
- API SIF HMAC nova amb PREVIEW, ISSUE i STATUS, per a la família INDEPENDENT amb transferència BBVA/Caixa revisada humanament. L'emissió utilitza InvoiceService i PaymentActionGateway, mai un escriptor fiscal d'Intranet, amb registre auditat i referència bancària única. Flag OFF.
- Resultat després d'emissió amb número i UUID SIF, estats AEAT/PDF i accés a consulta autoritzada UC-007. Comanda amb idempotència i comprovació de resultat d'ACK incert.
- Famílies CURS, PACK i GRUP NO utilitzen aquest emissor independent; queden derivades al seu circuit de cobertura fiscal UC-023/088. Factura abans de cobrar = UC-004; cobrament posterior a F1 existent = Passar pagaments.

## SQL preparat, NO aplicat
1. intranet/database/migrations/2026_11_15_000002_manual_invoice_menu_dev.sql — apartats / ACL
2. intranet/database/migrations/2026_11_16_000003_manual_invoice_entity_writer_dev.sql — dades fiscals complementàries / auditoria
3. sif/database/migrations/2026_11_16_000201_manual_independent_invoice_bank_audit_dev.sql — idempotència i auditoria F1 + CHARGE

Aplicar únicament després de backup, preflight i comprovació que entitats/entitats_resp utilitzen InnoDB; validar CIF duplicats, responsables actius i escriptors llegats concurrents. Exemples privats (sense secrets reals) a intranet/config/manual-invoice.runtime.example.ini i sif/config/manual-invoice.runtime.example.ini.

## Proves per executar sobre checkout complet PHP 8.4 / Node 22
- php -l intranet/app/ManualInvoiceEntityWriter.php
- php -l intranet/app/ManualInvoiceEntityReadModel.php
- php -l intranet/app/ajax/facturacio/facturaManual.php
- php -l sif/src/Service/ManualWorkspaceIndependentInvoiceBuilder.php
- php -l sif/src/Service/ManualWorkspaceIndependentIssueService.php
- php -l sif/public/api/factures/manual-workspace.php
- php intranet/tests/manual-invoice-draft-preview-no-db.php
- php intranet/tests/manual-invoice-entity-and-journal-pure.php
- php sif/tests/manual-workspace-boundary-pure.php
- node --check intranet/public/js/facturacio-crear-factura-manual.js

**No executades encara nativament**; comprovat únicament parse JavaScript amb motor V8. Pendents de validar en MySQL8, Apache, sessió/CSRF/ACL, banc, SIF, PDF/QR, AEAT, SMTP i FTP.

## Gates abans de GO
- Emissió independent continua amb SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED=0. No posar a 1 sense verificar resolució fiscal, idempotència concurrent, transaccions, evidència de banc, PDF/QR/AEAT i remissió obligatòria a resguard.
- Writer d'entitats amb INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=0 fins a comprovar migracions, credencials i historials.
- L'enviament automàtic a resguard.gestio@formacio.prisma.cat i l'opció responsable/gestio@prisma.cat requereixen un contracte de notificació autoritzat i proves: **encara no s'envia cap correu nou**.
- La pantalla no habilita la primera factura de CURS/PACK/GRUP, ni elimina els hard-503 de UC023/UC004, ni permet F1 sobre diners ja assignats. Respectar les plantilles de correu existents.
- IVA no formatiu i règims mixtos amb flags propis OFF fins a validació fiscal.

**NO-GO** a PRO/PRE, cap DDL aplicat, cap FTP, cap SMTP ni factura real emesa en aquest treball.


## Revisió contra main 20/11/2026

- Base revisada: `main@93b51506de531369aac45a6854db7190a7832718`. El port selectiu de la PR #1812 s'ha preparat a `feat/manual-invoice-main-reconcile-20261120`, sense fusionar cap arbre antic sobre fitxers recents.
- Domini PAY: `https://pay-dev.prisma.cat/` (producció `https://pay.prisma.cat/`). `sif/public/` és el DocumentRoot; l'endpoint públic signat és `/api/factures/manual-workspace.php`, sense prefix HTTP `/sif`.
- Formulari: INDEPENDENT és el valor inicial; motiu/referència obligatori, validació en Intranet i SIF i persistència append-only en `manual_invoice_independent_bank_audit.OPERATION_REASON` amb fingerprint de confirmació.
- Paquet PAY: els cinc fitxers runtime addicionals s'han declarat a `sif/config/pay-domain-deployment.json`; la prova PHP no forma part del paquet de desplegament.
- Bloquejos verificats: `intranet/app/ajax/alumnes/efectuarPagament.php`, `intranet/app/pages/alumnes-genera-factura-abans-pagar.php`, `intranet/app/ajax/alumnes/sifFacturaAbansPagar.php` i `sif/public/api/factures/before-payment.php` retornen 503 incondicional a `main`.
- L'abast cobert per la candidata continua essent **independent + transferència BBVA/Caixa verificada + total íntegre**, amb flags OFF. **NO cobreix** una F1 independent sense pagament, els CURS/PACK/GRUP, fraccions, enviar el resguard automàtic, ni l'opció UC049; no existeix GO fiscal/SMTP/FTP/PROD.
- Abans de l'activació: comprovar PHP lints, tres runners purs, MySQL8/DDL/ACL i entitats, transacció F1+CHARGE, concurrència sobre la mateixa referència, perduda de l'ACK, API HMAC real, PDF/QR, AEAT, resguard i enviament opcional. Sense proves reals no activar `SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED`.


## Fase de resolució de bloquejos — 20/11/2026

**Branca:** feat/manual-invoice-main-reconcile-20261120 · **PR:** #1954 (Draft) · **base reconciliada:** main@1de151c57293680bd202117fe0958774ad020d6f.

### Ja codificat (flags OFF)
1. INDEPENDENT + transferència humana contrastada: F1/CHARGE/assignació, auditoria amb motiu obligatori i outbox de resguard en el mateix COMMIT. SMTP només al worker, mai durant l'emissió.
2. SIF: PREVIEW, ISSUE, STATUS i SEND_OPTIONAL. L'última acció només admet CONTACT fiscal de la factura o gestio@prisma.cat, per l'actor original, amb PDF READY/ARCHIVED i idempotència. Resposta de cua, no confirmació de correu.
3. Composer del worker UC058: resguard i voluntari revaliden factura, CHARGE, payment_allocation, motiu, adreça autoritzada, PDF privat i hash abans/després de claim. Esperen WAIT_DOCUMENT sense enviar cap document no llest. Les excepcions SMTP després de la petició continuen AMBIGUOUS/REVIEW.
4. Intranet: recuperació de la mateixa comanda fiscal després de recàrrega dins de sessió i visualització d'estat de notificació real. Cap reenviament monetari en cas d'ACK incert.
5. Manifest sif/config/pay-domain-deployment.json: classes noves declarades. No afegir cap segon worker de correu ni duplicar la còpia dels correus existents CURS/PACK/GRUP.

### Proves per executar (NO executades)
- php -l sif/src/Service/ManualWorkspaceIndependentIssueService.php
- php -l sif/src/Service/ManualIndependentInvoiceNotice.php
- php -l sif/src/Service/ManualIndependentInvoiceResguardMailComposer.php
- php -l intranet/app/ManualInvoiceIssueSessionJournal.php
- php sif/tests/manual-workspace-boundary-pure.php
- php intranet/tests/manual-invoice-draft-preview-no-db.php
- php intranet/tests/manual-invoice-entity-and-journal-pure.php
- node --check intranet/public/js/facturacio-crear-factura-manual.js
- node intranet/tests/manual-invoice-mail-workspace.test.cjs

### Gates d'acceptació abans d'habilitar
- Migracions intra_dev i sif_dev amb còpia de seguretat, motor InnoDB, índex de referència bancària únic i test de dos processos simultanis.
- Credencials, ACL, HMAC, entitats/contacts i transaccions HTTP; provar timeout, ACK perdut, doble clic, email diferent, desplaçament de dades i dues sessions.
- PDF/QR vàlid emès pel worker, AEAT, custòdia privada, resguard i opcional. En DEV els destinataris externs són redirigits a la bústia QA (no afirmar que rebin correu real).
- Verificar programació del worker genèric UC058 / run-payment-notifications.php; un outbox PENDING sense worker no implica lliurament.
- No activar l'emissor si la garantia d'encolat del resguard o la configuració real del worker no s'ha acreditat.
- Fiscalitat d'altres serveis i PRE/PROD NO-GO fins a qualificació.

### Pendents en UCs propietàries
- UC004 abans de pagar: contracte actual exigeix relació INSCRIPCIO i endpoint HTTP retorna 503.
- UC002 cobrament posterior: endpoint de Passar pagaments retorna 503; no generar una segona F1.
- UC023 primer F1 amb CURS/PACK/GRUP: en branca/503 i requereix reconciliació de cobrament i titular.
- INDEPENDENT sense cobrament: no admetre com si fos UC004 amb INSCRIPCIO fictícia; requereix subflux explícit de factura pendent i posterior assignació de cobrament.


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

