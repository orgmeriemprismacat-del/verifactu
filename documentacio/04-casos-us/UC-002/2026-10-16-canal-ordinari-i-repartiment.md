# UC-002 — Canal ordinari, cerca i repartiment transaccional

**Continuació posterior:** [projecció monetària WEB postcommit](2026-10-16-projeccio-web-postcommit.md). SUPERADA PER aquell lot l'absència de projector ordinari per lots i el risc d'overwrite IDPAG-only. Els bloquejos històrics d'aquesta fotografia es preserven; notificació, origen i entorn continuen oberts. Resultats actuals: 406 PHP PASS, 11 JS PASS, 30 HTTP de barrera PASS, notificació manual KNOWN GAP.

16/10/2026. Continuació de l'encàrrec de Meriem «continuem fins a acabar d'implementar el cas d'ús». Candidata única **#903**, no nova PR competidora. Baselines revalidats: **main ac7ca979e6e9019bf425f60054038c9f60a8b6d4** i **#903 9fd5a85b048a7c3574d9229c47a575dcf6589bee**. Cap merge, hosting, FTP, migració, canvi de secrets o activació de flags.

## Implementació afegida

| Peça | Resultat del lot |
| --- | --- |
| Cerca DNI/NIF, codi regal i factura | Uc002PaymentSearch + Uc002PaymentWebLookup + AJAX canònic; contracte SIF complet, SELECT WEB parametritzat, límits, deduplicació i conflictes de snapshot |
| Pantalla | Uc002PaymentPageView, alumnes-pagaments.php, CSS i JS integrats; deixa de cridar el dispatcher mostrarMain.php, que només admet UC-001 |
| Actor i permisos | Uc002PaymentAccess consumeix el bootstrap de sessió existent, revalida ROLS_VISUALITZAR/ROLS_EDITAR de la ruta exacta; no deserialitza l'objecte Intranet ni invoca els seus writers |
| CSRF/origen | Àmbit uc002_payments del helper canònic, TTL 7200 s, POST/origen verificats; JSON objecte amb màxim 16 KiB |
| Lector/editor | La consulta pot funcionar sense edició. El detall retorna can_register_payment; UI i POST rebutgen la mutació del lector. El SIF torna a autoritzar el rol |
| Preu amb descomptes | Una línia positiva i línies negatives explícitament INSCRIPCIO del mateix SOURCE_ID: capacitat neta exacta, ancorada a la línia positiva immutable |
| Multiinscripció parcial | OrderedEnrollmentPaymentPlan deriva el repartiment **dins la transacció SIF**, per ID_INSC ascendent i pendent efectiu de cada inscripció |
| Reintent | Recupera el pla del UUID_PAYMENT original, no redistribueix segons els pendents actuals. PaymentService conserva l'última autoritat sobre identitat/import/rebut |
| Resposta UI | Bloqueig de doble submit, referència/comanda conservades en resultat ambigu, formulari antic deshabilitat després d'acusament. Un error de relectura no tapa el rebut confirmat |
| Alliberament | Quatre entrades UC-002 continuen en **503 incondicional**; dos mutadors GET retirats continuen en 410. No hi ha flag de bypass |

La vista conserva les claus del consumidor de pagaments (DNI, regal, número i resultats). La plantilla de cerca de referència s'ha contrastat amb `Intranet::__mostrarPage_Alumnes_Pagaments` de main, blob **5fbd833c4e04922101ceb49d6df71c00b67d8d7d**. El vell dispatcher i els seus càlculs/escriptures fiscals no es recuperen. jQuery 3.5.1 continua com a dependència de navegador, ara amb SRI `sha256-9/aliU8dGd2tb6OSsuzixeV4y/faTqgFtohetphbbj0=`; bytes descarregats de code.jquery.com contrastats localment, no pujada d'un vendor desconegut.

## Recorregut preparat

Pàgina pròpia → actor refrescat/ACL → token de sessió → cerca POST same-origin → lectures WEB + consultes HMAC SIF → detall de factura amb identitat exacta → projecció → decisió → POST d'edició → gateway SIF/transacció → atribució/PaymentService/ledger → resposta confirmada i vista actualitzada.

**Execució pública actual: 503 abans de la sessió a pàgina, cerca, detall i POST.** Les proves funcionals de serveis/renderers no han retirat aquesta barrera. El codi posterior està connectat per a revisió i validació, no activat al servidor.

La cerca valida HTTP enter 2xx, ok booleà true, results com a llista, count coherent i has_more booleà. Cap error SIF/WEB es converteix en zero factures; un buit, fins i tot complet, no autoritza emissió fiscal. Un codi regal duplicat és conflicte, no es tria la primera fila. No es retornaran silenciosament només les primeres 200 inscripcions.

## Atribució i atomicitat

