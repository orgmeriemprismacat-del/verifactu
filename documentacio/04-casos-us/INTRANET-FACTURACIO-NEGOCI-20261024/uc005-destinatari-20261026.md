# UC-005 des de la Intranet — correcció del destinatari, 26/10/2026

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT en candidata. PARCIAL, NO-GO operatiu.** Aquest increment substitueix els botons inactius només per al cas de correcció fiscal de destinatari suportat pel servei canònic; no certifica tota UC-005 ni UC-074.

## Tall revisat i autorització

Main remot `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Front Intranet abans de l'increment `7b29731d544cb33d945731b5d9a22ca4e6efe74a`; #1296 `5c9619d01917a5c5add5e2d7e65481f49c760158`; #880 `a565d4e3c4a6a158896f66ce94ed458f298d2b63`; #1322 `c16f379bd970d8293571fa31cf5cd9f857a459b0`. Aquests fronts continuen separats de main. El commit contenidor fixa el nou tall d'aquest document.

S'apliquen AGENTS, registre/protocol, política R/subsanació/anul·lació del 10/10, imports exactes DEC-SIF-2026-10-12 i les decisions [d'abast](../../../00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md) i [circuit comú](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md), acordades però encara en aquesta branca. L'ordre «fes» autoritza programació, proves i publicació de candidata; cap merge, deploy, FTP, migració ni activació efectiva.

## Regla i recorregut implementat

1. `factura-tractament.php` carrega el mòdul existent de lectura i `invoice-treatment-workflow.js`. Cada acció POST a `ajax/alumnes/sifTractamentFacturaAccio.php` revalida sessió, rols, permís d'edició i lectura de la factura concreta. Mateix origen sempre; CSRF en tota acció posterior a context.
2. El navegador envia només destinatari proposat i fets (12–4000 caràcters), mai tipus R, mode, imports, línies, snapshot o identificador de decisió fiscal. `InvoiceTreatmentWorkflowRuntime` reutilitza `SifInternalUsocClient::request` amb HMAC existent i destí fix `/api/factures/rectify.php`, mateix origen que la consulta ja configurada. cURL és obligatori i no segueix redireccions.
3. A #1296, `propose_recipient_correction` llegeix i bloqueja factura/registre original; font, tipus, règim, imports i línies es validen amb els serveis canònics. Només aplica la regla existent `RECIPIENT_CORRECTION` → R4/SUBSTITUCIO amb canvi fiscal real del destinatari i imports conservats. Canvi de contacte únicament, tipus incompatible, font incompleta o línies mixtes no congelades → revisió/bloqueig. No hi ha taula fiscal a la pantalla ni deducció fiscal des d'un total.
4. La proposta queda a `sif_audit_event`, acció `FISCAL_CORRECTION_PROPOSED`, vinculada a actor/factura/entorn/font/política i caduca als 15 minuts. No emet factura, no paga, no altera l'original. El contracte propietari és `UC074-RECIPIENT-PROPOSAL-V1` (document de #1296).
5. Confirmació humana de proposta → `approve_proposal`; SIF recupera snapshot persistent i revalida font/caducitat sota el lock d'aprovació. Referència estable per factura+destinatari canònic: reintents equivalents reutilitzen la decisió existent. Intranet conserva proposta i snapshot només a sessió privada actor+factura, fins a 20 revisions per actor/sessió.
6. `preview` i `confirm` reutilitzen els executors UC-005 existents amb el snapshot aprovat, no dades fiscals editables del navegador. Preview dura 5 minuts; error en refrescar-lo invalida l'anterior. Un token de vista rotatiu rebutja confirmacions d'una altra pestanya que mostrava una proposta anterior. És control del canal, no fingerprint fiscal.
7. Abans de confirm s'estableix UNKNOWN. Resposta perduda exigeix consulta d'estat; no es reenvia automàticament. La lectura només marca COMMITTED si la decisió aprovada coincideix amb l'execució consultada. Una confirmació ja coneguda no es torna a enviar. SIF conserva la idempotència fiscal definitiva i revalida font/política/permisos; el lock de sessió només serialitza peticions de la mateixa sessió.

La factura R usa el registre i cua AEAT canònics (UC-009/077). `InvoiceService` proporciona el job PDF canònic (UC-078, correcció #1322); no s'afegeixen jobs XML/QR independents. Consulta/descàrrega continua als lots de lectura UC-007/080. Commit fiscal, PDF disponible, acceptació AEAT i comunicació UC-079 són estats diferents. Aquesta pantalla no envia correus, devolucions ni canvis acadèmics.

## Consolidació, rutes i propietat

El [manifest de fonts](../../05-proves-i-evidencies/UC-005/2026-10-26-recipient-ui/sources.json) fixa cada fitxer canviat i dependència revisada, blobs i comparació per ruta amb codi-drive/original. Les noves peces de canal són implementació nova, no una promoció d'un writer retirat; les dependències canòniques es preserven. Diferència d'origen no implica defecte. Cap escriptura a original/ o codi-drive/.

S'adapten pàgina, JS pare i fixture HTTP de lectura; s'afegeixen orquestrador, runtime, endpoint, JS i proves. No es modifica `SifInternalApiClient.php` (fronts compartits), `classify-correction.php` (#1313) ni cap servei UC-075/076. Productor/aprovació/lector fiscal es desenvolupen a la mateixa #1296, no en una implementació competidora. #880 manté el seu proxy i imports; #1322 el tractament del job documental. No s'importen aquests fronts en bloc.

**SUPERADA PARCIALMENT PER aquest increment:** la manca de consumidor i els botons totalment inactius descrits als lots 1–6 i la decisió d'abast, només per aquest cas suportat i en candidata. Es conserven històric, SHA, bloquejos de la resta de causes i autoria. No queda superada la manca de proposta general entre totes les vies d'UC-074.

## Proves executades i límits

PHP 8.4.27: orquestrador **22 PASS**; HTTP loopback amb endpoint/runtime reals, CSRF, pin i transport HMAC existent **54 PASS**, sis peticions signades i una sola confirm enviada al gateway sintètic. Node amb DOM/fetch de fixture **15 PASS**. Chromium real, mòdul i pare amb HTTP interceptat **18 PASS**. No són una emissió real.

Regressió del canal: PHP lectura **90**, estat **82**, context **58**, família **41**, documents **83 PASS**; Chromium pare **40**, estat **11**, documents **14 PASS**; fixture HTTP de lectura i navegador **65 PASS**. Els logs conserven abast i eina. Sintaxi PHP/JS, YAML i diff comprovats. La primera reexecució Chromium no trobava el mòdul a NODE_PATH: corregit el path a la instal·lació existent i reexecutat, 18 PASS; no és un defecte funcional pendent. Un selector vell de la fixture de lectura es va adaptar als nous IDs abans del PASS 65.

A #1296: servei real de proposta amb FakePDO **20 PASS**, snapshot/aprovació/lector **26 PASS**; no acrediten locks/concurrència o rollback MySQL real. CI preparada; només s'acredita execució remota si hi ha steps/logs.

**NO EXECUTAT / AJORNAT:** sessió i permisos reals al hosting, HMAC contra SIF real, MySQL amb concurrència/reconciliació/confirm, generació i lectura òptica del PDF final, AEAT, SMTP, banc i crash ajornat. No s'executa `TestDatabase::fresh` perquè aplica migracions/truncats. No es transforma una prova de fixture en prova d'entorn.

## Què queda

- Composició selectiva revisada de #1296, aquest front, #880 i #1322 sobre main, amb comprovació del conjunt; publicar aquestes candidates no és integrar-les.
- Causes econòmiques, diferències, altres tipus R i la proposta comuna de totes les sortides UC-074: criteri/materialitat fiscal i implementació al seu front. Aquesta UI només ofereix el cas de destinatari suportat. UC-075/076, NO_FISCAL_EFFECT i incidència automàtica continuen dependències externes; no hi ha simulació d'èxit.
- Baixa/canvi i economia romanen als seus UC, segons l'abast acordat; no són implementats aquí. No es declara complet tot UC-005/074.
- Preparació d'entorn posterior: cURL, origen HTTPS, URL i signed path exactes, clau HMAC i rols específics SIF, permisos per factura, pin de context llegat aprovat i esquema auditable ja existent. Gates `SIF_UC074_TREATMENT_UI_ENABLED` i `SIF_UC005_RECTIFICATION_UI_ENABLED` continuen OFF per defecte i no s'han activat. Comprovar també els flags SIF UC074/rectificació segons la seva configuració. Secrets/dades només fora del repositori; no se'n publiquen valors.
- Dades sintètiques d'entorn: original fiscal vàlid simple i mixt amb línies congelades, usuari autoritzat/denegat, font canviada, proposta caducada i resposta perduda. L'ordre de publicació/configuració i les proves d'entorn es faran quan la responsable pengi el codi; no bloquegen aquesta programació ni autoritzen executar-les ara.

## Continuació — UC005-RECOVERY-02, execució de la proposta exacta

Una altra aprovació posterior d'un altre operador pot substituir la decisió visible al lector general. El servei de proposta retorna ara `execution` de l'event aprovat concret, reutilitzant el repositori canònic existent; només SUCCEEDED/REUSED, no REQUESTED. El contracte v1 manté APPROVED per a l'aprovació i exposa l'execució com a dada separada. Intranet verifica correlació i UUID, conserva l'event de decisió privat i marca COMMITTED sense reenviar confirm. Una resposta invàlida no substitueix l'estat UNKNOWN.

**SUPERADA PARCIALMENT PER aquesta continuació:** la recuperació només per l'última decisió llegida, no els límits de confirm fiscal, concurrència MySQL o verificació d'entorn. Prova composta als serveis reals fins a preview/recuperació: baseline 17 PASS/3 FAIL, corregit **20 PASS/0 FAIL**. 28 PASS canal; regressions snapshot26/resolver14/proxy44/document8/HTTP54/DOM15/Chromium18 PASS. SQL i evidència terminal sintètics, cap emissió real. [Dossier de composició al front #1322](https://github.com/orgmeriemprismacat-del/verifactu/pull/1322); correccions de productor a #1296 i de canal a #1333, encara no main. Sense merge/deploy/DDL/flags/FTP.

## Continuació — consumidor de correccions ja aprovades i confirm estricte

El circuit UC005 ara pot reprendre qualsevol correcció **ja aprovada** UC074 R1/R3/R4 en modes I/S, amb política/font/fingerprint/tipus revalidats al servidor. Contracte `UC005-APPROVED-CONTEXT-V1`, acció interna `approved_rectification_context`; el navegador només envia `load_approved` i factura. Snapshot/event privats, preview nou i confirmació expressa. El consumidor exigeix scope UC005, separat del permís d'aprovació UC074; no crea una nova aprovació ni una regla jurídica. Status fixa l'event seleccionat i recupera execució terminal també després de drift de política.

A #1322 es corregeix la pèrdua de source_fingerprint en prepare, que bloquejava confirm estricte; a #880 es traspassa la data d'operació original immutable; a #1333 es corregeix dirty després de buidar fets i es rebutgen respostes de components retirats. **SUPERADA PARCIALMENT** la limitació anterior a destinatari i de prova només fins a preview. [Dossier de cobertura i pendents](https://github.com/orgmeriemprismacat-del/verifactu/pull/1322).

Confirm real dels serveis amb persistència en memòria **183 PASS**, context38/canal35/HTTP64/DOM19/Chromium20/lectura65 i regressions source/lines/documents PASS. No motor MySQL, durabilitat o concurrència real; integració/entorn encara pendents. La matriu jurídica general de causes/fonts continua sent dependència UC074, no resolta per un context executiu. Sense merge/FTP/DDL/flags/deploy.