Decisions aplicades: **DEC-IDEMP-2026-10-12-01**, **DEC-FRAC-2026-10-11-01/03/05**, **DEC-MANUAL-SHARED-ORDER-2026-10-12-01** i governança **DEC-GOV-2026-10-11-01**. No s'inventa una nova política de descompte ni de titularitat. La distribució comercial del descompte ja ha d'estar congelada en les línies fiscals; aquí només es llegeix.

- La projecció no consumeix un repartiment del navegador. Per parcial/multi amb topologia explícita envia `derive_enrollment_order=true` sense enrollment_allocations. És un selector de contracte del payload signat, no una activació d'entorn.
- register.php valida el payload i crida OrderedEnrollmentPaymentPlan dins PaymentActionGateway, abans de PaymentService.
- El servei bloqueja la factura, les relacions, les línies font i els fons. Només accepta el circuit ordinari INTRANET/CHARGE/MANUAL o TRANSFERENCIA, una factura existent i assignació INVOICE_PAYMENT.
- La suma de capacitats netes ha de quadrar amb TOTAL de factura. La suma de fons ha de quadrar amb el saldo monetari CONFIRMED calculat amb **payment_allocation.IMPORT_ASSIGNAT**. Si falta ledger històric, retorna conflicte; no el reconstrueix ni el migra.
- Exemple executat: pendents 60 + 50, rebut 80 → 60 + 20; següent rebut 30 → només segona inscripció. El replay del primer rebut torna 60 + 20 encara que la situació actual sigui diferent.
- El cobrament, les assignacions, els fons i l'auditoria terminal romanen al gateway/transacció existent. Qualsevol fallada posterior de l'atribució ha de fer rollback del lot. **Aquest invariant és revisat estàticament i amb PDO simulat; InnoDB/concurrència continuen pendents.**
- EnrollmentInvoiceNetCapacity admet una sola línia positiva i descomptes negatius explícitament de la mateixa inscripció; manté l'ID de la línia positiva com a àncora. No autoritza fons directes sobre les línies negatives. No canvia el mètode antic usat per altres serveis: afegeix findNetInvoiceLineForInscription i el connecta només al writer d'atribució UC-002.
- Línies DESCOMPTE genèriques sense propietat inequívoca, dues línies positives per la mateixa inscripció, imports corruptes, famílies rectificades o variants PACK/GRUP/USOC/empresa/reclamació continuen fail-closed o en ruta dedicada.

## Procedència i fronts

- Cercador adaptat selectivament del precedent codi-drive **45761c1d984aa55f0036b48cdbe95b42cd302026**; s'eliminen el merge permissiu i la suposició d'absència amb respostes incompletes. original/codi-drive intactes.
- Actor adaptat del patró canònic SifInvoiceReadContext, amb bootstrap existent **d5a14eb918583ba487a547574c0c5df4635c324a** i client **fbca76559595e4649167b1caaa06c81fd45c4cb5** preservats. No es modifica l'actor compartit ni el client que porta altres fronts.
- EnrollmentFundMovementRepository base **d8a271cca931229f8274e8d251668bd3b5029f27**, PaymentEnrollmentFundAllocationService **dc496e7ac26a57580d45d6fc4f391b67086a9873**, API register **0dad5dad51f4bf23be9e7ff29ace2ed3c48072f4**: només canvis additius del contracte ordinari. Base #903 i main coincideixen en aquests tres fitxers.
- S'han revisat els fitxers de les candidates de pagaments/fons relacionades #905/#929/#976/#899/#987/#906/#915/#852/#867 i variants #880/#871/#870/#856/#962/#961/#932/#948: no portaven aquests tres fitxers. #927 conserva el seu front d'auditoria, no es modifica. No es toquen InvoiceService ni ManualSharedExistingInvoicePaymentService de #852.
- #843 documenta l'objectiu d'intranet completa en branca; aquest lot cobreix UC-002, no declara tota la intranet acabada ni reclassifica aquella PR com a integrada.

## Proves executades

PHP **8.3.6** amb mbstring natiu carregat des d'un paquet Ubuntu extret **només al temporal local**, sense modificar la configuració de cap servidor. La falta anterior de mbstring queda **SUPERADA PER aquesta execució local**, no esborra el FAIL històric ni acredita el hosting.

| Suite | Resultat |
| --- | --- |
| bash intranet/tests/run-uc002-tombstones.sh | **313 PASS / 0 FAIL**, inclou 51 cerca/canal, 12 descomptes i 13 fixtures de sessió/ACL/CSRF |
| node intranet/tests/uc002-read-integrity-ui.test.cjs | **10 PASS / 0 FAIL**; VM, no navegador/DOM real |
| python3 intranet/tests/uc002-http-boundaries.py | **30 PASS / 0 FAIL** contra PHP HTTP a loopback: 503/410, sense cookie de sessió |
| php sif/tests/run-uc002-net-capacity-offline.php | **19 PASS / 0 FAIL**: política monetària, SQL/locks observats amb PDO doble, límit net i reús del writer real |
| php sif/tests/run-uc002-ordered-enrollment-offline.php | **16 PASS / 0 FAIL**: 60+20, següent 30, replay immutable, coherència de ledgers i payload real workspace → validador → derivació → validador |
| Runners main rebuts / saldo / auditoria / guard / estat | **29 / 9 / 9 / 3 / 11 PASS**, sense MySQL; hi ha solapament de casos entre runners |
| Lint PHP, node --check i bash -n | **PASS**, detall al log |

**348 casos PHP del lot, 10 JS i 30 HTTP de barrera.** El comptatge PHP no suma els runners main solapats. El log versionat és [2026-10-16-uc002-channel-ordered-local.log](../../05-proves-i-evidencies/2026-10-16-uc002-channel-ordered-local.log). Són fitxers reals de la candidata i dependències materialitzades selectivament, no un checkout complet amb serveis.

**NO EXECUTAT:** MySQL 8 real, dues connexions/concurrència, E2E amb HMAC i BDs reals, SMTP, navegador/DOM, PDF/QR, AEAT, PRE/PROD i CI del nou cap. HTTP loopback prova exclusivament la barrera, no el POST després del 503. Fixtures de sessió refresquen permisos sintètics, no acrediten el login real.

## Bloquejos que impedeixen declarar UC-002 completa

1. **Notificacions manuals i modal save/send.** En main, CoursePaymentNotificationService requereix DS_ORDER i plantilla COURSE_PAYMENT_CONFIRMED de Redsys. La PR **#969** ja modifica aquest servei i el worker. No afegir-hi una via manual competidora ni inventar DS_ORDER. La funció legacy `enviarNotificacioObsPagament_modalsresultatCerca` envia observacions/fraccionament; no equival necessàriament a un rebut de cobrament. Cal reconciliar productor, plantilla, destinatari, opció enviar i consum idempotent amb el front de notificacions (#969/#902), conservant aquesta diferència funcional.
2. **Writers WEB i lectura posterior.** SIF confirma el seu ledger, no acredita la projecció acadèmica/WEB. La cerca WEB no és writer. **#838 està fusionada** (font 2294b6a53b8c63a63d15b04d63a4830c9ca9afa6): el seu outbox/worker tracta els vincles fact_rels de documents, no acredita la projecció del cobrament manual a l'estat acadèmic. No presentar aquell pont com a absent ni com a cobertura d'aquest writer. Reconciliar els serveis existents i provar la recuperació sense doble cobrament.
3. **Circuits específics.** UC-024/#911, fraccionament UC-023/#929, PACK/GRUP/#976/#852, USOC i compensacions/rectificades conserven serveis i verificacions propis. La derivació és explícita; aquest lot no els reimplementa ni els dona per integrats.
4. **Origen sense factura i shell legacy.** L'esborrany fiscal de servidor ha de venir del circuit d'origen UC-001/023; un resultat buit de cerca no crea un esborrany. La pantalla nova no munta el modal d'una pàgina d'alumne que encara no està consolidada íntegrament al canal. #738/#751 continuen obertes.
5. **Alliberament/entorn.** Mantenir 503/410 fins a verificació/autorització expressa. Rutes/rewrite del hosting, ACL efectives, mateixa cadena WEB–INTRA–PAY per entorn, esquema efectiu, HMAC, custòdia/outbox i concurrència requereixen validació posterior. No executar migracions per aquest lot. Genèrics DESCOMPTE i dades històriques no conciliades exigeixen font inequívoca; no imputar-los per suposició.

**Defecte de contracte WEB localitzat:** CourseLegacyPaymentSyncService, present a main, projecta SUM(payment_transaction.IMPORT) per IDPAG. El payload ordinari del workspace identifica factura i enrollment_allocations, sense inventar IDPAG de navegador. Per tant no es pot connectar cegament aquest projector i donar per propagats els rebuts manuals, especialment multiinscripció. Necessita consumidor post-COMMIT amb identitat i origen autoritatius o reconciliació explícita del seu contracte; mai un UPDATE WEB abans de confirmar SIF, ni tornar a crear CHARGE quan falla WEB. És un pendent de codi, no únicament una prova de desplegament.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** cerca, canal propi i cobrament ordinari ampliat, a #903. **PROVAT:** local acotat, taula anterior. **VERIFICAT al hosting / DESPLEGAT:** no. **UC-002 global: PARCIAL / DRAFT / NO-GO**, amb bloquejos de codi i integració explícits; no s'equipara el lot implementat al tancament del cas.
