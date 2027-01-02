## 2027-01-02 · DEC-PAY-INVITACIONS-PERMANENTS-TRANSITORI-PROD-2027-01-02-01 — Enllaços permanents en el transitori PROD

**ACORDADA expressament per Meriem:** CURS, PACK i GRUP emeten localitzadors permanents autenticats ct3/gt3 amb secret fort existent, independentment del cutover; OTP, revocació i regles directes ja admeses es preserven. CBC antic compatible; fallback de continuïtat si falta clau apta, amb diagnòstic privat, sense debilitar clau/activar flags. Supera parcialment l'emissió anterior, no els gates. [Decisió i evidència](DEC-PAY-INVITACIONS-PERMANENTS-TRANSITORI-PROD-2027-01-02-01.md). PHP WASM 335 assertions i 23 fitxers PASS; hosting/MySQL/SMTP/Redsys NV, cap dada/flag ni desplegament.

## 2027-01-02 · DEC-UC108-ALTA-ORIGINAL-2027-01-02-01 — Backend acadèmic del tastet

**ACORDADA expressament per Meriem:** recuperació del POST original, comprovació de duplicats i token v2, sense SIF, dades ni flags. Supersedeix parcialment el hard-503 de la decisió de lectura anterior. Mailing=1 mantingut, confirmació vigent per adreces no actives com a criteri tècnic conservador pendent de política de baixes. [Decisió i límits](DEC-UC108-ALTA-ORIGINAL-2027-01-02-01.md). Prova PHP 8.2 WASM sense BD i sintaxi JS PASS; HTTP/MySQL/SMTP/Moodle NV, no desplegat.

## 2027-01-02 · DEC-WEB-TASTETS-PROD-LECTURA-2027-01-02-01 — Visualització pública i compatibilitat mailing tastets

**ACORDADA expressament per Meriem:** restaura llistat/fitxa originals en WEB PROD amb lectura només i domini coincident; canonical PROD, noindex previews/errors; payload JS literal `mailing: 1`, no autoritza consentiment ni altes reals. DEV/PRE gates i hard-503 de l'escriptor UC-108 intactes. [Decisió i límits](DEC-WEB-TASTETS-PROD-LECTURA-2027-01-02-01.md). Codi candidat; cap dada, flag o desplegament.

## 2027-01-02 · DEC-UC058-CURS-ESTATS-CX-2027-01-02-01 — Continuació CURS amb germans C/X

**ACORDADA expressament per Meriem:** ignorar únicament altres inscripcions C/X del mateix IDPAG al recordatori, mantenint bloqueig amb altres estats inclòs NULL i exigint la matrícula del rebut elegible. Alineació imprescindible del mateix correu amb ct2/ci3 de la decisió de tokens opacs ja aprovada; AES/ct1/ci2 preservats. [Decisió](DEC-UC058-CURS-ESTATS-CX-2027-01-02-01.md). SQL SQLite 11 PASS, PHP WASM 86 + 15 + 28 PASS; MySQL/SMTP/hosting NV, cap dada ni flags.

## 2027-01-02 · DEC-UC058-CURS-FRACCIONAMENT-TRANSITORI-2027-01-02-01 — Correu original de pagament fraccionat CURS en mode transitori

**ACORDADA expressament per Meriem:** restaurar el recordatori i l'enllaç de continuació en matrícules noves i històriques; excepció 0/0 a l'exigència d'assignacions `enrollment_fund_movement` quan WEB acredita fraccionament i l'IDPAG únic té cobrament confirmat i saldo coherent. No relaxar revocació/OTP, no inventar imports ni reobrir un deute complet; suport AES/ci2/ct1. [Decisió](DEC-UC058-CURS-FRACCIONAMENT-TRANSITORI-2027-01-02-01.md). PHP WASM 64 + 15 + 28 PASS; MySQL/SMTP/hosting NV; cap dada ni flags.

## 2027-01-02 · DEC-SIF-PREU-ORIGINAL-DESCOMPTE-2027-01-02-01 — Preu original i descompte en facturació

**ACORDADA expressament per Meriem:** compartir preu/descompte verificats entre UC004, UC023 i UC014, conservar fonts PACK/GRUP, tarifa històrica única acreditada amb net aprovat i «Descompte» neutral, concepte «Curs + nom»; capacitat neta immutable i presentació desglossada. NET_ONLY/revisió si no hi ha prova; sense modificar factures emeses, dades ni flags. [Decisió](DEC-SIF-PREU-ORIGINAL-DESCOMPTE-2027-01-02-01.md). Sis suites PHP sense BD i una Node PASS; MySQL/HTTP/PDF físics NV.

## 2027-01-02 · DEC-SIF-COMPAT-FACTURES-RETIRADA-2027-01-02-01 — Retirada de la proposta de sincronització transitòria #3177

**ACORDADA expressament per Meriem:** retirar íntegrament el codi, migració additiva, flags proposats i documentació operativa específica de [#3177](https://github.com/orgmeriemprismacat-del/verifactu/pull/3177), sense substituir-los per una altra implementació ni alterar el flux anterior de cobrament. **SUPERADA** la proposta DEC-SIF-COMPAT-FACTURES-TRANSITORI-2027-01-02-01 (traça a #3177); no s'esborra l'històric Git. [Decisió](DEC-SIF-COMPAT-FACTURES-RETIRADA-2027-01-02-01.md). Cap dada, flag, cron o desplegament modificat.

## 2027-01-01 · DEC-MIG-PRIORITY-REBUILD-2027-01-01-01 — Migrar i reconstruir abans de l'auditoria global

**ACORDADA expressament per Meriem:** mateixa cua, migració i reconstrucció operativa abans del contrast global; els plans existents no es repeteixen. Nova ruta econòmica amb comprovació per document i reserva dels segells; PACK actiu no cobrat pot usar PREVIEW/PREPARE/APPLY/RECONCILE sense auditoria global. La ruta històrica, còpia, congelació, permisos, manifests, idempotència i evidència real es conserven. [Decisió](DEC-MIG-PRIORITY-REBUILD-2027-01-01-01.md). Cap BD, flag o run modificat; verificació de hosting pendent.

## 2026-12-31 · DEC-PAY-CURS-INVITACIONS-PROD-2026-12-31-01 — Preparació CURS PROD i compatibilitat legacy

**ACORDADA expressament per Meriem**: adaptar signatura, emissió, recuperació i OTP CURS a PROD mantenint enllaços antics, main, sense activar cap flag. Gate separat absent/0, altres productes i administració intactes, HMAC per entorn, TALLER antic preservat. [Decisió](DEC-PAY-CURS-INVITACIONS-PROD-2026-12-31-01.md). PHP WASM 47 + 137 PASS; Node PASS. PROD físic NO-GO pendent de qualificació; cap secret, SMTP, intent o cobrament.

## 2026-12-31 · DEC-PAY-LECTOR-WEB-1401-1501-2026-12-31-01 — Regla de lectura PAY sense guarda d'escriptura

Correctiva tècnica del 1501 aportat per Meriem (WEB_DB_CONNECT, TransitionalLegacyWriterGuard.php:123, 409) i 1401 concurrent. Reproducció exacta amb identitat sintètica, separació de configuració READ_ONLY, guarda d'escriptura intacta i diagnòstic 1401. 15 assertions PHP WASM PASS, quatre miralls i hashes; DEV físic pendent. [Evidència](DEC-PAY-LECTOR-WEB-1401-1501-2026-12-31-01.md). Cap flag, dada ni cobrament.

## 2026-12-31 · DEC-PAY-CURS-RESUM-ABANS-OTP-2026-12-31-01 — Resum CURS abans de l'OTP

**ACORDADA expressament per Meriem:** recuperar el curs, preu, pagat, pendent i import editable abans de sol·licitar el codi; OTP abans de facturació. Només les invitacions CURS ci2 autenticades entren al renderer existent sense grant; CBC i altres circuits mantenen les seves guardes. [Decisió](DEC-PAY-CURS-RESUM-ABANS-OTP-2026-12-31-01.md). PHP WASM 201 PASS i Node PASS; 1501 i format del link concret encara pendents de diagnòstic DEV. Cap flag ni cobrament.

## 2026-12-31 · DEC-PAY-OTP-CONTINUACIO-MATEIXA-PAGINA-2026-12-31-01 — Continuació OTP sense anar a una nova URL

**ACORDADA expressament per Meriem:** preservar l'enllaç directe i carregar el formulari canònic a la mateixa pàgina després de l'OTP verificat; superar parcialment només la navegació visible de #2173/#2214. [Decisió](DEC-PAY-OTP-CONTINUACIO-MATEIXA-PAGINA-2026-12-31-01.md). PHP WASM 187 PASS i Node PASS; DEV/FTP/SMTP/Redsys NV. Sense flags ni pagaments.

## 2026-12-31 · DEC-PAY-RESTAURA-OTP-UI-2026-12-31-01 — Restauració OTP de pagament

**ACORDADA expressament per Meriem:** tornar al flux anterior al botó afegit a #3034; revertir només la presentació històrica, conservar peu corregit, OTP, guardes i diagnòstic. [Decisió](DEC-PAY-RESTAURA-OTP-UI-2026-12-31-01.md). Node PASS; PHP/DEV/SMTP/Redsys pendents. Cap flag ni cobrament.

## 2026-12-31 · PAY · Desglossament del diagnòstic privat d'abast OTP històric (#2172)

Trace aportat per Meriem amb SCOPE_INVALID: la petició DEV s'atura abans de l'OTP/SMTP. Seguiment tècnic dels acords DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 i DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01; codis tancats per absència, cardinalitat, ruta, tipus, activitat, membres, REGAL i candidat, mantenint missatge/codi d'excepció i resposta pública neutres. No canvia cap guard, permís, flag, dada o criteri fiscal. Node PASS; PHP i comprovació física DEV pendents; no es confirma causa concreta ni correu. [Evidència i passos](../../documentacio/05-proves-i-evidencies/2026-12-11-enllacos-historics-pagament.md).

## 2026-12-31 · DEC-UC088-PACK-VERIFIED-RENEWAL-2026-12-31-01

[Recuperació PACK UC088 després de retirada verificada](DEC-UC088-PACK-VERIFIED-RENEWAL-2026-12-31-01.md). Meriem demana correcció en mode transitori, sense flag ni pagament. IDPAG 3000069: ordre caducada PENDING i cinc recomptes a zero; manteniment Redsys no prova tancament bancari. Adaptació del propietari UC112 al scope PACK congelat, comprovació del ledger i prova immutable, reentrada a facturació només amb CANCELLED i retry_verified=true. Preserva decisió UC112: prova independent de tancament definitiu impagat obligatòria. Proves PHP WASM focals PASS, Node 70 PASS, cinc miralls amb hash; suite UC112 prèvia 14 PASS/12 FAIL idèntics a baseline. MySQL/FTP/retirada/nou intent reals pendents; cap flag ni efecte econòmic. La comanda real resta intacta.

## 2026-12-31 · DEC-UC112-PRIOR-INTENT-DIAGNOSTIC-2026-12-31-01 — Diagnòstic i recuperació privada d'intents caducats

Correcció demanada per Meriem: 409 de checkout CURS distingit de 503, motius exactes de venciment/UTC/estat/ordre, identificador operatiu IDPAG en log privat DEV únicament i executor CLI existent verifica entorn efectiu després de carregar el runtime i esquema físic abans de preview o APPLY. Preserva els acords UC112/UC014, timeout #2991, mirall i gates; no infereix impagament de caducitat o callback absent. 58 comprovacions PHP WASM + 25 regressions PASS. Identificat candidat DEV; verificació bancària no disponible, cap retirada ni reintent, flags o cobrament. Automatització bancària transversal pendent d'accés i contracte. [Decisió i operativa](DEC-UC112-PRIOR-INTENT-DIAGNOSTIC-2026-12-31-01.md).

## 2026-12-31 · PAY · Diagnòstic OTP històric DEV i paritat de lector (#2172)

Seguiment tècnic dels acords DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 i DEC-PAY-ACCESS-OTP-2026-11-14-01: Meriem no rep OTP històric a QA; en navegador es verifica redirecció i vista adaptada a PAY-DEV, no reenviament. Reutilització del lector OTP canònic READ ONLY només dins l'acció OTP del controlador; traça aleatòria i motius tancats privats DEV, resposta CBC neutra intacta. Node PASS; PHP i MySQL/SMTP/DEV post-FTP pendents, no causa exacta acreditada. [Evidència i passos](../../documentacio/05-proves-i-evidencies/2026-12-11-enllacos-historics-pagament.md). Sense nova regla, permisos, flags, enviament o cobrament.

## 2026-12-30 · DEC-UC088-PACK-FRESH-BILLING-2026-12-30-01

[Continuïtat fresh PACK/GRUP en revisió fiscal](./DEC-UC088-PACK-FRESH-BILLING-2026-12-30-01.md). IDPAG 3000069: després del 503 resolt, HTTP 403 al segon POST. La plantilla compartida descartava el proof fresh per a PACK; ara el conserva als dos formularis únicament amb autoritat PAY, font i IDPAG coincidents. OTP, caducitat, revocació, HMAC, CSRF, idempotència i fiscalitat intactes. 3 lints/44 PHP PASS, Node shell 34/34 + handoff + UC118 PASS; contracte transversal preexistent obsolet per GRUP no canviat. FTP i Redsys físics després de desplegament NV. Cap pagament, nova inscripció o flag.

## 2026-12-30 · DEC-PAY-CHECKOUT-WEB-READER-2026-12-30-01

[Lector compartit CURS/PACK/GRUP de checkout PAY DEV](./DEC-PAY-CHECKOUT-WEB-READER-2026-12-30-01.md). Meriem autoritza correctiva del 503 abans de Redsys. Selecció única del lector PHP DEV signat, sense modificar grants o flags; preserva locks UC116/UC091 i lector físic estricte UC130, controles OTP i conciliació. Substitueix parcialment la selecció UC088 de la decisió anterior. PHP WASM focal i regressions PASS; FTP, MySQL i arribada real a Redsys NV. Cap pagament ni canvi de dades; NO GO d'acceptació global.

## 2026-12-30 · DEC-UC088-PAY-DEV-READER-2026-12-30-01

[Correctiva WEB lector UC088 PACK/GRUP](./DEC-UC088-PAY-DEV-READER-2026-12-30-01.md). IDPAG 3000069, HTTP 503 i OTHER_519b83550dda coincideixen amb WEB_GRANT_BOUNDARY. Es reutilitza el lector PAY DEV READ ONLY sota la mateixa autorització HMAC/OTP, sense canviar el control general ni els grants; si UC130 exigeix locks conserva el lector estricte. 3 lints/72 casos focals PHP WASM + bootstrap PASS. FTP, MySQL, confirmació HTTP i arribada a Redsys NV; cap pagament, flag ni nova inscripció. 

## 2026-12-30 · DEC-UC015-UC017-ACO-RECUPERACIO-2026-12-30-01

[Recuperació de prova ACO i diagnòstic PACK/REGAL](DEC-UC015-UC017-ACO-RECUPERACIO-2026-12-30-01.md). Meriem autoritza recuperar ACO i demana desbloqueig PACK/REGAL sense activar flags ni repetir/eliminar intents. ACO actiu amb arrel PREPARED i marca d'admissió; no es pressuposa absència d'efectes. PACK classifica l'exclusió acadèmica pre-receipt i conserva RID; REGAL diagnòstic de bits sense modificar gate. Node focal i regressions PASS. Recuperació efectiva ACO, conciliació REGAL, PHP/MySQL, FTP i HTTP DEV pendents; cap dada ni flag modificats. NO GO.

## 2026-12-30 · DEC-UC004-CURS-DENEGACIO-2026-12-30-01

[Custòdia CURS UC004](DEC-UC004-CURS-DENEGACIO-2026-12-30-01.md). Meriem demana prova CURS i correctiva enllaç/correu. A2026/2972 DEV: emesa, PDF i WEB ACK, arxiu acceptat; primari/enllaç pendents; 409 lector d'intents. Es revalida només la denegació terminal signada i la retirada UC112 nativa exacta, en DEV i sota controls originals, sense modificar intents, flags o factures. 45 comprovacions PHP WASM, 4 lints i 4 regressions PASS. Prova bancària exacta/FTP/ACTIVE/SENT/MySQL/TPV físics pendents; GRUP parcial i CUR010 independents. NO GO.

## [DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01](DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01.md)

30/12 · Meriem demana paritat visual de recuperació històrica PAY per CURS/PACK/GRUP/REGAL. Causa: el panell OTP no tenia el contenidor canònic `.form-dades`; reutilització de títols i CSS existents, sense dades abans del grant ni canvis de seguretat, flags, cobrament o fiscalitat. Node i contracte HTML/CSS estàtic PASS; PHP i navegador DEV pendents, cap desplegament.

## 2026-12-30 · DEC-INTRA-CONSULTA-FACTURES-VISTA-INFORMATIVA-2026-12-30-01

[Correctiva de paritat i evidència DEV](DEC-INTRA-CONSULTA-FACTURES-VISTA-INFORMATIVA-2026-12-30-01.md). Meriem demana solucionar el bloqueig: TEL històric real ja retornat per WEB/GESTIÓ; el visor original era informatiu abans de generació. Vista de dades HTML explícitament no fiscal, no PDF ni escriptures si generació no acreditada; copia emesa i ACL/gates intactes. Node/PHP WASM PASS; candidat DEV NV, UC080 pin divergent. Cap flag.

## 2026-12-30 · Gestió de diners (AL-025) · Admissió nativa USOC i represa multiorigen

Seguiment tècnic dels acords DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01, DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01 i DEC-FAC044-ESSENTIAL-DEMO-2026-12-29. El pont FAC044 de l'F1 d'entitat USOC no establia el context SPECIALIST que exigeix l'executor UC086; ara reutilitza l'admissió nativa de Generar factures (HMAC de ruta, actor sense grants sintètics, host PAY, esquemes DEV, ACL real de visualitzar/editar, rols i gates) i neteja el context en sortir. La previsualització no promet execució si l'admissió falla. Recuperació: només absència de journal del comandament, factura d'entitat encara absent i cap altre DISPATCH pendent acreditats sota el lock natiu permeten REVIEW_REQUIRED, nova previsualització i confirmació explícita amb la mateixa referència i import. DISPATCH/efecte incert no autoritza replay ni canvi de titular; l'ACK fiscal i reserva de correu originals continuen separats. En el lot multiorigen, conservar per matrícula els cèntims exactes revisats fins a recuperar/conciliar el lot, incloses entrades inicialment buides; rebutjar repartiment canviat, totals divergents i duplicació d'efectes, no confondre nova revisió amb canvi d'autorització. No es canvien CSS, contracte fiscal ni ACL ni flags. 23 suites locals focals PASS (11 JS, inclosa Chromium 320/390/768/1280, i 12 PHP WASM/SQLite; 68 comprovacions USOC, 63 multiorigen, 249 traspàs lliure); lints i diff check PASS. Valors de flags només dins els processos aïllats de prova. **NV DEV físic:** host/ACL/MySQL, emissió real, projecció i correu. Queden en REVIEW els grafs fiscals compartits V3, la reassignació de quota monetària d'entitat i l'F1 nova d'alumne sense rebut natiu; no s'inventa titularitat ni es modifica la regla fiscal. Cap desplegament.

## 2026-12-30 · DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01

**Acord exprés de Meriem:** reutilitzar credencials WEB existents a DEV per propietaris d'inscripcions, sense activar flags. SUPERADA PARCIALMENT només l'exclusivitat dels cinc perfils acadèmics WEB DEV; control lògic, no aïllament físic. Log 352969f76a102890 preefecte i GRUP/TALLER. SQL exactes, preflight journal/allocator, fences i fiscalitat intactes, catàleg TALLER buit segur. 116 comprovacions PHP WASM i regressió tallers PASS locals; MySQL/HTTP/FTP NV. [Decisió i FTP](DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01.md).

## [DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01](DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01.md)

30/12/2026 · FAC-036, FAC-037, UC014/015/016/017/069/074/088/128 i USOC: proposta comuna i editable de província pel CP fiscal ES; sempre preval la província desada o manual; no modifica factures/confirmacions prèvies, ni flags ni DDL. Proves locals focalitzades PASS; DEV/FTP pendent; desajust preexistent en un asset de PACK/GRUP documentat. [Decisió i límits](DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01.md).

## [DEC-UC107-PACK-CURS-DEPLOY-TRACE-2026-12-30-01](DEC-UC107-PACK-CURS-DEPLOY-TRACE-2026-12-30-01.md)

Logs reals CURS de Meriem confirmen discrepància release (stage antic, sense reason/source/caller); marcador segur al GET 405. PACK fallback 200/SMTP legacy eliminat, refs i etapes amb redacció, RID preservat. Miralls/manifest, PHP WASM i JS VM PASS, FTP i causa exacta de CURS/PACK pendents. Cap flag.

## [DEC-INTRA-FAC036-UC023-ADMISSIO-2026-12-30-01](DEC-INTRA-FAC036-UC023-ADMISSIO-2026-12-30-01.md)

30/12 · FAC-036, UC023: diagnòstic tancat d'admissió PAY/INTRA, preflight coherent abans de reservar i abans de DISPATCHED; resultat no enviat acreditat i recuperació del flux sense reintent automàtic. Gates, mode transitori i controls fiscals intactes. 54 asserts PHP WASM i 9 suites Node PASS; 6 lints PHP i sintaxi JS PASS. Desplegament, configuració efectiva, emissió/CHARGE i conciliació DEV pendents; cap flag.

## [DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01](DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01.md)

Reprova real GRUP: tres participants QA, GET resum 503. Handoff UC091 compatible amb sessió lectura dedicada, recuperació frontend segura i trace 503; PHP WASM + JS VM PASS, mirall/manifest. CURS logs mostren diagnòstic antic, desplegament efectiu pendent; Carnet Jove rebutjat per identitat sintètica no acreditada. No flags ni alta/càrrec nou.

## [DEC-CUR010-QA-RESERVA-125439-2026-12-30-01](DEC-CUR010-QA-RESERVA-125439-2026-12-30-01.md)

Retirada puntual de fixture FAC044 autoritzada per Meriem, preservant cobrament i factura, preflight guardat i traçabilitat. Codi de lectura especialitzada tipificat, aula/honoraris separats. 7 lints i 6 suites offline PASS. SQL físic, baixes/cens LOGO i verificació DEV pendents; cap flag activat.

## [DEC-UC017-BUYER-FORM-2026-12-30-01](DEC-UC017-BUYER-FORM-2026-12-30-01.md)

Reproves reals WEB DEV 30/12: CURS normal i fraccionat HTTP 503, PACK resultat incert; REGAL catàleg recuperat i GET comprador correcte però fals positiu de classe CSS error. Correcció estructural i recuperació del GET sense repetir compra, mirall/manifest; proves locals DOM PASS. DEV post-FTP, pagament i conciliació pendents; cap flag.

## [DEC-UC004-DIAGNOSTIC-CRON-HISTORIC-2026-12-30-01](DEC-UC004-DIAGNOSTIC-CRON-HISTORIC-2026-12-30-01.md)

Seguiment UC004 A2026/2967: informe DEV 11:10 CET acredita marcadors de diagnòstic 2 però zero seleccionats; tres ajornats. Conservar última observació WAIT_SETTLEMENT amb hora pròpia entre execucions buides, sense canviar cua, gates ni política de publicació. 8 suites PHP WASM i 3 lints PASS; causa concreta i ACTIVE/SENT en DEV pendents. [Evidència i límits](DEC-UC004-DIAGNOSTIC-CRON-HISTORIC-2026-12-30-01.md).

## 2026-12-30 · UC107 · CURS_PREPARATION_FAILURE abans de la matrícula

[DEC-UC107-CURS-PREFLIGHT-DIAGNOSTIC-2026-12-30-05.md](DEC-UC107-CURS-PREFLIGHT-DIAGNOSTIC-2026-12-30-05.md): incidència DEV c8da010dc7612c5b sense efectes UC107. Separació de preflight, logs de llista tancada, compatibilitat de noms de columna i comprovació del resultat del curs. 106 comprovacions PHP WASM PASS; causa precisa i E2E al hosting pendents. Cap flag ni DDL.

## [DEC-CUR010-ESPECIALISTES-AULES-2026-12-30-01](DEC-CUR010-ESPECIALISTES-AULES-2026-12-30-01.md)

Encàrrec de Meriem: recuperar circuit especialitzat, conciliar 125439 i corregir aules/honoraris, transitori sense activar flags. Correcció lectura JSON amb SHA original, errors semàntics locals diferenciats d’identitat/lease/DB, join rel_cuho ACTIU i perfil tutor; proves locals PHP/SQLite PASS. Conciliació material 125439, DEV/FTP/Moodle/SMTP NV (sessió caducada); conserva manifest original, admissió i tancament bloquejat si hi ha actius extres. Cap flag, SQL d’escriptura ni expedient creat.

## 2026-12-30 · UC107 / REGAL · Continuïtat transitoria DEV

[DEC-UC107-REGAL-RECONCILIACIO-DEV-2026-12-30-04.md](DEC-UC107-REGAL-RECONCILIACIO-DEV-2026-12-30-04.md): catàleg amb col·lació comuna, claus REGAL v2 coherents WEB/PAY i retirada estrictament preefecte de claims nous CURS/USOC. PHP WASM i regressió PASS; DB/SMTP/TPV i conciliació de files històriques no verificats. Cap flag ni DDL.

## 2026-12-30 · Gestió de diners (AL-025) · Represa del traspàs natiu i capçalera V3

Seguiment tècnic dels acords DEC-FAC044-ESSENTIAL-DEMO-2026-12-29 i DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05. Si la confirmació nativa queda incerta, conservar referència, selecció i import: nova consulta de només lectura del propietari FAC044 amb l'import original; si consta commit, només recuperació de projecció; si hi ha proposta vigent, nova revisió i confirmació explícita. Un canvi de circuit o error manté la recuperació original sense crear cap nova autorització. El traspàs natiu lliure rebutja el journal PREPARED/READY fiscal de la mateixa referència. L'import disponible de la llista queda desconegut si la prova de pagament del destí canvia o falla; el romanent s'actualitza amb el resum. Capçalera de Gestió de diners #486aa9 centrada, acció tancar preservada, botons #f0f8ff, CSS exclusiu. 22 suites locals focals PASS, incloses Chromium 320/390/768/1280, PHP/SQLite i contractes; 75 assercions de la suite del productor fiscal. DEV/HTTP/MySQL real i acreditacions de titularitat/efectes pendents. Cap flag, desplegament o nova regla fiscal.

## 2026-12-30 · FAC-010/FAC-036 · Retest del 409 de previsualització

[Seguiment de la decisió](DEC-INTRA-FAC036-BANK-PREVIEW-409-2026-12-29-01.md): després de la pujada FTP, JS v=25b5f97931ee concordant amb main (CRLF), consulta de referència no utilitzada i pas 2, PDF de mostra i correu real PREVIEW CONTACT/GESTIO correctes; cap emissió, CHARGE, SMTP ni flag. Referència conflictiva original i versions PHP físiques NV; sense GO operatiu PRE/PROD.

## [DEC-UC004-GRUP-UC088-CONTINUITAT-2026-12-30-01](DEC-UC004-GRUP-UC088-CONTINUITAT-2026-12-30-01.md)

Revisió UC004 a DEV: factura original emesa, primari pendent i enllaç absent. Correcció del lector de famílies UC088 scoped GRUP amb prova nativa exacta; continuïtat i diagnòstic segur complet de WAIT_SETTLEMENT. Disseny aprovat intacte, 7 suites PHP WASM i 9 lints PASS. Sense flags ni reemissió; FTP i verificació ACTIVE/SENT pendents. [Decisió i límits](DEC-UC004-GRUP-UC088-CONTINUITAT-2026-12-30-01.md).

## [DEC-UC107-CONFIRMACIO-ATOMICITAT-2026-12-30-03](DEC-UC107-CONFIRMACIO-ATOMICITAT-2026-12-30-03.md)

Seguiment tècnic de l'encàrrec Meriem: CURS/USOC clau única abans del replay, PACK token abans del COMMIT i neteja sense ocultar l'ACK, GRUP paritat del token acadèmic gc2 a PAY; manifest actualitzat. Dues suites PHP WASM PASS, lints locals PASS; DEV real, SMTP, TPV, MySQL i conciliació dels intents anteriors pendents; cap flag activat.

## [DEC-UC107-REVISIO-ALTES-DEV-2026-12-30-02](DEC-UC107-REVISIO-ALTES-DEV-2026-12-30-02.md)

Encàrrec de Meriem de corregir inscripcions i integrar a main sense activar flags. Prevalidació CURS/USOC/PACK/GRUP, correu, enllaços transitoris i pagaments pendents, còpies PAY i proves locals. Sense execució MySQL, SMTP, TPV o FTP. [Decisió i límits](DEC-UC107-REVISIO-ALTES-DEV-2026-12-30-02.md).

## 2026-12-30 · Gestió de diners (AL-025) · Represa del correu USOC i paritat visual

Seguiment tècnic dels acords FAC044/USOC i de la decisió de perímetre essencial del 29/12; no és una nova regla de negoci. La recuperació verificava la F1 emesa però no reprenia la reserva de correu posterior al commit. Només la referència original, el journal natiu UC086 i el mateix actor/matrícula/factura permeten continuar, amb els gates de correu vigents, la reserva idempotent del destinatari i resguard originals. Separar emissió, reserva i enviament; no repetir la F1 ni crear cobrament. Un resultat incert de correu conserva la F1 acreditada i el formulari bloquejat. Correcció del desbordament de la graella USOC i del conflicte CSS amb el shell: #486aa9 / #f0f8ff exclusivament a Gestió de diners. 21 suites locals focals PASS (Chromium 320/390/768/1280, PHP/SQLite i contractes); la suite transversal manual-workspace-invoice-mail-no-db.php falla a l'assert de plantilla Draft mail mismatch també en el main anterior, no corregida fora d'abast. DEV/SMTP/MySQL i proves físiques pendents; cap flag activat, cap correu real ni desplegament.

## [DEC-UC004-RETEST-DEV-2026-12-30-01](DEC-UC004-RETEST-DEV-2026-12-30-01.md)

Encàrrec explícit de Meriem. Retest autenticat DEV: factura original emesa, PDF i arxiu acreditats; primari pendent i enllaç absent. Cerca fiscal fail-closed, entitats homònimes i estat publicació; continuïtat ACK inicial compartida PACK/GRUP estricta (superació parcial del criteri de 29/12). 13 Node, 6 suites PHP WASM i 7 lints PASS; sense reemissió, flags ni canvi de dades operatives. Causa exacta 409 i retest després de FTP pendents.

## 2026-12-30 · DEC-FAC044-RETEST-DEV-2026-12-30-01

[Retest DEV i correcció de FAC044/AL012](DEC-FAC044-RETEST-DEV-2026-12-30-01.md). Autorització Meriem per corregir i integrar respectant V5.3 i el circuit natiu. Observació física: quatre expedients QA només consulta, factura A2026/2947 contextual llegible, PDF bloquejat per pin de sessió, baixa 125458 recuperada encara en revisió amb 180 EUR pendents i només arrel a la instantània. Millora del peu, formulari, consulta després de resposta incerta i missatge fiscal de baixa individual; no s'emeten documents ni es relaxen controls. 9 suites Node PASS; visual nou i E2E postdesplegament NV, cap flag, cron o DDL. Els 15 expedients no acreditats.

## 2026-12-30 · Gestió de diners (AL-025) · Represa de REGAL

Seguiment tècnic dels acords FAC044 / REGAL del 27/12 i de DEC-FAC044-ESSENTIAL-DEMO-2026-12-29. En resposta incerta, conservar la referència, l’edició o matrícula i l’abast revisat; permetre només la recuperació del circuit original. Una fase Moodle pendent acreditada per PAY conserva el destí i la referència. Només l’ACK amb el mateix abast i destí tanca la pantalla. Sense repetir la confirmació ni convertir el dret acadèmic en diners. No és una nova regla fiscal ni una ampliació de permisos. Proves PHP/Chromium locals, DEV de la correcció pendent; sense flags ni desplegament.

## [DEC-UC107-ENLLAC-DEV-2026-12-30-01](DEC-UC107-ENLLAC-DEV-2026-12-30-01.md)

Meriem demana recuperar inscripcions i enllaços WEB DEV i conciliar intents bloquejats sense activar flags. Prevalidació CURS i USOC, enllaç signat transitori i conciliació individual amb evidència. Desplegament i prova real pendents.

## [DEC-CUR013-AVISOS-2026-12-30-01](DEC-CUR013-AVISOS-2026-12-30-01.md)

Acord de Meriem del 30/12 per completar i integrar els avisos de tots els cursos pendents a alumnes i tutors després de #2788. Mode transitori, cap flag activat. DEV només QA. Proves locals sintètiques, entorns i SMTP real pendents.

## 2026-12-29 · DEC-UC004-PUBLICACIO-CORREU-CONTINUITAT-2026-12-29-01

Encàrrec de Meriem: factura original sense enllaç i primari pendent; publicació ordinària sobre el journal i l'ACK WEB ja acreditats sense escriptura redundant, recuperació de l'ACK amb revalidació, diagnòstic privat per WAIT_SETTLEMENT. Custòdia, cobertura i flags intactes, no reemissió ni canvis de dades directes. [Decisió, límits, proves i FTP](DEC-UC004-PUBLICACIO-CORREU-CONTINUITAT-2026-12-29-01.md). 34 + 60 comprovacions, tres suites PHP WASM i sis lints PASS; causa del 409 concret, HTTP/MySQL/SMTP DEV i FTP NV.

**Retest DEV posterior a #2783 (29/12):** mostres PDF i correu CONTACT/GESTIO reals amb referència QA nova, sense emissió. Asset DEV c1874d00f061 coincideix amb JS anterior a la PR en CRLF; main 2015dda77501 LF / 189cd7b05906 CRLF. Desplegament complet i cas 409 original NV. [Evidència i següent pas](DEC-INTRA-FAC036-BANK-PREVIEW-409-2026-12-29-01.md). Flags intactes.

## 2026-12-29 · DEC-INTRA-FAC036-BANK-PREVIEW-409-2026-12-29-01

Correcció tècnica aprovada per Meriem. HTTP 409 PREVIEW acreditat a PAY (origin ManualWorkspaceIndependentIssueService.php:179); comprovació prèvia de referència inclou l'auditoria, bloqueja abans del correu i identifica el conflicte/refs PAY i INTRA. Sense reemissió ni manipulació d'auditoria, mode transitori i flags intactes. [Decisió, proves i FTP](DEC-INTRA-FAC036-BANK-PREVIEW-409-2026-12-29-01.md). PHP WASM 10 comprovacions i 3 lints, 3 suites Node PASS; conciliació física, HTTP/MySQL/FTP NV.

## 2026-12-29 · Gestió de diners · Disponibilitat sense verificar

La fitxa distingeix permisos, servei pendent de configurar i configuració incompleta. Els imports sense acreditar continuen sense valor numèric. No canvia cap permís ni cap operació FAC044.

## 2026-12-29 · DEC-INTRA-FAC036-DESCARTAR-ROL-AUDITORIA-2026-12-29-01

Correcció tècnica de #2773 amb logs concordants INTRA/PAY DEV: CLOSE_ISSUE 422 a l'auditoria del rol efectiu numèric. Text canònic de rol i preservació de "0" sense ampliar ACL, HTTP 422/409/403 i refs segures, resultat incert fins a ACK acreditat. [Decisió, límits, proves i FTP](DEC-INTRA-FAC036-DESCARTAR-ROL-AUDITORIA-2026-12-29-01.md). 7 Node PASS; revalidació posterior de #2774: regressió PHP WASM de rols i terminal complet amb fixture PDO PASS, UC002 9/9 i journal PASS, 5 lints PASS; MySQL/HTTP/hosting NV, cap flag ni canvi fiscal.

## 2026-12-29 · DEC-INTRA-FAC036-DESCARTAR-OPERACIO-2026-12-29-01

**Acordada per Meriem:** botó Descartar operació a l'avís de cerca de factura manual DEV, mateix UUID i tancament durable PAY únicament amb prova sense efectes, recuperació de F1/TPV originals i bloqueig si incert; complementa la sortida de Resultat pendent. [Decisió, contracte, proves i FTP](DEC-INTRA-FAC036-DESCARTAR-OPERACIO-2026-12-29-01.md). 7 suites Node i sintaxi JS PASS; HTTP/MySQL/visual DEV i FTP NV; cap flag, ACL, DDL ni backend nou.

## 2026-12-29 · CUR010 / FAC044 · ACL única de devolucions

Correcció tècnica sota DEC-INTRA-ACCESSIBILITAT-2026-12-25-01, en el mandat vigent de Meriem. El lector UC006 de PAY resol la mateixa única fila real entre les quatre variants FAC044 tant per a grants inicials com per a revalidació; no uneix permisos. El 409 ACL es distingeix de revisió econòmica. [Codi, evidència i FTP](DEC-CUR010-FAC044-ACL-ALIAS-2026-12-29-01.md). 34 comprovacions locals i cinc regressions PASS; DEV/FTP NV, sense flags ni dades.

## 2026-12-29 · DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01

**Encàrrec de Meriem:** recuperar la sortida de Resultat pendent de verificar; autoritzar només el tancament canònic de la comanda original al transport DEV, reconsultar l'estat si falla i permetre tornar a la cerca de només lectura amb recuperació persistent. [Decisió](DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01.md). PHP WASM i Node PASS, DEV/FTP NV, sense flags.

## 2026-12-29 · CUR010 · Vincle original UC006 canònic

Correcció tècnica de l'error DEV 403 a la matrícula 125463 en el mandat vigent: preview i block del fill CUR010 al mateix UC006 amb HMAC, ACL, arrel i lease revalidats; mateix servei de vincle i ACL individual intactes. [Contracte i FTP](./DEC-CUR010-UC006-VINCLE-CANONIC-2026-12-29-01.md). 214 assercions de regressió locals, lint PASS; causa concreta del 403 PAY i DEV postdesplegament NV, cap flag ni operació nova.

## 2026-12-29 · DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01

**Acordada per Meriem:** factura manual amb preu original acreditat, descompte separat, IVA exempt i detall redundant ocult; compartir el resolutor amb UC004/UC023, conservar la prova dels descomptes documentals i diagnosticar el predecessor fiscal absent sense reiniciar la cadena. [Decisió](DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01.md). PHP WASM i Node PASS; DEV/FTP i conciliació cadena NV; flags intactes.

## 2026-12-29 · Gestió de diners · Conservació del formulari

Reobrir la mateixa direcció conserva la matrícula i els imports fins a la conciliació. La navegació multiorigen i USOC enfoca el primer control habilitat. Sense canvis de permisos ni de moviments.

## 2026-12-29 · Gestió de diners · Projecció pendent

Després del registre SIF, es manté la recuperació WEB i es desactiva la revisió del traspàs individual o conjunt. La correcció d’imports de contrast en revisió fiscal individual manté la matrícula i la referència bloquejades.

## 2026-12-29 · Gestió de diners · Represa multiorigen

En reprendre una autorització conjunta amb imports locals discrepants, només es poden corregir els imports de contrast. Es mantenen els titulars, les matrícules i la referència. Cal tornar a revisar abans de confirmar.

## 2026-12-28 · DEC-INTRA-FAC036-DOCUMENTS-OTP-MAIL-2026-12-28-01

**Encàrrec de Meriem:** corregir els bloquejos de correu, OTP i PDF de Factura manual, main transitori, cap flag. OTP recuperable després de recàrrega/error; SMTP comprova TLS i construcció completa del missatge; worker PDF valida dependències privades i BD abans de reclamar; informe segur fins i tot en error de bootstrap. [Decisió](DEC-INTRA-FAC036-DOCUMENTS-OTP-MAIL-2026-12-28-01.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC036-DOCUMENTS-OTP-MAIL-DEV-2026-12-28.md). 3 Node, 6 PHP WASM i 11 lints PASS; sense DDL, secrets, activació o enviaments; DEV real NV.

## 2026-12-28 · DEC-INTRA-CSP-DOCUMENTS-NOTIFICACIONS-2026-12-28-01 — CSP documental amb notificacions

**ACORDADA per Meriem:** corregir el bloqueig real de marc blob de factura manual i UC004 preservant les CSP específiques quan es carreguen notificacions. [Decisió](DEC-INTRA-CSP-DOCUMENTS-NOTIFICACIONS-2026-12-28-01.md). PHP WASM reprodueix l'error i 10 casos ON/OFF PASS; no canvia ACL/CSRF/gates/flags. HTTP/visual/PDF DEV i FTP NV.

## 2026-12-28 · DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01

**ACORDADA per Meriem:** davant del bloqueig DEV i la petició «soluciona'l» després d'identificar la dependència del botó de Gestió del pagador de la tarifa opcional, autoritza la correcció acotada del punt d'entrada en el lector de Pagament. [Decisió](DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01.md) · [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-pagador-entrada-independent-tarifa.md). Únic predicat WEB compartit amb el servei AL-021; no es canvia l'estat Inscrit [1], IDPAG, CURS individual, evidència econòmica completa, ACL/OTP, gates ni titularitat. Si la tarifa falla però l'abast és acreditat, es manté el botó; si l'abast falla, avís i cap acció V2. Altres gestions i PAY intactes. Node 18 blocs (13 del pagador + 5 de Consulta informació) i SQLite 11 comprovacions PASS; PHP/DEV NV, sense activació ni desplegament.

## 2026-12-28 · DEC-INTRA-FAC036-VISOR-BC-2026-12-28-01 — Visor manual B+C

**ACORDADA expressament per Meriem:** resum lateral i PDF verificat al costat de les dades, integrar main en mode transitori, cap flag. [Decisió](DEC-INTRA-FAC036-VISOR-BC-2026-12-28-01.md) · [PR #2665](https://github.com/orgmeriemprismacat-del/verifactu/pull/2665). Ajornar ampliació d'imports acreditats, rectificatives i històric integral. Node sintaxi/contracte/DOM fixture PASS; QA visual/HTTP/PDF físic DEV i FTP NV; no canvia cap contracte fiscal ni ACL.

## 2026-12-28 · DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07

Correcció demanada per Meriem dels modals FAC044: nom real d'edició original des del snapshot/catàleg WEB, formulari visible i peu estable, decisions amb nom de negoci, canvi exclusiu d'anul·lació. [Decisió](DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-MODALS-OPERATIUS-DEV-2026-12-28.md). QA només consulta conserva els controls deshabilitats i sense handler; no s'afegeixen permisos/flags ni es reintrodueix autorització externa. Node (6 suites), 13 assercions PHP i lint PASS; Chromium no disponible i DEV físic NV.

## 2026-12-28 · DEC-FAC044-CONSULTA-CONTEXTUAL-2026-12-28-06

Meriem demana resoldre el bloqueig verificat a DEV. [Decisió](DEC-FAC044-CONSULTA-CONTEXTUAL-2026-12-28-06.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-CONSULTA-CONTEXTUAL-DEV-2026-12-28.md). Consulta vinculada a matrícula única pel canal contextual UC042 existent, triple ACL READ, CSRF, WEB i relació fiscal SIF; UC007/UC080 independents, diagnòstics acotats. Cap flag, migració o cron; no converteix mostres QA en expedients operatius. 16 assercions PASS; DEV físic NV, 15 expedients no creats.

## 2026-12-28 · DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05

Meriem autoritza automatització de rectificativa íntegra ordinària en anul·lació massiva i conservació com a romanent lliure quan la cobertura fiscal real és zero. [Decisió](DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-RECTIFICACIO-SALDO-DEV-2026-12-28.md). Supera parcialment -04: UC074/UC005 canònics, F1 exclusiva exempta i lot directe; segell de decisió, reserva alliberada sense generar altre crèdit, consulta i traspàs ordinari a F1 existent del mateix destinatari. Cap flag, migració, cron ni simulació. DEV físic NV, criteri fiscal a validar, casos complexos continuen revisió.

## 2026-12-28 · DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04

Meriem autoritza anul·lació massiva pagada ordinària, traspassos i conservacions directes amb els controls fiscals i econòmics reals. [Decisió](DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-DISPOSICIO-INTRANET-2026-12-28.md). Supera parcialment -03: reutilització de reserva UC006, traspàs directe acotat amb F1 de destí i conservació amb cobertura fiscal vigent. Cap nou flag, cron, SQL ni simulació. DEV NV; casos complexos i automatització fiscal no coberts.

## 2026-12-28 · DEC-FAC044-ACCIO-INTRANET-2026-12-28-03

Meriem autoritza accions directes d'INTRANET, sense autoritzacions externes ni crons innecessaris. [Decisió](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-ACCIO-INTRANET-DEV-2026-12-28.md). FAC044 obre excessos/duplicats/reduccions UC090 reals sota ACL, reserves i relectura; AL012 tramita baixa pagada de rebut directe únic amb fiscalitat real. FAC001 enllaç del TPV. Supera parcialment les decisions de signatures/cron ordinari; no elimina les cues històriques ni la prova de retorn efectiu. Cap flag/DDL/simulació; DEV físic NV, 15 casos no creats. Casos complexos i baixa massiva pagada pendents.

## 2026-12-28 · DEC-UC004-DEMO-2026-12-29-01 — Abast de demostració

**Acord exprés de Meriem:** prioritzar UC004/FAC-009/FAC-037 ordinaris per separat per a la demo 29/12, conservar mateixa edició/curs, mode transitori i flags intactes. Tipus comercial i selecció revalidats, encaminament V7 PACK/GRUP/USOC finançat sense ajustos, responsable només factura sense bloqueig d'ACL de manteniment, link individual I i correu v5 amb un únic document PACK/GRUP acreditat. Emissor absent 503 explícit. 16 Node, 123 marcadors PHP pur, 30 SQLite i 11 PHP lint PASS locals; QA DEV/SMTP/PDF/TPV físics NV. Checkout TPV parcial públic pendent i PACK multiedició sense cobertura a revisar; els casos heterogenis i històrics complexos ajornats no es declaren validats. [Decisió](DEC-UC004-DEMO-2026-12-29-01.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/UC004-DEMO-DEV-2026-12-29.md). NO GO fins proves reals.

## 2026-12-28 · FAC-001 · Transport Workspace i Comvive del perfil migrat

Correcció expressa de Meriem: Secretaria és Workspace, no Comvive; respectar la migració i MailConfig. SUPERADA PARCIALMENT la limitació Comvive-only a FAC-001 manual DEV QA; mateixa política de destinació, gate i transport central per domini, no canvis a constants/gates generals. Evidència SMTP_PROFILE_INVALID ref 75260356f61c808a. [Decisió i proves](./DEC-SIF-FAC001-RECTIFICADES-INCIDENCIES-2026-12-28-01.md#seguiment-real-dev-secretaria-migrada-a-google-workspace-28122026). PHP WASM/Node PASS, SMTP real NV.

## 2026-12-28 · FAC-001 · Correctiva de lectura del perfil SMTP

Evidència real de Meriem: SMTP_PROFILE (referències 264e5afad785fcff i 27bed90e6e8acb4c) després de la correcció QA. Reutilitzar lector WEB existent per consultar el mateix paràmetre vigent de Secretaria, separar diagnòstics, mantenir SMTP QA i mode transitori; cap canvi de flags ni permisos. [Decisió i seguiment](./DEC-SIF-FAC001-RECTIFICADES-INCIDENCIES-2026-12-28-01.md#seguiment-real-dev-perfil-smtp-28122026). PHP WASM i Node PASS localment; BD/SMTP físics NV.

## 2026-12-28 · DEC-INTRA-FAC036-TPV-EXTERN-2026-12-28-01

**Encàrrec de Meriem:** registre de TPV extern sense notificació original. Prova bancària i comercial revisada per l'operador privat PAY; un CURS ordinari inequívoc, CHARGE i arrel originals, ACK WEB, terminal fiscal històric sense duplicar cobraments; [decisió i proves pendents](./DEC-INTRA-FAC036-TPV-EXTERN-2026-12-28-01.md). Migració additiva, cap flag activat, QA física pendent, NO GO operatiu.

## 2026-12-28 · AL-021 · Aplicació de la consulta contextual UC007 al gestor del pagador

**Encàrrec de Meriem:** acabar la implementació i integrar a main. Aplica la decisió vigent [DEC-INTRA-CONSULTA-FACTURES-UC007-2026-12-28-01](./DEC-INTRA-CONSULTA-FACTURES-UC007-2026-12-28-01.md) dins AL-021, conservant DEC-INTRA-PAGADOR-V2-TANCAMENT-2026-12-28-01: propietari UC007 contextual i paginació quan habilitat, alternativa UC042 només quan UC007 no habilitat, cap fallback per denegació; ACL, identitat, classificació no inferida, deute i titularitat intactes. No és una nova regla fiscal ni modifica cap permís. Alternativa descartada: fer dependre la lectura contextual del pagador de UC042 o del cutover de la pàgina completa. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-pagador-uc007-contextual.md). Node PASS (contractes/callbacks), PHP/DEV NV; NO GO operatiu i sense activació ni desplegament.

## 2026-12-28 · DEC-INTRA-PAGADOR-V2-TANCAMENT-2026-12-28-01

**ACORDADA per Meriem:** completar els cinc residus de Gestió del pagador detectats en l'auditoria 28/12. Complementa DEC-INTRA-PAGADOR-V2-PARITAT-2026-12-27-01 i DEC-INTRA-2179-DEUTE-SIMPLE-20261218; conserva mode transitori CURS, IDPAG, cobrament/titularitat, ACL/HMAC, mandats opcionals, QA i flags. READ_LINK també per ROTATE confirmat sense correu (NONE, mail_json NULL), mai enviament pendent/incert ni QA; dades fiscals desades diferenciades de propostes, flags documentals d'origen obligatoris, alta amb extensió canònica sota el mateix resguard. Recuperació només per resguard INTRA exacte o retorn a PENDING abans de cap efecte; correu incert no es reenvia ni s'acredita sense prova del transport. Alternativa descartada: relaxar el guard del PAY, reinventar titularitat, emetre/rectificar factura o duplicar envios/alta. [Evidència i procediment](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-gestio-pagador-tancament-correctiu.md). Node PASS (contractes i callbacks sintètics); PHP/MySQL/HTTP/DEV NV, NO GO operatiu. Sense desplegament ni activació.

## 2026-12-28 · DEC-SIF-FAC001-RECTIFICADES-INCIDENCIES-2026-12-28-01

**ACORDADA per Meriem:** segona fase de recuperació dels cobraments TPV de factures rectificades inequívocs (sostre 335 / 28.562 EUR), correcció d'incidències, main transitori i cap flag. Només CHARGE original verificat, cap devolució inferida; manifest/autorització separats, mateixa idempotència; SMTP QA no relaxat. [Decisió i evidència](./DEC-SIF-FAC001-RECTIFICADES-INCIDENCIES-2026-12-28-01.md). PHP WASM proves pures PASS, hosting/MySQL/SMTP NV.

## 2026-12-27 · DEC-INTRA-LOGIN-RETRY-2026-12-27-01 — Correctiva de reintents i sessió DEV

**ACORDADA per objectiu per Meriem:** corregir login i autenticació general, integrar main en mode transitori, cap flag. Cinc denegacions/900 s preservades, no carregar pressupost en errors tècnics, preservar principal durant 503 sense autoritzar request; fase exacta i 401/503 de Consulta alumne. [Decisió, evidència i FTP pendent](./DEC-INTRA-LOGIN-RETRY-2026-12-27-01.md). PHP WASM 28 checks PASS; hosting NV. No canvi de credencial, allowlist, ACL ni bootstrap pinat.

## 2026-12-27 · FAC-001 · cron físic i optimització

**Acordada per Meriem:** substituir execució cron URL reescrita per PHP físic, optimitzar pendents, integrar main mode transitori cap flag. [DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01](./DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01.md). Preview real 1.519; primer lot manual 25 confirmats, 1.494 restants; manifest privat verificat per hash i recheck natiu. PHP WASM proves pures PASS, Apache/cron i rendiment nou NV.

## 2026-12-27 · FAC-044 · correcció SQL phpMyAdmin #1267/#1172

**ACORDADA per Meriem:** integrar la correcció del preparador DEV amb main sense flags ni simulacions. Schema de metadades explícit, col·lació de sessió i comparacions de text, resolució escalar exacta amb cardinalitat i locks sense SELECT INTO ni LIMIT 1. [Decisió i evidència](./DEC-INTRA-FAC044-QA-OPERATIVA-2026-12-27-01.md#seguiment-errors-reals-phpmyadmin-12671172). Prova estàtica PASS; reexecució física DEV NV; cap canvi funcional de runtime.

## 2026-12-27 · DEC-INTRA-PAGADOR-V2-PARITAT-2026-12-27-01

**ACORDADA per Meriem:** recuperar exclusivament Gestió del pagador segons Consulta-alumne-Pagador-v2.html, amb shell comú, propietaris reals i mode transitori; integrar el codi amb main sense flags ni sobreescriure altres apartats. Complementa DEC-INTRA-2179-PAGADOR-V2-20261214 i DEC-INTRA-2179-DEUTE-SIMPLE-20261218, sense nova regla fiscal ni mandat. Les simulacions de la maqueta no entren al runtime; la interfície mostra la cobertura real WEB/SIF i els documents amb ACL, i les rectificatives es tramiten al propietari fiscal. Preservar diners, IDPAG, resguards, OTP i responsabilitat del pendent; reutilitzar el directori real i llegir l'enllaç vigent pel propietari PAY. Alternativa descartada: copiar dades/OTP ficticis o escriure des d'aquest gestor sobre factures emeses. [Evidència, abast i pendents](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-gestio-pagador-html-paritat.md). Node PASS (contractes locals); PHP/DOM/DEV NV, NO GO operatiu. Cap desplegament ni activació.

## 2026-12-27 · FAC-001 · error de col·lació en previsualització real

[DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01](./DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01.md): consulta DEV real 1267, zero commits; col·lació explícita de comparacions i sessió del recuperador, cap ALTER ni canvi d'autorització. Proves pures PASS, MySQL/preview real pendent, cap flag.

## 2026-12-27 · DEC-UC004-MULTILINIA-TERMINALS-2026-12-27-01

**ACORDADA per Meriem:** connectar terminals de factura, projecció WEB, rectificatives i devolucions de línies lliures en mode transitori sense activar flags. Candidata DEV, bloqueig irreversible V7 conservat fins a completar vies per matrícula i especialistes; proves físiques NV. [Decisió](./DEC-UC004-MULTILINIA-TERMINALS-2026-12-27-01.md).

## 2026-12-27 · DEC-INTRA-FAC044-QA-OPERATIVA-2026-12-27-01

**ACORDADA per Meriem:** preparar casos operatius DEV, mode transitori, sense flags ni simulacions. 24 matrícules impagades amb IDPAG natural i matriu de 13 especialistes; només productors natius poden acreditar cobraments/casos/retorns; cap grant, ACK ni prova fabricada. [Decisió](./DEC-INTRA-FAC044-QA-OPERATIVA-2026-12-27-01.md). Prova estàtica PASS; MySQL/HTTP/alta DEV NV.

## 2026-12-27 · FAC-001 · correcció accés GESTIÓ sense grants

**Confirmat per Meriem:** no pot ampliar permisos. Preview DEV real ha fallat amb 1142 i zero commits. [DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01](./DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01.md): reutilitzar lector SIF_LEGACY_HISTORY_DB_* READ ONLY amb connexió separada, no cross-schema ni flags. Finestra manteniment obligatòria i recheck abans del commit; PHP WASM proves pures PASS, nova execució real NV.

## 2026-12-27 · DEC-INTRA-FAC044-MODAL-QA-2026-12-27-01

**ACORDADA per Meriem:** corregir el modal de devolucions i consulta individual UC007/UC080; separar expedients QA de lectura dels casos operatius natius. ACL, gates i evidència intactes; diagnòstic SELECT i guia DEV, cap flag ni simulació. [Decisió](./DEC-INTRA-FAC044-MODAL-QA-2026-12-27-01.md). Proves focals locals; hosting NV.

## 2026-12-27 · DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01

**ACORDADA per Meriem:** recuperar TPV històric sense duplicats ni noves factures, mode transitori, i adaptar al cron només URL del hosting, integrar main sense flags. Importador canònic DEV amb previsualització, autorització FTP privada puntual, HTTPS token de camí, continuació només sobre el manifest restant aprovat; sostre 1.519 / 130.148,52 EUR, 339 casos fora. [Decisió](./DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01.md). PHP WASM proves pures PASS, Apache/HTTP/MySQL/hosting NV, cap execució ni activació.

## 2026-12-27 · DEC-UC006-FAC044-COMPTE-COMPARTIT-2026-12-27-01

**ACORDADA per Meriem:** compte compartit central DEV per a UC006 i FAC044, inclòs WEB/Moodle i PAY natiu sota els propietaris autoritzats, sense ampliar l'excepció a PRE/PROD ni altres rutes. SUPERADA PARCIALMENT la separació de comptes anterior d'aquests propietaris; cobertura, ACL, gates, evidència i locks intactes. CUR010: retirar nota recomptes i diagnòstic de configuració desament. [Decisió](./DEC-UC006-FAC044-COMPTE-COMPARTIT-2026-12-27-01.md). Proves locals, hosting NV, cap flag ni simulació.

## 2026-12-27 · DEC-INTRA-FAC001-COLORS-2026-12-27-01 — Colors accions TPV

**ACORDADA per Meriem:** quatre colors diferenciats sense cercle; gris per deshabilitades; cap nou bloc de migració a l'analitzador. [Decisió](./DEC-INTRA-FAC001-COLORS-2026-12-27-01.md). Node PASS; visual i hosting NV; cap flag.

## 2026-12-27 · DEC-INTRA-FAC044-BLOQUEJOS-DEV-2026-12-27-01

**ACORDADA per Meriem:** corregir bloquejos de codi FAC-044/UC028 abans de DEV i integrar main en mode transitori, cap flag i cap simulació. Closure PAY, DDL UC116 compatible sense reescriure el ledger, conservació només amb propietari natiu. [Decisió i evidència](./DEC-INTRA-FAC044-BLOQUEJOS-DEV-2026-12-27-01.md). Entorns NV.

## 2026-12-27 · DEC-FAC044-GRAF-ARRELS-REDEMPCIO-2026-12-27-01

**ACORDADA per Meriem:** completar implementació transitòria i integrar main sense activar flags. Entrada aliena acreditada, límits WEB/F1 separats, redempció UC028 completada i adaptadors natius UC071 configurables en filesystem compartit; reconciliació amb rectificatives/redempcions de main. [Decisió i evidència](./DEC-FAC044-GRAF-ARRELS-REDEMPCIO-2026-12-27-01.md). Proves focals PASS; suite general 62/82 PASS, 20 errors comuns a base, QA física NV; NO GO.

## 2026-12-27 · DEC-FAC044-UC071-PREPARACIO-ACK-GRAF-2026-12-27-01

**ACORDADA per Meriem:** completar la preparació i l'ACK acadèmic UC071 i els grafs monetaris històrics en mode transitori, integrar a main i no activar flags. [Decisió i evidència](./DEC-FAC044-UC071-PREPARACIO-ACK-GRAF-2026-12-27-01.md). Paquets independents, destí staged protegit i desbloqueig després de l'ACK SIF compromès; compensacions i scopes fiscals natius. Lint i suites locals PASS; QA física NV, **NO GO**.

## 2026-12-27 · DEC-CUR010-COMPTE-COMPARTIT-2026-12-27-01

**ACORDADA per Meriem:** compte MySQL compartit de Comvive; CUR010 DEV reutilitza el bundle del runtime PAY i el WEB d'INTRA sense duplicar credencials, sense importar flags PAY, amb sessions independents i gates intactes. SUPERADA PARCIALMENT DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01 en la separació de comptes CUR010. Sense simulacions, grants ni activació. [Decisió i configuració](DEC-CUR010-COMPTE-COMPARTIT-2026-12-27-01.md). Tres suites offline PASS; MySQL/HTTP/hosting NV.

## 2026-12-27 · DEC-INTRA-UC004-CONTACT-PREVIEW-2026-12-27-01 — Contacte puntual i previsualització

**ACORDADA per Meriem:** contacte de lliurament només per factura, V6 signada i congelada, desament mestre opcional; transport DEV i preparació preview independents del PDF, correlació INTRA/PAY i claus PAY ignorades. Cap canvi de flags, gates ni dades reals. [Decisió i evidència](./DEC-INTRA-UC004-CONTACT-PREVIEW-2026-12-27-01.md). Proves locals PASS; QA física NV.

## 2026-12-26 · DEC-INTRA-FAC044-USOC-ENTITY-TERMINAL-2026-12-26 — Terminal de devolució quota USOC entitat

**ACORDADA per Meriem:** decisió econòmica i fiscal separades, UC074/UC005 i rebut UC028 signat, sense saldo d'alumne ni activació de flags. [Decisió i evidència](./DEC-INTRA-FAC044-USOC-ENTITY-TERMINAL-2026-12-26.md). 20 comprovacions locals PASS; QA física NV.

## 2026-12-26 · DEC-INTRA-AL005-GESTIO-NOTES-2026-12-26-01 — Observacions generals a GESTIÓ

**ACORDADA per Meriem:** `aobservacions` és a `gestio_dev`; corregir el propietari de lectura i escriptura de Consulta alumne DEV. WEB continua acreditant DNI, GESTIÓ conserva notes, escriptor dedicat i ACL/CSRF intactes. La taula de projecció acadèmica absent té DDL manual preexistent; no s'executa ni es canvien flags. [Decisió i preparació](./DEC-INTRA-AL005-GESTIO-NOTES-2026-12-26-01.md). Codi candidat, QA física NV.

## 2026-12-26 · DEC-INTRA-FAC001-HISTORIC-INCIDENCIES-2026-12-26-01 — Històrics TPV i incidències

**ACORDADA per Meriem:** diferenciar migració acreditada, només GESTIÓ i coincidència probable; modals adaptables i referències vigents a la sessió/anàlisi, mantenir SMTP i flags. [Decisió i evidència](./DEC-INTRA-FAC001-HISTORIC-INCIDENCIES-2026-12-26-01.md). Tests locals PASS; hosting NV.

## 2026-12-25 · DEC-INTRA-GESTIO-PRE-PROD-2026-12-25-01 — Connexió històrica GESTIÓ a PRE i PROD

**ACORDADA expressament per Meriem:** completar codi GESTIÓ PRE/PROD i integrar main en mode transitori, cap flag. PROD `gestio.factures` confirmat pel catàleg; PRE selector privat del destí aïllat, encara no acreditat físicament. Lectura independent, esquema real, sessió read-only, relació històrica UC007 a GESTIÓ, WEB inscripcions intacte. 61 proves noves offline i regressions PASS. Sense desplegament, migracions ni aprovació de pins. [Decisió i runtime](./DEC-INTRA-GESTIO-PRE-PROD-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-MOODLE-DEPENDENCIA-OPCIONAL-2026-12-25-01 — Moodle només quan és necessari acadèmicament

**ACORDADA per Meriem:** consulta de campus independent de la fitxa econòmica; connexió USOC a demanda per retirada real, mantenint controls i flags. [Decisió](./DEC-INTRA-MOODLE-DEPENDENCIA-OPCIONAL-2026-12-25-01.md). Node parcial PASS; QA física NV.

## 2026-12-25 · DEC-INTRA-2023-MOODLE-INDEPENDENT-PAY-2026-12-25-01 — Moodle independent del circuit econòmic i fiscal

**ACORDADA per Meriem:** correu Moodle independent; retirar revisió manual, dependència i bloqueig PAY de campus. Només canvi del destinatari efectiu CURS sense pagador autoritzat rota l'autenticació vinculada. PACK/GRUP i pagador explícit preservats; segells anteriors PENDING validen projecció local sense requisit campus, no es ressusciten OTP invalidats. Sense flags ni desplegament; QA física NV. [Decisió](DEC-INTRA-2023-MOODLE-INDEPENDENT-PAY-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-PDF-V2-2026-12-25-01 — Mostra A4 vinculada i rectificativa

**ACORDADA per Meriem:** motor PDF compartit, tipus i imports de la proposta fiscal, identificació de mostra no emesa; recuperació de l'origen del correu sense tocar la plantilla. Mode transitori, cap flag. [Decisió i evidència](./DEC-INTRA-FACTURA-MANUAL-PDF-V2-2026-12-25-01.md). Hosting NV.

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-UX-A-2026-12-25-01 — Pestanyes, cobrament contextual i mostra A4

**ACORDADA per Meriem:** proposta A, recuperació contextual, derivació de factura prèvia, comprovacions WEB/PAY, mostra A4 no fiscal i visualització correu/resultat. Cap flag ni canvi de plantilla efectiva. [Decisió i límits](./DEC-INTRA-FACTURA-MANUAL-UX-A-2026-12-25-01.md). QA hosting NV.

## 2026-12-25 · DEC-INTRA-CONSULTA-V12-CERCA-2026-12-25-01 — Cerca i província de Consulta alumne

**ACORDADA per Meriem:** retirar capçalera duplicada, colors #486aa9/#f0f8ff, header de cerca com Generar factures, Telèfon bàsic i Nom avançat, catàleg WEB de província i correcció de dependències. Mode transitori, cap flag; 12 suites Node i contractes PHP WASM no-DB PASS; hosting NV. [Decisió i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-25-consulta-alumne-cerca-provincia-transport.md).

## 2026-12-25 · DEC-INTRA-FAC001-PARITAT-AVIS-SMTP-2026-12-25-01 — Analitzador TPV: paritat, avís i SMTP QA

**Petició de Meriem:** vuit correccions visuals i funcionals. Capçalera UC004, filtres amples, icones lliures, detalls agrupats; cobrament SIF confirmat amb assignació completa però callback no validat es mostra registrat amb avís, no absència ni discrepància d'import. Handoff segur mantingut. SUPERADA PARCIALMENT la barrera legacy d'incidències per política QA exclusiva amb mateix runtime gate, sense activar cap flag; SMTP general intacte. PHP WASM/Node/SQLite PASS offline; visual/HTTP/MySQL/SMTP/FTP NV. [Decisió](./DEC-INTRA-FAC001-PARITAT-AVIS-SMTP-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-2023-IDENTITAT-MOODLE-LEGACY-2026-12-25-01 — Preservar arquitectura Moodle original

**ACORDADA per Meriem:** retirar el plugin candidat #2310 i mantenir els dos connectors legacy per lectura. Els editors originals només escriuen WEB; la discrepància del campus es resol separadament. PENDING es conserva fins a la verificació del compte i confirmació explícita de l'operador; no acreditar invalidació automàtica de sessions/MUC. MyISAM READ, PAY, immutabilitat i gates intactes. [Decisió](DEC-INTRA-2023-IDENTITAT-MOODLE-LEGACY-2026-12-25-01.md). QA física NV; cap flag activat.

## 2026-12-25 · DEC-INTRA-FAC001-INCIDENCIES-2026-12-25-01 — Comunicar incidències TPV

**ACORDADA per Meriem:** quarta icona per qualsevol registre, avís manual a Suport Informàtic via política SMTP DEV QA existent, snapshot de sessió i confirmació, sense escriptures fiscals ni flags. PHP WASM/Node PASS offline; correu real bloquejat amb MailConfig OFF, SMTP/HTTP/MySQL/visual/FTP NV. [Decisió](./DEC-INTRA-FAC001-INCIDENCIES-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-SIS-PASSOS-2026-12-25-01 — Separació del cobrament i factura, comprovació bancària i previsualització

**ACORDADA per Meriem:** sis passos, comprovació exacta de banc read-only, previsualització PrisMa, diagnòstic WEB de comptes separats i transport DEV canònic. Sense canvi fiscal, flags ni desplegament. PHP WASM i Node PASS offline; hosting NV. [Decisió](./DEC-INTRA-FACTURA-MANUAL-SIS-PASSOS-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FAC001-FACTURA-MANUAL-HANDOFF-2026-12-25-01 — Accions per moviment i factura manual

**ACORDADA per Meriem:** tres icones, detalls i traspàs de context de cobrament i matrícula candidata amb sessió i ACL; només absència confirmada a ambdues fonts, evidència fiscal i gates intactes. PHP WASM/Node PASS offline, QA HTTP/MySQL/visual i desplegament NV. [Decisió](./DEC-INTRA-FAC001-FACTURA-MANUAL-HANDOFF-2026-12-25-01.md).

## 2026-12-25 · DEC-UC004-CERCA-PREFIX-2026-12-25-01 — Cerca UC004 per prefix i càrrega estable

**Petició de Meriem:** recuperar resultats amb cerca parcial i evitar desplaçar el formulari mentre cerca. SELECT preparat amb prefix literal validat, filtre fiscal/ACL/gates intactes; indicador local reservat. Node 11/11, PHP WASM 12/12 i lint PASS; QA DEV/FTP NV. [Decisió](./DEC-UC004-CERCA-PREFIX-2026-12-25-01.md).

## 2026-12-25 · DEC-UC004-UX-PARITAT-2026-12-25-01 — Paritat visual UC004

**Petició expressa de Meriem:** recuperar la qualitat visual original i unificar amb l'estil nou comú. CSS confinat, capçaleres blaves, cerca ampla, taules i dades agrupades; ACL, contracte fiscal i gates intactes. Node 9/9 i lint PHP WASM PASS; QA visual DEV/HTTP/MySQL/FTP NV. [Decisió](./DEC-UC004-UX-PARITAT-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FAC001-RUNTIME-INSPECTION-2026-12-25-01 — Aïllament de la consulta TPV

**ACORDADA per Meriem:** corregir bloquejos de codi d'accés al SIF, transitori sense flags. Consulta DEV independent de la inicialització de les altres URLs; HMAC i replay provats amb autenticador real/SQLite, diagnòstic auth/journal/schema, HTTP final. [Decisió i evidència](./DEC-INTRA-FAC001-RUNTIME-INSPECTION-2026-12-25-01.md). Hosting/MySQL/HTTP NV; cap desplegament.

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-CONTACTES-2026-12-25-01 — Observacions i responsables de factura manual

**ACORDADA per Meriem:** observacions de cobrament bancari nou a NOTES canònic, contactes complementaris per entitat sense substituir principal, recuperació i diagnòstic de gates; cap flag. PHP WASM i Node PASS sense BD, migració DEV/grants/HTTP/FTP/visual NV. [Decisió](./DEC-INTRA-FACTURA-MANUAL-CONTACTES-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FAC001-UX-OPERATIVA-2026-12-25-01 — Analitzador TPV orientat a Secretaria

**ACORDADA per Meriem:** simplificar estètica i filtres per a usuaris no tècnics. Resultat operatiu únic, sis targetes, set columnes, detalls tècnics desplegables, cobertura incompleta separada d'absència. [Decisió i proves](./DEC-INTRA-FAC001-UX-OPERATIVA-2026-12-25-01.md). Node PASS (DOM sintètic); visual/HTTP/MySQL/PHP NV; cap flag ni desplegament.

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-EDITOR-2026-12-25-01 — Editor de factura manual i diagnòstic de cerca

**ACORDADA per Meriem:** recuperar cobrament i línies segons captures, corregir cerca/recuperació i ajustar previsualització. Autorització FULL read-only separada de les consultes de mètodes; sense gates nous ni activació. PHP WASM i Node PASS offline, navegador/HTTP/MySQL/FTP NV. [Decisió](DEC-INTRA-FACTURA-MANUAL-EDITOR-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FAC001-DIAGNOSTIC-TAULA-2026-12-25-01 — Incidència SIF i llegibilitat FAC-001

**ACORDADA per Meriem:** retirar «Mode de treball», explicar pas a factura manual i recuperar taula/scroll ps; diagnosticar SIF incomplet sense inferir absència. Ruta PAY-DEV canònica, errors segurs amb referència, amplades i header fix. [Decisió, límits i proves](./DEC-INTRA-FAC001-DIAGNOSTIC-TAULA-2026-12-25-01.md). PHP WASM/Node/SQLite PASS; hosting/visual NV. Cap flag ni desplegament.

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-TERMINALS-2026-12-25-01 — Terminals especialistes de factura manual

**ACORDADA expressament per Meriem:** connectar terminals REGAL i USOC, previsualització fiscal, correu i recuperació, integrar main en mode transitori sense activar flags. USOC entitat connectada a propietaris natius sota gates OFF; REGAL previsualització i recuperació de tasca TPV original qualificada. Transferència directa REGAL i rearmament de cua USOC pendents; QA física NV. [Decisió i proves](./DEC-INTRA-FACTURA-MANUAL-TERMINALS-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-CONNECTIONS-VENDOR-2026-12-25-01 — Connexions MySQL i dependències Google/PHPMailer

**ACORDADA expressament per Meriem:** auditar connexions i dependències, corregir codi, main en transitori, cap flag. MySQLi amb validació/charset/cleanup, grups secrets atòmics, PDO i UC130 sense contrasenyes buides, loader privat i renovació OAuth. 14 comprovacions noves offline i regressions PASS; hosting/MySQL/OAuth/SMTP/HTTP NV. [Decisió i evidència](./DEC-INTRA-CONNECTIONS-VENDOR-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-GATEWAY-RUNTIME-LOAD-2026-12-25-01 — Runtime abans dels gates i diagnòstic de càrrega

**ACORDADA expressament per Meriem:** auditar i corregir bloquejos de càrrega d’apartats, integrar main, mode transitori i cap flag. Gateway carrega INI privat després de validar frontera; fitxer relatiu estable, pins d’identitat canònics, dependències UC130 i diagnòstic en 27 pantalles. PHP WASM i fixtures PASS: 94 gateways de pàgina, 176 AJAX, 96 variants de ruta, 14 proves runtime/diagnòstic, 8 pins, regressions de sessió i allowlist. HTTP/MySQL/FTP NV. [Decisió i evidència](./DEC-INTRA-GATEWAY-RUNTIME-LOAD-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-ESPECIALISTES-2026-12-25-01 — Cerca positiva i lectura especialista

**ACORDADA expressament per Meriem:** completar cerca positiva per número i REGALA, àmbits REGAL i USOC, integrar main en transitori sense activar flags. UC007 i UUID original, REGALA exacte sense enviar codi, USOC entitat diferenciada; FULL i lectura especialitzada; el terminal econòmic natiu especialista no queda habilitat. [Decisió i evidència](./DEC-INTRA-FACTURA-MANUAL-ESPECIALISTES-2026-12-25-01.md). PHP WASM/Node/SQLite PASS; MySQL/HTTP/FTP NV.

## 2026-12-25 · DEC-INTRA-COMMON-BROWSER-AUTH-2026-12-25-01 — Autenticació DEV comuna d'Inici i apartats

**ACORDADA expressament per Meriem:** autenticació comuna, correcció del cwd/session storage i col·lisió de variables, 28 AJAX de comunicats i context de lectura, UC130 canònic; integrar main en transitori, cap flag. PHP WASM 24 + UC007 19 + FAC044 16 comprovacions PASS; ACL i intake PASS; hosting/HTTP/MySQL NV. Pins de release no aprovats ni canviats. [Decisió i evidència](./DEC-INTRA-COMMON-BROWSER-AUTH-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-V10-2026-12-25-01 — Paritat de factura manual V10

**ACORDADA expressament per Meriem:** recuperar interacció de la maqueta, integrar main, mode transitori, cap flag. Cerca per correu exacte, selecció i passos comuns, controls de cobrament i previsualització vinculada/rectificativa, correcció ownership del statement de lectura; gates intactes. [Decisió, límits i proves](./DEC-INTRA-FACTURA-MANUAL-V10-2026-12-25-01.md). Node i PHP 8.5 WASM fixture PASS; render/HTTP/MySQL/FTP NV.

## 2026-12-25 · DEC-UC004-SHELL-2026-12-25-01 — Cinc endpoints i shell UC004

**ACORDADA expressament per Meriem:** corregir inclusions després del bootstrap de sessió, migrar a shell compartit, adaptar modals i estils, integrar main en transitori sense activar flags. Node 8/8 PASS i PHP WASM lint PASS; QA HTTP/MySQL/FTP NV. [Decisió i proves](./DEC-UC004-SHELL-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-FAC001-SIF-CONSULTA-UNICA-2026-12-25-01 — FAC-001 consulta econòmica única

**ACORDADA per Meriem:** consulta de SIF i GESTIÓ amb Analitzar fitxer, sense botó ni comandament RECONCILE a FAC-001. **SUPERADA** la separació anterior de FAC-001; UC-086 durable independent intacta. HMAC/rol i ACL READ, snapshot de consulta DEV i classificació sense absències falses. Cap flag, DDL, escriptura fiscal/econòmica ni desplegament. [Decisió, contracte i proves](./DEC-INTRA-FAC001-SIF-CONSULTA-UNICA-2026-12-25-01.md). PHP WASM/Node/SQLite fixture PASS; MySQL/HTTP/FTP NV.

## 2026-12-25 · DEC-INTRA-FAC044-SHARED-SESSION-2026-12-25-01 — Autenticació FAC044 comuna amb Inici DEV

**ACORDADA expressament per Meriem:** corregir autenticació de Gestió de devolucions després de confirmar Inici funcional i cookie DEV existent, integrar main, mode transitori, cap flag. Cwd public/ com Inici, mateix scope/validació de compte i credencial, ACL/CSRF/HMAC/gates intactes; nom operador de la fila acreditada. [Decisió i proves](./DEC-INTRA-FAC044-SHARED-SESSION-2026-12-25-01.md). PHP WASM fixture 17 comprovacions PASS; QA del hosting NV.

## 2026-12-25 · DEC-INTRA-FACTURA-MANUAL-ACCESS-2026-12-25-01 — Càrrega i diagnòstic factura manual

**ACORDADA expressament per Meriem:** corregir la pantalla i integrar amb main, mode transitori i sense activar cap flag. Revalidació 401/503, preflight de fitxers i diagnòstic segur per fases amb referència, HTML DEV i JSON bootstrap; ACL VIEW+EDIT, HMAC, CSRF i gates inalterats. [Decisió i límits](./DEC-INTRA-FACTURA-MANUAL-ACCESS-2026-12-25-01.md) · [Guia](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-FACTURA-MANUAL-DIAGNOSTIC-2026-12-25.md). Node estàtic PASS; PHP/HTTP/MySQL/FTP NV; causa original de hosting pendent.

## 2026-12-25 · DEC-INTRA-FAC001-UX-PARITAT-2026-12-25-01 — UX i paritat de l'analitzador TPV

**ACORDADA expressament per Meriem:** millores d'ús, comparació amb original i integració main en transitori, cap flag. Paginació 25/50/100, filtres i cerca, incidències, enllaços de consulta, fallback històric NULL/0, diagnòstic SIF explícit i gates inalterats. [Decisió i límits](./DEC-INTRA-FAC001-UX-PARITAT-2026-12-25-01.md). Node PASS; PHP/MySQL/HTTP/visual NV. Cap desplegament.

## 2026-12-25 · DEC-INTRA-FAC001-GESTIO-2026-12-25-01 — Connexió històrica TPV a GESTIÓ

**ACORDADA expressament per Meriem:** corregir i integrar FAC-001 perquè utilitzi `ConnexioGestio` sobre `gestio_dev.factures`, confirmada per inventari de les sis columnes. Només la lectura pròpia de l’analitzador, sense fallback WEB ni mutacions, ACL/CSRF i gate de conciliació intactes. Etiquetes GESTIÓ històrica; contracte JSON intacte. [Decisió i runtime](./DEC-INTRA-FAC001-GESTIO-2026-12-25-01.md). Node estàtic/simulat PASS; PHP/MySQL/HTTP/FTP NV. Mode transitori, cap activació.

## 2026-12-25 · DEC-INTRA-FAC044-ACCESS-DIAGNOSTIC-2026-12-25-01 — Diagnòstic de bloqueig FAC044

**ACORDADA expressament per Meriem:** revisar i corregir l'accés a Gestió de devolucions, afegir diagnòstic real i integrar, mode transitori, cap flag activat. ACL exacta en una lectura, diagnòstic segur de sessió/ACL/PAY, preservació del fail-closed, DDL i permisos intactes. [Decisió](./DEC-INTRA-FAC044-ACCESS-DIAGNOSTIC-2026-12-25-01.md) · [Guia DEV](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-FAC044-DIAGNOSTIC-2026-12-25.md). PHP WASM local PASS; causa concreta del hosting i QA/FTP NV.

## 2026-12-25 · DEC-CUR010-DESAMENT-TRANSITORI-2026-12-25-01 — Connexió de desament preparada

**ACORDADA expressament per Meriem:** completar i integrar el circuit de desament i enviament, mantenint el mode transitori i sense activar cap flag. S'integra la frontera HTTP amb gate OFF i factory privada qualificada pendent; no equival a autorització operativa ni a qualificació dels propietaris. [Decisió i límits](DEC-CUR010-DESAMENT-TRANSITORI-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-CONNEXIONS-RUNTIME-2026-12-25-01 — Connexions legacy per entorn amb compatibilitat privada

**ACORDADA expressament per Meriem** («implementa-ho per totes les connexions i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag»). Els connectors legacy WEB i Moodle actual/antic d'INTRANET accepten grups complets de variables de procés o runtime-secrets.ini, amb fallback a l'anterior PHP privat únicament si no hi ha cap variable del grup. No barrejar comptes ni inferir destinacions: WEB i Moodle es validen per entorn, els lectors i perfils dedicats existents romanen independents, els guards/pins i gates inalterats. No habilita mutacions, dades ni privilegis. Complementa la correcció 25/12 de dependències i allowlist. [Contracte, paràmetres i migracions condicionals FAC044](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONNEXIONS-RUNTIME-2026-12-25.md). Implementació candidata, proves PHP preparades, QA/DDL/FTP NV.

## 2026-12-25 · DEC-INTRA-DEV-RELEASE-2026-12-25-01 — Admissió opt-in DEV de factura manual vinculada

**ACORDADA expressament per Meriem:** resoldre els bloquejos de release DEV i integrar amb main, mode transitori, sense activar cap flag. Porta mestra PAY absent/OFF, dependències i ACL/HMAC/cobertura/fence preservats, entrada Passar pagaments amb ACL pròpia cap al workspace canònic, escriptors antics bloquejats. SUPERADA PARCIALMENT la porta 503 incondicional de l'entrada i terminals vinculats DEV; PRE/PROD i normes fiscals no es modifiquen. Proves Node estàtiques PASS; PHP/QA físics NV. [Decisió](DEC-INTRA-DEV-RELEASE-2026-12-25-01.md) · [Guia per runtime](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-RELEASE-FLAGS-2026-12-25.md).

---

## 2026-12-25 · DEC-INTRA-FAC044-EDICIO-LLISTAT-2026-12-25-01 — Edició del curs al llistat de devolucions

**ACORDADA expressament per Meriem** (petició de mostrar l'edició a Expedients oberts). FAC-044/V5: presentar el mes i l'any de l'edició històrica a partir de la clau d'anul·lació o el codi complet ANY+CURS+MES, sense modificar dades ni autoritzar operacions. Mateix renderer als altres filtres; cerca per MM/AAAA i valor no disponible si no és identificable. [Decisió i evidència](DEC-INTRA-FAC044-EDICIO-LLISTAT-2026-12-25-01.md). Complementa DEC-INTRA-2178-V5-2026-12-12-01; no supera cap regla econòmica/fiscal. Controls OFF, QA i desplegament NV.

---

## 2026-12-21 · DEC-CUR010-INTEGRACIO-2026-12-21-01 — Integració de lectura i interfície CUR-010/CUR-002

**ACORDADA expressament per Meriem:** conciliar la branca CUR-010 amb main i fusionar si és coherent; mode transitori, escriptures bloquejades, sense activació ni desplegament. 402/18 commits divergents, conciliació 3-way, blocatge del mutador legacy i proves PHP 8.5 WASM/Node locals. GO de codi, NO GO operatiu; QA real NV. [Decisió](DEC-CUR010-INTEGRACIO-2026-12-21-01.md).

## 2026-12-15 · DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 — Arquitectura comuna i modularització

**ACORDADA expressament per Meriem el 15/12:** conservar shell, sessió, ACL, Intranet.php i mostrarMain.php en allowlist, permetent serveis especialitzats; sense duplicar regles ni reactivar mutacions legacy. Document original de #2196 incorporat selectivament amb la integració CUR-010. [Decisió](DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01.md).

---

## 2026-12-21 · Reconciliació PR #1954 amb main — mode transitori

**Encàrrec explícit de Meriem (21/12/2026):** reconciliar amb el main actual i continuar el desenvolupament transitori, sense activar Passar pagaments. [Acta tècnica, proves i pendents](../../documentacio/04-casos-us/FACTURA-MANUAL/2026-12-21-reconciliacio-main-mode-transitori.md). Es conserven les decisions vigents, els 503 i els gates; la reconciliació no implica autorització de desplegament ni qualificació fiscal.

## 2026-12-21 · DEC-INTRA-FACTURA-MANUAL-2026-12-21-02 — Revisió factura manual i paritat visual

**ACORD FUNCIONAL DE MERIEM (21/12/2026); IMPLEMENTACIÓ PARCIAL EN PR #1954, SENSE ACTIVACIÓ.** Vegeu [decisió i límits de l'increment](DEC-INTRA-FACTURA-MANUAL-2026-12-21-02.md): tres situacions de cobrament, selector i bloqueig de duplicitats, aparença comuna d'Intranet i visualització Concepte | Import. La consulta és de només lectura; cap resta esdevé disponibilitat sense acreditació autoritativa. Prova PHP i reconciliació amb main pendents.

## 2026-12-21 · DEC-PAY-INTEGRACIO-2214-2026-12-21-02 — Integració de la PR #2214 amb QA real pendent

## 2026-12-21 · DEC-UC004-INTEGRACIO-2026-12-21-01 — Consolidació prèvia a la revisió funcional

**ACORDADA expressament per Meriem:** integrar el front UC004/069 amb main abans de revisar modificacions conjuntament. Conciliació #1143/#1436; #1125 ja integra fonts UC069. Mode transitori, sense activar gates ni desplegar; #1982 obert, factura manual #1954 front independent. [Decisió](DEC-UC004-INTEGRACIO-2026-12-21-01.md). [Dossier](../../documentacio/04-casos-us/UC-004/2026-12-21-integracio-1143-1436.md).


**ACORDADA expressament per Meriem:** executar les proves disponibles i integrar la correcció a main tot i no disposar de l'entorn real. **SUPERADA PARCIALMENT** DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01 només pel criteri de fusió; TALLER ajornat, mode transitori, sense gestor ni motor compartit. 17/17 Node, quatre suites addicionals PASS, sis suites amb fallades preexistents a main, gate PACK complet NV; PHP/MySQL/HTTP/SMTP/Redsys NV. No desplegar ni activar flags. [Decisió](DEC-PAY-INTEGRACIO-2214-2026-12-21-02.md).

---

## 2026-12-21 · DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01 — Ajornament TALLER en la migració PAY/OTP

**ACORDADA expressament per Meriem:** TALLER queda ajornat; acabar la resta en mode transitori. **SUPERADA PARCIALMENT** DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 pel nou circuit TALLER. Candidata #2214: pantalla FAC-021 agrupada amb ACL/CSRF/HMAC/CAS i expiració immutable; sense canvis de pagador, motor econòmic ni activació. [Decisió](DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01.md).

---

## 2026-12-20 · DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 — Nous enllaços PAY i recuperació OTP sense any

**ACORDADA expressament per Meriem:** nova emissió amb el circuit nou, recuperar IDPAG d'URL antigues quan procedeixi, revalidar i redirigir sense nova matrícula; mode transitori, sense gestor del pagador ni motor compartit de diners, sense Actions. Candidata: ci2 CURS, gp3 inicial i gp4 substituït PACK/GRUP, ti2 TALLER DEV sandbox (PRE pendent); claus separades i recuperació de retirada només per allowlist explícita; OTP, revocació, CAS agrupat i prova d'accés PAY abans dels propietaris Redsys CURS/PACK/GRUP. **SUPERADA PARCIALMENT** DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01 pel format V1/gp2 de nova emissió en circuit transitori; es conserva la ruta directa agrupada. [Decisió i límits](DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01.md). Sense merge ni desplegament; QA PHP/MySQL/HTTP/SMTP/Redsys pendent.

---

## 2026-12-11 · DEC-QUALITAT-VALIDACIO-LOCAL-SENSE-ACTIONS-2026-12-11-01 — Validació local sense dependència de GitHub Actions

**ACORDADA expressament per Meriem:** no consultar Actions ni usar-ne els resultats com a criteri de validació o bloqueig; prioritzar proves locals i revisió, mantenir QA d'entorn i activació separades. No es modifiquen workflows/proteccions. [Decisió](DEC-QUALITAT-VALIDACIO-LOCAL-SENSE-ACTIONS-2026-12-11-01.md).

---

## 2026-12-14 · DEC-INTRA-CUR026-2026-12-14-01 — Recuperació d'informes Educació

**ACORDADA expressament per Meriem el 14/12/2026:** importar el necessari a main i adaptar-ho al nou entorn. Abast CUR-026; conservar la lògica acadèmica, sense reactivar el dispatcher legacy ni cap motor fiscal. La recuperació no autoritza desplegament ni conversió de motors MySQL. Criteris històrics (2021, més de 20 dies, agrupació GTAF i TXT) preservats; conciliació física de dates/aules i activació d'escriptura pendents de verificació. [Contracte, procedència i límits](../../intranet/tools/education-reports/README.md).

## 2026-12-11 · DEC-SIF-PANELL-RECUPERACIO-PAGAMENTS-2026-12-11-01 — Apartat privat de recuperació de pagaments

**ACORDADA expressament per Meriem:** apartat nou al panell SIF, accés inicial exclusiu al seu compte; diagnòstic i acció segura per ordre, no SQL destructiu. V1 candidata DEV amb consulta multicanal, retirada signada CURS/primer UC020 i retirada caducada sense callback amb prova bancària explícita via UC112 CURS/USOC/PACK/GRUP; ACL exacta `meriem_developer`, auditoria, 42 proves pures locals correctes. Altres executors i validació transaccional/HTTP pendents. Sense activació/desplegament; #1678 només prioritzat en aquest abast. [Decisió](DEC-SIF-PANELL-RECUPERACIO-PAGAMENTS-2026-12-11-01.md).

---

## 2026-12-08 · DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02 — Recuperació de la targeta privada WEB des de PAY per HTTPS autenticat

**ACORDADA expressament per Meriem:** un únic endpoint PHP de WEB, metadades abans del pagament i descàrrega del PDF original només després de l'autorització SIF; HMAC, SHA-256 i custòdia privada. Substitueix la compartició física WEB/PAY i el preflight #2151; conserva la resta de la #2149 integrada. [Decisió](DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02.md) · [Implementació pendent #2153](https://github.com/orgmeriemprismacat-del/verifactu/issues/2153). Sense desplegament ni activació.

---

## 2026-12-08 · DEC-UC017-PDF-REGAL-WEB-2026-12-08-01 — Generació anticipada i custòdia WEB privada de la targeta regal

**ACORDADA expressament per Meriem:** generar el PDF en confirmar el regal, mantenir-lo a WEB privat i lliurar-lo només després del pagament acreditat pel SIF. Supera parcialment la decisió del 28/11/2026 (moment/ubicació), no les guardes econòmiques, integritat ni lliurament. #2149 integrada amb prova del PDF congelada a l'intent. L'opció de directori compartit queda substituïda per DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02; QA pendent. [Decisió](DEC-UC017-PDF-REGAL-WEB-2026-12-08-01.md).

---

## 2026-12-07 · DEC-INTRANET-CODI-COMPLET-2026-10-14-01 · Intranet completa amb VeriFactu (ratificació de la decisió del 14/10/2026)

**ACORDADA expressament per Meriem el 14/10/2026 i ratificada el 07/12/2026.** [`intranet/` ha de contenir tota la intranet principal amb VeriFactu integrat](DEC-INTRANET-CODI-COMPLET-2026-10-14.md): codi conservat, adaptat i nou i dependències revisades. **SUPERADA PER aquesta decisió:** la limitació a codi «modificat o nou» del README d'intranet i a «només codi desenvolupat/modificat» del protocol UC. No copiar originals en bloc, no restaurar mutadors fiscals substituïts ni desplaçar el nucli SIF. Es preserva l'històric, la revisió selectiva i la traçabilitat.

**Estat:** reconciliació documental de la [PR #843](https://github.com/orgmeriemprismacat-del/verifactu/pull/843); no acredita traspàs complet, proves funcionals, desplegament ni activació. Vegeu el document enllaçat per a motius, alternatives i criteri de completitud.

---

## 2026-11-28 · DEC-WEB-DOMICILI-POSTAL-2026-11-28-01 — Domicili i validació postal WEB

**ACORDADA en abast tècnic** a petició de la responsable: CP textual 50, població Unicode 150, país de domicili separat del documental i fiscal, NULL històric sense backfill; unificar CURS/REGALA/BESCANVIA, catàleg espanyol exclusiu. Patrons inicials i ampliació internacional pendents de QA; cap nova política fiscal. DDL manual, no executat; codi candidat #2074. [Decisió](DEC-WEB-DOMICILI-POSTAL-2026-11-28-01.md).

---

## 2026-11-27 · DEC-INTRA-INVENTARI-2026-11-27-01 — Inventari viu de funcionalitats de la intranet de gestió

**ACORDADA expressament per la responsable:** inventari versionat de totes les funcionalitats originals, adaptades i noves de la intranet de gestió. Actualitzar les files afectades a la mateixa PR de desenvolupament/integració i documentar la validació/desplegament separadament per entorn; conservar IDs, gates i traçabilitat amb issues/PR. Si no aplica, justificar-ho. No modifica regles fiscals, permisos o desplegaments. [Decisió i límits](DEC-INTRA-INVENTARI-2026-11-27-01.md) · [Inventari viu](../03-inventaris/inventari-funcional-intranet.md) · [PR #1965](https://github.com/orgmeriemprismacat-del/verifactu/pull/1965).

---

## DEC-INTRA-2179-DEUTE-SIMPLE-20261218 · Assumpció administrativa del pendent · 18/12/2026

**Encàrrec de Meriem:** «Simplificar l'assumpció del deute» (#2179), després de demanar no afegir processos d'acreditació innecessaris. **Implementació candidata de la simplificació:** el registre intern del pendent CURS reutilitza l'autorització de Secretaria del circuit de pagador existent i el contacte actiu associat a la matrícula, IDPAG, actor i UUID. El proveïdor de mandat addicional deixa de ser imprescindible en el camí natiu; si una composició privada el configura explícitament, es conserva la validació. Es manté un únic writer, selecció expressa, import pendent conciliat, motiu, historial ASSIGN/REPLACE/RELEASE, locks, idempotència i exclusió de canvis sobre cobraments previs, titularitat de lots o factures. No fabricar evidence_ref: el registre administratiu referencia l'UUID del contacte i el request. No es decideix aquí la titularitat d'un rebut ni l'exigibilitat jurídica del deute; la qualificació fiscal i la verificació dels fons es mantenen independents. **SUPERADA PARCIALMENT** la dependència tècnica de mandat obligatori de DEC-INTRA-2179-PENDENT-ENLLAC-20261218 en el camí administratiu natiu. Alternativa descartada: un nou proveïdor obligatori per registrar el pendent. Mode transitori DEV, DRAFT / NO GO. Proves de regressió preparades; PHP/MySQL/HTTP reals pendents. Sense activació, merge o desplegament.

---

## 2026-12-18 · DEC-INTRA-CANVI-CURS-SENSE-CONSENTIMENT-20261218 — Titularitat sense consentiment addicional del pagador

**ACORDADA expressament per Meriem:** Secretaria ha de poder gestionar el canvi de curs independentment de qui hagi pagat, sense exigir consentiment addicional del pagador. Es conserva la titularitat econòmica del pagador efectivament acreditat per CHARGE i lot, els imports, reserves pròpies i alienes, romanents, traçabilitat, concurrència, idempotència i autorització de Secretaria. No inferir el titular de DNI, OTP, factura o perfil declarat, ni autoritzar devolucions o canvis de titularitat indiscriminats. **SUPERADA PARCIALMENT** la precondició de consentiment específic de destí dels contractes anteriors, només en canvi de curs; no s'elimina el journal ni els controls de la resta de circuits. Alternativa descartada: condicionar el canvi a consentiment del pagador o fabricar-ne una prova. [Aprovació #2179](https://github.com/orgmeriemprismacat-del/verifactu/pull/2179#issuecomment-7826628887) · [#2112](https://github.com/orgmeriemprismacat-del/verifactu/pull/2112#issuecomment-7826629920) · [#2182](https://github.com/orgmeriemprismacat-del/verifactu/pull/2182#issuecomment-7826629412). Mode transitori DEV, DRAFT / NO GO. L'adaptació de #2179 és candidata; l'adopció per #2112, la revalidació i el writer de #2182 i QA integrada continuen pendents. Sense activació, merge, desplegament ni qualificació fiscal nova.

---

## DEC-INTRA-2179-PENDENT-ENLLAC-20261218 · CURS individual · 18/12/2026

Meriem aprova expressament a la conversa de #2179 implementar dins la mateixa PR l’assumpció del deute i la revocació de l’enllaç, en mode transitori, amb Template.php original i sense duplicar altres fronts. Complementa DEC-INTRA-2179-PAGADOR-V2-20261214. Es vol que l’entitat assumeixi només el pendent i que es pugui retirar l’accés anterior conservant IDPAG. Alternatives descartades: alterar cobraments previs, regenerar només el xifrat de la mateixa invitació o obrir una segona PR. Abast de desenvolupament DEV sense activació. El mandat independent i les regles d’acreditació segueixen pendents de validació. No s’aproven permisos nous ni efectes fiscals. Traça al dossier INTRA-DEV-2006-V3-2026-12-12.

## DEC-INTRA-2179-PAGADOR-V2-20261214 · Gestor de pagador · 14/12/2026

Meriem aprova a la conversa de la PR #2179 aplicar Consulta-alumne-Pagador-v2.html en mode transitori. Per conservar el context de la matrícula i evitar exposar les dades fiscals de l’alumne, s’integra a Informació > Pagament en lloc d’una pantalla separada. Es distingeixen accés OTP, assumpció del pendent i proposta de facturació. Les dades recuperades són editables per matrícula. Modificar el directori requereix selecció expressa i autorització independent. Correu amb Template.php original. Es conserven historial, revocació, cobraments i factures emeses. Abast DEV CURS individual. Sense autorització de desplegament ni activació. Vegeu el dossier INTRA-DEV-2006-V3-2026-12-12.

## 2026-12-19 · DEC-INTRA-FAC044-ABAST-CANVI-2026-12-19-01 — Separació del nou canvi de curs i FAC044

**ACORDADA expressament per Meriem el 19/12/2026** («el canvi de curs que volem implementar es bastant diferent del de la intranet original. a part aqui volem acabar la gestió de devolucions», seguit de «acaba amb les connexions pendents de Gestio de devolucions»). #2178/FAC044 manté únicament la decisió, reserva, historial, evidència i conciliació de retorns. El nou canvi transitori de #2007/#2112 (DEC-INTRA-CANVI-V9-20261213) conserva la propietat de l'execució; no es deriva a la lògica antiga ni es calcula el preu/descompte dins FAC044. Alternativa descartada: reproduir el motor de canvi o alliberar anticipadament la reserva.

Concreció del comportament de l'HTML Gestio-devolucions-v5.3.html ja demanat: per una anul·lació individual amb decisió pendent i cap retorn confirmat, registrar exactament l'opció normal (0) o oferta exclusiva (25), amb observacions opcionals. Es pot actualitzar l'opció amb el permís de decisió, FLOW i versió vigent, sense modificar cap lot; el nou propietari haurà de llegir-la i validar destí i preu. L'opció no és autorització de traspassar, de reactivar matrícula, d'alliberar diners ni fiscal; una opció històrica desconeguda no s'interpreta com 0. No s'amplia el contracte del traspàs sobre pròpia reserva ni de retenció després de retorn parcial. No s'estableix cap política humana nova d'acreditació. Abast de la [PR #2209](https://github.com/orgmeriemprismacat-del/verifactu/pull/2209), nova connexió candidata, sense fusió, desplegament ni activació. Vegeu [dossier](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

## 2026-12-19 · DEC-INTRA-FAC044-DIRECT-ORIGIN-2026-12-19-01 — Una sola petició directa per cobrament original

**ACORDADA expressament per Meriem el 19/12/2026**, a la pregunta «Per a un mateix cobrament original, si apareix una nova petició de devolució quan ja existeix un expedient (fins i tot tancat), com vols tractar-la?»: «Reutilitzar/revisar l'expedient existent; no crear-ne un segon automàticament (recomanat)». Complementa #2177, #2178 i DEC-INTRA-FAC044-V53-2026-12-19-01, sense modificar motors propietaris.

El receptor de peticions directes d'excés real o cobrament duplicat utilitza el cobrament original acreditat i la matrícula com a identitat estable, no l'entrada contextual, el nom, el DNI o l'import. Un reintent amb la mateixa petició, abast i permisos retorna l'expedient original. Una nova petició discrepant requereix revisió/reutilització explícita del cas existent, encara que estigui tancat o el lot original ja no tingui reserva. Es descarta crear un altre expedient automàticament perquè el romanent sembli disponible. Les devolucions parcials continuen al mateix expedient; la nova petició no reobre, reautoritza ni allibera automàticament res.

Abast inicial: recepció privada FAC044 per CHARGE directe EUR, atribució individual al mateix origen, petició de retorn o ajornament de decisió expressament acreditat; la sol·licitud no és autorització ni retorn. El cas duplicat exigeix una segona recepció física confirmada i atribució a la mateixa obligació acreditada independentment pel productor. No equival a dos pagaments del mateix alumne, dues fraccions ni dos imports iguals. Orígens complexos, múltiples matrícules, transferències, prova fiscal desconeguda o un cas anterior discrepant romanen en revisió; no s'inventa una nova autorització ni es modifica la política de transferència. No es concedeixen permisos nous.

**Implementació candidata** del receptor FAC044, amb reserva compartida, registre de l'origen i bloqueig de duplicat; encara requereix connectar el productor propietari #2006, prova comercial independent #2179, executor amb fence transversal i QA MySQL/HTTP. No valida fiscalitat ni desplegament ni autoritza fusió de la nova PR. [Contracte, proves i pendents](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

**Integració de codi autoritzada expressament per Meriem el 19/12/2026** en resposta a la pregunta sobre #2204: «Integrar el codi a main, amb els controls desactivats». Abast: commit de codi `27004d8060139eacd2eab632087c9b6aa8fb1992` i documentació de l'acord. 21/21 proves PHP WASM 8.5.13, 58 comprovacions noves de petició directa, dos fixtures Chromium i proves Node/SQLite PASS. #2204 basada en main `afcea701b6fe6d4186e307c4f6e667fcee1f31f9`, sense conflictes. GO només de codi amb controls OFF; NO GO operatiu, sense desplegament, migracions, banc, SMTP, Actions ni acceptació de DEV/PRE/PROD. La validació de fonts i lock real de tots els canals segueix pendent.

## 2026-12-19 · DEC-INTRA-FAC044-ACREDITACIO-2026-12-19-01 — Responsabilitat d'acreditar retorns

**ACORDADA expressament per Meriem** la responsabilitat de Gestió i Secretaria («gestio i secretaria») respecte de la pregunta sobre qui acredita de manera independent el titular econòmic i l'excés real o duplicat. Complementa #2179 i #2177/#2178. No permet inferir propietat del DNI, OTP, PAYER, recepció fiscal o un import coincident; el comprovant i l'autorització independent continuen exigits. La pertinença a departament no equival automàticament a un permís: aplicar les concessions econòmiques i ACL del projecte. No s'autoritza cap nou rol global, bypass, signatura fictícia o emissió de REFUND. **Pendent de concretar** si l'acreditació és indistinta amb permís o conjunta de Gestió/Secretaria, i el contracte del productor persistent #2006/#2179, prova de transferència i històrica, revocació i QA. Sense activar circuits. [Dossier FAC044](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

**Aclariment ACORDAT el 19/12/2026:** Meriem recorda expressament que s'ha de fer des de la taula d'«apartats i rols». L'autoritat és l'assignació vigent de l'usuari a rols del catàleg `rols` i els permisos de l'apartat corresponent (`apartats.ROLS_VISUALITZAR`, `ROLS_EDITAR`, via legacy; lector normalitzat només en el mode ja autoritzat). A FAC044 la ruta canònica és `/gestio/devolucions/`; cal READ + WRITE per tramitar/acreditar, més la concessió econòmica del cas i prova independent. Per #2179/#2006, el productor ha de consultar l'apartat canònic de la seva acció econòmica i les concessions reals abans de lliurar una petició acreditada; no n'hi ha prou amb poder consultar la fitxa. Es descarten els IDs de rol fixos, noms de departament al codi i llistes de personal ad hoc com a substitut de l'ACL. Les portes tècniques de seguretat, UC028 i les concessions per expedient es mantenen; no es concedeix cap accés ni es canvien flags. La modalitat indistinta o conjunta continua sense concretar: no s'infereix ni s'implementa una doble aprovació. La #2204 ha quedat fusionada a main `c9ae1d04497a1258f4fb9e93fe99d68795c78946`; aquest aclariment posterior es documenta a la nova candidata.

**Integració de codi de #2207 autoritzada expressament per Meriem el 19/12/2026** («integra i diga'm els flags per activar despres»). Codi validat localment `46765d311b868279a420863e3c59c2a280e7abb5`, evidència `1e1ab94c171a954db2ba1212ec9ae6d7b7b588db`, base main `c9ae1d04497a1258f4fb9e93fe99d68795c78946`: PASS 23/23 PHP WASM, lint 5/5, 2/2 Chromium, Node i SQLite. Autorització exclusiva de fusió i documentació dels controls futurs, **sense activar cap flag ni desplegar**, ni acceptar DEV/PRE/PROD. La modalitat individual/conjunta no queda decidida. Pendent productor acreditat, protecció transversal, propietari UC028/recover/ACK i QA MySQL/HTTP. GO integració amb controls OFF; NO GO operatiu. Vegeu [dossier i ordre de controls](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

## 2026-12-20 · DEC-INTRA-FAC044-ACREDITACIO-2026-12-20-01 — Una sola persona amb permís vigent

**ACORDADA expressament per Meriem el 20/12/2026** en la continuació de l'auditoria FAC044: «Una sola persona amb el permís corresponent (Gestió o Secretaria)». Reitera que és el mateix mecanisme d'Apartats i rols dels altres apartats. Completa DEC-INTRA-FAC044-ACREDITACIO-2026-12-19-01 i **SUPERA exclusivament** la seva qüestió pendent d'acreditació indistinta o conjunta. Alternativa descartada: dues aprovacions humanes separades i una llista de rols d'UC028 com a segon permís per donar d'alta un expedient FAC044. Motiu: una sola responsabilitat operativa, atribuïble a l'usuari autenticat, sense duplicar el sistema d'autorització.

- L'usuari ha de tenir READ + WRITE vigents de `/gestio/devolucions/` segons el catàleg d'Apartats i rols (legacy/normalitzat vigent) i concessió econòmica exacta `manage` per al cobrament/expedient. Sense IDs fixos, noms de departaments ni nova ACL. Una concessió de cas no substitueix els permisos de ruta revocats. La concessió `decide` i els controls UC028 continuen governant decisions i retorn efectiu; crear un expedient és diferent d'executar o confirmar diners.
- Les evidències independents del fet comercial (excés/duplicat, obligació protegida) i del cobrament/titularitat/IDPAG es mantenen exigibles, amb claus diferents, vigència, verificació sota FLOW i fence transversal. Dues fonts de prova **no** impliquen dues persones aprovadores. El signant de dades no escull el funcionari que tramita. Font compatible `FAC044_DIRECT_SOURCE_V2` signada sense `actor_id`, amb la mateixa concessió econòmica exacta; l'actor es vincula de la identitat HMAC de la sessió actual en consumir-la. Fonts V1 continuen vinculades estrictament a l'actor original. La publicació privada tècnica no atorga permisos.
- Revisió preexistent i previsualització contextual per la mateixa persona; l'alta conserva la unicitat del cobrament original inclòs cas tancat i la torna a comprovar dins del FLOW de creació per a dos editors concurrents. Cap canvi de fiscalitat, reserva, saldo, propietat, IDPAG o autorització bancària.

**DOCUMENTAT/IMPLEMENTAT en candidata correctiva:** `PendingRefundApprovedIntake`, `PendingRefundIntakePublisher`, `PendingRefundRuntimeOwner`, ruta INTRA/PAY FAC044 i JS, proves de signatures/ACL/custòdia, selectors de cas original i DOM; [dossier i evidència](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md). No s'autoritza cap flag nou/activació, DDL, desplegament o operativa real. Productor de proves #2179/#2006, propietari transversal #2182/#1986 i QA efectiva continuen pendents; l'aprovació individual no els substitueix.

## 2026-12-21 · DEC-INTRA-FAC044-FENCE-2026-12-21-05 — Cobertura de rebuts compartits i escriptors antics

**ACORDADA expressament per Meriem** («acaba amb la implementacio»), continuació de DEC-INTRA-FAC044-FENCE-2026-12-21-04 (#2222 fusionada). Abast: connectar les projeccions de cobrament PACK/GRUP i UC088 al mateix PREPARE/ACK, i retirar els accessos directes a quantitat/IDPAG/preu/payments del canal antic quan el gate compartit està ON a DEV. L'àmbit bloquejat és la família fiscal immutable completa, fins i tot si el rebut és seleccionat a un destinatari; cap alta de cobrament, traspàs o saldo. Motiu: una projecció postcommit ordinària no pot passar per damunt d'un PREPARE o gap UC028 d'un altre membre. Alternatives descartades: bloqueig per IDPAG sense prova de membres, callback legacy que torna a escriure WEB, canvi dels motors propietaris o afirmar cobertura física sense evidència d'host. La devolució, reserva, titularitat i ACL V5 no canvien; PENDENT VALIDACIÓ FISCAL en els supòsits previs. Controls OFF; #2221/#2210/#2182 continuen de propietat separada. No es desplega ni s'activa cap flag. [Dossier FAC044](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

## 2026-12-21 · DEC-INTRA-FAC044-FENCE-2026-12-21-04 — Connexió transversal de la projecció

**ACORDADA expressament per Meriem** (21/12: «continua amb la connexio transversal»), continuació de DEC-INTRA-FAC044-PRODUCTORS-2026-12-21-03 i #1986/#2182. Abast: connectar el receptor FAC044 al guard i projector comuns i impedir que un cobrament o projecció ordinària sobreescrigui un PREPARE pendent. Disseny tècnic implementat: lease amb noms existents CURS/UC014/UC006, sessió i abast exactes, comprovació contínua fins al COMMIT WEB i ACK SIF; els motors propietaris no es repliquen ni es modifiquen internament. Alternatives descartades: segon namespace/ledger, callback sempre cert, alliberar diners davant un ACK absent, autoritzar saldo, activar un control sense tots els escriptors qualificats. Cap canvi fiscal; PENDENT VALIDACIÓ FISCAL en els supòsits previs. Controls OFF i NO GO operatiu fins a cobertura d'escriptors directes WEB/INTRA, composició privada i QA física. Vegeu [dossier FAC044](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

## 2026-12-21 · DEC-INTRA-FAC044-PRODUCTORS-2026-12-21-03 — Límit de responsabilitat FAC044

**ACORDADA expressament per Meriem** («els tres primers punts depenen d’aquet xat oi? doncs acaba-les d’imlementar. El quart punt no es responsabilitat d’aquest apartat sino de canvi de curs i baixes no?»), en continuació de DEC-INTRA-FAC044-CONNEXIONS-2026-12-21-02 i DEC-INTRA-FAC044-ACREDITACIO-2026-12-20-01. Abast: completar emissors tècnics de les fonts exactes, productor de reduccions amb obligació ja aplicada i receptor econòmic CUR010; canvi de curs, baixa individual i traspàs són dels seus propietaris. El journal/executor acadèmic i el lease de tots els escriptors no es repliquen a FAC044. Motiu: separar incorporació d'expedient de l'execució acadèmica, fiscal o moviment de diners. Alternativa descartada: fusionar motors d'altres branques, signar fonts cegues, modificar WEB per forçar un excés o presentar un callback/journal incert com a fet acreditat. Es manté una persona amb Apartats i rols, fonts tècniques independents, IDPAG, titularitat i reserva original. PENDENT VALIDACIÓ FISCAL; integració de codi amb controls OFF, sense QA física, deploy o activació. Vegeu [dossier FAC044](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

## 2026-12-21 · DEC-INTRA-FAC044-CONNEXIONS-2026-12-21-02 — Conciliació selectiva dels productors

**ACORDADA expressament per Meriem:** «integra el que esta pendent ... fes les connexions ... fes la conciliacio». La validació d'entorn la farà quan el conjunt estigui a DEV. Abast: integrar els increments revisats en codi amb controls OFF, sense duplicar #2181 ni els motors propietaris. Conservar les decisions FAC044 V5.3, DIRECT-ORIGIN i ACREDITACIO-2026-12-20-01: un operador de Gestió o Secretaria autoritzat per Apartats i rols i concessió pertinent, dues fonts factuals independents, mateix IDPAG/lots/procedència, cap saldo o aprovació inferida. Alternativa descartada: fusionar branques actives indiscriminadament, fabricar certificats o afirmar que un lock local és un fence de tots els canals.

**Implementació parcial:** preparador privat de les dues fonts exactes sense signar a partir dels lectors existents; incorporació selectiva del productor d'anul·lació #2188 i del guard de cobrament/condicions i selector de #2210. No representa acreditació humana o comptable consumada; el publisher i la UI FAC044 conserven signatures, ACL i revisió. No es modifica l'interior de canvi/baixa/traspàs, no s'aprova fiscalitat. PENDENT VALIDACIÓ FISCAL i NO GO operatiu. Vegeu [dossier FAC044](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md) i inventari FAC-044/AL-008/CUR-010. Cap flag efectiu, DDL, efecte bancari/SMTP, Actions o desplegament.

## 2026-12-21 · DEC-INTRA-FAC044-INTEGRACIO-2213-2026-12-21-01 — Integració de la correcció FAC044 V5.3

**ACORDADA expressament per Meriem el 21/12/2026** («acaba i fusiona la pr»), respecte de la [PR #2213](https://github.com/orgmeriemprismacat-del/verifactu/pull/2213) presentada amb el codi revisat `d784a4f17bd37eb9d82ecb9d292ecfd303160ee6`. S'autoritza la integració a `main` d'aquesta PR i la documentació d'aquest acord, amb els controls existents desactivats. Motiu: consolidar el circuit FAC044 revisat i evitar la duplicació de tasques amb les branques propietàries. Alternativa descartada: mantenir indefinidament la correcció en una branca a l'espera de QA física o dels altres motors; no s'autoritza avançar aquestes operacions sense proves.

**Abast de codi:** alta i revisió per una persona amb Apartats i rols i concessió econòmica; cua d'acreditacions signades, prevenció d'expedient duplicat per cobrament original, prova bancària acreditada, reserva de romanent, receptor privat de traspàs íntegre per anul·lació, recuperació i tancament amb ACK verificat, avisos i projecció contextual separada del retorn efectiu. Preserva els acords DEC-INTRA-FAC044-DIRECT-ORIGIN-2026-12-19-01, DEC-INTRA-FAC044-ACREDITACIO-2026-12-20-01, DEC-INTRA-FAC044-V53-2026-12-19-01 i DEC-INTRA-FAC044-TANCAMENT-2026-12-19-01. No autoritza altres fusions (#2181 continua draft), canvi de fiscalitat, permisos nous, saldos, DDL, efectes bancaris, desplegament o activació de flags.

**GO integració, NO GO operatiu.** Revisió del HEAD de codi i 37 blobs idèntics a la còpia provada. Main contrastat a `c3a5ba845474540c33c52481f5a01efd99478ddf`: sis commits nous PAY, solapament només al registre i inventari (fusió 3-way verificada, sense pèrdua de decisions ni files). **Reexecució abans de fusionar:** 31 scripts PHP WASM (inclòs PDO SQLite i projecció contextual), 3 Node no-DOM, 3 Python/SQLite i 3 fixtures DOM jsdom PASS, sense GitHub Actions. Continuen pendents emissors/proves reals, productors #2006/#2179 i #2188/#2193, conciliació de #2210/#2211/#2205, fence de tots els escriptors i verificació física MySQL/HTTP/WEB/Redsys/banc i avisos. Aquesta aprovació no acredita un retorn efectiu ni acceptació DEV/PRE/PROD. [Dossier i gates](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

**Reiteració del criteri de persona única:** DEC-INTRA-FAC044-ACREDITACIO-2026-12-20-01 resol el pendent del 19/12; la concreció següent aplica el mateix criteri al propietari de baixa #2008, sense substituir el contracte ni les concessions FAC044.

## 2026-12-21 · DEC-INTRA-FAC044-ACREDITACIO-INDISTINTA-2026-12-21-01 — Acreditació indistinta per Gestió o Secretaria

**ACORDADA expressament per Meriem el 21/12/2026:** «poden fer-ho indestindivament com altres apartats. revisa com es fa altres aparats el tema de permisos». Complementa DEC-INTRA-FAC044-ACREDITACIO-2026-12-19-01, DEC-INTRA-2008-20261213 i #2177/#2178/#2179. Es descarta l'exigència d'una acreditació conjunta o una llista de departaments/ID de rol al codi. Una sola persona de Gestió **o** Secretaria, amb els permisos efectivament configurats, pot acreditar. No és una concessió automàtica per nom del departament ni una obligació de dues persones.

**Regla:** mantenir la intersecció de rols vigents de `usuaris.ROLS` amb `rols.ID` i `apartats.ROLS_VISUALITZAR` + `ROLS_EDITAR` de la URL canònica de l'acció. En #2008 és `/alumnes/mostrar-alumne/`; en FAC044 és `/gestio/devolucions/`, amb concessions econòmiques del cas vigents i evidència independent. Els rols poden coincidir o complementar-se per READ/WRITE; només READ, només WRITE, rol desconegut o permís retirat no són suficients. No es canvien assignacions, gates, ni el mode RBAC existent.

**Implementació a #2211 (només propietari #2008):** l'actor original de la baixa es manté per identitat, journal, reintents i auditoria. El pla d'acreditació signat identifica una sola persona real a `accredited_by`; pot coincidir amb l'actor original o ser una altra persona amb la mateixa ACL de la baixa. Revalidar actor, acreditador i qualsevol concessió FAC044 a `intra_dev` abans d'aplicar. No confondre l'acreditació humana amb les tres proves criptogràfiques independents ja requerides; aquestes i la classificació fiscal continuen intactes. L'acreditador queda a la decisió i traça durables; no es pot substituir en un reintent com si fos la mateixa decisió. Un pla anterior sense identificació no es converteix en acreditació vàlida: REVIEW i regeneració controlada, no signar dades fictícies. El dossier privat de context és només lectura i continua sense autoritzar.

**Contrast de fonts:** `original/intranet/Usuari.php::tePermisVisualitzacio`, `original/intranet/Intranet.php::consultaRolsEdiicio`, `intranet/app/IntranetStudentConsultationAccess.php`, `intranet/app/PendingRefundInbox.php::writable`, `intranet/app/IntranetPaymentLinkAuthorization.php`, `sif/src/Service/PaymentLinkIntranetAcl.php`, `intranet/app/NotificationAudienceResolver.php`. Mateix patró que Anul·lar enllaços, Notificacions i Devolucions. 

**DOCUMENTAT/IMPLEMENTAT en branca #2211**, proves de ruta, signatures i persistència preparades; QA PHP/MySQL/HTTP i productor independent efectiu pendents. PENDENT VALIDACIÓ FISCAL. Sense concessions, canvis d'IDPAG, saldo disponible, merge, flags o desplegament. [Dossier #2008](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-BAIXA-TRANSITORIA-2008-2026-11-28.md).

## 2026-12-19 · DEC-INTRA-FAC044-V53-2026-12-19-01 — Autorització parcial sense alliberar el romanent

**ACORDADA expressament per Meriem el 19/12/2026**, a la conversa d'auditoria V5.3: «Recomano adoptar el comportament del teu HTML V5.3, però cal coordinar-lo amb la política compartida de reserves per evitar que aquests 65 € es considerin disponibles indegudament. -> fem». Complementa DEC-INTRA-2178-V5-2026-12-12-01; abast FAC-044 transitori i [PR #2203](https://github.com/orgmeriemprismacat-del/verifactu/pull/2203).

Si es decideix retornar 35 € d'una reserva de 100 €, s'autoritzen 35 € i els 65 € es mantenen pendents de decidir **dins del mateix expedient i els mateixos lots originals**, sense disponibilitat per a baixes, canvis, traspassos o un altre retorn. Un retorn acreditat de 35 € redueix la reserva a 65 €, manté la confirmació acumulada i reobre la decisió; només es pot autoritzar un altre tram després del settlement i ACK compartits. Una autorització no és un retorn, i el retorn efectiu segueix UC028 i la projecció WEB. Es descarten tant l'alliberament automàtic del romanent com una segona reserva/saldo o un motor nou. El repartiment de retenció històric (`split`) es conserva exclusivament amb la prova independent existent; no s'interpreten els seus imports com una autorització V5.3. Les accions de conservar/traspassar una reserva després d'un retorn parcial continuen sense executor públic verificat (no es força el motor propietari ni s'alliberen diners). La revisió fiscal és independent.

Implementació candidata mitjançant l'esdeveniment immutable FAC044_PARTIAL_AUTH_V1, el límit exacte UC028 per lot i les guardes existents FLOW/versió/ACL/projecció. Sense nou esquema de BD, saldos, canvis d'IDPAG o titularitat, motors propietaris, activacions, merge ni desplegament. Validació d'entorn pendent; vegeu [dossier](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

**Integració de codi autoritzada expressament per Meriem el 19/12/2026** («fes-la i integra-la amb el main»), després de demanar completar la validació pendent. S'autoritza la fusió de la PR #2203 a main, no l'activació, el desplegament, l'ús de dades o retorns reals ni un canvi de política fiscal. Validació local ampliada: 19/19 fitxers de proves PHP 8.5.13 WASM (inclòs PDO SQLite), lint 13 fitxers, 2/2 fixtures en Chromium real 158, Node i SQL SQLite PASS. MySQL 8.4.13 inicialitzat en entorn temporal aïllat, però el sòcol del servidor no es pot obrir en aquest executor (Operation not permitted); no s'ha executat la prova MySQL ni un E2E bancari. **GO per integrar codi amb gates existents; NO GO operatiu**, mantenint les dependències i pendents del dossier. L'autorització no equival a acceptació QA ni producció.

## 2026-12-19 · DEC-INTRA-FAC044-TANCAMENT-2026-12-19-01 — Tancament després de conciliació real

Meriem demana revisar i implementar les vuit connexions incompletes, incloent «Completar el tancament automàtic o manual dels expedients conciliats». **Opció tècnica PROPOSADA per aquesta candidata (pendent confirmació específica si s'ha de fusionar):** tancament automàtic derivat de COMPLETED econòmic més ACK verificat de tots els settlements; sense una ordre manual que forci el tancament. Sense ACK, l'expedient continua obert (tramitació/revisió), 0 EUR pendents de retornar, sense noves accions monetàries. No alterar l'estat econòmic, l'historial ni el journal per maquillar una conciliació. Alternativa descartada a la candidata: marcar manualment completat sense ACK. El cas CANCELLED sense retorn manté la semàntica anterior. Aquesta proposta complementa DEC-INTRA-FAC044-V53-2026-12-19-01 i DEC-INTRA-2008-20261213; no supera cap decisió fiscal.

Conservació del romanent després d'un tram parcial: guard privat ja exigit, prova independent exacta de conservació a origen, ACK de tots els settlements, només baixa/anul·lació individual X/C i CAS dels lots propis. Si manca la prova, no es redueix la reserva. No s'autoritza cap pantalla pública de retenció ni traspàs sobre reserva. Els avisos de retorn registrat no anuncien l'ACK prematurament. [Dossier, matriu i evidència](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md). DOCUMENTAT/IMPLEMENTAT en candidata, PROVAT localment (PHP/SQLite/DOM), MySQL/HTTP/propietaris/fiscalitat pendents, DESPLEGAT no verificat. No merge ni flags.

**20/12/2026 · Seguiment tècnic candidat #2209**, en compliment de la petició de continuar acabant la implementació de Gestió de devolucions: connexió interna autenticada de la conservació del romanent al guard privat anterior, exclusivament amb READ+WRITE d'Apartats i rols i can_decide del cas. NO autoritza pantalla/operació pública, activació o alliberament sense protecció. Mateixa decisió econòmica V5.3: després de 35 EUR confirmats amb ACK, els 65 EUR només deixen de ser una reserva si la prova persistent independent i el fence de tots els canals garanteixen que continuen protegits a origen; cap moviment bancari, saldo ni canvi de titularitat. Sense aquesta garantia, continua la simulació o es rebutja l'acció. Alternatives descartades: alliberar per text d'acord, confiar en l'event aïllat o inferir disponibilitat. Porta INTRA/SIF de retenció OFF; proveïdors reals encara no provisionats. IMPLEMENTAT com a candidata tècnica, PROVAT només Node no-DOM i SQL SQLite en aquest increment; PHP/QA reals pendents. No modifica ni supera les decisions prèvies, ni implica aprovació de fusió o desplegament. Vegeu [dossier](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

**20/12/2026 · Integració de codi de #2209 autoritzada expressament per Meriem** («integra el codi amb el main i diga'm que queda pendent exactament»), després de revisar la candidata amb controls OFF. S'autoritza exclusivament la fusió de codi de la [PR #2209](https://github.com/orgmeriemprismacat-del/verifactu/pull/2209) (HEAD revisat f1d7dd6dea064d3ecc193b6f0ccaecaafde818bb, base main 23f7541fff0390aa49cb021c68160d1daffdae07), inclòs el tancament derivat de COMPLETED i ACK canònic; no forçar tancament manual, disposició o disponibilitat de diners sense prova. No és acceptació de DEV/PRE/PROD, aprovació fiscal ni decisió d'acreditació conjunta/indistinta. Validació local documentada 28/28 PHP WASM (inclòs SQLite), 27/27 lint PHP, 9/9 Chromium offline, Node i SQL SQLite PASS. No hi ha canvi de flags, permisos efectius, dades, DDL, deploy, banc, SMTP ni Actions. GO integració de codi; **NO GO operatiu** mentre els propietaris compartits #1986/#2182 i #2179/#2006, productors #2112/#2113/#2193, prova persistent de conservació, consum atòmic de la reserva pròpia i QA transaccional/HTTP reals siguin pendents. Decisions de titularitat, IDPAG, procedència, reserves i Apartats i rols prèvies preservades. [Pendents exactes i gates](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

---

## 2026-12-12 · DEC-INTRA-2178-V5-2026-12-12-01 · Gestió de devolucions

ACORDADA expressament per Meriem. FAC-044, mode transitori [#2177](https://github.com/orgmeriemprismacat-del/verifactu/issues/2177), [#2178](https://github.com/orgmeriemprismacat-del/verifactu/issues/2178), [PR #2181](https://github.com/orgmeriemprismacat-del/verifactu/pull/2181). V5 manté indicadors, llistat i menú lateral V3 per veure la càrrega de Gestió mentre es filtra, amb blau, icones i pestanyes de Consulta alumne V4. Alternatives descartades: grups desplegables V4 i aparença V3. Modal ampli, factures planes, historial, parcial/total, Redsys/transferència i justificant per moviment. Cap autorització d'activar operativa, permisos o fiscalitat. [Abast i comprovació](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

---

## DEC-INTRA-2006-V3-20261212-01 · Consulta alumne DEV · 12/12/2026

Aprovació expressa de Meriem a la conversa de #2179 sobre Consulta-alumne-DEV-v3.html. Combinar A/B/C per reduir la càrrega visual. Mantenir la cerca original simple i avançada, targetes plegables amb recompte per secció, accions compactes amb color, quatre pestanyes i Gestió de diners contextual. Es descarten el filtre local substitutiu, la barra duplicada de comptadors i els botons grans repetits. Conservar les funcions i permisos reals de la branca #1956, sense publicar les dades de mostra.

Implementació parcial a #2179 sobre d8ff9e21. No es canvien els agrupaments WEB ni s'infereix un import disponible. Gestió de diners consulta moviments relacionats quan ho permet el SIF. #2177 continua vigent. Sense activacions, AEAT, nous saldos, compensacions ni efectes econòmics. #1986, #2178 i UC028 continuen sent responsables de la disponibilitat, reserves i retorns. Les escriptures d'identitat (#2023), matrícula (#2024), canvi de preu i fraccionament (#2006) requereixen els circuits específics. CERTIFICAT i GENERAT preserven el valor WEB. No interpretar GENERAT=2 com a equivalent d'1 per a tots els usos.

Prova estàtica amb node intranet/tests/consulta-alumne-v3.cjs. Pendent acceptació DEV amb rols de lectura i escriptura, llistes de diversos alumnes, canvi de matrícula durant peticions, edició i conflictes, quatre tipus, Moodle, certificat, factures, OTP, SIF OFF/403 i moviments per origen/destí. Sense merge ni desplegament.

## 2026-11-21 (abast aclarit el 2026-11-22) · DEC-UI-FORM-AUTOCOMPLETE-OFF-2026-11-21-01 — Desactivar l'autocompletat només als formularis WEB d'inscripció i facturació

**ACORDADA AMB ACLARIMENT EXPRESSAMENT APROVAT PER LA RESPONSABLE (22/11/2026):** aplicar `autocomplete="off"` a tots els camps editables dels formularis WEB de CURS, PACK, GRUP i facturació, inclosos els carregats per AJAX. **INTRANET QUEDA EXCLOSA**: hi emplena les dades l'equip i es manté el seu comportament d'autocompletat sense canvis. No esborra preemplenament del servidor ni impedeix tècnicament tots els autocompletats del navegador; no toca copiar/enganxar, Redsys ni regles fiscals. **Codi WEB en branca; validació navegadors/HTTP, merge i desplegament pendents.** [Decisió i prova](DEC-UI-FORM-AUTOCOMPLETE-OFF-2026-11-21-01.md).

---

## 2026-11-20 · DEC-WEB-CONFIRMACIO-CORREU-SENSE-ENGANXAR-2026-11-20-01 — Reentrada manual del correu de confirmació

**PARCIALMENT SUPERADA (només facturació) PER [DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01](DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.md) (30/12/2026).** Es conserva l'antecedent i els controls d'integritat de factures emeses.

**ACORDADA expressament per la responsable:** impedir enganxar en el camp de confirmació de correu a les inscripcions normal, PACK i GRUP i a la confirmació de facturació pública. A facturació, incorporar camp absent, reentrada obligatòria i comprovació de coincidència al servidor. GRUP no preomple el camp. El correu principal i els pagaments no canvien. **INTRANET exclosa expressament, inclosa la facturació manual: sense bloqueig d'enganxar, ni ara ni en formularis futurs.** **Implementada en branca; QA real, FTP i desplegament pendents.** [Decisió](DEC-WEB-CONFIRMACIO-CORREU-SENSE-ENGANXAR-2026-11-20-01.md).

---

## 2026-11-20 · DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01 — Recuperar certificats acadèmics amb descàrrega segura a INTRA DEV

**ACORDADA expressament per la responsable:** recuperar la previsualització i descàrrega de certificats a Consulta alumne, conservant el generador i les plantilles originals, el control acadèmic i l'anotació `OBS CERT` després d'una descàrrega correcta. Nou endpoint privat GET de previsualització i POST de PDF amb sessió, ACL, CSRF i comprovació d'elegibilitat, PDF generat en memòria sense escriure ni esborrar fitxers públics. Dompdf 3.1.0 i fons acadèmic originals es promocionen al canal DEV, fora del DocumentRoot en el cas de les llibreries. **Implementat a la PR #1956, prova estàtica de contracte PASS; lint PHP, MySQL, PDF real, HTML visual i FTP pendents. No es fusiona ni desplega.** [Decisió detallada](DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01.md).


**Actualització d'implementació (23/11/2026):** la previsualització GET esmentada a l'acord històric s'ha substituït per **POST de només lectura amb sessió, permís READ, origen i CSRF**, per no incloure l'ID de matrícula a la URL. La descàrrega és POST amb permís WRITE i l'anotació `OBS CERT` es manté després de renderitzar el PDF. El llistat d'alumnes evita reutilitzar noms de files anteriors en DNI inexistents. PR #1956 encara **Draft, sense QA PHP/HTTP/MySQL/PDF real ni desplegament**.

---

## 2026-11-20 · DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01 — Ocultar detall i edició d’alumne pendents; reutilitzar generació de certificats

**ACORDADA per la responsable:** a Consulta alumne DEV, mantenir cerca, llistat i dades personals de lectura, però ocultar la informació detallada de matrícula i l'edició personal fins a reconciliació. Retirar també les accions HTTP corresponents (`enrollment` i `contact`), no només els botons. Canvi de curs i baixa continuen deshabilitats; els camps econòmics no s'editen des d'aquí. El generador de certificats és acadèmic i reutilitzable: cal adaptar-ne només el lliurament i la gestió segura de temporals, no reescriure plantilles ni integrar-lo al SIF. **Implementat en branca, prova estàtica 34 PASS; PHP/HTTP/MySQL/FTP i desplegament pendents.** [Decisió i traçabilitat](DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01.md).

---
## 20/11/2026 · PR #1954 · Motiu AEAT, auditoria d'actor i preparació QA PHP
**Ampliació de DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 en branca DRAFT:** operation_description deriva del motiu fiscal humà i no de la concatenació de 30 conceptes; el guard de F1 pendent el compara amb l'operació original; l'emissor limita l'actor HMAC a factura.CREATED_BY (80). El resguard exigeix que ACTOR_ID de l'auditoria pagada/pendent coincideixi amb l'actor fiscal. QA pura PAY preparada amb 7 controls PHP, TOKEN_PARSE d'11 fitxers i resultats limitats a codis QA_* privats. Preflight comprova també l'esquema crític i la custòdia PDF, sense DDL/SMTP/AEAT. **PROVES NATIVES NO EXECUTADES; NO-GO** de desplegament i hard-503. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md).

## 20/11/2026 · Enduriment d'F1 manual i QA pura a Comvive
PR #1954 DRAFT: límit fiscal CONCEPTE de 180, DETALL independent, adreça alineada amb la fitxa d'entitat, data de servei real vs data d'avançament bancari declarat (revisió humana obligatòria), i política SIF expressa per F1 independent pendent. Preparat el cron DEV sif/scripts/cron/factures-manuals-qa-pura.php, autocontingut i sense PDO real/SMTP, amb heartbeat privat MANUAL_INVOICE_PURE_QA; NO EXECUTAT. Continuen pendents proves PHP/DB/HTTP reals i l'acceptació fiscal, flags OFF, cap 503 eliminat. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md).

## 20/11/2026 · Preflight Comvive de factures manuals
**Preparat en PR #1954 DRAFT:** sif/scripts/cron/factures-manuals-preflight.php, CLI DEV sense arguments, inspecció de només lectura amb informe privat manual-invoice-preflight-last.json. Comprova taules, classes, manifest i flags SIF, i retorna safe_to_deploy=false sempre. No cobreix flags de la Intranet privada, no executa DDL, pagaments, SMTP, AEAT o PDF. Encara NO EXECUTAT a Comvive. [Runbook](../../documentacio/04-casos-us/FACTURA-MANUAL/2026-11-15-primera-integracio-intra-dev.md).

## 20/11/2026 · DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 — cobrament posterior via UC002
**Codi candidat en PR #1954 DRAFT:** l'únic PaymentService del SIF admet una excepció gated per a la F1 independent prèvia amb auditoria vàlida, pagament manual BBVA/Caixa verificat per l'operador, idempotència i assignació a la mateixa F1. Uc002ManualInvoiceScopeGuard comprova l'origen de veritat del SIF; un camp de navegador no atorga la identitat. El SIF no projecta WEB ni emails CURS d'aquesta operació. **SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED=0**, UC002 manté hard-503 i no s'han executat tests MySQL/HTTP ni desplegament. El circuit global UC002 continua pendent de QA. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md).

## 20/11/2026 · PR #1954 · Factura independent pendent sense escriptor nou de cobrament
**Continuació explícita** de DEC-INTRA-FACTURA-MANUAL-2026-11-15-01. F1 independent sense cobrament, només servei ja efectuat amb data real/confirmació i flag SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED=0, auditoria específica i UC069/resguard al COMMIT; sense crear CHARGE/UUID_PAYMENT/INSCRIPCIO. STATUS calcula saldo informatiu des del SIF. La via de pagament posterior és UC002 Passar pagaments (503 incondicional encara vigent): NO s'ha declarat resolta. Cal validació fiscal dels supòsits i proves reals abans de GO. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md) · [Runbook](../../documentacio/04-casos-us/FACTURA-MANUAL/2026-11-15-primera-integracio-intra-dev.md).

## 20/11/2026 — UC069 confirmació fiscal en factura manual independent (PR #1954)
**SUPERADA PARCIALMENT EN CODI** la mancança del productor UC069: la confirmació SIF PREVIEW/ISSUE genera billing_profile_history FACTURA i audit UC069 en el mateix COMMIT que F1+CHARGE, sense ID_INSCRIPCIO fictici ni consentiment retroactiu. Uc049FiscalMailRecipientResolver revalida abans d'encolar i abans de SMTP. **NO PROVAT** MySQL, PHP CLI, HMAC real ni PDF/AEAT/SMTP; flags OFF i no desplegat. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md).

## 20/11/2026 — correu factura manual: cron privat i UC049
**Implementat només en PR #1954 (DRAFT):** cron privat correus-factures-manuals amb el worker UC058 de scope tancat, heartbeat separat i SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED=0. No configurat a Comvive. El CONTACT opcional es comprova amb Uc049FiscalMailRecipientResolver, ALTA i confirmació UC069 específica; aquesta evidència no s'ha acreditat encara per a l'emissor independent. Sense aquesta evidència no s'envia. No s'han retirat els 503 ni s'ha executat SMTP/AEAT/PDF real. Traça a DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 i al runbook FACTURA-MANUAL.

## 20/11/2026 · DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 — resguard i enviament opcional postcommit

**Encàrrec expressament confirmat:** «resolem els bloquejos doncs». Continuació de PR #1954 sobre main actual; sense aprovació d'activació/FTP. **CODIFICAT EN BRANCA:** resguard fix a outbox dins transacció F1+CHARGE, composer PDF verificat i worker UC058 compartit, envia opcionalment només CONTACT fiscal o gestio@prisma.cat després de PDF READY, recupera comanda després de recàrrega sense segona factura ni CHARGE. Modes i URL PAY documentats. **NO resolt:** factura independent pendent, UC004, UC002 i UC023 (hard-503), qualificació fiscal i proves reals. Flags OFF. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md) · [Runbook](../../documentacio/04-casos-us/FACTURA-MANUAL/2026-11-15-primera-integracio-intra-dev.md). **Estat:** documentat i desenvolupat en branca; inspecció estática/JS només; no verificat ni desplegat.

## 20/11/2026 · DEC-INTRA-FACTURA-MANUAL-2026-11-15-01 — Reconciliació amb main i URL PAY

**Confirmació expressa de la responsable (20/11):** PAY té la URL pública `https://pay.prisma.cat/`, no `https://pay.prisma.cat/sif`; `sif/` és la carpeta del repositori i `sif/public/` el DocumentRoot. DEV = `https://pay-dev.prisma.cat/`, PRE = `https://pay-pre.prisma.cat/`. El servei de factura manual comunica des de la Intranet per API HMAC directament a `/api/factures/manual-workspace.php`. **Encàrrec d'implementació:** recuperar el codi de PR #1812 i revisar el `main` vigent. El motiu/referència queda obligatori i auditat, amb base funcional INDEPENDENT + transferència revisada. **NO s'activen** els emissors d'UC-004/023 ni l'escriptor de cobraments UC-002 (continuen amb hard-503), ni SMTP: completar les altres modalitats i el resguard exigeix integració i proves independents. [Decisió](DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.md) · [Runbook de conciliació](../../documentacio/04-casos-us/FACTURA-MANUAL/2026-11-15-primera-integracio-intra-dev.md). **Documentat:** sí; **implementat:** branca `feat/manual-invoice-main-reconcile-20261120`; **provat:** només inspecció de codi i sintaxi JS aïllada; **verificat/desplegat:** no. **PENDENT VALIDACIÓ FISCAL** per règims no qualificats i data d'operació.

## 2026-11-19 · DEC-UC014-PAY-RETORN-CURS-CORREU-5MIN-2026-11-19-01 — CURS: avís del correu en uns 5 minuts

**ACORDADA expressament per la responsable:** quan la confirmació de CURS té estat CONFIRMED, mantenir els textos de cobrament i fraccionament i substituir l'avís tècnic sobre PDF/SMTP per «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.». Només és una estimació, no una garantia de lliurament; estats pendents, revisió, cancel·lats o rebutjats no l'han de mostrar. **SUPERADA PARCIALMENT** la línia «Límit documental» de la decisió CURS del 12/11, sense tocar l'arquitectura ni els controls de cobrament. Codi WEB i miralls PAY, manifest i regressions actualitzats; **sense acreditació de QA d'entorn ni desplegament**. [Decisió i límits](DEC-UC014-PAY-RETORN-CURS-CORREU-5MIN-2026-11-19-01.md).

---

## 2026-11-18 · DEC-WEB-GRUP-MAIL-CURT-FIRMA-FORMACIO-2026-11-18-01 — Títols discrets al correu curt GRUP i adreça de privacitat unificada

**ACORDADA expressament per la responsable:** les capçaleres de les seccions del correu curt GRUP han de tenir la mateixa mida que el text, sense `h2`/`h3` sobredimensionats, i la signatura/avís de protecció de dades dels correus operatius revisats ha d'indicar `atencio.usuari@formacio.prisma.cat`. No canviar el From, Reply-To, destinataris, credencials SMTP, contingut comercial, matrícula, Redsys ni facturació. Inclou WEB, mirall privat PAY, Intranet i una plantilla SIF de descomptes; `original/` continua immutable. **Documentat i implementat en branca; prova estàtica de contracte; HTML real de clients, SMTP, FTP i desplegament pendents.** [Decisió i abast](DEC-WEB-GRUP-MAIL-CURT-FIRMA-FORMACIO-2026-11-18-01.md).

---

## 2026-11-18 · DEC-UC020-AP-DOCUMENT-PREVIEW-2026-11-18-01 — Evitar «Alumne PrisMa» residual en canviar document

**CORRECCIÓ DE PARITAT acordada arran de la incidència reportada:** el formulari invalida el càlcul, el tipus 1 i l'import visual anterior en començar a editar DNI/NIE/passaport, canviar-ne el tipus o deixar-lo buit/no vàlid; mostra només el preu base pendent de verificació i bloqueja la confirmació fins a una resposta nova del servidor. El codi original ja acceptava pagament, regal o `GENERAT=1`: no es modifica l'elegibilitat d'AP ni cap flux fiscal. **Implementat en branca; prova sintètica V8 limitada; MySQL/HTTP, verificació de la dada concreta, merge i desplegament pendents.** [Decisió i proves](DEC-UC020-AP-DOCUMENT-PREVIEW-2026-11-18-01.md).

---

## 2026-11-18 · DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02 — Restaurar el formulari i corregir només l'espai

**ACORDADA per aclariment exprés de la responsable:** recuperar el disseny previ a #1947 de tots els camps i dels errors del modal GRUP. L'únic canvi nou és reduir l'alçada buida de les etiquetes de document en pantalles amples (`2.5rem → 1.25rem`), amb l'espai per a text de dues línies conservat en resolucions estretes. **Codi candidat en branca; QA visual/HTTP i FTP pendents.** [Decisió](DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02.md).

---

## 2026-11-18 · DEC-WEB-GRUP-MODAL-DADES-ERRORS-INLINE-2026-11-18-01 — Proposta errònia de redisseny GRUP (SUPERADA)

**SUPERADA PER DEC-WEB-GRUP-MODAL-ESPAI-DOCUMENT-2026-11-18-02:** la PR #1947 va modificar etiquetes i errors sense que la responsable ho hagués demanat, i va generar una regressió visual. S'ha ordenat recuperar la versió anterior; es conserva només l'històric de la interpretació errònia. [Històric](DEC-WEB-GRUP-MODAL-DADES-ERRORS-INLINE-2026-11-18-01.md).

---

## 2026-11-18 · DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01 — Correus d'incidència dels crons Comvive

**ACORDADA a petició de la responsable:** monitoritzar els informes privats dels 13 àlies /scripts/cron amb un supervisor OFF per defecte, alertes agrupades i deduplicades, detecció de fallades/revisió i heartbeat opcional dels crons realment programats. No tocar fluxos fiscals ni cobraments. **Implementat en branca; proves reals, SMTP, FTP i alta del cron pendents.** [Decisió](DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01.md).

---

## 2026-11-18 · DEC-UC088-RETORN-RECEPTOR-PARITAT-CURS-2026-11-18-01 — Confirmació per receptor amb presentació de CURS i saldo real

**ACORDADA per petició de paritat visual:** el retorn PACK/GRUP per receptor manté els missatges de CURS, avís de correu de ~5 minuts i lectura autoritativa de l'intent. La consulta de compra només es mostra com a saldo pendent si el SIF retorna pendent positiu; saldo zero l'oculta i error de lectura només permet una consulta neutra, sense afirmar un deute. No canvia cap cobrament, factura, Redsys, consentiment o emissió. **Codi candidat en branca; proves natives, HTTP, FTP i desplegament pendents.** [Decisió i proves](DEC-UC088-RETORN-RECEPTOR-PARITAT-CURS-2026-11-18-01.md).

---

## 2026-11-17 · DEC-GIT-PREPROD-PROD-2026-11-17-01 — Branques `preprod` i `prod` de VeriFactu

**ACORDADA expressament per la responsable:** crear les dues branques al repositori `verifactu`. **IMPLEMENTAT I VERIFICAT A GITHUB:** `preprod` i `prod` inicialitzades a `1b28f90793641535ab526eeb8b560cdb8b73494a`, el mateix SHA de `main` comprovat després de crear-les. `main` i el codi es conserven. La base inicial de `prod` encara no està qualificada com a release productiva; la promoció manté DEV/TEST → PRE → GO/NO-GO → PROD. [Decisió, aprovació, papers de les branques i límits](DEC-GIT-PREPROD-PROD-2026-11-17-01.md). Integració canònica acreditada per l'estat de fusió de la [PR #1914](https://github.com/orgmeriemprismacat-del/verifactu/pull/1914); proves de producte, proteccions de branca, automatització i desplegaments PRE/PROD no acreditats per aquesta operació.

---

## 2026-11-17 · DEC-INTRA-DEV-RECUPERACIO-CLAUS-2026-11-17-01 — Contrasenyes de dos comptes a INTRA DEV sense accedir al panell

**ACORDADA expressament:** preparar la creació/restabliment segur de contrasenya dels comptes existents `45171998` i `40360802` a `intra_dev` mentre no és possible accedir al login. Eina HTML local sense xarxa, compatibilitat amb el format legacy vigent, SQL exactament acotat a `ID + USUARI`, inicialització només quan és buida per defecte i restabliment només amb selecció expressa. Login autoritzat posteriorment exclusivament si els dos ID reals s'han verificat a la BD i fixat al JSON privat V2; cap privilegi nou, cap endpoint públic, cap clau al repositori, ni cap canvi PRE/PROD. No resol altres errors 503 del hosting. [Decisió](DEC-INTRA-DEV-RECUPERACIO-CLAUS-2026-11-17-01.md) · [Runbook](../../intranet/tools/dev-password-recovery/README.md). **Codi en PR; SQL real, FTP, validació HTTP i desplegament pendents.**

---

## 2026-11-17 · DEC-PAY-RETORNS-PACK-GRUP-CORREU-5MIN-2026-11-17-01 — Confirmació de PACK i GRUP amb avís del correu

**ACORDADA expressament per la responsable:** als retorns clàssics de PACK i GRUP amb cobrament `CONFIRMED`, mostrar «El pagament s’ha registrat correctament», «Hem rebut correctament el teu pagament.» i «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.». Retirar els avisos interns sobre SIF/PDF de la pantalla d'èxit i simplificar els textos inicials de comprovació. Només s'informa del rebut actual: no es garanteix ni el termini SMTP ni el saldo global. Complementa el canvi ja aplicat al retorn de receptor fiscal. **Codi i miralls PAY amb manifest en branca; QA real i desplegament pendents.** [Decisió](DEC-PAY-RETORNS-PACK-GRUP-CORREU-5MIN-2026-11-17-01.md).

---

## 2026-11-17 · DEC-UC020B-CORREU-CURT-ASSUMPTE-TITOL-2026-11-17-01 — Assumpte neutre i títol llegible al correu curt

**ACORDADA expressament:** Inscripcions conserva «Inscripció CODI MES + O», sense «revisió documental», i el títol del curs es mostra sense entitats HTML literals. Els tres avisos, l'outbox idempotent, l'avís de validació al cos, l'aïllament DEV i la barrera de pagament no canvien. [Decisió i proves](DEC-UC020B-CORREU-CURT-ASSUMPTE-TITOL-2026-11-17-01.md). **Implementada en branca; proves natives, HTTP/SMTP/FTP i desplegament pendents.**

---

## 2026-11-17 · DEC-WEB-PRE-INSCRIPCIO-SALDO-OFF-2026-11-17-01 — ocultar el saldo a la inscripció de WEB-PRE

**ACORDADA expressament:** a WEB-PRE no s'ha de veure el bloc «Utilitzar el meu saldo» ni la simulació, els imports, caselles o avisos associats. La política PHP força `off` si l'entorn, la BD o el host indiquen PRE, fins i tot amb `WEB_CREDIT_BALANCE_MODE=real`; DEV i PROD no canvien, ni tampoc el SIF, el preu ni Redsys. **SUPERADA PARCIALMENT** l'opció `real` teòrica a PRE de DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01. [Decisió i proves](DEC-WEB-PRE-INSCRIPCIO-SALDO-OFF-2026-11-17-01.md). **Implementat en branca; PHP/HTTP/FTP PRE i desplegament pendents de validar.**

---

## 2026-11-17 · DEC-UI-NIF-ETIQUETES-FISCALS-2026-11-17-01 — Etiqueta única «NIF» als formularis fiscals

**ACORDADA expressament per la responsable:** unificar a «NIF» les etiquetes fiscals visibles «DNI/NIF» i «NIF/CIF» dels formularis de CURS, PACK, GRUP, receptor, REGAL i intranet, sense tocar identificadors interns, validacions ni el tractament dels documents estrangers. [Decisió i traçabilitat](DEC-UI-NIF-ETIQUETES-FISCALS-2026-11-17-01.md). **Codi proposat en aquesta PR; QA HTTP, tests natius i desplegament pendents.**

---

## 2026-11-17 · DEC-AEAT-LOT20-2026-11-17-01 — un SOAP amb 20 registres fiscals, amb cadència AEAT

**ACORDADA expressament:** «mentre en facis 20 cada minut ... que no siguin menys» → definir capacitat nominal de 20 registres per petició i per cron, sempre que n'hi hagi almenys 20 elegibles, el control de flux ho permeti i no hi hagi dependències bloquejades. No fabricar registres, ajornar els paquets inferiors a 20 ni superar l'espera AEAT. Candidat DEV/TEST independent, OFF i separat del worker fiscal existent; parser de resposta per factura, evidències per intent, FIFO i transacció de resultat conjunta. **No desplegat ni integrat; validació MySQL8/AEAT TEST pendent.** [Decisió completa](DEC-AEAT-LOT20-2026-11-17-01.md) · [Guia de prova](../../documentacio/07-operacio-i-desplegaments/AEAT-LOT20-DEV-2026-11-17.md).

---

## 2026-11-17 · DEC-SIF-CRON-LOTS-IDEMPOTENTS-2026-11-17-01 — múltiples avisos SMTP per execució sense duplicar enviaments

**ACORDADA expressament:** enviar en una mateixa execució els correus pendents d'un expedient (alumne/Secretaria i altres notificacions), sense esperar un minut entre registres i sense reintents automàtics de SMTP ambigu. Límits: 20 avisos per worker i 45 s abans d'iniciar un altre enviament; PDF fins a 10. Es conserva `PENDING → SENDING → SENT`, bloqueig transaccional, revalidació postclaim, claus d'idempotència i revisió de `SENDING/FAILED`. AEAT continua serial amb espera mínima de 60 s i Redsys conserva 10. **Codi separat i preparat per integrar: els processos antics es mantenen byte-idèntics; proves MySQL/SMTP i desplegament pendents.** [Decisió](DEC-SIF-CRON-LOTS-IDEMPOTENTS-2026-11-17-01.md).

---

## 2026-11-17 · DEC-UC058-PACK-CORREU-PARITAT-2026-11-17-01 — Confirmació original de pagament PACK

**ACORDADA expressament per la responsable:** recuperar el correu de confirmació de pagament PACK de PrisMa: salutació amb el nom real, noms dels cursos en blau PrisMa amb enllaç segur a la fitxa WEB de l'entorn, hores per curs i dates en negreta, requadre blau amb data i hora del pagament, indicacions d'accés al campus segons inici del primer curs i estat d'inscripció («rebreu», «heu rebut», «en menys de 24 hores laborables» quan escau), singular per a un únic PDF realment adjunt i plural per a més d'un, sense perdre el saldo fraccionat. No alterar els payloads idempotents, ni el circuit de PDF fiscal, ni Redsys/AEAT. [Decisió i límits](DEC-UC058-PACK-CORREU-PARITAT-2026-11-17-01.md). **IMPLEMENTAT A `main` via PR #1910 (squash `03aa0fe7a6938c6a18099be7d9aa4fc5ebb7afb3`); QA estàtica PASS, tests natius PHP i MySQL/SMTP/DEV/PRE/FTP pendents; NO desplegat a producció.**

---

## 2026-11-17 · DEC-UC088-EDITOR-FISCAL-COM-CURS-2026-11-17-01 — Edició PACK/GRUP amb el disseny de CURS

**ACORDADA expressament per la responsable:** la pantalla «Modificar dades fiscals» de PACK/GRUP només ha de mostrar els dos paràgrafs introductoris aprovats, els camps fiscals i el mateix avís legal que CURS. Retirades la selecció ordinària d'inscripcions, el selector visual de font fiscal i el bloc de pagador declarat. **La selecció de fraccions/receptors i l'import es conserven en un desplegable opcional** per no perdre funcionalitat. Es preserven pagador d'origen (GRUP `nif`, PACK `dni`, proposta SIF única quan escau), CSRF/nonce, un receptor per rebut, validació de saldo i idempotència. **Supersedeix només la presentació visual** de DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01; no canvia les regles fiscals de DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01 ni el fraccionament. [Decisió, proves i límits](DEC-UC088-EDITOR-FISCAL-COM-CURS-2026-11-17-01.md). Codi preparat; les proves HTTP/PHP natives i el desplegament requereixen verificació separada.

---

## 2026-11-17 · DEC-PAY-RETORN-RECEPTOR-CORREU-5MIN-2026-11-17-01 — Avís de correu al retorn confirmat PACK/GRUP

**ACORDADA expressament per la responsable:** després de confirmar el cobrament, mostrar «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.», sense garantir cap màxim ni afirmar que el correu s'ha enviat. Retirar l'avís tècnic sobre PDF/SMTP i no extrapolar el saldo global a partir d'un sol rebut. No canvia SIF, Redsys, workers ni facturació. [Decisió, motiu i límits](DEC-PAY-RETORN-RECEPTOR-CORREU-5MIN-2026-11-17-01.md). **IMPLEMENTAT en branca**; verificació PHP/DOM real, HTTP/SMTP i FTP pendents.

---

## 2026-11-17 · DEC-UC1764-MASCARA-CORREU-OTP-2026-11-17-01 — Adreça emmascarada al codi d'accés de CURS, PACK i GRUP

**ACORDADA expressament:** mostrar després de l'acceptació SMTP el correu de destinació real emmascarat amb tres caràcters inicials com a màxim, quatre asteriscs i el domini intacte. En DEV es mostra la bústia QA efectiva, no el contacte de matrícula. Sense retorn de l'adreça completa ni canvis a l'autorització o a Redsys. [Decisió i límits](DEC-UC1764-MASCARA-CORREU-OTP-2026-11-17-01.md). **IMPLEMENTAT a `main` via PR #1908 (squash `75f6682d0dd42b710cdd3eeca1699101ec911366`); prova pura PHP i contrast estàtic WEB/PAY PASS; HTTP/SMTP DEV, CI i desplegament pendents.**

---

## 2026-11-17 · DEC-INTRA-DESCOMPTES-BOTO-OBTENIR-RESULTATS-2026-11-17-01 — També el botó «Obtenir» al bloc de resultats

**ACORDADA expressament:** el botó «Obtenir enllaç de pagament» ha de baixar al bloc «Resultats i incidències» de cada inscripció, igual que el vincle activat a la PR #1902; no ha de quedar sota «APLICAT». El botó està ocult abans de resoldre la validació i visible en completar-la; el bloc ha de seguir visible per poder-lo clicar. **SUPERA PARCIALMENT** la ubicació del botó de DEC-INTRA-DESCOMPTES-FEEDBACK-ENLLAC-2026-11-17-01. [Decisió i límits](DEC-INTRA-DESCOMPTES-BOTO-OBTENIR-RESULTATS-2026-11-17-01.md). **IMPLEMENTAT a `main` per la PR #1903 (squash `fe5331ae24667f7a32abe729ff9b82d8784aa7cf`); proves DOM/HTTP i desplegament pendents.**

---

## 2026-11-17 · DEC-INTRA-DESCOMPTES-FEEDBACK-ENLLAC-2026-11-17-01 — Estat d'avisos concís i enllaç de pagament al resultat

**ACORDADA expressament per la responsable:** retirar les dues línies «Alumne/Secretaria: Avís registrat; enviament no consultat» que no es refresquen i traslladar el vincle «Obrir enllaç de pagament» de sota el botó a «Resultats i incidències» de la inscripció, només després d'obtenir-lo i validar-lo. Continua el resum de validació i d'incidències; no canvia el worker de correus, el circuit de pagament ni l'ACL. **SUPERA PARCIALMENT** el detall per destinatari de DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01. [Decisió i límits](DEC-INTRA-DESCOMPTES-FEEDBACK-ENLLAC-2026-11-17-01.md). **IMPLEMENTAT A `main` via PR #1902 (squash `099d9272fdc392c053bb28a85ff43b55fa088ed9`); proves DOM/E2E i desplegament pendents.**

---

## 2026-11-17 · DEC-UC020B-KEYENCRIPTAR-LEGACY-PARITAT-2026-11-17-01 — invitacions documentals compatibles amb la clau WEB existent

**ACORDADA expressament per la responsable («ja es fa servir a per tot arreu la key d'encriptacio... arregla-ho»):** la generació de l'enllaç reutilitzable de correu UC020b/UC116 ha de fer servir exactament la `keyEncriptar` existent, igual que el lector PAY, sense imposar un mínim unilateral de 8 bytes que rebutja la clau legacy activa de 6. No es canvia `web_dev.params` ni el lector d'enllaços, no se salta l'OTP ni els guards SIF; els avisos 55–58 resten pendents fins a confirmar el desplegament. **RISC EXPLÍCIT:** clau legacy curta, migració a secrets forts versionats pendent de decisió i disseny, no afegir seguretat fictícia. [Decisió i límits](DEC-UC020B-KEYENCRIPTAR-LEGACY-PARITAT-2026-11-17-01.md) · [PR #1894](https://github.com/orgmeriemprismacat-del/verifactu/pull/1894). **Implementació candidata; PHP de parella AES/HMAC sintètic PASS; E2E/FTP/SMTP pendents.**

---

## 2026-11-17 · DEC-WEB-UC020B-ORFE-125400-2026-11-17-01 — quarantena segura d'un rebut sense matrícula

**ACORDADA PER OBJECTIU («DONCS ARREGLAHO»):** reconciliar l'orfe WEB `ID_INSC=125400` sense esborrar traça ni tocar `idpag_sequence` (LAST_IDPAG 3000016 > MAX 3000013 és una reserva admissible). Les consultes prèvies WEB i SIF han de demostrar que el rebut no té matrícula, projecció, notificacions, rebuts comercials/UC107, intents UC106 ni SIF/UC116 relacionats. Només si els resultats són zero es pot posar el rebut en quarantena auditada i alliberar la seva `ACADEMIC_KEY`. **No s'ha executat la mutació, ni hi ha prova de SIF net; el SQL està apagat per defecte.** [Decisió](DEC-WEB-UC020B-ORFE-125400-2026-11-17-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-UC020B-ORPHAN-125400-RECUPERACIO-2026-11-17.md).

---

## 2026-11-16 · DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01 — elecció de dades fiscals sempre visible en PACK/GRUP

**ACORDADA expressament per la responsable:** cada nou pagament PACK/GRUP ha de passar obligatòriament per l'opció de **confirmar les dades fiscals de la inscripció o introduir-ne unes altres**, abans del resum final i abans de Redsys, fins i tot quan hi hagi una revisió anterior no llançada. La confirmació no és automàtica per tenir dades suggerides; el pagador i el receptor són figures diferents. Els intents bancaris ja iniciats continuen congelats i només es reprenen/consulten, sense recrear-los. [Decisió completa](DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01.md). **Implementació candidata en branca** `fix/uc088-required-fiscal-choice-pack-group-20261116`; proves i desplegament pendents.

---

## 2026-11-17 · DEC-UC020B-FRACCIONAMENT-2026-11-17-01 — matrícula amb descompte documental i fraccionament

**ACORDADA expressament per la responsable («el que no entenc es perque ho prohibeix. ho podem habilitar?»):** els descomptes documentals tipus 5–8 admeten sol·licitar fraccionament. El writer UC020b registra `FRACCIONAT=1` i vincula la modalitat al rebut immutable WEB/SIF; Secretaria ha d'aprovar abans de qualsevol cobrament, i les fraccions es liquidaran per les regles ordinàries, sobre el preu net aprovat. Es conserva la prohibició d'altres acumulacions i el bloqueig de Redsys/factures mentre `VALID_DESC=0`. **SUPERADA PARCIALMENT** l'exclusió específica del dossier UC020b/30, no la resta de guards. [Decisió](DEC-UC020B-FRACCIONAMENT-2026-11-17-01.md) · [PR #1890](https://github.com/orgmeriemprismacat-del/verifactu/pull/1890). **PR #1890 FUSIONADA A MAIN** (`a0a229fe34f847fabdfb35e249fb6ac6fd3b75dd`), 54/54 comprovacions PHP natives del guard i 22/22 controls estàtics PASS. **No és autorització de desplegament ni cobrament prevalidació:** MySQL8, HTTP, Redsys i validació fiscal E2E pendents.

---

## 2026-11-16 · DEC-WEB-GRUP-UC091-MEMBER-PARITY-2026-11-16-01 — GRUP: mateix curs/import i motiu concret del 503

**ACORDADA expressament («fem això»):** el codi del curs de l'oferta signada GET/POST es conserva idèntic en l'INSERT acadèmic, sense convertir-lo a majúscules posteriorment; `A_PAGAR DECIMAL(10,2)` es converteix a text canònic de cèntims i es vincula amb mysqli `s`, contrastat amb el preu UC091 abans de reservar UC107/IDPAG. El guard `FOR UPDATE` de UC091 conserva l'estrictesa i ara informa només del **camp de discrepància** amb codi controlat en logs i capçaleres DEV. `INSC CURS` a `web_dev` ja té `DEFAULT '0'` i no es modifica. Els rebuts `GRUP/ID_RESERVED` anteriors **no s'eliminen ni es reconcilien automàticament**; continua vigent `DEC-WEB-GRUP-UC107-PENDING-ERROR-2026-11-16-01`. [Decisió i proves](DEC-WEB-GRUP-UC091-MEMBER-PARITY-2026-11-16-01.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-GRUP-503-2026-11-14.md). **Integrat a `main` via [PR #1887](https://github.com/orgmeriemprismacat-del/verifactu/pull/1887) (`1a7ee9781c93a8d087759e7e96e9214675f30912`);** validació PHP/MySQL8/HTTP/FTP i desplegament pendents.

---

## 2026-11-16 · DEC-UC014-CONTINUITAT-DESTINATARI-FRACCIONS-2026-11-16-01 — mateixa matrícula, mateix receptor fiscal

**SUPERADA PER [DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01](DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.md) (30/12/2026).** Es conserva l'antecedent i els controls d'integritat de factures emeses.

**ACORDADA expressament per la responsable:** quan una matrícula individual CURS fraccionada ja té una F1 anterior, cada nou cobrament manté el destinatari fiscal de la prestació. Es revisa la nova informació de facturació contra l'ALTA original abans del consentiment final i abans d'enviar a Redsys. Si el destinatari o les dades fiscals són diferents, **alerta i revisió de Secretaria sense nou DS_ORDER**; el pagador material/titular de targeta pot variar. El SIF repeteix el guard a l'intent i al worker. Canviar de destinatari per una mateixa prestació queda pendent de qualificació fiscal, no automàticament permès. **SUPERADA l'extensió tècnica permissiva inicial de #1883 per una única matrícula CURS; DEC-UC088 de separació entre compres diferents PACK/GRUP continua vigent.** [Decisió completa](DEC-UC014-CONTINUITAT-DESTINATARI-FRACCIONS-2026-11-16-01.md) · [PR #1883](https://github.com/orgmeriemprismacat-del/verifactu/pull/1883) · [incident i recuperació](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-UC014-SEGONA-FRACCIO-INCIDENT-2026-11-16.md). **Integrat a main via PR #1883** (`e083c7dd5dd3eeb10a767205b3273bc8e7176ba5`); **38/38 proves PHP sintètiques natives PASS**, però **MySQL/HTTP/FTP/TPV encara NO verificats ni desplegats**; el cobrament bancari incident 837771993415 segueix pendent de conciliació.

---

## 2026-11-16 · UC-014 — Implementació candidata del receptor per fracció (sense decisió nova)

**Incidència bancària real:** matrícula 125374, IDPAG 2000074, DS_ORDER 837771993415 aprovat 0000 amb cua INCIDENT i sense payment_transaction; primera F1 A2026/2942 de 10 EUR confirmada. `CommercialCourseInvoiceCoverageRepository` pot rebutjar la segona F1 perquè compara incondicionalment cada NIF històric amb el NIF de la nova fracció, fins i tot si l'anterior està cobrada. Es proposa conservar la concordança de cada F1 amb la seva pròpia ALTA i validar el receptor només de les factures que el CHARGE actual imputarà, tant abans de Redsys com en la transacció fiscal. **Manté DEC-FRAC-2026-10-11-01 i DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01; no aprova una classificació fiscal nova.** La causa exacta (COVERED_AMOUNT <=0 o receptor diferent) requereix SQL read-only; no s'ha acreditat cap recuperació de l'INCIDENT ni desplegament. **PENDENT VALIDACIÓ FISCAL** un possible canvi de receptor de la mateixa prestació. [Runbook, prova i diagnòstic](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-UC014-SEGONA-FRACCIO-INCIDENT-2026-11-16.md).

---

## 2026-11-16 · DEC-AEAT-INCIDENT-SUPORT-VISUAL-LECTURA-2026-11-16-02 — Avís AEAT només Suport i consulta SIF

**ACORDADA expressament:** el correu d'incidència i de resolució AEAT tindrà requadre blau PrisMa amb plantilla compartida i descripció humana segura del codi de rebuig. Només s'enviarà un avís lògic a suport.informatic@prisma.cat; les notificacions antigues de Secretaria queden en historial i no s'envien de nou. Pablo podrà consultar el panell autenticat d'incidències amb els permisos de l'apartat INTRA i els rols SIF existents (SIF_INCIDENT_READ_ROLES), sense correus ni drets de gestió; cal verificar els seus rols vigents i no ampliar permisos d'altres usuaris accidentalment. **SUPERADA PARCIALMENT** la política anterior de doble destinatari; SMTP DEV amb WEB QA intacte. [Decisió i proves pendents](DEC-AEAT-INCIDENT-SUPORT-VISUAL-LECTURA-2026-11-16-02.md). Codi en branca candidata, sense E2E/FTP confirmats.

## 2026-11-16 · DEC-UC116-MAIL-PAGAMENT-REUTILITZABLE-2026-11-16-01 — Enllaç reutilitzable als correus de validació documental

**ACORDADA funcionalment en diagnosticar el 400 `COURSE_CHECKOUT_TOKEN_EXPIRED`:** els correus de descompte documental amb matrícula validada i import pendent no poden enviar com a invitació l'efímer `CourseCheckoutToken` de 30 minuts. La invitació reutilitza el transport xifrat de matrícula CURS existent; el formulari PAY emet un nou token de 30 min en obrir-la. Es preserven `?view` com a selector intern, la revocació SIF, OTP, els imports i el TPV. USOC i les accions directes d'Intranet no canvien. [Decisió i verificació pendent](DEC-UC116-MAIL-PAGAMENT-REUTILITZABLE-2026-11-16-01.md). **Implementat en branca**, proves PHP/HTTP/SMTP/FTP i desplegament pendents; els correus ja enviats no es corregeixen retroactivament.

---

## 2026-11-16 · DEC-UC091-TRANSACCIO-CONTEXT-WEB-2026-11-16-01 — corregir MySQL 1142 sense root ni performance_schema

**ACORDADA expressament:** substituir els preflights de `performance_schema` de UC091 pel context transaccional gestionat per WEB amb aïllament RR, mateix mysqli, `thread_id` i cicle `begin/commit/rollback`. No canviar credencials, secrets, `ENV` ni permisos MySQL; preservar els locks, HMAC i la recuperació de rebuts UC107 pendents. [Decisió](DEC-UC091-TRANSACCIO-CONTEXT-WEB-2026-11-16-01.md) · PR #1855. Proves PHP/MySQL/HTTP/FTP pendents.

---

## 2026-11-16 · DEC-UC088-RECIPIENT-RETURN-PARITY-2026-11-16-01 — Retorn TPV PACK/GRUP amb experiència de CURS

**ACORDADA per la responsable:** el retorn TPV del receptor PACK/GRUP no ha de semblar una pàgina independent: s'unifica el shell PrisMa, indicador visual, reconsulta automàtica de l'estat SIF i missatges de confirmació amb el retorn del CURS. Es preserven el selector per rebut, la sessió segura, els estats de només lectura i la continuació de saldo amb autoritat vigent, sense crear càrrecs nous ni atribuir entrega de factura/SMTP. [Decisió i traçabilitat](DEC-UC088-RECIPIENT-RETURN-PARITY-2026-11-16-01.md). **Implementat en branca:** paritat dels dos miralls PHP/JS i SHA-256; 15 comprovacions sintètiques V8 superades. Proves Node/PHP, Redsys/HTTP i desplegament PAY-DEV/FTP **pendents**.

---

## 2026-11-16 · DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01 — Confirmació fiscal PACK/GRUP amb disseny PrisMa del CURS

**ACORDADA per la responsable en comparar les captures:** la pantalla de resum de dades fiscals del PACK no ha de semblar una pàgina externa a PrisMa. La plantilla compartida de receptor PACK/GRUP reaprofita la capçalera, el footer, els passos, les targetes de revisió, la tipografia i els botons del CURS. Es conserva el pagament d'un únic destinatari fiscal per rebut, les inscripcions seleccionades i el POST/nonce immutable; **no** s'afegeix una edició insegura d'un rebut ja preparat ni es modifica Redsys/SIF/AEAT. [Decisió, codi i proves](DEC-UC088-PAY-PRISMA-SHELL-2026-11-16-01.md). **Documentat i implementat en branca**, paritat i manifest controlats estàticament; validació PHP/HTTP/FTP de PAY-DEV pendent.

---

## 2026-11-16 · DEC-UC014-RESTAURAR-ESTIL-TRANSFERENCIA-FRACC-2026-11-16-02 — Curs: estètica anterior, fraccionament i document al concepte

**ACORDADA expressament per la responsable:** tornar a la presentació anterior a les PR #1849/#1857, sense wrapper global de 940/1140 px ni targeta bancària afegida. En CURS ordinari amb `VALID_DESC==1` i pendent es mostra transferència tant si és complet com fraccionat, inclòs `TIPUS_DESC==1`. La pantalla identifica el concepte `[CODI]-[MES] + el número del teu NIF/NIE/Passaport`, com el correu. El concepte PACK (`ID_PACK`) i el de GRUP no canvien; ni Redsys, ni el registre del cobrament, ni JASOM. **SUPERADA PARCIALMENT:** DEC-UC014-CHECKOUT-AMPLADA-TRANSFERENCIA-2026-11-16-01; les decisions de resum i formulari d'import continuen vigents. [Decisió detallada](DEC-UC014-RESTAURAR-ESTIL-TRANSFERENCIA-FRACC-2026-11-16-02.md).

---

## 2026-11-16 · DEC-WEB-GRUP-UC107-PENDING-ERROR-2026-11-16-01 — Error de GRUP pendent de conciliació

**ACORDADA PER OBJECTIU (error definit per a un intent no conciliat):** quan el POST d'alta GRUP és rebutjat per `UC107_ATTEMPT_REVIEW_REQUIRED` durant `ENROLLMENT`, exposar `UC107_GROUP_PENDING_RECONCILIATION` amb HTTP 503, referència opaca, missatge útil i recuperació només de lectura, mantenint bloquejat qualsevol reintent d'alta. No confondre'l amb el 409 d'oferta caducada. Evidència WEB-DEV: tres rebuts `GRUP/ID_RESERVED` de `IDPAG 2000067`, sense files confirmades en els journals comercials, però sense prova que es puguin retirar automàticament. **Només tipificació, sense reconciliació, DDL, FTP ni reintents nous.** [Decisió i límits](DEC-WEB-GRUP-UC107-PENDING-ERROR-2026-11-16-01.md); validació d'entorn pendent.

---
## 2026-11-16 · DEC-UC015-PACK-REFERENCIA-IDPACK-2026-11-16-03 — Concepte de transferència PACK amb ID_PACK

**CRITERI VIGENT, aclarit després de la fusió de PR #1852:** el concepte bancari del PACK és **`[ID_PACK] + el número del teu NIF/NIE/Passaport`**, no IDPAG ni `info_pack.CODI`. La pantalla de pagament i el correu fan servir l'ID_PACK numèric de catàleg; IDPAG continua essent el token/enllaç de pagament. L'aclariment supera la decisió intermèdia DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02 i només la referència bancària de DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01; les millores d'UX queden vigents. [Decisió i traçabilitat](DEC-UC015-PACK-REFERENCIA-IDPACK-2026-11-16-03.md). Integració de codi no equival a desplegament; proves HTTP/SMTP/MySQL8/FTP pendents.

---

## 2026-11-16 · DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01 — Bústia WEB de proves única per als avisos interns AEAT en DEV

**ACORDADA per indicació expressa de la responsable:** el worker `comvive-aeat-incident-mail.php` en DEV ha de fer servir `WEB_DEV_SMTP_MODE=redirect` i `WEB_DEV_SMTP_TEST_RECIPIENT` del runtime privat PAY com a **única destinació QA**, sense requerir `SIF_DEV_SMTP_TEST_RECIPIENT` ni el flag global derivat d'aquesta variable. L'autenticació SMTP continua a `web_dev.params.autentificacioSecretaria`; el flag específic `SIF_AEAT_INCIDENT_MAIL_ENABLED=1` és obligatori. No es modifica el carregador compartit ni cap altre worker, i PRE/PROD mantenen els seus gates. [Decisió, motivació i proves](DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01.md). **Només el codi de la branca candidata queda modificat; SMTP real, MySQL8 i desplegament s'han de validar a PAY-DEV.**

---

## 2026-11-16 · DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02 — Concepte de transferència PACK amb IDPAG (HISTÒRICA / SUPERADA)

**ACORDADA expressament per la responsable:** el concepte de transferència/ingrés bancari del PACK ha de ser **`[IDPAG] + el número del teu NIF/NIE/Passaport`**, no `info_pack.CODI`, `ID_PACK` ni `P+ID_PACK`. La pàgina i el correu del PACK utilitzen l'IDPAG de la inscripció; CURS i GRUP no canvien. **SUPERADA PARCIALMENT** la referència bancària de DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01; la resta d'UX segueix vigent. [Nova decisió i traçabilitat](DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02.md). Implementació en branca; proves HTTP/SMTP/FTP pendents.

---

## 2026-11-16 · DEC-UC014-CHECKOUT-AMPLADA-TRANSFERENCIA-2026-11-16-01 — Pagament CURS alineat i transferència condicional

**ACORDADA la millora visual; NO autoritzat canviar la política de cobrament:** limitar l'amplada del checkout CURS a 940 px centrats, amb títol, resum, formulari i verificació del mateix ample. La transferència, quan ja és elegible pel guard existent `VALID_DESC=1` i no `TIPUS_DESC=1` amb fraccionament (i fora del circuit especial JASOM), s'ha de poder trobar des d'un enllaç a la targeta i s'ha de presentar amb el mateix estil. Quan no està disponible, informar-ne i remetre a Secretaria; **no exposar IBAN com si s'hagués autoritzat un cobrament manual**. [Decisió](DEC-UC014-CHECKOUT-AMPLADA-TRANSFERENCIA-2026-11-16-01.md). **Integrat a main via PR #1849** (`3185dd79e0a3af4f488c0505deaeafcd380789e8`); 110 comprovacions de contracte V8 i 14 postfusió, però FTP/HTTP i revisió visual pendents. PRE/PROD no autoritzats.

----

## 2026-11-16 · DEC-MAIL-PAGAMENT-CTA-TEXT-2026-11-16-01 — Correu de pagament amb botó i text pla operatiu

**ACORDADA expressament («fem això»):** les notificacions d'inscripció/validació que ofereixen targeta i transferència presentaran dues opcions llegibles amb botó «Pagar amb targeta», els dos IBAN i el concepte actual, sense mostrar com a text HTML la URL extensa. La URL original continua al `href` i ha de constar completa a l'alternativa `text/plain` de PAY/SIF i WEB SMTP. No escurçament de tokens, ni canvis a imports, Redsys, SMTP, fiscalitat o caducitat. [Decisió, fitxers i QA](DEC-MAIL-PAGAMENT-CTA-TEXT-2026-11-16-01.md). **Documentat i implementat en branca candidata; proves completes, revisió, integració a main, validació de correus reals i FTP pendents.**

---

## 2026-11-16 · DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01 — TARGETA PACK i referència bancària

**ACORDADA expressament:** modernitzar el pagament del PACK com el de CURS (resum de preu, pagat, pendent, formulari centrat, errors visibles i, si està activat el fraccionament, imports ràpids) i utilitzar `info_pack.CODI` —mai `ID_PACK`— amb la indicació del NIF/NIE/passaport al concepte de transferència. Preservar PAY/SIF, Redsys, `PackCheckoutToken`, la confirmació fiscal i el GRUP. L'OTP de CURS no s'afegeix al PACK perquè no té backend autoritzat. [Decisió](DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01.md), [PR #1845](https://github.com/orgmeriemprismacat-del/verifactu/pull/1845) i test `web/tests/uc015_pack_payment_ui_no_db.cjs`. Miralls i SHA-256 inclosos; HTTP/FTP/TPV pendents.

---

## 2026-11-16 · DEC-PAY-GRUP-READONLY-CLOSE-RECOVERY-2026-11-16-01 — Recuperació acotada del tancament repetit al GET GRUP/PACK

**ACORDADA PER OBJECTIU (reparar el 1501 real de GRUP/PACK):** després del fix #1813 i dels diagnòstics #1834, PAY-DEV continua retornant HTTP 503 amb `reason=MYSQLI_STMT_ALREADY_CLOSED stage=ENROLLMENT_SCOPE callsite=OTHER` (16/11/2026 11:19). Es permet **exclusivament** dins del GET autenticat de consulta GRUP/PACK una compatibilitat temporal i delimitada amb `try/finally` per al `closeStmt()` d'una sentència que ja està tancada. Continua **DESCARTAT** silenciar globalment excepcions MySQL o modificar els pagaments. Es registra el caller permès una vegada per GET; altres errors i tota la resta de rutes es mantenen fail-closed. [Decisió i comprovacions](DEC-PAY-GRUP-READONLY-CLOSE-RECOVERY-2026-11-16-01.md). PR #1840 **FUSIONADA a main** (`418d7a07b04fa8d894fa37b7f3e4b9ec2973683b`); PHP/Node natius, MySQL/HTTP de PAY-DEV i FTP encara pendents.

---

## 2026-11-16 · DEC-INTRA-DESCOMPTES-REINTENTS-24H-2026-11-16-01 — Caducitat dels reintents locals i aïllament dels 409

**ACORD FUNCIONAL de correcció («fes això ... caducitat»):** afegir caducitat a la recuperació local de Validar descomptes, aïllar de la cua els reintents de matrícules eliminades/ambigües amb 409 i oferir reconsulta i descart local confirmat. El termini **24 h** és valor tècnic inicial pendent de validació operativa; no s'esborren automàticament requestIds d'operació incerta. Chrome pot restaurar `sessionStorage`, per això el tancament de pestanya no és una garantia. El reintent original, els drets de secretaria i les comprovacions SIF es mantenen. [Decisió detallada](DEC-INTRA-DESCOMPTES-REINTENTS-24H-2026-11-16-01.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-REINTENTS-DIAGNOSTIC-2026-11-16.md). **IMPLEMENTAT I INTEGRAT A `main` via PR #1833, fusió `1f8c01539dae143a28f8614e3f81d3dfd2fad26a`. Proves sintètiques parcials; HTTP/MySQL i FTP de DEV pendents, sense desplegament a PRE/PROD.**

---

## 2026-11-16 · DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01 — Formulari fraccionat alineat, error sota el camp i 10/20/40/total

**ACORDADA expressament per la responsable:** centrar el formulari de l'import i el bloc de verificació en una mateixa columna PrisMa (fins a 720 px), substituir la bafarada «Camp obligatori» per un error llegible sota el camp i oferir els imports ràpids 10 €, 20 €, 40 € i tot el pendent, sense duplicats ni superar el saldo. El camp segueix editable i es mantenen intactes OTP, Redsys, SIF, imports i factures. **Refina parcialment** DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01 únicament en les opcions ràpides i l'estil del formulari. [Decisió](DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01.md). Codi **integrat a main via PR #1839** (`a6e59242a34906ab0a61ae4123c9f86c9fb81e70`); 88 comprovacions de contracte V8 amb mòduls simulats, però verificació visual/FTP a WEB-DEV i PAY-DEV pendent.

----

## 2026-11-16 · DEC-UC020B-HMAC-ROLS-NUMERICS-MAIN-2026-11-16-01 — Integració de la correcció dels rols HMAC numèrics

**ACORDADA expressament per la responsable («integra amb el main»):** fusionar la PR #1827, que corregeix el 403 `SIGNED_ROLES_INVALID` de `bind-approved-amount` preservant `'1'`, `'2'` i `'78'` com a valors string després de normalitzar els rols autenticats. El codi actual retornava enters per l'ús de `array_keys()` en claus numèriques. No es concedeixen rols nous, no es canvia `apartats`, HMAC, grants ni control comercial; la signatura i el payload continuen equivalents. **Integració a `main` autoritzada; sense autorització de FTP, activació, revalidació de matrícula ni PRE/PROD.** El 409 de `manageSensitiveDiscountEvidence.php` es diagnostica per separat. [Diagnòstic i proves pendents](../../documentacio/07-operacio-i-desplegaments/INTRA-PAY-UC020B-HMAC-ROLS-NUMERICS-2026-11-16.md). Estat: documentat, implementat en branca; verificació real de DEV i desplegament pendents.

---

## 2026-11-16 · DEC-PAY-GRUP-CURS-DOUBLE-CLOSE-MAIN-2026-11-16-01 — Integrar a main el fix 1501 del pagament GRUP

**ACORDADA expressament («integra amb el main»):** fusionar la PR #1813 per evitar el segon `closeStmt()` a `Curs::__construct()` quan no hi ha edició elegible, preservant `estat=0`, el codi del checkout, el mirall privat PAY i el manifest SHA-256 coherent. El log de PAY-DEV apunta a `ConnexioBBDD_PreparedStatment.php:274`, però la causalitat exacta del nou 503 encara requereix comprovació. Només integració a `main`; **no** FTP, reintents de cobrament, MySQL/HTTP real, Redsys, AEAT ni PRE/PROD. [Decisió i límits](DEC-PAY-GRUP-CURS-DOUBLE-CLOSE-MAIN-2026-11-16-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-GRUP-CURS-DOUBLE-CLOSE-2026-11-15.md). Proves natives i desplegament DEV pendents.

---

## 2026-11-15 · DEC-PAY-PACK-INFO-MAIN-2026-11-15-01 — Integrar la reparació de confirmació i pagament PACK a main

**ACORDADA expressament («integra»):** autoritzar la fusió de la PR #1810, limitada a la presentació del PACK en WEB i PAY privat, amb miralls i hashes de manifest reconciliats amb els canvis recents de CURS a `main`. Sense FTP, flags, cobrament, SIF, Redsys, SMTP, AEAT ni PRE/PROD; verificació PHP/MySQL/HTTP/TPV i desplegament DEV pendents. [Decisió i garanties](DEC-PAY-PACK-INFO-MAIN-2026-11-15-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-PACK-INFO-RENDER-2026-11-15.md).

---

## 2026-11-15 · DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01 — Restaurar l'avís de matrícula duplicada

**ACORDADA expressament per la responsable:** quan el POST de matrícula CURS (inclòs UC020b) trobi una inscripció existent per DNI, CURS, ANY i MES, amb `INSC CURS` 0 o 1, recuperar l'alerta original de PrisMa («Ja t'has inscrit...»), sense modificar el predicat, duplicar IDPAG ni reobrir el precheck anònim GET. Distingir el duplicat exacte de qualsevol altre 409, preservar el replay de la petició original i escapar nom/dates del curs. **Implementat en branca, proves de navegador/BD i desplegament pendents; privacitat del marcador POST pendent de revisió abans de PRE/PROD.** [Decisió i contracte](DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01.md).

## 2026-11-15 · DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01 — Resum visual Preu / Pagat / Pendent al checkout CURS

**ACORDADA expressament per la responsable:** aplicar el disseny de tres columnes (preu del curs, pagat i pendent) i percentatge/barra de progrés tant al pagament complet com al fraccionat, seguint l'estètica PrisMa ja valorada als correus de pagament. Només les fraccions ofereixen camp editable i imports ràpids. Es preserven OTP, validació de preus server-side, Redsys, SIF, AEAT, correus i rutes. WEB i mirall privat PAY amb manifest de hashes coherent; **no equival a publicació FTP**. [Decisió i estats](DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01.md). Integrat a `main` via PR #1809 (fusió `5a8c8747e1ae2646166c69e24112b9b6422b006a`), reconciliant selectivament la candidata original #1791. Comprovacions estàtiques i sintaxi JS amb V8; proves natives i verificació a PAY-DEV pendents.

----

## 2026-11-15 · DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01 — Integració autoritzada del transport CSRF

**ACORDADA per integrar codi a `main`** el 15/11/2026, per instrucció explícita de la responsable. Tots els tokens que arriben han de coincidir amb la mateixa sessió i es mantenen l'origen i els permisos `apartats` VIEW+EDIT. PR #1800 fusionada (`b541bc2912d192e8b87930e6f22ca282aeec6da9`); NO s'acredita ni autoritza FTP, prova real d'anul·lació o desplegament PRE/PROD. [Decisió](DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01.md).

## 2026-11-15 · DEC-UC006-ALERTES-ERRORS-2026-11-15-01 — Errors vermells i referències de la intranet

**ACORDADA la part visual per la responsable:** les alertes d'error d'«Anul·lar enllaç de pagament» han de seguir el patró vermell de la intranet; confirmacions correctes verdes i informacions blaves. El missatge genèric 503 s'ha de diagnosticar amb etapa/referència sense presumir que el SIF ha caigut, sense exposar dades ni reintentar operacions amb resultat incert. Integrat a `main` mitjançant la PR #1800 per autorització expressa posterior de la responsable, conservant les validacions de sessió, origen i ACL. Proves HTTP, comprovació real del SIF i FTP pendents. [Decisió](DEC-UC006-ALERTES-ERRORS-2026-11-15-01.md).



## 2026-11-15 · DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01 — Correus originals amb descompte i referència interna

**ACORDADA expressament per la responsable:** restaurar totes les dades originals als tres correus d'inscripció pendent de descompte, mantenint la referència interna. Es corregiran el SELECT que ometia document/població, la persistència dels camps WEB, les dates llargues originals i el camp Novell del correu intern JASOM. Pendent documental sense URL ni IDPAG de pagament; privadesa pendent abans de SMTP real. **IMPLEMENTAT a `main` via PR #1805 (`cbe9e97ac24a701966b277302874d83d4465c784`); PR #1670 desfasada i no fusionada. Proves nadiues, hosting i SMTP real pendents.** [Decisió](DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01.md).

----

## 2026-11-15 · DEC-UC020B-PERMISOS-UTC-96H-2026-11-15-01 — Revisió documental quatre dies i dates UTC coherents

**ACORDADA expressament per la responsable:** ampliar a **96 h (4 dies)** les concessions de revisió/projecció per expedient de Secretaria (substitueix la proposta de 72 h d'aquesta PR abans de la fusió), mantenint el TTL curt i separat de `SUBMIT_EVIDENCE` de WEB. Als tres emissors de concessions SIF, escriure `CREATED_AT` en UTC per evitar desfasament amb `EXPIRES_AT` (també UTC) i substituir la comparació `strtotime()` dependent de zona PHP en l'stager UC116. Sense alterar la zona global de MySQL, les dades existents ni les concessions caducades. Les cinc validacions del 15/11 notificades tenen document `READY`; el 503 de gestió segueix com a incidència separada. [Contracte i garanties](DEC-UC020B-PERMISOS-UTC-96H-2026-11-15-01.md). **DOCUMENTAT i IMPLEMENTAT a main per la PR #1804, fusió `d97ce4004a86cbe7df35a8ac3cd4c072b8ca48bb`; comprovació estàtica i prova horària sintètica PHP PASS; PHP/Node de checkout complet, MySQL/HTTP, FTP i desplegament pendents.**

## 2026-11-15 · DEC-INTRA-ERROR-PAGE-2026-11-15-01 — Pantalla d’error PrisMa a INTRA DEV

**ACORDADA expressament per la responsable:** substituir la pàgina negra i el missatge de text pla quan caduca la sessió per una resposta HTML accessible amb **els components exactes d'accés de la Intranet DEV** (`auth-card`, fons i CSS locals), mai amb estètica WEB o PAY. Primera aplicació a Validar descomptes (original/alternativa) i Històric; conservar codis HTTP, sessió/ACL, registres d'error i endpoints AJAX. Component reutilitzable, sense canvis fiscals ni de BD. **IMPLEMENTAT I PROVAT LOCALMENT / HTTP real, FTP i DESPLEGAMENT PENDENTS.** [Decisió i criteris](DEC-INTRA-ERROR-PAGE-2026-11-15-01.md).

## 2026-11-15 · DEC-INTRA-IDENTITAT-VISUAL-ENTORNS-2026-11-15-01 — Fons i barra lateral diferenciats sense etiqueta

**ACORDADA funcionalment:** conservar PROD blau i amb les imatges originals; diferenciar DEV amb violeta i imatges noves, i preparar PRE amb terracota i recursos propis, sense crear cap etiqueta d'entorn. En aquesta branca s'ha preparat el CSS i els recursos locals, activant el tema només al shell DEV; PRE/PROD no s'han desplegat ni modificat. Les il·lustracions i el contrast resten pendents de revisió visual. [Decisió i garanties](DEC-INTRA-IDENTITAT-VISUAL-ENTORNS-2026-11-15-01.md).

## 2026-11-15 · DEC-PAY-SUPORT-I-CONTINUITAT-2026-11-15-01 — Continuïtat de fraccions i suport informàtic

**ACORDADA expressament:** després d'un cobrament confirmat i conciliat amb saldo pendent, la matrícula ha de poder efectuar una altra fracció sense neteja de registres. Els errors tècnics de pagament de CURS/PACK/GRUP adreçaran a suport.informatic@prisma.cat en lloc de Secretaria, i els errors amb traça mostraran una referència no sensible. S'elimina el bloqueig per 20 selectors antics de retorn (són de només lectura). La continuïtat no autoritza repetir un càrrec amb resultat bancari incert: preservem locks, notificacions, ledger i conciliació. **Implementació parcial a PR #1789, pending E2E/hosting; recuperació de KO signat de PR #1774 encara NO-GO.** [Decisió completa](DEC-PAY-SUPORT-I-CONTINUITAT-2026-11-15-01.md).

## 2026-11-14 · DEC-SIF-NUMERACIO-SENSE-ZEROS-2026-11-14-01 — Format sense zeros en noves factures

**ACORDADA expressament per la responsable:** recuperar el número `A2026/2934` en lloc de `A2026/002934`. La seqüència `NUM_SEQ` i l'ordre/hash fiscal no es modifiquen; el número visible es construeix sense padding **abans** de l'ALTA immutable, que continua sent la font d'AEAT i PDF. Factures ja emeses, reintents i documents antics no es renumeren: qualsevol actuació retrospectiva és **PENDENT VALIDACIÓ FISCAL**. SQL de diagnòstic de només lectura; implementació i proves candidates en branca, sense MySQL real ni desplegament. [Decisió i garanties](DEC-SIF-NUMERACIO-SENSE-ZEROS-2026-11-14-01.md).

## 2026-11-14 · DEC-PAY-COOKIE-431-2026-11-14-01 — Neteja de cookies PAY, sense canviar URL

**ACORD FUNCIONAL:** conservar les URL originals i eliminar cookies quan es deixen d'utilitzar. **REAPLICACIÓ ACORDADA 14/11/2026:** expiració de la cookie individual en la primera lectura AJAX i TTL de 15 minuts si no es consumeix. [Decisió](DEC-PAY-COOKIE-431-2026-11-14-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-COOKIE-431-2026-11-14.md). La PR #1765 es va revertir temporalment i s'ha autoritzat a recuperar-ne el codi; proves HTTP, desplegament i validació del resultat al TPV pendents.


## 2026-11-14 · DEC-SIF-FACTURA-PROJECCIONS-2026-11-14-01 — Metadades fiscals i DATA_PAGAMENT

**ACORDADA per la responsable («aplica»):** completar les columnes de projecció `factura` i `factura_registres` amb els valors exactes de l'ALTA immutable, i `DATA_PAGAMENT` en liquidacions íntegres confirmades per moviments de cobrament, preservant pagaments parcials, compensacions, devolucions i reintents al ledger. El desfasament Madrid d'hivern/estiu es guarda sense recalcular el snapshot. Reconciliació de les nou factures de PAY-DEV només amb comprovació de hash, dry-run, control de conflictes i aprovació explícita abans de qualsevol UPDATE. **No es toca DATA_OPERACIO de #1761, ni HASH_FACT, ni XML/JSON AEAT, ni PDFs.** No es declara fusió ni desplegament fins a proves MySQL8 i acceptació DEV. [Decisió completa](DEC-SIF-FACTURA-PROJECCIONS-2026-11-14-01.md).

## 2026-11-14 · DEC-PAY-ACCESS-OTP-2026-11-14-01 — Protegir el pagament amb codi per correu

**ACORDADA (criteri funcional):** la responsable ha aprovat el codi temporal abans de consultar dades fiscals o pagar, en lloc d'emmascarar amb asteriscs, mantenint els imports, fraccions i el circuit habitual Redsys/SIF, sense verificar per Moodle. **Disseny tècnic candidat** amb tres taules `payment_access_*` a SIF, contacte acadèmic per defecte/alternatiu autoritzat per Secretaria i limitació inicial a CURS. [Decisió, alternatives i estats](DEC-PAY-ACCESS-OTP-2026-11-14-01.md) · [diccionari DDL](../../documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [UML](../../documentacio/04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md). La responsable comunica que les taules ja s'han creat a la seva BD; **no** s'ha fet validació física, integració de la branca funcional a main, E2E SMTP/Redsys ni desplegament del nou flux.

## 2026-11-14 · DEC-UC023-INTEGRACIO-MAIN-PROVES-2026-11-14-01 — Fusió a main per validar PAY-DEV

**ACORDADA expressament** («integra'm el main per fer aixo no?»): autoritzar la fusió de la PR #1761 a `main` **per poder publicar selectivament el diagnòstic i les correccions al DEV i provar el circuit real**. [Decisió i límits](DEC-UC023-INTEGRACIO-MAIN-PROVES-2026-11-14-01.md). Revisió: `mergeable=true`, sense solapament de fitxers respecte del `main` recent, comprovacions offline documentades, però CI sense proves executades i E2E MySQL/Redsys/PDF/AEAT pendent. **SUPERADA PARCIALMENT** la prohibició de merge de les revisions anteriors, només per a aquesta validació DEV; no implica GO de servei, FTP, activació, dades històriques ni PRE/PROD. El SHA efectiu de fusió es consulta a GitHub.

## 2026-11-13 · DEC-SIF-DATA-OPERACIO-2026-11-13-01 — Data fiscal d'operació i vinculació de fraccions

**ACORDADA per la responsable («fes»):** corregir la manca de persistència de `DATA_OPERACIO` a l'emissió central. La data congelada al snapshot fiscal s'escriu a `factura` abans del commit, i l'emissor de bestretes CURS pren la data del cobrament signat de Redsys (no la del callback/worker). Es conserven relacions `fact_rels`, cobertures de cada `UUID_FACTURA` i imputacions econòmiques per a fraccions independents; no són rectificatives. Dates de prestació no acreditades no s'infereixen de l'inici del curs ni del cobrament posterior. Cap backfill o modificació de factures segellades. **PENDENT VALIDACIÓ FISCAL** en casos posteriors a l'inici/prestacions especials. [Decisió i límits](DEC-SIF-DATA-OPERACIO-2026-11-13-01.md) · [dossier UC-023 i matriu de proves](../../documentacio/04-casos-us/UC-023/80-data-operacio-factures-fraccionades-2026-11-13.md). Estat: codi/documentació en candidata; proves, host, AEAT i desplegament només acreditats segons evidències de la PR.

## 2026-11-13 · Validar descomptes: CSP i lectura del carnet després de #1745

Continuació tècnica de `DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01` després de «segueix sense funcionar i els canvis no estan aplicats». El JS i els dos CSS públics s’han contrastat per hash amb #1745; la pantalla autenticada queda pendent. Es reprodueixen i corregeixen la CSP del visor sobreescrita per notificacions i la lectura READ_EVIDENCE bloquejada per falta de permisos de validació. Es preserven les dues vistes, els grants i ENVIA bloquejat quan correspon. [Causa, dos fitxers de runtime, proves i límits](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-VISOR-CSP-GRANTS-2026-11-13.md). 8 suites / 1.207 comprovacions locals PASS; cap validació, concessió, SMTP ni desplegament real executats.

## 2026-11-13 · DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01 — Carnet, disponibilitat i dues presentacions funcionals

**ACORDADA expressament per Meriem:** corregir l’obertura del carnet, completar el punt 2 de disponibilitat/preparació i duplicar la presentació per comparar-la mantenint tots dos apartats funcionals. Original conservat i alternativa a `/alumnes/validar-descomptes-alternatiu/`, mateix circuit i ACL canònica; visor privat verificat, disponibilitat coherent en refrescar, reintents compartits i estats independents dels avisos. Històric separat. [Decisió i límits](DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01.md) · [procediment vigent](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md). S’amplia la presentació prevista a -2026-11-12-02 amb l’alternativa; no s’escull encara un disseny definitiu. Implementat/provat localment; commit i integració a la PR. Hosting, DDL, permisos efectius, cron, SMTP i desplegament no acreditats.

## 2026-11-13 · DEC-INTRA-NOTIFICACIONS-INTEGRACIO-MAIN-2026-11-13-01

**ACORDADA per Meriem:** «si no hi ha problemes integra-la amb el main», després del lliurament de #1691 i les seves proves locals. S'autoritza la fusió d'aquesta candidata a main després de revalidar abast, conflictes i regressions. Runtime byte-idèntic als 44 blobs de les proves MySQL/HTTP/Chromium del 12/11; reconciliació amb `a621bf013` sense conflictes i runners offline/lint correctes. Les fallades de GitHub Actions no executen passos i també es reprodueixen a main; no es presenten com a PASS. [Autorització, estat, proves i límits](DEC-INTRA-NOTIFICACIONS-INTEGRACIO-MAIN-2026-11-13-01.md). **SUPERADA PARCIALMENT** la prohibició de fusionar de les fotografies anteriors, només per aquesta integració autoritzada. SHA i estat efectius a la PR; hosting, DDL, rols, secrets, flags, cron, correus i desplegament continuen separats.

## 2026-11-12 · DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03 — Completar validacions i correspondència

**ACORDADA expressament per Meriem:** «donc implementa i arregla», després de l’auditoria #1720. Correus originals complets amb alumne i resguard independents; recuperació USOC/documental amb origen verificable; denegació administrativa expressa sense prova; docent novell de qualsevol curs, sense saldo fora de JASOM; combinacions, contracte final i cobrament conciliat; accés privat a titulació i reintents sense duplicar decisions. Es mantenen `apartats`, grants per cas, propietari explícit, història separada i regles de saldo. [Decisió i límits](DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03.md) · [Lliurament i proves](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-COMPLECIO-2026-11-12.md). Implementat/provat localment; integració efectiva a la PR. FTP, DDL/DB real, activacions i SMTP no acreditats. JASOM antic sense origen comercial autoritzat continua exigint conciliació de dades.

## 2026-11-12 · DEC-UC014-RETOUR-CURS-AUTOESTAT-2026-11-12-01 — Espera amable i reconsulta CURS

**ACORDADA expressament:** en retornar de Redsys, «Estem confirmant el teu pagament» substitueix els missatges tècnics PENDING/PROCESSING; GET de només lectura al SIF cada 3–8 segons, avís a partir de 30 segons i reconsulta manual als 120 segons/24 lectures. Només CONFIRMED del servei canònic acredita aquest cobrament. **Es conserva la confirmació ja aprovada** a [DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01](DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01.md), incloent-hi els textos de fraccionament i PDF/correu. REVIEW/REJECTED/CANCELLED, errors i caducitat diferenciats. Cap segon pagament, POST de checkout o canvi fiscal. [Decisió, proves i límits](DEC-UC014-RETOUR-CURS-AUTOESTAT-2026-11-12-01.md). Implementat **en branca**, encara no desplegat ni integrat a main.

## 2026-11-12 · DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01 — Confirmació de cobrament clara a PAY

**ACORDADA expressament («fem-ho»):** substituir l’etiqueta tècnica del cobrament `CONFIRMED` per «El pagament s’ha registrat correctament», amb indicador visual, advertiment prudent sobre fraccionament i estat de factura/correu no verificat. Sense canviar el lector signat SIF, la sessió opaca, els altres estats ni els reintents. [Decisió, abast, proves i publicació pendent](DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01.md). Implementació en branca; proves d’entorn i FTP separats.

## 2026-11-12 · Validar descomptes: auditoria de casos/correus i reintent UC111

Seguiment tècnic de `DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02`, arran de la pregunta expressa de Meriem sobre tots els casos i els correus. La revisió del main #1719 confirma que la paritat funcional continua incompleta: USOC/documental només planifiquen ALUMNE, els tres circuits simplifiquen els correus, hi ha casos bloquejats i no s’ha acreditat SMTP al hosting. Es corregeix el 409 reproduït de reintent UC111 amb mateixa sessió, conservant la resposta anterior només després del checkpoint viu i de l’autorització actual. [Matriu, fonts, proves i pendents](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-AUDITORIA-CASOS-CORREUS-2026-11-12.md). No canvia política comercial, permisos, imports, flags ni enviaments; no és una certificació global de posada en servei.

## 2026-11-12 · Validar descomptes: reparar el 503 de la cua de pendents

Continuació tècnica de `DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02`, arran de la incidència de Meriem: el missatge d’operació no confirmada apareix en carregar la pantalla i no es veu una inscripció pendent. El bootstrap de sessió real sobreescrivia `$root` i el controlador cercava dependències a `app/app`, retornant 503 abans de consultar els pendents. Rutes d’inclusió independents, error de lectura propi i regressió amb el bootstrap real; es conserven consultes originals, `apartats`, CSRF i reintents. [Causa, proves, dos fitxers de runtime i desplegament pendent](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-CUA-503-2026-11-12.md). No canvia cap regla comercial, fiscal ni de permisos.

## 2026-11-12 · Continuació del sistema nou de notificacions INTRA DEV

**ENCARREGADA expressament per Meriem:** «continua doncs», després de la revisió de main i #1691. Es completen els hooks d’errors WEB/INTRANET, registre privat, feed WEB signat de només lectura i consumidor CLI idempotent; es corregeix el bootstrap de l’AJAX i es proven permisos, concurrència, HTTP i navegador amb dades sintètiques. Rols/ruta d’`apartats` i SMTP actual preservats. [Abast, alternatives i límits](EXEC-INTRA-NOTIFICACIONS-CONTINUACIO-2026-11-12-01.md). **En candidata #1691, sense fusió, DDL live, flags ni desplegament.**

## 2026-11-11 · DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01 — Notificacions per rols i apartat sense .php

**ACORDADA expressament:** les notificacions es mostren segons els rols vigents de la intranet i els permisos de la fila real d'`apartats`; l'apartat té URL neta `/notificacions/` i es resol pel despatxador existent, no per una URL `.php` desada a BD. Els correus d'errors continuen intactes; campana i safata són complements. **Codi revisat en PR #1691 DRAFT, no fusionat, sense SQL/HTTP/HMAC executat ni desplegament.** [Decisió i riscos](DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01.md).

## 2026-11-12 · UC020b/UC116: correcció tècnica de l’acció de custòdia

Continuació de `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01`, sense nova política ni ampliació de permisos. El log aportat per Meriem i la reproducció PHP identifiquen la col·lisió de `$action` en carregar `sif/config/discount-evidence.php`: una pujada `submit` acabava en previsualització i 403. La configuració s’aïlla mantenint l’ACL d’Intranet i el grant WEB exclusiu `SUBMIT_EVIDENCE`. [Causa, procedència, proves i aplicació a PAY-DEV](../../documentacio/04-casos-us/UC-020b/76-custodia-accio-config-scope-2026-11-12.md). Implementat/provat localment; desplegament pendent. Cap canvi de dades, permisos, flags o regles fiscals.

**DEC-UC116-INTEGRACIO-MAIN-2026-11-12-01 — ACORDADA.** Meriem autoritza expressament «integra-ho amb el main» el 12/11/2026 en el seguiment d’aquesta incidència, després de revisar la correcció i les proves de la [PR #1718](https://github.com/orgmeriemprismacat-del/verifactu/pull/1718). L’abast és integrar aquesta PR a main preservant l’autorització documental existent; substitueix l’estat de fusió pendent d’aquesta correcció. Motiu: reparar el 403 de la pujada sense donar drets de lectura al canal WEB. Es descarten ampliar permisos o alterar dades per esquivar el defecte. L’execució i SHA efectius es consignen a la PR; FTP, desplegament, DDL, flags, permisos, reenviaments i validació real del hosting continuen separats.

## 2026-11-12 · Restaurar Validar descomptes i traslladar l’històric

**ACORDADA expressament per Meriem:** recuperar les dues taules, columnes i accions per alumne del codi original, i situar l’històric a `/dades/historic/validacio-descomptes/`, dins Dades → Històric. **SUPERADA PARCIALMENT PER aquesta correcció** la presentació de #1673; es mantenen apartats, HMAC, concessions documentals i writers. [Decisió, fonts i límits](DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md) · [codi, proves i desplegament pendent](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md).

## 2026-11-12 · Validar descomptes operatiu a INTRA DEV

**ACORDADA per Meriem:** corregir «Consulta de descomptes no disponible o no autoritzada» i preparar l'apartat per utilitzar-lo. Autorització del personal exclusivament amb `apartats`, comprovació independent al SIF, integració visual, separació READ/WRITE i cua de docent novell amb reintents. Es reprèn #1673 sense restaurar el monòlit ni accessos públics als justificants. [Decisió, límits i traça](DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01.md) · [acord original d'apartats](DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01.md). Estat de proves i desplegament al procediment de lliurament.

## 2026-11-11 · DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01 — Restaurar el motiu del descompte al correu original

**ACORDADA expressament per la responsable:** recuperar l'explicació específica dels tipus documentals 5–8 del correu original de matrícula en els **cossos** dirigits a l'alumne i al resguard de Secretaria; la còpia genèrica d'Inscripcions, l'assumpte, la pàgina pública i les URLs continuen sense aquest motiu. Queda **SUPERADA PARCIALMENT** l'exclusió de categoria de `DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01`; la custòdia, el bloqueig de cobrament i l'SMTP DEV es mantenen. **PENDENT VALIDACIÓ DE PRIVADESA abans de SMTP real.** [Decisió i traçabilitat](DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01.md) · PR #1677. Cap FTP/DDL/desplegament autoritzat.

## 2026-11-10 · DEC-UC004-QR-PRIMERA-PAGINA-2026-11-10-01 — QR tributari a l'inici del PDF

**ACORDADA expressament:** un únic QR fiscal de 35 mm i llegenda `VERI*FACTU` al principi de la **primera pàgina, abans del contingut**. Correcció de layout de `VerifactuFiscalPdfRenderer` sobre `main`, sense nous correus ni efectes fiscals. **IMPLEMENTAT EN BRANCA, NO EXECUTAT PDF FINAL / NO DESPLEGAT.** Conservar PDF custodiat immutable i jobs existents; lectura òptica final segons DEC-DOC-2026-10-12-01 obligatòria. [Decisió i controls](DEC-UC004-QR-PRIMERA-PAGINA-2026-11-10-01.md).

## 2026-11-10 · DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01 — Font SMTP WEB params i diversos avisos CURS

**ACORDADA expressament («doncs fes»):** `original/web/realitzaPagamentAutomatic.php` llegeix `WEB.params.autentificacioPagament` i envia avisos diferenciats a Gestió, Suport, resguard intern, comprador i Secretaria quan es liquida un deute; per denegació, un altre conjunt. A PAY-DEV s'ha implementat en branca el lector SMTP original, més els 7 tipus d'outbox independents per banc signat, CHARGE/factura confirmada o denegació sense efecte fiscal, plantilles de missatge i workers privats Comvive amb dues activacions separades OFF per defecte i redirecció obligatòria a QA. El comprador confirmat conserva exclusivament el correu fiscal canònic amb PDF. Els antics correus tècnics amb DNI es descarten. **IMPLEMENTAT EN BRANCA, NO PROVAT EN MySQL/SMTP, NO DESPLEGAT**, sense autorització de comunicacions reals o canvi PRE/PROD. [Evidència, codi i GO/NO-GO](DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01.md).

## 2026-11-10 · DEC-UC006-INTRA-REVOCACIO-MENU-ACL-2026-11-10-01 — Gestió d’enllaços amb apartats i rols de la intranet

**ACORDADA expressament per la responsable:** el mòdul «Anul·lar enllaç de pagament» depèn de «Facturació → Gestió de pagaments», utilitza la mateixa UI, sessió i menú d'INTRA DEV, i autoritza amb els camps vigents ROLS_VISUALITZAR i ROLS_EDITAR de intra_dev.apartats en lloc de configurar rols al runtime SIF. Per defecte només SUPERADMIN; els altres rols es gestionen a l'apartat existent «Gestionar accessos». El SIF rep una afirmació de privilegi signada i manté intactes deutes, factures i cobraments. **Codi i SQL en branca, no desplegat ni verificat en MySQL/HTTP.** [Decisió i GO/NO-GO](DEC-UC006-INTRA-REVOCACIO-MENU-ACL-2026-11-10-01.md).

## 2026-11-09 · DEC-UC014-UC107-RESTORE-PRISMA-SHELL-DIRECT-HASH-2026-11-09-01 — UI original, HASH directe i correus DEV

**ACORDADA expressament:** restaurar capçalera, footer i estil PrisMa a PAY sense recuperar un pas intermedi ni alterar Redsys/SIF; fer que la confirmació de matrícula CURS mantingui `/confirmacio/HASH` amb token V2 verificat i selector AJAX opac, sense fragment `#`. Conservar el mail d'inscripció UC107 (mode DEV `mock/sink/redirect`, sense entrega a alumnes a DEV) separat del correu SIF després de cobrament confirmat. [Decisió, restriccions i evidència de codi](DEC-UC014-UC107-RESTORE-PRISMA-SHELL-DIRECT-HASH-2026-11-09-01.md). Cap HTTP/FTP/SMTP real autoritzat per aquesta implementació.

## 2026-11-09 · DEC-UC003-COMVIVE-CRON-2026-11-09-01 — Consumidor de cua Redsys permanent a PAY-DEV

**ACORDADA per a integració de codi a `main` per la responsable:** conservar el callback Redsys curt i la cua asíncrona aprovada el 19/06/2026; corregir el rellotge MySQL/PHP i disposar d'un únic llançador PHP privat de Comvive per processar `QUEUED`, `RETRY` i recuperar `PROCESSING` obsolets. Els `INCIDENT` no es reintenten sense revisió. El llançador queda en `PREFLIGHT` (només lectura) per defecte; activació `RUN`, cron del hosting, FTP, cobrament, factura, AEAT i SMTP **no s'autoritzen pel merge**. Cal conciliar la comanda pendent `373172386332` abans d'activar `RUN`. [Decisió i límits](DEC-UC003-COMVIVE-CRON-2026-11-09-01.md) · [PR #1658](https://github.com/orgmeriemprismacat-del/verifactu/pull/1658). Proves locals PHP parcials; validació MySQL/hosting pendent.

## 2026-11-09 · DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01 — Restaurar confirmació i avisos d'inscripció amb document

**ACORDADA expressament per la responsable** després de comparar `original/web`: recuperar la sortida del formulari cap a una confirmació de matrícula pendent i els correus a alumne/Secretaria, però únicament després de la custòdia `READY` verificada. La ruta és **WEB-only** `/inscripcions/confirmacio-pendent/`, no el checkout `/confirmacio/` de PAY; sessió temporal sense requestToken ni DNI a la URL. Avisos de descompte documental 5–8 via outbox MySQL idempotent, sense fitxers, motiu sensible ni pagament; en DEV els correus no es lliuren a alumnat real. **Cap autorització per desplegar, aplicar DDL, enviar SMTP real ni habilitar pagament**. [Decisió detallada](DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01.md). IMPLEMENTAT en branca, proves i desplegament pendents.

## 2026-11-09 · DEC-UC014-PAYMENT-FORM-PARITY-2026-11-09-02 — Formularis CURS alineats visualment

**ACORDADA expressament per la responsable:** pagament ordinari i fraccionat han de mostrar el mateix patró de nom, document (tipus i número), import i acció. El pagament complet mostrava l'import aprovat de només lectura (**SUPERAT per l'aclariment posterior**); el fraccionat conserva el camp editable. Els CSS diferents de pagament i confirmació, així com les còpies PAY i versions d'assets, s'alineen. Regles fiscals i econòmiques intactes. [Decisió i evidència de codi](DEC-UC014-PAYMENT-FORM-PARITY-2026-11-09-02.md). Proves al hosting i desplegament pendents.

**ACLARIMENT POSTERIOR APROVAT:** el pagament ordinari recupera el text «L'import a pagar és de ... euros», i l'import del POST torna a ser un camp ocult (sense crear fraccions); el fraccionat continua editable. S'afegeix protecció de marge 0 al selector de tipus de document per evitar desalineaments amb estils antics. [Regla vigent](DEC-UC014-PAYMENT-FORM-PARITY-2026-11-09-02.md).

## 2026-11-09 · DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01 — Auditoria i correcció de la IU fiscal CURS

**ACORDADA (11 punts observats en captures PAY-DEV):** capçalera/footer compartits sense duplicació, icones carregades amb CSP `font-src` restringit, validació de nom d'alumne mínim 2 caràcters abans de POST, indicador «Dades de l'alumne», retorn per historial quan és possible (reubicat a la fila inferior amb «Continuar amb el pagament»), eliminació del kicker redundant, tipografia i hover corporatius, lectura de les dades fiscals abans de mostrar formulari, edició opcional amb icona, identificació estrangera dins els detalls fiscals, botó en una línia i avís precoç d'adreça curta/província buida. **Sense canvis a les autoritzacions SIF/Redsys**; pendent de proves navegador/hosting i conciliació semàntica `declared_payer` (#1629). [Decisió i limitacions](DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01.md).

**ACLARIMENT POSTERIOR APROVAT 09/11/2026:** la targeta «Document de matrícula» es retira de la confirmació fiscal CURS, juntament amb l'explicació duplicada; queda una frase breu de destinatari fiscal en consulta/edició. **SUPERADA** la presentació informativa anterior del document, però **vigents** la validació interna UC-087, la revisió de matrícula, HMAC/CSRF i SIF/Redsys. Vegeu [l'aclariment al mateix document de decisió](DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01.md).

**AJUST VISUAL POSTERIOR (09/11/2026):** la responsable considera massa gran el botó blau d'edició i molest el marc gris del resum fiscal. Compactat el botó (40 px en escriptori / 44 px en mòbil) i eliminats el marc i el fons interior, conservant tot el flux de revisió, les dades fiscals i les validacions UC-087. [Decisió actualitzada](DEC-UC014-FISCAL-UI-QUALITY-2026-11-09-01.md).

## 2026-11-09 · DEC-UC107-STAFF-ROLES-2026-11-09-01 — recuperació UC107 per rols numèrics reals

**ACORDADA expressament per la responsable:** la recuperació de confirmacions UC107 des d'Intranet ha d'autoritzar Administrador (`1`), Secretaria (`2`), Developer (`8`) i Superadmin (`78`), amb `UC107_CONFIRMATION_RECOVERY_STAFF_ROLES="1,2,8,78"`. Els dos validadors WEB/client acceptaran rols numèrics d'un dígit i els carregadors privats WEB i Intranet permetran exclusivament les claus UC107 necessàries; sessions, CSRF, HMAC segregada, verificació personal i auditoria no es relaxen. **Implementació de codi i proves offline separades de l'activació i HTTP/hosting, pendents de verificació del rol 78 a intra_dev.** [Decisió detallada](DEC-UC107-STAFF-ROLES-2026-11-09-01.md).

## 2026-11-09 · DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01 — identificació de l'alumne al pagament

**ACORDADA (còpia IU) per la responsable:** els camps `nom-titular` i `dni` de pagament CURS s'emplenen amb les dades **de l'alumne inscrit**, no necessàriament del titular bancari. Corregir les etiquetes, ajuda i missatges d'error, sense canviar la ruta fiscal posterior. **PENDENT DE DECISIÓ/VALIDACIÓ**: el SIF actual conserva aquests valors a `declared_payer` com si fossin dades del pagador; no s'ha reclassificat ni s'ha fet prova d'identitat server-side. Mantenir les barreres de HMAC, idempotència i la separació fiscal. [Decisió](DEC-UC014-ACADEMIC-IDENTITY-CHECKOUT-2026-11-09-01.md).

## 2026-11-09 · DEC-UC014-REVIEW-2026-11-09-01 — revisió fiscal en dos passos CURS

**ACORDADA (IU) per la responsable:** dins de `/confirmarFacturacioAuto/`, dades preemplenades en consulta, botó per modificar opcionalment, avís legal, revisió final de matrícula/destinatari/pagador/import i confirmació definitiva abans de preparar la intenció SIF a `/efectPagAuto/`. El modal genèric es descarta com a redundant. La fase de revisió només grava un esborrany protegit en sessió; cap factura, registre AEAT, intenció ni cobrament. Es conserva `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`, HMAC, CSRF, nonce, idempotència i les regles de fraccionament. **PENDENT VALIDACIÓ FISCAL:** escola contractant vs tercer pagador, factura prèvia i dates d'expedició/operació de PDF; no es decideix per simple pagament. [Decisió detallada](DEC-UC014-REVIEW-2026-11-09-01.md).

## 2026-11-05 · DEC-INTRA-ACCESS-MANAGER-2026-11-04-01 — SUPERADMIN numèric a la nova distribució

**ACORDADA per la responsable, conciliada amb #1554:** rol `SUPERADMIN` amb ID real a `rols`, assignable exclusivament a `77922662` (ID 1) i `meriem_developer` (ID 17), afegit a tots els `apartats.ROLS_VISUALITZAR` sense eliminar rols anteriors. Pàgina privada `app/pages`, passarel·la `public/`, autentificació DEV dels dos comptes amb ID del segon pinat en configuració privada, control del menú i de permisos al servidor. Operacions de contrasenya inactives per defecte; codi de la PR #1584 integrat a main; migracions MySQL/HTTP i desplegament al servidor pendents. [Decisió i dependències](DEC-INTRA-ACCESS-MANAGER-2026-11-04-01.md).

**Correcció 06/11/2026:** la consulta real de `intra_dev` confirma el compte existent `77922662` (sense lletra), ID 1, sense contrasenya. La migració i la política s'han corregit sense crear usuaris ni alterar les dades; els rols existents, inclòs `0`, s'han de conservar.

## 2026-11-05 · Reconciliació DEC-INTRA-PERFIL-ORIGINAL-2026-11-04-01 (PR #1543)
Restauració del perfil i la ruta originals dins del shell autenticat actual, fotografies privades servides amb validació d'usuari, rols en etiquetes i canvi de contrasenya legacy desactivat. Sense controlador paral·lel ni canvi del manifest DEV. [Decisió](DEC-INTRA-PERFIL-ORIGINAL-2026-11-04-01.md).

## 2026-11-05 · DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01 — hash de PACK i pagaments en el path
**ACORDADA per la responsable i contrastada amb `original/web`:** `/packs/confirmacio/HASH` i `/pagaments/HASH`, sense fragment `#` ni redirect netejant la URL. El server PAY resol les identitats de matrícula/IDPAG amb els guards actuals i intercanvia tokens amb cookies HttpOnly/selector intern; WEB manté els emails i autenticació demanats. Supera la proposta de `#HASH` tancada #1565. PRs #1557, #1563, #1566; checkout privat/FTP independent #1564. **PREPARADA EN BRANQUES / NO HTTP NI FTP REAL VERIFICATS.** [Decisió](DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01.md).

## 2026-11-04 · DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01 — remitent d'inscripcions i destinataris de resguard
**ACORDADA per la responsable:** passar `From/To: inscripcions@prisma.cat` a `inscripcions@formacio.prisma.cat` i `resguard.secretaria@prisma.cat` a `resguard.secretaria@formacio.prisma.cat` als escriptors WEB d'inscripció revisats; el correu curt **manté** les credencials originals de `autentificacioInscripcioCopiaInscripcions`, sense substituir-les per `autentificacioInscripcio` (correcció expressa posterior de la responsable). `WEB_DEV_SMTP_MODE=redirect` conserva destinació de proves, prefix `[DEV · ...]` i From configurat: verificar que el compte SMTP original d'inscripcions autoritza el nou From abans del desplegament. Sense canvis a SIF/PAY, SMTP real o pagaments. **IMPLEMENTAT EN BRANCA / NO PROVAT AL HOSTING / NO DESPLEGAT.** [Decisió](DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01.md).

## 2026-11-05 · Conciliació de #1431 amb main posterior a #1554 — DEV/PRE en dominis independents

**Decisió vigent:** [DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02](DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md). DEV `https://intranet-dev.prisma.cat/`, PRE `https://intranet-pre.prisma.cat/`, PROD `https://intranet.prisma.cat/`; no hi ha prefix compartit `/intranet-dev/` ni `/intranet-pre/`. El SIF valida host+arrel exactes. La separació de sessions, cookies, vhosts, manifest DEV V2 i autenticació real continua condicionada a proves HTTP del servidor (#1576). **Integrar codi no és desplegar-lo ni autoritza activacions fiscals.** L'acord del domini compartit és històric i queda expressament superat.

## 2026-11-04 · DEC-INTRA-PUBLIC-2026-11-04-01 — preparar DocumentRoot públic i preservar codi privat
**ACORDADA per la responsable:** establir `intranet/public/` com a futur DocumentRoot, amb CSS/JS/recursos estàtics públics, endpoints HTTP AJAX revisats, classes/serveis a `app/` i plantilles PHP privades a `templates/`. Auditat el ZIP actual INTRA-DEV: 46 fitxers sota pin SHA-256, 27 còpies datades i un manifest privat NO disponible; només staging de CSS/JS en repositori, sense portar el login ni AJAX del ZIP en bloc. Detectada la incompatibilitat dels selectors de colors amb el renderer actual sense `id`; categorizació futura per `ID_FUNCIO`. **IMPLEMENTAT EN BRANCA ESTRUCTURAL / NO DESPLEGAT / NO-GO DE CUTOVER** fins a conciliació i proves. [Decisió](DEC-INTRA-PUBLIC-2026-11-04-01.md) · [Auditoria](../../documentacio/07-operacio-i-desplegaments/2026-11-04-intranet-public-zip-auditoria.md).

## 2026-11-03 · DEC-UC118-CONTACTE-DOCUMENT-TIPAT-2026-11-03-02 — document de contacte tipat a GRUP

**ACORDADA expressament:** després de contrastar el formulari de grup amb el de cursos i confirmar que la identitat documental és necessària per al recorregut d'inscripció/pagament, la responsable indica «fes». La WEB GRUP admet DNI/NIF, NIE, passaport, document estranger i altre document acreditatiu amb emissor ISO; per centres, CIF/ES. El servidor conserva número/tipus/país del **contacte** a `respGrups`, sense atribuir automàticament al contacte els rols de pagador o destinatari fiscal. PAY conserva la confirmació independent del pagador i receptor de factura. Migració additive de schema preparada, NO executada; registre fail-closed quan no sigui aplicada; sense activar SMTP, TPV, SIF ni AEAT. [Decisió i abast](DEC-UC118-CONTACTE-DOCUMENT-TIPAT-2026-11-03-02.md). Proves de MySQL8/HTTP/FTP pendents.

## 2026-11-03 · DEC-UC118-PRESENTACIO-INTERVAL-OBERT-2026-11-03-01 — trams de grup sense màxim amb mínim inclusiu

**ACORDADA expressament per la responsable el 03/11/2026:** els trams oberts de `descomptes_grup` s'han de presentar com **«≥ N persones»**, on N és `NUM_ALUMN_MIN` inclusiu, tant a la taula general de descomptes per grup com al formulari de cada curs. La responsable comunica que ja ha corregit la dada de `web_dev` perquè la fila final de DOL/ID_PREU=4 comenci en 10; aquest canvi físic **no s'ha comprovat independentment**. Només s'autoritza modificar la presentació PHP; no s'escriu a la BD ni s'altera el càlcul, la tarifa o els controls de solapament UC-118/UC-091. [Decisió, procedència i límits](DEC-UC118-PRESENTACIO-INTERVAL-OBERT-2026-11-03-01.md). Proves de hosting, FTP i checkout pendents.

## 2026-11-03 · DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01 — Document acreditatiu amb la matrícula UC020b original

**ACORDADA per a implementació de codi:** l'alumne pot aportar la documentació acreditativa dels descomptes 5–8 al formulari quan el circuit privat estigui verificat i habilitat. WEB conserva el rebut IDPAG, SIF reutilitza l'operació comercial `INSCRIPCIO` i crea/recupera l'expedient PENDING; no crea una segona `UC116_DOC`. La custòdia UC116 exigeix hash/MIME, idempotència i grant temporal **només** `SUBMIT_EVIDENCE`; la revisió, permisos de Secretaria i cobrament segueixen protegits i subjectes a autorització/revocació. Carnet Jove (2) continua amb SOAP, sense document. **No es concedeixen permisos operatius ni s'activen flags, DDL o desplegament amb aquest codi.**

[Decisió detallada](DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01.md) · [dossier tècnic](../../documentacio/04-casos-us/UC-020b/68-ingres-documental-segur-matricula-2026-11-03.md).

## 2026-11-03 · DEC-WEB-CURS-MOBIL-UX-2026-11-03-02 — Títol i reproducció diferida dels cursos

**ACORDADA expressament (03/11/2026):** a la fitxa de curs, reduir només al mòbil la mida del títol i de «Curs en línia» sense empetitir les acreditacions, i **no compactar** els quatre botons de la barra fixa per accessibilitat (afegir només espai de desplaçament). Carregar l'iframe de YouTube **únicament després de clicar** la caràtula o el botó amb teclat, aturant el reproductor en canviar de pestanya o obrir un tastet. El vídeo continua primer si n'hi ha; la imatge del curs, només si no hi ha vídeo. Si no queda cap caràtula local, el mode diferit mostra un placeholder local, no `i.ytimg.com` abans del clic. El mode diferit és **exclusiu de la fitxa de curs** per no afectar packs/tastets. No es canvien PAY/SIF, facturació ni inscripcions. Proves en navegador real, FTP i MySQL pendents.

[Fitxa de decisió, abast i alternatives](DEC-WEB-CURS-MOBIL-UX-2026-11-03-02.md) · [QA i FTP](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-CURS-MOBIL-UX-VIDEO-DIFERIT-2026-11-03.md).

## 2026-11-03 · DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01 — Selector de saldo al formulari WEB

**ACORDADA:** un sol mode `off | simulation | real`, prioritat de `WEB_CREDIT_BALANCE_MODE` i compatibilitat amb el flag legacy quan la variable nova no existeix. `simulation` només funciona a DEV; `real` queda **NO-GO** fins a un lector SIF autenticat i settlement atòmic: no es renderitza cap saldo real encara. Cap canvi d'AEAT, pagaments, SQL o permisos. [Decisió, implementació i proves](DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01.md).

## 2026-11-03 · DEC-WEB-VIDEO-MOBIL-2026-11-03-01 — Fitxa de curs: vídeo abans de la imatge al mòbil

**ACORDADA expressament (03/11/2026, aclariment de la responsable):** el comportament original de les fitxes de cursos de PrisMa és **vídeo de presentació com a primer element al mòbil quan n'hi ha**, amb la seva caràtula personalitzada abans de reproduir-lo; només es mostra la imatge de portada del curs com a element inicial si no té vídeo. L'escriptori manté el banner del curs abans de la informació, amb vídeo a la pestanya «Descripció». La interpretació contrària introduïda per #1475 queda **SUPERADA**. La correcció reutilitza el component `Video` existent i les imatges locals del WEB, amb fallback si falta `videos.CARATULA`; no duplica el reproductor a l'acordió mòbil. L'ajust 16:9 és de presentació; no activa scripts de compra, integracions PAY/SIF ni es considera una aprovació de canvis al checkout. Proves d'entorn, MySQL, FTP i navegador pendents.

[Decisió, alternatives i abast](DEC-WEB-VIDEO-MOBIL-2026-11-03-01.md) · [Codi, proves i procediment de desplegament](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-VIDEO-PORTADA-MOBIL-2026-11-03.md).

## 2026-11-02 · DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01 — Catàleg de tarifes i custòdia documental sense falses confirmacions

**ACORDADA expressament:** s'unifica la font comercial dels descomptes documentals 5–8 en les tarifes vigents de WEB, sense catàlegs duplicats obligatoris; la via DEV provisional no sol·licita fitxers que no pot custodiar i informa que l'expedient i el justificant continuen pendents. Identitat WEB→SIF específica, amb HMAC i allowlist SIF explícits. La matrícula amb IDPAG, revisió manual, denegació AP/ordinària sense reacceptació i retenció de tres mesos segueixen les decisions anteriors. **Aquesta integració de codi no activa els flags, permisos o pagaments i no resol encara el pont segur d'ingrés UC116.**

[Decisió i límits](DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01.md) · [Dossier tècnic i proves](../../documentacio/04-casos-us/UC-020b/67-cataleg-unificat-i-estat-custodia-2026-11-02.md).

## 2026-11-02 · DEC-WEB-INSCRIPCIO-PAIS-SALDO-2026-11-02-01 — formulari: país al costat del telèfon i saldo DEV alineat

**ACORDADA per revisió visual:** reagrupar país emissor amb document i telèfon a la mateixa fila en escriptori (amb apilament mòbil), i aïllar els controls de la simulació DEV de les etiquetes absolutes generals. Es conserven la validació del document, el bloqueig de consum real de saldo i els IDs dels controls. Només presentació; sense permisos de pagament, desplegament ni canvis SIF. [Decisió i límits](DEC-WEB-INSCRIPCIO-PAIS-SALDO-2026-11-02-01.md).

**Precisió aprovada el 03/11/2026:** l'ordre és **tipus de document → número → país emissor → telèfon**. El JavaScript existent estableix `ES` i només lectura per DNI/NIF i NIE; documents estrangers permeten país editable. Proves de regressió afegides a la mateixa PR #1476.

**Correcció de presentació del 03/11/2026:** WEB-DEV mostra desbordament horitzontal perquè el CSS `estructura.min.css` no defineix `col-md-2`. Es manté la mateixa distribució 3/3/2/4 amb `prisma-issuer-column` scoped a `min-width:768px`; en mòbil els camps ocupen el 100%. Només CSS i classe de markup, no afecta fiscalitat ni el gate de saldo fictici.

## 2026-11-02 · DEC-WEB-PERFILS-ORIGINAL-MAIN-2026-11-02-01 — Integració selectiva de perfils professionals a main

**ACORDADA expressament:** la responsable demana integrar a `main` la recuperació del disseny original de `/perfils-professionals`. La #1461 depèn de #1445 encara DRAFT; s'aplica només el delta específic de perfils i la consulta pendent necessària, sense integrar la resta de #1445. Es preserven el CMS, CSS, targetes i tastet genèric i el gate DEV. Les proves PHP/MySQL/HTTP/FTP continuen separades.
[Decisió, abast i límits](DEC-WEB-PERFILS-ORIGINAL-MAIN-2026-11-02-01.md).

## 2026-11-02 · DEC-WEB-RESUM-COMPARTIT-2026-11-02-01 — Resum de curs/pack compartit a WEB-DEV

**ACORDADA expressament:** la responsable demana reutilitzar el resum genèric original en lloc dels components específics introduïts per CDD i revisar-ne la creació. `PublicPrismaSummary` concentra dades, HTML i controls de només lectura; `prisma-resum.js` i CSS compartits serveixen les pantalles de cursos, packs i CDD. Adaptadors històrics només per a compatibilitat de cache; la producció no es modifica. **No s'autoritza** inferir preus finals ni reobrir inscripcions o regal des del modal sense el circuit WEB/PAY validat. Proves de PHP/HTTP/MySQL/FTP pendents.

[Fitxa de decisió i traçabilitat](DEC-WEB-RESUM-COMPARTIT-2026-11-02-01.md).

## 2026-11-02 · DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01 — Enviament AJAX POST amb modal original a /contacte

**ACORDADA expressament:** la responsable vol recuperar el comportament original del formulari de contacte: després de la petició, mostrar el modal sense recarregar la pàgina. L'enviament ha de ser AJAX per **POST**, sense dades personals per GET. `PublicContactPage` retorna JSON amb negociació explícita i conserva POST/303/GET com a alternativa sense JS, el CSRF/limitació/cookies/controls d'origen i els modes SMTP DEV. No autoritza correus reals, FTP ni PRE/PROD. [Decisió i proves](DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01.md).

## 2026-11-02 · DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01 — capçalera WEB pública única

**ACORDADA expressament:** la capçalera s'ha d'unificar per a totes les pantalles de la WEB PrisMa. La font canònica del menú continua sent public/ajax/mostrar_header_2.php; els quinze controladors informatius consumeixen PublicPrismaShell, que manté els seus gates DEV, el títol opcional amb bàner i la frontera PAY/SIF. La integració és de codi; FTP i E2E de navegador resten pendents. [Decisió i proves](DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01.md) · [Pujada WEB-DEV](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-CAPCALERA-COMPARTIDA-2026-11-02.md).

## 2026-10-30 · EXEC-WEB-DEV-INTEGRACIO-MAIN-2026-10-30-01 — fusió de #1439 autoritzada

**ACORDADA expressament:** «llavors fusiona amb el main». S'autoritza integrar
la mateixa PR #1439 amb el codi revisat `fb7542878` i aquest registre documental.
**SUPERADA exclusivament la restricció anterior de no merge a main.** No canvia
cap regla funcional ni autoritza hosting, desplegament, SQL, correus, pagaments
o flags. La candidata manté les evidències locals i les limitacions de CI/suites
històriques; no es desactiven proteccions per fusionar. El resultat efectiu
requereix ACK de GitHub i contrast posterior de main.
[Autorització, abast i acreditació](EXEC-WEB-DEV-INTEGRACIO-MAIN-2026-10-30-01.md).

## 2026-10-30 · DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01 — DocumentRoot WEB-DEV i Dompdf privat

**Font de confirmació aportada posteriorment:** la responsable incorpora
`original/web/mailing/subscripcio.php` a `main@c42655dd4`. Es revisa i promociona
selectivament a la mateixa #1439, conservant `mailing` com a únic master i les
identitats de correu diferenciades. **SUPERADA la manca d'aquesta font** de la
fotografia següent; proves i adaptació consten al runbook. Els fitxers d'imatge
els pujarà directament la responsable a `htdocs/public/img/` i favicon a
`htdocs/public/favicon.ico`: no cal rebre'n còpia per completar el codi.
Presència i funcionament efectius al hosting continuen sense verificar.

**Continuació de butlletí i justificants:** request POST/origen/entorn amb
confirmació original local requerida, sense nou master de consentiment; falta
`mailing/subscripcio.php` i no es confirma cap alta. Quarantena UC111 exacta de
#878 i derivació al portal privat existent, amb paths/bootstrap corregits i gates
conservats. Informes de presència de fonts externes separats de recursos/includes;
32 callers PHP invaliden la cache dels 31 bundles modificats. [Contracte i límits](DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).

**Continuació posterior «continua»:** es recuperen els tres TTF originals,
s'aïllen també els consumidors PAY per receptor UC088 i el builder/verificador
incorporen un informe de literals públics amb gate estricte optatiu. L'inventari
actual passa de 46 pendents a 40 (imatges/favicon); la responsable els situa al
hosting de la WEB actual, pendent de còpia. Sense merge, FTP, SQL, correus o flags.

**Concreció posterior del mateix encàrrec:** la responsable exigeix les pàgines i
els AJAX reals físicament a `web/public/`, classes i lògica a `web/app/` i
biblioteques a `web/vendor/`. **SUPERADA PER aquesta instrucció** l'estratègia
provisional de wrappers `_web-entrypoint.php` → pàgines d'`app/`. La compatibilitat
del checkout privat PAY conserva IDs de manifest i els mateixos bytes, amb un
resolver de fitxers privat, sense canviar CWD ni afegir routing. Continuació a
#1439, cap segona PR, cap merge ni reinstal·lació SIF. Proves locals, validació
hosting i desplegament es registren separadament al runbook de la migració.

**ACORDADA EXPRESSAMENT per la responsable (30/10/2026):** la WEB de desenvolupament s'organitzarà amb DocumentRoot físic exclusiu `htdocs/public/` i Dompdf anirà a `htdocs/vendor/dompdf/`, **sense `regal/` entremig**. El `.htaccess` de `public/` s'ha d'adaptar preservant rutes i denegacions. Les classes `Uc*` mantenen el nom; la revisió de nomenclatura queda ajornada a #1438.

**SUPERADA** la destinació provisional `htdocs/vendor/regal/dompdf/` de la proposta anterior. La nova ubicació de biblioteca és només filesystem; les rutes amigables `/regal/*` continuen sent públiques quan el nou runtime ho admeti. L'actual `web/.htaccess` i el builder `web-dev/htdocs/` no es modifiquen operativament sense tests i compatibilitat. L'acceptació de la separació **no** autoritza encara FTP, canvi efectiu de vhost, DDL, SMTP, Redsys, AEAT ni PRE/PROD. La implementació completa, regles Apache, dependències i QA són responsabilitat de la [PR #1439](https://github.com/orgmeriemprismacat-del/verifactu/pull/1439) i [issue #1437](https://github.com/orgmeriemprismacat-del/verifactu/issues/1437).

[Decisió íntegra](DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).

**Coordinació selectiva amb #1426:** es conserva la decisió ja aprovada
[DEC-REL-UC090-CODI-INCLOS-2026-10-30-01](DEC-REL-UC090-CODI-INCLOS-2026-10-30-01.md)
i els seus 166 pins, només per corregir el catàleg del builder compartit.
No canvia codi SIF ni autoritza tornar-lo a pujar. El delta GRUP de POST/CSRF/origen
s'incorpora del mateix front propietari, sense redefinir la regla de negoci.


---

## 2026-10-30 · DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01 — host compartit DEV/PRE i paths canònics

**ACORDADA expressament per la responsable:** DEV i PRE de la intranet conviuen a `intranet-pre.prisma.cat` amb prefixos `/intranet-dev/` i `/intranet-pre/`; no existeix cap host DEV separat. Aquest acord concreta la nota prèvia de `sif/config/ENVIRONMENTS.md` i **supera exclusivament** l'allowlist/URL per defecte antiga amb `intranet-dev.prisma.cat` i les rutes arrel del consumidor UC008/010. La connexió DEV → PAY-DEV/sif_dev i PRE → PAY-PRE/sif_pre segueix estrictament separada. [Decisió i criteris](DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md). Cap canvi d'HMAC, sessions globals, credencials, flags, migració ni desplegament. El mapatge URL real, les cookies i la comunicació autenticada s'han de verificar al hosting abans de GO operatiu.

---

## 2026-10-28 · EXEC-UC090-MAIN-VERIFICAT-2026-10-28-01 — UC090 DESENVOLUPAMENT COMPLET A MAIN

**Fusió expressament autoritzada per la responsable i confirmada a GitHub:** la PR #1295 passa de DRAFT a READY i GitHub retorna `merged=true`, commit `114f744b19020754465f27495a38a13b940c0ad1`. El merge conté el parent de `main` `ab65afea8a6fbf55f2415f5cb43deccd30980f7a` i la candidata completa `544ac314d3beb69a3205c792d737745afefb4d53`, arbre `dec93fd4b7575a0063a8ab2a7b1690253712807e`. **Lectura posterior de main confirma exactament el SHA**, `compare=identical`; no queda la feina només en una branca. [Acta UC090 42](../../documentacio/04-casos-us/UC-090/42-integracio-main-2026-10-28.md).

**DESENVOLUPAMENT COMPLET A MAIN** exclusivament del codi per al flux UC090 documentat (preu, excepció postpagament, validació, concessió, F1 UC074/005, família N:M, pagadors, consentiment, saldo UC029, registre de REFUND extern UC028, outbox, recuperació). Es mantenen exactament les decisions funcionals prèvies, no s'aprova cap interpretació fiscal nova.

**PROVAT localment:** 9/9 runners PHP 8.4.24, **168 PASS/0 FAIL** en els blobs de la PR, preservats exactes a main. Els quatre blobs de tancament monetari/replay verificats són `b2cf43603172a2d6905bef78cf3becfee0eed1cb`, `1cbe178d1acba33c09991dd8aed8705521f874bc`, `257c011c2232c6ac786874d90813e562a777a0bc`, `0b7d50a1d2f508d9334dbefa36ee625f04b37f6c`. Les proves d'entorn no s'han executat ni hi ha CI PASS; el codi probat no equival a E2E.

**VERIFICACIÓ / ACTIVACIÓ INDEPENDENTS:** #1403 conserva QA MySQL8, concurrència física, hosting, HMAC, banc, SMTP, AEAT. `PENDENT VALIDACIÓ FISCAL` en casos especials. **PROHIBIT INFERIR** per aquest merge desplegament/FTP, DDL, flags/secret, pagaments, factures, notificacions reals o remissions AEAT. La documentació antiga de “sense merge / PENDENT” queda **SUPERADA** per aquest ACK; es conserva com a històric.

## 2026-10-28 · EXEC-UC090-DESENV-COMPLET-INTEGRACIO-2026-10-28-01 — codi UC090 complet en candidata, fusió condicionada a verificació final

**Autorització de la responsable:** «completa la implementacio fins a tenir-lo en l'estat DESENVOLUPAMENT COMPLET. si esta complet, integral amb el main». **ACORDADA** per a UC090 quan el codi estigui acabat i conciliat, no per a cap activació operativa. No altera DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.

**Desenvolupament:** complet en la candidata #1295 al HEAD revisat `10f9807c5f8ee43752831107ae8d67367eb4ba61`. Inclou PRE/PAG i excepcional postpagament; per F1 i família PACK/GRUP/fracccional, congelació comercial i fiscalització UC074/005 per línia, titular bancari original, consentiment individual, saldo UC029 o REFUND UC028 ja confirmat externament, exits/procedència exactes, terminal i outbox, worker, recuperació d'ACK incert i guard antic→nou. [Dossier 41](../../documentacio/04-casos-us/UC-090/41-tancament-codi-uc090-2026-10-28.md).

**Correccions i evidència noves:** [3d716d583175](https://github.com/orgmeriemprismacat-del/verifactu/commit/3d716d583175907872c91c04bbef5c66d8854c07) fa idempotent el replay de repartiment després de consumir fons; [aa8b62576c51](https://github.com/orgmeriemprismacat-del/verifactu/commit/aa8b62576c512fa421f8d1b5e4134f1c2a58692b) exigeix únic consumer per lot al certificat terminal; [10f9807c5f8e](https://github.com/orgmeriemprismacat-del/verifactu/commit/10f9807c5f8ee43752831107ae8d67367eb4ba61) versiona el test monetari N:F1. 9 runners locals PHP 8.4.24, **168 PASS / 0 FAIL**, 9/9 blobs de test comprovats contra GitHub i 12/12 contractes d'entrada/servici/DDL estàticament presents. [Evidència](../../documentacio/05-proves-i-evidencies/UC-090/2026-10-28-tancament-codi-natiu.md).

**Integració:** `main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a` ja incorporat en la candidata (behind=0). La fusió a main resta condicionada a verificar els SHA de la PR i main i el resultat GitHub; una declaració sense ACK de merge no equival a codi a main. La CI remota figura `failure` però dos jobs inspeccionats no exposen passos ni logs (steps=[]; 404 BlobNotFound): **no imputar-li PASS ni un defecte PHP concret**. Es distingeix de l'evidència de codi efectivament executada.

**QA**: MySQL8/host/HTTP HMAC/SMTP/PSP/AEAT reals són #1403, **AJORNATS**, no són absència de codi. **PENDENT VALIDACIÓ FISCAL** dels casos especials. **Cap autorització** per desplegar, FTP, executar migracions, activar flags, donar ordres bancàries, enviar notificacions o AEAT.

## 2026-10-28 · UC-090 — continuació de desenvolupament i autorització de fusió condicionada

**Encàrrec explícit de la responsable:** «completa la implementacio fins a tenir-lo en l'estat DESENVOLUPAMENT COMPLET. si esta complet, integral amb el main». Autoritza fusionar **únicament** el codi UC090 quan el seu desenvolupament estigui complet i reconciliat, sense transformar-la en autorització per desplegar, aplicar DDL, activar flags, modificar dades reals, transferir fons, enviar SMTP o remetre AEAT.

**Estat verificat d'aquest tall:** PR #1295 amb nous executors familiars, atestat bancari independent, terminal/outbox, recuperació i integració de main `01d82312f395f4fb8f72ea6dc957c2f92b0bc4a6` (49 commits, 2 solapaments preservats). Encara sense regressions del codi monetari acabat de publicar: **DESENVOLUPAMENT COMPLET NO CERTIFICAT; MERGE A MAIN NO EXECUTAT**. [Dossier 39](../../documentacio/04-casos-us/UC-090/39-executors-familiars-i-reconciliacio-main-2026-10-28.md). QA d'entorn ajornada #1403.

# Registre de decisions

## 2026-10-28 · UC-030 — autorització expressa d'integració després de la composició completa

**AUTORITZACIÓ EXPRESSA DE LA RESPONSABLE, 28/10/2026:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN». Aquesta instrucció **SUPERa PER** la prohibició anterior de fusionar UC-030, però només per al merge de codi revisat, no per a l'activació de l'excepció operativa o de les remissions AEAT.

**Abast del tancament:** candidata #1391, codi de composició UC030/031 al commit `bdbb27e78d16b417d6f0f998af8822a282ed0d97`; 587 PASS PHP, 43 PASS JavaScript, 18 lint PASS (proves locals segons l'evidència datada). Revisió additiva sobre `main@8117e9524b660a9761363c1414963e0fcd8b23f4` per conservar UC035, UC031, UC053, UC007 i UC128; manifest PAY conserva les 18 fonts UC035 i incorpora les sis UC030.

**Límits vigents:** els controls UC030 continuen OFF; cap prova d'entorn, DDL, desplegament, FTP, flags, credencials, transport real, ús operatiu ni ratificació de la política fiscal s'infereix del desenvolupament o d'aquest merge. El tancament canònic requereix comprovar el SHA final a main, i s'hi registrarà el resultat real a continuació.

**SUPERADA PER l'autorització anterior** la frase històrica «prohibició expressa de merge» de l'entrada de compleció següent, només per a la integració de codi. La resta de límits i decisions queden intactes.


## 2026-10-28 · UC-030 — compleció i composició amb el selector canònic UC-031

**ACORDADA com a encàrrec exprés de desenvolupament:** la responsable reitera
«completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET».
Es completa el recorregut UC-030 declarat en la mateixa candidata #1391, segons
[DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01](DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01.md).
La integració aliena #1392 ja és comprovada a
`main@ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`; els selectors, worker, repositori
i diagnòstics publicats pels fronts #922/#924 són idèntics als canònics en aquest
tall. La composició reutilitza aquest selector i les dependències integrades;
no desenvolupa una implementació competidora en aquells fronts ni els fusiona.

**SUPERADES PARCIALMENT PER la composició revisada** les limitacions de la
candidata anterior sobre dos selectors incompatibles, diagnòstic físic i sis
fonts UC030 absents del manifest PAY. El rebuig històric, els certificats UC031,
el rebut humà UC030, FIFO, HOLD, incidències i gates conserven els seus contractes.
[Recorregut, procedència, proves i límits](../../documentacio/04-casos-us/UC-030/07-composicio-canonica-2026-10-28.md).

**Continua vigent DEC-GOV-UC-DEV-2026-10-16-01:** la certificació canònica de
desenvolupament requereix el codi i les dependències integrats a main. Aquest
encàrrec completa i publica la candidata, però no supera la prohibició expressa
de merge. Desplegament, FTP, migracions, flags i validació fiscal operativa no
s'autoritzen; les verificacions d'entorn ajornades continuen separades.



## 2026-10-28 · DEC-UC031-INTEGRACIO-2026-10-28-01 — autorització expressa d'integració a main

**ACORDADA EXPRESSAMENT per la responsable:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN». [Autorització, condició i límits](DEC-UC031-INTEGRACIO-2026-10-28-01.md). Autoritza integrar la candidata UC031 #1392 un cop comprovada la completitud del recorregut declarat i la compatibilitat amb main, preservant les integracions posteriors, inclosa UC128. Main revalidat `673c94ab332e6495ce823fa0c101b76b0896b46b`; candidata revisada `05c50ec68fee491115a9f4f10b29af5a2d5b533f`. No autoritza fusionar en bloc les branques propietàries #1316/#1296/#922/#924.

**SUPERADA PER aquesta autorització**, només per a la integració de #1392, la prohibició anterior de merge de DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01. La fusió i els SHA efectius s'han de verificar abans de declarar la integració completada segons DEC-GOV-UC-DEV-2026-10-16-01. [Implementació, proves existents i límits](../../documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md). Es mantenen les restriccions de desplegament, FTP, DDL/migracions i activació de flags. Aquesta autorització no acredita validació fiscal ni d'entorn: **PENDENT VALIDACIÓ FISCAL** dels casos operatius i verificacions #1309/#712/#723 ajornades.

### Execució de DEC-UC031-INTEGRACIO-2026-10-28-01 — #1392 fusionada

GitHub confirma #1392 **MERGED** a `main@ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`, amb pares `673c94ab332e6495ce823fa0c101b76b0896b46b` i `9820d754085b3ddfdb972fde1d1347d5abcedd18`; arbre `780313b27196c2d6fd48e0582e5ef0edc8efff2f`. Main rellegit després del merge: el mateix SHA. **DESENVOLUPAMENT COMPLET A MAIN del recorregut UC031 documentat**, segons DEC-GOV-UC-DEV-2026-10-16-01. [Abast i comprovació de la integració](../../documentacio/04-casos-us/UC-031/06-integracio-main-2026-10-28.md).

La verificació posterior confirma **123/123 fonts executades** i **185/185 fitxers necessaris** amb els blobs esperats, i conserva el manifest PAY `68d8c775dd6a28e6184f06e8ef1115964e958ecd`. [Evidència de verificació de main](../../documentacio/05-proves-i-evidencies/UC-031/2026-10-28-integracio-main/main-integration-verified.json). Aquesta comprovació acredita la preservació del codi i les dependències provades; no és una nova execució de les proves runtime.

**SUPERAT PER aquesta comprovació** l'estat anterior de desenvolupament només en candidata i d'integració pendent, exclusivament per al perímetre UC031 de #1392. Es conserva l'autorització anterior i la traça de les fonts propietàries, sense fusionar-les en bloc. Continuen **PENDENT VALIDACIÓ FISCAL** els casos operatius i **AJORNADES / NO EXECUTADES** les verificacions d'entorn #1309/#712/#723. No s'ha efectuat ni s'autoritza per aquesta integració cap desplegament, FTP, DDL/migració, activació de flags o operació real.

## 2026-10-28 · DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01

**ACORDADA EXPRESSAMENT:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Completar UC031 i les dependències reals UC074/076/077/054, continuant els fronts propietaris i la mateixa candidata #1392. [Decisió i fonts](DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md); [implementació, recorregut, proves i límits](../../documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md). Resol REJECTED/DEAD_LETTER, selecció S/N–S/X–S/S amb proves vinculades i certificat atòmic de continuació FIFO. **DESENVOLUPAMENT COMPLET EN CANDIDATA**, separat de main, validació fiscal operativa, configuració i entorn. **SUPERADA PARCIALMENT PER** aquesta reconciliació la regla històrica SUBSANACIO X=PENDING/0 i REJECTED→SENT del tall 10/10; la cancel·lació UC075 es conserva. No autoritza merge, FTP, desplegament, DDL ni flags; els seguiments d'entorn #1309/#712/#723 continuen vigents.

## 2026-10-27 · DEC-UC016-INTEGRACIO-MAIN-2026-10-27-01 — fusió de la UC-016 base

**ACORDADA EXPRESSAMENT:** «integrala a main». Autoritza integrar el codi complet UC-016 GRUP ordinari amb reconciliació selectiva i sense perdre modificacions recents de main. Les proves d'entorn segueixen ajornades a [#1381](https://github.com/orgmeriemprismacat-del/verifactu/issues/1381); la manca de QA no és bloqueig de classificació de desenvolupament complet ni de fusió del codi. No s'aproven desplegament, DDL, flags, SMTP real, Redsys, AEAT, UC-016A/B ni multireceptor. [Decisió canònica](DEC-UC016-INTEGRACIO-MAIN-2026-10-27-01.md) i [dossier de reconciliació](../../documentacio/04-casos-us/UC-016/44-integracio-selectiva-main-2026-10-27.md).


## 2026-10-28 · DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01 — integració expressament autoritzada

**ACORDADA EXPRESSAMENT** per la responsable: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN». [Decisió, abast, SHA i límits](DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01.md). Autoritza integrar la candidata #1395 després de revalidar el recorregut intern F01–F07/AL16–AL18 DEV/TEST, preservant UC128 i UC031 de main. **SUPERADA PARCIALMENT PER aquesta decisió** la prohibició de merge dels dos EXEC UC007 següents, exclusivament per a aquest lot i el seu tancament documental. La certificació canònica exigeix comprovar els blobs i les dependències al SHA real resultant; no s'anticipa la fusió. No autoritza fusionar #945/#1363/#219 senceres, ni desplegar, FTP, DDL, dades, flags o serveis reals. Proves #444/#1376/#696 ajornades i PASS previs vinculats als seus blobs.

### Execució de DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01 — #1395 fusionada

GitHub confirma #1395 **MERGED** a `main@94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`, pares `3fc0d618dd8d553dda7252dadea29c2206c19373` i `d527b1eae5c989a73ba259620a096620024ae342`, arbre `78f83eec8d2440f425e95cf14d1cb2ea16024484` idèntic a la candidata final. **DESENVOLUPAMENT COMPLET A MAIN del recorregut intern UC007 F01–F07/AL16–AL18 DEV/TEST**, segons DEC-GOV-UC-DEV. [Certificació, recorregut i límits](../../documentacio/04-casos-us/UC-007/2026-10-28-integracio-main.md) i [evidència postmerge](../../documentacio/05-proves-i-evidencies/UC-007/2026-10-28-integracio-main/README.md).

19/19 blobs de compleció, 119/119 entrades canòniques i 8/8 auxiliars comprovats estàticament; 69 paths exactes, registre i resta de main preservats, inclosos UC128/UC031/UC053. **SUPERADES PARCIALMENT PER aquest tancament** les fotografies inferiors de candidata/main pendent. Els 208 PASS de compleció i 81 del primer lot es conserven als seus blobs; cap nova execució en aquesta integració. #444/#1376/#696 ajornats. HISTORY PRE/PROD, altres UC i #715 no es tanquen per aquest lot. Sense desplegament, FTP, DDL, dades, flags ni serveis reals.

## 2026-10-28 · EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02 — completar i consolidar el recorregut de consulta

**ENCÀRREC EXPRESSAMENT ACORDAT:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». [Encàrrec, abast i límits](EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02.md) i [dossier de compleció](../../documentacio/04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md). Proxy, UI, entrada per matrícula, disponibilitat històrica i diagnòstic consolidats sobre main ebc252d5, als fronts propietaris #945/#1363 i a la candidata #1395, preservant la composició posterior de main. **Implementació completa en candidata per al perímetre DEV/TEST F01–F07/AL16–AL18; qualificació canònica PENDENT D'INTEGRACIÓ.** DEC-GOV-UC-DEV es conserva: no es certifica main per una PR oberta i l'ordre no autoritza el merge prohibit. 208 casos nous PASS, proves documentals/globals i entorn ajornats #444/#1376/#696. SUPERADA PARCIALMENT la fotografia de defectes compartits encara sense implementar del primer dossier del mateix dia; no es tanquen #715, HISTORY PRE/PROD ni altres UC. Sense desplegament, FTP, DDL, dades o flags.

## 2026-10-28 · EXEC-UC007-AUDITORIA-CONSOLIDACIO-2026-10-28-01

Encàrrec exprés d'auditoria nova i consolidació UC-007, sense merge ni actuació d'entorn. [Traça de l'encàrrec i regles preservades](EXEC-UC007-AUDITORIA-CONSOLIDACIO-2026-10-28-01.md). Aplicació del contracte existent: IDs/tipus exactes abans del cast, errors interns de consulta redactats i preflight optatiu de configuració/esquema promogut selectivament de #219. [Dossier, fonts, proves i límits](../../documentacio/04-casos-us/UC-007/2026-10-28-auditoria-consolidacio.md). Els fronts compartits #945/#1363 i consumidors UC-002 es documenten sense duplicar-los; #444/#1376/#696 continuen ajornats. No s'aproven regles fiscals, permisos, retenció, dades o activacions noves. IMPLEMENTAT/PROVAT només segons l'evidència d'aquesta branca; UC-007 no es declara acabada.

## 2026-10-27 · DEC-UC091-INTEGRACIO-MAIN-2026-10-27-01

**ACORDADA expressament**: completar i integrar el desenvolupament ordinari UC-091, amb reconciliació selectiva sobre `main` sense perdre UC-087/088/107/118/130. Es conserva l'oferta acceptada i la verificació de saldo SIF bloquejat abans de `DS_ORDER`; manifests additius, flags OFF, QA ajornada a issue posterior a publicació. No s'aproven regles noves `CURS/MES`, multireceptor, DDL, TPV, SMTP, AEAT o desplegament. [Decisió](DEC-UC091-INTEGRACIO-MAIN-2026-10-27-01.md) i [dossier](../../documentacio/04-casos-us/UC-091/06-integracio-main-2026-10-27.md).


## 2026-10-27 · DEC-UC118-INTEGRACIO-MAIN-2026-10-27-02 — candidata neta sobre main

**ACORDADA expressament** per la responsable: «SI LA IMPLEMENTACIÓ ESTA COMPLETA INTEGRA-LA AL MAIN», després de «RECONCILIA I completa la impelementacio fins a tenir-lo en l'estat DESENVOLUPAMENT COMPLET». Abast: UC-118, alta de grup WEB d'un curs/edició amb el consumidor UC-091/SIF sota el servei UC-016. [Decisió canònica i SHA](DEC-UC118-INTEGRACIO-MAIN-2026-10-27-02.md). Autoritza la fusió del **codi complet i reconciliat** sense esperar la validació d'entorn ajornada a [issue #1368](https://github.com/orgmeriemprismacat-del/verifactu/issues/1368), preservant les altres UC de main. No autoritza migracions, activació de flags, SMTP real, diners, AEAT ni desplegament. No pressuposa executades les proves pendents.

## 2026-10-27 · DEC-UC049-INTEGRACIO-MAIN-2026-10-27-01 — fusió del codi complet

**ACORDADA EXPRESSAMENT** per la responsable: «SI ESTA TTOT IMPLEMENTAT, INTEGRAHO EN EL MAIN». Revisat el perímetre UC049 de #1188: factura al contacte fiscal confirmat, QA, UI, preview/send/status/cancel, permisos i motor UC058. **DESENVOLUPAMENT COMPLET del perímetre documentat**; s'autoritza la fusió normal a main. [Decisió, revisió i límits](DEC-UC049-INTEGRACIO-MAIN-2026-10-27-01.md). **SUPERADA PER aquest acord** la permanència en DRAFT/sense merge per manca d'autorització o només per QA d'entorn ajornada. [#1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378) continua oberta; #1017/ledger UC016 no es dona per integrada. No acredita desplegament, CI verda ni activació.

## 2026-10-27 · UC-049 — reconciliació tècnica de les decisions existents

**IMPLEMENTACIÓ EN BRANCA, sense nova decisió funcional.** L’encàrrec «CTINUA LA IMPLEMENTACIO DEL CAS UC-049» continua a la PR #1188 el circuit manual de factura al contacte fiscal confirmat. [Dossier 28](../../documentacio/04-casos-us/UC-049/28-enviament-fiscal-confirmat-i-ui-2026-10-27.md): PDF immutable amb QR, contacte de l’ALTA i confirmació UC069 vinculada a la factura, operador amb permisos existents d’escriptura de factures, cua/worker UC058, preview/estat/cancel·lació i UI.

Fonts vigents: [DEC-UC069-CONFIRM-2026-10-16-01](DEC-UC069-CONFIRM-2026-10-16-01.md), [DEC-UC078-FORMATS-2026-10-16-01](DEC-UC078-FORMATS-2026-10-16.md), [dossier UC049/08, §§2 i 5.4](../../documentacio/04-casos-us/UC-049/08-reconciliacio-main-receptors-correus-2026-10-24.md). **SUPERADA PER aquesta reconciliació** la interpretació de #1374 que exigia una decisió genèrica nova o titularitat de bústia per tots els enviaments fiscals; no hi ha una aprovació nova inventada, ni un destinatari lliure. [#1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378) conserva les proves postpujada. El codi en branca i les proves natives no acrediten merge, SMTP real ni desplegament.

## 2026-10-26 · DEC-DEV-MAIL-REDIRECT-2026-10-26-01 — índex reconciliat el 27/10

**ACORDADA EXPRESSAMENT, document ja existent.** DEV ha de permetre provar el funcionament amb tots els correus redirigits a la bústia privada `SIF_DEV_SMTP_TEST_RECIPIENT`, sense una segona aprovació genèrica o per missatge. Una bústia absent és un error de configuració. TEST/PRE/PROD conserven els controls que els corresponen. [Decisió canònica i procedència](DEC-DEV-MAIL-REDIRECT-2026-10-26-01.md). Aquesta entrada n’afegeix la traçabilitat a l’índex; no altera la decisió ni la configuració efectiva.

## 2026-10-27 · UC-080 — continuació correctiva després de #1373

La [PR #1373](https://github.com/orgmeriemprismacat-del/verifactu/pull/1373) està fusionada a main amb SHA `39901472e3092d98e775ed0377c510d1c5bb7c55`. L'encàrrec «CONTINUA AMB LA IMPLEMENTACIO DEL UC-080» aplica els contractes ja acordats: loader privat abans de flags, auditoria amb identitat autenticada, replay/JSON classificats, credencials separades i PAY del mateix entorn. [Correccions i estat de l'increment](../../documentacio/04-casos-us/UC-080/16-continuacio-postmerge-fronteres-externes-2026-10-27.md). No és una nova aprovació fiscal o d'activació. Proves/lint ajornats a #1376 segons decisió 03; els dos runners nous estan escrits, no executats.


## 2026-10-27 · DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03 — fusió de codi amb QA postpujada

**ACORDADA EXPRESSAMENT** per la responsable: «JA HEM DIT QUE LES PROVES I VALIDACIONS ES FARAN DESPRÉS DE PENJAR EL CODI. CREA UNA ISSUE PER A AIXÒ I SI ESTÀ TOT IMPLEMENTAT FUSIONA AMB EL MAIN». Autoritza fusionar el codi complet UC-080 de PR #1373 sense esperar els tests postpujada, registrats a [issue #1376](https://github.com/orgmeriemprismacat-del/verifactu/issues/1376). [Decisió expressa, límits i procedència](DEC-UC080-INTEGRACIO-MAIN-2026-10-27-03.md). **No autoritza** activar flags, aplicar DDL/FTP, dades reals, SMTP, AEAT ni qualificar d'executades proves ajornades. Supera exclusivament la restricció anterior «no fusionar abans de QA».


## 2026-10-27 · DEC-UC080-GRANTS-EXTERNS-2026-10-27-02 — PENDENT DE DECISIÓ

**PROPOSADA, NO APROVADA PER A ACTIVACIÓ:** la responsable ha encarregat expressament aplicar les integracions de UC-080. El codi preparatori de la PR #1373 ara inclou emissió/revocació amb auditoria atòmica, resolutor privat d'identitat UC-102/126 per evidència aprovada, API administrativa i de campus HMAC i portal Moodle amb CSRF; **totes les rutes continuen OFF per defecte**. El procediment de verificació fiscal i representació, rol d'issuer i autorització de l'activació encara són decisions pendents. No s'admet permís per email/IDPAG/UUID. [Decisió pendent i criteris de seguretat](DEC-UC080-GRANTS-EXTERNS-2026-10-27-02.md). Branca `feat/uc080-external-access-grants-20261027`; no compleix encara el criteri global `DESENVOLUPAMENT COMPLET` ni autoritza executar DDL/activar flags.


## 2026-10-27 · DEC-UC078-INTEGRACIO-MAIN-2026-10-27-01 — integració de codi al main

**ACORDADA EXPRESSAMENT** («SI ESTÀ COMPLET, INTEGRA-HO AMB EL MAIN»): #1362 integrada amb commit `b97250c3007ea6686fef71985165450e91dea53e` i #1369 integrada amb `3b9dadb5014a99cb8006ab7ed13ee553b8e04c01`. Desenvolupament complet del perímetre **intern** de PDF amb QR, custòdia, HMAC, accés i auditoria al codi de main, amb blobs propietaris seleccionats de #1363 i QA #1288. No equival a CI/E2E/MySQL/host/QR òptic verificats, ni a accés extern, flags, DDL, FTP, SMTP, AEAT, desplegament o validació fiscal. [Decisió canònica](DEC-UC078-INTEGRACIO-MAIN-2026-10-27-01.md).

## 2026-10-27 · DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01 — intents sense factura fiscal resolta

**ACORDADA UC080:** auditar intents de descàrrega interns sense UUID fiscal resolt a `sif_audit_event`, sense inventar factures ni confiar en identitat no validada per HMAC; abans del PDO no es promet fila d'auditoria. [Decisió i límits](DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md). No aprova drets externs d'alumne/empresa/representació. PR #1363 segueix DRAFT per al cas global.

## 2026-10-27 · DEC-UC058-INTEGRACIO-MAIN-2026-10-27-01 — fusió de codi condicionada

**ACORDADA expressament per la responsable:** «REVISA SI EL CODI ESTÀ IMPLEMENTAT COMPLET. SI HO ESTÀ INTEGRA-HO AMB EL MAIN». Per a la PR conjunta #1331, s'autoritza la fusió del desenvolupament del perímetre UC-058, UC-002/023/047 postcommit després de la reconciliació selectiva amb main. No és autorització de desplegament ni substitut de les proves ajornades #1239; mantenir 503/410, flags OFF i cap SMTP/DDL/FTP. [Abast, revisió i límits](DEC-UC058-INTEGRACIO-MAIN-2026-10-27-01.md).


## 2026-10-27 · DEC-UC111-CUTOVER-CONDICIONAL-2026-10-27-04

Encàrrec exprés de completar la implementació de Secretaria i preparar #1109
per a revisió de merge: substitució del 503 incondicional per un runtime gate
**OFF per defecte**, amb doble autorització en TEST/DEV/PRE i una tercera porta
per a producció. Els permisos utilitzen els objectes de sessió autenticats,
els errors conserven 403/409/422 i WEB exigeix utf8mb4. No equival a activar
el servei, autoritzar el cutover, executar DDL o fusionar a main.
[Contracte i traça](DEC-UC111-CUTOVER-CONDICIONAL-2026-10-27-04.md).

## 2026-10-27 · DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03

Encàrrec exprés «continua amb la implementacio»: completar les correccions de
durabilitat de Secretaria/outbox/concessions i provar errors de BEGIN/SQL/COMMIT
amb PDO simulat. Mateixes regles aprovades i gates OFF; 503 HTTP preservat.
[Contracte, restriccions i traça](DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03.md).

## 2026-10-27 · DEC-UC111-INTEGRACIO-DEPENDENCIES-2026-10-27-02

Encàrrec exprés «fes»: consolidar els fronts #1018/#915/#965/#1044/#1046 revisats
a la branca propietària #1109, preservant main i una única implementació per
path. No merge a main ni activació, correus, DDL o fiscalitat real.
[Abast, restriccions, alternatives i traça](DEC-UC111-INTEGRACIO-DEPENDENCIES-2026-10-27-02.md).

## 2026-10-27 · DEC-UC111-CONTINUACIO-RECOVERY-2026-10-27-01

Encàrrec exprés «continua amb la implementacio»: completar CLI de consulta de
recuperació, sessió neta de remeses i compatibilitat amb USUARI zero de UC087.
Sense reenviament/ACK automàtic, cap nova regla de saldo/IVA ni activació.
[Abast, alternatives, límits i traça](DEC-UC111-CONTINUACIO-RECOVERY-2026-10-27-01.md).

## 2026-10-26 · DEC-UC111-IVA-FORMACIO-2026-10-26-03

**ACORDADA expressament:** la responsable confirma «Està exempt d’IVA com a
formació» per a JASOM. Es configura la regla versionada EXEMPT/0.00/E1 amb
procedència d'aquesta confirmació i el mapatge de formació existent. Supera
el registre fiscal buit provisional; no reobre el saldo, no backfilleja
snapshots ni autoritza activació o fiscalitat real.
[Decisió, fonts, alternatives i límits fiscals](DEC-UC111-IVA-FORMACIO-2026-10-26-03.md).

## 2026-10-26 · DEC-UC111-FONT-PREU-2026-10-26-02

Encàrrec exprés **«fes»** per completar la font de preu JASOM. Conservar el
càlcul existent del servidor i la seva procedència a l'outbox, dins de la
transacció UC107; lector del snapshot original i factory de context real.
No inferir IVA/exempció, no executar la migració preparada ni activar flags.
[Contracte tècnic, alternatives i límit fiscal](DEC-UC111-FONT-PREU-2026-10-26-02.md).

**Adaptació al main UC087 posterior:** font de persona amb tipus/país persistits,
validador acadèmic existent i procedència v2; sense inferir documents històrics.
[Fonts, tall i proves reexecutades](../../documentacio/04-casos-us/UC-111/2026-10-26-uc087-i-tall-final.md).

## 2026-10-26 · DEC-UC111-IDENTITAT-DOCUMENT-COMPLET-2026-10-26-01

**ACORDADA expressament:** «Sí, el DNI/NIE complet identifica la mateixa persona»,
encara que variïn correu o compte del campus. Reutilitzar el document complet
persistit i la clau `legacy-dni-sha256` ja existent; no deduir DNI des d'USUARI,
ni crear un directori o vinculació manual de Secretaria. Supera només l'exigència
interpretada de directori independent per a #1173/#1109; preu/fiscalitat segueixen
pendents de font/fase autoritzada. [Decisió, abast i traça](DEC-UC111-IDENTITAT-DOCUMENT-COMPLET-2026-10-26-01.md).

## 2026-10-27 · UC-088: conciliació i fusió del treball local

**ACORDADA expressament:** «fesho», després de concretar commit, publicació i integració. [DEC-UC088-CONCILIACIO-GUARDS-2026-10-27-03](DEC-UC088-CONCILIACIO-GUARDS-2026-10-27-03.md). Origin/main ja conté #1349; es conserva el circuit canònic i es promouen només els guards de consentiment que encara hi falten. La variant local anterior queda preservada sense importar un segon executor. Proves i estat efectiu de fusió al dossier vinculat; flags OFF, qualificació fiscal i hosting pendents, sense desplegament.


## 2026-10-27 · DEC-UC088-FUSIO-2026-10-27-02 — integració autoritzada

**ACORDADA expressament:** «integra-la amb el main». Autoritza publicar i fusionar la implementació local UC-088 preservant main, els controls UC020b/UC087/UC130 i les proteccions del repositori. Supera únicament la restricció de fusió del desenvolupament anterior; sense desplegament, flags ni migracions de hosting. [Decisió, reconciliació i proves](DEC-UC088-FUSIO-2026-10-27-02.md).

## 2026-10-27 · DEC-UC088-IMPLEMENTACIO-2026-10-27-01 — completar el desenvolupament

**ACORDADA: encàrrec exprés de la responsable**, «continua implementant fins acabar la implementacio del cas», després del lliurament parcial UC-088. Es completa el circuit tècnic de selecció i consentiment, binding fiscal, intents independents, callback i liquidació atòmica, notificacions i recuperació. S'aplica DEC-UC088 de 20/10, sense nova qualificació fiscal ni revisió manual addicional. Desenvolupament i proves locals; verificació de hosting, fusió, flags i desplegament són estats separats. [Abast, criteris tècnics i traçabilitat](DEC-UC088-IMPLEMENTACIO-2026-10-27-01.md).
## 2026-10-27 · DEC-UC081-INTEGRACIO-MAIN-2026-10-27-02

**ACORDADA expressament per la responsable:** «integra amb el main doncs»,
després de confirmar implementació i proves locals acabades. Autoritza publicar
i integrar els commits UC081 `9d8af4e8a` i `9cba5e8c4` pel circuit ordinari de PR,
preservant les proteccions del repositori i la resta de main. Main reconsultat
`1597450897953a9b8f4252aebec943292a21376b`, ancestre directe de la candidata,
sense solapaments nous. Hashes exactes de les fonts provades contrastats abans
de publicar; no es converteix CI pendent en PASS.
SUPERADA només la situació d'integració pendent d'aquest lot. Sense desplegament,
activació del recovery, migracions de hosting, nous rols/SLA o aprovació fiscal.
Alternativa descartada: deixar el desenvolupament local sense integrar després
de l'encàrrec explícit; tampoc s'importen les branques històriques #920/#1176.
[Revisió i resultat efectiu](../../documentacio/04-casos-us/UC-081/03-integracio-main-2026-10-27.md).

## 2026-10-27 · UC081 — auditoria i implementació del contracte existent

**Continuació expressa «implementa»:** es completa el requisit existent de versió
consultada abans de mutar l'expedient (UC81-PRE-001/002). Panell amb versió
obligatòria, comparació sota lock, rollback de decisions superades, preservació
del replay i vinculació al rebut atòmic UC008. Compatibilitat dels callers
legacy preservada; cap DDL ni activació. Alternativa descartada: considerar
que serialitzar escriptures ja impedeix decisions sobre una vista antiga.
Es corregeix l'assertion desfasada SENT del test de rebuig AEAT d'acord amb
el contracte UC077 ja integrat (DEAD_LETTER + incidència); worker intacte.
[Implementació, límits i evidències](../../documentacio/04-casos-us/UC-081/02-implementacio-control-versio-2026-10-27.md).

**EXEC-UC081-2026-10-27-01.** Encàrrec explícit de la responsable:
«audita i implementa el cas uc-081». Autoritza auditar, corregir i provar
el codi existent; no aprova noves polítiques fiscals, SLA o rols productius.
S'apliquen els contractes de journal append-only i idempotència ja vigents:
el replay OPEN valida també actor/evidència originals i no reconstrueix
un journal absent. Lectura current/locking per preservar obertures simultànies.
Alternatives descartades: ignorar evidència divergent, afegir un OPEN històric
o duplicar el lifecycle compartit UC008. #920 reconsultada OPEN/DRAFT;
#1336 MERGED; port del nucli ja present al HEAD local `159745089`.
[Auditoria, canvi, proves i pendents](../../documentacio/04-casos-us/UC-081/README.md).
DOCUMENTAT/IMPLEMENTAT localment; proves segons dossier. Sense desplegament,
activació, migracions operatives o modificació de les PR existents.

## 2026-10-26 · UC075 — integració efectiva a main verificada

[DEC-UC075-INTEGRACIO-MAIN-2026-10-26-02](DEC-UC075-INTEGRACIO-MAIN-2026-10-26-02.md).
La responsable autoritza «fes» per integrar #1332. La reconsulta acredita que
la fusió compartida UC076 ja és efectiva a main@c9c055b642; es verifica UC075
sobre main9755 i es registra el rebut, sense refusionar codi ni alterar runtime.
[Preservació i proves](../../documentacio/04-casos-us/UC-075/2026-10-26-integracio-main-verificada.md).
SUPERADA la fotografia anterior «candidata/no main»; flags OFF, configuració i
validació fiscal/entorn pendents, sense desplegament/FTP/migracions/enviaments.

## 2026-10-26 · UC-076 — fusió expressament autoritzada i tancament de la implementació

[DEC-UC076-FUSIO-2026-10-26-02](DEC-UC076-FUSIO-2026-10-26-02.md), ACORDADA. Instrucció expressa de la responsable: «no, pero jo la vull tancada i implementada en main». Autoritza integració normal #1332 preservant el front UC-075; supera només la restricció de no-merge històrica d’aquest lot. Desplegament, migracions, flags, entorn ajornat i validació fiscal continuen separats. [Lliurament i proves UC-076](../../documentacio/04-casos-us/UC-076/12-tancament-implementacio-main-2026-10-26.md).

## 2026-10-26 · UC075 — continuació de la implementació i verificació conjunta

L'ordre «continua fins a tenir la implementació del cas acabada» manté
[DEC-UC075-IMPLEMENTACIO-2026-10-26-01](DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md).
Es consoliden recuperació autoritativa, comprovació de font sota lock, evidència
d'execució i el pont UC074 ja integrat, preservant UC005/076 i el worker de main.
[Dossier vigent, SHA i proves](../../documentacio/04-casos-us/UC-075/2026-10-26-finalitzacio-implementacio.md).
Implementat/provat localment en candidata #1332; no main, activació ni hosting.
La regla preexistent de tres intents continua vigent; cap ratificació nova.
No s'autoritza merge, desplegament, FTP, migracions o flags amb aquest encàrrec.

## 2026-10-24 · UC-058 — dues decisions aprovades 16/10, consolidació selectiva

**REVALIDACIÓ a main@62755589d449ea8ba2ce49a43f37bf2987e4bd74.** Les dues decisions següents continuen **ACORDADES** i el productor/worker CURS ja estan integrats a main amb blobs `1203153a67ea95d7d502e8fe83210497f621d4fe` i `9c3c032568bccd3961509f6bd61c1d66c9476c72`. **SUPERADA PER aquest tall** l'afirmació històrica que el codi de CURS només existeix a #969. Aquesta secció documental i les tres regressions noves són a la candidata #1221 reconciliada; encara no es consideren integrades a main ni provades fins a aprovació i execució expressa de #1239. L'inspector privat i el manifest PAY ja són a main, sense activar SMTP. Històric original de 16/10 conservat íntegre tot seguit.

## 2026-10-16 · UC-058: continuar lot preclaim i fotografia històrica del rebut

**DEC-UC058-BATCH-PRECLAIM-2026-10-16-01 — ACORDADA.** Aprovació expressa de Meriem, 16/10/2026, en resposta interactiva «Informar i continuar»: deixar PENDING intacte, informar de l'error i continuar amb els següents dins d'un lot limitat. Implementació CURS candidata: màxim 20 per invocació, cada UUID un cop, resultat per UUID i codi no-zero si hi ha errors. Cap ajornament de NEXT_ATTEMPT_AT ni estat nou per error preclaim. Des de l'inici del claim, error → aturar lot i revisió, sense retry ambigu. Alternativa rebutjada: aturar sempre en el primer error preclaim. No garanteix avançar més enllà de 20 files invàlides sense intervenció.

**DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02 — ACORDADA.** Aprovació expressa de Meriem, 16/10/2026, en resposta interactiva «Foto del cobrament»: mantenir saldo/imports de la fotografia persistent del rebut, amb text que indica la situació just després d'aquell cobrament i pot no reflectir el saldo actual. Alternativa rebutjada: saldo vigent en enviar. Correcció de presentació v1, sense alterar payload, UUID, destinatari, import del càrrec, SENT/SENDING ni comparació estricta de la resta del missatge.

**Abast:** UC-058 CURS, CLI, render HTML/text i replay; sense regla fiscal nova, merge, desplegament, migració, flags ni enviaments reals. **Traça i casos límit:** [contracte, implementació i proves](../../documentacio/04-casos-us/UC-058/2026-10-16-decisions-lot-rebut-historic.md), PR #969. **SUPERADES PER aquestes decisions** les notes prèvies de política de backlog i validació de fotografia pendents per aquest abast.

**Estats separats:** decisions ACORDADES; DOCUMENTAT i IMPLEMENTAT **EN BRANCA #969**, no integrats a main. Revisió estàtica/textual; PHP/MySQL/SMTP/E2E **NO EXECUTATS** per ajornament consignat; DESPLEGAT: NO. Dependències #902/#862/#882/#946 i cobertura global continuen. Una decisió en aquesta branca no és encara autoritat integrada per als agents de main.

**Revalidació del perímetre · 18/10/2026 · main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6:** aquesta fitxa documenta dues decisions aprovades de CURS. **#902 JA FUSIONADA** (merge `89859625f94629c56d83649cf7c62358a962f22d`), fet que **SUPERÀ** l'anotació històrica de #902 pendent com a dependència de transport PACK/REGAL. El missatge `MANUAL_COURSE_RECEIPT` de [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) és una via independent per rebuts manuals sense `DS_ORDER` i continua només en branca. L'abast GRUP [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) no es declara complet per l'existència del compositor de correu integrat. [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020) aporta un inspector genèric read-only separadament. Totes les verificacions PHP/MySQL/SMTP/E2E de #969 continuen expressament ajornades; cap merge, flag, DDL o desplegament.

**Revalidació · 18/10/2026 · main@`2d5d100555bb26e1e9e84a96ce5d5136bb31c919`:** les decisions UC-058 segueixen ACORDADES i implementades només a la **PR #969**. El registre de main conserva totes les decisions d'altres UC; #902 està integrada, mentre #903 (rebut manual sense DS_ORDER), #976 (GRUP) i #1020 (inspector privat read-only) tenen propietat diferenciada. No s'autoritzen noves escriptures fiscals, merge, FTP, flags, DDL ni tests PHP/MySQL/SMTP ajornats.


## 2026-10-26 · DEC-UC074-FUSIO-2026-10-26-03 — integrar la branca a main

**ACORDADA per la responsable:** després de confirmar la fusió tècnicament viable, corregeix «llavors hauries d’haver fet el merge no?». S’executa la fusió i publicació de `feat/uc074-common-workflow-20261026` a `main`, mantenint flags OFF i verificació d’entorn ajornada. **SUPERADA PER aquesta decisió només la restricció anterior de merge**; desplegament, FTP, migracions i activacions continuen sense autorització. [Autorització, fonts i evidències](DEC-UC074-FUSIO-2026-10-26-03.md).

## 2026-10-26 · DEC-UC086-INTEGRACIO-MAIN-2026-10-26-02 — integració autoritzada

**ACORDADA EXPRESSAMENT per la responsable:** «doncs integrala», després d'informar que UC-086 és implementada/provada localment però encara sense commit ni integració a main. S'autoritza versionar el treball revisat, publicar la candidata, reconciliar els canvis recents de main i fusionar la PR pel circuit normal amb SHA esperat. Aquesta autorització supera exclusivament el límit anterior de no-fusió de DEC-UC086-IMPLEMENTACIO-2026-10-26-01; no autoritza desplegament, flags, dades reals, SMTP, Redsys ni AEAT.

Abast: codi/tests/manifest/dossier UC-086 de l'arbre local validat, preservant els canvis UC-013 i d'altres fronts incorporats a main. La PR històrica #927 continua draft i divergent; no se'n fusiona la branca en bloc ni s'atribueixen els seus components no promocionats a aquesta candidata. Alternatives descartades: push directe a main, forçar proteccions, substituir fitxers compartits amb versions antigues o declarar hosting validat a partir del merge. Traçabilitat i evidència de reconciliació a `documentacio/04-casos-us/UC-086/09-integracio-main-2026-10-26.md`. **DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT: 285 mètodes correctes en la candidata reconciliada.** [PR #1342](https://github.com/orgmeriemprismacat-del/verifactu/pull/1342) preparada per a fusió ordinària; CI remot failure sense passos/log disponible, sense PASS remot atribuït. El resultat efectiu i el SHA es consulten a la PR. Proves prèvies: 262 mètodes dirigits correctes; la candidata reconciliada tindrà evidència separada. Sense canvi de política fiscal.


## 2026-10-26 · DEC-UC086-IMPLEMENTACIO-2026-10-26-01 — continuació de l'auditoria de pagaments

**ACORDADA: encàrrec de desenvolupament de la responsable**, «implementa el cas uc-086» i continuació expressa «fes» després d'identificar els pendents de cobertura, reconciliació i proves. S'autoritza implementar i provar localment aquests controls; no és aprovació de regles fiscals noves, activació, fusió o desplegament. Abast executat: enllaç inequívoc REQUESTED–terminal, reconciliació append-only amb incidència/journal idempotents, callback Redsys autenticat, conciliació TPV, consulta econòmica i CLI manual/reclamació. Es reutilitza `errors_verifactu`/`sif_incident_action` i el JSON existent; no s'introdueixen esquemes paral·lels ni es modifica cap migració històrica. Alternatives descartades tècnicament: deduir èxit de correlació compartida, fabricar terminals per als orfes, alterar events o crear nous cobraments en reconciliar. [Contracte, cobertura i límits](../../documentacio/04-casos-us/UC-086/README.md). **IMPLEMENTAT LOCALMENT; proves i evidència al dossier; no main/hosting/desplegament acreditats.** La cobertura universal dels altres productors continua diferenciada de les rutes d'aquest lot.


### Continuació expressa UC-086 (26/10/2026)

La instrucció posterior «continua» amplia el mateix encàrrec als productors pendents: worker Redsys, quarantena signada, cobrament d'entitat USOC, CLI directes Redsys, importador de comprovants independents i exportacions d'evidència UC-002/023. S'han connectat també els CLI de crèdit, compensació, traspàs, reversió i devolució als ActionServices ja existents. La traça del resultat d'un procés amb commits propis declara `INDEPENDENT_COMMITS`; no s'intenta convertir-los en una única transacció ni es presenta un error de projecció/auditoria com a reversió del cobrament. Es preserven les signatures, les claus retirades en quarantena, les leases/generacions de cua i tots els flags/rols previs. Les dependències de runtime s'incorporen al manifest PAY sense construir ni desplegar cap paquet. [Contracte de continuació, proves i límits](../../documentacio/04-casos-us/UC-086/02-workers-exportacions-i-productors-2026-10-26.md). Aquest registre documenta l'encàrrec i la seva implementació tècnica; no aprova noves regles comercials/fiscals ni activació d'entorns.


### Resolució dels controls pendents UC-002/023 (26/10/2026)

La següent instrucció «continua», després d'identificar els dos controls estàtics pendents, autoritza continuar-ne la revisió dins de l'encàrrec UC-086. **Aplicació de contractes existents**, sense nova regla fiscal: es corregeixen els controls de composició perquè inspeccionin els mètodes PHP sense dependre de l'ordre de declaració ni del text humà d'un error; les proves negatives mantenen el rebuig de guards eliminats/comentats. Els fixtures de projecció i capacitat neta passen a activar explícitament el camí UC-002 que pretenen provar. La prova de precisió localitza una comprovació de tipus absent: amb `uc002Ordinary=true`, l'assignació a factura també exigeix import textual abans de SQL. El contracte dels callers antics sense opt-in es preserva. S'apliquen DEC-FRAC-2026-10-11-05 (procedència) i DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01; cap emissió, import de negoci, rol, flag o estat de hosting nou. [Codi, proves i evidència del tancament](../../documentacio/04-casos-us/UC-086/03-resolucio-controls-composicio-2026-10-26.md).


### Continuació dels canals de pagament USOC (26/10/2026)

La nova instrucció «continua» manté l'encàrrec UC-086. La revisió local identifica que `usoc/manage.php` encara usa el cobrament d'entitat sense context auditat, i que consulta/reconciliació del cas i CLI de reconciliació no produeixen parella de pagament. S'aplica el contracte ja aprovat: REQUESTED abans de validar rol/entrada, vincle exacte al terminal i commit compartit de cobrament/terminal o reconciliació/terminal. El canal HTTP consumeix el mateix intent iniciat abans de l'autorització, sense duplicar-lo ni afegir una transacció exterior a les dues fases del servei. La reconciliació posterior conserva la semàntica pendent si el cobrament ja ha fet commit. Les llistes de rols, signatures, respostes i regles econòmiques es preserven. Cap nova regla fiscal, activació, correu, fusió o desplegament. [Contracte i proves dels canals USOC](../../documentacio/04-casos-us/UC-086/04-canals-usoc-2026-10-26.md). **Implementació local; l'evidència diferencia HTTP/MySQL, contractes de font i hosting.**

### Continuació de les validacions HTTP de pagaments (26/10/2026)

La nova instrucció «continua» manté l'encàrrec de desenvolupament UC-086. Es reprodueix una denegació HMAC vàlida de registre amb un únic REJECTED històric, sense REQUESTED. A registre genèric, rebut bancari i aplicació de crèdit, la validació de JSON, rol i ruta passa dins el gateway existent; la conciliació TPV hi incorpora també la manca de configuració de rols i les metadades d'auditoria malformades. Les metadades invàlides es rebutgen amb identificadors HMAC de confiança, sense acceptar-les o truncar-les. Els nous rebutjos de registre són terminals de l'acció CREATE iniciada, en lloc de singletons ACCESS_DENIED/VALIDATION_REJECTED; els events antics es conserven. La fence UC-002 exigeix ara el veto del pilot abans de la mutació econòmica dins la frontera auditada, contrastat amb HTTP real. Es preserven permisos, contractes comercials, idempotència, atribució de fons, política del pilot i respostes; cap activació fiscal/hosting, claim 503, flag, fusió o desplegament. [Contracte, proves i evidència HTTP](../../documentacio/04-casos-us/UC-086/05-validacions-http-2026-10-26.md). Aplicació de DEC-UC086-IMPLEMENTACIO-2026-10-26-01 i DEC-FRAC-2026-10-11-05; no és nova regla econòmica ni aprovació fiscal.

### Continuació dels executors econòmics compostos (26/10/2026)

La nova instrucció «continua» manté DEC-UC086-IMPLEMENTACIO-2026-10-26-01 i l'aplicació de DEC-FRAC-2026-10-11-05. Es reprodueix el 403 autenticat sense cap event de pagament a l'execució econòmica de canvi de curs. Les APIs de canvi de curs (`economic_complete`) i baixa (`execute`) s'envolten amb el gateway abans dels permisos/validacions del comandament. Els executors incorporen una entrada explícita `executeInTransaction`, sense BEGIN/COMMIT/ROLLBACK propis; les entrades antigues que posseeixen la transacció conserven el contracte. En la baixa auditada, la lectura del cas es bloqueja i la reconciliació prèvia de fons participa en la mateixa transacció. Terminal, devolució/crèdit/traspàs, procedència i estat del cas es confirmen junts. Una decisió pendent es registra PARTIAL, mai com a execució econòmica completa. El nou adaptador copia només IDs i estat a la traça, conservant la resposta comercial; no canvia cap decisió fiscal, prova de banc, propietari o import. Les classificacions fiscals sintètiques de les proves són fixtures, no un productor/aprovació fiscal de runtime. [Contracte, proves HTTP/MySQL i límits](../../documentacio/04-casos-us/UC-086/06-executors-compostos-2026-10-26.md). Implementació local i manifest preparat; sense activació, merge, hosting o desplegament.

### Continuació de cancel·lacions USOC (26/10/2026)

L'encàrrec «continuem» manté DEC-UC086-IMPLEMENTACIO-2026-10-26-01 i concreta la cancel·lació USOC. La petició HTTP s'audita abans de permisos i gates, amb context HMAC; cada devolució per pagador comparteix transacció amb el seu terminal LINK_REFUND. El procés general declara INDEPENDENT_COMMITS: una fallada posterior conserva rectificatives i devolucions ja confirmades, checkpoints i recuperació explícita; no es fabrica una reversió fiscal. L'intent de procés només pot començar una vegada. Es preserven els flags separats de cancel·lació, retorn i UC-005, els rols i les decisions UC-074. Les fixtures s'alineen amb els identificadors acceptats i les atribucions originals, sense canviar validadors fiscals. [Contracte i evidència](../../documentacio/04-casos-us/UC-086/07-cancellacions-usoc-2026-10-26.md). Implementació/proves locals; cap activació, emissió real, merge o desplegament.

### Tancament del desenvolupament UC-086 (26/10/2026)

La responsable concreta expressament «implementa fins a tenir el cas d'us acabat». Es manté **ACORDAT l'encàrrec de desenvolupament** de DEC-UC086-IMPLEMENTACIO-2026-10-26-01, sense autorització operativa. Es completa l'adopció dels punts d'entrada PAY revisats: consultes d'estat/recuperació USOC i comprovants, sortides JSON dels CLI, recuperadors i emissió conjunta de factura/cobrament. Aquesta última usa el hook existent abans del commit: factura, cobrament i terminal d'auditoria són atòmics; els processos amb altres commits conserven la frontera independent declarada. Els nous intents de fraccionament manual incorporen vincle exacte v1, incloent denegació, validació i fallada tècnica; l'històric es conserva.

L'inventari versionat i el control estàtic documenten els punts d'entrada revisats i detecten canvis de font o nous consumidors directes que encaixin amb els patrons. No són una prova formal de qualsevol graf de crides futur. La revisió corregeix el pendent atribuït a `UsocCourseChangeExecutionService` i `NovicePromotionRootRefundExecutionService`: no tenen caller operatiu en els canals canònics; no s'activen nous fluxos per tancar l'auditoria. SUPERATS PER [dossier08](../../documentacio/04-casos-us/UC-086/08-tancament-desenvolupament-2026-10-26.md) els pendents d'adopció del perímetre operatiu dels dossiers anteriors. Alternatives descartades: alliberar informes abans del terminal, tractar un procés amb commits propis com a transacció global, deduir èxit d'una correlació compartida o activar serveis inactius. **DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT** segons l'evidència final del dossier; **VERIFICAT AL HOSTING / DESPLEGAT: NO**. Cap nova decisió fiscal, migració, rol, flag, SMTP, Redsys real, AEAT, fusió o desplegament.

## 2026-10-26 · DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02

**ACORDADA:** la responsable demana implementar tot el circuit UC-074. [Abast, consum selectiu de #1296/#1313 i límits](DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02.md). Branca pròpia, sense merge/desplegament/migracions/flags; verificació del hosting ajornada. Implementació i evidència final: [circuit comú, sortides suportades, proves i límits](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-implementacio-circuit-comu-20261026.md).

## 2026-10-26 · DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01 — sortides fiscals i criteri de tancament

**ACORDADA EXPRESSAMENT per la responsable (26/10/2026):** el recorregut comú UC-074 ha de rebre el cas autoritatiu, proposar el tractament, exigir confirmació autoritzada, integrar els executors UC-005/075/076 i les altres sortides aplicables (UC-001/004, `NO_FISCAL_EFFECT`, revisió/UC-008/081), i retornar evidència correlacionada sense duplicacions. Les funcions Intranet de factures, baixa UC-027/072 i canvi UC-026/071 reutilitzaran aquest servei; la resta d’economia/acadèmia/comunicacions continua al procés d’origen. **Correcció d’ID:** UC-006 és devolució/saldo/compensació, no canvi de curs complet. La verificació d’entorn queda per quan es pengi el codi. No es crea un segon classificador ni es declara completa la integració actual. [Decisió i criteris detallats](DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md) · [Mapa i diagrama](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-criteri-tancament-i-processos-20261026.md).

**Ordre i estats informats posteriorment:** acabar ara la revisió UC-074; UC-005/075/076 es revisaran després. La responsable informa UC-001 implementada, UC-004 pendent i UC-008/081 en curs. [Revisió de codi/contractes i proves locals](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-revisio-acotada-20261026.md): 79 PASS existents i sonda addicional amb 1 control PASS / 2 FAIL reproduïts. Revisió lliurada; implementació general parcial; sense certificació nova dels UC externs ni verificació d’entorn.

## 2026-10-26 · DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01 — revisió de factures; baixes i canvis als seus UC

**ACORDADA EXPRESSAMENT per la responsable (26/10/2026):** continuar aquest front només amb la revisió del tractament de factures. La implementació de baixes UC-027/072 i canvis UC-026/071 (economia UC-006) queda als seus casos d’ús i no condiciona el tancament d’aquest front; es conserva l’auditoria com a traspàs. La consulta dels lots 1–6 està implementada/provada localment; proposta, confirmació i execució continuen pendents del contracte canònic UC-074 i executors propietaris, sense duplicar-los. La **verificació d’entorn es farà quan es pengi el codi**, separada de la implementació i les proves locals. Cap autorització de merge, desplegament, FTP, migracions o flags. [Regla, origen, alternatives, vigència i criteris de tancament](DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md).

## 2026-10-26 · DEC-UC075-IMPLEMENTACIO-2026-10-26-01 — recorregut complet preparat

**ACORDADA per instrucció expressa de la responsable:** completar el codi UC-075
en el front existent #1316, absorbint la correcció #1323, amb recuperació de
l'ALTA d'una anul·lació rebutjada, executor auditat, adaptador Intranet i
manifest additiu. [Decisió i procedència](DEC-UC075-IMPLEMENTACIO-2026-10-26-01.md).
Causes/rols reals i validació fiscal pendents; flags OFF, allowlists buides.
No modifica les regles d'UC-076 ni el front AEAT #1297, no autoritza merge,
desplegament, DDL, FTP o enviaments. Estat de candidata i proves locals al
[dossier UC-075](../../documentacio/04-casos-us/UC-075/2026-10-26-implementacio-recorregut.md).

## 2026-10-26 · DEC-UC076-IMPLEMENTACIO-2026-10-26-01 — implementar el backend de subsanació

**Reconciliació de la candidata amb main762 UC077/UC044:** es preserven els runtimes integrats i el nou comprovador/ledger canònics; s’afegeix el delta propietari i es repara l’omissió de set entrades PAY ja integrades. [Fonts, recorregut i límits](../../documentacio/04-casos-us/UC-076/11-reconciliacio-main-762-2026-10-26.md). Sense merge, BD o activació.

**Dependència d’identitat PRE/PROD preparada, inactiva:** connector/gate compartits, perfils segons ENVIRONMENTS, fonts amb aprovació externa i proves locals. [Contracte i límits](../../documentacio/04-casos-us/UC-076/10-preparacio-identitat-pre-prod-2026-10-26.md). SUPERADA PARCIALMENT la manca d’aquest codi, sense aprovar flags, credencials, criteris fiscals o entorn.

**Consolidació entrada comuna sobre main cf062:** #1316 `fa0ceb6a6` + #1333 `3eb803f4a` a la mateixa #1332, preservant UC005 concurrent. [Recorregut, fonts i pendents](../../documentacio/04-casos-us/UC-076/09-consolidacio-entrada-comuna-2026-10-26.md). SUPERADA PARCIALMENT la manca d’entrada d’aquesta variant; sense activació, merge o validació d’entorn.


**Continuació d'entrada comuna:** el mateix encàrrec es materialitza amb context
de factura autoritzat, POST de navegació protegit i consum del workflow UC-076
existent. Suport a #1316 i hooks a la mateixa #1333, sense segon classificador.
[Contracte i proves](../../documentacio/04-casos-us/UC-076/08-entrada-comuna-2026-10-26.md).
**SUPERADA PARCIALMENT** la manca d'entrada comuna d'aquesta variant; altres
sortides UC-074 i verificacions d'entorn es mantenen al seu abast/propietari.
**Reconsulta de main després del seu avanç a `33f16191f`:** #1297 ja hi és
integrada i es conserva byte a byte. La candidata #1332 hi afegeix el codi
UC-074/075/076 de #1316. [Reconciliació i verificació vigents](../../documentacio/04-casos-us/UC-076/07-reconciliacio-main-33f-2026-10-26.md).
S'aplica `DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01`: tres intents totals per
defecte, incidència/revisió en esgotar-los, REVIEW/UNCERTAIN sense autoreenviament.
**SUPERADA** la motivació antiga que tractava la proposta d'alertes com a
bloqueig d'implementació. La proposta no canvia llindars ni autoritza operació.

**Consolidació a la candidata existent #1332:** per continuació expressa de
l'encàrrec, es recull el codi #1316 `2ee8926` i l'actualització AEAT #1297
`1701621`, mantenint els propietaris, els SHA i els guardes. [Regla d'integració,
resolucions i proves](../../documentacio/04-casos-us/UC-076/06-integracio-candidata-2026-10-26.md).
No hi ha nou executor ni ratificació implícita de
`PROP-UC054-QUEUE-HEAD-2026-10-18-01`; continuen OFF, sense merge, BD o desplegament.

**Continuació de l'encàrrec:** consumidor Intranet específic sobre el mateix
contracte i executor, amb confirmació i recuperació duradora de la mateixa
operació. [Rutes, procedència i dependències de codi](../../documentacio/04-casos-us/UC-076/05-consumidor-intranet-2026-10-26.md).
79 comprovacions noves PASS; pantalla comuna i #1332 pendents dels seus fronts.
No incorpora causes/rols reals ni activa configuració. La nota de backend
següent continua vigent per al seu perímetre.

**Encàrrec exprés de la responsable:** implementar UC-076. [Abast, font i límits](DEC-UC076-IMPLEMENTACIO-2026-10-26-01.md).
Continuació al front propietari #1316 amb la font `fiscal_snapshot` immutable de
l'ALTA, mapper/executor canònics, proposta/confirmació, registre/control/cua/audit
atòmics i consulta/recuperació per aprovació. Codi `de479894352dc6b3d0e8036d987b1a198352bb9b`;
22 casos SQL SQLite en memòria PASS. No és un criteri fiscal nou: causes/rols reals
continuen subjectes a la seva política i flags OFF. La nota següent és **SUPERADA
PARCIALMENT PER aquesta implementació** quant a font, control i recorregut backend;
es conserven els seus SHA/evidències i els límits main/entorn/desplegament.

## 2026-10-26 · UC-076 — revalidació tècnica, sense nova regla fiscal

Base `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; [dossier revalidat](../../documentacio/04-casos-us/UC-076/README.md).
Es preserva la política canònica de correccions de 10/10: subsanació com a nou
`RegistroAlta` de la mateixa factura, sense moviment econòmic. La fotografia
antiga del 23/09 sobre `SIN_REGISTRO_PREVIO` queda **SUPERADA PER** la taula del
§4 de la política de 10/10 (PENDING/PENDING/0 intents), no per una nova decisió fiscal.
Correccions tècniques en branca: text fiscal sense coercions i transaccions sense
èxit si BEGIN/COMMIT retornen false, conservant l'error primari si falla el rollback.
**Codi `d1125b2344fd5e2eb8f278b3dbdb1730d0284059`, 32 tests PASS locals**;
main i #1316 diferenciats. Font autoritativa, contracte/consumidor UC-074, variants
i permisos encara pendents; **PENDENT VALIDACIÓ FISCAL**, proves d'entorn ajornades,
sense merge, migració, flags o desplegament. No declara UC-076 acabada.

## 2026-10-24 · DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01 — paquet únic de consolidació

**ACORDADA EXPRESSAMENT per la responsable (24/10/2026):** UC-002, UC-023, UC-047 i UC-058 estan vinculades i s'han de consolidar com **un sol recorregut**. No considerar implementada completament la unitat mentre algun productor, consumidor, journal, worker, DDL necessari o enllaç de pantalla obligatori continuï només en una PR draft o staged. El cobrament únic SIF, la primera F1 quan correspon, la projecció WEB postcommit i la notificació de rebut tenen propietaris separats però criteri de completitud conjunt. **No confondre integració de codi amb validació d'entorn, GO o desplegament**; 503/410/flags OFF i proves ajornades #1239 continuen. Preservar el SAVE_SEND de notes separat d'UC-058 i de les seves notificacions de rebut. [Decisió canònica, alternatives, evidència i pendents](DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md).


## 2026-10-23 · DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02 — dos correus obligatoris; Secretaria via intranet

**ACORDADA EXPRESSAMENT per la responsable, 23/10/2026:** `SAVE_SEND` de notes/acord de fraccionament exigeix els correus vàlids **tant de l'alumne com de Secretaria**; cap dels dos pot faltar i no es pot declarar enviament complet a un de sol. Les dades de Secretaria es recuperen **de la BD de la intranet mitjançant `getauthSecretaria()`**, com ha indicat la responsable; ni email fix, ni receptor fiscal, ni GET. **La consulta, verificació i gestió d'incidències corresponen a la pantalla d'intranet**, a resoldre quan s'implementi aquella pantalla, sense duplicar el lector o la UI dins el SIF. Aquesta decisió **AMPLIA** [DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01](DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01.md). [Decisió completa, origen, alternativa i límits](DEC-UC002-SAVE-SEND-CORREUS-INTRANET-2026-10-23-02.md) · [Issue #1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237).

**Límit verificat:** `intranet/Intranet.php` supera el límit de lectura del connector; **signatura i resultat real de `getauthSecretaria()` pendents de comprovació** al front de la pantalla. Aquest acord no aprova encara plantilla, consentiment/confirmació ni semàntica de transport/reintents; `HOLD_POLICY`, `SAVE_SEND` HTTP 403, POST de notes 503, GET legacy 410 i flags OFF continuen intactes. Documentat en #1167 i #1218, **no a main ni desplegat**.


## 2026-10-23 · DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01 — alumne i Secretaria

**ACORDADA EXPRESSAMENT per la responsable el 23/10/2026:** quan s'executi `SAVE_SEND` d'observacions o d'acord de fraccionament de Consulta alumne (UC-002), la comunicació ha de tenir **dos destinataris: l'alumne de la inscripció i Secretaria de PrisMa**. No s'ha triat l'enviament només a un dels dos ni la selecció lliure de destinataris en cada acció. Això no fixa adreces concretes, font de dades, plantilla, alternatives si falta correu, consentiment, confirmació, ni política de reintents: **continuen PENDENTS DE DECISIÓ**. [Contracte, motiu, excepcions i traça](DEC-UC002-SAVE-SEND-DESTINATARIS-2026-10-23-01.md) · [Issue #1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237).

**Lliurament actual:** decisió documentada a #1167 i candidata #1218, **en branca, no a main**. `SAVE_SEND` HTTP prohibit (403) i endpoint de notes 503; outbox `HOLD_POLICY` sense SMTP, GET econòmics antics 410. Aquesta aprovació dels destinataris no autoritza un correu real ni una mutació fiscal; el desenvolupament de la notificació pròpia resta pendent, i les proves d'entorn segueixen ajornades a #1239.


## 2026-10-23 · DEC-UC002-CONSULTA-ALUMNE-MINIMA-2026-10-23-01 — consulta sense mutacions i sense restauració monolítica

**ACORDADA EXPRESSAMENT per la responsable el 23/10/2026:** consolidar el recorregut mínim de Consulta alumne entre #1167 i #903, preservant la cerca existent, blocant els antics GET econòmics i permetent només una consulta SIF autoritzada o l'accés separat al workspace, mai una modificació de cobraments des del modal.

**Motiu:** el modal antic combinava lectura amb `save`/`save-send` per GET i camps econòmics; el monòlit de cerca de #1130 encara no és una dependència completa i segura a `main`. **Alternativa descartada:** restaurar tota la intranet antiga o fusionar #903 (183 fitxers) i #1130 en bloc només per aquest recorregut. **Abast:** pàgina Consulta alumne, protecció capture, consulta no monetària i enllaç de navegació; no canvia UC-023, fiscalitat, SMTP, notes ni writers.

**Estat de lliurament:** documentat i implementat en candidata `integration/uc002-consulta-alumne-readonly-1167-903-20261023`; les barreres HTTP 410/503 es conserven; **no verificat en navegador, MySQL ni hosting i no desplegat**. El lector SIF i el workspace continuen 503 fins a autorització E2E. La cerca original depèn de #1130 i no s'importa en aquesta candidata. [Dossier](../../documentacio/04-casos-us/UC-002/2026-10-23-consulta-alumne-minima-1167-903.md).


## 2026-10-20 · DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01 — un únic receptor fiscal per pagament, fraccions per destinataris diferents

**ACORDADA EXPRESSAMENT per la responsable 20/10/2026:** un mateix `IDPAG` pot representar més d'una compra, però **cada pagament** és per al receptor fiscal confirmat a la pantalla de facturació. Si les compres corresponen a **receptors fiscals diferents, els pagaments s'han de fraccionar/separar per receptor**. No s'autoritza un únic CHARGE que cobreixi dues factures amb destinataris fiscals diferents. **SUPERADA PARCIALMENT per aquesta decisió** la regla `DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01` sobre 1 CHARGE/N receptors; preservar la resta de decisions sobre cobertura, imports, fraccions i traçabilitat. [Decisió amb exemples, alternatives, procedència i abast](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md), front documental [#961](https://github.com/orgmeriemprismacat-del/verifactu/pull/961).

**Límits:** decisió funcional registrada ara en PR #961, **NO integrada a main fins a merge**. Continua **PENDENT VALIDACIÓ FISCAL** la legitimitat del destinatari en pagaments de tercers. Les candidates [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) i [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) s'han de reconciliar amb aquesta regla abans de desenvolupar o activar cap executor; no inferir factures ni receptors dels `IDPAG`. Sense merge/deploy/DDL/flags.


## 2026-10-18 · DEC-UC078-FORMATS-2026-10-16-01 · PDF amb QR per al receptor fiscal

**ACORDADA EXPRESSAMENT 16/10/2026**: la factura del destinatari es lliura com a **PDF amb QR fiscal integrat**; el registre XML és per a la comunicació AEAT. **No** s'aprova XML Facturae per al destinatari ni PNG QR independent. [Decisió original i alternatives](DEC-UC078-FORMATS-2026-10-16.md), font propietària [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928).

**Lliurament d'aquest lot (18/10):** sis fitxers de worker/renderer/custòdia/descàrrega + proves del propietari #928, promocionats byte-identicament en la candidata `integration/uc087-uc078-pdf-custody-main-20261018`. La decisió **no autoritza** esborrar document_job, re-renderitzar documents publicats, ignorar hash SHA-256, relaxar l'òptica QR del PDF final, ampliar formats ni desplegar. Dependències independents #876 lectura privada/symlinks, #921 metadades DB i #923 descàrrega/parsing **segueixen en branques** i s'han de conciliar abans de l'operació. **NO EXECUTAT / AJORNAT:** prova conjunta de checkout, MySQL, HTTP/HMAC/ACL, QR llegible del PDF final, FTP/hosting i crash #696. IDOtro continua OFF; cap activació fiscal.

**ESTAT D'IMPLEMENTACIÓ REVALIDAT POSTMERGE (18/10, sense nova decisió fiscal):** PDF amb QR, worker i custòdia **INTEGRATS A MAIN per #1170** (`de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`), i lectura privada, metadades, cua documental i descàrrega interna signada **INTEGRATS A MAIN per #1177** (`1a584036647f73aec9477973264df85e5ef63125`). La fotografia anterior de #876/#921/#923 com a dependències sense codi integrat queda **SUPERADA PER #1177** quant als blobs promocionats, **no** en proves d'entorn. **ACORD PDF+QR INALTERAT:** registre XML exclusiu AEAT, sense format Facturae/PNG independent destinatari. IDOtro OFF, 7 HTTP 503 UC069; HMAC/ACL/host, MySQL, PDF òptic final i crash #696 **NO EXECUTATS / AJORNATS**. Cap desplegament/FTP/DDL/flags. Dossier [UC078/13](../../documentacio/04-casos-us/UC-078/13-integracio-descarrega-segura-2026-10-18.md).

## 2026-10-16 · DEC-UC047-STATE-2026-10-16-01 — Resum de l'últim estat SIF

**ACORDADA per Meriem**, resposta expressa «sí clar» a mostrar l'últim estat confirmat del SIF, conservar l'històric i impedir retrocessos causats per reintents antics. [Regla, motiu, alternatives i límits](DEC-UC047-STATE-2026-10-16-01.md). Substitueix la proposta UC047-STATE-01. Implementació en [PR #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), encara no integrada. No autoritza merge, DDL, flags ni desplegament.

## 2026-10-18 · DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02 — dues columnes iguals; malformats no vàlids

**ACORDADA EXPRESSAMENT PER LA RESPONSABLE, 18/10/2026.** [Contracte funcional, casos i procedència](DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md). Confirma que `factures.factura_relacionada` té **el mateix significat** que `inscripcions.FACTURA_RELACIONADA`: `NULL`, `0` o `''` són absència legítima de factura relacionada i pagament al registre legacy (**NO 503**). Els valors reals `abc`, `-7`, fora de rang i altres valors no decimals són **invàlids i donen 503 fail-closed** (mai convertir-los en absència).

**AMPLIA** [DEC-UC001-INSC-FACTREL-2026-10-18-01](DEC-UC001-INSC-FACTREL-2026-10-18-01.md) sense invalidar la regla de matrícula. **SUPERADA PER aquesta ampliació** la reserva d'aquella decisió que no s'estenia a factures i la classificació funcional pendent de #444. Els controls per origen `INSCRIPCIO` / `HISTORIC_WEB_FACTURES` continuen requerint una **primera consulta SIF** i el resultat del legacy no prova absència de cobrament SIF posterior. Una relació positiva requereix la segona consulta SIF.

**Estats:** implementació i tests de regressió preparats en PR #1015, promoguts selectivament a #939; diagnòstic de dades real, execució MySQL, concurrència, HTTP i deploy **PENDENTS DE VERIFICACIÓ, no de decisió**. Cap merge/flag/DDL/FTP autoritzat.

## 2026-10-18 · DEC-UC001-INSC-FACTREL-2026-10-18-01 — NULL/0/buit a inscripcions és absència legítima

**ACORDADA EXPRESSAMENT PER LA RESPONSABLE (18/10/2026).** [Decisió canònica i procedència](DEC-UC001-INSC-FACTREL-2026-10-18-01.md).

**Regla:** a `inscripcions.FACTURA_RELACIONADA`, SQL `NULL`, `0` numèric/textual o `''` signifiquen **sense factura relacionada i sense pagament al registre històric**. No són errors ni poden provocar `503` pel sol valor. El guard de UC-001/007 conserva la cerca SIF inicial per `INSCRIPCIO` abans de donar absència de relació; un estat legacy no substitueix la consulta al ledger SIF d'un cobrament confirmat posterior. El codi ja retorna `null` en aquests casos; s'afegeixen regressions per assegurar-ho.

**SUPERADA PARCIALMENT PER aquesta decisió** l'afirmació dels dossiers UC-001 43/44 i de la issue #444 que faltava decidir si aquests tres valors de **la columna d'inscripcions** eren dades corruptes. **CONTINUA PENDENT** el tractament de `factures.factura_relacionada` i de valors realment malformats (p. ex. `abc`, `-7`) fins a evidència i decisió pròpia. No s'estén aquesta regla a altres columnes ni s'aproven noves classificacions fiscals.

**Estats separats:** decisió documentada en candidata #1015/#939 fins a incorporació expressa a `main`; comportament preexistent en codi, regressions afegides però sense proves d'entorn. Cap merge, DDL, flag ni desplegament per aquesta anotació.

## 2026-10-18 · DEC-UC128-MINIM-2026-10-16-01 · Fase mínima fiscal abans de snapshot

**ACORDADA PARCIALMENT el 16/10/2026**, aprovació expressa recollida en [DEC-UC128-MINIM-2026-10-16-01](DEC-UC128-MINIM-2026-10-16-01.md). Capturar i confirmar dades reals del receptor fiscal abans del snapshot, país ES inicial modificable i província no buida quan domicili ES; normalització postal avançada **AJORNADA** sense relaxar guards. **Codi WEB/PAY CURS/GRUP/REGAL i revalidació SIF INTEGRATS A MAIN per #1160** (merge `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`), a més del nucli UC087 #1146 i UC069 #1125 amb 7 HTTP 503. La fotografia històrica «només en candidata de #945» queda **SUPERADA PER #1160**. Manifest de 4 dependències WEB/PAY de #976 **integrat selectivament a main per #1166** (merge `59ca8400f481ed4ab81b63da7b35fc209583ff14`), sense publicació a entorn; PACK segueix #1006. **PENDENT VALIDACIÓ FISCAL:** IDOtro OFF, NIF censal, tipus 07, CP no-ES i multireceptor. Proves natives completes/entorns **NO EXECUTATS / AJORNATS**, sense deploy/DDL/FTP/flags.

## 2026-10-18 · DEC-GOV-UC-DEV-2026-10-16-01 — estat de desenvolupament separat de les proves

**ACORDADA segons aprovació explícita del 16/10/2026 registrada a la PR #966.** [Decisió canònica](DEC-GOV-UC-DEV-2026-10-16-01.md) i [fitxa històrica UC-003/16](../../documentacio/04-casos-us/UC-003/16-certificacio-desenvolupament-2026-10-16.md). Per una UC, determinar l'estat del **DESENVOLUPAMENT** sobre codi i dependències integrats a un SHA; no qualificar un defecte de codi com a simple manca de proves ni exigir E2E per declarar acabat només el desenvolupament dins d'un perímetre explícit. Les categories DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT i DESPLEGAT continuen independents.

**SUPERADA PARCIALMENT** la confusió de «desenvolupament pendent» amb «MySQL/CI/PRE pendents»; això **no** supera els gates de seguretat, fiscalitat, acceptació o desplegament. En el nucli UC-003, les correccions de codi #1112 (merge `8d22428c69ede6741a7ce582ea337619f1e5ade6`) i #1043 (merge `2d96380637cbbe4161d45033ea33ce8bbbc0ec27`) ja estan integrades. [Consolidació postmerge i estats revalidats](../../documentacio/04-casos-us/UC-003/23-consolidacio-postmerge-2026-10-18.md). L'afirmació històrica de «nucli acabat» del 16/10 va requerir les dues correccions posteriors; no es fa passar el SHA antic per l'actual.

## 2026-10-17 · Classificació documental en quatre àmbits (sense moviments massius)

- [DEC-DOC-QUATRE-AMBITS-2026-10-17-01](DEC-DOC-QUATRE-AMBITS-2026-10-17-01.md): **ACORDADA COM A CRITERI ORGANITZATIU**. Separar l'índex de producte, compliment fiscal, desenvolupament i control, preservant les fonts i les rutes; revisió final i paquet de lliurament després de la validació mínima WEB → PAY/SIF → compra, sense equiparar-la a validació global AEAT. **Classificació documentada en branca fins a merge; no renumeració, cap UML verificat automàticament ni signatura.**



## 2026-10-17 · DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02 · Resolució original Moodle→WEB

**ESTAT: ACORDADA EXPRESSAMENT PER LA RESPONSABLE (17/10/2026).** «Secretaria no ha de fer cap vinculació ni verificació. Es fa automàtic a partir d'inscripcions.USUARI». [Decisió, procedència i controls](DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md).

**Regla vigent:** autenticació Moodle real → `$USER->username` canònic → `WEB.inscripcions.USUARI`; consultar automàticament les inscripcions originals per SELECT preparat i postcomprovació literal, sense `Moodle.user.id` com a propietari WEB, sense `VERIFIED`, signatures de Secretaria ni noves taules de vinculacions. La matrícula, l'IDPAG, el saldo i els controls del cobrament continuen existents. El comprovant UC107 fa la mateixa revalidació de l'owner dins de la transacció amb auditoria V2.

**SUPERADA PER aquesta decisió** `PROP-UC106-IDENTITAT-2026-10-17-01` en la part que exigia una vinculació manual per matrícula, actor validador, prova opaca i revocació d'un `binding` nou. La proposta no era una regla funcional confirmada, i l'original ja feia la consulta automàtica. La migració `uc106_campus_enrollment_binding` és **OBSOLETA/NO APLICAR**; conservar-ne la procedència però no crear ni esborrar dades. El `Moodle.user.id` pot identificar l'actor de l'auditoria, no substituir `USUARI`.

**Estat de lliurament independent:** implementació i regressions en branca UC106/34 fins a la seva integració; no acredita correspondència de comptes real, anàlisi de col·lisions històriques, MySQL/hosting, SMTP/Redsys/PAY/SIF/AEAT o E2E ni autoritza DDL/flags/desplegament.

## 2026-10-17 · Visibilitat de descomptes i inscripcions històriques (UC-116)

- [DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17](DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md): **ACORDADA FUNCIONALMENT** per la responsable. Gestió i Facturació consulten el descompte de la inscripció des de Consulta alumne; els descomptes històrics apareixen també a la validació de descomptes, encara sense `UC116_DOC`. La consulta de `TIPUS_DESC/VALID_DESC` del WEB no atorga dret a llegir documents, decidir ni cobrar. Implementació de lectura en branca, sense tests d'entorn o desplegament; rols reals consultats a intranet.rols(ID,ROL) amb sessió revalidada.

**Estat separat:** decisió versionada en la branca candidata; no considerada present a `main` fins a la integració expressa. Les decisions no resoltes de retenció final de mes i document mínim per categoria continuen sense canvis.

## 2026-10-17 · Traçabilitat DEC-UC020C-2026-10-17-02 / integració #1097

- [DEC-UC020C-2026-10-17-02](DEC-UC020C-2026-10-17-02.md) — **ACORDADA FUNCIONALMENT** a la propietària #978: `promocions.ACUM=1` aplica el codi sobre el net preexistent; `ACUM=0` el substitueix calculant sobre la base original i pot requerir reconfirmació. Imports en cèntims exactes, no provenen del POST. Aquesta entrada indexa una decisió preexistent: **no amplia l'aprovació fiscal ni autoritza cap desplegament, DDL o flag**.
- [Consolidació #1097](../../documentacio/04-casos-us/UC-020/2026-10-17-uc020cd-integracio-atomica-main-pr1097.md) — **CODI IMPLEMENTAT I INTEGRAT A `main`** el 17/10/2026 mitjançant [PR #1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097), merge `951ab95ad370c952e0da47983b0f9afeaa68876b` (pares: `74d5f2ea64072ec1107b63f2e8102d63ad8cd1dc` + `4c4d6ec19fba6c120436ce6300860cf4adcfeeb8`). Reutilitza #1052 per claim/PriceGuard, #978 per proves temporals/PAY-SIF i conserva les millores de `main` d'UC019/106/107. `ACUM=1` acumulat, `ACUM=0` substitutiu amb una sola prova i `TIPUS=15` segons la precedència de `original` estan codificats. **VERIFICACIÓ FINAL CONJUNTA PENDENT**, inclosos MySQL, Redsys, factura SIF/PDF/QR/AEAT i E2E; el merge **no implica GO**, DDL, flags ni desplegament. Les PR origen #978/#1052 i la complementària #1089 requereixen revisió de deltes abans de qualsevol merge posterior.

## 2026-10-17 · Conciliació de decisions aprovades UC-069, UC-087 i UC-088

**Conciliació documental additiva sobre main@317227afd4fd13697b0b879838a5ec6f98861fbf.** Es preserva íntegrament el registre anterior; les decisions originàries de #944, #942 i #961 queden indexades a main sense considerar fusionades les PR funcionals ni aprovar noves classificacions fiscals.

- [DEC-UC069-CONFIRM-2026-10-16-01](DEC-UC069-CONFIRM-2026-10-16-01.md): **ACORDADA.** La confirmació de dades fiscals pot coincidir amb la comanda si és visible, editable, expressa, autoritzada i immutable. L'obligació universal de pantalla diferenciada anterior queda **SUPERADA PARCIALMENT**, no els guards ni el consentiment. #944 i el client V2 #1064 són DRAFT; cap activació.
- [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](DEC-UC087-DADES-FACTURACIO-2026-10-16.md): **ACORDADA PARCIALMENT.** País fiscal Espanya per defecte, modificable, separat del tipus documental. Nucli pur #1063 i guards/mapper SIF central #1146 **integrats a main** (merge `f6bb6fc926494f4ce4bb77bff9c37a749f186116`); #942 **SUPERADA PER #1063 + #1146 / TANCADA SENSE MERGE**, #945 continua propietària dels confirmadors WEB/PAY. #928 PDF i #880 rectificatives, pendents de promoció. **PENDENT VALIDACIÓ FISCAL**: IDOtro OFF, tipus 07, NIF censal, criteri CP no-ES i multireceptor; proves completes/entorn ajornades, cap activació.
- [DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01](DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md): **ACORDADA FUNCIONALMENT / PENDENT VALIDACIÓ FISCAL.** Una operació pot tenir 1 CHARGE real i N factures legítimes, amb assignacions exactes. #962 és guard fail-closed a main; #856 segueix DRAFT sense productor de consentiment per inscripció ni executor N F1/1 CHARGE.
- [DEC-UC088-DESCOMPTE-AMICS-APARCAT-2026-10-16-02](DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md): **PAUSA ACORDADA** de la variant d'amics; cap eliminació d'històrics ni generalització a altres productes.
- [DEC-UC098-LLIBRES-CIRCUIT-HISTORIC-2026-10-16-01](DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md): **FET CONFIRMAT.** Llibres de societat diferent i venda cessada; preservar factura i documentació històrica, nova venda mixta fora de l'abast operatiu actual.

**Estat separat:** DOCUMENTAT a main; implementació de cada circuit segons PR; tests d'entorn, AEAT, Redsys, SMTP, MySQL i fiscalitat internacional NO acreditats aquí. No s'ha activat cap gate, fet cap DDL ni autoritzat cap desplegament per aquesta conciliació.

## 2026-10-16 · Denegació USOC: oferta ordinària o Alumne PrisMa

[DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01](DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01.md): regla del llegat ratificada per Meriem, import net íntegre a càrrec de l’alumne i cap import USOC. Oferta congelada/denegació reclassificada/notificació/accés incorporats al codi de #1004 (integració autoritzada, no activada); guard de cobrament AP pendent al front #996. DDL només preparat, proves d’entorn ajornades; cap activació.

## 2026-10-17 · PROP-UC106-IDENTITAT-2026-10-17-01 · Vinculació explícita matrícula–Moodle

**ESTAT HISTÒRIC: PROPOSADA / SUPERADA PER DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.** L'exigència nova de verificació manual per matrícula no va estar aprovada i no es manté. La responsable ha ratificat l'algoritme original: Moodle autenticat → username → `inscripcions.USUARI`, automàtic, sense cap alta o verificació per Secretaria. El criteri pendent de validació de l'antiga proposta ha quedat descartat; aquesta entrada s'arxiva com a procedència i no com a gate operatiu.

**Contracte de dades comprovat en codi:** el writer WEB deriva `inscripcions.USUARI` dels dígits del document, en lloc de l'ID estable Moodle. `USUARI` i `$USER->username` **no acrediten** una relació universal. La representació textual del `USUARI` emmagatzemat només pot verificar instantànies; no autoritza automàticament cap nou compte. [Dossier UC-106/17](../../documentacio/04-casos-us/UC-106/17-contracte-vinculacio-moodle-web-2026-10-17.md).

**Implementació tècnica selectiva ja a main, condicionada a verificació:** [#1048](https://github.com/orgmeriemprismacat-del/verifactu/pull/1048), merge `1d8538ad50af6da47e3db4f64a36acf041528d50`: lectura de vinculació individual `VERIFIED` entre matrícula/IDPAG original i tupla `MOODLE_ORIGIN + MOODLE_USER_ID`, prova/actor/instantànies i revocació. Sense taula o vinculació revisada es denega l'autoservei; Secretaria conserva la via autenticada. És codi, **no prova d'identitat real, alta de dades, desplegament, ni aprovació tàcita del procediment d'identitat**.

**Per acordar abans del GO:** persones facultades per verificar/revocar, evidència admesa, custòdia i auditoria de reassignacions, grants de WEB i caducitat/revocació de bearer de 30 min. Cap backfill automàtic de documents. DDL NO EXECUTAT. Revisions finals MySQL/Moodle/sessions/TPV/SIF/E2E ajornades.

---


## 2026-10-16 · UC-107: recuperació de confirmació V2 per portal o secretaria (ACORDADA)

[DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md): la responsable aprova explícitament que l'alumne obtingui un **nou enllaç de confirmació V2 des del seu portal autenticat o sol·licitant-lo a secretaria**. No és un nou pagament: es reutilitza l'ID de matrícula original fins i tot si està pagada; no es crea IDPAG, matrícula, factura o SMTP. Portal: sessió Moodle i USUARI exacte. Secretaria: sessió, rol, comprovació d'identitat, CSRF i auditoria prèvia (hash de token, no bearer). **IMPLEMENTAT A `main` per PR #1034** (merge `fe615c8e48d8fb01352ee9b7fc538d5fca6fec58`), **NO ACTIU**; el broker HMAC WEB, els canals, la correspondència real d'identitat i la taula additiva requereixen revisió i configuració autoritzades; la clau mestra V2 roman exclusivament a WEB. V1 continua rebutjada. [Dossier del circuit i proves ajornades](../../documentacio/04-casos-us/UC-107/16-recuperacio-confirmacio-portal-secretaria-2026-10-16.md). **SUPERADA PARCIALMENT PER la DEC-03** la frase antiga «estratègia de recuperació per decidir», sense superar els gates operatius de DEC-02 ni els 17 tests finals.


## 2026-10-16 · DEC-UC020-FALLBACK-2026-10-16-01 · Prioritat Alumne PrisMa després de denegació

**ACORDADA expressament per la responsable**: «si no té descompte que ha volgut es mira si té descompte d'alumne i se li aplica automàticament». Quan es denega definitivament el descompte sol·licitat, consultar elegibilitat Alumne PrisMa; si és elegible, aplicar l'oferta AP; només si tampoc ho és, tarifa ordinària. No acumular descomptes incompatibles.

**Excepcions:** verificació tècnica fallida o no disponible, estat documental pendent i conflicte de dades no equivalen a denegació; fallar tancat. Reconfirmar la tarifa resultant i el tipus abans de reservar IDPAG o escriure l'alta quan canvien. No modificar factures emeses ni saltar la validació SIF.

**Estat de lliurament:** documentat i implementació WEB **PARCIAL EN BRANCA** per Carnet Jove i avantatge de jornada; la resta de variants i la denegació documental P05 depenen d'UC-019/UC-116 i altres fronts. Tests específics versionats, proves natives/MySQL/E2E pendents. **Cap merge, activació ni desplegament** implícits.

**Traçabilitat:** [dossier UC-020](../../documentacio/04-casos-us/UC-020/2026-10-16-regla-fallback-ap.md), `web/ajax/calcularPreu.php`, `web/inc/CourseRegistrationPriceGuard.php`, `web/js1619773569/mostrarInscripcions.min.js`, `web/tests/uc020_ap_fallback_policy_test.php` i `web/tests/uc020_ap_fallback_wiring_test.cjs`. Les descripcions que prescrivien passar directament a preu ordinari queden **SUPERADES PER DEC-UC020-FALLBACK-2026-10-16-01** en aquest punt concret.


### Estat efectiu després de la fusió #1013 (16/10/2026)

**SUPERADA PER aquesta actualització** la indicació històrica «PARCIAL EN BRANCA» per al recorregut específic UC-020a. La implementació WEB **JA ESTÀ INTEGRADA A `main`**, per autorització expressa de la responsable, mitjançant [#1013](https://github.com/orgmeriemprismacat-del/verifactu/pull/1013), merge commit `b3673d625adf2ded061e26f5eda278ae0b26a674`. Inclou fallback CJ→Alumne PrisMa→ordinària en denegació definitiva; error SOAP no és denegació; reconfirmació de tipus/import, POST CJ obligatori amb pricing OFF i validació estricta del tipus declarat; compatibilitat `mysqli_stmt->num_rows` al preview/AP/jornada. Es preserven el registre de decisions UC107 actualitzat per #1028 i el JS de main per a UC107/117.

**Estats separats:** DECISIÓ ACORDADA; DOCUMENTAT i IMPLEMENTAT **EN MAIN**; PROVAT **PARCIALMENT EN CLI / ESTÀTICA**; VERIFICAT EN ENTORN **NO**; DESPLEGAT **NO**. Reexecutats sense serveis externs: PHP 8.4.24 `31/31` preview, `48/48` parser del POST, `7/7` lints; JS wiring `38/38` i `20/20`, sintaxi JS PASS; manifest WEB/PAY `9/9` rutes runtime (comprovació estàtica, sense paquet físic). GitHub Actions no acredita execució de suite ni CI verd. La validació física SOAP/MySQL/HTTP/SMTP, concurrència UC107, Redsys/PAY/SIF i E2E resta expressament pendent. Proves detallades a [l'evidència postmerge](../../documentacio/05-proves-i-evidencies/UC-020a/2026-10-16-postmerge-1013.md).

**Límits NO-GO d'entorn:** `doc` continua al GET del preview, pendent d'enduriment de privadesa; la branca legacy amb pricing general OFF no revalida igualment totes les altres tarifes (p. ex. TIPUS=0) i segueix en l'àmbit UC-014/preus WEB. La UC-020a no habilita P05 documental, promocions 020c/d ni cap via fiscal retirada. No s'ha aplicat DDL, migració, SMTP real, flag ni desplegament.

## 2026-10-16 · UC-107: confirmació privada i seguretat V2 (pendent validació operativa)

[DEC-UC107-CONFIRMATION-V2-2026-10-16-02](DEC-UC107-CONFIRMATION-V2-2026-10-16-02.md): token AES-256-GCM autenticat amb scope COURSE/TALLER, rebut únic i retorn WEB→PAY per fragment privat; lectors CURS/TALLER V2 amb mysqli/bind ID correctes. **IMPLEMENTACIÓ INTEGRADA A `main`:** #1008 merge `1253b53091fbee6b62f107f80cffe83199d0d39b`, #1011 merge `d86dbe48e24dc3156296b071f99cc0354ad4f418` i #1024 merge `d457be972dbef5c3a3f210e652a7c494d8e2f3ca` (journal UC106 preflight, STARTED PACK/GRUP atòmic, esquema WEB verificat). **PENDENT VALIDACIÓ OPERATIVA** d'enllaços V1 antics: IV CBC no autenticat, no crear fallback sense comprovació de titularitat. [Dossiers 14](../../documentacio/04-casos-us/UC-107/14-comprovant-v2-confirmacio-segura-2026-10-16.md) i [15](../../documentacio/04-casos-us/UC-107/15-preflight-journal-i-batch-atomic-2026-10-16.md). Codi integrat no equival a DDL, flags, hosting, desplegament ni proves d'entorn; 17 proves finals ajornades.


## 2026-10-16 · Recuperació UC-112 amb nou intent bancàriament verificat


**ESTAT D'IMPLEMENTACIÓ ACTUALITZAT · 17/10/2026 (SUPERADA PER PR #1077):** la [PR #1077](https://github.com/orgmeriemprismacat-del/verifactu/pull/1077) s'ha **FUSIONAT** com a `main@66495067d3dc8b65868de3b5e1a017ceb46eca06`. Codi UC-112 implementat en els serveis de GRUP, PACK, creador genèric, retirada bancàriament verificada i les dependències PAY/SIF (manifest 908 SIF/124 WEB/653 runtime); preserva la decisió «Nou intent verificat» sense ampliar-la. Queden expressament **NO EXECUTADES** les proves d'entorn, MySQL de dues sessions, Redsys/banc real, cobrament/AEAT, paquet físic i desplegament; la migració continua preparada però no aplicada. GitHub Actions és avariat i no és criteri de validació. **SUPERADA PER aquest registre** només l'afirmació històrica «implementació en branca» de l'apartat següent, no les decisions bancàries ni els pendents de prova. [Dossier d'implementació main UC-112/42](../../documentacio/04-casos-us/UC-112/42-integracio-codi-main-2026-10-17.md).


[DEC-UC112-RENEWAL-2026-10-16-01](DEC-UC112-RENEWAL-2026-10-16-01.md): Meriem selecciona «Nou intent verificat»: reemissió només després de comprovació bancària expressa d'absència de cobrament. Retirada auditada de l'ordre caducada, preservant snapshot i matrícula; la nova ordre passa pel checkout habitual. Executor privat CURS/USOC sense factura i extensió GRUP/PACK amb saldo fiscal bloquejat i factures/cobraments previs preservats (#1001, connexions #852/#856), amb evidència de tancament bancari definitiu; cap renovació per simple silenci del callback. Implementació en branca, migració preparada/no aplicada i proves d'entorn diferides. [Recorregut inicial](../../documentacio/04-casos-us/UC-112/23-estat-i-renovacio-verificada-2026-10-16.md) · [extensió GRUP/PACK](../../documentacio/04-casos-us/UC-112/24-recuperacio-grup-pack-2026-10-16.md).

## 2026-10-16 · Preu de conveni USOC a descomptes

[DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01](DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01.md): aprovada per Meriem la incorporació del preu contractual final a descomptes, separat de l’afiliació ordinària; repartiment de 10 € alumne i resta USOC, amb descompte real respecte de preu. Es conserva el circuit existent d’acreditació d’afiliació. Writer WEB i còpia immutable d’imports implementats en branca; cap tarifa real, DDL, merge o desplegament executat. [Implementació i proves](../../documentacio/04-casos-us/UC-019/2026-10-16-tarifa-conveni-descomptes.md).

## 2026-10-16 · Consolidació de decisions UC-019 i lector CURS

[DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01](DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01.md): descompte comercial real als cursos finançats USOC, diferent de l'aportació d'entitat; afiliació ordinària i finançament separat. Regla comercial acordada; tractament fiscal pendent de validació; cap preu de conveni inventat.

[DEC-LECTOR-CURS-OWNER-2026-10-16-01](DEC-LECTOR-CURS-OWNER-2026-10-16-01.md): #938 és l'única propietària de la reconciliació de LegacyCourseSnapshotRepository (IDPAG únic, exclusió TALLER, DecimalAmount, lectures USOC); #933 conserva WEB. Les descripcions «només en branca» dels documents són fotografies prèvies; consultar l'estat de [#938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938) i l'[evidència d'integració coordinada](../../documentacio/04-casos-us/UC-019/2026-10-16-integracio-coordinada-938.md). Integració de codi no equival a migració, validació fiscal, entorn ni desplegament.

## 2026-10-16 · DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01 · Criteri de matrícula duplicada ja vigent al llegat

**Estat: ACORDADA / RATIFICADA**, per confirmació expressa de la responsable el 16/10/2026 d'una **regla funcional preexistent**, no una proposta nova. **Predicat:** mateixa fila acadèmica en `inscripcions` per `DNI + CURS + ANY + MES` amb `INSC CURS IN ('0','1')` implica DUPLICAT i bloqueig d'una segona alta. No depèn que s'hagi pagat. Una altra edició/document o una fila fora d'aquests dos estats no activa aquesta consulta, sense dispensar altres controls acadèmics. No utilitzar correu, IDPAG o DS_ORDER com a clau funcional de duplicat; PACK/GRUP poden compartir IDPAG legítimament. Una detecció acadèmica no muta cobraments ni factures.

**Fonts i precisió:** [contracte i evidència original](DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md), `original/web/ajax/inscripcioDuplicada.php` blob `1fc459fbbf84cafddfe81165a1bd26c3f5256dc2`, `main` i `codi-drive` blob `b023109f45ee7306273371e72f4312716e768fbd`. La consulta compara un DNI registrat; **no verifica per si sola la titularitat**, control de privacitat separat.

**SUPERADA PER aquesta ratificació:** la indicació de «criteri exacte pendent de decisió» que constava a l'auditoria preliminar UC-107 i a la fitxa/UML històrics. Aquests documents es preserven i la vista canònica és el dossier actualitzat a [UC-107](../../documentacio/04-casos-us/UC-107/README.md). **No supera** DEC-IDPAG ni DEC-UC106, i no autoritza tornar a fer altes davant pagaments pendents.

**Estat independent revalidat després de la fusió:** regla funcional ACORDADA; document, precheck corregit, classificador i mutex **JA INTEGRATS A `main` per la [PR #937](https://github.com/orgmeriemprismacat-del/verifactu/pull/937)** (merge `3f0a7c7daca4612bd8aa94e808e7a4540bd28287`); **encara NO connectats** els guards als escriptors d'alta, tot i que els canvis WEB de la PR #900 també s'han fusionat. **NO E2E / NO desplegat.** Proves de concurrència, entorn, correus, TPV/SIF i privacitat **ajornades expressament fins al final de tot el desenvolupament**, enumerades a [proves diferides UC-107](../../documentacio/05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md). La fusió no autoritza activar ni desplegar.


## 2026-10-16 · DEC-UC106-2026-10-16-01 · Inscripció persistent abans de pagar

**Estat: ACORDADA**, expressament per la responsable (16/10/2026): «la UC-106 manté la inscripció sense pagament i sense caducitat automàtica. UC-115 queda pausada».

**Regla vigent:** una alta vàlida crea i conserva una inscripció amb ID i IDPAG encara que el pagament estigui pendent, s'abandoni o caduqui una intenció del TPV. El pagament posterior es vincula a la inscripció original, sense una segona alta ni dobles càrrecs/factures. La matrícula no implica pagament, emissió fiscal ni plaça bloquejada. Les baixes acadèmiques manuals o justificades són processos independents; no es defineix expiració automàtica pel sol impagament en UC-106.

**Motiu i alternatives:** preservar la continuïtat acadèmica i permetre pagar després; descartades per aquesta UC les caducitats automàtiques de matrícula, la baixa per abandó de checkout i la necessitat d'implementar primer la UC-115. **UC-115 queda PAUSADA**, sense executor de reserva d'aforament en aquesta implementació. No modifica el TTL tècnic de Redsys (UC-112), ni el circuit separat de factura emesa abans del cobrament (UC-004).

**Traçabilitat:** [dossier UC-106](../../documentacio/04-casos-us/UC-106/00-auditoria-i-consolidacio-2026-10-15.md), [PR #933](https://github.com/orgmeriemprismacat-del/verifactu/pull/933), `web/ajax/enviarInscripcio.php`, `web/ajax/inscripcioDuplicada.php`, `sif/src/Service/RedsysCoursePaymentIntentService.php`. Estat diferenciat: DOCUMENTAT EN BRANCA; codi de persistència preexistent a main, recuperació de reintents i comprovació transversal encara no acreditades; PROVES específiques i DEV/PRE NO EXECUTADES. Cap desplegament autoritzat.

## 2026-10-15 · DEC-USOC-JASOM-SALDOS-2026-10-15-01 · USOC diferenciat, saldo JASOM i saldo de baixes

**ACORDADA per Meriem.** L'alta USOC ordinària és `AFFILIATE_DISCOUNT`; la ruta diferenciada `enviarInscripcioAfiliat.php` és `ENTITY_FINANCING`, amb aportació de l'alumne (10 € en el cas actual) i la resta assumida per USOC, sense convertir la part d'USOC en descompte fictici. El contracte funcional és factura de la part de l'alumne i factura de la part d'USOC, vinculades al mateix cas; la forma fiscal/documental queda subjecta a validació externa si el conveni ho exigeix.

Docent novell JASOM: secretaria aprova/denega però el saldo promocional nominatiu es concedeix només després del cobrament íntegre i conciliat; és parcialment consumible, manté caducitat i no necessita codi obligatori. Baixes: els diners reals alliberats poden convertir-se en `credit_balance`; una devolució posterior consumeix aquest saldo i no duplica rectificatives. Saldos monetaris i promocionals es mostren sumats a nivell UX però es conserven separats al ledger.

**Traça:** [decisió completa](DEC-USOC-JASOM-SALDOS-2026-10-15-01.md). Implementació parcial en branca; E2E/hosting/PROD pendents.

## 2026-10-15 · DEC-BD-CREDENCIALS-2026-10-15-01 · Credencials diferents per cada base de dades i entorn

**Confirmació expressa de la responsable:** cadascuna de les bases de dades té una contrasenya diferent; la configuració mai no ha de presumir que DEV, PRE i PROD comparteixen contrasenya, ni que WEB, SIF i intranet comparteixen usuari/contrasenya. La reutilització del marcador genèric `<secret>` de les plantilles era ambigua i queda **SUPERADA PER** aquesta separació explícita.

**Vigent:** a cada host i entorn es configura un fitxer privat amb claus pròpies de MySQL. PAY/SIF distingeix `SIF_DB_USER/PASSWORD` (BD fiscal), `SIF_LEGACY_DB_USER/PASSWORD` (lector WEB) i `SIF_LEGACY_INTRANET_DB_USER/PASSWORD` (lector INTRA). WEB principal manté `WEB_DB_USER/PASSWORD` a part. Les credencials del lector PAY de `web_dev` poden ser d'un usuari diferent de l'aplicació WEB encara que accedeixin a la mateixa BD. Els mateixos noms de variables a quatre entorns signifiquen **quatre configuracions privades independents**, no contrasenyes comunes.

**Correcció integrada en branca:** plantilles DEV/TEST/PRE/PROD i WEB amb placeholders per base de dades diferenciats; diagnòstic PAY carregant `config/sif.php` (i el seu `runtime-secrets.ini` privat) **abans** de comprovar les variables; checks de presència i separació de credencials que exposen exclusivament booleans. El gate de proves CURS necessita les credencials SIF i WEB correctament diferenciades i connexions verificades; intranet és check informatiu per al test de CURS i es valida quan s'operin les seves UC.

**Seguretat / estat:** mai pujar claus reals a GitHub, ni enganxar-les al xat, ni publicar `runtime-secrets.ini` a `public/`. Tests estàtics sense secrets i proves reals al hosting encara pendents; la correcció no canvia una contrasenya existent al servidor ni connecta automàticament per FTP. Veure `sif/config/ENVIRONMENTS.md` i [runbook WEB/PAY DEV](../../documentacio/05-proves-i-evidencies/UC-014/RUNBOOK-GO-PUJADA-DEV-2026-10-14.md).


**Enduriment posterior (15/10/2026, mateixa decisió):** `sif/config/SifDatabaseCredentialBoundary.php` valida el nom físic de la BD corresponent a DEV/PRE/PROD i prohibeix reutilitzar una mateixa contrasenya entre les connexions SIF/WEB/INTRA configurades; `config/sif.php` deixa de reutilitzar `sif_test` per omissió fora de `local`/`test`. TEST no pot apuntar a bases físiques dels altres entorns. El diagnòstic temporal PAY-DEV mostra només codis d'error segurs i prova opcionalment `intra_dev` amb un `SELECT DATABASE()`. S'ha ampliat el manifest de PAY i els tests estàtics/natius; l'activació dels canvis al hosting continua condicionada al FTP. **No cal enviar ni publicar contrasenyes**.

## 2026-10-15 · DEC-UC014-ACTIVACIO-DEV-2026-10-15-01 · Proves actives per defecte a WEB-DEV

**Aprovació de la responsable:** «activa'l» després de confirmar que les PR de WEB/PAY/SIF estan integrades i disponibles per proves. La decisió es concreta en activar **el nou validador de preu de CURS i la simulació visible de saldo a WEB-DEV**, no en habilitar saldo real, Redsys de producció ni factures reals.

**Regla implementada:** `CourseRegistrationDevActivation` habilita per defecte el preu autoritatiu quan `SIF_ENV=development` i `WEB_DB_NAME=web_dev`; flag `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0` revoca el nou circuit immediatament. Fora de DEV es manté el requeriment preexistent de `=1` explícit. La **simulació fictícia de saldo** és visible per defecte només a DEV i es pot ocultar amb `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=0`. La selecció de saldo fictici impedeix completar l'alta; el servidor rebutja el saldo econòmic real.

**No activat:** confirmació fiscal de promocions `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED`, lectura de snapshots promocionals SIF `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED`, tall Redsys SIF, transport AEAT real, consum de `credit_balance` i desplegament físic FTP. Les promocions no autoritzades fiscalment fallen tancades.

**Evidència i condicions:** comprovacions estructurals JS/V8 i tests PHP versionats a la branca; no hi ha prova de pagament, SMTP o MySQL al hosting. Abans d'intents d'alta amb efectes, el diagnòstic WEB tokenitzat ha d'indicar `GO_NORMAL_ENROLLMENT_SMOKE_DEV=true`, i han d'estar correctes `IDPAG`, SMTP redirigit i entorns. La nova política entra en vigor realment **després de publicar el main a WEB-DEV**; no es pot modificar la configuració privada del hosting mitjançant GitHub. Referència: [runbook UC-014 DEV](../../documentacio/05-proves-i-evidencies/UC-014/RUNBOOK-GO-PUJADA-DEV-2026-10-14.md).

## 2026-10-14 · DEC-UC014-PAY-PHPMAILER-2026-10-14-04 · PHPMailer propi de PAY/SIF

**ACORDADA explícitament per la responsable**: duplicar PHPMailer al projecte PAY en lloc de mantenir una dependència d'execució amb la còpia WEB o amb el paquet privat `checkout-release`. PAY/SIF incorpora ara una còpia completa i idèntica (`LICENSE` i quatre fonts PHP) a `sif/vendor/phpmailer/`; el desplegament PAY-DEV la col·loca a `htdocs/vendor/phpmailer/`, sempre **fora de `htdocs/public/`**. WEB conserva `web/vendor/phpmailer/` sense canvis. Els futurs canvis de versió es coordinaran perquè les còpies no divergeixin.

**Motiu i alternatives:** s'evita que `sif/scripts/process-course-notification-outbox.php` falli perquè l'arrel plana del hosting PAY no disposa de `../web/vendor/` o d'un `private/checkout-release` específic. Queden **SUPERADES PER aquesta decisió** les rutes de càrrega del worker cap al vendor WEB i cap al private checkout de PAY, però no s'elimina el private checkout de cap altre circuit. El `sif/scripts/preflight-uc014-dev.php` comprova el vendor propi i el manifest FTP inclou els cinc fitxers.

**Traçabilitat:** test d'igualtat exacta de les còpies i inventari `sif/tests/ftp-uc014-release-manifest.test.cjs`; test PHP de càrrega sense xarxa `sif/tests/pay-phpmailer-runtime.test.php`. **Implementat en branca** fins a la fusió. Les proves SMTP del servidor, MySQL i E2E segueixen pendents. Cap modificació de pagaments o de dades fiscals ni activació de producció.

## 2026-10-14 · DEC-UC014-REDSYS-EMAIL-WEB-2026-10-14-03 · Passarel·la per entorn i correus de prova reals sense Bash

**ACORDADA funcionalment per la responsable** (14/10/2026): eliminar la divergència d'URL Redsys als circuits actius, conservar documentada la URL real, utilitzar la de proves a DEV; preferir correus SMTP realment entregats a adreces pròpies de prova i fer les verificacions sense Bash.

**Regla implementada:** a WEB/PAY el selector de redirecció és `CourseRedsysGatewayGuard::fromEnvironment()`: només `sis-t.redsys.es:25443` en DEV/TEST/PRE, i `sis.redsys.es` en PROD. Les variables de configuració anteriors han de ser coherents amb l'entorn o el checkout falla tancat; s'elimina el fallback de PACK/GRUP cap a la URL real. El SIF conserva autoritat econòmica/fiscal dels circuits que tenen un cutover verificat; la política de **redirecció externa** compartida no implica que totes les rutes legacy ja siguin canals SIF executables.

**SMTP DEV:** `WEB_DEV_SMTP_MODE=redirect` fa entregues reals només a `WEB_DEV_SMTP_TEST_RECIPIENT`, amb plantilla íntegra, assumpte DEV i referència al destinatari original; mai s'adreça al correu de l'alumne ni s'hi deixa el Reply-To. `mock` i `sink` continuen disponibles. El worker de notificació de CURS del SIF exigeix `SIF_DEV_SMTP_TEST_RECIPIENT` **abans de reclamar** un enviament i només l'entrega al destinatari de proves. Altres plantilles/workers no s'han declarat coberts. No tocar credencials privades al repositori.

**Sense terminal:** endpoints temporals i autenticats amb token privat per POST a `web-dev.prisma.cat/ajax/dev-course-preflight.php` i `pay-dev.prisma.cat/api/dev-course-preflight.php`, amb comprovacions únicament de lectura i restricció a `SIF_ENV=development` / host exacte. S'han de retirar en acabar.

**SUPERADA PARCIALMENT:** l'opció exclusivament `mock`/`sink` del desplegament DEV documentada a DEC-UC014-GO-CODI-DEV-2026-10-14-02, **no** la separació entre GO de pujada DEV i NO-GO de diners reals, que continua intacta.

**Estat:** DOCUMENTAT i IMPLEMENTAT en branca de consolidació; proves estructurals sense PHP/MySQL real, hosting i Redsys sandbox encara pendents. **No és** un GO de cobrament real, ni de saldo econòmic, ni de producció. Runbook: [GO DEV sense Bash](../../documentacio/05-proves-i-evidencies/UC-014/RUNBOOK-GO-PUJADA-DEV-2026-10-14.md).

## 2026-10-14 · DEC-UC014-GO-CODI-DEV-2026-10-14-02 · Publicació de codi a DEV per a proves controlades

**Acceptada la necessitat funcional de l'equip:** disposar d'un GO de **pujada de codi a WEB-DEV/PAY-DEV** per poder executar proves sobre el hosting; NO és un GO de producció ni de pagament real. **Regla:** la publicació de codi és admissible amb entorns correctes, còpies de seguretat i flags econòmics sense activar, confirmats pels preflights CLI de lectura només. Les proves de dada/IDPAG, promocions i sandbox tenen gates separats que s'han de superar en el servidor. Un resultat de GitHub Actions sense passos executats no és una prova funcional.

**Proteccions implementades en la PR de qualificació DEV:** només URLs oficials Redsys de sandbox `https://sis-t.redsys.es:25443/sis/realizarPago` en development/test/preproduction i URL live només en production. DEV SMTP exigeix `WEB_DEV_SMTP_MODE=mock` (cap correu enviat) o `sink` (captura a `127.0.0.1:1025`), bloquejant l'alta abans d'IDPAG si manca configuració. Els correus de recuperació intern continuen invocats abans de l'`INSERT`. S'afegeixen preflights WEB/SIF i runbook.

**Evidències i estat:** prova nativa local PHP 8.4 del validador Redsys (7 casos, aïllats), tests estructurals JS en V8; preflights reals sobre Comvive, MySQL WEB/SIF, SMTP sink, Redsys i E2E **pendents**. DOCUMENTAT i IMPLEMENTAT en branca de qualificació, no desplegat. Els gates `GO_REAL_CREDIT_SPENDING` i `GO_PRODUCTION` retornen sempre `false`. **No supera** les decisions de fiscalitat, fraccionament ni saldo de les UC originals.

**Pla:** [Runbook de pujada DEV UC-014](../../documentacio/05-proves-i-evidencies/UC-014/RUNBOOK-GO-PUJADA-DEV-2026-10-14.md).

## 2026-10-14 · DEC-UC014-PREU-WEB-SALDO-2026-10-14-01 · Preu autoritatiu a l'alta i saldo separat

**ACORDADA funcionalment per la responsable** («ok fem», després d'especificar recalcular preu i opcions de descompte/saldo a la inscripció). La WEB recalcula la tarifa al servidor per curs, edició, opció de descompte i elegibilitat; els imports del POST són únicament valors a contrastar. Les opcions de saldo s'envien com a voluntat de l'alumne però **no** són una reducció del preu contractual i no autoritzen consum fiscal/econòmic del crèdit sense procés SIF atòmic.

**Estat de lliurament verificat el 14/10/2026:** implementació *parcial integrada a `main`* per la [PR #888](https://github.com/orgmeriemprismacat-del/verifactu/pull/888), merge SHA `2b1c8efc726f9d67ffa4dad222bb6dcef2ec238d`; **no desplegada ni habilitada**, sense proves natives PHP/MySQL/HTTP/Redsys. La UI aprovada de selecció total/parcial és interactiva **només en simulació DEV, amb 35 € ficticis expressament indicats**; la confirmació real queda bloquejada en frontend i el POST amb saldo sol·licitat retorna 409 en servidor. Els codis promocionals s'han implementat en branca amb preu fiscal congelat, però requereixen migració InnoDB i proves; les acumulacions no validades continuen rebutjades. **PENDENT DECISIÓ / VALIDACIÓ FISCAL:** titular, elegibilitat, combinacions promocionals, reserva i compensació de crèdit a factura, tractament JASOM i operació atòmica de cobrament.

**Alternatives descartades:** preu del navegador com a autoritat, restar crèdit de `A_PAGAR` com si fos un descompte, fer servir `/api/credits/apply.php` des del frontend, o prometre GO a partir de tests offline. **No supera:** DEC-FRAC-2026-10-11-01/03 i DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01, que continuen vigents. Dossier i pendents: [UC-014 — preu i saldo](../../documentacio/04-casos-us/UC-014/2026-10-14-preu-autoritatiu-saldo-web.md).

## 2026-10-14 · DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01 · IDPAG compartit WEB/INTRANET

**ACORDADA per la responsable** en la revisió d'inscripció del 14/10/2026 («fem-ho», després de validar la reserva persistent). **Abast:** assignació de nou IDPAG de NORMAL, PACK, GRUP, AFILIAT, TALLER, BES CANVIA i canvis de curs des d'INTRANET, quan realment creen un nou identificador.

**Regla:** el valor numèric IDPAG s'obté exclusivament d'un comptador persistent `idpag_sequence` de la **BD WEB** compartida; el bloqueig MySQL només protegeix l'increment i s'allibera abans del primer SMTP intern de recuperació de dades, que necessita IDPAG i continua precedint els INSERT de la inscripció. Números reservats es consideren consumits fins i tot amb error d'SMTP/INSERT; PACK i GRUP continuen compartint un únic IDPAG entre les inscripcions de **la mateixa compra**, sense `UNIQUE(IDPAG)` en `inscripcions`. Si el procés ja té un IDPAG preexistent per una operació autoritzada de reutilització, no se'n genera un altre.

**SUPERADA PER aquesta decisió:** la regla tècnica antiga de mantenir `GET_LOCK` fins després dels INSERT i fer `MAX(IDPAG)+1` sobre `inscripcions` com a generador d'un IDPAG nou. Les còpies històriques es preserven sense reescriptura.

**Alternatives descartades:** imposar `UNIQUE(IDPAG)` a `inscripcions`, mantenir el lock durant SMTP/inscripcions, i duplicar el comptador dins `intra_dev`. **Limitacions:** migració de comptador i cutover coordinat per a tots els escriptors històrics; no desplegar fins haver comprovat màxims d'`inscripcions` i `respGrups`, concurrència i recuperació. Regal comprat (`regal.CODI`) és un identificador diferent del registre de bescanvi (`inscripcions.IDPAG`).

**Traça:** [PR #886](https://github.com/orgmeriemprismacat-del/verifactu/pull/886), `web/database/migrations/2026_10_14_idpag_sequence.sql`, `web/ConnexioBBDD_PreparedStatment.php`, `intranet/legacy-idpag/`. Estat: DOCUMENTAT I IMPLEMENTAT A `main` per fusió autoritzada de la PR #886 (merge `f6f33d3cb3c669fe910001053a8cba4ee7b20e8e`, 14/10/2026). PROVES ESTRUCTURALS: 176 assercions PASS sobre blobs GitHub amb entorn JS emulat, no proves PHP/MySQL/SMTP. PROVES D'ENTORN I MIGRACIONS: PENDENTS ([issue #887](https://github.com/orgmeriemprismacat-del/verifactu/issues/887)); DESPLEGAT: NO. Fusió no autoritza el cutover ni desactiva els gates d'entorn.


> **IMPLEMENTACIÓ TÈCNICA P1 14/10/2026 — NO ÉS UNA DECISIÓ NOVA:** [traça de PACK/GRUP, pagador independent, fraccions i preflight WEB–PAY–SIF](../../documentacio/04-casos-us/UC-015/11-web-pay-sif-pack-grup-fraccions-2026-10-14.md). Es basa en DEC-FRAC i DEC-INT-PACK-GRUP ja vigents; no aprova exclusió comercial, emissor multi-receptor, activació de flags o GO fiscal. Les entrades històriques queden íntegres.

> **ÍNDEX DE VIGÈNCIA TÈCNICA P1 (14/10/2026):** [Matriu canònica WEB–PAY–SIF](../05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). Revalida main, estats PR, fitxes PACK/GRUP i migració comunicada de WEB.fact_rels. **És un inventari, no aprova cap nova exclusió comercial, decisió fiscal ni activació de flags.** Manteniu les entrades històriques següents íntegres.

## 2026-10-13 · DEC-UC001-INTEGRACIO-PR809-2026-10-13-01 · Integració autoritzada de la #809

**ACORDADA per Meriem**, instrucció explícita «uneixem la 809 amb main». Autoritza la reconciliació i fusió del lot publicat de la #809. **SUPERADA PER aquesta entrada:** DEC-UC001-PUBLICACIO-MANUAL-2026-10-12-01 només per aquest lot; es preserva la traça de la preparació local anterior. No autoritza desplegament, pins, flags, importacions ni una nova interpretació fiscal.

Es preserven les operacions actuals del client intern i la precisió monetària exacta de main; s'incorporen el canal de lectura UC-001 DEV/TEST, connexions WEB/GESTIO separades i classificació d'exempció explícita. L'alternativa de substituir fitxers de main per còpies antigues queda descartada. Fiscalitat concreta, compatibilitat de tots els productors i hosting continuen pendents.

**Traça i evidències:** [reconciliació #809](../../documentacio/04-casos-us/UC-001/34-reconciliacio-pr809-main-2026-10-13.md). 43 proves unitàries i 173 comprovacions dels quatre tests de gates/context PASS en PHP 8.3.6 local; lint de 43 PHP del perímetre i dependències PASS. MySQL/HTTP/navegador/AEAT no reexecutats en aquesta reconciliació. DOCUMENTAT i CODIFICAT a la branca reconciliada; fusió comprovable a #809. DESPLEGAT: no; activació PRE/PROD NO-GO.

## 2026-10-12 · UC-001: aplicació del contracte WEB/GESTIO ja acordat

**Aplicació tècnica d'una decisió existent; no aprova activació ni una regla fiscal nova.** La [proposta de separació versionada a main816](https://github.com/orgmeriemprismacat-del/verifactu/blob/816b9dd45cbe780cd28d9aedefe47c323dac40ab/documentacio/05-bases-de-dades/PROPOSTA-SEPARACIO-WEB-GESTIO-SIF-2026-10-11.md) declara acordada la propietat: inscripcions a WEB i factures històriques a GESTIO, sense nova emissió fiscal legacy. S'adapten selectivament els cercadors/llista UC-001 amb dues connexions preparades; es reutilitza la política FULL/MINIMAL SIF per protegir DNI/CIF/noms. La infraestructura i els SQL candidats continuen NO-GO fins a qualificació; no s'importen dades reals ni s'aproven pins, desplegament o elegibilitat fiscal.

**Traça:** [dossier32](../../documentacio/04-casos-us/UC-001/32-cercadors-i-historic-separat-2026-10-12.md) i [manifest33](../../documentacio/04-casos-us/UC-001/33-manifest-cercadors-i-historic-2026-10-12.json). 128 comprovacions locals del canal, 185 assertions de quatre regressions i10 lints PASS. Commit4a828 observat durant la feina; Codex no ha fet commit/push/PR/fusió en aquesta represa, i el delta final queda local per DEC-UC001-PUBLICACIO-MANUAL. UC-001 parcial, sense desplegament; nou abast de codi bloquejat fins recuperar el context cloud actiu no llegible. PENDENT VALIDACIÓ FISCAL i ACTUAL PRODUCCIÓ.

## 2026-10-12 · UC-001: aplicació local de DEC-SIF-2026-10-12 ja versionada a main

**No és una decisió fiscal nova.** La [font de precisió monetària fiscal](https://github.com/orgmeriemprismacat-del/verifactu/blob/adeaf71e7d91850fe3ce7671333eb19ac12c6949/documentacio/06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md), integrada amb #783, declara la decisió aprovada per al validador general. S'aplica el delta selectiu `DecimalAmount::cents` sobre el lot UC-001 existent, mantenint la causa d'exempció explícita i sense substituir serveis/callers antics. Es preserva el rebuig de floats/subcèntims i formats no canònics; quantity/percentatge són camps no monetaris. Aquest increment no aprova elegibilitat, pins, totes les variants de caller ni desplegament.

**Traça/estats:** [dossier local de formulari i precisió](../../documentacio/04-casos-us/UC-001/30-continuacio-formulari-i-precisio-2026-10-12.md), base `332de31c7`, main contrastat `adeaf71e7`. DOCUMENTAT/IMPLEMENTAT/PROVAT locals; 66 unit i 60 MySQL/HTTP, set casos d'absència de writes i 63 comprovacions de canal. **PENDENT VALIDACIÓ FISCAL** dels supòsits i compatibilitat de tots els productors, navegador/hosting i ACTUAL PRODUCCIÓ. Sense commit/push en aquest increment, per DEC-UC001-PUBLICACIO-MANUAL; no activat ni desplegat.

## 2026-10-12 · DEC-UC001-PUBLICACIO-MANUAL-2026-10-12-01 · Canvis locals per pujada manual

**Estat: SUPERADA PER DEC-UC001-INTEGRACIO-PR809-2026-10-13-01 per al lot de la PR #809.** Es conserva l'aprovació històrica. Font: xat `01a12f16-ceef-7302-b851-fd62e1e4164c`, instrucció «no vull que penjis directament fitxers», després de demanar que els canvis siguin visibles per pujar-los a GitHub.

**Abast/motiu:** aquesta represa individual UC-001 prepara i verifica els canvis al repositori real, deixant-los locals, sense commit/push ni publicació remota, perquè la responsable controli la revisió i la pujada. **Alternativa descartada:** publicació directa per Codex en aquest lot. Supera l'autorització inicial d'integració automàtica només pel que fa a aquests nous canvis; no altera criteris funcionals/fiscals ni autoritza desplegament.

**Traçabilitat:** #770 es va publicar abans d'aquesta instrucció i consta fusionada a main `a6a4c9937`; no se'n desfà el contingut per inferència. La continuació és a `local/uc001-pantalla-autenticacio`, sobre `b70bad733553e75cd5426c71c8853b09d164412d`, amb [dossier i evidències locals](../../documentacio/04-casos-us/UC-001/24-canal-sessio-i-dependencies-2026-10-12.md). Cap nova decisió de pins, fiscalitat o GO operatiu.

## 2026-10-12 · DEC-REL-REPAIR-2026-10-12-01 · Reparació local de conflictes de release

**ACORDADA**, per encàrrec explícit de la responsable en aquest xat:
«arregla els fitxers doncs» i «soluciona doncs». Es retiren conflictes de merge
de PHPMailer, la seva llicència, el generador WEB/PAY i el document de release.
Es conserven les classes equivalents, una llicència íntegra i la traça de
working tree modificat del manifest. La prova de release es reconcilia amb el
gate frontend implementat actualment, conservant els casos negatius de
tampering, dependències absents i domini incorrecte. Alternativa descartada:
relaxar el preflight o copiar handlers fiscals antics per omplir la cobertura.
També es repara el tokenitzador JavaScript de l'inspector per a bundles grans
i s'exclou del manifest el bundle de descomptes USOC amb AJAX de prova absents
i sense consumidor a la release; es conserva la font. La regressió del curs
s'alinea amb el checkout canònic integrat (intenció SIF després del drenatge).
Abast: reparació tècnica local, sense nova regla fiscal, import de dades,
activació de flags ni desplegament. Traça i límits al
[document de release](../../documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md).
IMPLEMENTAT localment; resultats de proves a la comunicació de la tasca.
La cobertura WWW completa i les verificacions d'entorn continuen pendents.

## 2026-10-12 · DEC-UC005-2026-10-12-01 · Evidència per original

ACORDADA per petició explícita de la responsable: completar el mapa de fingerprints
del productor de rectificatives múltiples i provar el bloqueig de la segona original
rebutjada o alterada abans d’HTTP. La confirmació captura cada font vinculada amb
dades autoritatives dins la transacció; no reutilitza el fingerprint de la primera.
Abast tècnic UC-005/009, sense canvi de criteri fiscal. Implementació, alternativa,
dependències i evidències: [contracte UC-005](../../documentacio/04-casos-us/UC-005/16-evidencia-confirmacio-multiples-originals-2026-10-12.md).
Implementat i provat parcialment localment; MySQL i desplegament pendents.

Aquest fitxer recull decisions importants del projecte. Cada xat nou l'ha de llegir abans de proposar canvis de criteri.

## 2026-05-19 - Crear projecte pont

Decisio:
Crear un projecte pont separat del xat antic, amb documentacio, copia del registre original i fitxers de control.

Motiu:
El xat antic supera el limit de context quan Codex intenta compactar-lo. Cal conservar la informacio sense dependre d'un unic fil de conversa.

Impacte:
Els futurs xats treballaran amb fitxers compartits, no amb memoria implicita del xat antic.

## 2026-05-19 - Fer servir un xat pont abans dels xats especialitzats

Decisio:
Crear un xat pont per revisar el xat antic per blocs i completar la documentacio abans d'obrir xats especialitzats.

Motiu:
La usuaria sospita que va donar informacio important al xat antic que no esta reflectida als documents.

Impacte:
El xat pont es responsable de recuperar, classificar i documentar informacio perduda o incompleta.

## 2026-05-19 - La memoria del projecte son els fitxers

Decisio:
Els documents de `00-control/` i `documentacio/` seran la font de veritat compartida entre xats.

Motiu:
Els xats llargs poden saturar el context. Els fitxers permeten continuar amb xats nous sense perdre continuitat.

Impacte:
Cada xat ha de llegir nomes els fitxers que necessita i actualitzar els fitxers de control abans de tancar.

## 2026-05-19 - Ordre inicial de revisio del xat antic

Decisio:
El xat pont revisara el xat antic per blocs en aquest ordre:

1. Context actual de PrisMa i canals reals.
2. Fluxos de facturacio i casos especials.
3. Pagaments, Redsys, callbacks i conciliacio.
4. Base de dades, hash chain, concurrencia i idempotencia.
5. Pantalles, permisos i operacio interna.
6. Compliment AEAT i declaracio responsable.
7. Correus, plantilles, PDF/QR i notificacions.
8. Proves, produccio, auditoria documental i governanca.

Motiu:
La primera cerca tematica del xat antic mostra que aquests blocs concentren la informacio operativa i tecnica amb mes risc de quedar dispersa: canals reals, facturacio, pagaments, BD/concurrencia, pantalles, compliment, comunicacions i posada en produccio.

Impacte:
El xat pont no intentara completar tota la documentacio de cop. Cada bloc es buscara al xat antic amb termes concrets, es comparara amb els documents existents i nomes s'actualitzaran els fitxers afectats.

## 2026-05-19 - Bloc 1 revisat: context actual de PrisMa

Decisio:
Incorporar als documents de context que el sistema actual es PHP/JavaScript sense framework principal, amb MySQL i diverses bases de dades, i que abans del SIF els canals web/ecommerce, TPV virtuals i intranet podien intervenir en la generacio de factures.

Motiu:
El xat antic contenia matisos importants sobre el funcionament real: TPV virtuals per tipus de venda, vendes manuals des de la intranet, factures generades quan hi ha pagament, PDF no sempre generat al moment, receptors diversos i volum variable fins a 2000 factures/dia.

Impacte:
La documentacio de context ja explica millor per que el SIF ha de centralitzar la decisio fiscal final i per que cal separar dades de client/contacte, dades fiscals, pagament i factura.

## 2026-05-19 - Bloc 2 revisat: fluxos de facturacio i casos especials

Decisio:
Completar els fluxos amb matisos recuperats del xat antic: `IDPAG` pot tenir diversos intents Redsys, una transferencia pot pagar diverses factures, una compensacio pot ser saldo o descompte, les factures abans de cobrament son factures reals si s'emeten, i no s'han d'utilitzar proformes fiscals ambigues.

Motiu:
El xat antic contenia detalls operatius que afecten idempotencia, rectificatives, devolucions, canvis de curs, saldos i incidencies. Sense aquests matisos, el SIF podria documentar be el cas ideal pero perdre casos reals de PrisMa.

Impacte:
El document de fluxos diferencia millor factura, pagament, compensacio, devolucio, factura abans de cobrament i document no fiscal. Les incidencies finals tambe contemplen pagaments fraccionats, devolucions pendents i factures abans de cobrament impagades.

## 2026-06-01 - Bloc 3 revisat: pagaments, Redsys i conciliacio

Decisio:
Completar la documentacio de pagaments amb detalls recuperats del xat antic: `realitzaPagamentAutomatic.php` rep parametres `GET` de context, desa `Ds_Order` a `web.factures.NUM_COMANDA`, actualitza inscripcions i envia correu intern, pero el SIF ha de validar signatura Redsys, deduplicar per `DS_ORDER`, registrar moviments a `payment_transaction` i decidir `issueInvoice()` o `registerPayment()`.

Motiu:
El xat antic contenia detalls concrets del codi actual, dels canals TPV i de la pantalla `Passar pagaments` que afecten la migracio a `pay.prisma.cat` i la conciliacio segura. Sense aquests detalls, el disseny podia cobrir el callback ideal pero perdre casos reals com packs, regals, grups, USOC, transferencies, fitxer TPV, factura abans de cobrament o factures d'empresa/responsable.

Impacte:
`pay.prisma.cat` queda documentat com a punt funcional de pagament, callback, conciliacio i panell SIF. Les URLs antigues poden iniciar o redirigir el flux, pero no ser font fiscal. Les relacions BD incorporen `redsys_notifications`, `DS_ORDER`, `IDPAG`, `FACTURA_RELACIONADA`, `payment_transaction` i `payment_allocation`.

## 2026-06-01 - Bloc 4 revisat: BD, hash chain i idempotencia

Decisio:
Completar el model BD amb detalls recuperats del xat antic: hi havia una BD fiscal parcial amb `errors_verifactu`, `factura`, `factura_log`, `factura_registres`, `reg_pagament`, `session_log`, `fiscal_queue` i `fiscal_sequence`; el model final ha de consolidar-ho en `InnoDB`, UUID complet, imports `DECIMAL`, `IDEMPOTENCY_KEY`, `FISCAL_ORDER` i permisos MySQL que impedeixin updates/deletes manuals sobre factures emeses.

Motiu:
El xat antic contenia decisions tecniques concretes sobre concurrencia i integritat: la numeracio visible per serie/any no es la cadena fiscal; la hash chain ha de ser global del SIF i s'ha d'encadenar per `FISCAL_ORDER`. Tambe hi havia deutes de migracio de l'esquema inicial, especialment `MyISAM`, `UUID varchar(12)` i imports `double`.

Impacte:
La documentacio diferencia millor esquema parcial existent i disseny final. El SIF queda definit com a BD fiscal transaccional, amb `fiscal_sequence` per numeracio, `fiscal_chain_state` per hash chain global, `fiscal_queue` amb payload de reintent, claus uniques idempotents i permisos BD alineats amb la immutabilitat fiscal.

## 2026-06-01 - Bloc 5 revisat: pantalles, permisos i operacio

Decisio:
Completar la documentacio de pantalles i permisos amb detalls recuperats del xat antic: la intranet actual usa `apartats.ROLS_VISUALITZAR`, `ROLS_EDITAR`, `ROLS_ENVIAR_MSG`, `usuaris.ROLS`, `consultaRolsEdiicio`, `consultaRolsUsuari` i `tePermisEdicio`; aquests permisos visuals s'han de mantenir com a ajuda d'interficie, pero les accions fiscals critiques s'han de validar sempre al servidor/SIF.

Motiu:
El xat antic contenia matisos humans i operatius que no poden quedar diluits: Isa pot donar suport i consultar, pero no es rol fiscal ordinari; Meriem, Adam i Pablo concentren les accions fiscals diaries; la morositat i les reclamacions tenen pantalles i fases especifiques, pero no rectifiquen factures automaticament.

Impacte:
El manual intern passa de llista pendent a regles operatives base. Les pantalles queden millor delimitades: Consulta - Modifica alumne inicia accions, Passar pagaments registra o concilia pagaments, Consulta - Edita - Anula factura es transforma en accions controlades, i l'apartat `VERI*FACTU` de la intranet mostra indicador i accessos sense substituir el panell SIF.

## 2026-06-01 - Bloc 6 revisat: compliment AEAT i declaracio responsable

Decisio:
Completar la documentacio de compliment AEAT amb criteris recuperats del xat antic i contrastats amb fonts oficials AEAT/BOE: la declaracio responsable actual es `0.1-BORRADOR` i no s'ha de signar; la primera versio productiva signable prevista es `1.0.0`; el sistema es documenta com a desenvolupament intern per a us propi d'Associacio PrisMa, amb Meriem com a responsable tecnica, funcional, documental i de desenvolupament, sense convertir-la per defecte en productora externa persona fisica.

Motiu:
El xat antic contenia decisions importants que podien quedar massa implicites: no cal signar el borrador, no cal comunicar l'opcio `VERI*FACTU` via model 036 segons FAQ AEAT vigent, el certificat digital es de l'entitat, la declaracio final ha d'esperar a una versio instal·lada i verificable, i els punts fiscals interpretatius s'han de marcar com a criteris interns pendents de validacio externa si no hi ha assessor fiscal.

Impacte:
`documentacio-sif-aeat.md`, `declaracio-responsable-sif-prisma.md`, el registre de versions i la checklist de produccio deixen mes clar que cal abans de produccio: abast normatiu confirmat, terminis aplicables, certificat/apoderament, PDF/QR/XML, proves, declaracio accessible dins del SIF i registre de versio activa. El proper bloc passa a ser correus, plantilles, PDF/QR i notificacions.

## 2026-06-01 - Bloc 7 revisat: correus, plantilles, PDF/QR i notificacions

Decisio:
Documentar que els correus del sistema es divideixen en tres grups: correus amb `Template`, correus directes en PHP i correus nous/tecnics del SIF. No es migraran tots els correus antics a `Template` de cop, pero qualsevol correu reprogramat per VERI*FACTU o que contingui URL de pagament, factura, PDF/QR o incidencia fiscal ha de quedar tipificat i condicionat a l'estat real del SIF.

Motiu:
El xat antic contenia detalls dispersos que podien provocar errors si no quedaven documentats: el correu intern de `realitzaPagamentAutomatic.php` nomes es diagnosi i no prova fiscal; una factura d'empresa pendent pot tenir URL de pagament propia; una URL individual s'ha de desactivar o substituir quan hi ha factura d'empresa/responsable; el PDF antic no s'ha de regenerar des de dades vives; el PDF/QR pot anar en cua; i els avisos interns s'han de distingir d'incidencies SIF reals.

Impacte:
`08-correus-i-plantilles.md`, `11-inventari-canvis-pendents.md`, `16-estat-final-pantalles.md` i `25-panell-sif-pay-prisma.md` deixen clar quan es pot enviar un correu de factura, quan cal adjuntar PDF, quan cal enllac segur, com tractar el PDF/QR pendent o fallit, i com usar `incidencia SIF`, `notificacio`, `avis` i `indicador`. El proper bloc passa a ser proves, produccio, auditoria documental i governanca.

## 2026-06-01 - Bloc 8 revisat: proves, produccio, auditoria documental i governanca

Decisio:
Documentar que el pas a produccio del SIF requereix un entorn de proves/preproduccio separat, paquet go/no-go, regressions critiques i expedient d'evidencies. Cap prova pot consumir numeracio productiva ni crear factura real abans de la decisio de produccio. Un cop emesa una factura productiva, no es fa rollback fiscal: es conserva i es corregeix amb registres posteriors si cal.

Motiu:
El xat antic contenia criteris importants que no podien quedar nomes com a conversa: el projecte necessita demostrar idempotencia, concurrencia, bloqueig d'accions destructives antigues, PDF/QR, AEAT retry, permisos, backups, restauracio i activacio de versio. Tambe deixava clar que VERI*FACTU PrisMa es un projecte de mesos, amb Meriem com a capacitat principal de desenvolupament fiscal/SIF, i que aquesta planificacio es governanca interna, no document AEAT.

Impacte:
`09-checklist-posada-en-produccio.md`, `20-pla-proves-validacio-sif.md`, `19-registre-versions-i-canvis-sif.md`, `14-pla-documentacio-i-auditoria.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` incorporen criteris de preproduccio, backups, go/no-go, versio `0.3-BORRADOR`, activacio `1.0.0`, evidencies i ordre de xats especialitzats. La revisio transversal del xat antic queda completada i el treball ha de continuar per xats especialitzats.

## 2026-06-01 - Xat especialitzat intranet: Consulta - Modifica alumne

Decisio:
Tractar `Consulta - Modifica alumne` com a pantalla central de consulta i inici d'accions sobre inscripcions, no com a pantalla per editar factures emeses. Les cinc icones queden consolidades com: informacio, canvi de curs, baixa, veure factura i certificat. Veure factura es nomes lectura; canvi de curs i baixa poden derivar a fluxos fiscals, pero no modifiquen factures silenciosament.

Motiu:
El xat antic contenia una explicacio molt concreta de la pantalla, de les captures aportades, de la baixa opacitat de les icones, de la URL de pagament, de `A_PAGAR`, de descomptes i despeses de gestio en canvi de curs, i del fet que Adam fa el retorn manual quan hi ha curs mes barat amb part pagada. Aquesta informacio ja estava parcialment documentada, pero calia convertir-la en criteri executable i proves.

Impacte:
`07-pantalles-intranet.md`, `10-procediments-intranet-ecommerce.md`, `16-estat-final-pantalles.md`, `21-seguretat-permisos-accessos.md`, `22-manual-operatiu-intern.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el subbloc preparat per implementacio, captures finals i proves. El seguent subbloc recomanat es `Passar pagaments / Analitzar fitxer TPV`.

## 2026-06-01 - Xat especialitzat intranet: Passar pagaments i TPV

Decisio:
Tractar `Passar pagaments / Analitzar fitxer TPV` com el subbloc critic de conciliacio de cobraments. La pantalla pot buscar deutes per un sol criteri i pot analitzar TPV, pero el SIF final ha de separar cerca, proposta de conciliacio, emissio de factura quan calgui i registre de pagament. Una factura existent o emesa abans de cobrament no s'actualitza: rep `registerPayment()`.

Motiu:
El xat antic contenia detalls concrets dels endpoints, del JSON de TPV, del modal de confirmacio, de `efectuarPagament()` i de la confusio potencial entre `efact` i `E_FACT`. Sense aquesta capa, el sistema podia mantenir l'habitud antiga d'actualitzar factures o marcar `PAGAT` sense auditoria fiscal suficient.

Impacte:
`07-pantalles-intranet.md`, `10-procediments-intranet-ecommerce.md`, `16-estat-final-pantalles.md`, `20-pla-proves-validacio-sif.md`, `21-seguretat-permisos-accessos.md`, `22-manual-operatiu-intern.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el subbloc preparat per implementacio, proves i captures. El seguent subbloc recomanat es `Generar factura abans de pagar`.

## 2026-06-01 - Xat especialitzat intranet: Generar factura abans de pagar

Decisio:
Tractar `Generar factura abans de pagar` com a emissio fiscal real abans del cobrament. El flux final ha de cridar `issueInvoice()` amb `EMESA_ABANS_COBRAMENT = 1`, conservar relacions amb les inscripcions, snapshot fiscal del receptor i idempotencia. No marca `E_FACT` automaticament, i el pagament posterior ha d'anar per `registerPayment()`.

Motiu:
El xat antic contenia detalls de pantalla i JS que fan aquest punt delicat: `idsInsc` pot acumular-se, l'entitat es text visible, el preu i conceptes surten del client, `concepte2` depen d'una crida asincrona, i el PDF es regenera/destrueix amb fitxers temporals. Sense criteri SIF, es podria crear factura duplicada quan posteriorment es passa el pagament.

Impacte:
`07-pantalles-intranet.md`, `10-procediments-intranet-ecommerce.md`, `16-estat-final-pantalles.md`, `20-pla-proves-validacio-sif.md`, `21-seguretat-permisos-accessos.md`, `22-manual-operatiu-intern.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el subbloc preparat per implementacio, proves i captures. El seguent subbloc recomanat es `Consulta - Edita - Anula factura`.

## 2026-06-02 - Xat especialitzat intranet: Consulta - Edita - Anula factura

Decisio:
Tractar `Consulta - Edita - Anula factura` com a centre de control de factures ja emeses, no com a pantalla d'edicio directa. El flux final ha de bloquejar `updDadesFact` per a factures SIF, substituir `anularFactura()` historica per rectificatives SIF, i vincular qualsevol retorn a devolucio, saldo o compensacio amb pagament i factura original.

Motiu:
El xat antic ha recuperat codi concret: `guardarDadesFactura_Factures()` modifica `web.factures` directament i retorna `OK`; `anularFactura()` crea una factura `R` negativa amb numeracio local i actualitza resums d'inscripcio; el modal antic ja avisava del risc de multiples inscripcions relacionades. Sense aquesta decisio, el sistema podria continuar corregint factures emeses amb updates manuals i sense rastre fiscal suficient.

Impacte:
`07-pantalles-intranet.md`, `10-procediments-intranet-ecommerce.md`, `16-estat-final-pantalles.md`, `20-pla-proves-validacio-sif.md`, `21-seguretat-permisos-accessos.md`, `22-manual-operatiu-intern.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el subbloc preparat per implementacio, cataleg de motius, proves i captures. El seguent subbloc recomanat es `Intranet alumne, empresa/responsable i acces VERI*FACTU`.

## 2026-06-02 - Xat especialitzat intranet: Intranet alumne, empresa/responsable i acces VERI*FACTU

Decisio:
Tractar la intranet de l'alumne, els accessos d'empresa/responsable i l'apartat `VERI*FACTU` com a capa de consulta i visibilitat, no com a espai de gestio fiscal. L'alumne pot veure factures individuals propies; les factures d'empresa o grup nomes son visibles per l'empresa/responsable autoritzat. L'apartat `VERI*FACTU` de la intranet resumeix i enllaça, pero la resolucio oficial viu a `pay.prisma.cat/sif`.

Motiu:
El xat antic va deixar una decisio de privacitat molt concreta: l'alumne no ha de veure factures pagades per una empresa, ni una factura completa de grup amb altres participants; nomes l'empresa/responsable pot veure-la. Tambe va fixar que els PDFs s'han de guardar en espai no public de `pay.prisma.cat` i servir-se amb permisos, sense exposar ruta directa.

Impacte:
`07-pantalles-intranet.md`, `10-procediments-intranet-ecommerce.md`, `16-estat-final-pantalles.md`, `20-pla-proves-validacio-sif.md`, `21-seguretat-permisos-accessos.md`, `22-manual-operatiu-intern.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen definit el criteri de visibilitat, enllac segur, PDF/QR, token/permis i resum `VERI*FACTU`. El seguent bloc recomanat es `Redsys curs normal`.

## 2026-06-02 - Bloc especialitzat: Redsys curs normal

Decisio:
Tractar `Redsys curs normal` com el patro base de migracio dels callbacks de pagament. `realitzaPagamentAutomatic.php` no ha de calcular numero fiscal ni inserir a `web.factures`; ha de validar signatura i import Redsys, registrar/deduplicar `DS_ORDER`, carregar la inscripcio per `IDPAG` i decidir entre `issueInvoice()` o `registerPayment()`.

Motiu:
El xat antic recupera el flux real: el callback actual llegeix `Ds_MerchantParameters`, calcula signatura, busca inscripcio per `IDPAG`, genera `A{any}/{ordre}`, insereix a `factures` i actualitza `PAGAMENT`, `FACTURA_RELACIONADA`, `DATA PAG` i `FRACCIO`. Aquest patró pot duplicar factura o pagament si Redsys repeteix notificacio, si hi ha fraccionaments o si ja existeix factura abans de cobrament.

Impacte:
`06-integracio-redsys-pay-prisma.md`, `10-procediments-intranet-ecommerce.md`, `20-pla-proves-validacio-sif.md`, `21-seguretat-permisos-accessos.md`, `22-manual-operatiu-intern.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el flux preparat per implementacio i proves. El seguent bloc recomanat es `Packs`.

## 2026-06-02 - Bloc especialitzat: Packs

Decisio:
Tractar `Packs` com una variant Redsys amb multiples linies: una factura per pagament real, una linia per curs/inscripcio, agrupacio per `IDPAG` i descompte `PACK` del 25% aplicat al segon curs. Si intranet registra un fraccionament excepcional, cada pagament real ha de tenir factura/idempotencia propia; ecommerce no ha de permetre dividir el pack en diverses factures.

Motiu:
El xat antic confirma que el pack normal inclou 2 cursos, crea una inscripcio per curs, comparteix `IDPAG`, obtene el preu de taules pack/preu i aplica el descompte sempre al segon curs. Les consultes actuals `buscarPagamentsPack`, `buscarInfoPack`, `cnsInscsPack` i `cnsDadesCursPack` identifiquen el punt operatiu que cal convertir en snapshot fiscal abans de cridar el SIF.

Impacte:
`04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `20-pla-proves-validacio-sif.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el cas pack preparat per implementacio i proves. El seguent bloc recomanat es `Grups`.

## 2026-06-02 - Bloc especialitzat: Grups

Decisio:
Tractar `Grups` com una variant amb multiples inscripcions i receptor fiscal no necessariament igual al participant: una factura per pagament real, una linia per participant, receptor empresa/escola o responsable particular, i DNI del participant nomes visible si hi ha justificacio documentada.

Motiu:
El xat antic confirma que una empresa o persona paga per N participants, que cada participant te una fila a `inscripcions`, que el preu per participant surt de `descomptes_grup` i que la factura de grup necessita linies per participant per justificacions tipus FUNDAE/Tripartita. Les consultes `buscarPersRespGrup2`, `buscarPersGrup`, `buscarPagamentsGrup`, `searchMembresGrup` i `searchMembresGrup2` mostren que l'operativa historica gira al voltant de `TIPUS_INSC = G`, `IDPAG` i `respGrups`.

Impacte:
`04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `10-procediments-intranet-ecommerce.md`, `20-pla-proves-validacio-sif.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el cas grup preparat per implementacio i proves. El seguent bloc recomanat es `Regals`.

## 2026-06-02 - Bloc especialitzat: Regals

Decisio:
Tractar `Regals` com una venda facturada al comprador: una factura per pagament real, `SOURCE_TYPE = REGAL`, `SOURCE_ID = regal.ID`, codi regal i bescanvi posterior del destinatari sense generar una segona factura.

Motiu:
El xat antic confirma que paga qui regala el curs, que la factura va al comprador, que el destinatari encara no omple dades d'inscripcio en el moment de compra i que rep un codi per bescanviar. Les consultes `buscarRegNoPayByCodi`, `buscarRegNoPayByDni`, `buscarRegalById` i `updFactRegal` mostren que l'operativa historica gira al voltant de la taula `regal`, `CODI`, `FACT_REL`, `ORIGEN` i `DESTI`.

Impacte:
`04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `10-procediments-intranet-ecommerce.md`, `20-pla-proves-validacio-sif.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el cas regal preparat per implementacio i proves. El seguent bloc recomanat es `USOC`.

## 2026-06-02 - Bloc especialitzat: USOC

Decisio:
Tractar `USOC` com un cas de validacio manual i doble factura ordinaria: l'alumne rep factura per la part que paga i USOC rep factura per la diferencia que assumeix. `TIPUS_DESC = 4` identifica `Afiliat USOC` i `VALID_DESC` ha d'estar validat abans d'aplicar el descompte i emetre factura amb import reduit.

Motiu:
El xat antic confirma que `curs afiliat d'USOC` era un canal TPV propi, que el descompte USOC es valida a l'apartat `validar descomptes` de la intranet, que el cas habitual tenia un primer pagament de l'alumne de 10 euros i un segon pagament de la diferencia per USOC, i que el concepte podia indicar que el pagament de la diferencia el realitza l'entitat USOC. Tambe s'han identificat `cnsAlumnDescNoValidat`, `updValidDescByInsc`, `updValidDescByInscPreu` i el cas especial `Altres: Curs gratüit USOC` amb `anticipi-preu-usoc`.

Impacte:
`04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `10-procediments-intranet-ecommerce.md`, `20-pla-proves-validacio-sif.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el cas USOC preparat per implementacio i proves. El seguent bloc recomanat es `Codis promocionals`.

## 2026-06-02 - Bloc especialitzat: Codis promocionals

Decisio:
Tractar els codis promocionals i promocions temporals com a logica operativa pre-factura. Ecommerce/intranet valida codi, DNI, us i vigencia; el SIF no revalida el codi, nomes congela el resultat fiscal dins `factura_linia` amb import/percentatge, text visible, codi o referencia interna i total final.

Motiu:
El xat antic confirma que els clients poden introduir un codi al camp `Codi promocional`, que `descomptes.TIPUS` 11-99 identifica promocions temporals, i que `promocions` conserva `CODI_DESCOMPTE`, `DNI`, `MES`, `CURS`, `PERCENTATGE`, `USED`, `DATAI` i `DATAF`. Tambe s'han recuperat `cnsSiTePromocioDispo`, `updDataFPromocio`, l'exemple `MACABODETITULAR#...` i la decisio que si el codi caduca o queda usat despres d'emetre, la factura no canvia.

Impacte:
`documentacio-verifactu.md`, `05-model-bd-sif.md`, `04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `10-procediments-intranet-ecommerce.md`, `20-pla-proves-validacio-sif.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el cas preparat per implementacio i proves. El seguent bloc recomanat es `Transferencia validada a intranet`.

## 2026-06-02 - Bloc especialitzat: Transferencia validada a intranet

Decisio:
Tractar la transferencia validada des de `Passar pagaments` com a registre de cobrament, no com a edicio de factura. Si la factura SIF ja existeix, el flux final ha de fer `registerPayment()` i `payment_allocation`; si no existeix factura i el cobrament crea obligacio fiscal, ha de fer `issueInvoice()` + `registerPayment()` dins una operacio idempotent.

Motiu:
El xat antic confirma que la transferencia es valida a la intranet i que `efectuarPagament.php` envia `id`, `tipus`, `pagament`, `dataPag`, `banc`, `obs`, `numFact` i `efact`. S'ha recuperat el cami `efact != 0`: `efectuarPagamentFacturaGenerada()` usa `buscarPagamentsByFact`, `updFactGenerada`, `searchMembresFactRel`, `updPayInscr`, `updDateInscr` i `updFraccBDByFact`. Aquest comportament historic queda substituit per `payment_transaction` i `payment_allocation`, perque una factura VERI*FACTU emesa no pot modificar import, data de pagament o forma de pagament com a part de la factura.

Impacte:
`04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `10-procediments-intranet-ecommerce.md`, `07-pantalles-intranet.md`, `05-model-bd-sif.md`, `20-pla-proves-validacio-sif.md`, `26-matriu-cobertura-casos.md` i `27-informe-auditoria-documental.md` deixen el cas preparat per implementacio i proves. El seguent bloc recomanat es `Compensacio/saldo`.

## 2026-06-02 - Arquitectura tecnica SIF tancada

Decisio:
Tancar el contracte tecnic del SIF: `issueInvoice()` es l'unic flux que assigna numero fiscal, crea `factura`, `factura_linia`, `factura_registres`, actualitza `fiscal_chain_state`, crea `fiscal_queue` i registra `fact_rels`. `registerPayment()` queda limitat a registrar moviments economics sobre factures existents mitjancant `payment_transaction` i `payment_allocation`, recalculant `ESTAT_COBRAMENT` sense crear numero fiscal, registre fiscal ni hash chain. Quan factura i cobrament neixen en el mateix event, el flux final es `issueInvoice()` amb bloc `payment` dins una unica operacio idempotent, no dues crides publiques separades.

Motiu:
La documentacio ja contenia les peces principals, pero estaven disperses i amb algunes ambiguitats: `registerPayment()` no tenia flux transaccional equivalent a `issueInvoice()`, `fact_rels` tenia dues formes SQL, `PROVIDER_REF` i `DS_ORDER` no estaven alineats, faltaven valors controlats de cobrament/assignacio/origen i alguns documents deien `issueInvoice()` + `registerPayment()` sense aclarir que havia de ser una operacio unica.

Impacte:
`05-model-bd-sif.md`, `17-estat-final-bd-relacions.md`, `18-estat-final-operacio-incidencies.md`, `24-diccionari-camps-i-valors.md`, `13-mapa-bases-dades-i-taules.md`, `documentacio-verifactu.md`, `04-fluxos-facturacio.md`, `06-integracio-redsys-pay-prisma.md`, `07-pantalles-intranet.md`, `10-procediments-intranet-ecommerce.md`, `16-estat-final-pantalles.md`, `20-pla-proves-validacio-sif.md` i `27-informe-auditoria-documental.md` queden alineats amb el criteri final. La relacio amb BD antiga queda tancada com a relacio logica auditada via `fact_rels`, sense foreign keys entre BD fiscal i BD web/intranet.

## 2026-06-02 - Entrada de pagaments al SIF

Decisio:
Definir un contracte unic d'entrada de pagaments al SIF. Redsys entra per callback a `pay.prisma.cat` i es registra primer a `redsys_notifications` per `DS_ORDER`; les transferencies i pagaments manuals entren per `Passar pagaments`; els fitxers TPV entren com a analisi/conciliacio auditada. El cobrament real acceptat pel SIF queda a `payment_transaction` i la seva aplicacio a factures queda a `payment_allocation`.

Motiu:
La documentacio ja separava `issueInvoice()` i `registerPayment()`, pero encara podia quedar ambigua la diferencia entre notificacio Redsys, linia de fitxer TPV, cobrament real i assignacio a factura. Sense aquest contracte, un callback duplicat, una transferencia repetida o una linia TPV no conciliada podria tornar a crear factura, duplicar pagament o actualitzar camps antics com si fossin font fiscal.

Impacte:
`06-integracio-redsys-pay-prisma.md`, `04-fluxos-facturacio.md`, `10-procediments-intranet-ecommerce.md`, `25-panell-sif-pay-prisma.md` i `20-pla-proves-validacio-sif.md` deixen definit que `redsys_notifications` no substitueix `payment_transaction`, que el fitxer TPV no factura automaticament si hi ha dubtes, que `payment_allocation` suporta pagaments parcials o multiples factures, i que la sincronitzacio amb `web.inscripcions`/`web.factures` nomes pot passar despres d'una resposta correcta del SIF.

## 2026-06-02 - Paquet executable de proves i posada en produccio

Decisio:
Convertir el bloc de proves i produccio en criteris executables: decisio formal `GO`, `GO AMB LIMITACIONS` o `NO-GO`; bateria bloquejant amb IDs de prova; fitxa d'evidencia; criteri de captures; prova minima de backup/restauracio; classificacio d'incidencies; i checklist final abans, durant i despres de l'activacio productiva.

Motiu:
La documentacio ja deia que calia provar preproduccio, idempotencia, Redsys duplicat, concurrencia, PDF/QR, AEAT, permisos, backups i restauracio, pero encara podia quedar com a intencio. Per poder activar `1.0.0` cal que cada criteri tingui resultat esperat, evidencia conservable i efecte clar sobre la decisio go/no-go.

Impacte:
`09-checklist-posada-en-produccio.md`, `20-pla-proves-validacio-sif.md`, `19-registre-versions-i-canvis-sif.md`, `26-matriu-cobertura-casos.md`, `27-informe-auditoria-documental.md` i `README.md` deixen el paquet preparat a nivell documental. Encara queda pendent executar-lo en un entorn de preproduccio o produccio controlada, guardar captures/logs/exports reals i associar-lo a la versio candidata.

## 2026-09-16 - Plantilles operatives de proves i go/no-go

Decisio:
Afegir plantilles concretes per executar una prova, resumir una campanya go/no-go, documentar una restauracio, registrar l'acta go/no-go i descriure una versio candidata del SIF.

Motiu:
El paquet de proves ja definia criteris i IDs, pero faltava un format reutilitzable per omplir el dia que s'executin proves reals. Sense plantilla, les evidencies podrien quedar disperses, incompletes o no comparables entre versions.

Impacte:
`20-pla-proves-validacio-sif.md` incorpora fitxa d'execucio i resum de campanya; `09-checklist-posada-en-produccio.md` incorpora acta de restauracio i acta go/no-go; `19-registre-versions-i-canvis-sif.md` incorpora fitxa de versio candidata. Les plantilles encara no son evidencies reals: nomes preparen l'execucio futura.

## 2026-06-02 - Fluxos fiscals especials tancats

Decisio:
Tancar el criteri fiscal de compensacio/saldo, pagaments fraccionats, rectificatives, devolucions, baixes, canvis de curs, factura manual i migracio de factures historiques. Aquests casos queden separats com a fluxos propis: no es resolen modificant directament imports, dates, pagaments o factures emeses.

Motiu:
El xat antic contenia matisos importants que podien quedar barrejats: saldo per baixa, pagaments parcials, devolucions parcials, canvis de curs amb diferencia, descomptes excepcionals, rectificatives per substitucio, anul·lacions historiques i factures manuals. Amb VERI*FACTU, aquests casos han de passar per moviments economics, rectificatives, relacions i logs, no per updates silenciosos.

Impacte:
`04-fluxos-facturacio.md`, `11-inventari-canvis-pendents.md`, `15-estat-final-sistema.md`, `18-estat-final-operacio-incidencies.md` i `26-matriu-cobertura-casos.md` deixen els fluxos com `DISSENY COBERT`. Queda pendent implementar pantalles, SQL final, serveis SIF, correus i proves executables, pero el criteri funcional/fiscal ja no queda pendent de decidir.

## 2026-06-02 - Preparacio normativa i documental del SIF

Decisio:
Preparar el paquet normatiu/documental del SIF sense convertir encara cap document en signable. La declaracio responsable continua sent `0.1-BORRADOR` no signable; la primera versio signable prevista continua sent `1.0.0`, condicionada a versio instal·lada i verificable, certificat digital de l'entitat o apoderament configurat/provat, proves conservades, PDF/QR/XML, declaracio accessible dins del SIF i decisio formal d'activacio.

Motiu:
La documentacio ja recollia criteris sobre AEAT, declaracio responsable, productor/titular, certificat i rols, pero calia fer-los mes executables i alineats amb fonts oficials consultades el 2026-06-02. Tambe calia evitar ambiguitats entre Associacio PrisMa com a productora/titular interna i obligada tributaria, Meriem com a responsable tecnica/documental i Adam/direccio com a signant o representacio legal quan correspongui.

Impacte:
`documentacio-sif-aeat.md`, `declaracio-responsable-sif-prisma.md`, `19-registre-versions-i-canvis-sif.md`, `21-seguretat-permisos-accessos.md`, `24-diccionari-camps-i-valors.md` i `README.md` queden reforcats amb criteris de fonts oficials, paquet `1.0.0`, certificat/apoderament, rol auditor nomes lectura, secrets tecnics i camps fiscals minims. Queden pendents les dades reals de signatura, certificat/apoderament, proves executades i decisio final sobre dades personals del contacte tecnic a incloure a la declaracio signada o conservar en expedient intern.

## 2026-06-02 - Pla d'implementacio tecnica del SIF

Decisio:
Crear un pla d'implementacio tecnica executable per al nucli SIF a `documentacio/00-index-i-pla/29-pla-implementacio-tecnica-sif.md`. El pla tradueix l'arquitectura tancada en fases de treball: base PHP amb autoload propi i runner de proves sense Composer, migracio SQL, infraestructura transaccional, validacions, hash chain, `issueInvoice()`, idempotencia/concurrencia, `registerPayment()`, `fact_rels`, endpoints interns, Redsys, documents/incidencies i preflight.

Motiu:
L'arquitectura de `issueInvoice()`, `registerPayment()`, idempotencia, hash chain, taules fiscals, pagaments i relacio amb BD antiga ja esta tancada. El risc principal ja no es decidir criteris, sino executar-los de manera ordenada, provable i sense barrejar el projecte documental pont amb el repo real d'implementacio del SIF.

Impacte:
`documentacio/README.md`, `documentacio-verifactu.md`, `estat-projecte.md` i `checklist-completitud.md` apunten al nou pla. El proper pas tecnic queda definit com executar Fase 0 i Fase 1 al repo real de `pay.prisma.cat`/SIF, sense commit/push fins que es demani explicitament.

## 2026-06-02 - Fase 0/1 preparada amb copia local del Drive

Decisio:
No implementar directament sobre el Drive. Copiar al repo de treball els fitxers del Drive necessaris com a referencia (`codi-drive/`) i preparar Fase 0/1 del SIF en aquest repo. La copia local conserva callbacks Redsys, pagaments automatics, `apiRedsys.php`, connexions sense fitxers de parametres i el flux antic `Intranet.php`/`efectuarPagament.php`.

Motiu:
Els fitxers programats reals existeixen al Drive i s'han de tenir en compte, pero no s'han de tocar directament durant la preparacio. Tambe cal evitar copiar credencials (`parametres-connexio*`) i separar el codi historic de referencia del nucli SIF nou.

Impacte:
Fase 0 queda preparada amb `sif/src/autoload.php`, `sif/tests/run-tests.php`, `sif/tests/Support/Assert.php`, `sif/config/sif.php`, bootstrap i helper de tests. Fase 1 queda preparada amb migracio SQL `CREATE TABLE IF NOT EXISTS`, seed inicial, runner de migracions protegit contra `SIF_ENV=production` i test estructural d'esquema. La verificacio real queda pendent perque PHP no esta disponible al PATH d'aquest entorn.

## 2026-06-03 - Fase 2 preparada: infraestructura comuna SIF

Decisio:
Preparar la infraestructura comuna del SIF amb classes petites i provables: `ConnectionFactory`, `TransactionRunner`, `UuidGenerator` i `SifException`. Les proves unitàries s'han escrit abans del codi per validar format UUID v4, codis d'excepcio i commit/rollback transaccional.

Motiu:
Abans de validar payloads, hash chain o serveis fiscals, cal una base comuna estable per connexio BD, transaccions, identificadors i errors. Aquesta capa es manté separada del codi historic copiat del Drive i no modifica cap callback ni flux antic.

Impacte:
Fase 2 queda preparada a nivell de codi i proves dins `sif/src` i `sif/tests/Unit`. La verificacio real queda pendent fins que `php` estigui disponible al PATH. El seguent pas tecnic es Fase 3: `InvoicePayloadValidator` i `PaymentPayloadValidator`.

## 2026-06-03 - Execucio sense Composer

Decisio:
Eliminar la dependencia de Composer i PHPUnit del nucli SIF. El SIF carregara classes amb `sif/src/autoload.php` i les proves locals s'executaran amb `php sif/tests/run-tests.php`.

Motiu:
El servidor no pot tenir `composer install`. Per tant, qualsevol dependencia d'autoload Composer, `vendor/` o PHPUnit instal·lat per Composer faria que el desplegament no fos realista.

Impacte:
S'han eliminat `composer.json` i `phpunit.xml` del repo de treball, s'ha creat un autoloader propi, un runner de proves PHP pur i asserts propis. El pla tecnic 29 i els controls queden alineats amb un SIF executable amb PHP pur.

## 2026-06-03 - Fase 3 preparada: validacio de payloads

Decisio:
Preparar els validators de payload del SIF: `InvoicePayloadValidator` i `PaymentPayloadValidator`. Les proves unitàries s'han escrit abans del codi i cobreixen payloads vàlids, camps obligatoris, serie de factura, linies obligatories, tipus de moviment i assignacions de pagament.

Motiu:
Abans d'implementar hash chain, repositoris o serveis `issueInvoice()`/`registerPayment()`, el SIF necessita rebutjar entrades incompletes o fora de cataleg. Això evita que els canals antics o callbacks Redsys passin dades insuficients al nucli fiscal.

Impacte:
Fase 3 queda preparada a nivell de codi i proves dins `sif/src/Service` i `sif/tests/Unit`. La verificacio real queda pendent fins que `php` estigui disponible al PATH. El seguent pas tecnic es Fase 4: `HashCalculator`.

## 2026-06-05 - Task 4 de Fase 4 preparada: hash fiscal intern

Decisio:
Preparar `HashCalculator` com a calculador deterministic del hash fiscal intern del SIF. El hash es calcula sobre un payload canonic que inclou `previous_hash`, ordena recursivament els arrays associatius per clau i conserva l'ordre de les llistes, especialment les linies de factura.

Motiu:
La hash chain necessita que el mateix registre fiscal produeixi sempre el mateix hash independentment de l'ordre accidental de les claus del payload. Alhora, l'ordre real de `factura_linia` no es pot reordenar perque forma part de la representacio fiscal i documental de la factura.

Impacte:
El bloc de hash fiscal intern de Fase 4 queda preparat a nivell de codi i proves dins `sif/src/Domain` i `sif/tests/Unit`. La verificacio real queda pendent fins que `php` estigui disponible al PATH. El seguent pas tecnic es continuar la Fase 4 amb Task 5: repositoris de numeracio i factura per preparar `issueInvoice()`.

## 2026-06-05 - Task 5 de Fase 4 preparada: repositoris i primer `issueInvoice()`

Decisio:
Preparar els repositoris fiscals base i el primer servei `InvoiceService::issueInvoice()`. `FiscalSequenceRepository` bloqueja i incrementa la numeracio per serie/any dins la transaccio; `InvoiceRepository` crea factura, linies, registre fiscal, actualitza `fiscal_chain_state`, crea `fiscal_queue` i registra `fact_rels`; `InvoiceService` valida payload, reutilitza factura existent per `IDEMPOTENCY_KEY` i encapsula l'operacio amb `TransactionRunner`.

Motiu:
La fase anterior nomes calculava el hash; per començar a convertir l'arquitectura en codi executable calia unir numeracio, hash chain, taules fiscals i relacio logica amb BD antiga dins una operacio transaccional. La implementacio s'ha ajustat a la migracio real (`IMPORT_BASE`, `BASE_IMPOSABLE`, `TOTAL`) i no als noms provisionals del pla.

Impacte:
Task 5 queda preparat a nivell de codi i proves dins `sif/src/Repository`, `sif/src/Service`, `sif/tests/Integration` i `sif/tests/Support`. La verificacio real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles. El seguent pas tecnic es continuar la Fase 4 amb Task 6: idempotencia i concurrencia seqüencial d'`issueInvoice()`.

## 2026-06-05 - Task 6 de Fase 4 preparada: idempotencia i ordre fiscal seqüencial

Decisio:
Preparar les proves d'idempotencia i concurrencia seqüencial d'`issueInvoice()`. El test d'idempotencia comprova que una segona crida amb el mateix `IDEMPOTENCY_KEY` reutilitza la factura existent i no incrementa `fiscal_sequence`. El smoke test seqüencial comprova 10 emissions amb numeracio lineal, `LAST_FISCAL_ORDER` lineal, ordres fiscals diferents i hashes fiscals únics.

Motiu:
Abans de passar a `registerPayment()`, el nucli d'emissio ha de demostrar que la numeracio visible i l'ordre fiscal intern avancen de manera coherent i que la idempotencia evita duplicar factures o avançar numeracio davant callbacks o reintents repetits.

Impacte:
Task 6 queda preparat a nivell de proves dins `sif/tests/Integration`. No ha requerit canvis de codi de produccio respecte al Task 5. La verificacio real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles. El seguent pas tecnic es Fase 5: `registerPayment()` i estat de cobrament.

## 2026-06-05 - Fase 5 preparada: `registerPayment()` i estat de cobrament

Decisio:
Preparar `registerPayment()` com a flux economic separat de l'emissio fiscal. `PaymentService` valida el payload, aplica idempotencia per `IDEMPOTENCY_KEY` i encapsula l'operacio amb `TransactionRunner`; `PaymentRepository` crea `payment_transaction` i `payment_allocation`, recalcula `ESTAT_COBRAMENT` i reutilitza pagaments existents; `PaymentStatusCalculator` calcula `PENDING`, `PARTIAL`, `PAID`, `OVERPAID`, `PARTIALLY_REFUNDED` i `REFUNDED` en centims.

Motiu:
El contracte tancat del SIF diu que `registerPayment()` no pot crear numero fiscal, hash chain ni registre fiscal. Serveix per registrar moviments economics sobre factures ja emeses i per actualitzar l'estat de cobrament auditablement, sense modificar la factura fiscal emesa.

Impacte:
Fase 5 queda preparada a nivell de codi i proves dins `sif/src/Domain`, `sif/src/Repository`, `sif/src/Service`, `sif/tests/Unit` i `sif/tests/Integration`. La verificacio real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles. El seguent pas tecnic es Fase 6: relacio amb BD antiga i sincronitzacio controlada.

## 2026-06-05 - Fase 6 preparada: `fact_rels` i sincronitzacio legacy controlada

Decisio:
Preparar la relacio amb BD antiga com a pont logic i resum operatiu, no com a font fiscal. `LegacyRelationsTest` comprova que `fact_rels` conserva `FACTURA_RELACIONADA`, `IDPAG`, `DS_ORDER`, `SOURCE_TYPE` i `SOURCE_ID`. `LegacySyncService::syncAfterSifSuccess()` queda com a crida explicita posterior a l'exit del SIF, i `LegacySyncRepository` actualitza nomes el resum d'`inscripcions` amb `FACTURA_RELACIONADA` si estava buida i una nota `SIF`.

Motiu:
El criteri tancat del projecte diu que no hi ha foreign keys entre BD fiscal i BD web/intranet, i que els camps antics nomes poden servir de compatibilitat operativa. La sincronitzacio no ha de correr dins `issueInvoice()` ni `registerPayment()` abans del commit fiscal, per evitar que la BD antiga sembli confirmada si el SIF falla.

Impacte:
Fase 6 queda preparada a nivell de codi i proves dins `sif/src/Repository`, `sif/src/Service` i `sif/tests/Integration`. La verificacio real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles. El seguent pas tecnic es Fase 7: endpoints HTTP interns.

## 2026-06-05 - Fase 7 preparada: endpoints HTTP interns

Decisio:
Preparar dos endpoints interns PHP pur: `sif/public/api/factures/issue.php` per `issueInvoice()` i `sif/public/api/payments/register.php` per `registerPayment()`. Els endpoints llegeixen JSON amb `JsonResponse::fromInput()`, construeixen els serveis SIF amb `ConnectionFactory`, `TransactionRunner` i repositoris corresponents, i retornen JSON amb `JsonResponse`.

Motiu:
El nucli SIF necessita una entrada HTTP simple per ser cridat des de callbacks, intranet o adaptadors interns sense exposar els detalls de repositoris i transaccions. Aquesta fase prepara la superfície tècnica, pero no incorpora encara autenticacio definitiva, permisos, Redsys ni sincronitzacio legacy automatica.

Impacte:
Fase 7 queda preparada a nivell de codi i proves estàtiques dins `sif/src/Http`, `sif/public/api` i `sif/tests/Integration`. La verificacio real queda pendent fins que `php`, una BD MySQL de test i un servidor local PHP estiguin disponibles. El seguent pas tecnic es Fase 8: Redsys i entrada de pagaments.

## 2026-06-05 - Fase 8 preparada: Redsys i deduplicacio de callback

Decisio:
Preparar l'entrada Redsys com a registre previ i idempotent a `redsys_notifications`. `RedsysNotificationRepository` grava el callback i deduplica per `DS_ORDER`; `RedsysCallbackService` exigeix que la signatura ja hagi estat validada abans de cridar `recordReceived()`; l'endpoint `sif/public/api/redsys/callback.php` queda cablejat pero segur per defecte amb `$signatureValid = false`.

Motiu:
Redsys pot reenviar callbacks i el mateix `IDPAG` pot tenir diversos intents o `DS_ORDER`. Per evitar factures o pagaments duplicats, el primer pas auditable ha de ser registrar/deduplicar la notificacio i nomes despres, en fases d'activacio, decidir si cal cridar `issueInvoice()` o `registerPayment()`. La signatura no es pot confiar com a camp enviat pel client.

Impacte:
Fase 8 queda preparada a nivell de codi i proves dins `sif/src/Repository`, `sif/src/Service`, `sif/public/api/redsys` i `sif/tests/Integration`. La validacio criptografica final queda pendent de connectar amb la llibreria/funcio Redsys actual de PrisMa (`apiRedsys.php`, `decodeMerchantParameters()`, `createMerchantSignatureNotif()` o equivalent), sense hardcodejar secrets i sempre abans de gravar notificacions o generar efectes fiscals/economics. La verificacio real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles.

## 2026-06-05 - Fase 9 preparada: documents, cua AEAT i incidencies

Decisio:
Preparar la capa de conservacio documental i incidencies del SIF. `IssueInvoiceTest` comprova que el `PAYLOAD_JSON` fiscal queda congelat igual a `factura_registres` i `fiscal_queue`, amb cua `PENDING`. `DocumentRepository` registra documents fiscals a `factura_documents` amb `HASH_FITXER` SHA-256 i estat `CREATED`. `IncidentRepository` obre incidencies SIF a `errors_verifactu` amb estat `OPEN`.

Motiu:
La factura fiscal no es nomes una fila de `factura`: necessita registre fiscal, cua AEAT, documents immutables o verificables per hash i incidencies visibles quan falla PDF/QR/AEAT o qualsevol proces fiscal. Aquesta capa separa conservar metadades i hash del document de la generacio real del PDF/XML/QR, que vindra despres.

Impacte:
Fase 9 queda preparada a nivell de codi i proves dins `sif/src/Repository` i `sif/tests/Integration`. No s'ha modificat la migracio perque `fiscal_queue`, `factura_documents` i `errors_verifactu` ja estaven creades a l'SQL inicial. La verificacio real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles. El seguent pas tecnic es Fase 10: proves go/no-go, preflight i activacio controlada.

## 2026-06-05 - Fase 10 preparada: preflight tecnic SIF

Decisio:
Preparar `sif/scripts/preflight-sif.php` com a comprovacio tecnica de nomes lectura abans de qualsevol pilot o activacio. El script carrega l'autoload propi, usa `ConnectionFactory`, comprova connexio, taules SIF clau, Redsys, documents, incidencies i seed de `fiscal_chain_state`, i retorna JSON amb `ok`, `environment`, `checks`, `failed` i `errors` quan correspongui.

Motiu:
Abans d'activar canals o fer proves go/no-go reals, cal una comprovacio rapida i repetible que detecti errors basics d'entorn, migracio o seed sense crear factures ni tocar dades fiscals. Aquesta comprovacio ha de poder executar-se al servidor sense Composer i ha de tenir sortida clara per operacio tecnica.

Impacte:
Fase 10 queda preparada a nivell de codi i prova estàtica dins `sif/scripts` i `sif/tests/Integration`. La verificacio executable real queda pendent fins que `php` i una BD MySQL de test estiguin disponibles. El seguent pas tecnic passa a ser Fase 11: integracio progressiva de canals en preproduccio, començant per validar entorn i Redsys en mode test.

## 2026-06-10 - Fase 10 ampliada: bateria go/no-go de preproduccio

Decisio:
Afegir `sif/scripts/go-no-go-preproduction.php` i `GoNoGoPreproductionScriptTest`. La bateria comprova entorn no productiu, runner de proves, migracions, preflight base, connexio SIF, connexio legacy, clau Redsys, taules fiscals minimes i presencia dels circuits de preproduccio ja preparats.

Motiu:
Abans de provar canals reals cal una porta unica que digui `GO` o `NO-GO` amb checks bloquejants. Executar scripts individuals ajuda a diagnosticar, pero la decisio de pilot necessita una sortida agregada i conservable com a evidencia.

Impacte:
El script es de nomes lectura i retorna JSON amb `go_no_go_decision`, `checks`, `failed` i `errors`. No crea factures, no registra pagaments i no sincronitza legacy. La seva execucio real queda pendent fins que hi hagi PHP, BD SIF/legacy de test i clau Redsys de test configurada.

## 2026-06-05 - Fase 11 iniciada: `issueInvoice(payment)` per cobrament inicial

Decisio:
Preparar el nucli `issueInvoice(payment)` per als casos on factura i cobrament neixen junts, especialment Redsys normal i transferencies ja validades. El bloc `payment` opcional de la factura es valida amb `PaymentPayloadValidator` i crea `payment_transaction` i `payment_allocation` dins la mateixa transaccio que la factura, el registre fiscal, el hash chain, la cua AEAT i `fact_rels`.

Motiu:
L'arquitectura tancada estableix que quan el fet facturable i el cobrament arriben junts no s'ha de fer primer `issueInvoice()` i despres una operacio separada amb risc de desquadrament. La factura fiscal i el moviment economic inicial han de quedar en una unica operacio idempotent, mentre que `registerPayment()` continua reservat per pagaments posteriors sobre factures ja existents.

Impacte:
Fase 11 queda iniciada a nivell de servei, endpoint intern i prova d'integracio. El reintent idempotent d'`issueInvoice(payment)` retorna tambe el `uuid_payment` existent quan ja s'havia creat el moviment inicial. Encara no s'ha activat cap canal real: l'activacio en preproduccio queda condicionada a PHP disponible, BD MySQL de test, `preflight-sif.php` amb `ok=true` i validacio criptografica Redsys real connectada abans de permetre efectes fiscals o economics des del callback.

## 2026-06-06 - Fase 11 Redsys: validacio de signatura preparada sense secret hardcoded

Decisio:
Preparar un adaptador propi `RedsysSignatureValidator` per validar notificacions Redsys amb `Ds_MerchantParameters` i `Ds_Signature`, llegint la clau des de `SIF_REDSYS_MERCHANT_KEY` i sense copiar el secret hardcodejat detectat al codi antic del Drive.

Motiu:
El callback Redsys no pot acceptar una bandera manual ni confiar en cap camp del payload abans de registrar notificacions o generar efectes fiscals/economics. La signatura ha de validar-se abans d'entrar a `redsys_notifications`, pero la clau no pot quedar al repositori ni dependre de Composer.

Impacte:
`sif/public/api/redsys/callback.php` queda cablejat per POST real de Redsys i normalitza `ds_order`, `idpag`, `amount` i `response_code` abans de cridar `RedsysCallbackService`. La prova unitària inclou una notificacio signada de test per comprovar el cami valid i la conversio d'import en centims. El servei classifica `Ds_Response`: `0..99` queda `VALIDATED` i qualsevol resposta no autoritzada queda `ERROR`, sempre sense crear factura ni `payment_transaction`. Aquesta subfase encara no activa `issueInvoice()` ni `registerPayment()` des del callback; nomes prepara el pas segur anterior. La verificacio executable queda pendent fins que PHP estigui disponible i hi hagi `SIF_REDSYS_MERCHANT_KEY` de test configurada.

## 2026-06-06 - Fase 11 Redsys: payload `issueInvoice(payment)` preparat per notificacio validada

Decisio:
Preparar `RedsysInvoicePayloadBuilder` com a frontera entre una notificacio Redsys `VALIDATED` i el payload fiscal `issueInvoice(payment)` de curs normal. El builder consulta `redsys_notifications` per `DS_ORDER`, exigeix `STATUS = VALIDATED`, construeix la clau idempotent `REDSYS|CURS|IDPAG:{IDPAG}|ORDER:{DS_ORDER}`, afegeix `payment` Redsys i injecta `IDPAG`/`DS_ORDER` a `relations`.

Motiu:
Abans d'unir el callback amb emissio fiscal real, cal separar dos passos: validar/registrar Redsys i construir el payload fiscal. Això evita que una notificacio `ERROR`, `RECEIVED` o `DUPLICATE` pugui crear factura o pagament, i deixa clar que la font d'idempotencia del cas Redsys es el `DS_ORDER` signat i registrat.

Impacte:
El flux tecnic queda preparat per proves de curs normal en mode test amb un payload base construit per un adaptador futur de BD antiga. Encara no s'ha implementat la lectura real d'inscripcions/cursos del sistema antic ni s'ha cablejat el callback perquè cridi automaticament `issueInvoice()`.

## 2026-06-06 - Fase 11 curs normal: snapshot legacy a payload fiscal base

Decisio:
Preparar `LegacyCourseInvoicePayloadBuilder` com a adaptador PHP pur entre les dades antigues de `inscripcions` + `curs` i el payload base de `issueInvoice()`. El builder no consulta la BD antiga: rep un snapshot, conserva receptor, NIF, adreca, correu, concepte/detall del curs, import actual del pagament, IVA exempt i relacio `INSCRIPCIO`. No usa `inscripcions.PAGAMENT` com a import de factura perquè aquest camp es pagat acumulat historic.

Motiu:
El callback Redsys real no ha de inventar dades fiscals ni dependre directament del codi antic. Cal una peça intermedia testable que separi les dades fiscals del curs de la notificacio Redsys signada. La idempotencia fiscal definitiva i el bloc `payment` continuen sortint de `RedsysInvoicePayloadBuilder`, perquè depenen de `DS_ORDER`/`IDPAG` validats.

Impacte:
El cas curs normal ja te un payload base compost amb `RedsysInvoicePayloadBuilder` i `issueInvoice(payment)` en prova d'integracio. Queden pendents la lectura real de `inscripcions`/`curs` des de la BD antiga en preproduccio, l'execucio amb PHP/MySQL de test i el cablejat final del callback només quan `preflight-sif.php` sigui `ok=true`.

## 2026-06-06 - Fase 11 curs normal: lectura legacy de snapshot preparada

Decisio:
Preparar `LegacyCourseSnapshotRepository` com a adaptador de nomes lectura per recuperar la inscripcio antiga per `IDPAG` i `INSC CURS` `0`, `1` o `M`, carregar el curs per `ANY`/`MES`/`CURS` i retornar el snapshot amb l'import actual del pagament ja validat pel flux Redsys.

Motiu:
El callback antic barrejava lectura legacy, emissio fiscal, actualitzacio d'inscripcio i correus. El SIF necessita separar la lectura de dades operatives de l'emissio fiscal: primer es valida i registra Redsys, despres es carrega el snapshot antic, despres es construeix el payload, i només al final es crida `issueInvoice(payment)` o `registerPayment()`.

Impacte:
La consulta antiga de curs normal queda encapsulada i testada amb PDO espia, sense escriure a la BD antiga ni activar cap endpoint real. Encara falta composar aquesta lectura amb `redsys_notifications`, `RedsysInvoicePayloadBuilder` i `InvoiceService` en un orquestrador de preproduccio.

## 2026-06-06 - Fase 11 curs normal: orquestrador de servei preparat

Decisio:
Preparar `RedsysCourseInvoiceService` per composar el flux de curs normal des d'una notificacio Redsys `VALIDATED`: valida l'estat de `redsys_notifications`, carrega snapshot legacy per `IDPAG`, construeix payload fiscal base, injecta idempotencia/pagament Redsys i delega l'emissio a `issueInvoice(payment)`.

Motiu:
Abans de cablejar cap endpoint real cal tenir una peça de servei testable que uneixi les fronteres ja creades sense tornar al patró antic de callback monolitic. Això manté separats validacio Redsys, lectura legacy, emissio fiscal i sincronitzacio posterior.

Impacte:
El curs normal Redsys queda preparat a nivell de servei amb reintent idempotent i bloqueig de notificacions `ERROR` abans de consultar legacy. El callback real continua sense efectes fiscals automatics fins que hi hagi PHP, BD MySQL de test, `preflight-sif.php` amb `ok=true` i prova Redsys real.

## 2026-06-06 - Fase 11 curs normal: script manual de preproduccio preparat

Decisio:
Afegir configuracio `legacy_db` amb variables `SIF_LEGACY_DB_DSN`, `SIF_LEGACY_DB_USER` i `SIF_LEGACY_DB_PASSWORD`, ampliar `ConnectionFactory` amb `makeLegacy()` i crear `sif/scripts/process-redsys-course.php` per processar manualment un `DS_ORDER` ja registrat com a `VALIDATED`.

Motiu:
Abans d'activar el callback real cal una eina controlada per provar el flux complet amb BD SIF i BD legacy de test. La prova manual permet validar l'orquestrador sense barrejar-se amb el POST Redsys ni amb la recepcio automatica de callbacks.

Impacte:
El script nomes funciona en CLI, rebutja `SIF_ENV=production`, requereix `SIF_LEGACY_DB_*` i no parseja ni valida notificacions Redsys. L'execucio real continua pendent de PHP disponible, BD SIF/legacy de test i evidencies de preproduccio.

## 2026-06-06 - Fase 11 curs normal: preflight especific Redsys curs preparat

Decisio:
Crear `sif/scripts/preflight-redsys-course.php` com a comprovacio de nomes lectura abans de processar un curs normal Redsys manualment. El script valida que l'entorn no sigui produccio, que la clau Redsys estigui configurada, que la BD SIF i la BD legacy connectin, i que existeixin les taules minimes `redsys_notifications`, `payment_transaction`, `inscripcions` i `curs`.

Motiu:
El processador manual ja pot emetre factura i pagament sobre una notificacio `VALIDATED`, per tant necessita una porta prèvia que comprovi readiness sense generar cap efecte fiscal ni economic.

Impacte:
La prova de preproduccio queda dividida en dos passos segurs: primer `preflight-sif.php` i `preflight-redsys-course.php`, despres `process-redsys-course.php DS_ORDER`. Encara no s'ha executat cap dels dos perquè aquest entorn no te PHP disponible.

## 2026-06-06 - Fase 11 curs normal: preview de payload preparada

Decisio:
Crear `sif/scripts/preview-redsys-course.php` com a dry-run per construir el payload fiscal complet d'un `DS_ORDER` `VALIDATED` sense emetre factura. El script llegeix SIF i legacy, construeix snapshot, payload base i payload Redsys amb bloc `payment`, i retorna JSON amb `dry_run=true`.

Motiu:
Abans d'executar el processador manual convé revisar visualment receptor, NIF, linies, import, relacions i idempotencia. Aquesta preview redueix el risc d'emetre una factura de test amb dades mal mapejades.

Impacte:
El flux de preproduccio queda ordenat: preflight general, preflight Redsys curs, preview de payload i nomes despres processament manual. La preview no crea `factura`, `payment_transaction`, hash chain ni `fiscal_queue`.

## 2026-06-06 - Fase 11 curs normal: sincronitzacio legacy opcional post-SIF

Decisio:
Fer que `RedsysCourseInvoiceService` retorni metadades de relacions per a sincronitzacio posterior i afegir l'opcio `--sync-legacy` a `sif/scripts/process-redsys-course.php`. Amb aquest flag, el script crida `LegacySyncService::syncAfterSifSuccess()` nomes despres que el SIF retorni `ok=true`.

Motiu:
La BD antiga necessita resum operatiu, pero aquesta sincronitzacio no pot formar part de `issueInvoice()` ni de la transaccio fiscal. Fer-la explicita evita que una emissio fiscal correcta quedi barrejada amb una actualitzacio legacy opcional o fallida.

Impacte:
Per defecte el processador manual nomes emet al SIF. Si es vol actualitzar el resum legacy en preproduccio, cal executar `process-redsys-course.php DS_ORDER --sync-legacy`. La sincronitzacio continua limitada al resum ja definit per `LegacySyncRepository`.

## 2026-06-06 - Fase 11 factura abans de cobrament: flux preparat a nivell de prova

Decisio:
Afegir `InvoiceBeforePaymentFlowTest` per cobrir el flux `issueInvoice(emesa_abans_cobrament=1)` seguit de `registerPayment()`. La factura queda emesa i pendent de cobrament fins que arriba el pagament posterior.

Motiu:
Factura abans de cobrament ha de tenir registre fiscal, hash chain i cua AEAT en el moment d'emissio, pero el pagament posterior no ha de generar un segon registre fiscal ni renumerar res. Aquesta separacio evita confondre fet fiscal amb moviment economic.

Impacte:
El test comprova que el pagament posterior crea nomes `payment_transaction` i `payment_allocation`, actualitza `ESTAT_COBRAMENT` a `PAID` i manté estable `factura_registres`, `fiscal_queue` i `fiscal_chain_state`.

## 2026-06-10 - Fase 11 factura abans de cobrament: circuit CLI de preproduccio

Decisio:
Afegir `InvoiceBeforePaymentPayloadBuilder`, `InvoiceBeforePaymentService` i els scripts `preflight-invoice-before-payment.php`, `preview-invoice-before-payment.php` i `process-invoice-before-payment.php`. El circuit llegeix un payload JSON, força `source_channel = INTRANET`, `EMESA_ABANS_COBRAMENT = 1`, idempotencia estable i rebutja qualsevol bloc `payment` inicial.

Motiu:
La intranet necessita provar `Generar factura abans de pagar` com a factura fiscal real pendent de cobrament, no com a proforma ni com a pagament implicit. Separar aquest processador del cobrament garanteix que el moviment economic posterior entra nomes per `registerPayment()`.

Impacte:
El processador pot emetre la factura pendent de cobrament en preproduccio, pero no crea `payment_transaction` ni `payment_allocation`, no toca legacy, no depen de Redsys i no activa cap endpoint real. L'execucio executable queda pendent de PHP/MySQL de test.

## 2026-06-06 - Fase 11 transferencies manuals: payload `registerPayment()` preparat

Decisio:
Afegir `ManualPaymentPayloadBuilder` per transformar una transferencia validada manualment a `Passar pagaments` en un payload de `registerPayment()` contra una factura SIF existent. El builder normalitza import, data, canal `INTRANET`, metode `TRANSFERENCIA`, referencia bancaria, banc, notes i assignacio unica `INVOICE_PAYMENT`.

Motiu:
La pantalla antiga no ha de modificar imports, data, numero ni receptor d'una factura ja emesa. Quan administracio confirma una transferencia, el SIF ha de registrar nomes el moviment economic a `payment_transaction` i la seva assignacio a `payment_allocation`, mantenint intacte el registre fiscal i el hash chain.

Impacte:
La idempotencia queda centralitzada abans de tocar la intranet real: si hi ha referencia bancaria s'usa `TRANSFERENCIA|REF:{REFERENCIA_BANCARIA}`; si no, s'usa `TRANSFERENCIA|FACT:{NUM_FACT}|DATA:{DATA_PAG}|IMPORT:{IMPORT}|BANC:{BANC}`. L'activacio operativa queda pendent de PHP/MySQL de test, pantalla real de `Passar pagaments` i prova `SIF-PAY-001`.

## 2026-06-10 - Fase 11 transferencies manuals: circuit CLI per factura SIF existent

Decisio:
Afegir `ManualPaymentInvoiceRepository`, `ManualPaymentService` i els scripts `sif/scripts/preflight-manual-payment.php`, `sif/scripts/preview-manual-payment.php` i `sif/scripts/process-manual-payment.php`. El circuit localitza una factura SIF existent per `UUID_FACTURA` o `NUM_VISIBLE`, construeix el payload manual amb `ManualPaymentPayloadBuilder` i executa `PaymentService::registerPayment()`.

Motiu:
El cas `Passar pagaments -> factura existent` ja tenia el contracte de payload, però faltava una eina segura de preproduccio per provar-lo sense tocar la pantalla real. Acceptar `NUM_VISIBLE` evita obligar administracio a treballar amb UUIDs, i mantenir-ho en `registerPayment()` garanteix que no es crea cap registre fiscal nou.

Impacte:
El flux queda preparat amb preflight nomes SIF, preview dry-run i processador CLI no productiu. No depen de Redsys ni legacy, no construeix `InvoiceService`, no crida `issueInvoice()` i no fa sync legacy. L'activacio operativa continua pendent de PHP/MySQL de test i prova `SIF-PAY-001`.

## 2026-06-06 - Fase 11 transferencies manuals: `issueInvoice(payment)` preparat per curs sense factura prèvia

Decisio:
Afegir `ManualCourseInvoicePayloadBuilder` per transformar el subcas antic `efact == 0` de curs/inscripcio normal en un payload `issueInvoice(payment)`. El builder rep snapshot legacy d'inscripcio + curs, import/data/referencia/banc validats per administracio i genera factura SIF amb `source_channel = INTRANET` i cobrament inicial dins el bloc `payment`.

Motiu:
Quan una transferencia crea l'obligacio fiscal i encara no hi ha factura SIF, no s'ha de crear una factura historica a `web.factures` ni assignar numeracio fora del SIF. La factura, linia, registre fiscal, hash chain, cua AEAT i moviment economic inicial han de quedar dins una sola operacio idempotent `issueInvoice(payment)`.

Impacte:
La idempotencia fiscal del curs manual queda separada de Redsys: amb referencia s'usa `TRANSFERENCIA|CURS|IDPAG:{IDPAG}|REF:{REFERENCIA_BANCARIA}`; sense referencia, `TRANSFERENCIA|CURS|IDPAG:{IDPAG}|DATA:{DATA_PAG}|IMPORT:{IMPORT}|BANC:{BANC}`. La prova d'integracio prepara la verificacio de `payment_transaction.PROVIDER_REF`, `REFERENCIA_BANCARIA` i `IDPAG`, però l'execucio real continua pendent de PHP/MySQL de test i pantalla real `Passar pagaments`.

## 2026-06-06 - Fase 11 transferencies manuals: orquestrador de curs manual preparat

Decisio:
Afegir `ManualCourseInvoiceService` per orquestrar el subcas de curs normal validat manualment a `Passar pagaments`: rep `IDPAG` i dades del cobrament, carrega snapshot legacy de `inscripcions`/`curs`, construeix payload manual amb `ManualCourseInvoicePayloadBuilder` i crida `InvoiceService::issueInvoice()`.

Motiu:
El builder de payload resol la forma fiscal, però cal una frontera de servei que uneixi lectura legacy i emissio SIF sense recuperar el patró antic d'`efectuarPagament()`, que calculava numeracio i escrivia a `web.factures`. Aquesta peça permet provar el flux de curs manual en preproduccio abans de tocar l'endpoint/pantalla real.

Impacte:
El servei retorna `legacy_sync` com a metadades per a una sincronitzacio posterior i explicita, però no escriu a legacy. El test cobreix reintent idempotent, preservacio de `IDPAG`, `PROVIDER_REF` i referencia bancaria, i rebuig d'`IDPAG` invalid abans de consultar la BD antiga. L'execucio real continua pendent de PHP/MySQL de test.

## 2026-06-06 - Fase 11 transferencies manuals: preview de curs manual preparada

Decisio:
Crear `sif/scripts/preview-manual-course.php` com a dry-run per construir el payload `issueInvoice(payment)` d'un curs manual validat a `Passar pagaments` sense emetre factura. El script rep `IDPAG`, import, data de moviment i opcionalment referencia, banc, notes i usuari.

Motiu:
Abans de processar una transferencia manual real cal poder revisar receptor, NIF, linia, import, idempotencia, relacions i bloc `payment` sense generar registre fiscal, hash chain, cua AEAT ni moviment economic.

Impacte:
El flux manual de curs queda preparat amb una comprovacio prèvia equivalent a la preview Redsys: CLI-only, rebutja `SIF_ENV=production`, connecta nomes a legacy, construeix payload i retorna JSON amb `dry_run=true`. L'execucio real continua pendent de PHP/MySQL de test i dades de preproduccio.

## 2026-06-06 - Fase 11 transferencies manuals: processador manual de curs preparat

Decisio:
Crear `sif/scripts/process-manual-course.php` com a eina CLI de preproduccio per executar el flux de curs manual: rep `IDPAG`, import, data de moviment, referencia/banc/notes/usuari opcionals i crida `ManualCourseInvoiceService`.

Motiu:
Despres de la preview cal una eina controlada per fer la prova real `SIF-PAY-001` sense tocar encara la pantalla de `Passar pagaments`. Aquesta eina permet emetre al SIF amb `issueInvoice(payment)` i revisar idempotencia abans de qualsevol integracio d'intranet.

Impacte:
El script rebutja `SIF_ENV=production`, construeix serveis SIF sense Composer, no depen de Redsys i exposa `legacy_sync_executed`. La sincronitzacio legacy nomes s'executa si es passa `--sync-legacy` i el resultat SIF es `ok=true`; per defecte no escriu a la BD antiga.

## 2026-06-06 - Fase 11 transferencies manuals: preflight manual de curs preparat

Decisio:
Crear `sif/scripts/preflight-manual-course.php` com a comprovacio de nomes lectura abans d'executar la preview o el processador manual de curs.

Motiu:
El flux manual de curs no necessita clau Redsys ni taula de notificacions Redsys, pero si necessita BD SIF preparada, BD legacy configurada, taules fiscals/economiques minimes, taules `inscripcions` i `curs`, i seed de `fiscal_chain_state`.

Impacte:
El preflight manual separa readiness de Redsys i readiness de `Passar pagaments`. Rebutja produccio, retorna JSON amb `checks`, `failed` i `errors`, no construeix cap servei d'emissio i no crea factures ni pagaments. L'execucio real continua pendent de PHP/MySQL de test.

## 2026-06-07 - Fase 11 packs: snapshot i payload fiscal preparats

Decisio:
Afegir `LegacyPackSnapshotRepository` i `LegacyPackInvoicePayloadBuilder` com a primer tall de packs, sense scripts ni endpoints encara. El snapshot carrega inscripcions `TIPUS_INSC = 'P'` per `IDPAG`, detecta `PACK|{ID_PACK}` a `OBSERVACIONS`, consulta `info_pack` i emparella cada inscripcio amb el seu curs. El payload declara `source_type = PACK`, crea una linia per curs i conserva relacions `PACK` i `INSCRIPCIO`.

Motiu:
Els packs son el primer canal especial perquè afegeixen diverses linies sense canviar encara receptor ni visibilitat. Separar snapshot i builder permet validar fiscalment imports, descompte i relacions abans d'afegir preview/processador o tocar callbacks.

Impacte:
La idempotencia Redsys queda preparada per `REDSYS|PACK|IDPAG:{IDPAG}|ORDER:{DS_ORDER}` sense trencar el cas de curs normal, que continua usant `CURS` per defecte. El descompte del pack normal queda congelat a la segona linia amb `DESC_ORIGEN = PACK`, `DESC_MODE = PERCENT`, `DESC_PCT = 25.00` i `DESC_IMPORT`; si el snapshot aporta imports fiscals explicits, es respecten. L'execucio real continua pendent de PHP/MySQL de test i dades legacy de preproduccio.

## 2026-06-07 - Fase 11 packs: circuit Redsys manual de preproduccio

Decisio:
Afegir `RedsysPackInvoiceService` i els scripts `sif/scripts/preflight-redsys-pack.php`, `sif/scripts/preview-redsys-pack.php` i `sif/scripts/process-redsys-pack.php`. El processador rep un `DS_ORDER` ja registrat com a `VALIDATED`, carrega el pack legacy, construeix el payload fiscal `PACK`, crida `issueInvoice(payment)` i permet `--sync-legacy` nomes despres d'un resultat SIF `ok=true`.

Motiu:
Despres del snapshot/payload de pack cal una prova controlada equivalent al curs normal abans de tocar el callback automatic. El pack necessita revisar especialment les dues linies, el descompte `PACK`, `fact_rels`, `payment_transaction` i la sincronitzacio de les dues inscripcions.

Impacte:
El flux de pack queda preparat per preproduccio en quatre passos: `preflight-sif.php`, `preflight-redsys-pack.php`, `preview-redsys-pack.php DS_ORDER` i `process-redsys-pack.php DS_ORDER [--sync-legacy]`. El callback real continua sense cridar aquest servei i no s'ha activat cap endpoint automatic de pack. L'execucio real continua pendent de PHP/MySQL de test, BD legacy de test i notificacio Redsys validada.

## 2026-06-07 - Fase 11 packs: circuit manual de transferencia

Decisio:
Afegir `ManualPackInvoicePayloadBuilder`, `ManualPackInvoiceService` i els scripts `sif/scripts/preflight-manual-pack.php`, `sif/scripts/preview-manual-pack.php` i `sif/scripts/process-manual-pack.php`. El flux rep `IDPAG`, import, data de moviment i referencia/banc opcionals, carrega el pack legacy, construeix `issueInvoice(payment)` amb `source_channel = INTRANET` i permet `--sync-legacy` nomes despres d'un resultat SIF `ok=true`.

Motiu:
Els packs poden entrar per `Passar pagaments` igual que un curs normal. Cal una eina equivalent al curs manual abans d'integrar la pantalla real, pero preservant la factura multi-linia, el descompte `PACK`, les relacions `PACK`/`INSCRIPCIO` i la idempotencia separada de Redsys.

Impacte:
La idempotencia queda fixada com `TRANSFERENCIA|PACK|IDPAG:{IDPAG}|REF:{REFERENCIA_BANCARIA}` quan hi ha referencia i amb fallback per data/import/banc quan no n'hi ha. El builder exigeix que l'import manual coincideixi amb el total fiscal del pack abans de crear el cobrament inicial, evitant marcar com a cobrat un pack parcial. L'execucio real continua pendent de PHP/MySQL de test, BD legacy de test i validacio operativa de `Passar pagaments`.

## 2026-06-08 - Fase 11 grups: snapshot i payload fiscal preparats

Decisio:
Afegir `LegacyGroupSnapshotRepository` i `LegacyGroupInvoicePayloadBuilder` com a primer tall de grups. El snapshot carrega inscripcions `TIPUS_INSC = 'G'` per `IDPAG`, responsable fiscal des de `respGrups` i dades de curs per participant. El payload declara `source_type = GRUP`, crea una linia per participant, relacio `GRUP`, relacions `INSCRIPCIO` i fixa `visible_alumne = 0`.

Motiu:
Els grups son el pas posterior als packs perquè afegeixen receptor fiscal diferent i risc de privacitat. El document tancat exigeix factura única per pagament real, linia per participant i que els participants no vegin la factura completa si conte altres persones.

Impacte:
La idempotencia Redsys queda preparada per `REDSYS|GRUP|IDPAG:{IDPAG}|ORDER:{DS_ORDER}` gracies al `source_type = GRUP`. El builder no imprimeix el DNI del participant a concepte o detall i respecta imports/descomptes explicits si el snapshot els porta. El SQL final de `descomptes_grup` continua pendent de validacio abans d'activar circuits reals Redsys/manuals de grup.

## 2026-06-08 - Fase 11 regals: snapshot i payload fiscal preparats

Decisio:
Afegir `LegacyGiftSnapshotRepository` i `LegacyGiftInvoicePayloadBuilder` com a primer tall de regals. El snapshot carrega `regal` per `ID` o `CODI`, incloent comprador, curs, import, codi regal, `FACT_REL`, origen, desti i observacions. El payload declara `source_type = REGAL`, crea factura al comprador, una linia fiscal `REGAL`, relacio `REGAL` i `visible_alumne = 0`.

Motiu:
El cas de regal separa comprador fiscal i destinatari futur. La compra genera factura al comprador; el bescanvi posterior del codi crea o vincula una inscripcio sense factura nova. Cal evitar que la targeta regal comercial o l'enllac del destinatari substitueixin el PDF fiscal immutable.

Impacte:
La idempotencia base queda `LEGACY|REGAL|ID:{ID}` i la composicio Redsys queda preparada com `REDSYS|REGAL|IDPAG:NULL|ORDER:{DS_ORDER}`. El builder no crea inscripcio del destinatari ni escriu `FACT_REL`; qualsevol actualitzacio legacy queda pendent d'un servei de sincronitzacio post-SIF i de validar el SQL real de `regal`, `FACT_REL`, `ORIGEN`, `DESTI` i `CODI`.

## 2026-06-08 - Fase 11 USOC: snapshot i payload fiscal preparats

Decisio:
Afegir `LegacyUsocSnapshotRepository` i `LegacyUsocInvoicePayloadBuilder` com a primer tall d'USOC. El snapshot carrega una inscripcio per `IDPAG`, exigeix `TIPUS_DESC = 4` i `VALID_DESC = 1`, carrega el curs i congela l'import pagat per l'alumne. El builder genera dos payloads separats: `USOC_ALUMNE` per la factura de l'alumne i `USOC_ENTITAT` per la factura de l'entitat.

Motiu:
USOC no es un descompte intern simple quan hi ha dos pagadors reals. L'alumne rep factura per la part pagada i l'entitat USOC rep factura ordinaria per la diferencia assumida, vinculada internament a la inscripcio i a la factura de l'alumne. No s'han d'inventar dades fiscals de l'entitat si no estan confirmades.

Impacte:
La idempotencia de l'alumne queda preparada per `REDSYS|USOC_ALUMNE|IDPAG:{IDPAG}|ORDER:{DS_ORDER}`. La factura de l'entitat queda `INTRANET|USOC_ENTITAT|ID_INSC:{ID_INSC}|FACT_ALUMNE:{UUID_FACTURA_ALUMNE}`, requereix receptor fiscal explicit i queda pendent de cobrament fins que s'hi registri un pagament. L'activacio real continua pendent de PHP/MySQL de test, dades fiscals completes d'USOC i prova de privacitat.

## 2026-06-08 - Fase 11 codis promocionals: snapshot de descompte congelat a `factura_linia`

Decisio:
Ampliar `LegacyCourseInvoicePayloadBuilder` perquè el curs normal pugui rebre un bloc `discount` ja validat pel canal i congelar-lo dins el payload fiscal. El builder trasllada `import_base`, `discount`, `total` i camps `DESC_*` de linia: origen, mode, id de descompte temporal, codi promocional, percentatge, import, text visible i motiu intern.

Motiu:
Els codis promocionals no son un canal fiscal propi. Ecommerce/intranet validen vigencia, DNI, us i import abans del pagament; el SIF no ha de revalidar `promocions` ni recalcular el codi, pero si ha de conservar la foto fiscal que justifica el preu final.

Impacte:
La factura de curs normal pot conservar `CODI_PROMO` o `PROMOCIO_TEMPORAL` a `factura_linia` i queda immutable encara que el codi caduqui o quedi usat despres. Queden pendents el SQL final de `promocions`/`descomptes.TIPUS` 11-99, la decisio de visibilitat del codi concret al PDF i l'execucio real amb PHP/MySQL de test.

## 2026-06-08 - Fase 11 regals: circuit Redsys manual de preproduccio

Decisio:
Afegir `RedsysGiftInvoiceService` i els scripts `sif/scripts/preflight-redsys-gift.php`, `sif/scripts/preview-redsys-gift.php` i `sif/scripts/process-redsys-gift.php`. El processador rep un `DS_ORDER` ja `VALIDATED` i un regal identificat explicitament per `--gift-id=ID` o `--gift-code=CODI`.

Motiu:
Les notificacions Redsys de regal no tenen `IDPAG`, i no s'ha d'inferir el regal a partir de l'ordre TPV. Per evitar enllaços fràgils, la prova de preproduccio exigeix indicar quin registre `regal` es factura i comprova que l'import validat per Redsys coincideixi amb `regal.IMPORT`.

Impacte:
El flux de regal queda preparat per preproduccio en quatre passos: `preflight-sif.php`, `preflight-redsys-gift.php`, `preview-redsys-gift.php DS_ORDER (--gift-id=ID|--gift-code=CODI)` i `process-redsys-gift.php DS_ORDER (--gift-id=ID|--gift-code=CODI)`. En aquest tall no hi ha `--sync-legacy`, no s'actualitza `regal.FACT_REL` i no es crea cap inscripcio del destinatari; el bescanvi posterior queda pendent de validacio separada.

## 2026-06-10 - Fase 11 regals: circuit manual de `Passar pagaments`

Decisio:
Afegir `ManualGiftInvoicePayloadBuilder`, `ManualGiftInvoiceService` i els scripts `sif/scripts/preflight-manual-gift.php`, `sif/scripts/preview-manual-gift.php` i `sif/scripts/process-manual-gift.php`. El processador rep un regal identificat per `--gift-id=ID` o `--gift-code=CODI`, import, data de moviment i referencia/banc opcionals, i construeix `issueInvoice(payment)` amb `source_channel = INTRANET`.

Motiu:
La pantalla `Passar pagaments` pot localitzar regals per codi i registrar cobraments manuals. Aquest flux no ha d'editar factures antigues ni actualitzar `regal.FACT_REL` en el mateix tall: el SIF ha d'emetre la factura al comprador i registrar el cobrament de manera idempotent abans de qualsevol sincronitzacio legacy posterior.

Impacte:
El regal manual queda preparat per preproduccio amb preflight sense Redsys, preview dry-run i processador CLI no productiu. L'import manual ha de coincidir amb `regal.IMPORT`; no hi ha `--sync-legacy`, no s'actualitza `regal.FACT_REL` i no es crea cap inscripcio del destinatari.

## 2026-06-10 - Fase 11 USOC: circuit Redsys d'alumne de preproduccio

Decisio:
Afegir `RedsysUsocInvoiceService` i els scripts `sif/scripts/preflight-redsys-usoc.php`, `sif/scripts/preview-redsys-usoc.php` i `sif/scripts/process-redsys-usoc.php`. El processador rep un `DS_ORDER` ja `VALIDATED` i l'import assumit per USOC com a `--usoc-amount=AMOUNT`, carrega la inscripcio USOC validada (`TIPUS_DESC = 4`, `VALID_DESC = 1`) i emet nomes la factura `USOC_ALUMNE` amb cobrament Redsys inicial.

Motiu:
USOC necessita doble factura, pero la factura de l'entitat no s'ha d'emetre sense dades fiscals completes i confirmades. Separar el tall d'alumne permet provar idempotencia, relacio visible de l'alumne, descompte USOC congelat i cobrament Redsys sense inventar receptor fiscal de l'entitat.

Impacte:
El circuit queda preparat per preproduccio amb `preflight-redsys-usoc.php`, `preview-redsys-usoc.php DS_ORDER --usoc-amount=AMOUNT` i `process-redsys-usoc.php DS_ORDER --usoc-amount=AMOUNT`. El resultat retorna `entity_invoice_pending` amb `student_invoice_uuid`, import d'entitat i requisit de billing explicit; no hi ha `--sync-legacy`, no es crea `USOC_ENTITAT` en aquest tall i l'execucio real continua pendent de PHP/MySQL de test i dades fiscals completes d'USOC.

## 2026-06-12 - Fase 11 USOC: circuit d'entitat amb billing explicit

Decisio:
Afegir `UsocEntityInvoiceService` i els scripts `sif/scripts/preflight-usoc-entity.php`, `sif/scripts/preview-usoc-entity.php` i `sif/scripts/process-usoc-entity.php`. El circuit rep un JSON explicit amb `idpag`, `student_amount`, `amount`, `student_invoice_uuid` i `billing`, carrega la inscripcio USOC validada i genera el payload/factura `USOC_ENTITAT` amb `source_channel = INTRANET`.

Motiu:
La factura d'entitat USOC no pot reutilitzar dades implicites ni inventar receptor fiscal. Separar-la en un circuit propi permet validar la factura pendent de cobrament, vinculada a la factura de l'alumne, sense barrejar-la amb el cobrament Redsys ni amb cap sincronitzacio legacy automatica.

Impacte:
El processador `process-usoc-entity.php --payload-file=payload.json` rebutja produccio, no registra pagaments, no crea `payment_transaction`/`payment_allocation` i no sincronitza legacy. La factura queda `PENDING` fins que es registri un cobrament posterior per `registerPayment()`. L'execucio real continua pendent de PHP/MySQL de test, dades fiscals completes d'USOC i revisio del payload en preproduccio.

## 2026-06-12 - Fase 11 codis promocionals: snapshot explicit en Redsys curs

Decisio:
Afegir a `RedsysCourseInvoiceService` un paràmetre opcional `discountSnapshot` i permetre que `preview-redsys-course.php` i `process-redsys-course.php` rebin `--discount-file=discount.json`. El fitxer JSON representa el resultat fiscal del codi promocional o promocio temporal ja validat pel canal abans de Redsys.

Motiu:
El SIF ja sap congelar `DESC_*` a `factura_linia`, pero encara no esta tancat el SQL final de `promocions` i `descomptes.TIPUS` 11-99. Acceptar un snapshot explicit permet provar el comportament fiscal immutable sense inventar consultes ni recalcular codis dins el SIF.

Impacte:
El circuit de preproduccio pot revisar i processar un curs Redsys amb descompte promocional mitjancant `preview-redsys-course.php DS_ORDER --discount-file=discount.json` i `process-redsys-course.php DS_ORDER --discount-file=discount.json`. L'activacio real continua pendent de PHP/MySQL de test, creacio del snapshot des d'ecommerce/intranet i validacio SQL final.

## 2026-06-12 - Fase 11 codis promocionals: snapshot explicit en curs manual

Decisio:
Afegir a `ManualCourseInvoiceService` un parametre opcional `discountSnapshot` i permetre que `preview-manual-course.php` i `process-manual-course.php` rebin `--discount-file=discount.json`. El mateix JSON de snapshot fiscal es pot usar quan el descompte ja ha estat validat abans d'un cobrament manual o transferencia des de la intranet.

Motiu:
Els codis promocionals no depenen del canal de cobrament. Si el pagament entra per `Passar pagaments`, el SIF ha de congelar la mateixa foto fiscal que en Redsys: base, import descomptat, percentatge/id/codi, total final i text visible, sense recalcular ni revalidar `promocions`.

Impacte:
El circuit manual de curs pot revisar i processar un descompte promocional amb `preview-manual-course.php IDPAG AMOUNT MOVEMENT_DATE --discount-file=discount.json` i `process-manual-course.php IDPAG AMOUNT MOVEMENT_DATE --discount-file=discount.json`. L'activacio real continua pendent de PHP/MySQL de test, integracio amb el punt real de creacio del snapshot i validacio SQL final.

## 2026-06-12 - Fase 11 codis promocionals: lector compartit de `discount.json`

Decisio:
Afegir `DiscountSnapshotFileReader` com a lector compartit del fitxer `discount.json` i substituir les funcions locals duplicades dels scripts de curs Redsys/manual.

Motiu:
El contracte del snapshot de descompte ha de tenir una sola frontera tècnica abans d'arribar al builder fiscal. Això evita divergències entre preview i processador, i entre Redsys i `Passar pagaments`, sense canviar el criteri fiscal ni afegir consultes a `promocions`.

Impacte:
Els scripts de curs mantenen `--discount-file=discount.json`, pero la lectura i la validacio basica de fitxer/JSON passen per una classe compartida amb prova unitària. L'execucio real de la prova continua pendent de PHP al PATH.

## 2026-06-12 - Fase 11 devolucions manuals: `REFUND` contra factura existent

Decisio:
Afegir `ManualRefundPayloadBuilder`, `ManualRefundService` i els scripts `sif/scripts/preview-manual-refund.php` i `sif/scripts/process-manual-refund.php`. El circuit localitza una factura SIF existent per `UUID_FACTURA` o `NUM_VISIBLE` i registra una devolucio economica amb `PaymentService::registerPayment()`.

Motiu:
Les devolucions no han de modificar la factura emesa ni crear una factura nova per si mateixes. El moviment economic de retorn ha de quedar a `payment_transaction` amb `TIPUS_MOVIMENT = REFUND` i a `payment_allocation`, mantenint intactes numero fiscal, hash chain i registre fiscal. Si fiscalment cal rectificativa, aquesta es un flux separat.

Impacte:
El circuit de preproduccio pot revisar i processar devolucions amb `preview-manual-refund.php (--uuid-factura=UUID|--num-visible=NUM) AMOUNT MOVEMENT_DATE` i `process-manual-refund.php ...`. La idempotencia queda `REFUND|REF:{REFERENCIA}` o fallback per factura/data/import/banc, i `ESTAT_COBRAMENT` passa a `PARTIALLY_REFUNDED` o `REFUNDED` segons l'import retornat. L'execucio real continua pendent de PHP/MySQL de test i validacio operativa de `Passar pagaments`.

## 2026-06-12 - Fase 11 compensacio/saldo: `credit_balance` i `COMPENSATION`

Decisio:
Afegir `CreditBalancePayloadBuilder`, `CreditBalanceRepository`, `CreditBalanceService` i els scripts `sif/scripts/preview-credit-balance.php`, `process-credit-balance.php`, `preview-credit-compensation.php` i `process-credit-compensation.php`. El circuit separa crear saldo a `credit_balance` d'aplicar-lo posteriorment a una factura SIF existent.

Motiu:
El saldo no es una rebaixa silenciosa ni una edicio d'una factura emesa. Quan neix un saldo, queda com a dret economic del titular; quan s'utilitza, s'ha de registrar com a moviment economic `COMPENSATION` amb metode `COMPENSACIO`, assignat a factura i sense crear un nou registre fiscal.

Impacte:
La compensacio bloqueja saldo i factura dins la mateixa transaccio, rebutja imports superiors al saldo disponible o al pendent de factura, crea `payment_transaction`/`payment_allocation` amb `CREDIT_COMPENSATION` i resta `IMPORT_DISPONIBLE` nomes en la primera execucio idempotent. Si el saldo queda a zero passa a `USED`; els reintents reutilitzen el mateix `uuid_payment`. L'execucio real continua pendent de PHP/MySQL de test.

## 2026-06-12 - Fase 11 pagaments fraccionats manuals: fraccions com `registerPayment()`

Decisio:
Afegir `ManualInstallmentPaymentPayloadBuilder`, `ManualInstallmentPaymentService` i els scripts `sif/scripts/preview-manual-installment.php` i `process-manual-installment.php`. El circuit registra cada fraccio manual contra una factura SIF existent com un moviment economic propi.

Motiu:
Una factura fraccionada no s'ha de duplicar per cada cobrament. El total fiscal queda a la factura emesa i cada fraccio posterior ha de quedar a `payment_transaction` i `payment_allocation`, amb recalcul de l'estat de cobrament i sense crear nous registres fiscals.

Impacte:
La idempotencia queda `MANUAL|FRACCIO|ID_INSC:{ID_INSC}|DATA:{DATA}|IMPORT:{IMPORT}|USUARI:{USUARI}`. El moviment usa `method = MANUAL`, `source_channel = INTRANET` i assignacio `INSTALLMENT_PAYMENT`; dues fraccions successives poden portar una factura de `PARTIAL` a `PAID`, i el reintent d'una mateixa fraccio reutilitza el `uuid_payment`. L'execucio real continua pendent de PHP/MySQL de test i integracio amb pantalla/URL final.

## 2026-06-12 - Fase 11 rectificatives manuals: factura serie `R`

Decisio:
Afegir `ManualRectificationPayloadBuilder`, `RectificationRepository`, `ManualRectificationService` i els scripts `sif/scripts/preview-manual-rectification.php` i `process-manual-rectification.php`. El circuit crea una factura rectificativa SIF nova contra una factura SIF existent.

Motiu:
Una factura emesa no es corregeix modificant receptor, concepte o import. La rectificativa ha d'entrar a la hash chain com una factura nova serie `R`, conservar un vincle directe amb la factura rectificada i deixar motiu/mode estructurats per auditoria i revisio fiscal.

Impacte:
El payload de rectificativa usa `series = R`, `type = R1`, receptor copiat de l'original, linia/totals amb import positiu o negatiu, relacio `RECTIFIES` i idempotencia per factura/mode/motiu/import o referencia explicita. El processador insereix `factura_rectificacio`, marca l'original com `RECTIFIED`, no registra pagament i no sincronitza legacy en aquest tall. L'execucio real continua pendent de PHP/MySQL de test i validacio fiscal puntual abans de produccio.

## 2026-06-12 - Fase 11 factura manual: circuit CLI `issueInvoice()`

Decisio:
Afegir `ManualInvoicePayloadBuilder`, `ManualInvoiceService` i els scripts `sif/scripts/preview-manual-invoice.php` i `process-manual-invoice.php`. El circuit normalitza factures manuals iniciades per intranet i les envia a `InvoiceService::issueInvoice()`.

Motiu:
La factura manual no pot inserir-se directament a `web.factures` ni saltar-se numeracio, hash chain, cua AEAT o registre fiscal. Ha de tenir el mateix contracte que qualsevol factura SIF: snapshot fiscal, linies estructurades, usuari intern, idempotencia i, si neix cobrada, bloc `payment` dins la mateixa operacio fiscal.

Impacte:
El payload queda amb `source_channel = INTRANET`, `source_type = MANUAL`, `series = A`, `type = F1`, usuari intern obligatori i idempotencia per referencia o fallback `INTRANET|MANUAL|USUARI:{USUARI}|DATA:{DATA}|HASH:{HASH}`. El processador rebutja produccio, no sincronitza legacy i no crida `registerPayment()` directament; el pagament inicial, quan existeix, es registra via `issueInvoice(payment)`. L'execucio real continua pendent de PHP/MySQL de test, pantalla final, permisos, correus/enllac segur i evidencies de preproduccio.

## 2026-06-12 - Fase 11 migracio historica: `NO_VERIFACTU`

Decisio:
Afegir `HistoricalInvoicePayloadBuilder`, `HistoricalInvoiceMigrationRepository`, `HistoricalInvoiceMigrationService` i els scripts `sif/scripts/preview-historical-invoice-migration.php` i `process-historical-invoice-migration.php`. El circuit importa factures historiques a les taules de consulta SIF amb marca `NO_VERIFACTU`.

Motiu:
Les factures historiques han de poder consultar-se des del SIF i relacionar-se amb inscripcions, pagaments o rectificatives futures, pero no es poden convertir retroactivament en registres VERI*FACTU. Per tant, la migracio conserva numero visible, import, receptor, linies i relacions, pero no crea hash chain, registre fiscal ni cua AEAT.

Impacte:
La importacio usa `ESTAT_FACTURA = HISTORICAL`, `ESTAT_AEAT = NO_VERIFACTU`, `SOURCE_CHANNEL = MIGRACIO`, relacio `HISTORIC_LINK` i document antic opcional amb hash i estat `ARCHIVED`. El repositori no toca `factura_registres`, `fiscal_queue`, `fiscal_sequence` ni `fiscal_chain_state`. L'execucio real continua pendent de PHP/MySQL de test, informe agregat de control, validacio de totals per any/serie i criteri final de cutover de numeracio productiva.

## 2026-06-12 - Verificacio final dels fluxos fiscals especials

Decisio:
Mantenir l'estat dels fluxos fiscals especials com a `IMPLEMENTACIO TECNICA PREPARADA` fins que es puguin executar el runner PHP i les proves amb BD SIF/legacy de test.

Motiu:
La passada final ha pogut verificar estructura, fitxers, absencia de whitespace final i absencia de crides indegudes en scripts critics, pero no pot demostrar execucio de tests perque `php` no esta instal.lat o no esta disponible al PATH de l'entorn.

Impacte:
Els fluxos de compensacio/saldo, pagaments fraccionats, rectificatives, devolucions, baixes/canvis de curs, factura manual i migracio historica queden preparats per preproduccio, no per activacio productiva directa. El desbloqueig operatiu requereix executar `php sif/tests/run-tests.php`, preflights i previews/processadors amb dades de test.

## 2026-06-14 - Inventari documental dels fluxos fiscals especials

Decisio:
Actualitzar `04-fluxos-facturacio.md` i `11-inventari-canvis-pendents.md` perquè deixin clar que els fluxos fiscals especials ja estan tancats a nivell de criteri i preparats a nivell de circuit tecnic, tot i que encara no estan executats en preproduccio.

Motiu:
El codi i el pla tecnic ja diferenciaven compensacio/saldo, pagaments fraccionats, rectificatives, devolucions, baixes, canvis de curs, factura manual i migracio historica, pero l'inventari encara podia llegir-se com si el criteri estigues obert. Cal separar "pendent de criteri" de "pendent d'execucio amb PHP/MySQL de test".

Impacte:
El checklist marca `11-inventari-canvis-pendents.md` com al dia per aquests fluxos. La posada en marxa continua bloquejada fins que es puguin executar proves, preflights, previews/processadors i evidencies reals de preproduccio.

## 2026-06-14 - Fase 11 grups: circuits Redsys i manual de preproduccio

Decisio:
Afegir els orquestradors i scripts de grup: `RedsysGroupInvoiceService`, `ManualGroupInvoicePayloadBuilder`, `ManualGroupInvoiceService`, `preflight-redsys-group.php`, `preview-redsys-group.php`, `process-redsys-group.php`, `preflight-manual-group.php`, `preview-manual-group.php` i `process-manual-group.php`.

Motiu:
El snapshot i payload de grup ja estaven preparats, pero faltava el circuit complet que consumeix una notificacio Redsys `VALIDATED` o una transferencia validada a `Passar pagaments`. El cas de grup necessita garantir receptor `respGrups`, una linia per participant, relacions no visibles a alumne i sync legacy nomes posterior a l'exit SIF.

Impacte:
El grup queda en estat `IMPLEMENTACIO TECNICA PREPARADA`. Encara no queda activat per produccio: cal executar PHP/MySQL de test, revisar `VISIBLE_ALUMNE = 0`, provar reintents idempotents, validar `--sync-legacy` i incorporar el SQL final de `descomptes_grup` abans d'activacio real.

## 2026-06-14 - Fase 11 reclamacio/morositat: cobrament sense factura nova

Decisio:
Afegir `ClaimPaymentPayloadBuilder`, `ClaimPaymentService`, `preflight-claim-payment.php`, `preview-claim-payment.php` i `process-claim-payment.php` per registrar cobraments derivats de reclamacio/morositat sobre una factura SIF existent.

Motiu:
Una reclamacio no rectifica la factura ni genera factura nova. Si el client paga despres de la reclamacio, l'efecte correcte es economic: `registerPayment()` amb `payment_allocation` `CLAIM_PAYMENT`, conservant la factura original intacta.

Impacte:
El flux de morositat/reclamacio passa de `PARCIAL` a `IMPLEMENTACIO TECNICA PREPARADA` a nivell SIF. Queden pendents pantalla, URL controlada de pagament, correus/plantilles de reclamacio, permisos i execucio amb PHP/MySQL de test.

## 2026-06-14 - Go/no-go ampliat per circuits fiscals preparats

Decisio:
Ampliar `sif/scripts/go-no-go-preproduction.php` perquè comprovi tambe els circuits de `credit_balance`, devolucio manual, Redsys USOC, USOC entitat, grup Redsys, grup manual i reclamacio/morositat, a mes de la taula legacy `respGrups`.

Motiu:
Alguns fluxos ja estaven implementats o preparats pero no quedaven bloquejats pel paquet go/no-go. La decisio de preproduccio ha de detectar si falta una peça de circuit abans de provar casos fiscals reals.

Impacte:
La bateria go/no-go continua sent de nomes lectura i no crea factures ni pagaments. El resultat `GO` exigira que aquests circuits estiguin presents i que l'entorn/BD compleixi els prerequisits minims abans d'un pilot controlat.

## 2026-06-18 - Xat 3: rectificativa, anul·lacio AEAT i subsanacio son fluxos diferents

Decisio:
Substituir el concepte generic antic d'`anul·lar factura` per un decisor fiscal. Segons si existeix factura SIF i segons la causa, el sistema ha de triar cancel·lacio operativa, factura rectificativa, `RegistroAnulacion`, subsanacio, nova alta correcta o incidencia bloquejant.

Motiu:
La documentacio AEAT diferencia la factura rectificativa de l'anul·lacio i la subsanacio de registres. La subsanacio nomes es valida quan la causa no exigeix factura rectificativa. Una baixa, una devolucio o una pantalla amb nom historic d'anul·lacio tampoc impliquen per si soles `RegistroAnulacion`.

Impacte:
`ManualRectificationService` continua cobrint el circuit intern preparat de rectificatives, pero no es considera implementacio de `RegistroAnulacion` ni de subsanacio. Cal crear registres immutables d'anul·lacio/subsanacio, encadenament i huella AEAT, camps `Subsanacion`, `RechazoPrevio` i `SinRegistroPrevio`, cua/resposta AEAT i proves XML/XSD abans de donar el bloc per tancat tecnicament.

## 2026-06-19 - `DS_ORDER` es resol amb una intencio de pagament creada al servidor

Decisio:
Crear `redsys_payment_intent` abans de redirigir a Redsys i usar `DS_ORDER` com a clau unica per recuperar `IDPAG`, tipus/origen, import, divisa, terminal i snapshot fiscal. El callback no pot confiar en `IDPAG` ni en imports rebuts per query string. `redsys_payment_intent`, `redsys_notifications` i `payment_transaction` representen respectivament el context previ al TPV, la notificacio rebuda i el moviment economic confirmat.

Motiu:
La signatura Redsys valida les dades del TPV, pero el vincle amb l'origen funcional ha de quedar creat al servidor abans del pagament. Sense aquest mapa, el callback actual depen d'un `IDPAG` extern i no pot seleccionar de manera segura l'orquestrador de curs, pack, grup, regal o USOC.

Impacte:
La migracio SQL i el contracte documental queden preparats. Un `DS_ORDER` repetit nomes es idempotent si coincideixen import, resposta, signatura i intencio; qualsevol discrepancia es una incidencia bloquejant. Encara cal implementar repositori/servei, integrar els punts de creacio de Redsys, connectar el callback als orquestradors i executar les proves amb PHP/MySQL.

## 2026-09-22 - Fixar `main` com a inventari provisional i no com a base validada

Decisió:
Prendre el commit `e71958b` només com a fotografia provisional del material
recopilat. Abans de desenvolupar més cal resoldre els conflictes versionats,
reconciliar la branca UML encara divergent, regenerar el catàleg i els hashes,
reexecutar lint/proves/migracions sobre el `HEAD` actual i decidir el tractament
de les còpies `codi-drive` amb possibles dades personals.

Motiu:
El volum incorporat és substancial, però les evidències verdes són anteriors a
81 canvis de runtime/proves/SQL. UC-77 trenca el contracte de 21 apartats, les
142 fitxes acumulen 1.874 hashes desactualitzats, `ConnectionFactoryTest.php`
conté marcadors de conflicte i el commit d'arxius actuals ha incorporat 589 PDF
entre 3.356 fitxers de snapshots.

Impacte:
No s'ha de confondre presència de codi, UML o snapshots amb validació del
producte. Queden bloquejats nous commits amplis, publicació de
`intranet-collaboradors` i qualsevol `GO` fins a netejar la base, revisar dades,
obtenir una suite actual reproduïble i tornar a establir traçabilitat coherent.

## 2026-09-22 - Retirar artefactes PDF i rutes de certificat del `HEAD`

Decisió:
Eliminar els 589 PDF versionats i els 476 fitxers amb `certificat` a la ruta,
amb un total de 1.065 fitxers sense solapament. No incloure en aquesta retirada
la còpia local no versionada `intranet-collaboradors`.

Motiu:
Els artefactes no són necessaris per compilar el SIF i poden contenir dades o
evidències que requereixen una política de custòdia diferent del repositori de
codi.

Impacte:
Les eliminacions queden preparades a l'índex mitjançant `git rm`, sense commit
ni push. Els objectes continuen a l'historial Git; qualsevol purga de
l'historial remot requereix una decisió separada perquè reescriu commits i
afecta totes les còpies del repositori.

## 2026-06-20 - Contracte executable i operacio del circuit asincron Redsys
## 2026-06-19 - Els callbacks Redsys es processen amb una cua asincrona propia

Decisio:
El callback bloqueja `redsys_payment_intent`, compara import/divisa/terminal, persisteix `redsys_notifications` i crea un unic job dins una transaccio curta. El worker reclama amb `FOR UPDATE`, processa exclusivament el snapshot congelat i persisteix `PROCESSED`, `RETRY` o `INCIDENT`.

Motiu:
La resposta a Redsys no pot dependre de facturacio ni de consultes legacy. Un duplicat nomes es coherent si import, resposta, divisa, terminal, versio i hash coincideixen; una contradiccio retorna `409` i obre incidencia.

Impacte:
Queden implementats `CURS`, `PACK`, `GRUP`, `REGAL` i `USOC_ALUMNE`, worker CLI finit i preflight de nomes lectura. REGAL usa ID numeric congelat, USOC conserva `entity_amount` i la sincronitzacio legacy automatica continua exclosa. L'activacio productiva segueix sotmesa al go/no-go de preproduccio.

## 2026-09-23 - Separar DTO de pantalla i payload fiscal SIF

Decisio:
Els endpoints interns no acceptaran directament el payload fiscal complet des del navegador. La UI envia un DTO limitat; el servidor autentica, autoritza, valida i deriva actor, canal, serie, tipus de moviment, assignacions i relacions abans de cridar el servei SIF.

Motiu:
Exposar camps interns permetria manipular identitat, accio fiscal, receptor copiat o relacions. A mes, reenviar totes les dades durant `confirm` permetria canviar l'operacio despres del preview.

Impacte:
`15-contractes-api-pantalles-internes.md` fixa DTO, mapatges, errors i proves. `confirm` nomes rep el token de preview i la confirmacio; el servidor recupera la instantania congelada, revalida estat i aplica idempotencia. Els endpoints de baix nivell continuen fora de l'abast directe del navegador.


## 2026-09-23 - Correlació AEAT i idempotència de correccions

Decisió:
Una referència fiscal reutilitzada ha de coincidir amb la factura i el
contingut original de la petició. Les respostes AEAT es correlacionen per
emissor, número/data, tipus d'operació i marques de correcció. Un duplicat
requereix revisió i no es converteix automàticament en acceptació.

Motiu:
La regressió ha reproduït la reutilització incorrecta d'una anul·lació
d'una altra factura per una comprovació situada al mètode equivocat.
La mateixa identitat fiscal també pot tenir alta, subsanacions i anul·lació;
comprovar només número/data és insuficient.

Impacte:
Corregits FiscalRecordRepository i ResponseParser, amb proves executables.
La huella oficial queda al snapshot AEAT; el digest HASH_FACT continua
essent intern. El transport candidat segueix limitat a proves externes i
la declaració no es fa signable amb evidències sintètiques.
El preflight usa les dependències reals de cURL/mTLS i valida el certificat
localment sense afirmar confiança AEAT, revocació o representació.


Validació d'aquesta decisió:
363 proves de regressió correctes, cap fallada, en una BD de revisió separada.
El manifest local 2026-09-23-aeat-review-source-manifest.json identifica els
fitxers verificats; cap hash ha canviat durant l'execució final.
El preflight bloquejat per dependències/configuració reals és un resultat
esperat i no es reetiqueta com a preparació per producció.


## 2026-09-23 - Preview fiscal consultiu i confirmació revalidada

Decisió:
Preview i confirmació CLI comparteixen parser i validació de transicions.
El preview oficial ha de validar XML/XSD sense cap INSERT/UPDATE. Hora,
ordre i huella proposats són provisionals i la confirmació els regenera
sota el bloqueig transaccional, després de comprovar idempotència i estat.
No es tracta del token de confirmació de la futura UI.

Motiu:
Els CLI antics no admetien corrected_fields ni totes les variants d'anul·lació
i el preview podia acceptar operacions que el servei rebutjava. L'àlies de
subsanació SIN_REGISTRO_PREVIO ha d'exigir rebuig previ com RECHAZO_PREVIO.

Impacte:
Afegits parser i validador compartits i proves que llancen els processos CLI
reals. El contingut JSON, no la ruta del fitxer, determina la petició idempotent.
Les columnes de resum AEAT de la cua es poblen des de la resposta; el registre
conserva el detall complet. cURL local activat, certificat real encara pendent.

Validació final:
371 proves de regressió correctes i cap fallada. No hi ha canvis de hashes
de codi durant la prova. El preflight confirma cURL actiu i manté el bloqueig
per certificat usable i directori privat no configurats; no hi ha enviament AEAT.

## 2026-09-24 — Verificació executable de la integritat AEAT

Decisió: bloquejar XmlCodec si falta un recurs del manifest o no coincideix
el seu SHA-256; normalitzar els recursos locals a UTF-8 sense BOM i LF.
Afegir un verificador de només lectura dels intents desats, amb estats
RESPONSE_RECORDED, INCOMPLETE, FAILED_ATTEMPT i INVALID. Només el primer
amb integritat correcta retorna codi de sortida zero.
Motiu: un manifest merament informatiu no detectava alteracions abans de
validar XML; la presència de fitxers tampoc acreditava un intent complet.
Límit: els hashes no autentiquen una substitució conjunta de fitxers i manifest,
ni constitueixen WORM o evidència d'acceptació AEAT. No hi ha enviaments externs.

Verificació final 2026-09-24: **374 passed, 0 failed** a la BD aïllada
sif_test_aeat_review_20260923; cap canvi dels hashes de codi durant la regressió.
Logs locals a sif/var/evidence/2026-09-24-aeat-integrity-regression.log,
2026-09-24-aeat-integrity-preflight.json i
2026-09-24-aeat-integrity-source-manifest.json. Les 26 proves específiques
consten a 2026-09-23-aeat-integrity-tests.log. Cap enviament AEAT ni commit/push.

## 2026-09-24 — Espera persistent després d'un intent fallit

Decisió: renovar NEXT_SEND_AT a 60 segons des del final quan el transport
llança una excepció o retorna un temps d'espera invàlid, abans de propagar
l'error al processador de retries. Mantenir també l'espera preventiva inicial.
Motiu: comptar únicament des de l'inici consumia part de l'espera durant la
petició fallida. El límit global ha de continuar actiu després d'un reinici.
Validació: 27 proves específiques correctes; timeout i espera invàlida
coberts amb transport sintètic i MySQL aïllat. No s'ha enviat res a AEAT.
Límit: una terminació abrupta no executa el catch; conserva el termini
preventiu i necessita la recuperació explícita del lock antic.

## 2026-09-24 — Respectar la marca de revisió de la resposta

Decisió: propagar requires_review des de la resposta al resultat del processador
i consultar-la al worker, inclosa duplicate=true, encara que l'estat sigui ACCEPTED.
Motiu: el parser podia marcar revisió, però el worker només examinava l'estat fiscal.
La incidència AEAT_REVIEW conserva la necessitat d'actuació sense canviar l'estat
retornat ni reenviar una resposta ja processada. No resol la conciliació del duplicat.
Validació: 28 proves específiques correctes amb transport sintètic i BD aïllada;
cap enviament extern. Lint dels tres fitxers PHP correcte.

## 2026-09-24 — Verificació de concurrència i límit després de recuperació

Decisió: conservar el comportament actual del worker i cobrir-lo amb proves
sobre dues connexions MySQL independents. El lock global precedeix qualsevol
recuperació; els intents consumits no es reinicien en recuperar un lock antic.
La recuperació amb pressupost esgotat bloqueja la cadena i obre una incidència,
sense reenviar ni passar al registre següent. Repetir el cicle no duplica la incidència.
Validació: 30 proves específiques correctes amb transport sintètic, BD aïllada
i cap enviament AEAT. No acredita recuperació del servidor davant una caiguda real.

## 2026-09-24 — Evidència vigent de la infraestructura local

Decisió:
Donar per validat l'entorn local de proves amb PHP 8.4.25/MySQL 8.4.10 i el conjunt actual de deu migracions, basant-se en instal·lació buida, reexecució, lint de 328 PHP i suite completa de 378 proves sense fallades. Conservar els logs i el manifest de fonts a sif/var/evidence/2026-09-24-infra-*.

Motiu:
Les execucions anteriors no cobrien tots els canvis incorporats posteriorment. La comprovació del 24 de setembre cobreix el codi actual, inclosos els controls d'infraestructura i les darreres proves AEAT; no hi ha hagut canvis de fonts durant la validació.

Impacte:
El preflight local és satisfactori. El go/no-go continua NO-GO per manca de clau Redsys i de les quatre taules legacy requerides. Un GO del script només té abast technical_preflight_only i production_authorized=false; no substitueix qualificació externa, restauració, permisos ni portes G1..G7. No cal canviar l'estat global ni activar cap canal real.


## 2026-09-25 — Continuació de revisió UML: UC-108

Reconciliades fitxa, casos d’ús, classes, seqüència i activitats del tastet amb les decisions DEC-108 ja acordades. Corregida la dependència UC-125 sobre alta directa al butlletí. L’auditoria del lot 01, apartat 6, conserva troballes i pendents concrets; correccions històriques UC-108/110/125 ja incorporades identificades. Cap decisió nova de negoci, canvi de PHP ni prova funcional. UC-108 continua obert pels detalls identificats; no es dona per completada la revisió dels 142 casos.


## 2026-09-25 — DEC-108-06: tastets fora del SIF

**DEC-108-06 ACORDADA (25/09/2026):** per decisió de la usuària, els tastets es gestionen només al web, la intranet i el campus. No es crea cap operació SIF `commercial_operation` / `NON_BILLABLE` / `FREE_SAMPLE` per la sol·licitud gratuïta. Aquesta exclusió no afecta una compra posterior de pagament, que tindrà el seu cas propi.

Font: resposta explícita «només a la web intranet i campus». Actualitzada la documentació UML integrada i l’auditoria del lot 01; cap canvi de codi ni de dades.


### 25/09/2026 — Desbloqueig d’un sol ús, DEC-108-03e

**DEC-108-03e ACORDADA (25/09/2026):** cada desbloqueig de secretaria/suport autoritza una única nova inscripció de la mateixa persona al mateix tastet després de caducar l’accés. Un cop utilitzat, repetir el tastet després d’una nova caducitat requereix una nova autorització. Els reintents de la mateixa petició no són noves inscripcions. DEC-108-03f confirma que el desbloqueig no caduca abans d’utilitzar-lo.

Font: confirmació explícita de la usuària a la proposta d’una única nova inscripció. Actualitzades fitxes, activitats, seqüència i contracte de classes de disseny; criteri tècnic derivat i proves TG-108-DU1–DU4 identificats com a pendents, sense modificar PHP ni BD.


### 25/09/2026 — Confirmació del còmput d’accés (DEC-108-02b/d)

La usuària confirma que els **7 dies d’accés comencen amb l’activació efectiva al campus**, no amb l’enviament del formulari web. Es conserva la regla ja acordada: venciment set dies després a la mateixa hora de l’activació. La caducitat del desbloqueig és una qüestió separada: resolta posteriorment a DEC-108-03f, sense termini abans del primer ús. Es manté el desbloqueig d’un sol ús (DEC-108-03e).


### 25/09/2026 — Vigència del desbloqueig

**DEC-108-03f ACORDADA (25/09/2026):** el desbloqueig no té caducitat temporal mentre no s’hagi utilitzat: la persona pot enviar el formulari quan vulgui. Es manté l’ús únic per persona+tastet (DEC-108-03e) i la validació que el tastet estigui actiu. Els set dies d’accés comencen amb l’activació efectiva al campus (DEC-108-02b/d), no amb el desbloqueig ni amb l’enviament del formulari.

Font: resposta explícita «pot fer-ho quan vulgui». Decisió documental; implementació i proves no acreditades per aquesta actualització.


### 25/09/2026 — Canal de petició del desbloqueig

**DEC-108-03g ACORDADA (25/09/2026):** la persona demana el desbloqueig del tastet per correu electrònic. Secretaria/suport gestiona el desbloqueig segons DEC-108-03a; l’enviament del correu no és una nova inscripció ni activa l’accés al campus. Després del desbloqueig, és la persona qui emplena i envia el formulari web. El desbloqueig es fa des del campus (DEC-108-03h); l’adreça destinatària i el control concret del campus no s’han precisat.

Font: resposta explícita «escriu un coreu». Actualització documental; cap correu enviat ni canvi de codi.


### 25/09/2026 — Sistema de gestió del desbloqueig

**DEC-108-03h ACORDADA (25/09/2026):** secretaria o suport fa el desbloqueig des del campus, segons resposta explícita de la usuària. El canal de petició és el correu electrònic (03g). Resta identificar l’acció concreta del campus i el seu efecte sobre l’accés i la possible reinscripció web; no s’infereix una sincronització campus→web ni un nou servei automàtic. Es mantenen les regles acordades d’ús únic, absència de caducitat abans de l’ús i set dies des de l’activació efectiva.

Actualització de fitxes i diagrames; no s’ha operat al campus ni modificat PHP/BD.


### 25/09/2026 — Acció concreta al campus i coherència pendent

**DEC-108-03i ACORDADA (25/09/2026):** el desbloqueig es fa canviant la data de venciment al campus. Aquesta és l’acció concreta confirmada per la usuària. **COHERÈNCIA PENDENT:** precisar si aquest canvi renova directament l’accés existent o si encara cal el nou formulari web descrit a DEC-108-03a/e/f, i des de quin instant es calcula el nou venciment. No afirmar que canviar la data crea una autorització web ni una nova matrícula. La regla dels set dies des de l’activació efectiva es manté; no s’infereix un còmput des del primer inici de sessió. El circuit de repetició de tastet i la pròrroga per incidència de claus no s’assimilen automàticament.

Font: resposta explícita «Canvieu la data de venciment». La usuària demana agrupar les preguntes per agilitzar la definició. Actualització documental; cap acció executada al campus.


### 25/09/2026 — Renovació aclarida per la usuària

**DEC-108-03j/k/l — ACORDADES (25/09/2026), contracte vigent de renovació:** la persona demana la renovació per correu; secretaria o suport canvia la data de venciment al campus i aquest canvi és suficient per tornar a accedir amb el compte existent, **sense nou formulari web ni nova inscripció**. El venciment es fixa **set dies després del moment del canvi**, a la mateixa hora. **La mateixa persona que fa el canvi envia l’avís per correu utilitzant la plantilla de l’avís inicial d’accés.** No es crea cap operació SIF. Les regles anteriors d’autorització per tornar a enviar el formulari (03a en aquest punt, 03e/03f) i les proves de consum d’aquest permís queden **SUPERADES per aquesta aclariment**, no pendents d’implementar. La primera alta conserva set dies des de l’activació efectiva; la pròrroga per incidència de claus conserva el seu còmput específic des de la resolució, sense assimilar-la a aquesta renovació ordinària.

Font: respostes agrupades 1–3 de la usuària. La renovació queda definida documentalment; no s’ha executat cap canvi al campus, enviament ni prova funcional.


## 2026-09-25 — UC-108: decisions contrastades i revisió de codi-drive

**Decisions confirmades el 25/09/2026:** (DEC-108-03m) es pot tornar a renovar si la persona ho demana, tot i que la usuària indica que això no passa habitualment; no s’ha establert un màxim numèric ni una renovació automàtica. (DEC-108-01a) la identificació per comprovar repetició del tastet és el **DNI**, conjuntament amb el tastet. (DEC-108-07) avisos de tastets i butlletí general pertanyen a **la mateixa subscripció**; no dissenyar dues subscripcions independents per aquests dos noms. Els avisos operatius d’accés/renovació continuen independents de l’opció comercial.

Preferència expressa: revisar primer tot el codi disponible i la documentació abans de preguntar dades deduïbles. Inventari i contrast global a `00-control/revisio-codi-drive-2026-09-25/`; lectura semàntica dirigida i escaneig automàtic es distingeixen explícitament.


## 2026-10-04 — DEC-AEAT-F3-2026-10-04: F3 fora de l'abast funcional de SIF PrisMa 1.0.0

Decisio:
Associacio PrisMa declara que, segons l'operativa de facturacio coneguda a 2026-10-04, no ha emes factures `F3` i que la versio candidata 1.0.0 no ofereix el procediment AEAT `F3` de substitucio/canje de factures simplificades previament expedides i declarades. `F3` queda fora de l'abast funcional declarat. No s'afegeix al validador: el rebuig actual de `F3` es intencionat mentre aquesta decisio sigui vigent.

Motiu:
L'AEAT contempla `F3` com una tipologia diferenciada, pero PrisMa no te previst aquest procediment en els fluxos web, intranet, Redsys ni processos interns de la versio 1.0.0. Afegir el codi al validador sense modelar les factures substituides, el mapper fiscal, l'XML i les proves crearia una falsa aparenca de cobertura.

Impacte:
La documentacio no pot afirmar cobertura completa del cataleg AEAT. La candidata 1.0.0 manté `F1`, `F2` i `R1`..`R5` dins del contracte tecnic actual i `F3` explicitament fora d'abast. Qualsevol necessitat futura de `F3` exigeix nova decisio de versio, implementacio, proves, actualitzacio de la declaracio/documentacio i porta de release abans de produccio.

Control executable:
- `InvoicePayloadValidator` rebutja `F3` de forma explicita.
- `InvoiceTypeCoverageAuditService` comprova en mode read-only la distribucio de `factura.TIPUS_FACTURA`.
- `preflight-aeat-worker.php` incorpora aquest control i genera `F3_OUT_OF_DECLARED_SCOPE` si detecta algun `F3`, deixant el worker en NO-GO.
- La BD autoritativa del SIF nou s'ha de verificar amb `f3_count = 0`. Aquest control no reconstrueix per si sol la qualificacio fiscal de l'historic llegat, que no tenia classificacio F1/F2/F3; per al llegat es conserva declaracio funcional + revisio dels punts reals de generacio de factura.

Traçabilitat:
- `documentacio/01-compliment-aeat/abast-tipus-factura-aeat.md`
- `documentacio/01-compliment-aeat/documentacio-sif-aeat.md`
- `documentacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`
- `documentacio/09-evidencies/AEAT-F3/README.md`
- `sif/src/Service/InvoicePayloadValidator.php`
- `sif/src/Service/InvoiceTypeCoverageAuditService.php`
- `sif/scripts/audit-f3-scope.php`
- `sif/scripts/preflight-aeat-worker.php`

## 2026-10-09 — Auditoria i reorganització per UC com a procediment comú

**Decisió:** les auditories detallades, els canvis de codi, els UML per pàgina/apartat, les proves i les integracions es desenvolupen **al xat de cada UC**, recuperant primer tot el treball ja existent. El xat global de reorganització manté l'arbre, la política, les dependències transversals, la CI/seguretat comuna i el control de coherència. No duplicar la feina específica de cada UC en una auditoria massiva.

**Motiu:** les dependències detectades a UC-002 (dos mutadors GET i els seus consumidors) demostren que copiar fitxers sense auditar tot el flux pot trencar funcionalitat. Cal prendre decisions de trasllat després de contrastar ORIGINAL, ACTUAL PRODUCCIÓ amb evidència, DESENVOLUPAT i FINAL.

**Regla:** `original/` immutable; `sif/` ja desenvolupat, no duplicar ni moure; `codi-drive/` de contrast; traslladar únicament canvis validats a `web/`, `intranet/`, `intranet-alumne/` o `intranet-tutor/`; fitxa, UML i traçabilitat vigents a `documentacio/04-casos-us/UC-XXX/`; documentació històrica preservada. Els components compartits tenen ubicació única. Separar DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT, DESPLEGAT i PENDENT. No fusionar canvis insegurs ni assumir que main és PROD.

**Aplicació:** [protocol complet](../04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md) i [instrucció per als xats](../04-auditories/instruccio-xat-uc-2026-10-09.md). Aquesta decisió **no valida automàticament** cap UC ni modifica els xats que ja estan oberts.


## 2026-10-11 — DEC-GOV-2026-10-11-01: totes les decisions aprovades han d'estar a GitHub

**Estat: ACORDADA (instrucció explícita de la responsable, 11/10/2026).** El repositori és la memòria durable i la font de veritat del projecte. Totes les decisions aprovades (funcionals, fiscals, de dades, arquitectura, tècniques, seguretat, integracions i desplegament) s'han de registrar, versionar i connectar a UC, PR, codi, proves i evidències. ChatGPT, Work i Codex no poden dependre de converses prèvies per reconstruir-les. Una proposta sense confirmació és PENDENT; una decisió modificada es marca SUPERADA, mai s'esborra. Distingir aprovació funcional de validació fiscal, proves, integració i desplegament.

**Contracte normatiu:** [PROTOCOL-DECISIONS-2026-10-11.md](PROTOCOL-DECISIONS-2026-10-11.md). **Instrucció per Codex:** [AGENTS.md](../../AGENTS.md). **Control PR:** [.github/PULL_REQUEST_TEMPLATE.md](../../.github/PULL_REQUEST_TEMPLATE.md).

## 2026-10-11 — DEC-FRAC-2026-10-11-01..06: facturació fraccionada i cobertura econòmica

**Estat: ACORDADES com a regles de negoci, NO-GO E2E/fiscal.** Cada cobrament confirmat no cobert per factura ja emesa requereix nova cobertura fiscal segons l'obligació legal; fraccions ja facturades no bloquegen les futures. Si hi ha factura prèvia pel total, els cobraments només s'assignen. El fraccionament és possible abans i després de començar el curs; cap inici/final acadèmic genera factures fictícies ni extingeix el deute. Descomptes amb línies separades i sense duplicar import; distingir descompte d'afiliació USOC del curs personalitzat amb alumne de 10 EUR i entitat pagadora de la resta. Preservar procedència econòmica en canvis, baixes, compensacions, devolucions i rectificacions, separant devolució financera de rectificativa fiscal. Exempció art. 20.Uno.9 LIVA només quan procedeixi; requisits legals i qualificació fiscal pendents de comprovació per cas.

**Fitxa i exemples:** [DECISIONS-FRACCIONAMENT-2026-10-11.md](DECISIONS-FRACCIONAMENT-2026-10-11.md). **Desenvolupament obert:** PR [#622](https://github.com/orgmeriemprismacat-del/verifactu/pull/622) i [#631](https://github.com/orgmeriemprismacat-del/verifactu/pull/631), no fusionades ni desplegades a data d'aquest registre. Contrast amb el contracte extens dins #622 abans d'integrar-lo.


### Antecedent de les PR #622/#631 (conservat per traçabilitat)

El text següent procedeix de les propostes originals. Les decisions canòniques aplicables són DEC-FRAC-2026-10-11-01..06; aquest antecedent no les substitueix ni acredita integració, proves E2E o validació fiscal.


## 2026-10-11 - Facturació fraccionada per cobrament no cobert (DEC-FACT-FRACC-2026-10-11)

**Decisió expressa de PrisMa:** per als cursos de formació exempts de l'article 20.Uno.9 LIVA, la modalitat operativa habitual és emetre una factura per **cada cobrament confirmat que no estigui cobert** per una factura anterior. Exemple: inscripció 90 €, cobrament 50 € + cobrament 40 € = dues factures F1 de 50 € i 40 €, vinculades a la mateixa inscripció i operació comercial. Les factures de fraccions ja cobrades no bloquegen la facturació d'una fracció posterior.

**Excepció:** si la inscripció ja té una factura real emesa abans de cobrar (o altra factura vàlida que cobreix l'import), els cobraments posteriors es vinculen a aquella cobertura fiscal, sense emissió duplicada. Una part coberta i una altra no coberta d'un mateix rebut requereixen assignació mixta explícita, no una nova factura pel total del rebut.

**Morositat:** PrisMa permet fer i finalitzar el curs sense haver cobrat totes les fraccions. Quan un alumne particular d'un curs exempt no està subjecte a una obligació concreta d'emissió prèvia, el simple inici o final del curs no origina per si sol una factura pel saldo impagat; el deute queda registrat i es reclama. Les obligacions legals d'emetre factura per destinatari/cas, incloses empresa o professional, sempre prevalen sobre el criteri operatiu de facturació al cobrament.

**Descompte Alumne PrisMa:** compatible amb fraccionament. Una única operació comercial conté preu brut/descompte/net congelats; cada DS_ORDER identifica un cobrament únic pel seu import, sense recalcular o duplicar descomptes. Les factures han de tenir línies explícites de curs i descompte(s) i quadrar en cèntims. Quan hi ha més d'un pagador real (p. ex. curs personalitzat USOC), s'ha de preservar el tractament diferencial, que no equival al descompte d'afiliació USOC.

**Separació d'identitats:** UUID_OPERATION identifica una operació/contracte, UUID_INTENT+DS_ORDER cada intent bancari, UUID_PAYMENT cada moviment confirmat i UUID_FACTURA cada factura. Els camps singulars UUID_INTENT/UUID_FACTURA de commercial_operation són punters primaris històrics, no una prohibició de segones intencions/factures. La cobertura de múltiples factures s'audita per operation_line_invoice_link, factura_linia, fact_rels i payment_allocation.

**Rectificació documental anterior:** la decisió del 12/06/2026 que modelava UC-023 com registerPayment() sobre una factura ja emesa es manté **només per imports realment coberts per factura prèvia**. No s'ha d'estendre a inscripcions amb fraccions parcials encara no facturades. De la mateixa manera, UC-012 ha de poder reclamar deutes encara no facturats quan legalment és admissible, no només factures impagades.

**Aplicació:** PR #622 (UC-020/023) i PR #631 (worker UC-014), coordinades sense duplicar la política de cobertura fiscal. Els canvis i tests proposats estan només en branques DRAFT; **NO-GO** fins a integració real MySQL, validació de les PR superposades, CI satisfactòria, proves fiscals/AEAT, PRE i aprovació. No es modifica main ni PROD per aquesta decisió.

Font de desenvolupament: documentacio/01-arquitectura-i-context/DECISIO-FACTURACIO-FRACCIONADA-SIF-2026-10-11.md; documentacio/04-casos-us/UC-023/2026-10-11-auditoria-preintegracio-pr622-pr631.md.



## 2026-10-11 — DEC-INT-FRAC-2026-10-11-01: proposta d'integració revisada

**Estat: PROPOSADA; PENDENT VALIDACIÓ FISCAL.** La responsable ha autoritzat preparar les correccions amb «fes» en aquesta sessió; això no aprova desplegament ni substitueix DEC-FRAC-2026-10-11-01..06. PR [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655).

**Abast:** UC-014/020/023, cursos normals i Alumne PrisMa, saldo, worker, cobertura i atribució. Integració selectiva de #622/#628/#631, corregint compatibilitat CURS_PAYMENT/CURS, doble recompte, materialització parcial i cobrament de factura prèvia. Alternativa descartada: aplicar literalment les tres PR. El rebut mixt continua bloquejat fins a persistència atòmica; no es canvia la regla funcional que l'exigeix.

**Traçabilitat:** [auditoria integrada](../../documentacio/04-casos-us/UC-023/2026-10-11-integracio-revisada-pr622-pr628-pr631.md), que recull codi, heads, alternatives i pendents.

**Estats separats:** DOCUMENTAT en aquesta branca; IMPLEMENTAT com a proposta; PROVAT localment amb PHP 8.3 (73 proves pures, 51 fitxers amb lint); VERIFICAT només aquests contractes locals; DESPLEGAT: no. MySQL, concurrència, recuperació i PRE/AEAT pendents. NO-GO de merge/activació fins a tancar els bloquejos documentats.


## 2026-10-11 — DEC-INT-FRAC-2026-10-11-02: substituir les PR originals per #655

**Estat de decisió: ACORDADA.** Responsable: Meriem. Font: confirmació expressa «aplica doncs» després de la proposta de tancar #622/#628/#631 com a substituïdes i continuar sobre #655. Abast: organització de la integració; no canvia DEC-FRAC-2026-10-11-01..06 ni aprova criteris fiscals nous.

**Regla:** PR #622, #628 i #631 tancades sense fusionar, amb enllaç de substitució a [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655). Es preserven branques i historial. #655 és la proposta que s'ha de completar i verificar abans de valorar el merge.

**Motiu i alternativa descartada:** evitar integrar per separat versions que contenen incompatibilitats ja corregides en #655. No es descarta tot el treball: es conserven les parts seleccionades en la integració revisada.

**Traçabilitat:** [auditoria integrada](../../documentacio/04-casos-us/UC-023/2026-10-11-integracio-revisada-pr622-pr628-pr631.md); DEC-INT-FRAC-2026-10-11-01 continua PROPOSADA com a implementació tècnica pendent de verificació.

**Lliurament:** DOCUMENTAT en aquesta branca; IMPLEMENTAT el tancament de les tres PR i les referències; VERIFICAT que són closed i merged=false. Proves de codi sense canvi: 73 comprovacions pures locals i lint de 51 fitxers. CI, MySQL i persistència mixta pendents; PENDENT VALIDACIÓ FISCAL. DESPLEGAT: no. #655 continua en esborrany, NO-GO de merge/activació.


## 2026-10-11 — DEC-INT-FRAC-2026-10-11-03: completar els pendents tècnics de #655

**Estat: ACORDADA quant a l'encàrrec de desenvolupament.** Responsable: Meriem.
Font expressa: «ja pero fes el que queda pendent per fusionar 655», en aquesta
sessió, el 2026-10-11. No aprova desplegament ni valida una interpretació fiscal.
No substitueix DEC-FRAC-2026-10-11-01..06; actualitza el lliurament tècnic de
DEC-INT-FRAC-2026-10-11-01. Els pendents descrits en les entrades anteriors
corresponen a aquell moment, no a l'estat tècnic actual.

**Problema i regla:** completar la persistència atòmica d'un rebut amb imports
ja facturats i no facturats, provar el flux real normal/AP amb descompte,
concurrència, rollback i recuperació post-commit, i comprovar CI. Un sol
DS_ORDER crea un CHARGE; cada factura té assignació explícita, la part nova
emet només l'import no cobert. La nova taula és additiva i conserva els
vincles antics. La data d'una emissió nova prové de la transacció signada de
Redsys, no de l'arribada del callback. Sense data fiable es bloqueja.

**Àmbit i correccions de regressió:** UC-014/020/023, emissor de curs,
pagaments i fons; AP no fraccionat conserva preu autoritatiu. Al canal manual,
la referència sintètica diferencia els esdeveniments històrics i no oculta
DS_ORDER/referència bancària. Les claus d'idempotència antigues i fingerprints
v1 es conserven en replay. No s'activa nou fraccionament packs/grups/USOC.
Alternatives descartades: facturar tot el rebut mixt, mantenir persistència
singular, atribuir data de callback com a data bancària, retirar guards fiscals.

**Traçabilitat:** [PR #655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655),
[auditoria i evidència](../../documentacio/04-casos-us/UC-023/2026-10-11-integracio-revisada-pr622-pr628-pr631.md),
migració `2026_10_11_000003_course_receipt_invoice_allocations.sql`, runners
`run-reviewed-course-receipts-mysql.php` i `run-reviewed-course-receipts-regression-mysql.php`.

**Estats de lliurament:** DOCUMENTAT i IMPLEMENTAT en aquesta branca;
PROVAT local PHP 8.3/MySQL 8.0.46: 15 proves d'integració i 176 regressions
PASS, més 73 comprovacions pures PASS. VERIFICAT només aquest abast local;
CI requereix un run vàlid del head final. DESPLEGAT: no.
**PENDENT VALIDACIÓ FISCAL** i PRE/AEAT/hosting. No s'elimina conciliació
històrica ni els guards de rectificacions, devolucions i intencions caducades.

## 2026-10-11 — DEC-INT-FRAC-2026-10-11-04: validació alternativa per integrar #655

**Estat: ACORDADA quant a l'encàrrec d'integració ja autoritzat.**
Responsable: Meriem. Fonts: «aplica doncs» en el context de continuar cap
a la fusió de #655, «fes el que queda pendent per fusionar 655» i recordatori
«ja saps que falla actions de github». Es documenta el criteri tècnic aplicat
per l'agent a aquest encàrrec; no s'inventa una aprovació fiscal o de producció.

**Problema:** l'agent havia afegit CI verda com a NO-GO automàtic tot i que
Actions no arrenca i ja s'havia executat la via alternativa local. Aquell
bloqueig afegit a DEC-INT-FRAC-2026-10-11-03/auditoria és **SUPERAT PER
DEC-INT-FRAC-2026-10-11-04** únicament per a aquesta integració de desenvolupament.

**Criteri:** prendre l'evidència local del codi 849e25442753fc96312c6552095672e1bb96eee5
(15 integració + 176 regressions + 73 pures PASS, lint i whitespace correctes),
verificar baseline de main sense canvis, absència de revisions amb bloquejos,
i fusionar #655 pel mecanisme normal amb SHA esperat. main consta
protected=false. No s'eliminen proteccions, no es forcen refs i no es publiquen
checks verds ficticis. Si GitHub rebutja el merge per una regla, es respecta.

**Abast:** integració de desenvolupament UC-014/020/023; no canvia
DEC-FRAC-2026-10-11-01..06. Alternativa descartada: repetir indefinidament
workflows que no assignen runner, o donar les proves per executades a CI.

**Traçabilitat:** [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655),
[auditoria](../../documentacio/04-casos-us/UC-023/2026-10-11-integracio-revisada-pr622-pr628-pr631.md).
DOCUMENTAT en aquesta revisió; IMPLEMENTAT/PROVAT segons codi i evidències
de DEC-INT-FRAC-2026-10-11-03; VERIFICAT localment en l'abast indicat.
DESPLEGAT: no. **PENDENT VALIDACIÓ FISCAL**, PRE/AEAT i hosting.
La indisponibilitat d'Actions es conserva com a incidència operativa coneguda;
aquest criteri no és una excepció general per a altres integracions.

## 2026-10-12 — DEC-REDSYS-2026-10-12-01: callback autoritzat tardà i duplicat liquidat

**ACORDADA:** encàrrec explícit de Meriem del 12/10/2026, «cobrament signat tardà conservat per conciliació, estat REVIEW i cap emissió automàtica nova. Distingir-lo d’un duplicat ja liquidat. Recuperar el delta pertinent de #227».

Contracte: [callbacks caducats](../../documentacio/03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md). Primera autorització amb intenció caducada: persistir evidència signada, REVIEW i incidència idempotent sense job/CHARGE/factura automàtics. Replay idèntic d’una autorització ja acceptada conserva el job i eventual liquidació; no degradar-los per caducitat posterior. Contradiccions mantenen el rebuig. Abast: receptor canònic de tots els canals Redsys.

Motiu: conservar diners potencialment cobrats sense fiscalitzar un context caducat. Alternatives descartades: perdre evidència, emetre automàticament o tractar un duplicat liquidat com a primer cobrament tardà. Recuperació selectiva de #227 sobre main 61168923b4502aa0d4161b5900f497138e479328; no incorpora tota la PR antiga ni canvia DEC-FRAC-2026-10-11-01..06.

DOCUMENTAT/IMPLEMENTAT en branca; proves afegides, execució PHP/MySQL NO EXECUTADA en aquest entorn. DESPLEGAT: no. Conciliació i bloqueig global de nous checkouts pendents separats; no es dedueixen del receptor.

**Actualització de lliurament (12/10/2026, PR #660):** Meriem encarrega «passa els checks i fusiona». Executades 65 proves de receptor, intencions i worker PASS / 0 FAIL en PHP 8.3.6 i MySQL 8.0.46 local aïllat; lint correcte. Corregida exclusivament la comparació d’ordre de claus JSON al test. Actions UC-014 i MySQL no executa cap step; no es presenta com a CI verda. [Evidència](../../documentacio/05-proves-i-evidencies/REDSYS-CALLBACKS-CADUCATS-PR660-2026-10-12.md). GO d’integració de desenvolupament segons encàrrec; no desplegat, sense qualificació PRE/Redsys real ni autorització productiva.
## 2026-10-12 — DEC-IDEMP-2026-10-12-01: deduplicació completa i savepoints de rebuts

**Estat: ACORDADA quant a l'encàrrec tècnic.** Responsable: Meriem.
Font expressa: «Reconciliar #657: comparar totes les referències externes,
validar abans de reclamar-les i usar savepoints. Provar rollback i replay
conjuntament amb els rebuts mixtos de #655.»

**Regla:** DS_ORDER, PROVIDER_REF i BANK_REFERENCE/BANK_REF s'han de contrastar
entre claims i columnes històriques, també quan coincideix la clau idempotent.
UUID contradictoris -> 409 sense cap claim nou. La cerca és només de lectura;
la reclamació exigeix equivalència del moviment confirmat, import exacte i
totes les assignacions (factura, import, tipus). Create, reuse i afterPersist
són atòmics dins la transacció externa amb savepoints únics; un callback fallit
no es reinterpreta com una col·lisió de pagament ni deixa escriptures parcials.
Es conserven els fingerprints v1/v2 i els guards de saldo, rectificades i fraccions.

**Abast:** PaymentRepository/PaymentService, UC-002 i regressions UC-014/020/023
sobre #655 integrada; no altera DEC-FRAC-2026-10-11-01..06 ni tractament fiscal.
Alternatives descartades: prioritzar només una referència; mutar durant lookup;
importar en bloc serveis històrics o certificar tests amb dependències absents.
L'antic Uc002LedgerAtomicityTest de #657 referenciava un servei absent a les
dues branques: es retira de la candidata, conservant-lo a la història Git.
Les proves equivalents del curs usen el servei real CourseEnrollmentFundAllocationService;
el contracte genèric d'enrollment_allocations continua pendent de reconciliació específica.

**Traçabilitat:** [#657](https://github.com/orgmeriemprismacat-del/verifactu/pull/657),
[evidència](../../documentacio/04-casos-us/UC-002/2026-10-12-reconciliacio-rebuts-savepoints-pr657.md).
Baseline main 61168923b4502aa0d4161b5900f497138e479328; #655 merge
4a0e1db4b320e97880f26c7387fff7ca58b182c9.
DOCUMENTAT/IMPLEMENTAT en candidata #657; PROVAT/VERIFICAT localment amb
PHP 8.3.6 i MySQL 8.0.46: bateria dirigida de 129 proves PASS/0 FAIL.
No és la suite completa del repositori ni CI verda. DESPLEGAT: no.
L'encàrrec inicial no autoritzava fusió. Posteriorment Meriem encarrega
«fusiona amb el main»: autoritzada integració de desenvolupament, sense desplegament.


**Revalidació per fusió (12/10/2026):** main ha integrat #660, commit
3d72b711d55ee86d2cc6b12420b1fe4305487bd7. Resolució del conflicte documental
conservant DEC-REDSYS-2026-10-12-01 i aquesta decisió; cap conflicte PHP/SQL.
Reexecutades 129 proves dirigides de rebuts/pagaments i 65 de receptor/intents/worker,
totes PASS/0 FAIL amb PHP 8.3.6 i MySQL 8.0.46. Els 13 SHA-256 de #657
no canvien. [Transcript de revalidació](../../documentacio/05-proves-i-evidencies/2026-10-12-pr657-merge-revalidation.log).
11 jobs observats al head f1e909f: failure, runner_id=0, steps=[]; cap prova
executada a Actions. main consta protected=false, sense reviews/threads bloquejants.
Merge normal amb SHA esperat: no forçar main, retirar proteccions ni marcar CI fictícia.
GO d'integració de desenvolupament per l'encàrrec de Meriem i evidència local;
la capa genèrica de fons d'altres canals continua com a pendent separat.

## 2026-10-12 — DEC-INT-PACK-GRUP-2026-10-12-01: packs i grups segueixen la cobertura fiscal real

**Estat de decisió: ACORDADA.** Responsable: Meriem. Font: encàrrec explícit
«Packs i grups no apliquen tot el contracte actual de fraccionament.
decisions + implementació. Aplicar factura pel cobrament no cobert i cobrament
sobre factura prèvia quan existeixi. Revisar el model de factura única de #240
segons destinatari i cobertura real. #627 necessita connectors i persistència».

**Regla:** fer servir la família fiscal completa i el ledger del SIF; facturar
només el cobrament nou no cobert, o imputar-lo a factura anterior vàlida, o
partir un rebut mixt sense un segon CHARGE. Una factura única de grup no és
regla general: només és vàlida amb destinatari fiscal i cobertura compatibles.
Un mateix IDPAG pot tenir N factures i N cobraments. Propietat dels diners,
destinatari fiscal i pagador són rols independents. Destinataris múltiples no
acreditats o falta de connector d'emissió múltiple -> REVIEW.

**Motiu:** #240 fixa primera factura completa fins i tot quan la regla de
fraccionament requereix factura només per import cobrat; #627 valida
repartiments entre línies facturades però manca lectura, bloqueig i persistència
d'un cobrament compartit. Alternativa descartada: fusionar literalment #240 o
utilitzar #627 com si ja fos un settlement transaccional.

**Traça:** [contracte de decisió](DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md);
PR #240, #627, #655 i nova PR de reconciliació. UC-002/015/016/021/023.
DOCUMENTAT en branca, IMPLEMENTACIÓ PARCIAL en classes pures, connector de persistència transaccional additiu i proves sense executar; workers PACK/GRUP no connectats,
PROVAT/VERIFICAT MySQL: NO ACREDITAT, DESPLEGAT: no; PENDENT VALIDACIÓ FISCAL.
Encara falten connectors SIF, propietat immutable, workers, proves reals i
E2E. No canvia DEC-FRAC-2026-10-11-01..06.

## 2026-10-12 — REV-UC023-LEDGER-2026-10-12-02: reconciliació de la candidata #670

**Revisió tècnica, sense canvi de decisió fiscal.** El main f0a291ca457458ccd0ce470214652e836f9073e3 ja incorpora millor verificació de tipus i de lots a UC-006/UC-023 que la branca original. Es descarten aquests deltes duplicats de #670. Només resten el lector de saldo de grup en cèntims per rebuts confirmats, el parser estricte de pagaments manuals CLI i la verificació completa de l'atribució compartida abans del COMMIT.

Traçabilitat: [PR #670](https://github.com/orgmeriemprismacat-del/verifactu/pull/670), [revalidació UC-023](../../documentacio/04-casos-us/UC-023/2026-10-12-revalidacio-main-664-665.md). Estats: IMPLEMENTAT en branca; verificació PHP/MySQL i E2E pendents; NO-GO PRE/PROD. GitHub Actions sense passos no significa tests PASS.

## 2026-10-12 — REV-UC023-SIGNED-SCOPE-2026-10-12-01: parts comercials a la ruta signada

**Revalidació tècnica de DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01; no nova decisió fiscal.** El main ja preparava la ruta a partir del Redsys signat amb SharedSifReceiptRoutePreparationService, i s'ha evitat duplicar-lo. S'integra al mateix service la validació de PAYER fiscal únic, IDPAG d'origen, PARTCIPANT/PAYER per línia, snapshot immutable per inscripció i conciliació de NET_AMOUNT. El pagador contractual no prova la titularitat bancària. Rutes sense prova suficient = 409/REVIEW; cap nova emissió activa.

Traça: [revalidació UC-023](../../documentacio/04-casos-us/UC-023/2026-10-12-ruta-signada-participants-sif.md). Implementació candidata en branca; proves PHP/MySQL/E2E pendents, NO-GO PRE/PROD.

## 2026-10-12 — DEC-REL-WEBPAY-2026-10-12-01: completar la release i les dependències DEV

**Estat: ACORDADA quant a l'encàrrec i a la política de fonts.** Responsable:
Meriem. Fonts expresses en aquesta tasca: «completa la release i les
dependències», confirmació que `web/`, `intranet/` i `sif/` són les carpetes
de destí i aclariment «codi-drive no es per modificar-se. es on teniem codi
modificat i que haviem traspasar d'allà on tocava si estava bé».

**Abast autoritzat:** recuperar selectivament les dependències compatibles
del circuit principal de compra, documentar-ne origen i proves, i construir
un paquet de codi DEV verificable. `codi-drive/` i `original/` es conserven
intactes. Els fitxers protegits traspassats mantenen el contingut de la
referència de main; els serveis fiscals/econòmics i els callbacks existents
no s'editen. No s'intervé en les PRs o canvis simultanis de Work.

**Criteris tècnics derivats de l'encàrrec:** manifest explícit de fonts,
hashes, dependències transitives, configuració de BD per entorn sense
credencials legacy, biblioteques compatibles amb PHP 8 i bloqueig de codi
de referència incomplet. No restaurar funcionalitat amb stubs que simulin
èxit ni tornar a afegir secrets incrustats. El paquet inclou les migracions
versionades però no n'executa cap; no reinstal·lar `sif_dev`.

**Alternatives descartades:** copiar tota la referència com a release,
barrejar canvis no validats d'altres tasques, ometre classes del preflight,
i considerar presència de fitxers com a evidència d'una compra completa.

**Traçabilitat:** [runbook de release](../../documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md),
manifest `sif/config/pay-domain-deployment.json`, inventari de dependències,
generador `build-pay-dev-overlay.cjs` i proves de runtime/empaquetat.
Baseline `main@5dd50b55f2926b7142ef2780cd04bfedf3c3749b`.
DOCUMENTAT/IMPLEMENTAT en la branca de release; proves locals segons
l'evidència del 12/10. VERIFICAT només l'abast local. DESPLEGAT: no.
Aquesta decisió no aprova merge, activació de cutover, ús de dades reals,
enviaments Redsys/SMTP/AEAT ni cap canvi de criteri fiscal.

**Continuació expressa del 12/10/2026:** Meriem encarrega inventariar dependències,
rutes, connexions i migracions reals i preparar el paquet FTP complet sobre la
release revisada, amb directoris públics i privats correctes. S'implementa
`sif/scripts/build-web-pay-ftp.cjs` sobre el generador revisat, sense canviar el
runtime fiscal. [Instal·lació i límits](../../documentacio/07-operacio-i-desplegaments/PAQUET-FTP-WEB-PAY-2026-10-12.md).
Inventari derivat del paquet: 65 migracions amb hashes, rutes, consumidors de
variables i connexions esperades. Paquet de 2.040 fitxers; 2.039 hashes de
contingut verificats dins el ZIP (el manifest d'integritat no s'autoinclou).
Inspectors de dependències WEB/SIF PASS; proves de release, 14 dependències
protegides i runtime WEB PASS. [Evidència](../../documentacio/05-proves-i-evidencies/FTP-WEB-PAY-2026-10-12.json).
DOCUMENTAT/IMPLEMENTAT/PROVAT localment. Configuració efectiva, connexions,
grants i migracions aplicades al hosting NO VERIFICATS; DESPLEGAT: no.
La completesa és de codi del circuit revisat; absències d'assets/mòduls,
UC-108 503 i gate de scripts externs continuen oberts. Cap autorització nova
d'activació, merge o producció es dedueix d'aquest paquet.

## 2026-10-12 — DEC-REL-WEBPAY-2026-10-12-02: integració al projecte oficial

ACORDADA per Meriem: després de demanar integrar el codi a les carpetes oficials, encarrega expressament «fes». El codi i les eines de release es reconcilien a verifactu/web i verifactu/sif sobre main 0f689afab, sense copiar ni modificar original/ o codi-drive/. Es conserva el nucli fiscal més recent; només es promocionen dependències WEB i controls de release. Configuracions sense secrets versionades a les carpetes existents; paquets generats només com a sortida temporal. Alternativa descartada: mantenir release-deps com a font paral·lela o substituir el nucli SIF amb la còpia antiga. DOCUMENTAT/IMPLEMENTAT localment; proves segons evidència de la integració. No implica commit remot, merge de PR, desplegament ni activació.

## 2026-10-12 — DEC-DOC-2026-10-12-01 · Decodificació del QR del PDF final

Decisió aprovada per la responsable: un PDF fiscal només es considera verificat si el QR es pot llegir del **PDF final rasteritzat** amb un lector independent, amb URL exacta, mida real 30–40 mm, UTF-8, rectificatives i multipàgina. `decode=null` és NO-GO, mai PASS. Fitxa completa: [DEC-PDF-QR-FINAL-2026-10-12.md](DEC-PDF-QR-FINAL-2026-10-12.md). Estat: implementació en branca, proves d'entorn encara pendents.

## 2026-10-12 — DEC-DOC-RETRY-2026-10-12-01: recuperació de PDF immutable després de caiguda

**Estat de decisió: ACORDADA PER ENCÀRREC TÈCNIC.** Meriem ha encarregat triar una estratègia de recuperació que preservi hash i custòdia immutable després de la publicació física i abans del commit. S'adopta recuperar **els mateixos bytes verificats del fitxer existent**, sense re-render amb tFPDF (`CreationDate=time()`); es comproven snapshot fiscal, ruta privada, mida/hash i capçalera/EOF del PDF. Una discrepància o fitxer present invàlid és error *fail-closed*, mai sobreescriptura ni una nova factura. Alternativa descartada per a aquest canvi: forçar bytes nous deterministes en el motor de PDF.

**Motiu:** la publicació per hard link i la confirmació SQL no són atòmiques entre si; un reintent podia produir bytes nous sota una clau immutable ja ocupada. **Límit:** sense hash precommit en un suport extern, el SHA autocatalogat no acredita procedència si la custòdia física ha estat compromesa.

**Traça:** [fitxa completa de decisió](DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12.md), branca `fix/pdf-immutable-crash-recovery-20261012`, PR #188/#490, `FiscalDocumentJobProcessorTest` i `PrivateDocumentWriterTest`. DOCUMENTAT i IMPLEMENTAT **en branca**; proves reals PHP/MySQL i hosting **PENDENTS**, VERIFICAT no, DESPLEGAT no, **NO-GO PRE/PROD**.

## 2026-10-12 — DEC-UC014-PAY-INTENT-2026-10-12: checkout curs PAY amb intenció SIF canònica

**Estat de decisió: ACORDADA**, per instrucció expressa de la responsable en la tasca del 12/10/2026. **Estat de lliurament:** documentat i implementat en branca; provat MySQL/E2E, verificat al hosting i desplegat: **NO**.

PAY prepara la intenció econòmica amb `course-intent.php`, recupera l'únic `DS_ORDER` pendent compatible en reintents i notifica Redsys per `/api/redsys/callback.php` del SIF, no per callback legacy. Flags de tall i drenatge, token HMAC, autorització de BD i exclusió mútua per inscripció han de fallar tancat; els intents en estat no pendent o caducats requereixen conciliació i no generen ordre nova automàtica. Els retorns del navegador no confirmen pagament i no han d'incloure identificadors transaccionals en query. No substituir les regles de fraccionament, cobraments mixtos ni facturació de PR #655. Recuperació selectiva de #227, mantenint el worker de #211 sense cherry-pick massiu. **Alternativa descartada:** reactivar la generació aleatòria de `DS_ORDER` des del PHP legacy sota el flag de cutover.

Contracte, dependències, proves pendents i criteri GO/NO-GO: [UC-014 — checkout canònic PAY/SIF](../../documentacio/04-casos-us/UC-014/08-checkout-canonical-pay-sif-2026-10-12.md).

## 2026-10-12 — DEC-DOC-PDF-2026-10-12-01 — Cua PDF transaccional per a totes les emissions

**Estat:** ACORDADA (confirmació expressa de la responsable del 12/10/2026). **Implementació:** branca `fix/central-pdf-jobs-20261012`; proves i integració a main pendents.

Totes les factures noves emeses mitjançant el servei central han de persistir un únic treball PDF idempotent per factura/tipus/versió en la mateixa transacció fiscal. La generació fallida després del commit només pot provocar reintent o incidència documental, no pas una altra factura. Cal recuperar de forma segura factures SIF sense job ni document READY i exposar l'estat del PDF. UC-004 reutilitza el mateix connector.

**Contracte complet, alternatives i traçabilitat:** [DEC-DOC-PDF-2026-10-12-01](DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md). **No confondre una PR amb codi validat/desplegat.**

## 2026-10-12 — DEC-QR-LOCAL-2026-10-12-01 — Lectura òptica local dels PDF custodiats

**Estat:** ACORDADA. La responsable indica en aquest xat: «no preguntem a comvive. soluciona aqui el que no podem fer». El diagnòstic aportat per ella no troba Poppler ni zbarimg a `/usr/bin/` al hosting PHP 8.4.3.

La comprovació òptica es fa localment sobre els mateixos bytes descarregats per FTP de la custòdia privada, comparant URL del snapshot, mida del QR, mida del PDF i SHA-256 registrat al SIF. L'accés FTP el fa la responsable. No regenerar el PDF ni usar el PNG original com a substitut de la lectura del PDF. Alternativa descartada: demanar instal·lacions a Comvive. No canvia la generació ni la custòdia operativa del SIF.

**Traça:** `sif/scripts/verify-custodied-pdf-qr.php`, procediment a `sif/public/maintenance/README.md` i evidència `documentacio/05-proves-i-evidencies/2026-10-12-qr-pdf-sif-real.json`. Implementació local; verificació dels PDF descarregats del hosting pendent de rebre els fitxers i metadades. No acredita autenticitat de metadades aportades ni desplegament.

## 2026-10-12 — DEC-PR-HYGIENE-2026-10-12-01: auditoria i consolidació de PR antigues

**ACORDADA quant a l'encàrrec de Meriem:** «AUDITA LES PRS ANTIGUES ... FUSIONAR-LES O TANCAR-LES. DEIXA ... LES QUALS ESTEM TREBALLANT ARA MATEIX», continuada amb «CONTINUEM?» i «CONTINUA».

Regla: preservar les candidates del treball actual; tancar redundants amb prova d'ascendència o cobertura íntegra dels deltes. Conservar branques, commits i procedència; les peces pendents es consoliden en candidates DRAFT actuals, sense declarar-les aprovades tècnicament ni funcionalment. Mai inferir substitució de títols o de la falta d'un merge directe. No restaurar serveis/config històrics en bloc. Alternatives descartades: fusionar totes les PR, tancar per antiguitat o perdre deltes de documentació/proves.

Traça: [inventari i tancaments inicials](../04-auditories/2026-10-12-pr-obertes-consolidacio-segura.md), [contrast de contingut i snapshots](../04-auditories/2026-10-12-pr-antigues-contingut-segona-passada.md), [tercera passada i candidata UC-004](../04-auditories/2026-10-12-pr-antigues-tercera-passada.md). Consolidació #317/#343: 32 blobs exactes més camp de configuració additiu; verificació d'integració/runtime pendent. L'encàrrec autoritza treball de consolidació, no desplegament ni aprovació de noves regles fiscals.

## 2026-10-12 — DEC-PAY-PRIVACY-2026-10-12-01

**Aprovada la política, NO-GO de desplegament:** PAY només pot generar mètriques
funcionals internes sense identificadors personals/fiscals; no GA4, GTM, Ads,
píxels ni scripts de tercers, independentment del consentiment WEB. WEB conserva
política diferenciada. Document canònic: `00-control/01-governanca/PAY-ANALITICA-I-PRIVACITAT-2026-10-12.md`.
Reconciliació #666/#678: `00-control/01-governanca/PAY-PRIVACITAT-RECONCILIACIO-666-678-2026-10-12.md`.
No validar tokens legacy/TTL, navegador, hosting, E2E Redsys ni activació amb aquesta decisió.


### Continuació administrativa de DEC-PR-HYGIENE-2026-10-12-01 — fonts històriques #140/#152

Per executar l'encàrrec de gestió de PR de Meriem, les fonts històriques divergents #140/#152 es retiren com a candidates de fusió directa després de publicar manifest de tots els seus blobs i traslladar els deltes a issues oberts #705/#706, vinculats a #393/#223. **No és un descart funcional ni una afirmació que tot el codi estigui recuperat.** La cobertura de deltes continua PENDENT. No esborrem branques o commits, no activem flags, no apliquem DDL i no aprovem criteris fiscals nous. [Auditoria i font](../04-auditories/2026-10-12-pr-antigues-cinquena-passada.md).


### Fonts #143/#166 — mateix tractament administratiu de DEC-PR-HYGIENE-2026-10-12-01

#143 es conserva com a font immutable de deltes a #708, amb candidates #288/#637/#223/#608. #166 es conserva com a snapshot ampli pendent d'extracció a #709, amb continuacions #221/#703. Tancar la PR font no aprova descart de requisits, cobertura completa, fusió ni desplegament. Manifest de source heads/rutes versionat i branques originals preservades. [Traça de la cinquena passada](../04-auditories/2026-10-12-pr-antigues-cinquena-passada.md).


### Continuació administrativa: fonts GRUP/consulta/manual/reclamació

Dins DEC-PR-HYGIENE-2026-10-12-01, les fonts #147/#210/#240/#219/#170/#174 es retiren com a candidates històriques directes amb manifests i branches preservats. Deltes pendents a #714/#715/#716/#717; #234/#645/#386/#393 i altres lots actuals enllaçats. No es declaren recuperades ni es descarten funcions. La regla de factura única de #240 ja és SUPERADA per DEC-INT-PACK-GRUP-2026-10-12-01; no s'aprova un canvi fiscal nou. Retarget #234 a main és administratiu, sense rebase o GO funcional. [Evidència i límits](../04-auditories/2026-10-12-pr-antigues-sisena-passada.md).

## 2026-10-12 — DEC-REDSYS-REVIEW-FIRST-2026-10-12-01: bloqueig del primer callback en REVIEW

**ACORDADA per encàrrec explícit de Meriem:** «Un intent Redsys en REVIEW pot rebre un primer callback i activar feina automàtica. La correcció #698 continua oberta. Ha d'impedir encuar factura/cobrament automàtic per a una intenció que ja requereix revisió».

Primera autorització automàtica només per intenció PENDING no caducada sota lock; REVIEW preexistent conserva evidència signada i incidència idempotent, sense job/factura/CHARGE/assignacions/AEAT. Termini futur o NULL no evita el guard. Es preserva el replay d'una autorització acceptada abans, segons DEC-REDSYS-2026-10-12-01. No canvia criteris fiscals ni desbloqueja una revisió manual. Alternativa descartada: acceptar el primer callback només perquè encara no existeix notificació i no ha caducat.

**Contracte i límits:** [primer callback REVIEW](../../documentacio/03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md#primer-callback-duna-intenció-ja-en-review--698). **Traça:** PR #698, RedsysCallbackService i RedsysCallbackTest. DOCUMENTAT/IMPLEMENTAT en branca; revisió estàtica feta; proves PHP/MySQL/sandbox NO EXECUTADES en aquesta sessió. VERIFICAT al hosting/DESPLEGAT: NO. E2E pendent separat #699; cap PASS heretat de #660.

**Autorització d'integració de #698 (12/10/2026):** Meriem encarrega explícitament «FUSIONA» després de la revisió i ampliació de regressió. Es reconcilia amb main conservant el builder i el manifest actualitzats i totes les decisions posteriors. La fusió no acredita execució PHP/MySQL, sandbox ni desplegament; #699 continua pendent.


### Setena passada administrativa: fonts UC-003/018/021 i AEAT

Dins DEC-PR-HYGIENE-2026-10-12-01, les fonts històriques #156/#160/#180/#144 s'han tancat com a candidates directes, amb branches i heads originals preservats i manifest de 152 blobs. Deltes pendents a #721/#722/#723/#724; continuacions #211, WEB/SIF actual, #213/#331, #703 i manuals compartits. No es declara absorció íntegra, descart funcional, proves PASS ni GO de merge/desplegament. UC018 necessita recuperació selectiva pròpia; #697 no substitueix el bescanvi. #681 només acredita les peces de lock/guard de UC021, no portal/ACL/concurrència complets. [Troballes, comparacions i límits](../04-auditories/2026-10-12-pr-antigues-setena-passada.md).


### Vuitena passada de DEC-PR-HYGIENE-2026-10-12-01 — fonts de privadesa i icones

#700 ja integrada; fonts #666/#678 retirades administrativament amb pendents a #726. #612 retirada amb deltes visuals/JS/WEB a #727; Kit remot a PAY no es recupera segons DEC-PAY-PRIVACY-2026-10-12-01. #271 queda oberta: transport cookie/303 no substitueix gp2, TTL, integritat IV+payload, productors/cutoff ni E2E. Manifest de 239 blobs (inclou 15 de #271) i heads originals preservats. No s'afirma absorció completa, verificació funcional o desplegament. Documents de privadesa actualitzats només per distingir l'estat integrat de la preparació històrica. [Traça i límits](../04-auditories/2026-10-12-pr-antigues-vuitena-passada.md).


### Novena passada de DEC-PR-HYGIENE-2026-10-12-01 — checkout i lifecycle

Fonts #227/#216/#658/#629 arxivades administrativament amb deltes pendents a #728/#729/#730/#731, respectivament. Manifest de 151 rutes/blob i branches/heads originals preservats. #684/#701/#664/#673/#698 ja integrades; no es declara absorció íntegra de les fonts. #271 queda oberta per gp2; #711/#719 i treballs #697/#696/#703/#713/#725 preservats. No restaurem els callbacks/handlers antics ni el guard temporal de factura completa com a bloqueig global del camí atòmic DEV/TEST. Comparacions de SHA i text no són proves funcionals. [Troballes i criteris](../04-auditories/2026-10-12-pr-antigues-novena-passada.md).


### Desena passada de DEC-PR-HYGIENE-2026-10-12-01 — AEAT/incidències

Ports #313/#316/#324 tancats per cobertura de fonts a main: 14/15, 5/6 i 8/8 blobs exactes; les dues diferències de proves/runner són subconjunts ordenats íntegres del main. No és execució de suites ni acceptació AEAT. Fonts #213/#236 arxivades administrativament amb deltes pendents #732/#733, sense descart funcional. Candidates intranet #331/#315 preservades i dependències actualitzades: els seus 8/10 fitxers són absents de main, overlay no integrat ni desplegable sol. Manifest de 158 rutes amb branch/head originals verificats. No s'aplica DDL ni es modifiquen criteris fiscals, flags o entorns. [Evidència i límits](../04-auditories/2026-10-12-pr-antigues-desena-passada.md).


### Onzena passada de DEC-PR-HYGIENE-2026-10-12-01 — UC005/004/011 i preservació UC010

Fonts #218/#221/#222 retirades administrativament amb deltes a #734/#736/#737; manifest de 286 rutes inclou #320 conservada oberta. #541/#703/#474 són continuacions parcials, no absorció íntegra de les fonts. #320 manté 12 migracions UC010 i altres deltes pendents, sense substitut més nou acreditat; no es tanca ni s'aplica DDL. Branch/heads originals, issues oberts i cobertura de fonts verificats. No restaurem renderers/codi-drive/claims/config antics en bloc ni inferim aprovació fiscal/operativa del tancament. [Traça i límits](../04-auditories/2026-10-12-pr-antigues-onzena-passada.md).

## 2026-10-12 — DEC-MANUAL-SHARED-ORDER-2026-10-12-01: atribució manual per ordre d'inscripció

**ACORDADA quant al criteri funcional.** Responsable: Meriem. Aclariment exprés de la responsable en el treball PACK/GRUP: «SI TENS UN PAGAMENT PER MÉS D'UNA INSCRIPCIO ES FA PER ORDRE D'INSCRIPCIÓ PER EXEMPLE. SI EL PAGAMENT EL FA UNA PERSONA PER LA PÀGINA DE PAGAMENT ES POSARÀ EL D'ALLÀ I SI ES FA PER TRANSFERENCIA, PER TRANSFERENCIA». L'encàrrec aquí continua amb «CONTINUA».

Regla: distribuir el rebut confirmat pel pendent real de les inscripcions, conservant la font del pagador del canal de cobrament i les assignacions originals. No imposar un expedient/aprovador documental nou a cada rebut; la proposta inicial de #713 està descartada, i la interpretació com a ordre de pagaments queda corregida per ordre d'inscripció. Implementació tècnica estable: ID_INSC numèric ascendent, empat ID de línia/UUID de factura. Els reintents no redistribueixen els lots originals.

Abast d'aquesta implementació: entrada manual/transferència sobre factures existents. La font backend ha d'estar vinculada a la mateixa referència de rebut; no és autorització per tractar un POST arbitrari com a identitat acreditada. Traça RECEIPT|hash és origen operatiu, no certificació bancària ni autorització de devolució a un altre destinatari. No s'inventen PROVIDER_VERIFIED/ACCOUNTING_APPROVED. No es modifiquen DEC-FRAC-2026-10-11-01..06 ni efectes fiscals.

Alternatives descartades: repartir la fracció completa a cada inscripció; ordenar per arribada de callbacks; exigir aprovació comptable nova per rebut; inferir pagador del destinatari fiscal. [Traçabilitat i exemples](../../documentacio/04-casos-us/UC-006/2026-10-12-manual-shared-lifecycle-review.md), PR #711; #713 documenta la retirada de la proposta original en una branca separada.

DOCUMENTAT/IMPLEMENTAT en branca; proves PREPARADES, PHP/MySQL/E2E NO EXECUTATS. Adaptador operatiu i pàgina de confirmació de facturació abans del TPV pendents d'integració separada. DESPLEGAT no; flags i bloqueig de famílies transformades intactes.

## 2026-10-12 — REV-UC006-MANUAL-REPLAY-2026-10-12-01

Revalidació tècnica de DEC-FRAC-2026-10-11-01 i 05 per l'encàrrec de Meriem de completar cobrament manual posterior PACK/GRUP, continuat amb «CONTINUA». Es conserva DATA_MOVIMENT i es valida íntegrament la titularitat dels lots originals en replay, inclòs UUID_OPERATION nul i identitats/evidència absents. No s'atribueixen diners des del saldo actual ni s'alteren lots després d'un canvi, baixa, compensació o devolució. Alternativa descartada: un COUNT permissiu que accepta comparacions SQL amb NULL o reconstrueix evidència absent.

Traça: PR #711 i [revisió del cicle](../../documentacio/04-casos-us/UC-006/2026-10-12-manual-shared-lifecycle-review.md). Correcció IMPLEMENTADA en branca; regressions PREPARADES, PHP/MySQL/E2E NO EXECUTATS en aquesta sessió; DESPLEGAT no. #707 integrada no equival a cicle complet verificat. La proposta d'aprovador de #713 queda posteriorment descartada; veure DEC-MANUAL-SHARED-ORDER-2026-10-12-01; cobrament nou després de transformacions continua bloquejat. No nova decisió fiscal ni activació de flags.


## 2026-10-12 — DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01: repartiment per ordre d'inscripció i dades del canal

**ACORDADA segons correcció expressa de Meriem.** La interpretació anterior «ordre de pagament» era incorrecta; queda substituïda. La responsable indica que un pagament per diverses inscripcions es reparteix per ordre d'inscripció i que les dades del pagador provenen de la pàgina de pagament o del cobrament per transferència, segons el canal. La proposta de nova aprovació documental per cada cobrament continua DESCARTADA.

[Contracte corregit, instrucció textual i exemple 60+20](PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md). Ordre i pendents autoritatius al servidor; un CHARGE i N assignacions exactes; replay sense recalcular. Contrastar la representació de l'ordre amb el circuit existent. Adaptar els planificadors i el resolver a les dades operatives reals; no fingir verificació bancària amb etiquetes PROVIDER_VERIFIED/ACCOUNTING_APPROVED. Pagador i destinatari fiscal es mantenen diferenciats.

Preserva DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FRAC-2026-10-11-01..06; precisa el repartiment econòmic. DOCUMENTAT en branca #713; adaptació runtime, proves i desplegament PENDENTS.



## 2026-10-12 — DEC-PAY-BILLING-CONFIRM-2026-10-12-01: confirmar facturació abans de pagar

**ACORDADA. Responsable: Meriem.** Font expressa: «RECORDA QUE HEM D'AFEGIR ENTRE LA PAGINA DE PAGAMENT I EFECTUAR PAGAMENT, UNA PÀGINA PER CONFIRMAR LES DADES DE FACTURACIO».

Flux online: pàgina de pagament → confirmar dades de facturació → efectuar pagament. Mostrar/corregir les dades; validar i congelar la versió confirmada al servidor; impedir saltar el pas o pagar amb confirmació obsoleta. Diferenciar pagador i destinatari fiscal. Confirmació no emet factura ni registra cobrament; mantenir intents, idempotència i guardes del checkout. Canvis amb intent en vol requereixen reconciliació, sense mutar el snapshot original. No imposar aquest checkout a una transferència manual.

[Abast, criteris d'acceptació i dependències](PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md). Vinculada a DEC-UC014-PAY-INTENT-2026-10-12 i DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01. DOCUMENTAT a #713; pàgina/connector NO IMPLEMENTATS en aquesta PR; proves, verificació al hosting i desplegament PENDENTS.



## 2026-10-12 — DEC-PAY-DEUTE-ENLLAC-2026-10-12-01: distingir deute, autorització de cobrament i estat acadèmic

**Regla funcional ACORDADA per aclariment de Meriem:** una baixa o canvi de curs i l'anul·lació d'un enllaç de pagament **no són l'anul·lació automàtica del deute**. Si una autorització de pagament no ha de continuar funcionant, cal invalidar-la expressament. L'estat de la inscripció no és prova suficient de saldo zero ni d'exigibilitat; el deute no es deriva de `web.inscripcions.A_PAGAR - PAGAMENT` sense conciliar-lo amb SIF. En un canvi de curs, la relació econòmica pot seguir per la inscripció destí; en una baixa pot no existir cap inscripció acadèmica activa.

**Necessitat funcional detectada:** els grups poden passar de pagament individual a pagament assumit per una escola. Cal anul·lar les autoritzacions individuals afectades i generar la nova via de cobrament quan sigui legítim, sense esborrar els cobraments reals ni duplicar obligacions. Distingir responsable de cobrament, titular dels diners ja ingressats i destinatari fiscal de les factures. Canviar el pagador no rectifica automàticament factures emeses.

**PENDENT DE DECISIÓ/IMPLEMENTACIÓ (NO APROVAT COM A DETALL):** quines obligacions concretes subsisteixen després d'una baixa, com s'acredita l'assumpció del pagament per part de l'escola, tractament de factures prèvies/rectificatives, canal de cobrament d'un deute residual sense matrícula activa i mecanisme de revocació de l'intent amb callback tardà. No s'aprova un cobrament general sobre baixes ni es retira cap 409 fins definir aquestes regles i provar concurrència. La revocació d'un link no pot amagar un pagament Redsys ja confirmat; gestionar-lo amb conciliació/REVIEW.

**Traçabilitat i abast:** [issue #741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741), [E2E #702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), PR #711, #713, #719; UC-006/015/016/021/023. La taula `debt_claim_case` (UC-012 candidata #393, no fusionada) és d'expedients de reclamació, **no** de saldo universal de la persona. No hi ha en aquest canvi revocador de pagaments en producció, migració, E2E ni desplegament.



## 2026-10-12 — DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01

**ACORDADA per Meriem:** si una persona es dona de baixa i té un deute pendent, el deute correspon al mateix curs del qual s'ha donat de baixa i a la seva inscripció d'origen. No necessita una altra inscripció activa ni s'ha de traslladar artificialment a un curs nou. L'estat acadèmic de baixa i l'anul·lació de l'enllaç de pagament no esborren per si mateixos l'obligació econòmica real. La quantia exigible continua subjecta a conciliació del ledger SIF, factures, rectificatives i condicions econòmiques aplicables; no assumir import simplement amb A_PAGAR-PAGAMENT.

**DIFERENCIAR:** inscripció, deute, responsable pagador, autorització de pagament i titular dels cobraments ja confirmats. Un canvi de persona pagadora a escola requereix revocar els enllaços individuals afectats sense duplicar el deute ni refer les factures automàticament. El reintent de DS_ORDER anul·lat no és un nou pagament legítim. L'original de baixa es conserva com a referència econòmica immutable.

**IMPLEMENTACIÓ:** política i primitiu tècnic a branca feat/pay-intent-revocation-uc006-20261012; issue #741. El backoffice, nou canal de cobrament del saldo de baixa, canvi a escola i proves MySQL/E2E encara són pendents. No-GO PRE/PROD.


### Reconciliació documental #713 — DEC-PR-HYGIENE-2026-10-12-01

Els quatre registres anteriors es recuperen de la font #713 preservada, sense substituir cap entrada prèvia de main. Per al canal manual preval la concreció DEC-MANUAL-SHARED-ORDER-2026-10-12-01; el contracte ampli enllaçat n'explica l'abast. La menció inicial a obligacions de baixa pendents queda precisada per DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 quant al curs/inscripció d'origen; import exigible, canvi a escola, revocació/callbacks tardans i execució continuen subjectes als seus gates. DOCUMENTAT després de la consolidació; runtime/proves de #742/#743/#741 separats, sense activació ni desplegament. Les descripcions «en branca #713» són l'estat històric de la font, no una negació de la integració documental.

## 2026-10-12 — REV-DOC-UC006-SHARED-2026-10-12-01: PENDENT REVISIÓ DOCUMENTAL

**Instrucció de seguiment de la responsable:** «deixa apart la validació. continua i recorda marcar que s'ha de revisar en la documentació». No és una decisió fiscal nova i no transforma el treball pendent en verificat.

**Decisions aplicables:** DEC-MANUAL-SHARED-ORDER-2026-10-12-01, DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01, DEC-PAY-BILLING-CONFIRM-2026-10-12-01, DEC-FRAC-2026-10-11-01 i 05. Mantindre: ordre numèric d'inscripció pel pendent; pagador del canal real (rebut de transferència vs checkout); cap aprovador extra per rebut; un CHARGE amb assignacions/lots, reintents immutables; cap repartiment ni propietat dictats pel navegador; diferenciar pantalla de confirmació del rebut manual a intranet i pàgina de confirmació de facturació PAY abans de Redsys. Les famílies transformades continuen protegides.

**Traça actualitzada:** PR #711 ja fusionada per l'entrada ordenada i replay; PR #749 fusionada per la recuperació de decisions de #713; PR #742 fusionada a `main` (codi staged, inactiu) per l'adaptador de transferències, previsualització i UI staged. L'afirmació històrica «PR #711 ampliada amb l'adaptador» queda corregida: els canvis de la connexió intranet són de la **#742**, no de la fusió de #711. No confondre dada de pagador consignada per personal autoritzat amb acreditació del titular bancari.

**REVISAR DOCUMENTACIÓ: PENDENT.** [Consolidació i checklist documental UC-006](../../documentacio/04-casos-us/UC-006/2026-10-12-decisions-conversa-pendent-revisio-documental.md). Revisar contractes, UC i seqüències afectades; conservar estats separats. **Validacions PHP/MySQL, concurrència, E2E, FTP/hosting i desplegament ajornats per aquesta passada**, no executats ni superats; no canviar flags ni PRE/PROD. L'informe de decisions s'envia per correu a la responsable com a notificació, no com a substitut de GitHub.


### Tancament d'integració de codi #742 — 12/10/2026

**INTEGRAT a `main`:** PR #742, merge `d1529244fe559ec41af6314406554e99e258261d`. Integra el connector servidor/intranet per rebut manual compartit, el registre de font de pagador, la previsualització de línies pendents per inscripció i la pantalla staged; la #711 ja era font del planificador ordenat. No es modifica cap criteri fiscal ni es restableixen GET legacy.

**Separació d'estats obligatòria:** DECISIÓ ACORDADA / DOCUMENTAT i CODIFICAT A MAIN: sí. **REVISIÓ DOCUMENTAL: PENDENT**. PHP/MySQL/E2E/FTP/hosting: **VALIDACIÓ AJORNADA / NO EXECUTADA**. Migració, flag i release física: no aplicades. PRE/PROD: **NO-GO**. Cal revisar l'abast de factura i l'ordre global també al servidor abans de qualsevol activació.

### Continuació tècnica UC-006 — guard servidor d'ordre global (12/10/2026)

S'aplica la regla **ja aprovada** DEC-MANUAL-SHARED-ORDER-2026-10-12-01 al POST intern signat, independentment de les factures que triï el client: l'origen comercial complet es descobreix a SIF, es bloquegen les inscripcions de tota l'operació en ordre numèric, es revisa la cobertura de totes les factures originals i es compara el resultat per factura/línia/inscripció/import amb el repartiment global. Un subconjunt de factures que salta una inscripció pendent produeix conflicte abans de persistir un CHARGE. No és una nova validació bancària o fiscal ni un aprovador documental nou.

**Traça:** [contracte i pendents](../../documentacio/04-casos-us/UC-006/2026-10-12-server-global-order-continuacio.md), continuació de #742 en branca de correcció. **PENDENT REVISIÓ DOCUMENTAL**, tests i validació ajornats per instrucció de Meriem; no activat, no desplegat, PRE/PROD NO-GO.

### Integració de codi UC-006 #754 — ordre global al servidor (12/10/2026)

**INTEGRAT A MAIN:** PR #754, commit `a8c0226844302188439a94353b926c57944966b8`. Implementa el guard de les factures originals materialitzades de la mateixa operació PACK/GRUP i compara imports per inscripció, línia i factura sobre cobertura bloquejada. No crea una nova decisió de fiscalitat ni modifica la font del pagador; el replay original conserva la seva traça.

**REVISIÓ DOCUMENTAL PENDENT**, incloent les inscripcions comercials encara sense factura i l'abast exacte d'aquest connector només per factures ja emeses. PHP/MySQL, concurrència, E2E, hosting i FTP **AJORNATS / NO EXECUTATS**. Flags no activats, cap migració ni desplegament; **PRE/PROD NO-GO**.

### Continuació tècnica PACK/GRUP: cobrament mixt i ordre d'inscripció (12/10/2026)

**Aplicació de decisions APROVADES, sense nova decisió fiscal.** El camí atòmic SIF ja existia a `main`, però el builder de factura nova i el repartiment de lots compartits utilitzaven quotes proporcionals, incompatibles amb el criteri d'`ID_INSC` numèric de DEC-MANUAL-SHARED-ORDER i DEC-FUNDS-OWNER-PACK-GRUP. En aquesta continuació s'ha afegit un planificador ordenat en cèntims i guards abans del CHARGE, tant sobre factures fiscalment materialitzades com sobre **l'obligació comercial completa**, incloses les inscripcions sense factura. El rutatge per factura antiga no es reinventa: una combinació que salti matrícula anterior falla tancada.

**PENDENT REVISIÓ DOCUMENTAL I FUNCIONAL:** adaptar el rutatge mixt per poder resoldre tots els casos compatibles amb la regla, i substituir l'exigència d'un aprovador/evidència independent per la font del pagador del canal PAY aprovada, sempre sense falsificar titularitat. Veure [dossier de continuació](../../documentacio/04-casos-us/UC-015-016/2026-10-12-ordered-mixed-receipt-sif.md). La confirmació de dades de facturació PAY abans de Redsys continua en una altra tasca.

CODIFICAT en branca; proves només preparades. **VALIDACIÓ AJORNADA**, sense PHP/MySQL/E2E/FTP ni deploy. No modificar flags `SIF_SHARED_RECEIPT_ATOMIC_ENABLED` o `SIF_MANUAL_SHARED_RECEIPT_ENABLED`; PRE/PROD NO-GO.

### Integració a main de la continuació PACK/GRUP mixta — PR #757

**CODI FUSIONAT:** PR #757, commit `80485e79374d17d178626108f855c1d5b24438c6`. El circuit atòmic preexistent ara disposa de repartiment net ordenat per ID_INSC i verificació del cobrament contra totes les línies fiscals i comercials de l'operació, incloses inscripcions sense factura. Cap aprovació fiscal nova ni modificació d'entorns.

**DEUTES NO RESOLTS:** refactoritzar el rutatge de factures mixtes per permetre els casos compatibles amb l'ordre global en lloc de rebutjar-los; connectar el pagador PAY segons les dades del checkout sense aprovador documental inventat; completar confirmació de dades de facturació abans de Redsys en tasca separada. **PENDENT REVISIÓ DOCUMENTAL.** Validacions PHP/MySQL/E2E/FTP ajornades, no executades; flags inactius i PRE/PROD NO-GO.


### Dotzena passada de DEC-PR-HYGIENE-2026-10-12-01 — revalidació del vespre

Sis candidates #543/#541/#475/#393/#761/#767 contrastades contra main a6a4c993795cb7982d479092e357bd1bc27542f6, amb 208 rutes font i heads/branches preservats. Les quatre primeres conserven deltes de codi absents/diferents i seguiment existent #738/#751/#734/#746/#705/#717; no es retiren per antiguitat. #761 i #767 divergeixen (ahead=61/behind=31), no són redundants demostrades. Com que #743 consta fusionada i avantpassada de main, les dues bases es reorienten administrativament a main **amb mateix head**: no rebase, resolució de conflictes, aprovació de criteris fiscals ni GO. Totes sis continuen obertes. Cap test funcional/DDL/flags/desplegament executat. [Evidència i blocs residuals](../04-auditories/2026-10-12-pr-antigues-dotzena-passada-vespre.md).


### Consolidació efectiva #787/#789 → #810 — 13/10/2026

Continuació autoritzada de DEC-PR-HYGIENE-2026-10-12-01 per «continua unint les prs». Candidata única #810 sobre main fb8cd13e93bf3a2d5e19d0d20017eb02f1d04c20: mutex CURS del settlement més lock WEB/lectura SIF fresca i refús de BEGIN/UPDATE/COMMIT fallits; sense canviar imports, regla fiscal o crear nous cobraments. Fonts #787/#789 tancades, branches i heads preservats; sis blobs exactes i tres fitxers reconciliats. 15 proves pures PASS/0 FAIL i lint local PHP 8.3.6 amb integritat remota verificada; MySQL/dues connexions/integració/hosting pendents, #791 separat. IMPLEMENTAT/PROVAT LOCALMENT a candidata DRAFT; **NO fusionada a main ni desplegada**, NO-GO d'entorn, cap flag/DDL. [Dossier i manifest](../04-auditories/2026-10-13-pr-787-789-consolidacio-810.md).


### Consolidació #785/#803 → #811 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: candidata única #811, planner fiscal compartit PAY/worker de #803 més guard de factura/destinatari/UUID congelada/replay de #785. No es canvia la regla fiscal: F1 emesa es cobra, no es reemet; famílies transformades mantenen guards. Cinc blobs exactes, dos serveis reconciliats; sources tancades amb branches/heads preservats després de rellegir 11 paths i hashes locals. PHP 8.3.6: 24 fixtures sense BD PASS i lint; serveis complets, staging/retries, MySQL/HTTP/Redsys/hosting i simplificació d'elegibilitat pendents. **CODI A CANDIDATA DRAFT, no main**, no GO de circuit ni activació/desplegament. [Traça i pendents](../04-auditories/2026-10-13-pr-785-803-consolidacio-811.md).


### Candidata única CURS #810/#811 → #812 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: dues candidates intermèdies reunides amb 23 blobs EXACTES i els dos heads com a pares de Git. #812 DRAFT incorpora cobrament sobre F1 prèvia i projecció WEB sense cap canvi nou de runtime; #810/#811 tancades amb branches/heads preservats i behind=0 verificat. 39 fixtures sense BD PASS, lint de 19 PHP i integritat de tots els paths. **No prova els serveis/SQL/MySQL/E2E junts**: staging/replay, famílies transformades, altres escriptors i hosting pendents. No main, flags, DDL, pagaments o deploy; no aprovació fiscal nova. [Traça de la reunió](../04-auditories/2026-10-13-pr-810-811-consolidacio-812.md).


### Inventari UC i auditoria PAY #768/#773 → #813 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: consolidació documental amb13blobs exactes i els dos heads com a pares Git, insercions dels README sobre main i nota separada de vigència. Fonts tancades, branches/heads conservats; #813 OPEN/DRAFT,17paths verificats sense supressions. Node v24.19.0: sintaxi PASS,setJSON parsejats i recomptes142UC/239pantalles/192conceptuals contrastats. No generador complet ni reauditoria semàntica/runtime. Snapshots datats, PASS històrics i troballes pendents preservats; integracions posteriors diferenciades de #812 encara candidata. No nova regla fiscal/funcional, deploy, DDL o activació. [Evidència i seguiment](../04-auditories/2026-10-13-pr-768-773-consolidacio-813.md).


### Candidata única de migracions UC-010/UC-011 #320/#474 → #814 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: guards UC010 i UC011 reconciliats en un únic MigrationRunner sobre main, conservant baseline i tipus/FKs/índexs TPV; governança/manifest/seed ledger i claim històric recuperats sense aplicar DDL. 67 paths font: 46 blobs exactes, 13 coberts per main, vuit reconciliats; 58 paths candidats rellegits. Fonts CLOSED/no-MERGED, heads com a pares Git i branches conservats; #814 OPEN/DRAFT. PHP 8.3.6: 88 casos purs PASS, lint 43 PHP, JS/YAML; no MySQL/dues connexions/HTTP/import/FTP. 13 migracions candidates no aplicades, DDL no atòmic/seed cutover/quiescència/backup/schema i #737 pendents. Cap nova regla funcional/fiscal, flag, activació o desplegament. [Traça, manifest i límits](../04-auditories/2026-10-13-pr-320-474-consolidacio-814.md).


### UC074/rectificatives/USOC/REFUND #541/#608 → #815 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: una candidata DRAFT amb resolver/rectificació comuns, procedència REFUND i checkpoints de baixa; preserva worker/guard AEAT actuals, totes les originals, PDF/auditoria/config/client. 58 paths font: 39 blobs exactes, cinc main, 14 reconciliats; 57 paths candidats rellegits. Fonts tancades i branches/heads preservats; **F3 de #541 no absorbit ni descartat**, pendent explícit a #734 OPEN ampliat; no nova regla fiscal. 95 casos purs PASS, lint 67 PHP; no MySQL/HTTP/AEAT/banc/DDL/FTP. #734/#739/#223/#475/#501 continuen. A més, corregida resolució de workflow #814 que perdia blocs: recuperat blob exacte #320, tres disparadors/set passos verificats, sense PHP/SQL/flags. [Traça i límits](../04-auditories/2026-10-13-pr-541-608-consolidacio-815.md).


### Consulta/disponibilitat documental #645/#696 → #816 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: unió DRAFT de famílies fiscals/consulta UC007, bootstrap i futura evidència PDF. Repositori reconciliat conserva tots els altres mètodes main (PDF/cobraments); bootstrap main exacte, no còpia de l'antic. 11 paths font: set blobs exactes, un main, tres reconciliats; 14 paths candidats rellegits. Fonts tancades amb heads/branches preservats i pares Git. 24 fixtures purs PASS, lint vuit PHP i bash syntax; no MySQL/PDFcrash/emissió/HTTP/AEAT/FTP. **Bloqueig #696 conservat**, sif_test_pdf_crash exclusiva i entorn complet encara pendents. #715 OPEN manté deltes #219/runtime i continuació #816. Cap nova decisió fiscal/funcional, flag o deploy. [Traça i límits](../04-auditories/2026-10-13-pr-645-696-consolidacio-816.md).


### Notificacions #390/#609 → #817 — 13/10/2026

DEC-PR-HYGIENE-2026-10-12-01: candidata conjunta DRAFT de sync_page SIF→INTRA i journal/preclaim/destinatari UC111, sense transport conjunt o SMTP activat. 51 paths font: 40 exactes, set main, quatre reconciliats; 48 paths remots verificats. Client main íntegre + incidentSyncPage; handler 503 preservat. Corregides cometes SQL que trencaven sintaxi PHP i fixture de privacitat, sense nova regla de negoci. Vuit suites/102 comprovacions locals PASS, lint 41 PHP; no MySQL/HMAC HTTP/sync/SMTP/DDL/FTP. Fonts tancades, branches/heads/pares Git conservats; #311/#755 OPEN amb continuació #817, esquema/RBAC/versionat mateix segon/cutover pendents. Quatre migracions no aplicades, no repetir CREATE existent. [Traça i límits](../04-auditories/2026-10-13-pr-390-609-consolidacio-817.md).


### 13/10/2026 — UC-019/020: #637/#759 → #818
Consolidació verificada, no merge funcional: #818 OPEN/DRAFT (00dbb9cffc095425009053925e0de3ebb9b948bf), 9 blobs exactes + 3 adaptacions explícites, 18 paths. Promoció individual a intranet/ amb 503 abans de sessió/includes; codi-drive intacte. Replay actor/requestId/inscripció/decisió i reconciliació COMMITTED després de reclassificació reparats en candidat. 36 comprovacions locals/17 lint PHP/sintaxi JS PASS; MySQL/HTTP/SMTP/DDL/deploy no executats. Fonts tancades sense merge, heads/ascendència i branques verificats/preservats; #708 continua OPEN, deltes #143 i cutover pendents.
Auditoria: 00-control/04-auditories/2026-10-13-pr-637-759-consolidacio-818.md. DEC-PR-HYGIENE-2026-10-12-01. REST: 19 PR obertes; acumulat 59 tancades (32 cobertura/consolidació, inclou 2 intermedis; 27 administratives amb seguiment).


### 13/10/2026 — #597/#817 → #820: BD i notificacions
DEC-PR-HYGIENE-2026-10-12-01: #820 OPEN/DRAFT, head 8c6505d559b584b023739786c050228b715a2396. 79 paths font:61 blobs exactes (48 de #817,13 de #597),12 main,6 reconciliats; diff71 paths. Font #817 tancada per cobertura exacta; #597 administrativament amb deltes explícits a #819 OPEN (feed alternatiu/claus numèriques versus UUID, CSV originals, diagnòstics/ledger/custòdia històrica). Branques/heads/ascendència preservats. Es manté sync_page, client/API/servei #817 exactes; runner alternatiu exit2 abans de dependències/config/connexions. Dos inventaris de text processat relocats exactes a historic/*.source597.txt; no CSV reconstruït ni recompte físic actual certificat.
138 comprovacions locals/46 lint PHP/JS syntax PASS; no MySQL/HTTP/SMTP/SQL/DDL/flags/deploy. #311/#755 continuen OPEN; planner WEB ready_to_write=false i supòsits fiscals pendents. Auditoria: 00-control/04-auditories/2026-10-13-pr-597-817-consolidacio-820.md. REST:18 PR obertes. Acumulat61 tancades:33 cobertura/consolidació (inclou3 intermedis),28 administratives amb seguiment. Les línies de treball actives continuen obertes; no merge funcional de #820 a main.


### 13/10/2026 — cobraments/reclamacions #543/#393 → #821
DEC-PR-HYGIENE-2026-10-12-01: fonts tancades ADMINISTRATIVAMENT amb branches/heads preservats i deltes explícits a #705/#717/#738/#751 OPEN; no absorció completa ni descart. #821 OPEN/DRAFT (9baf448df4af147f068d327e3b1cfd8a9b2aa96f).55 diffpaths:43 source exactes en destinacions documentades (7 dossiers històrics reubicats),8 reconciliats i4 nous;20 main preservats.21 paths legacy i9 core/proves pendents. Main PaymentRepository/PaymentService i guards actuals exactes; quatre entrades noves503 abans de dependències/config/sessió, sense bypass. Corregit error PHP source void/usort, amb3 casos d'atribució.102 comprovacions locals/64 lint PHP/JS PASS;100 blobs exactes i15 dependències. No MySQL/HTTP/SMTP/SQL/DDL/FTP/flags/deploy ni merge funcional. Arbres codi-drive/original exactes a main. Auditoria 00-control/04-auditories/2026-10-13-pr-543-393-consolidacio-821.md. REST:17 PR obertes; acumulat63 tancades (33 cobertura/consolidació inclou3 intermedis,30 administratives amb seguiment). Candidates actives mantingudes.


### 13/10/2026 — factura abans de cobrar/consulta/documents #703/#816 → #822
DEC-PR-HYGIENE-2026-10-12-01: #822 OPEN/DRAFT, head 727fdab89f820796c3479daea627d61f4104cc33.49 paths font:37 exactes (23 #703,14 #816),11 adaptats/reconciliats i1 client compartit main preservat. Les operacions UC004 del client font es mantenen en nou SifUc004DocumentClient específic amb target/entorn/HMAC estrictes et20MiB; no s'amplia Uc001ReadChannelGate ni es restaura un client antic.53 diffpaths incloent client/runner/dossier/manifest/log. Set entrades503 abans de sessió/config/dependències, sense bypass ni menú activat. Sources closed sense merge, heads/refs/ascendència i branches preservats. #715/#724/#736 OPEN conserven deltes històrics.208 comprovacions locals/40 lint PHP/JS/CJS et bash-n PASS;55 blobs exactes,9 dependències main. Loopback HTTP et PDF crash no executats (crash BLOQUEJAT); no MySQL/HTTP/AEAT/SMTP/DDL/FTP/flags/deploy ni merge funcional. Auditoria 00-control/04-auditories/2026-10-13-pr-703-816-consolidacio-822.md. REST:16 PR obertes; acumulat65 tancades (35 cobertura/consolidació inclou5 intermedis,30 administratives amb seguiment).


### 13/10/2026 — fiscal/USOC #501/#815 → #824
DEC-PR-HYGIENE-2026-10-12-01: #824 OPEN/DRAFT (66e60fd347dc8190dc18315b6b5cf505e39357f4).57 paths #815 exactes; #501 ADMINISTRATIVA amb18 deltes core/proves exactes en .txt i manifest,18 versions main preservades. No substituir InvoiceService/Repository/validator/builders ni perdre cobrament compartit,fraccionaments,locks/PDF/precisió. Contracte main E1-E8 sintàctic sense inferir elegibilitat mantingut; restriccions/aprovació/wiring per caller a #823 OPEN, no aprovació nova de les declaracions fiscals font. #734 F3 et #739 REFUND/cutover OPEN.85 paths font et18 snapshots,89 diffpaths;142 comprovacions locals/90 lint PHP/YAML PASS,151 blobs exactes et24 dependències. Sense emissió/MySQL/AEAT/HTTP/SMTP/banc/DDL/flags/hosting/deploy ni merge funcional. Branches/heads/ascendència preservats. Auditoria 00-control/04-auditories/2026-10-13-pr-501-815-consolidacio-824.md. REST:15 PR obertes; acumulat67 tancades (36 cobertura/consolidació inclou6 intermedis,31 administratives amb seguiment).


### 13/10/2026 — panell AEAT i notificacions #331/#820 → #825
DEC-PR-HYGIENE-2026-10-12-01: candidata #825 OPEN/DRAFT (ff45b5ab59628eb632cc4d7572e51c9fd49b21fa). 81 paths font: 79 exactes, dues entrades amb barrera 503 abans de sessió/config/dependències; 71 paths #820 exactes. Client/runner AEAT i actor compartit main preservats. 83 diffpaths, 85 elements remots verificats. 204 comprovacions locals/53 lint PHP/JS syntax/YAML parse PASS. Fonts CLOSED sense merge, branques/heads/ascendència preservats. #723/#732/#819/#311/#755 OPEN; permisos/menú/sessió/reconciliació/feed/inventaris/journal/cutover pendents. No MySQL/HTTP/AEAT/SMTP/banc/DDL/flags/hosting/deploy ni fusió funcional. NO-GO runtime, sense regla fiscal nova. Auditoria: 00-control/04-auditories/2026-10-13-pr-331-820-consolidacio-825.md. REST: 14 PR obertes; acumulat 69 tancades (38 cobertura/consolidació, inclou 7 intermedis; 31 administratives amb seguiment).


### 13/10/2026 — canvi de curs #223/#475 → #827
DEC-PR-HYGIENE-2026-10-12-01: #827 OPEN/DRAFT (fe0dddc75e8551f3e6e43755273f3da35b996396). Fonts CLOSED ADMINISTRATIVAMENT, sense absorció completa; branques/heads/ascendència preservats.114 occurrences/109 paths:30 paths nous candidats exactes,19 occurrences main exactes,15 documents històrics reubicats i50 deltes shared/legacy exactes en .txt amb mapping i #826 OPEN. #706/#746/#702 OPEN actualitzades. CourseChangeCommandService main afegeix només tres camps persistits de statusResult; test main reparat escapant tres $ literals, sense relaxar assertions.101 paths remots verificats; codi-drive/original i serveis centrals main preservats.26 comprovacions locals/83 lint PHP/JS PASS;153 blobs exactes. FISCAL_EXECUTING i bloqueig de replay interromput preservats; wiring/API/repositoris/adaptadors legacy/checkpoints/reconciliador/locks entre escriptors i fiscalitat pendents. No MySQL/HTTP/AEAT/SMTP/banc/DDL/flags/hosting/deploy ni fusió funcional. NO-GO runtime, PENDENT VALIDACIÓ FISCAL dels callers. #790/#806 treball actiu separat. Auditoria: 00-control/04-auditories/2026-10-13-pr-223-475-consolidacio-827.md. REST:13 PR obertes; acumulat71 tancades (38 cobertura/consolidació, inclou7 intermedis;33 administratives amb seguiment).

### Continuació executable UC107 — 16/10/2026, candidats no integrats

El lot #990 (`fa5d8405af804b47b7f77efa827666231a6a28ce`) afegeix rebut privat vinculat a una capacitat de navegador, POST dels writers, replay sense repetir alta/IDPAG/SMTP i retirada del precheck anònim amb 410. Conserva el journal UC106 i totes les comprovacions SMTP del commit concurrent e71f09b574ba5ba11803bb2d1c9baf7eed9e3707; són responsabilitats diferents: traça operativa i rebut idempotent recuperable.

Els deltes compartits s'han aplicat als fronts propietaris: #954 (`340a7b4b4a167e2fa7e24ac84ed89085c4eff81d`) per PACK/GRUP, #957 (`720256a4b805d1f6c1547b44838570e31968a998`) per al client CURS i #967 (`997f310279eb5b8d46a1d7b17ff583def5ab70c1`) per al manifest. Cap còpia competidora d'aquests fitxers a #990. Dossier vigent de la candidata: [08 · replay privat i escriptors compartits](https://github.com/orgmeriemprismacat-del/verifactu/blob/fa5d8405af804b47b7f77efa827666231a6a28ce/documentacio/04-casos-us/UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md).

Regla de negoci **ja acordada**, sense nova decisió pendent de clau/estats. Implementació només EN BRANQUES; main continua sent el seu propi estat. Les dues migracions de traça/rebut són **preparades, no aplicades**. 22 PHP i quatre JavaScript amb sintaxi comprovada; models i proves funcionals UC107 **NO EXECUTATS**, ajornats al final. REGAL/AMICS continuen aparcats. Ni aquesta documentació ni els commits acrediten tancament global, integració, hosting, proves físiques, merge o desplegament.


### Tall final de la continuació UC107 — SUPERADA PARCIALMENT PER aquest estat

Main reconsultat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, sense canvis des del tall anterior.
Codi #990 `948475e2c53193938b207dc54d0fa2a4dfeb2087`; PACK/GRUP a #954 `eaa257cded13e621769ad017926ae97ce19ad886`; client CURS a #957 `720256a4b805d1f6c1547b44838570e31968a998`; manifest #967 `ae173a27d48cfe1950259f101a020a89033cb85a` (conservat també el seu test de staged dependencies concurrent).

Els cinc writers vigents disposen de locks acadèmics comuns. Els tres individuals tenen replay privat de comprovant; PACK/GRUP conserven el seu replay i afegeixen rebuts durables per component abans d'SMTP, sense tokens alternatius de producte. La consulta anònima queda 410; POST, versions de caché i mòdul WebCrypto/sessionStorage connectats. El journal UC106, els seus errors SMTP, migració i recuperació CLI es conserven; el rebut de capacitat és una responsabilitat separada.

**PASS executat: sintaxi 26 PHP + 4 JS**, parseig/paths JSON i invariants estàtiques. Els models individuals/de lot i el paquet funcional UC107 **NO s'han executat**, ajornats al final. Cinc workflows del head 948475e2c531 fallen amb cinc jobs steps=[]; cap execució de proves acreditada. Dues migracions preparades, NO aplicades. REGAL/AMICS aparcats, criteri fiscal/preu TALLER i validació física no certificats. No merge, deploy, FTP, DDL o flags.

[Implementació, procedència i límits revalidats](https://github.com/orgmeriemprismacat-del/verifactu/blob/948475e2c53193938b207dc54d0fa2a4dfeb2087/documentacio/04-casos-us/UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md). No presentar l'UC global com acabada per haver completat aquest lot candidat.


## 2026-10-16 · RAT-UC106-TRES-VIES-2026-10-16-01 · Conservar les tres vies existents de pagament

**RATIFICADA expressament per Meriem** el 16/10/2026: còpia de la inscripció amb enllaç; secretaria facilita l'enllaç generat des de la intranet quan es demana; accés des dels cursos del portal de l'alumne. És confirmació del comportament existent, no una elecció pendent entre canals.

**Motiu i alternativa descartada:** preservar les tres entrades i pagar sobre la matrícula/IDPAG originals; es descarta obligar a escollir secretaria o portal i tornar a inscriure's per recuperar un pagament. **SUPERADA PER aquesta ratificació** la qualificació d'aquesta elecció com a decisió funcional absent. No substitueix DEC-UC106-2026-10-16-01 ni la pausa UC-115.

**Traçabilitat i fonts revalidades:** [dossier de les tres vies](../../documentacio/04-casos-us/UC-106/05-tres-vies-acces-pagament-2026-10-16.md), publicat a #998 commit `c1b1d7cb2caec8ebe4b254c5df7b079943ca3afc`; blobs originals i codi-drive identificats al dossier. Portal: comprovació actual de sessió campus i titularitat USUARI abans d'emetre l'accés. Secretaria: permís vigent de `/alumnes/mostrar-alumne/`. L'enllaç no autoritza cobrament ni emissió fiscal.

**Estat independent:** DOCUMENTADA EN BRANCA, **no integrada a main**. Productors en desenvolupament a #998; consumidor PAY al mateix front propietari #1004, commit `bdcac772516511504e5c25a7f61389cf8b4d2011`, sense duplicar el selector. Writers/receipt/journal #990 continuen dependència. Proves locals sintètiques no equivalen a autenticació, MySQL, SMTP, navegador ni TPV d'entorn. Proves d'entorn ajornades fins al final del desenvolupament. No hi ha merge, desplegament, migració o flags autoritzats.

## 2026-10-16 — DEC-UC019-SECRETARIA-DEV-2026-10-16-01: cutover segur de secretaria

**Estat:** implementació tècnica integrada a main, amb cutover encara pendent de verificació i autorització, PENDENT de preflight MySQL/HTTP, notificacions i autorització de desplegament. La responsable ha demanat completar UC-019 per secretaria, **no** autoritzat activar PRE/PROD, enviar correus o modificar diners. No s'inventa una aprovació de finançament diferent de la confirmació d'afiliació FEUSOC ja existent.

**Contracte:** [DEC-UC019-SECRETARIA-DEV-2026-10-16-01](DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md). SIF journal REQUESTED → WEB CAS VALID_DESC(0→1/2) en InnoDB → SIF COMMITTED; SIF_ENV development i flag OFF per defecte, rols HMAC, sessió revalidada i CSRF, sense mutació fiscal/SMTP/enllaç. Mateix requestId de reintent després de timeout; les decisions contradictòries requereixen revisió. Dossier: [UC-019 secretaria](../../documentacio/04-casos-us/UC-019/2026-10-16-secretaria-dev-segura.md). #906/#907 són fonts històriques independents; no s'han editat. El tall no declara UC-019/019a/019b operatives ni desplegades.


### Continuació UC-019 de secretaria i comunicació — 16/10/2026

Mateixa DEC-UC019-SECRETARIA-DEV-2026-10-16-01 i mateixa #987: cua de pendents, revalidació de font després del claim SMTP, accés xifrat a matrícula usoc2 de 24 h i regeneració autoritzada integrats en codi a main des de #1004. SUPERADA PER aquesta continuació la qualificació del productor/receptor com a codi absent. És accés precheckout, sense PaymentLink comercial ni autorització de càrrec. Proposta tècnica subjecta a revisió de cutover; gates OFF, DEV/QA únicament, sense activació. [Codi, proves i límits](../../documentacio/04-casos-us/UC-019/2026-10-16-secretaria-implementacio-comunicacio.md). Denegació comunicada no equival a repricing documental AP/ordinari; #963 deixa 4–8 fora i cal reconciliació UC-020/116. No declarar el recorregut global complet ni donar per aplicades migracions o validació fiscal.


**Integració del codi UC-019 (17/10/2026):** la decisió es conserva a main amb secretaria restringida a DEV i flags OFF; la integració del repositori no equival a DDL aplicada, avisos SMTP, factures, cobrament ni validació fiscal/operativa. No s'ha autoritzat deploy.


## 2026-10-24 · UC-130: increment independent, sense activació

Implementació parcial segons l’encàrrec exprés UC-130: consumir les decisions
DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01 i DEC-UC130
-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 / -CONFIRMACIO-CONJUNTA-2026-10-24-03
/ -BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04, llegides a
[PR #1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301), encara OPEN/DRAFT, NO MAIN.
Cap regla nova aprovada implícitament. Model SQL candidat PENDENT REVISIÓ,
no aplicat; numeració encara proposada. Helper #1310 reutilitzat literalment,
política pura de bloqueig, preview de composició, port de lectura i maqueta
P0–P6 sintètica. [Abast, SHA, proves i bloquejos](../../documentacio/04-casos-us/UC-130/11-implementacio-independent-i-bloquejos-2026-10-24.md).
17 comprovacions de navegador sintètic PASS; PHP/MySQL/auth/CSRF/SIF NO EXECUTATS.
Coordinador i adaptadors reals ABSENTS; UC-130 global INCOMPLETA, NO DESPLEGADA.
No merge, DDL aplicada, flags, FTP ni operacions econòmiques.


## 2026-10-24 · UC-130: continuació de pantalla i persistència (mateixa PR #1315)

Encàrrec explícit de la responsable: «vull que implementis aquest apartat de la intranet».
Implementació de les mateixes decisions UC130 -01/-02/-03/-04 de #1301, sense
reobrir-les ni crear permisos fiscals. **SUPERADA PARCIALMENT PER aquesta continuació**
la fotografia anterior «només maqueta / coordinador i adaptadors absents».
Pantalla real P0–P6, API autenticada amb rols reals/CSRF, repositori i servei
comercial MySQL, versions/pactes/journal, adaptadors de lectura INTRA/WEB/SIF i
derivació econòmica implementats en branca.
[Fitxers, comportament, fonts i límits](../../documentacio/04-casos-us/UC-130/13-pantalla-i-backend-persistent-2026-10-24.md) ·
[GI-01..54 i verificació local](../../documentacio/04-casos-us/UC-130/14-matriu-verificacio-implementacio-2026-10-24.md).
Proves PHP/MySQL8/concurrència/navegador locals amb fixtures, no hosting ni
SIF real. Confirmar falla tancat sense fencing autoritatiu; nous enllaços
requereixen consum/verificació del snapshot comercial pel propietari econòmic.
Aquests dos protocols resten dependències d’integració, no noves regles aprovades
implícitament. DDL comercial candidat preparat/provat només en BD sintètica.
No flags activats, migració operativa, merge, FTP ni desplegament.
Tractament postcobrament: PENDENT VALIDACIÓ FISCAL.


## 2026-10-24 · UC-130: protocol candidat, adscripcions reprenables i handoff

La responsable demana continuar la implementació; mateixos requisits funcionals
-01/-02/-03/-04, sense nou permís fiscal ni autorització de desplegament.
[DEC-UC130-RECEIPT-FENCE-2026-10-24-05](DEC-UC130-RECEIPT-FENCE-2026-10-24-05.md)
és **PROPOSADA/PENDENT REVISIÓ TÈCNICA**: codi i tests locals del protocol
global amb27triggers SIF, MDL, mutex, primari i permisos verificats, sense DDL/grants
operatius. Els triggers serialitzen escriptors també fora d'una confirmació;
cal validar càrrega i operació abans d'activar.
Implementats també locks de fonts WEB, verificació InnoDB comercial, registre
UC107 reprenable sense duplicar/cancel·lar matrícules, outbox de snapshots i
verificació d'un intent econòmic real amb prova de receptor/import/edició exactes.
[Estat de codi, regressions i prova HTTP integrada](../../documentacio/04-casos-us/UC-130/16-coordinacio-handoffs-uc107-i-http-integrat-2026-10-24.md).
La qualificació «només callback/no HTTP complet» anterior queda SUPERADA
PARCIALMENT PER aquesta continuació. El consumidor automàtic per crear nous
enllaços amb aquesta versió segueix sent dependent dels owners econòmics;
cap ACK no s'equipara a cobrament. Postcobrament PENDENT VALIDACIÓ FISCAL.
NO MERGE / DDL operativa / FLAGS / FTP / DEPLOY.


## 25/10/2026 — UC130: consum econòmic, consentiment inicial i preparació d’entorn

[DEC-UC130-CONSUM-OWNER-2026-10-25-06](DEC-UC130-CONSUM-OWNER-2026-10-25-06.md): proposta tècnica implementada per revisió de l’encàrrec autoritzat, sense política fiscal nova ni autorització operativa. #1315 incorpora el pont Intranet i el paquet/preflight; una PR acompanyant sobre l’owner #976 incorpora la prova UC130 al servei canònic CURS, consentiment immutable i launch DEV. Preserva IDPAG, imports WEB històrics, saldo/fons/callback canònics i les fronteres dels descomptes especialitzats. RequestId econòmic estable per recuperar fraccions després d’un resultat incert; cap atomicitat distribuïda promesa.

SUPERADA PARCIALMENT PER aquesta continuació la nota anterior que deixava el consumidor íntegrament sense implementació: hi ha codi i proves locals acotades en la PR acompanyant, encara no integrats a main. No equival a GO global, hosting verificat ni desplegament. El protocol global -05 continua pendent revisió tècnica/càrrega; postcobrament pendent validació fiscal. Sense merge, DDL/grants operatius, flags, FTP o deploy.


## 25/10/2026 — Formularis UC115 ajornats i tancament del paquet UC130

[DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08](DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08.md): la responsable respon «continua» a la proposta concreta de desactivar temporalment els formularis de llista d’espera. Avís sense captació i handlers sense enviament, preservant contacte existent, altes/pagaments ordinaris i ajornament UC115. Cap endpoint legacy restaurat ni gate relaxat. Implementació a #1318, documentació/dependència a #1315; cap integració a main ni autorització operativa.

Confirmació posterior de -08: «vale ho ajornem ara i després ho farem, per ara continua amb el que queda» i «Continua amb la preparació local; connectarem DEV després». Es manté la pausa UC115 i s’acota aquesta continuació a reparacions, proves i integració preparatòria locals, sense connexió ni activació al hosting.

## 25/10/2026 — Revisió tècnica i reconciliació local UC130

[DEC-UC130-REVISIO-INTEGRACIO-PREFLIGHT-2026-10-25-09](DEC-UC130-REVISIO-INTEGRACIO-PREFLIGHT-2026-10-25-09.md): continuar localment segons la resposta expressa de la responsable. Reparacions d’espera MDL i preflight de servidor/identitats, mesura sintètica de contenció i assaig aïllat de reconciliació sobre #1099, sense autorització operativa ni canvi fiscal.

## Annex històric preservat del companion anterior

Fotografia literal dels registres addicionals de #1318 i de l’assaig inicial. Es conserva per traçabilitat; la dependència activa i la revisió local queden SUPERADES PER -09, dossier23 i #1319. No reobre cap aprovació operativa ni substitueix els registres canònics anteriors.


## 25/10/2026 — UC130: consum econòmic, consentiment inicial i preparació d’entorn

[DEC-UC130-CONSUM-OWNER-2026-10-25-06](DEC-UC130-CONSUM-OWNER-2026-10-25-06.md): proposta tècnica implementada per revisió de l’encàrrec autoritzat, sense política fiscal nova ni autorització operativa. #1315 incorpora el pont Intranet i el paquet/preflight; una PR acompanyant sobre l’owner #976 incorpora la prova UC130 al servei canònic CURS, consentiment immutable i launch DEV. Preserva IDPAG, imports WEB històrics, saldo/fons/callback canònics i les fronteres dels descomptes especialitzats. RequestId econòmic estable per recuperar fraccions després d’un resultat incert; cap atomicitat distribuïda promesa.

SUPERADA PARCIALMENT PER aquesta continuació la nota anterior que deixava el consumidor íntegrament sense implementació: hi ha codi i proves locals acotades en la PR acompanyant, encara no integrats a main. No equival a GO global, hosting verificat ni desplegament. El protocol global -05 continua pendent revisió tècnica/càrrega; postcobrament pendent validació fiscal. Sense merge, DDL/grants operatius, flags, FTP o deploy.


## 25/10/2026 — UC130: resolució de dependències PAY i migració històrica compatible

[DEC-UC130-PAQUET-MIGRACIONS-2026-10-25-07](DEC-UC130-PAQUET-MIGRACIONS-2026-10-25-07.md): instrucció expressa de resoldre els bloquejos de codi/paquet/migració. Promoció individual de dependències absents de main/#1099 amb procedència i preservació dels deltes de #976/#1318; tancament PACK i retorns privats PAY. Prelude nou de migració i validació d'esquema preservant SQL/hashes històrics, dades i UUID de factura. Cap política fiscal nova. [Dossier 21](../../documentacio/04-casos-us/UC-130/21-resolucio-dependencies-migracions-2026-10-25.md) amb proves i límits.

SUPERADA PARCIALMENT la nota de fonts absents/outbox omès del dossier 20 segons les evidències noves; conservar el tall anterior. Runner complet i builder locals no equivalen a hosting verificat ni desplegament. Sense merge, operacions fiscals, DDL/grants operatius, flags o FTP.


## 25/10/2026 — Formularis UC115 ajornats i tancament del paquet UC130

[DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08](DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08.md): la responsable respon «continua» a la proposta concreta de desactivar temporalment els formularis de llista d’espera. Avís sense captació i handlers sense enviament, preservant contacte existent, altes/pagaments ordinaris i ajornament UC115. Cap endpoint legacy restaurat ni gate relaxat. Implementació a #1318, documentació/dependència a #1315; cap integració a main ni autorització operativa.

## 25/10/2026 — Continuació local i reconciliació UC130 sobre #1099

La responsable confirma l’ajornament UC115 i indica «Continua amb la preparació local; connectarem DEV després». [DEC-UC130-REVISIO-INTEGRACIO-PREFLIGHT-2026-10-25-09](DEC-UC130-REVISIO-INTEGRACIO-PREFLIGHT-2026-10-25-09.md): reparacions MDL, preflight i assaig de reconciliació amb proves locals; [dossier23](../../documentacio/04-casos-us/UC-130/23-revisio-tecnica-integracio-local-2026-10-25.md). El companion reconciliat es revisa sobre #1099 en substitució del basat en #976, sense fusionar cap PR ni canviar les branques propietàries. Cap política fiscal nova ni actuació al hosting.

## 26/10/2026 — Integració del codi Intranet UC130, sense activació

[DEC-UC130-INTEGRACIO-CODI-INACTIU-2026-10-26-10](DEC-UC130-INTEGRACIO-CODI-INACTIU-2026-10-26-10.md): la petició «podem fusionar doncs la branca amb main?» s’aplica únicament a #1315 com a integració de desenvolupament inactiu. Es documenta el criteri local amb CI encara no executada; merge normal amb SHA esperat, sense bypass de regles. #1099/#1319, DEV, fiscalitat postcobrament, DDL/grants/flags i desplegament continuen fora de l’abast.

## 26/10/2026 — Checkout UC130 selectiu sobre main

[DEC-UC130-CHECKOUT-SELECTIU-MAIN-2026-10-26-11](DEC-UC130-CHECKOUT-SELECTIU-MAIN-2026-10-26-11.md): davant «però aquest sí l’hauriem de tenir preparat toncs», continuar el checkout com a part de l’apartat UC130. Port selectiu del consumidor provat a #1319 sobre main, mantenint els interiors i contractes actuals de main; no fusió en bloc de #1099/#1319. Proves/paquet del nou arbre i eventual integració de codi inactiu segons l’encàrrec de fusió, sense actuacions operatives.


## 2026-10-25 · UC-020/020a–d: consolidació tècnica candidata, sense nova regla

Traça de les decisions ja aprovades `DEC-UC020-FALLBACK-2026-10-16-01`, `DEC-UC020C-2026-10-17-02` i UC107 V2: [consolidació, SHA reals i proves natives](../../documentacio/04-casos-us/UC-020/2026-10-25-consolidacio-tecnica-main.md). Base `main@175bb506144a2b13223f310a83e5a79e8eb4536f`; codi en branca `integration/uc020-complete-20261025`, commit `f1875b34bd0a11634279fd6c1ee5a2e130537711`. Integra selectivament #1306 i #973, preservant UC107/116 i ACUM0/1. 16 runners PHP principals (66 casos preview), 39 documentals i regressions promocionals executats; fonts i logs versionats. No equival a integració a main ni verificació d'entorn.

**Cap nova aprovació funcional/fiscal:** es mantenen pendents de #1304 elegibilitat/prova documental, custòdia/retenció, mapa d'autoritzacions, emissor de consentiment, provider privat i fence intercanal, qualificació provisional→checkout, notificació neutra i fiscalitat. S'assenyala explícitament l'adaptació privada encara condicionada, sense camuflar-la com a simple prova d'entorn. Sense merge, DDL, flags, FTP o desplegament. Les fotografies històriques de proves pendents queden superades només per les execucions i blobs del dossier nou.

### 25/10/2026 · UC020b: fallades PDO i COMMIT incert corregits

Sense nova regla funcional: continuació del contracte existent de fail-closed i recuperació per clau estable, a #1317, codi `de55834ef89abdb198535f1da2b9e484bdc84e13`. [Dossier 60: fonts exactes, baselines FAIL i resultats natius](../../documentacio/04-casos-us/UC-020b/60-lectures-silencioses-commit-incert-2026-10-25.md). Writer WEB no confon error SQLSTATE amb absència; excepcions COMMIT de deu serveis/17 punts SIF obliguen reconciliació igual que el retorn false; la neteja no oculta l'error primari. Bateria documental 40/40, Node 27/27, sense MySQL/hosting/E2E. Cap nova aprovació d'elegibilitat, retenció, permisos, consentiment, fiscalitat, provider privat o pas provisional→checkout. Main intacte, sense DDL, flags ni desplegament.

### 25/10/2026 · UC020b: comprovació executiva dels efectes econòmics

Continuació de #1317, codi `308bd54d6fb5e1c737176c0d8320352ab5bc6963`: [dossier 61 i evidència per blob](../../documentacio/04-casos-us/UC-020b/61-barrera-economica-executable-2026-10-25.md). No es creen criteris d'elegibilitat o autoritzacions nous: s'implementa la comprovació d'absència d'efectes ja exigida abans del repricing, independentment dels UUID nuls a l'operació. Preflight/CAS/finalització consulten els ledgers canònics; intake/preflight/CAS revaliden PAGAMENT WEB. IDPAG reservat no equival a cobrament i es manté suportat, amb consulta del ledger del pagador. 41 runners documentals i 27 Node PASS; 28 negatius d'integració fallaven a la baseline exacta anterior. El guard és necessari però no prova un fence intercanal: provider privat i decisions pendents continuen obligatoris. Sense merge, DDL, flags, FTP, desplegament o qualificació d'entorn.

### 26/10/2026 · UC020: reconciliació de main i contracte de resposta final

Continuació tècnica de #1317, sense nova regla funcional/fiscal: [dossier 62 i procedència per fitxer](../../documentacio/04-casos-us/UC-020b/62-reconciliacio-main-i-respostes-finals-2026-10-26.md). Main entrant `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` reconciliat **dins la branca de treball**, commit `c39c915ed441cb9e39dceb2bd8dcc02a09dfcb56`, preservant checkout UC130 i controls PDO UC020. Codi `9d3280777fefc8065ffdc558cec06307c969e619`: WEB/DONE/outbox/client/gate/UI exigeixen la mateixa petició de negoci; cURL no executa si falla l'aplicació d'opcions. Vuit runners fallen sobre la baseline productiva exacta i passen al candidat; suite documental 42/42, Node 27/27, UI 40/40, lint 16/16. Reconciliació provada amb 16 runners, preview66/saldo67 i tres suites pures UC130. Els 49 paths protegits continuen idèntics a main. Les decisions UC130 -10/-11 no autoritzen fusionar #1317 ni aproven cap criteri UC020b. Provider privat, consentiment, grants, retenció, fence intercanal, pas provisional→checkout, notificació i validació fiscal continuen condicionats; proves d'entorn pendents. Sense merge a main, DDL, flags operatives, FTP o desplegament.

### 26/10/2026 · UC020b: connexió del binder i outbox autoritzable

[DEC-UC020B-CONNEXIONS-PROJECCIO-2026-10-26-02](DEC-UC020B-CONNEXIONS-PROJECCIO-2026-10-26-02.md), **PROPOSADA TÈCNICAMENT / IMPLEMENTADA EN BRANCA PER REVISIÓ**, codi `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`. L'encàrrec de continuar autoritza completar les connexions, no assignar permisos o aprovar polítiques. [Dossier 63](../../documentacio/04-casos-us/UC-020b/63-binder-i-outbox-connectats-2026-10-26.md): nova acció de binding amb grant propi sense defaults i outbox HTTP opcional només per notificació explícita, reutilitzant serveis/taules. SUPERADA PARCIALMENT la nota anterior de connexió d'outbox absent; continua sense plantilla/provider operatius aprovats. 43 runners documentals, fàbrica real amb PDO simulat 59/59, 27 Node, UI 46/46 i 15 lints PASS. Provider/emissor, assignacions de grants, contracte provisional→checkout, prova mínima i fiscalitat continuen condicionats. **Precisió de retenció:** els tres mesos des de la resolució ja són vigents a UC116; només final de mes/excepcions/detall normatiu continuen oberts. No bloqueja tot el codi de projecció per una ambigüitat de purga. Cap grant, DDL, flag operativa, merge a main, FTP o desplegament executat.

**Aclariment posterior de fonts (26/10):** la responsable indica «si no esta en les decisions documentades ni en el codi origen no deuen estar». No aporta ni aprova regles externes noves. [Contrast de vuit fitxers i blobs](../../documentacio/05-proves-i-evidencies/UC-020b/2026-10-26-binder-outbox-composition/source-clarification.json): origen acredita revisió manual, tipus/tarifes i fallback, però assigna IDPAG abans de crear la inscripció. No s'hi recuperen els grants UC020B_*, el comprovant de consentiment actual o la qualificació INSCRIPCIO/IDPAG=0→UC116_DOC. **PENDENT DE DECISIÓ** per als punts realment absents, sense inferir-ne aprovació ni reactivar GET/SMTP llegat. Aclariment documental, cap canvi de runtime; proves del codi anterior no repetides.

### 26/10/2026 · Correcció expressa de la responsable: inscripció ordinària i denegació sense reacceptació

[DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03](DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md), **ACORDADA**. La responsable confirma que no hi ha una nova acceptació de preu: es valida/denega, s'aplica la tarifa corresponent i s'informa; si després no vol fer el curs, es tramita la baixa habitual. Els permisos els concedeix/revoca ella; l'alta sense IDPAG és un error a corregir amb el mecanisme canònic. Justificants segons les fonts existents i eliminació al termini de tres mesos, sempre. Confirmació posterior expressa: si no existeix el dia homòleg, últim dia del tercer mes (31 de gener → 30 d’abril). **SUPERADES PER -03** les exigències de reacceptació d'UC020b/UC116 i la provisional nova IDPAG=0 dels dossiers anteriors. Es mantenen autorització, idempotència, bloqueig de cobrament abans de completar la projecció, privacitat i reconciliació davant efectes econòmics. Cap execució operativa autoritzada.

**Implementació de -03:** codi `3b7cef6d9dc2a0f739ac882c1b6697d889148bb2`, [dossier 64](../../documentacio/04-casos-us/UC-020b/64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md). Alta IDPAG canònica, payload administratiu V2 sense consentiment, checkout/projecció AP i ordinària, administració de grants i retenció obligatòria amb últim dia del tercer mes. Recuperació després d’eliminació verificada i de DELETE_AFTER nul antic, sense allargar la conservació. 44/44 documentals, 16/16 integració (preview66/saldo67/4000), 12/12 UC116 (355), 27/27 Node i 65/65 lints PASS. Dels 49 paths protegits, 40 són idèntics; nou serveis UC116 canvien expressament per -03. No queden pendents de decisió els punts aclarits per la responsable. Provider privat concret i lliurament UC020b continuen sent codi pendent, no falses decisions de negoci ni només proves d’entorn. Sense merge a main, DDL, flags operatives, FTP, purga d’entorn o desplegament.


## 26/10/2026 — UC-008: implementació local del contracte existent

Traça d’encàrrec **UC008-IMPLEMENTACIO-2026-10-26**: «implementa el cas d'us uc-008».
S’apliquen els requisits del dossier UC-008 i #733: obertura manual al SIF,
permisos/CSRF existents, journal i conflicte de replay després de reobertura
o criteri divergent. Sense decisió fiscal nova ni aprovació d’activació.
[Abast, alternatives i dependència #864, proves i límits](../../documentacio/04-casos-us/UC-008/15-implementacio-panell-i-replay-2026-10-26.md).
Canvis locals; CI, integració i acceptació d’entorn no acreditades.


### Continuació UC008-IMPLEMENTACIO-2026-10-26

«fes»: reconciliació local del front #864 amb l'obertura manual existent,
57 regressions Node natives PASS i navegador PASS. Contrastada #1176 com
candidata separada, sense absorbir ni aprovar el seu ledger experimental.
[Procedència, SHA, control negatiu i bloqueig de hosting](../../documentacio/04-casos-us/UC-008/15-implementacio-panell-i-replay-2026-10-26.md#continuació-reconciliació-864-sobre-el-panell-local).
Hosting no verificat: xarxa no permet hosts PrisMa i no hi ha credencials
configurades. Sense merge, flags, DDL, FTP o desplegament.


### UC008-CONTINUACIO-2026-10-26 — Port selectiu del contracte existent

«continua»: preparar revisió a GitHub i avançar proves de #1176. Es reutilitzen
els tres components del propietari #920 via #1176, amb traçabilitat exacta i
regressions de journal/col·lació/callers. Substitueix el guard local mínim del
dossier 15; no aprova el ledger experimental ni modifica criteris fiscals.
[Fonts, alternatives, proves i límits](../../documentacio/04-casos-us/UC-008/26-consolidacio-core-i-proves-natives-2026-10-26.md).
Proposta de codi en branca per revisió; no merge ni activació.


### UC008-CONTINUACIO-2026-10-26 — HTTP local i error boundary

Nova continuació expressa «continua»: prova del consumidor de launch i del
circuit HTTP amb sessió/rol/CSRF reals sobre fixtures locals; 17/17 PASS.
Reproduït i corregit el retorn de diagnòstics interns de PDO al panell; es
conserven les denegacions funcionals i s'emet 503 genèric per errors inesperats.
Cap regla fiscal o aprovació del ledger durable; mateix encàrrec d'implementació.
[Control negatiu, cobertura i límits](../../documentacio/04-casos-us/UC-008/27-http-sessio-csrf-i-errors-2026-10-26.md).
Sense merge, configuració operativa ni desplegament.


### UC008-CONTINUACIO-2026-10-26 — Recuperació: prova i proposta, no aprovació

Lectura d'identitat #1176 provada amb MySQL real: 7/7 PASS, sense acreditació
de payload. [Contracte concret de binding/transacció](DEC-UC008-RECOVERY-BINDING-PROPOSADA-2026-10-26.md)
**PROPOSAT / PENDENT DE DECISIÓ**. Les continuacions autoritzen preparar i
revisar la proposta, no aprovar ni activar el ledger.
[Fonts i abast exacte](../../documentacio/04-casos-us/UC-008/28-revisio-recuperacio-i-decisio-2026-10-26.md).


## 26/10/2026 — UC008: comprovació de resposta incerta aprovada per a local

La responsable respon «si m'agrada aquesta comprovacio» a l'explicació del
cas «Resoldre» amb connexió tallada i a la petició d'implementar/provar només
en local. [DEC-UC008-RECOVERY-BINDING-2026-10-26](DEC-UC008-RECOVERY-BINDING-PROPOSADA-2026-10-26.md)
passa a ACORDADA per a aquest desenvolupament i proves sintètiques. SUPERADA
la seva marca PENDENT només en aquest abast. Mantenir bloqueig davant manca
de prova i cap reintent automàtic. La proposta antiga de #1176 no s'activa
ni se n'aprova el DDL del hosting; retenció operativa i desplegament separats.


### Implementació local de la comprovació UC008 aprovada

[Increment 29](../../documentacio/04-casos-us/UC-008/29-comprovacio-atomica-aprovada-2026-10-26.md):
reserva mínima, marca conservadora d'intent, claim/mutació/journal/binding/
finalització amb un PDO i una transacció, OPEN inclòs. Consulta de contingut
exacte i bloqueig de resultats no acreditats, sense reintent automàtic.
22 MySQL + 10 HTTP de recuperació PASS; 124 regressions anteriors PASS.
La migració nova només s'ha aplicat a fixtures. Cap flag/configuració del
hosting, SQL històric, merge o desplegament. Retenció i cutover operatius pendents.

## 2026-10-26 · DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01 — regla preexistent de tres intents i incidència

Confirmació expressa de la responsable de la regla documentada a UC077: retry limitat de cua (3 intents totals per defecte segons contracte existent) i, en esgotar-lo, incidència/revisió; resultats remots incerts no s'autoreenvien. [Regla, procedència i rectificació del dictamen](../../documentacio/04-casos-us/UC-054/2026-10-26-regla-vigent-reintents.md). **SUPERAT PARCIALMENT** el bloqueig del dictamen anterior que exigia tornar a decidir la política de reintents a partir d'una proposta d'alertes. No s'alteren els llindars ni s'aproven salts de cadena, reobertura de DEAD_LETTER, flags, entorn o desplegament. La integració de #1297 queda autoritzada per la responsable si la certificació de tota la UC054 és positiva; no és una autorització operativa AEAT.


### 26/10/2026 · UC020b: connexions tècniques completades, sense nova decisió de negoci

**SUPERADA PARCIALMENT PER aquesta implementació** l’afirmació del tall -03/dossier64 que faltaven el provider concret de sis hooks i el lliurament UC020b: [dossier 65](../../documentacio/04-casos-us/UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md), codi `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`. Provider amb tarifes/historial/rebuts canònics, mutex comú i barrera central en els writers financers; worker existent amb revalidació de traça/destinatari i avís del resultat sense reacceptació. Inspector read-only preparat per dades antigues. Marcadors de factura NULL/buit/zero segons la decisió compartida UC001 ja acordada; dades corruptes 503. Main `33f16191…` reconciliat a la branca preservant UC009/054 i totes les entrades de manifest; original/codi-drive i ownership UC130 intactes. **Desenvolupament complet en candidata per les regles aprovades:** 46 runners documentals (provider117), 16 integració (preview66/saldo67/4000), 12 UC116 (359), 7 addicionals, 27 Node i 110 lints PASS. Ni integrat a main ni verificat al hosting ni desplegat. Comprovar dades antigues reals i qualificar entorn continua separat; cap DDL/flags/grants/SMTP/FTP/purga real. Les regles de -03 no es tornen a sotmetre a decisió.

### UC008 — reconciliació de main i verificació de concurrència

Main `33f16191f` incorporat només a la branca #1336, preservant la decisió
UC054. Deadlock S→X d'actor reproduït i corregit amb lock X directe i ordre
uniforme, sense retries de mutació. Normalització de zeros fraccionaris PDO
per al rellotge MySQL de segons i fixture UC005 pel camí auditat; cap guard
fiscal relaxat. 22 proves atòmiques i 152 regressions ampliades PASS.
[Detall, control negatiu i abast](../../documentacio/04-casos-us/UC-008/29-comprovacio-atomica-aprovada-2026-10-26.md).
Sense fusió de #1336 a main ni actuacions al hosting.


## 26/10/2026 — DEC-UC008-INTEGRACIO-INACTIVA-2026-10-26

**ACORDADA.** La responsable indica expressament «revisa i fusiona la pr doncs»,
referida a #1336. Autoritza revisar i integrar a main el codi inactiu d'UC008.
SUPERADA només la limitació anterior de no fusionar #1336; continuen pendents
l'activació, retenció operativa, DDL del hosting i desplegament. No es modifica
cap criteri fiscal ni s'integra el prototip de #1176. Alternativa descartada:
deixar el codi revisat indefinidament en esborrany malgrat l'encàrrec explícit.

Revisió del codi 524cbe785: transacció compartida, permisos/CSRF, identitat i
integritat del rebut, bloqueig conservador, migració additiva i flag OFF.
Sense conflictes amb main 33f16191f ni comentaris de revisió pendents.
Reexecució local: 22/22 atòmiques i 57/57 panell; regressions ampliades segons
l'informe UC008/29 i reexecució prèvia a la fusió. CI HTTP 40298958394, job
121491834073: failure sense passos ni logs, causa no determinada. La fusió
normal queda condicionada a les regles que GitHub apliqui; sense bypass ni
modificació de proteccions. Estat: DOCUMENTAT, IMPLEMENTAT i PROVAT local;
no acreditat per CI ni VERIFICAT al hosting ni DESPLEGAT.

## 26/10/2026 — UC-077: implementació local de cua, reintents i dead-letter

Encàrrec exprés «implementa el cas d'us uc-077». [DEC-UC077-WORKER-2026-10-26-01](DEC-UC077-WORKER-2026-10-26-01.md): contracte tècnic proposat i implementat localment per revisió, sense inventar aprovació fiscal. REJECTED → DEAD_LETTER amb resposta conservada; retry només acreditadament anterior al transport; errors desconeguts/SQL a REVIEW; incidents, journal i event d'alerta PENDING atòmics i deduplicats. [Dossier i proves](../../documentacio/04-casos-us/UC-077/README.md). PHP/SQLite locals; MySQL/AEAT/hosting pendents. No merge, activació, DDL operativa, SMTP ni deploy.

### Continuació UC-077 del 26/10/2026 — consumidor de panell i MySQL local

Resposta expressa «continua», mateix [DEC-UC077-WORKER-2026-10-26-01](DEC-UC077-WORKER-2026-10-26-01.md). Projecció d'events al panell amb rols explícits i auditoria, dry-run i flag OFF; sense SMTP ni nous rebuts UC-058. 109 migracions en MySQL8 temporal, 59 tests PASS, dos processos i crash forçat abans de resposta amb transport sintètic. [Dossier i límits](../../documentacio/04-casos-us/UC-077/02-validacio-mysql-i-alertes-panell-2026-10-26.md). SUPERADA PARCIALMENT la fotografia inicial de MySQL i consumidor pendents; no equival a AEAT/hosting verificat, CI GitHub executada, main integrat o desplegament.

### Continuació UC-077 del 26/10/2026 — preflight coherent i paquet verificat

Nou «continua», mateix DEC-UC077-WORKER-2026-10-26-01. Reconciliació selectiva de la dependència #924 OPEN/DRAFT per REVIEW, capçal DEAD_LETTER, HOLD i rellotge MySQL; font i adaptacions registrades. 71 proves MySQL/HTTP local PASS, política 45/45 i head 6/6; paquet passiu de 2.690 fitxers amb dependències/sintaxi verificades. [Dossier](../../documentacio/04-casos-us/UC-077/03-preflight-i-paquet-local-2026-10-26.md). Sense nova ratificació operativa, AEAT/hosting/CI verificats, merge, flags o deploy.

### Continuació UC-077 del 26/10/2026 — reintent amb rellotge BD i reposició idempotent d'alerta

Mateix encàrrec «continua» i DEC-UC077-WORKER-2026-10-26-01: data RETRY calculada amb MySQL, i event absent recuperable en reutilitzar la petició original d'una incidència, sense duplicar OPEN o substituir evidència corrupta. 75 casos MySQL/HTTP PASS i paquet reconstruït/verificat. [Dossier i límits](../../documentacio/04-casos-us/UC-077/04-recuperacio-alertes-i-retry-clock-2026-10-26.md). Credencials DEV/AEAT no disponibles en aquesta tasca; sense reparació massiva, reprocessament DLQ, merge, flags o deploy.

### Continuació UC-077 del 26/10/2026 — coherència de reconciliació d'evidències

Mateix «continua» i DEC-UC077-WORKER-2026-10-26-01: resposta/traça del camí d'evidència alineades amb SENT/DEAD_LETTER i incidència terminal oberta; projecció dels bloquejos UC005 del worker amb vincle de cua. 89 casos locals PASS, 13 d'evidència, sense permisos fiscals nous. [Dossier i evidència](../../documentacio/04-casos-us/UC-077/05-reconciliacio-evidencies-i-projeccio-2026-10-26.md). Paquet verificat, sense main, AEAT/hosting real, activació o desplegament.

### Continuació UC-077 del 26/10/2026 — preservar HOLD amb resultat/termini incert

Mateix «continua» i DEC-UC077-WORKER-2026-10-26-01: només AeatNotSentException permet el delay ordinari; resultat remot o espera invàlids conserven HOLD, sense perdre un resultat fiscal conegut. La reconciliació no allibera el bloqueig global. 92 casos locals PASS i paquet verificat. [Dossier](../../documentacio/04-casos-us/UC-077/06-hold-i-respostes-incertes-2026-10-26.md). No nova aprovació de desbloqueig, activació o desplegament.

## Integració sobre main actual — 26/10/2026

Mateix encàrrec de continuació. Base cf062bc, preservant UC009/054 (#1297) i UC008. La comprovació del claim d'enviament se separa de la integritat immutable per permetre la reconciliació en REVIEW amb el registre exacte bloquejat. La lectura PDO prèvia a SOAP manté el retry acotat de main; el nou contracte d'excepció certificada només afecta el transport. Concreció tècnica PROPOSADA/PENDENT DE DECISIÓ, sense ratificació ni alteració fiscal aprovada. Es conserva la validació de fraccions de zeros del rellotge incorporada a main.

[Dossier final i límits](../../documentacio/04-casos-us/UC-077/07-integracio-main-i-lliurament-2026-10-26.md). El gate de procedència UC009 continua NO-GO (fotografia anterior), encara que les proves funcionals passen. Sense merge, desplegament ni activació.

## Continuació de procedència i confirmació d'entorn — 26/10/2026

Confirmació expressa de la responsable: «de moment no tens cap entorn per utilitzar. quan tingui tot el proces de compra implementat, penjare el codi i despres et donare acces a l'entorn». Estat ACORDAT per a la seqüència de treball: validació d'entorn ajornada fins a completar compra, pujada del codi per la responsable i accés posterior. No demanar novament credencials ni interpretar-ho com aprovació de merge, activació o desplegament.

Revisió tècnica local de procedència de la candidata mitjançant capa additiva, manifest històric immutable, hashes d'origen/main/candidata i comprovació completa de fonts declarades. Mode explícit --uc077-candidate; default històric preservat. Eina tècnica de revisió PROPOSADA sota DEC-UC077-WORKER-2026-10-26-01, sense ratificació fiscal ni autorització operativa. [Dossier i evidències](../../documentacio/04-casos-us/UC-077/08-procedencia-candidata-i-validacio-ajornada-2026-10-26.md). 25/25 controls locals, 16/16 mutacions negatives i 8/8 self-test del runner. CI anterior fallida sense passos/runner en les mostres inspeccionades; cap PASS de CI atribuït.

## Tancament de cobertura d'implementació UC077 — 26/10/2026

Encàrrec exprés «continua finss a tenir tot el cas dus implementat». Completar revisió de tots els requisits i límits autoritzats, sense inventar validació d'entorn. Correcció tècnica local: flags desconeguts/duplicats rebutjats abans de bootstrap al worker; publicador amb duplicats rebutjats i diagnòstic fix que no exposa advertiments INI ni detalls d'excepcions. Proposta tècnica dins DEC-UC077-WORKER-2026-10-26-01; no és nova ratificació fiscal ni aprovació operativa. [Matriu completa, ordres i dependències](../../documentacio/04-casos-us/UC-077/09-cobertura-completa-implementacio-2026-10-26.md). Validació d'entorn continua ajornada per la responsable.

## UC077 — aprovació expressa d'integració a main (26/10/2026)

[DEC-UC077-MERGE-2026-10-26-01](DEC-UC077-MERGE-2026-10-26-01.md), **ACORDADA**. La responsable ordena «fusiona'l amb el main» sobre la PR #1340 després de conèixer implementació, proves i pendents. Autoritza integrar el codi revisat inactiu; SUPERADA només la prohibició/ratificació pendent de merge de DEC-UC077-WORKER-2026-10-26-01 i dossiers previs. Cap aprovació fiscal externa, flags, migracions operatives o deploy. CI sense proves executades en els jobs inspeccionats; no s'inventa PASS ni es poden eludir proteccions GitHub. Main revisat cf062bc, capçal de codi 486d611e. Gate candidat repetit després del registre; resultat de fusió pendent de la resposta de GitHub. Entorn ajornat segons la responsable.

## 2026-10-26 — Traçabilitat d'execució UC-044 sobre contracte vigent

La responsable demana «acabem la implementació del cas d’ús uc-044» en la
sessió Codex del 26/10/2026. Es completa el manteniment del mapping documental
segons el contracte WEB↔SIF d'11/10 (vigència aclarida 14/10), sense nova regla
fiscal ni ampliació de permisos sobre factures o matrícules. El bloqueig
compartit `FOR SHARE` materialitza aquests permisos mínims; es descarta
concedir UPDATE fiscal per satisfer un `FOR UPDATE` de consulta.

[Abast, procedència de #930, proves, manifest i límits](../../documentacio/04-casos-us/UC-044/08-consolidacio-main-i-proves-natives-2026-10-26.md).
DOCUMENTAT / IMPLEMENTAT en candidata / PROVAT LOCALMENT: 125 PASS;
VERIFICAT AL HOSTING: NO; DESPLEGAT: NO. La petició no aprova migracions
operatives, flags, desplegament ni la resolució del front compartit #1293.
És traçabilitat d'execució del contracte existent, no una decisió fiscal nova.


## 2026-10-26 — Continuació UC-044: revisió i correcció de la dependència #1293

**ID de traçabilitat:** EXEC-UC044-2026-10-26-02. La resposta «fes» continua
la revisió d'integració, la resolució del #1293 i la comprovació d'accés al hosting
explicitades al lliurament anterior. **SUPERADA PARCIALMENT** la limitació de
l'entrada anterior sobre #1293: el defecte compartit es corregeix a la candidata
consolidada després de contrastar els paths de #997; no es reescriu #930 ni
el seu worker. El contracte grup-document, els grups legacy tots absents i els
permisos fiscals es conserven; no s'aprova una regla fiscal nova.

[Dossier, prova negativa reproduïda, 138 PASS focals i bloquejos](../../documentacio/04-casos-us/UC-044/09-revisio-integracio-i-dependencia-1293-2026-10-26.md).
DOCUMENTAT / IMPLEMENTAT en candidata / PROVAT focalment. Suite global: loader
USOC de main bloquejat; hosting: sense accés. No s'infereix aprovació operativa
ni es declaren migracions, flags, hosting o desplegament executats.


## 2026-10-26 — Continuació UC-044: diagnòstic de regressió global

**Traçabilitat:** EXEC-UC044-2026-10-26-03. «continua» manté l'encàrrec de
completar i revisar UC044. El carregador aïlla cada fitxer en un procés PHP,
conserva els guards/lock de test i registra errors sense aturar la resta. Una
dependència de doble PDO de prova UC112 es declara explícitament, amb les
mateixes assercions. No es promocionen les versions històriques USOC pendents
#826 ni es canvia la regla o el servei de negoci per satisfer tests.

[Comparació, manifest i límits](../../documentacio/04-casos-us/UC-044/10-suite-global-aillada-i-comparacio-main-2026-10-26.md):
candidata 2.963 PASS / 389 FAIL; main amb la mateixa infraestructura de proves
2.960 PASS / 389 FAIL. Mateix conjunt de fallades, cap de nova; 12 contractes
del runner PASS. **SUPERADA PARCIALMENT** l'aturada abans dels tests registrada
a EXEC-UC044-2026-10-26-02, però suite global encara FAIL i hosting sense accés.
Implementat/provat localment; sense merge, activació, hosting o desplegament.

## 2026-10-26 — UC-044: autorització expressa de fusió a main

**EXEC-UC044-2026-10-26-04.** La responsable indica «fusiona'l amb el main si esta
implementada». Autoritza la integració del codi UC044 implementat, amb les
proves i límits acreditats; cap desplegament, activació ni DDL al hosting.
[Dossier de fusió i evidències](../../documentacio/04-casos-us/UC-044/11-autoritzacio-fusio-main-2026-10-26.md).

La candidata #1329 es reconcilia amb main cf062bcf0 (inclou #1336), mitjançant
ddfc9ebdb. Únic conflicte al registre: tot el text de main es conserva com a
prefix, amb l'històric UC044 afegit. Runtime UC044 sense conflictes ni deltes
respecte del codi revisat. Contracte grup↔document i immutabilitat fiscal/econòmica
vigents, sense nova regla fiscal. No s'importen #997 ni serveis històrics;
#1337/#1338 continuen separades d'aquesta fusió.

**Proves repetides: 138 PASS focals/0 FAIL**, inclosos 20 MySQL/HTTP natius;
12 contractes del runner PASS, 26 PHP amb sintaxi correcta, JS/CJS i YAML PASS.
2.900 hashes de fonts estables. Comparació global amb instàncies independents:
main instrumentat 3.050 PASS/383 FAIL; candidata 3.053 PASS/383 FAIL. Mateixes
fallades, zero de noves, tres proves de #1293 afegides PASS i cap cas omès.
La instrumentació de main és només de quatre fitxers de proves, sense canviar
la seva aplicació. No es declara PASS de la suite global.

Els jobs remots anteriors UC044 fallen amb steps=[]; no és execució de tests
acreditada. La prova local es documenta separadament de CI. Fusió ordinària de
GitHub amb SHA esperat i controls del repositori vigents, sense bypass.
SUPERADA PER aquesta autorització la limitació anterior «DRAFT, sense merge»;
no substitueix els pendents de hosting. Estat efectiu i SHA de fusió a #1329.
DOCUMENTAT/IMPLEMENTAT/PROVAT LOCALMENT; integració a main autoritzada.
HOSTING VERIFICAT/DESPLEGAT: NO. Cap canvi operatiu als entorns PrisMa,
flags, SMTP, banc o AEAT reals.

**Addenda a EXEC-UC044-2026-10-26-04:** main ha avançat durant la preparació a
688bbd705 (#1340/UC077). Integrat a la candidata mitjançant fb2b3ee86, preservant
la totalitat del registre main i els seus canvis AEAT/configuració/cua. Els
paths runtime UC044 continuen byte-idèntics a la font 75b89d23d. Repetits 138
PASS focals i 12 del carregador sobre l'última combinació, 2.912 hashes estables.
El resultat global 3.053/383 vs 3.050/383 es manté com a fotografia de cf062bcf0;
no és una reexecució global després d'UC077. Sense ampliació d'abast operatiu.


## 2026-10-26 · UC-013: recuperació tècnica i execució sota decisions vigents

Continuació autoritzada «fes i resol el bloqueig». [Implementació, límits i evidències](../../documentacio/04-casos-us/UC-013/2026-10-26-desbloqueig-execucio.md): bootstrap additiu anterior al SQL amb FK incompatible, fitxer/hash històrics preservats; checkpoint/handoff verificat i emissió via les aprovacions UC-074 i UC-005 existents; traspassos limitats a la factura de cada pagador. Aplica DEC-SIF-2026-10-12, DEC-FRAC-2026-10-11-04/05 i DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. Correcció tècnica dins l'encàrrec, no una nova aprovació de tarifa, qualificació tributària o desplegament. Gates OFF; PENDENT VALIDACIÓ FISCAL dels supòsits reals. Proves locals acotades amb MySQL; la suite general conserva fallades diagnosticades i no acredita GO.

Continuació tècnica del mateix encàrrec: [regressions UC-013 i preflight canònic](../../documentacio/04-casos-us/UC-013/2026-10-26-regressions-preflight.md). Normalització de metadades MySQL 8.4 amb contracte estricte conservat; comprovadors read-only de codi/configuració actuals. Mateixes decisions i límits: sense autorització nova de negoci, fiscal o desplegament.

**UC-013, continuació acadèmica/Moodle (26/10/2026):** instrucció expressa de completar la integració amb el codi original disponible. [Adaptació selectiva i proves](../../documentacio/04-casos-us/UC-013/2026-10-26-academic-moodle.md): mateix recorregut acadèmic, autorització SIF prèvia, seqüència IDPAG compartida, comprovació de dos campus i reintent durable; aprovació/vigència de tarifa preservades. Correcció i connexió de codi dins les decisions vigents, sense nova regla de negoci/fiscal ni desplegament. SUPERADA PER aquest increment la qualificació del tram acadèmic com a codi pendent; validació real d’entorn continua separada.

**UC-013, continuació checkout/callback (26/10/2026):** [worker, projecció per factura d’alumne i replays de JSON MySQL](../../documentacio/04-casos-us/UC-013/2026-10-26-checkout-callback.md). Mateixes decisions: 10 EUR alumne i resta entitat, origen dels diners separat, sense activació acadèmica des del rebut. Correccions tècniques dins l’encàrrec; signatura/custòdia bancàries estrictes i gate UC-047 preservats. Proves locals amb claus/dades sintètiques; no autorització de TPV real, qualificació fiscal o deploy.

**UC-013, continuació fiscal a la intranet (26/10/2026):** [formulari, aprovació humana per pagador i execució recuperable](../../documentacio/04-casos-us/UC-013/2026-10-26-finalitzacio-fiscal-intranet.md). Reutilitza UC-074/UC-005, comprova la font fiscal sota bloqueig i conserva classificació explícita i gates independents OFF. Correcció tècnica dins l’encàrrec i les decisions vigents, sense nova política tributària ni aprovació de desplegament. Evidències locals sintètiques acotades; PENDENT VALIDACIÓ FISCAL dels casos reals.

**UC-013, consumidor del rebut d’alumne (26/10/2026):** [vincle fiscal USOC, quota de 10 EUR i recuperació d’enviament](../../documentacio/04-casos-us/UC-013/2026-10-26-notificacio-rebut-alumne.md). Correcció tècnica sota DEC-FRAC-2026-10-11-04/05: el pagament d’alumne no acredita el de l’entitat ni tota l’obligació del curs. Mateix consumidor COURSE, gates SMTP i propietat separada de PACK/GRUP/REGAL; cap política nova de tarifa, destinatari o enviament. Transport simulat i bases sintètiques, sense activació o desplegament.

**UC-013, paquet PAY i recuperació d’emissió (26/10/2026):** [dependències declarades i proves MySQL d’emissió/reintent](../../documentacio/04-casos-us/UC-013/2026-10-26-paquet-recuperacio-emissio.md). Correcció de lliurament de nou serveis canònics ja implementats sota les decisions vigents; cap nova tarifa, regla de rectificació o autorització de desplegament. Prova de fallada entre factura i expedient, receptor immutable i absència de duplicats. Diagnòstic ampliat de proves antigues conservat, sense declarar la suite global verda.

**UC-013, reconciliació de la bateria completa (26/10/2026):** [27 fallades pendents resoltes i 292 PASS / 0 FAIL en 51 fitxers](../../documentacio/04-casos-us/UC-013/2026-10-26-reconciliacio-bateria-completa.md). Manteniment tècnic de proves segons contractes vigents, amb més casos negatius de custòdia, actor, pagador i tarifa. No s’afebleixen guards ni es modifica el codi productiu; runner sense exclusions a CI. No equival a suite SIF global verda, validació fiscal o desplegament.

**UC-013, completitud dels canals vigents (26/10/2026):** [matriu i increment integrat](../../documentacio/04-casos-us/UC-013/2026-10-26-implementacio-integral.md). Encàrrec exprés de continuar fins a implementar el cas. Connexió de comunicació USOC al worker privat amb exclusió de canvi genèric; baixa acadèmica després de COMPLETED propietari, mateix SQL/estats originals i retirades Moodle verificades, sense modificar diners ni correus des del writer. No hi ha nova regla fiscal, tarifa o política de quotes zero/excessos. Gates OFF, validació fiscal/entorn i desplegament independents.

**UC-013, recuperació de baixa (26/10/2026):** [font acadèmica congelada i estat de recuperació](../../documentacio/04-casos-us/UC-013/2026-10-26-recuperacio-baixa.md). Correcció tècnica del circuit vigent: el reintent posterior a efectes Moodle només pot reprendre la mateixa identitat; consulta absent no equival a absència de diners. Mateix request i controls d’actor/operació, sense nova regla de negoci, canvi fiscal, activació o desplegament.

## 2026-10-26 · EXEC-UC013-INTEGRACIO-2026-10-26-01: integrar el codi implementat

**ACORDADA per Meriem**, al fil de treball, després de confirmar l'absència del codi a main: «llavors l'hauriem dintegrar no?». Autoritza integrar la implementació UC-013 al repositori, amb conciliació de main i comprovació de la PR. [Abast, composició selectiva, alternativa descartada i proves](../../documentacio/04-casos-us/UC-013/2026-10-26-integracio-main.md). Es descarta fusionar implícitament les branques anteriors d'auditoria/circuit comú UC-074; es promociona el delta propi i es conserven els avanços concurrents. No s'aprova cap nova tarifa, qualificació fiscal, política de quotes zero/excessos, desplegament, DDL de hosting, activació o operació real. Mateixes decisions vigents; PENDENT VALIDACIÓ FISCAL dels casos reals. Integració, proves locals, CI remot i desplegament són estats independents; aquesta entrada registra l'autorització, no un merge encara no comprovat.


## 26/10/2026 — DEC-UC015-UC047-INTEGRACIO-2026-10-26-01

**ACORDADA:** resposta expressa «fes» a la proposta de revisar/fusionar #946 i
#1311, validar DEV i registrar l'acceptació. Autoritza integració revisada del
PACK íntegre amb receptor únic i postcommit UC047, sense bypass de GitHub.
[Abast, alternativa, proves i bloqueig material d'accés DEV](DEC-UC015-UC047-INTEGRACIO-2026-10-26-01.md).
SUPERADA només la limitació anterior DRAFT/sense merge d'aquestes candidates;
no es canvien criteris fiscals ni es declara tota UC015 o el hosting validats.

## 26/10/2026 · Preparació de la integració UC020/020a–d; execució pendent de confirmació

[DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04](DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04.md), **PENDENT DE CONFIRMACIÓ EXPLÍCITA D’EXECUCIÓ**. La pregunta «podem integra la branca en el main doncs?» s’havia interpretat com a petició de merge; la revisió automàtica d’aprovació rebutja que anul·li inequívocament la prohibició inicial. **RECTIFICADA PER aquest registre** la qualificació anterior ACORDADA; cap fusió executada. Candidata #1317 reconciliada amb main `46da43261…`, prova local completa i circuits UC013/074/086 preservats. [Dossier66](../../documentacio/04-casos-us/UC-020b/66-integracio-main-autoritzada-2026-10-26.md). La prohibició de merge continua fins a resposta explícita; cap bypass. DDL/flags/grants/FTP/desplegament continuen fora de l’abast. Els estats de desenvolupament complet i proves natives no canvien.

## 26/10/2026 · Confirmació explícita per revisar i integrar #1317

[DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04](DEC-UC020-INTEGRACIO-MAIN-2026-10-26-04.md), **ACORDADA** per la instrucció posterior «revisa si es pot integrar la pr amb el main i si es pot  integra-la». **SUPERATS PER aquesta confirmació** l’estat anterior PENDENT DE CONFIRMACIÓ i el bloqueig de l’auto-review derivat de la primera pregunta. Autorització limitada a integrar #1317 després de revisar-la, amb SHA de capçalera esperat i sense bypass. Revisió: main `46da43261…` inalterat, 187 PHP idèntics als blobs provats de `e4bc667a6…`, evidències íntegres, manifest1156 present, PR sense conflictes ni reviews/fils pendents. L’operació només es dona per feta quan GitHub confirma merged=true. Es preserven totes les restriccions operatives i no es canvien regles funcionals/fiscals; no hi ha desplegament implícit.

## 2026-10-26 · UC087: encàrrec acotat dels tres pendents tècnics

La resposta literal «fes» després d’enumerar consumidor GRUP, composició PACK i capacitat SIF es concreta en [DEC-UC087-TRES-PENDENTS-TECNICS-2026-10-26-02](DEC-UC087-TRES-PENDENTS-TECNICS-2026-10-26-02.md). Es preparen correccions selectives a #1307, sense nova política d’identitat/fiscalitat, activació o desplegament. Aclariment opcional demanat; no es considera el silenci aprovació. Proves natives i d’entorn ajornades, IDOtro OFF i fronts econòmics preservats.

**Execució acotada del 26/10:** PACK 7c90d55cec2f63b252c7d8ee15d141476dc710e2, SIF 51550e89307dc570e9001186a98eab6d2d7e83ac i GRUP ed47df4becd1542c22854cdd368171d625e1c83d. [Dossier UC087/38](../../documentacio/04-casos-us/UC-087/38-tres-pendents-pack-grup-capacitat-sif-2026-10-26.md). DOCUMENTAT/IMPLEMENTAT en branca; 13 suites JS/fonts/models V8, Python 9 i 39 controls de font. Migració nova NO EXECUTADA; no PHP/Node natius, BD, main ni deploy. Les tres mancances de codi del dossier 37 queden superades parcialment; resta dels fronts/decisions conservada.

## 2026-10-26 · UC087/37: respostes de confirmació i replays de producte

Aplicació de les decisions existents UC087/UC107/UC106: no s'aprova una nova identitat, classificació fiscal o protocol criptogràfic.
[Dos commits de codi, proves i contractes](../../documentacio/04-casos-us/UC-087/37-confirmacions-valides-i-replays-complets-2026-10-26.md): replays PACK/GRUP només amb lectura completa; respostes malformades conserven capacitats i no es reflecteixen al modal. La forma del token al navegador no acredita autenticitat o persistència.

IMPLEMENTAT EN BRANCA 7a032a6c4a8cf56f367184a47d0ed5a39078af2d, PROVAT només fonts/models/JS V8. NO MAIN/ENTORN/DEPLOY; natives ajornades. Es mantenen IDOtro OFF i els owners: confirmació GRUP legacy/consumidor PACK, composició comercial PACK, participant SIF 20, identitat i fiscalitat. No s'han duplicat stagers ni adoptat gp2 per a confirmació acadèmica.

## 2026-10-26 · UC087/36: recuperació original i lectures completes

La continuació de #1307 aplica les decisions UC087 sense autenticitat manual, UC107 de duplicats/V2 i UC106 d'identitat existents. No s'aprova cap nova regla acadèmica/fiscal. L'ID autenticat V2 es conserva al segon lookup; esquema/col·lisions/consulta administrativa rebutgen resultats parcials. **Rectificació tècnica:** num_rows() i la propietat num_rows són APIs PHP vàlides; s'ha corregit el diagnòstic i el test anterior amb font oficial fixada.

[Dossier36, quatre commits de codi, evidències i límits](../../documentacio/04-casos-us/UC-087/36-recuperacio-v2-i-lectures-completes-2026-10-26.md). IMPLEMENTAT EN BRANCA 70a398cbbade12cc1be94374d6421bb6be5a6e3f; NO MAIN/ENTORN/DEPLOY. Només fonts/models/JS aïllat; PHP/Node i proves natives/d'entorn continuen ajornades. Les noves denegacions controlades eviten el renderer SMTP; altres excepcions mantenen el fallback. SIF 20, UC106, #1314 i owners fiscals/UC111/UC130 continuen pendents.

## 2026-10-26 · UC087/34: continuació tècnica i preservació de main

La nova instrucció «continua» manté l'abast i els límits autoritzats de #1307. Aplicació de DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01, DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01 i DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02: majúscules ASCII, listeners de captura, lector d'historial i errors recuperables. **Cap nova decisió d'identitat/fiscalitat ni autorització de proves natives.** Main c9cea286 es porta a la branca amb merge0535247, preservant les decisions UC130/UC115; no s'escriu a main. Codi b4d94aeed07d63003df6f1106b9bb6a9a27aa933.

[Dossier, proves i estats](../../documentacio/04-casos-us/UC-087/34-continuacio-validacio-events-i-main-2026-10-26.md). Nou contracte pendent dels owners #1096/#976: capacitat del participant acadèmic SIF, encara VARCHAR(20); cap truncament ni relaxació fiscal implementats. IMPLEMENTAT EN BRANCA, PROVAT només fonts/JS V8, NO MAIN per UC087, NO ENTORN/DEPLOY. No s'estén l'autorització específica de merge/proves d'altres UCs a aquesta PR.

## 2026-10-25 · Continuació tècnica UC087/33: exactitud sense nova identitat

Segona continuació autoritzada amb «continua»: es preserven DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01, DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01 i DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02. Es corregeixen la composició runtime, les consultes amb document canònic i payload cru de replay, el flux USOC, l’ack de titulació específica, el marcador de consentiment i el diagnòstic de classificacions. **USUARI conserva la mateixa conversió històrica i sentinel0; ara valida INT signat/rang abans de nous efectes i es vincula com string. No s’aprova cap username, identitat composta, custòdia nova o regla fiscal.** [Dossier, commits i pendents](../../documentacio/04-casos-us/UC-087/33-continuacio-preus-capacitat-i-runtime-2026-10-25.md).

IMPLEMENTAT EN BRANCA #1307; main sense aquests canvis. PROVAT només en fonts/JS aïllat; proves natives i d’entorn ajornades. Documents numèricament no representables es rebutgen abans d’IDPAG/SMTP; documents sense dígits continuen0 i sense accés automàtic al portal. UC106, #1314, fronts fiscals #1006/#856 i el protocol servidor UC111 romanen dependències. Cap verificació general d’autenticitat física, DDL, flags, merge o desplegament.
## 2026-10-25 · Continuació tècnica UC087 sense nova regla d’identitat

Aplicació de DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01 i conservació de DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01: captura acadèmica tipada als cinc circuits actius, correccions de replay/nonce/format i migració compatible **IMPLEMENTADES EN BRANCA #1307, NO MAIN**. La comparació automàtica és de format, mai autenticitat física. Catàleg ISO249 només acadèmic, no elegibilitat fiscal; IDOtro sense activar. **PROVAT només amb fonts/JS V8 aïllat; PHP/Node natius, BD/entorns i desplegament NO EXECUTATS.** [Dossier vigent, commits i estats](../../documentacio/04-casos-us/UC-087/30-continuacio-captura-i-contractes-2026-10-25.md).

**Dependències no aprovades aquí:** identitat composta de #1314; representació d’USUARI per documents no representables en INT/col·lisions del username numèric, sota DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02; lectura/confirmació fiscal PACK/GRUP dels propietaris #1006/#856. No es crea username, vinculació manual ni nova clau acadèmica. La menció inferior «tipus/país pendent d’implementació» queda **SUPERADA PER aquest estat només a la branca #1307**; no s’afirma integració a main.

> **IMPLEMENTACIÓ EN PR #1307 (24/10/2026, NO MAIN):** selectors DNI/NIE/passaport/document estranger/altre acreditatiu, país emissor i persistència transaccional CURS/PACK/USOC preparats; migració de WEB `DNI` a 30 i dues columnes noves **NO EXECUTADA**. UC107 allargat a 30 amb validació ASCII, PAY/CURS rellegeix dades guardades. Resta pendent revisar identitats homònimes transfrontereres i integracions PACK/GRUP, executar proves i desplegar; **cap revisió d'autenticitat de Secretaria**. [Dossier d'integració](../../documentacio/04-casos-us/UC-087/29-captura-academica-tipus-document-2026-10-24.md).

## 2026-10-24 · DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01 — sense verificació manual d'autenticitat documental

**ACORDADA EXPRESSAMENT (24/10/2026):** les matrícules poden completar-se amb documents estrangers/«Altre document acreditatiu», amb validació automàtica de dades però **sense revisió d'autenticitat per Secretaria**, sense estat documental pendent i sense recollida obligatòria de còpia. La identificació fiscal del receptor es confirma separadament abans del pagament; `IDOtro` segueix OFF fins a autorització fiscal. **SUPERADA PER** aquest acord la proposta no aprovada de revisió documental manual. Tipus/país emissor a la inscripció encara pendents d'implementació. [Decisió completa](DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01.md).

## 2026-10-26 · UC087: continuació fins a completar la implementació

La responsable indica «continua fins a acabar amb la implementació del cas». [EXEC-UC087-COMPLETITUD-2026-10-26-03](EXEC-UC087-COMPLETITUD-2026-10-26-03.md) concreta les correccions dins les decisions existents: replay documental USOC, lectures completes, ACK de participant GRUP, NIE Z a PAY/CURS i propagació acadèmica del canvi USOC integrat. Sense nova identitat o fiscalitat; proves natives, BD, merge a main i deploy ajornats. Main46da432 incorporat només a la brancaUC087, preservant-ne totes les millores.

**Execució UC087 completitud (26/10):** sis lots de codi, tall `0d2bd14f55ce41bb13cef3fee513f8c5d5fd2172`. [Dossier39](../../documentacio/04-casos-us/UC-087/39-complecio-academica-i-revalidacio-2026-10-26.md) i manifest de 31 fitxers. 18 suites V8 sobre 81 fonts i 31 tests Python de fonts/models; natives, BD i entorn ajornats. DOCUMENTAT/IMPLEMENTAT EN BRANCA, NO MAIN/DEPLOY. Es corregeixen les incompatibilitats acadèmiques identificades sense nova identitat, fiscalitat o còpies de documents.

## 2026-10-26 · DEC-UC087-INTEGRACIO-MAIN-2026-10-26-04 — revisar i integrar el codi implementat

**ACORDADA per la responsable:** «revisa i integra-la amb el main si ja esta implementada». [Autorització i revisió condicionada](DEC-UC087-INTEGRACIO-MAIN-2026-10-26-04.md), [dossier 40](../../documentacio/04-casos-us/UC-087/40-revisio-i-integracio-main-2026-10-26.md). HEAD revisat 5e41adb5014d585a86ebf5ac609446f600ad544d contra main 46da43261aa29de0360ac4d99bf7830c6a7c5e6a; revisions independents sense bloqueig de codi, 18 suites V8/fonts/models amb 81 hashes exactes i 40 tests Python de font/model. SUPERADA PER aquesta decisió només la prohibició anterior de merge UC087; proves natives, DDL, desplegament, flags i aprovació fiscal continuen separats. CI failure sense passos en els cinc jobs inspeccionats; no PASS remot atribuït. Fusió ordinària de #1307 amb SHA esperat i controls vigents; estat/SHA efectiu consultables a la PR.

**Addenda final UC087/40:** main ha avançat fins 1cd9bfc12737c71e136ea03cd64bdfa88291f2b4, preservat amb 9e094624ddeda676a4c8866a4cef13c3e86a64b4. L’adaptació bbe249748 conserva document/tipus/emissor i fingerprintWEB→SIF del nou pending, sense activar-lo. [Revisió final](../../documentacio/04-casos-us/UC-087/40-revisio-i-integracio-main-2026-10-26.md), 19 suites V8 sobre 107 fonts i 51+13+19 tests Python de fonts/models; GO d’integració ordinària amb SHA esperat, no GO operatiu. Proves natives/DDL/desplegament i decisions no aprovades continuen pendents.

## 2026-10-27 · UC-036 — implementació i revalidació local

L'encàrrec «implementa el cas d'us uc-036» autoritza desenvolupar i provar el
circuit existent. Aplicació de DEC-UC078-FORMATS-2026-10-16-01 i dels contractes
de custòdia: lectura privada limitada també durant I/O, cobertura real de
repositoris/ACL/auditoria en SQLite sintètic i regressions PDF/QR. No introdueix
regles fiscals, formats ni permisos nous. [Abast, alternatives preservades,
proves i límits](../../documentacio/04-casos-us/UC-036/2026-10-27-custodia-i-descarrega.md).
Estat: implementat/provat localment segons dossier; MySQL/hosting i desplegament
no acreditats. Es reutilitza el circuit integrat, sense crear un segon generador.

**Continuació expressa UC-036 (27/10/2026):** «continua amb la implementacio».
Aplicació dels mateixos contractes: no-store també en denegacions/errors,
MySQL 8.4 amb claims i auditoria reals, emissió/worker/custòdia/HTTP signat i
lectura òptica del PDF efectivament descarregat. [Increment i evidències](../../documentacio/04-casos-us/UC-036/2026-10-27-mysql-http-pdf.md).
41 tests MySQL, 24 comprovacions E2E HTTP, vuit variants PDF i vuit lectures
òptiques correctes en fixtures locals; CI preparat, no executat remotament.
No és una regla nova fiscal/de formats ni una autorització de hosting/deploy.

## 2026-10-27 · DEC-UC036-INTEGRACIO-2026-10-27-01

**ACORDADA:** després d'informar que els canvis són locals i falta integrar-los,
la responsable indica «integrals doncs». Autoritza versionar, reconciliar amb
main, publicar i fusionar la implementació UC-036 pel circuit ordinari de PR.
Abast: custòdia limitada, headers de descàrrega, runners SQLite/MySQL/HTTP/PDF,
CI, documentació i evidències d'aquest fil. Es preserven els fronts concurrents;
no s'aprova cap format, regla fiscal, activació, migració al hosting o desplegament.
Alternativa descartada: push directe a main o bypass de proteccions. Proves locals,
CI remot i resultat efectiu del merge es documenten per separat al dossier UC-036.


## 2026-10-27 — REV-UC006-2026-10-27-01: idempotència, transacció i recuperació

**Revalidació tècnica de regles existents; cap decisió funcional/fiscal nova.**
Encàrrec de la responsable en aquesta sessió: «audita i implementa el cas d'us uc-006».
Aplica DEC-FRAC-2026-10-11-05 i el contracte UC006: mateixa petició/decisió,
conservació de fons i separació economia–acadèmica. No substitueix decisions
anteriors ni interpreta l'encàrrec com a autorització fiscal o de desplegament.

Quatre correccions locals: replay compara la decisió normalitzada i el hash
persistit; entrada directa amb transacció completa des del lock del cas;
esdeveniment de revisió d'accés compatible amb VARCHAR(40); replay econòmic
també en ACADEMIC_REVIEW_REQUIRED. Es conserva el contracte transaccional del
caller/API UC086 i l'ordre JSON normalitzat per MySQL. Alternatives descartades:
acceptar qualsevol payload en replay, confirmar fallback abans de l'economia,
reexecutar diners després d'un error Moodle, ampliar SQL històric per un literal
sense consumidor. No es modifica titularitat ni criteri de facturació.

[Auditoria, fonts, seqüència, proves i 18 bloquejos reproduïts](../../documentacio/04-casos-us/UC-006/15-auditoria-implementacio-2026-10-27.md).
DOCUMENTAT/IMPLEMENTAT en arbre local, sense merge afirmat. PROVAT: mateixa
suite ampliada MySQL 8/HTTP local, baseline 138 PASS/34 FAIL → candidat
154 PASS/18 FAIL, 16 fallades resoltes i cap nova; 23/23 replay/validador i
runners purs dirigits. Consumidor Intranet de baixa encara absent de la carpeta
canònica (JS i dos endpoints), amb promoció/dependències pendents. VERIFICAT només aquest contrast local, no la UC completa.
DESPLEGAT: no. #702/#739/#826, concurrència E2E i fiscalitat per variant continuen
amb els seus límits; UC006 NO-GO operatiu, sense DDL de hosting, flags, FTP,
AEAT, Redsys, banc o correus reals.


## 2026-10-27 — REV-UC006-2026-10-27-02: completar el flux ordinari

**Revalidació i implementació de contractes existents, sense decisió fiscal nova.**
Font: continuació expressa de la responsable «acaba la implementacio».
Aplica la separació economia/acadèmic i la traçabilitat DEC-FRAC-2026-10-11-05,
la idempotència existent i el permís d'edició canònic de Consulta alumne.

SUPERADES PARCIALMENT les afirmacions del tall REV-UC006-2026-10-27-01 sobre
18 fallades i manca del consumidor Intranet: s'han resolt els tests/compensacions,
implementat pantalla autònoma, JS, dos endpoints, workflow i writer acadèmic
WEB amb retirada dels dos campus i recuperació durable. La referència d'una
compensació identifica l'aplicació; el crèdit conserva la identitat i procedència.
Replay històric amb UUID_CREDIT mantingut només per lookup de clau exacta.
No es relaxa la unicitat dels rebuts ni s'actualitzen pagaments/factures antics.

El finalitzador bloqueja el cas abans de consultar-ne l'estat: dos processos
concurrents produeixen un sol esdeveniment i una sola notificació. L'origen WEB
manté A_PAGAR/PAGAMENT/IDPAG i el deute; el navegador no assigna actor, rols o
request ID. Alternatives descartades: copiar adaptadors/credencials legacy en
bloc, retirar el fence UC020b, reutilitzar una referència de rebut per tot el
crèdit, actualitzar economia després d'una fallada Moodle o reemetre documents.

[Implementació, procedència i validació](../../documentacio/04-casos-us/UC-006/16-complecio-implementacio-2026-10-27.md).
DOCUMENTAT/IMPLEMENTAT localment; PROVAT 184/184 selectius MySQL/SIF, 23/23 HTTP,
5/5 Chromium, deu runners dirigits i lint. VERIFICAT només a l'entorn sintètic
local; CI remot, hosting i DESPLEGAMENT no. Conservats gates #702 i F-03,
finançament USOC específic i PENDENT VALIDACIÓ FISCAL per les variants que
correspongui. Cap aprovació operativa, flag habilitada, DDL remot, FTP, banc,
SMTP, AEAT o merge a main implícits.


## 2026-10-27 — DEC-UC006-FUSIO-2026-10-27-03

**ACORDADA quant a la fusió del desenvolupament ordinari.** Responsable: Meriem.
Font expressa en aquesta sessió: «si la implementacio esta acabada, fusiona amb
el main». L'autorització es condiciona a reconciliar el main vigent i verificar
la implementació; no és una aprovació fiscal ni de desplegament.

Abast: candidata UC006 ordinària, interfície/coordincació Intranet, compensacions
per operació amb replay històric i finalització transaccional. Conservar les
millores UC029/029a i els altres canvis ja integrats a main. Alternativa descartada:
fusionar sobre una baseline antiga o sobreescriure saldo/revisió/context canònics.

Traça: dossier UC006 16 i registre d'integració que es completa després de la
reconciliació. PROVAT inicialment 184/184 SIF/MySQL, 23/23 HTTP i 5/5 navegador;
revalidació de la candidata reconciliada obligatòria abans de fusionar.
Hosting, activació, F-03, finançament USOC i gates fiscals conserven els seus
límits. DESPLEGAT: no; cap canvi de flags, dades operatives, FTP o emissió.
## 2026-10-27 · UC087/UC130: document acadèmic al checkout

La responsable indica «continua la implementacip» després de concretar l'ajust UC130. [EXEC-UC087-UC130-DOCUMENT-2026-10-27-01](EXEC-UC087-UC130-DOCUMENT-2026-10-27-01.md): transport autoritatiu dels tres camps i revalidació immutable de reintents, amb compatibilitat legacy. Sense nova identitat, consentiment, fiscalitat o activació. [Dossier41](../../documentacio/04-casos-us/UC-087/41-document-academic-uc130-2026-10-27.md) fixa resultats i límits; natives/BD/entorn/desplegament ajornats.
## 2026-10-27 · DEC-UC029-AUDITORIA-2026-10-27-01 · Alta de saldo monetari

**Encàrrec exprés de la responsable:** «audita i implementa el cas d'us 029».
Autoritza auditoria, correccions i proves locals; no una nova regla fiscal ni
l'activació de saldo real. S'aplica la separació monetari/promocional de
DEC-USOC-JASOM-SALDOS-2026-10-15-01. Contracte tècnic: alta auditada amb K,
imports exactes, identificadors no truncats, procedència limitada a la factura
origen declarada i UUID_CREDIT reutilitzable en aplicacions parcials.
Alternatives descartades: arrodonir imports, consumir lots d'un altre pagador,
tractar el saldo com un rebut bancari d'un sol ús o duplicar executors de baixa/canvi.
[Dossier i pendents](../../documentacio/04-casos-us/UC-029/README.md).
DOCUMENTAT/IMPLEMENTAT localment; PROVAT segons evidència del dossier;
HOSTING/DESPLEGAMENT no. Titular bancari, consentiment, UI completa i dependència
UC-090/#1295 no es declaren resolts; no s'inventa aprovació fiscal.

## 2026-10-27 · DEC-UC029-COMPLECIO-2026-10-27-02 · Acabar el circuit d’alta

**Encàrrec exprés de la responsable:** «acaba la implementacio», després de
l’auditoria inicial. Es completa el desenvolupament local de previsualització,
aprovació comptable del titular, consentiment, confirmació, recuperació i revisió
manual, amb pantalla/API/CLI i rols configurats al servidor. Es reutilitzen les
regles de diners reals i proves de titularitat de la fitxa UC029 i
DEC-USOC-JASOM-SALDOS-2026-10-15-01: no deduir titular de receptor/alumne, no
inventar verificació bancària, no convertir promocions en diners.

Identitat de dret derivada de la liquidació fiscal autoritativa, K no lliure,
proposta versionada i hash immutable després de confirmació. El journal reutilitza
sif_audit_event i els locks MySQL; no crea un esquema paral·lel. Es retira la via
operativa de CLI d’alta genèrica: també exigeix el workflow complet. Alternatives
descartades: formulari que crida createCredit sense acreditació, consentiment per
defecte, clau aleatòria de navegador o dues fonts econòmiques de saldo.
[Dossier vigent](../../documentacio/04-casos-us/UC-029/02-implementacio-completa-2026-10-27.md).

**SUPERADA PARCIALMENT PER -02** la nota de -01 que deixava pendents pantalla,
autorització i acreditació comptable de titularitat/consentiment en aquest circuit.
No supera la necessitat d’evidència privada real, la fiscalitat dels expedients,
la dependència del consumidor UC090/#1295 ni l’aprovació d’activació/desplegament.
DOCUMENTAT/IMPLEMENTAT localment; PROVAT segons evidència; no CI/hosting ni deploy.

## 2026-10-27 · DEC-UC029-INTEGRACIO-MAIN-2026-10-27-03 · Fusió autoritzada condicionada

**Aprovació expressa de la responsable:** «si esta tot implementat, fusiona amb
el main». Autoritza revisar, preservar el main concurrent, repetir les proves
pertinents i fusionar ordinàriament el circuit UC029 desenvolupat. No autoritza
saltar proteccions de GitHub, forçar refs, activar gates, desplegar o operar diners.
El tancament és del contracte UC029 documentat a -02; UC090 i els altres processos
consumidors, evidències comptables reals, validació fiscal i hosting conserven
els seus estats independents. [Revisió d’integració](../../documentacio/04-casos-us/UC-029/03-integracio-main-2026-10-27.md).
La candidata i les proves del main reconciliat es registraran abans de la fusió;
no es dedueix CI PASS de les proves locals ni es reclassifiquen errors previs.

## 2026-10-27 · UC-029a · Auditoria i correcció tècnica del contracte existent

Encàrrec de la responsable: «audita i implementa el cas d'us uc-029a».
[Auditoria, codi, UML, proves i límits](../../documentacio/04-casos-us/UC-029a/README.md).
Corregida la reclamació indeguda d'UUID_CREDIT com a rebut bancari únic, que
impedia dues ordres legítimes; imports/destins exactes i K obligatòria a l'API
signada. Reutilitza el contracte UC-006/UC-086 i la traça de fraccionament;
no introdueix una regla fiscal/comercial nova. Implementació al checkout,
proves locals separades de hosting/desplegament. Les dependències Intranet
#1218/#1331 i les autoritzacions entre titulars continuen explícites; cap
activació del 503, import de branques o desplegament.

## 2026-10-27 · DEC-UC029A-IMPLEMENTACIO-2026-10-27-01 · Completar Intranet–SIF

**ACORDADA quant a l'encàrrec:** la responsable indica «acaba la implementacio».
[Decisió, motivació, abast, alternatives, codi, UML i proves](../../documentacio/04-casos-us/UC-029a/02-implementacio-completa-2026-10-27.md).
SUPERATS els pendents d'implementació de pantalla i recuperació del tall inicial
UC-029a: circuit dedicat amb ACL/CSRF/HMAC, ordre de servidor persistent, revisió
de saldo antic, context revisat i reús segur després d'ACK perdut. El 503 general
UC-002 i les PR dependents no s'activen ni s'importen. Desenvolupament local
complet; hosting/main/desplegament separats. Cap regla fiscal o cessió entre
titulars nova; no s'ha autoritzat desplegament.

## 2026-10-27 · DEC-UC029A-MERGE-2026-10-27-02 · Commit i fusió a main

**ACORDADA EXPRESSAMENT:** la responsable indica «fes commit i merge amb el main doncs».
Autoritza versionar i integrar els canvis UC-029a d'aquesta sessió, preservant les
millores de main i revalidant la composició. No autoritza desplegament, DDL al
hosting, flags ni nova fiscalitat. Traça, resolució de conflictes i comprovacions
al dossier UC-029a i a la PR d'integració; el SHA efectiu es verifica després de
la fusió. SUPERADA la limitació anterior de no haver fet commit/merge, no els
límits operatius o fiscals.

## 27/10/2026 — EXEC-UC015-UC088-CONCILIACIO-PR1346-2026-10-27-03

La responsable demana «llavors podem fer la integracio amb el main?». En
reconsultar GitHub, #1349 ja consta MERGED per `0250a89b0`, amb el circuit
PACK/GRUP per receptor de DEC-UC088-FUSIO-2026-10-27-02. Es conserva aquesta
implementació canònica i es retira #1346 com a alternativa superada; els seus
commits i proves històrics es conserven, sense portar un segon executor/flag.
[Conciliació, cobertura i evidència](../../documentacio/04-casos-us/UC-088/22-conciliacio-pr1346-main-2026-10-27.md).
23 runners PHP i 16 JavaScript PASS sobre main; arbre idèntic al head de #1349.
No hi ha modificacions productives ni nova regla fiscal. Hosting i desplegament
pendents; cap activació, DDL operatiu o pagament real.

## 2026-10-27 · UC-082 — comparador SIF/llegat per inscripcions

**DEC-UC082-IMPLEMENTACIO-2026-10-27-01 · ACORDADA pel que fa a l'encàrrec de
desenvolupament**, instrucció de la responsable: «implemena el cas d'us uc-082».
S'implementa la comparació versionada sense reparacions automàtiques, segons
les regles existents d'immutabilitat, identificació per origen i auditoria UC-086.
Concreció tècnica: abast explícit d'inscripcions, dues lectures READ ONLY, hash de
snapshots mínims persistits, run/items en una única transacció i lock per clau.
L'alternativa d'inferir diners/atribució individual del resum llegat queda descartada;
tampoc es crea un motor nou de reparació que substitueixi UC-053/047. Els codis
són diagnòstics pendents, sense canviar estats fiscals ni donar-los per resolts.
[Contracte, classes, seqüència, CLI, 29 proves MySQL locals i límits](../../documentacio/04-casos-us/UC-082/README.md).
No acredita tancament de tota la fitxa històrica, panell, verificació al hosting,
merge, desplegament ni autorització d'operació real. No s'aprova cap criteri fiscal nou.

### Continuació UC-082 — acabar la implementació (27/10/2026)

El nou encàrrec explícit «acaba la implementacio» amplia el lliurament local del
mateix DEC-UC082-IMPLEMENTACIO-2026-10-27-01 al panell i a la resolució traçada.
S'afegeixen previsualització amb fingerprint, consultes per rol, sessió/CSRF i TTL,
reparació del resum per la via UC-047 existent i verificació de correccions externes.
La nova taula de comandaments preserva la reserva abans de WEB i permet recuperar
un commit independent sense duplicar-lo. El tancament exigeix fonts presents,
causa desapareguda i revalidació sota locks; no hi ha tancament manual incondicional.
Es reutilitza el ledger individual existent i es limita la reparació al participant
seleccionat del grup. Regla tècnica versionada `UC082-ENROLLMENT-2`.
**SUPERADA PARCIALMENT PER aquest lliurament** la limitació anterior a comparador/CLI:
panell i resolució estan implementats i provats localment. No s'aproven criteris
fiscals nous, ni es canvien rols efectius, flags UC047, credencials o permisos de hosting.
[Contracte final, migració additiva, CLI, manifest i proves](../../documentacio/04-casos-us/UC-082/README.md).
Sense merge, CI remot acreditat, activació, migració al hosting o desplegament.

## 2026-10-27 · DEC-UC082-INTEGRACIO-MAIN-2026-10-27-02

**ACORDADA per la responsable**, instrucció expressa al mateix fil: «si esta
completada, integra en el main». Autoritza integrar a main la implementació local
UC082 provada (comparador, panell, resolució, recuperació, CLI i tests), conciliant
el main vigent i comprovant la candidata abans de fusionar. No autoritza desplegar,
activar rols/flags, executar DDL de hosting ni fer operacions reals.

En revisar GitHub s'han localitzat les PR històriques obertes/draft #992
(`9d9d57158a987315f205c2c7c480add019081c8c`, lots) i #918
(`80a78582d1559a8941e136a38f432acba16ea1ee`, UC053), no integrades. Els seus plans,
contracts LEGACY_IDENTITY i NO-GO global no són dependències runtime d'aquest
lliurament provat; no s'hi importa cap branca ni es declaren equivalents els seus
items/evidències. La classe del comparador local passa a
`LegacyReconciliationComparisonService` per preservar el nom/contracte pendent
`SifLegacyReconciliationService` de #918. El panell canònic `/sif/reconciliacio/`
d'aquest lliurament coincideix amb la ruta candidata de #992: una futura promoció
de #992 requerirà reconciliar-la explícitament, sense sobreescriure el panell
integrat. Les PR històriques es conserven obertes; no s'infereix aprovació dels
seus criteris o de la conciliació financera global.

Abast completat del lliurament: [contracte i proves locals UC082](../../documentacio/04-casos-us/UC-082/README.md).
Alternativa descartada: fusió massiva de les PR antigues i les seves dependències
no integrades. Es promociona únicament el delta de treball d'aquest fil, mantenint
els avenços de main. Integració efectiva i CI remot s'acreditaran separadament.


### Reconciliació de DEC-UC006-FUSIO-2026-10-27-03 — PR #1357

Candidata reconciliada amb main 9dd5685d0 preservant saldo/revisió/context UC029a,
segregació per factura UC029 i els fronts UC082/UC087/UC130. UC006 196/196 sobre
la reconciliació final; UC029 66/66 i UC029a 81/81 amb codi compartit igual;
HTTP 23/23, Chromium 5/5 i controls dirigits correctes. Quinze fitxers de main
protegits exactes. [Dossier17 i evidència](../../documentacio/04-casos-us/UC-006/17-integracio-main-2026-10-27.md).
Fusió de desenvolupament autoritzada a #1357; estat efectiu segons GitHub i
ancestre verificat de main. CI remot i DESPLEGAT no acreditats; flags/gates
operatius i fiscals preservats.


## 2026-10-27 · DEC-UC005-INTEGRACIO-MAIN-2026-10-27-02

ACORDADA expressament per la responsable: «integra en el main». Autoritza integrar selectivament la composició UC005 provada, preservant els avanços de main i les PR propietàries #880/#1296/#1322/#1333. SUPERADA només la restricció anterior de merge de DEC-UC005-CONSOLIDACIO-2026-10-27-01; no desplegament, migracions, flags/pins ni serveis reals. Base revalidada 0d5b08197dd7e6683f7cd8f1ba5e721f71e2190f. Es descarta fusionar les quatre branques històriques en bloc; es publica una candidata d'integració amb els mateixos blobs propietaris i adaptació de la pàgina actual. [Fonts, proves i límits](../../documentacio/04-casos-us/UC-005/2026-10-27-integracio-main.md). PENDENT VALIDACIÓ FISCAL dels casos reals; proves locals i integració no acrediten hosting.

Decisió de rols ordinària UC074 preservada de la font propietària: [DEC-UC074-APROVACIO-ROLS-2026-10-24-01](DEC-UC074-APROVACIO-ROLS-2026-10-24-01.md). No activa allowlists ni atorga permisos executors UC005/075/076.


## 2026-10-28 · DEC-UC128-COMPLECIO-2026-10-28-01 — completar la implementació fiscal auditada

**ACORDADA com a encàrrec exprés de desenvolupament:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». [Abast, procedència i límits](DEC-UC128-COMPLECIO-2026-10-28-01.md). Correccions de consentiment als fronts propietaris GRUP #1370, PACK #1006, CURS/proves #945 i documentació #1182; consolidació selectiva dels mateixos canvis a #1387 preservant el main revisat `ebc252d5fbe687741405b14262c1feddb821b272`. Cap nova política fiscal o postal.

**SUPERADA PARCIALMENT PER la revalidació de 28/10** la fotografia d'UC128 del 18/10 que situava tota la pantalla PACK només a #1006: pantalla/sessió #1194, retorn #1202 i circuit per receptor #1349 ja estan integrats al main revisat. Les correccions d'aquest lot continuen **en candidata, no a main** fins a integració autoritzada. [Dossier de compleció](../../documentacio/04-casos-us/UC-128/2026-10-28-complecio-implementacio.md).

**Continua vigent DEC-GOV-UC-DEV-2026-10-16-01:** certificació canònica de desenvolupament sobre codi i dependències integrats a main. Completar la candidata no equival a autorització de merge; la prohibició expressa de merge, deploy, FTP, DDL i flags es manté. Proves natives completes i d'entorn de #1150 **AJORNADES / NO EXECUTADES**, separades del desenvolupament.


## 2026-10-28 · DEC-UC128-INTEGRACIO-2026-10-28-01 — autorització expressa de merge

**ACORDADA expressament per Meriem:** «SI EL CAS ESTÀ IMPLEMENTAT AUTORITZO EL MERGE». [Condició, abast i traça](DEC-UC128-INTEGRACIO-2026-10-28-01.md). Autoritza la fusió ordinària de #1387 si la implementació del perímetre mínim fiscal continua completa i compatible amb main. Codi revisat `cc972ed14c55e95c6f331f006eb7349dbd087899`, base `ebc252d5fbe687741405b14262c1feddb821b272`; el HEAD final després d'afegir aquesta autorització es reconsulta abans del merge. No s'autoritza fusionar en bloc les PR propietàries antigues.

**SUPERADA PER aquesta autorització**, només per a #1387, la manca de permís de merge de DEC-UC128-COMPLECIO-2026-10-28-01. La integració encara s'ha de comprovar a GitHub: fixar el SHA real de main i contrastar-hi codi i dependències abans de declarar DESENVOLUPAMENT COMPLET segons DEC-GOV-UC-DEV-2026-10-16-01. Proves natives i d'entorn #1150 ajornades; sense desplegament, FTP, DDL, flags ni nova política fiscal o postal.


### Execució de DEC-UC128-INTEGRACIO-2026-10-28-01 — #1387 fusionada

GitHub confirma #1387 **MERGED** a `main@e81663f6bbb10e00414387eda3bda74c0c562bf8`, pares `ebc252d5fbe687741405b14262c1feddb821b272` i `5b2cf1979d1b1b57a737e74da695b36e67934846`. Tree `d3df038d4d4e7fd81e27fbd048d8154f8aacb7cd` idèntic al HEAD autoritzat: 0 fitxers diferents. **DESENVOLUPAMENT COMPLET del perímetre mínim fiscal UC-128** segons revisió estàtica i DEC-GOV-UC-DEV-2026-10-16-01. [SHA, abast i addenda d'integració](../../documentacio/04-casos-us/UC-128/2026-10-28-complecio-implementacio.md).

**SUPERAT PER aquesta comprovació** l'estat previ d'integració encara no acreditada, exclusivament per a #1387. Cap prova nova executada durant el merge; natives i entorn #1150 ajornats. Desplegament, FTP, DDL, flags i operacions reals no efectuats ni autoritzats per aquesta integració.

## 2026-10-28 · DEC-UC053-COMPLECIO-2026-10-28-01

**ACORDADA per la responsable**, instrucció expressa «completa la implementacio
fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Completa el delta de
desenvolupament del recorregut UC-053 a la mateixa [PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393),
amb comparador canònic, prova versionada UC-047, investigació, derivació UC-081,
recuperació i dependències declarades. Conserva l'evidència V2 i les correccions
propietàries; no importa el ledger històric #918/#992. **Sense merge, desplegament,
FTP, DDL ni flags**, tal com continua exigint l'encàrrec. DESENVOLUPAMENT COMPLET
EN CANDIDATA no és integració a main ni validació d'entorn. [Instrucció, abast,
alternatives i traçabilitat](DEC-UC053-COMPLECIO-2026-10-28-01.md).

## 2026-10-28 · DEC-UC053-INTEGRACIO-2026-10-28-01 — integració expressament autoritzada

**ACORDADA expressament per la responsable:** «completa la implementacio fins a
donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB
EL MAIN». [Autorització, condició i límits](DEC-UC053-INTEGRACIO-2026-10-28-01.md).
Autoritza integrar la candidata UC-053 #1393 després de comprovar la completitud
dels 17 criteris revalidats i la compatibilitat amb el main actual.
Codi provat `8c615767c5bd233db3850072ac8f6c1d7de2e90f`, candidata documental
`db4ada526632d659256eb7f1fcb69b6ec3f43a1d`; main reconsultat
`ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`. El canvi concurrent UC-031 es
preserva, incloses les tres entrades noves del manifest PAY.

**SUPERADA PER aquesta autorització**, només pel merge d'UC-053, la prohibició
de fusió de DEC-UC053-COMPLECIO-2026-10-28-01. El resultat i SHA efectius s'han de
verificar a GitHub abans de declarar la integració. No se superen els límits
de desplegament, FTP, migracions, flags, configuració o proves d'entorn.
La revisió d'integració és estàtica: no s'atribueixen proves noves ni CI PASS.

### Execució de DEC-UC053-INTEGRACIO-2026-10-28-01 — #1393 fusionada

GitHub confirma #1393 **MERGED** a `main@3fc0d618dd8d553dda7252dadea29c2206c19373`,
pares `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` i
`d99dc07dea8b2815fb6b22dd5a2abd3097174caf`; arbre
`21e09aa9bcea87a773b8043c95326b14406b8ae2` idèntic al HEAD revisat.
**DESENVOLUPAMENT COMPLET A MAIN del recorregut UC-053 revalidat**, segons
DEC-GOV-UC-DEV-2026-10-16-01. [Dossier d'integració](../../documentacio/04-casos-us/UC-053/10-integracio-main-2026-10-28.md)
i [verificació exacta](../../documentacio/05-proves-i-evidencies/UC-053/2026-10-28-integracio-main/main-integration-verified.json).

Verificats 123/123 paths del lot, 32/32 fitxers de codi/proves, 67/67 fonts runtime,
26/26 promocions pendents i 6/6 blobs propietaris. Es preserven 108 paths concurrents
UC-031 i el prefix íntegre del registre, així com el manifest PAY actual.
**SUPERADA PER aquesta comprovació** la qualificació de desenvolupament només en
candidata i integració pendent del tall UC-053/08-09. Les proves anteriors
483 PASS i sintaxi32/32 mantenen els seus SHA; cap execució nova en el merge.
CI del merge: 9 checks FAIL sense passos ni runner. Entorn ajornat; sense
desplegament, FTP, DDL, flags, secrets o operacions reals.

## 2026-10-28 · EXEC-UC035-AUDITORIA-2026-10-28-01 · Consulta de registre, cadena i estat AEAT

Encàrrec exprés de la responsable en un nou xat d'auditoria i consolidació, sense
pressuposar revisions anteriors. [Abast, autorització i límits](EXEC-UC035-AUDITORIA-2026-10-28-01.md).
Main revisat `ebc252d5fbe687741405b14262c1feddb821b272`: integracions #1297/#1340
distingides de branques històriques obertes. Candidata additiva de lectura per UUID,
història immutable, predecessor global, estat AEAT individual i auditoria confirmada;
subvista Intranet inactiva que reutilitza sessió/menú/rols/HMAC. No hi ha criteri
fiscal nou, grants o activació. [Dossier, procedència, proves i dependències](../../documentacio/04-casos-us/UC-035/README.md).

Dos defectes de respostes tardanes del JS compartit es documenten amb sonda FAIL,
sense implementació competidora. Manifest PAY i descoberta queden vinculats als
fronts propietaris. Notes SUPERADA PARCIALMENT PER a les fonts històriques UC035,
sense promoció íntegra ni supressió dels objectius pendents. Proves locals separades
de MySQL/CI/hosting; es conserva l'ajornament d'entorn de 26/10. Cap merge,
desplegament, FTP, migració de BD, flag o notificació operativa autoritzats.

## 2026-10-28 · EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02 · Completar el recorregut intern

Encàrrec exprés de la responsable: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET».
[Autorització, límits, alternatives i procedència](EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02.md).
SUPERADA PARCIALMENT la limitació del primer lot UC035 quant a cerca, detall, paginació,
verificació global, exportació auditada de consulta, manifest PAY i descoberta autoritzada.
Es manté la mateixa PR #1394, sobre main `ebc252d5fbe687741405b14262c1feddb821b272`, sense merge.

Desenvolupament complet del **recorregut intern UC035 v2**, segons [dossier i proves fixades](../../documentacio/04-casos-us/UC-035/README.md),
separat de main, CI, entorn i desplegament. L'allowlist interna explícita reutilitza el resolver canònic;
no es concedeixen permisos ni es converteix el grant PDF UC080 en consulta fiscal.
L'auditor temporal/restringit continua bloquejat per **codi UC045/059 absent**, no per una simple prova d'entorn;
exportació per període/custòdia/paquet complet són UC037/084. Sense nova aprovació fiscal ni autorització
de desplegament, FTP, DDL de hosting, flags, grants, AEAT o SMTP. Entorn expressament ajornat preservat.

## 2026-10-28 · EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03 · Compleció amb auditor temporal

Continua el mateix encàrrec exprés de completar UC035 i les dependències del recorregut.
[Concreció tècnica, procedència i límits](EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03.md).
**SUPERADA PARCIALMENT PER aquesta continuació** la limitació interna d'EXEC-02: DISSENY
acredita absència de codi UC045/059, però no s'ha localitzat prohibició ni front propietari
que impedeixi implementar-la. Concessió de factures exactes, compte Intranet verificat,
secret independent hash-only, dates UTC, exportació separada, revocació versionada i historial
real queden desenvolupats dins d'UC035; no es creen comptes/rols ni drets PDF/paquet d'altres UC.

Main revalidat `d459ac45a1407994ea21a64aa3b97f054659518d`; es preserven UC128/UC031/UC007/UC053,
registre de decisions, manifest i productors canònics. El darrer delta respecte de
`94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` és exclusivament documental. [Dossier de compleció i proves](../../documentacio/04-casos-us/UC-035/07-acces-auditor-i-complecio-2026-10-28.md).
La candidata completa no acredita certificació canònica **DESENVOLUPAMENT COMPLET**:
DEC-GOV-UC-DEV-2026-10-16-01 exigeix integració a main, i el merge continua expressament
no autoritzat. DDL només versionada, flags OFF; cap desplegament, FTP, concessió real,
activació, AEAT o SMTP. Es conserva l'ajornament exprés de l'entorn.

## 2026-10-28 · EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02 — compleció del registre de devolucions

**Encàrrec expressament acordat:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Es completa el recorregut general UC-028 segons els contractes vigents: atestació independent i custòdia, operador/preview/confirmació/consulta, un REFUND amb N assignacions, procedència monetària directa o indirecta, consum de saldo i notificació recuperable. [Traçabilitat, fonts, alternatives i límits](EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02.md) i [dossier de desenvolupament](../../documentacio/04-casos-us/UC-028/03-desenvolupament-recorregut-complet-2026-10-28.md). Publicació a [#1390](https://github.com/orgmeriemprismacat-del/verifactu/pull/1390); no equival a integració a main. La verificació d'entorn segueix ajornada a [#1396](https://github.com/orgmeriemprismacat-del/verifactu/issues/1396). Es preserven els fronts #905/#1295/#903 i les millores de main. No és nova aprovació fiscal, designació d'un signador real ni autorització de merge, desplegament, FTP, DDL, flags, banc o SMTP.

**Bloqueig de codi revalidat:** main i #903 encara rebutgen als consumidors futurs les sortides REFUND de procedència indirecta. UC028 comprova aquesta compatibilitat dins la transacció i desfà el retorn quan falta. La prova i la dependència #739 queden documentades sense modificar el fitxer d'aquell front. **No es declara DESENVOLUPAMENT COMPLET global** mentre aquest recorregut aprovat continuï bloquejat; no es confon amb QA d'entorn pendent.



**Continuació additiva del mateix encàrrec:** lectors UC028 de CourseChange/Cancellation, drets signats per UUID de crèdit, bindings immutables del resultat i verificació completa abans de notificar. La manca inicial de lector queda superada només per aquestes peces en branca; el bloqueig compartit #903 i la limitació separada de CREDIT_CREATE sobre traspassos sense scope continuen documentats. No es canvien productors, guards fiscals ni titulars llegats.


## 2026-10-28 · DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01 — compleció i autorització de fusió UC-028

**ACORDADA EXPRESSAMENT:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN». [Decisió i límits](DEC-UC028-INTEGRACIO-MAIN-2026-10-28-01.md); [tancament de desenvolupament](../../documentacio/04-casos-us/UC-028/07-tancament-desenvolupament-2026-10-28.md).

**SUPERADA PER aquest encàrrec**, només per al registre UC028, la restricció anterior de no fusionar #1390. El hunk de 14 línies de compatibilitat de procedència ha estat publicat al seu front propietari #903@431315be15166b26a5ce45d2da0bcd52f6679f11; s'extreu idèntic a #1390 sobre el fitxer canònic, sense integrar tota #903. La revisió selectiva conserva la política de factura/pagador/ordre i verifica exclusivament un REFUND indirecte ja existent d'un cas UC028 COMPLETED. No és autorització per crear retorns bancaris, fiscalitat ni crèdits ficticis.

**Estat del perímetre UC028:** DESENVOLUPAMENT COMPLET EN CANDIDATA, subjecte a comprovació dels SHA integrats en main segons DEC-GOV-UC-DEV-2026-10-16-01. La limitació anterior de CREDIT_CREATE sense scopes físics en UC071/029 continua #739/#927 i no s'atribueix a la funció de registrar un retorn amb drets ja existents. Proves d'entorn ajornades #1396, CI sense passos #235. No desplegament, FTP, DDL/migracions, flags, banc, SMTP ni AEAT.

### Certificació postmerge — fdd153e718d26932e68f174e4d3a111dc6ae79c6

GitHub confirma PR #1390 **MERGED** a `main@fdd153e718d26932e68f174e4d3a111dc6ae79c6`; pares main `9b0d86f752190496d29bf57aa896b5ee9c87fe39` i candidata `6a152c85c0e27703f2c8553f29ee814fa441d0ec`, arbre `e70ea8d36f45b5561874bd4c5fc50347eb450178` idèntic a la candidata. S'han contrastat 136 fitxers de canvi, cap `original/` ni `codi-drive/`, ledger `20ba6e18edf8d7678cae4e45aa379731df1dba90` idèntic al que tenia 72 PASS, resta de serveis rellegits i activació OFF. **DESENVOLUPAMENT COMPLET A MAIN per UC-028, únicament el perímetre de registre. SUPERADA PER aquesta comprovació** la reserva anterior de qualificació «en candidata». [Dossier 08](../../documentacio/04-casos-us/UC-028/08-verificacio-integracio-main-2026-10-28.md). Les proves d'entorn/CI no es donen per executades (#1396/#235), ni s'han integrat les altres parts de #903 o les UCs #927/#905/#1295. Cap deploy, FTP, DDL, flags, banc, AEAT ni SMTP.

## 2026-10-24 — DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01: descompte posterior al cobrament, decisió del client

**ACORDADA expressament per la responsable el 24/10/2026.** En la compra ordinària, quan s'ha sol·licitat un descompte, es resol i s'aplica abans de facilitar l'enllaç de pagament. Si excepcionalment es reconeix un descompte després de pagar, es concilien factura, import ja pagat, deute pendent i pagador; només si existeix un import real a favor del pagador se li demana escollir entre **devolució** o **saldo a favor**. Sense resposta confirmada no s'executa cap dels dos. En PACK/GRUP, el pagador pot no ser l'alumne, i s'ha de respectar la identitat i titularitat de l'operació; sense fragmentar CHARGE, reescriure factura ni crear REFUND sense sortida real. No canvia la política d'elegibilitat ni resol la classificació fiscal.

**Document complet:** [DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01](DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md). **PR #1295 DRAFT / EN BRANCA**, no integrat per aquest registre fins a fusió. S'hi afegeix política pura de confirmació del pagador sense efectes econòmics; integració Intranet/SIF, persistència de la tria, classificació UC-074, devolució/saldo i proves E2E PENDENTS. **PENDENT VALIDACIÓ FISCAL** quan pertoqui. Sense autorització de merge, DDL, flags, SMTP, FTP ni producció.

## 2026-11-03 · DEC-UC020A-PREU-CJ-NO-VERIFICABLE-2026-11-03-01 · Presentació de preu quan no es pot verificar el Carnet Jove

**ACORDADA EXPRESSAMENT** per la responsable durant la revisió del formulari: quan falla tècnicament la verificació CJ, no mostrar «pendent de verificació» si és possible resoldre de manera independent la tarifa d'Alumne PrisMa o l'ordinària; mostrar entre parèntesis «no s'ha pogut verificar el Carnet Jove». No confondre el 503 amb denegació ni concedir descompte CJ sense prova. Un únic POST de recàlcul sense reclamar CJ, preu i dret AP resolts pel servidor, checkbox CJ desmarcat i validació de POST definitiva intacta. Un segon error/SQL o oferta invàlida continua bloquejant la inscripció. Resolts també els marcadors de conflicte de la pàgina d'inscripció. [Decisió, proves i límits](DEC-UC020A-PREU-CJ-NO-VERIFICABLE-2026-11-03-01.md). **IMPLEMENTAT EN BRANCA, PROVES V8 AÏLLADES, NO VERIFICAT EN HOSTING, NO DESPLEGAT**; la PR #1495 i l'activació real de SOAP continuen pendents de conciliació i validació. Cap merge, FTP, flags, credencials ni efectes fiscals autoritzats per aquesta entrada.


## 2026-11-03 · DEC-UC020A-CJ-NO-ASSOCIAT-AP-2026-11-03-02 · Avís Carnet Jove no associat i descompte Alumne PrisMa

**ACORDADA EXPRESSAMENT**: quan la consulta SOAP de Carnet Jove retorna un `false` confirmat, conservar un avís visible («No hem pogut verificar que el teu NIF/NIE estigui associat a un Carnet Jove») mentre s'aplica el preu d'Alumnes PrisMa, si la cerca d'històric l'acredita, o la tarifa ordinària en cas contrari. Checkbox CJ desmarcat; cap dret CJ concedit per la nota. S'afegeix al preview una cinquena marca no personal només per denegació explícita, sense canviar els quatre camps de preu, ni el POST autoritatiu o la política fiscal. Diferent d'un error tècnic/503, que no és denegació. Proves JS amb 11 escenaris sintètics PASS; PHP natiu/WEB-DEV encara pendents. [Decisió i traça](DEC-UC020A-CJ-NO-ASSOCIAT-AP-2026-11-03-02.md). **IMPLEMENTAT EN BRANCA #1505, NO MERGED, NO DESPLEGAT**.


## 2026-11-03 · DEC-UC020A-INTEGRACIO-MAIN-2026-11-03-03 · Autorització d'integració PR #1505

**ACORDADA EXPRESSAMENT** la integració de la PR #1505 per a revisió posterior de la responsable. [Decisió i límits](DEC-UC020A-INTEGRACIO-MAIN-2026-11-03-03.md). Després d'un `false` explícit del proveïdor, Carnet Jove es desmarca i les altres opcions es desbloquegen; s'aplica AP si s'acredita, altrament tarifa ordinària, amb avís de no associació. La verificació tècnica no disponible (503) és un estat diferent. La integració s'autoritza només a `main`, **sense desplegament, FTP, flags, BD, Redsys o SIF**. L'evidència disponible és 11 escenaris/111 assercions V8 amb APIs Node/DOM simulades i sintaxi JS; **PHP/MySQL/SOAP/WEB-DEV E2E pendents**. La decisió anterior de PR en esborrany queda superada en el punt concret d'autorització de merge; no se'n certifica l'execució fins que GitHub retorni el SHA real.

## 2026-11-03 · DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01 — From/Reply-To/To per missatge

**ACORDADA EXPRESSAMENT** («no pot anar per variables el correu emissor ... revisa el codi original» i «fes»). Contacte té dues identitats de missatge, no un `WEB_SMTP_FROM_EMAIL` global: confirmació des de `no-reply@prisma.cat` a la persona i avís a Secretaria des de `secretaria@prisma.cat` amb Reply-To del visitant (excepció segura davant el From de visitant de l'antic `Mail.php`). Credencials de transport separades, modes DEV `mock/sink/redirect` preservats, cap enviament real activat. [Decisió, referències, límits i proves](DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01.md). **IMPLEMENTAT A MAIN (PR #1512, merge `68746b0361a7ac7a959ed17b089bf305afd75ef1`), PHP NATIU/HTTP/SMTP/FTP PENDENTS**, sense canvi a les altres pantalles ni a SIF/PAY.

## 2026-11-03 · DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02 — transport original Mail.php a Contacte

**ACORDADA EXPRESSAMENT** per la responsable: «si aqui l'original anava nomes amb mail.php doncs fem aixo». Es recupera `Mail.php`/`mb_send_mail()` només per `/contacte`, amb plantilla original de tiquets i dues identitats separades. `mock` no envia; `redirect` substitueix tant To com Reply-To per la bústia QA; `sink` queda deshabilitat per a Contacte (no imposable via PHP mail), sense consultar `params` ni necessitar credencials SMTP. `Mail::sendMessage()` conserva el comportament i exposa el resultat booleà. **SUPERADA PARCIALMENT** la DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01 en el transport, **ACTUALITZADA PARCIALMENT** la DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01 en la compatibilitat sink; la separació d'identitats, AJAX/CSRF i seguretat resten vigents. [Decisió i proves](DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02.md). **IMPLEMENTAT EN BRANCA, tests PHP/hosting i FTP pendents**; no activar PRE/PROD.

## 2026-11-04 · DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01 — From de confirmació Contacte

**ACORDADA EXPRESSAMENT:** canviar només l'emissor del missatge de confirmació de `/contacte` de `no-reply@prisma.cat` a `no-reply@formacio.prisma.cat`. El `Reply-To` de Secretaria, el destinatari lògic, el From de la notificació interna, les plantilles, `Mail.php`/`mb_send_mail()` i els modes de prova DEV es mantenen. [Decisió i límits](DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01.md). **SUPERADA PARCIALMENT** la DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02 i l'historial de la DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01 exclusivament en l'emissor de confirmació. **IMPLEMENTAT EN BRANCA, tests PHP/hosting/FTP pendents**; no prova d'enviament real ni canvi DNS.


## 2026-11-09 · DEC-WEB-DEV-SIM-CONSUM-MERGE-2026-11-09-01 — Integració de consum fictici a WEB-DEV

**ACORDADA EXPRESSAMENT** per la responsable («integra'l amb el main»). PR #1620 (inclou la dependència PR #1603) **MERGED** a `main@a42d6a26946595c253d483a30b194dbd13d0179b`. Proporciona un consumidor de saldo estrictament **fictici i limitat a la sessió PHP WEB-DEV**, amb clau privada de QA, entorn simulation i flag OFF per defecte, sense inscripcions, crèdit monetari SIF, factures ni pagaments. No supera el bloqueig `COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE`. Aquest merge **NO** autoritza desplegament ni activació, no conclou la issue #1619 de checkout real amb saldo i Redsys TEST. Comprovacions de càlcul/codi JS 20/20; PHP natiu/HTTP/FTP/BDD no executats en aquesta integració. [Decisió completa](DEC-WEB-DEV-SIM-CONSUM-MERGE-2026-11-09-01.md) i [dossier](../../documentacio/04-casos-us/UC-029/WEB-DEV-SIM-CONSUM-2026-11-08.md).

## 2026-11-09 · Proposta automàtica de província al pas fiscal de PAY CURS

**DEC-UC014-POSTAL-PROVINCE-AUTOFILL-2026-11-09-01 · ACORDADA.** La responsable decideix mantenir la inscripció sense província i proposar-la únicament a `/confirmarFacturacioAuto/` a partir del prefix del CP fiscal espanyol, editable i sense sobreescriure dades manuals. El resum i l'avís s'actualitzen; cap nova validació postal obligatòria ni canvi a SIF/CSRF/Redsys. [Regla, alternativa i traçabilitat](DEC-UC014-POSTAL-PROVINCE-AUTOFILL-2026-11-09-01.md). Estat: IMPLEMENTAT en codi, prova funcional PAY-DEV i desplegament pendents.

## 2026-11-09 · DEC-UC014-REDSYS-AUTO-HANDOFF-2026-11-09-01 — Eliminar el pas visual redundant de `efectPagAuto`

**ACORDADA EXPRESSAMENT:** la responsable del projecte confirma «eliminem la pantalla doncs». La revisió fiscal i el botó final continuen a `confirmarFacturacioAuto/`. `efectPagAuto/` **no s'elimina com a endpoint**: revalida el POST, sessió i nonce, matrícula, revocació, dades fiscals, credencials, intenció SIF i signatura Redsys, i fa POST automàtic amb els camps signats directament al TPV. S'elimina únicament la segona pantalla amb DNI/titular/import i els botons «En un altre moment» / «Confirmo el pagament»; queda el botó de navegació accessible sense JS. CURS/fraccions; PACK/GRUP/REGAL/TALLER no canvien. **COMPLEMENTA** `DEC-UC014-REVIEW-2026-11-09-01` (no supera la revisió final ni l'acceptació fiscal). [Decisió, alternatives, proves i límits](DEC-UC014-REDSYS-AUTO-HANDOFF-2026-11-09-01.md). **IMPLEMENTAT EN BRANCA**, proves de contracte pendents d'execució Node/PHP i E2E PAY-DEV/Redsys/SIF, no desplegat ni autoritzat PRE/PROD.


## 2026-11-10 · DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01 — Processador Redsys només per origen seleccionat

**ACORDADA EXPRESSAMENT** («aplica-la doncs»). Un error de càrrega de `RedsysGroupInvoiceService.php:502` feia fallar `WORKER_SETUP_HANDLERS` abans de reclamar una notificació `CURS` perquè el worker instanciava anticipadament també PACK/GRUP/REGAL/USOC. El worker passa a registrar factories tancades per `SOURCE_TYPE` i a crear només el handler seleccionat dins del circuit canònic de claims, mutex, custòdia, auditoria i retries. Es manté el `RedsysCallbackDispatcher` original per validar el snapshot, sense modificar la factura, el cobrament ni l'AEAT. No hi ha fallback entre orígens; `WITHDRAWN_COURSE_DEBT` conserva el seu opt-in privat. [Decisió detallada](DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01.md) i [dossier UC-003](../../documentacio/04-casos-us/UC-003/24-incidencia-cua-redsys-rellotge-2026-11-09.md). **Desenvolupament sense BD, 18 proves locals natives PASS, sense validació MySQL/Comvive/FTP/TPV/factura/correu**. Activar o deixar actiu RUN podrà processar els jobs pendents previs; conciliació econòmica obligatòria abans d'acceptació.


## 2026-11-10 · DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01 — Destinatari del rebut de pagament CURS

**ACORDADA EXPRESSAMENT** («el correu electronic que s'ha d'agafar es el que posem a la confirmacio de dades de facturacio»): les confirmacions de cobrament de curs han d'utilitzar `confirmed_billing.email` de la intenció immutable PAY/SIF i **no** `WEB.inscripcions.CORREU`. Es conserva el hash de destinatari a l'outbox, es torna a validar contra l'intent signat abans i després del claim SMTP, sense canviar F1/CHARGE, callback, idempotència ni les regles de missatgeria acadèmica. El marcador `FROZEN_PAY_BILLING_EMAIL_HASH` distingeix el nou contracte; missatges antics adreçats a `CORREU` pendents es bloquegen per conciliació, mai es reescriuen ni s'envien a un destinatari diferent automàticament. Els dos cobraments DEV `375760856418` i `622133539556` consten `CONFIRMED` amb factures `A2026/002923` i `A2026/002922`, però les feines `INCIDENT` requereixen recuperació postcommit separada, sense reemesos fiscals. [Decisió, proves i límits](DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01.md). Sense SMTP, FTP, MySQL, AEAT ni recuperació real executats per aquesta decisió.


## 2026-11-10 · DEC-UC058-POSTCOMMIT-NOTICE-RECOVERY-2026-11-10-01 — Recuperar avisos de factures ja emeses

**CONTINUACIÓ TÈCNICA de [DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01](DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01.md)**, amb dades aportades per la responsable: els rebuts CURS `375760856418` i `622133539556` tenen `CHARGE CONFIRMED` i factures `A2026/002923` i `A2026/002922` `ISSUED`, però els jobs estan en `INCIDENT` per la validació de destinatari i `notification_outbox` continua sense files. Es prepara recuperació CLI privada i estrictament DEV de l'outbox amb mode `INSPECT` sense escriptures i mode `APPLY` amb doble opt-in i DS_ORDER explícits; comprova prova bancària, factura, origen i correu de facturació immutable; casos múltiples, mixtos o inconsistents = revisió manual. **No es modifiquen cua, incidències, banc, F1, AEAT, WEB ni SMTP; no s'executa la recuperació en hosting.** [Decisió i controls](DEC-UC058-POSTCOMMIT-NOTICE-RECOVERY-2026-11-10-01.md). L'outbox PENDING no acredita enviament; els incidents originals es concilien separadament.


## 2026-11-10 · DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01 — AEAT TEST + PDF/QR + correu de cobrament amb PDF

**ENCOMANAT expressament per la responsable:** «podem resoldre de cop perquè no rebem correus, perquè no es genera el pdf, perquè no s'envia a l'aeat». Els dos rebuts CURS `375760856418` i `622133539556` consten `CONFIRMED/ISSUED`, però `factura.ESTAT_AEAT=PENDING`, `factura_documents=0` i `notification_outbox=PENDING`. Es manté l'emissor fiscal canònic i les tres cues existents; s'afegeixen un inspector únic read-only i adaptadors Comvive privats, DEV-only i OFF per defecte per delegar als workers originals AEAT TEST, PDF/QR i SMTP QA. El consumidor CURS no lliura cap factura sense PDF privat READY amb hash i destinatari fiscal ALTA verificats ni sense un resultat AEAT ACCEPTED; conserva PENDING amb WAIT_AEAT/WAIT_PDF, adjunta el PDF quan està preparat i revalida després del claim abans d'SMTP. No canvia drets, facturació, Redsys, fiscal_queue, document_job ni la cadena AEAT; no envia a producció. **La creació del PDF no es confon amb l'acceptació AEAT i el QR final requereix encara readback independent (DEC-PDF-QR-FINAL).** Codi i procediment: [decisió](DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01.md) i [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-POSTPAYMENT-AEAT-PDF-SMTP-2026-11-10.md). Tests PHP, MySQL, hosting, SMTP, AEAT TEST, lectura QR i activació Comvive pendents; merge GitHub no equival a desplegament ni a enviament.

## 2026-11-12 · EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01 — Conciliació de SCHEMA_AUDIT a DEV

Continuació tècnica expressament encomanada de DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01. L'inspector existent compara els 60 noms/hashes del bootstrap, classifica les 85 migracions pendents i separa definicions UC010, registre del seed i estat físic de cadena. Preserva les fallades globals; cap compte root, DDL/DML, ledger fictici, excepció DEV ni canvi al worker/preflight. [Abast, alternatives, procedència i límits](EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01.md). IMPLEMENTAT EN BRANCA #1688, proves locals nadiues amb fonts/PDO simulat; MySQL8/Comvive, integració, desplegament i remissió no acreditats.


## 2026-11-12 · DEC-AEAT-DRIFT-MERGE-2026-11-12-01 — Integració del diagnòstic AEAT #1688

**ACORDADA EXPRESSAMENT** per Meriem: integrar la PR si el canvi de diagnòstic no presenta problemes, per executar després l'inspector privat a DEV. Revalidació local: 59/59 PASS amb PHP 8.4.27, revisió independent sense defectes bloquejants; codi de dades només lectura, worker/preflight/SQL històrics preservats. Conciliació amb main dc6ed5e, conservant #1718. **SUPERADA** la restricció anterior de draft/integració pendent, sense ampliar permisos de remissió o reparació. [Autorització, evidències i límits](EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01.md). Resultat efectiu a [PR #1688](https://github.com/orgmeriemprismacat-del/verifactu/pull/1688); hosting/MySQL8 i informe V3 real pendents. CI GitHub no acreditada: els dos jobs inspeccionats no van executar passos.


## 2026-11-13 · DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01 — unificació del perfil WEB.params d'inscripció

**ACORDADA EXPRESSAMENT:** la responsable confirma que on aparegui la clau de còpia `autentificacioInscripcioCopiaInscripcions` s'ha d'alinear amb el CURS normal: **`autentificacioInscripcioCopiaInscripcionsFormacio`** per a CURS, PACK, GRUP, USOC/Afiliat, TALLER i BESCANVIA. No s'ha de canviar mai el transport `MailSMTPComvive` ni les credencials originals de `WEB.params`; **SUPERADA PARCIALMENT PER** [DEC-WEB-PAY-MAILCONFIG-2026-12-30-01](DEC-WEB-PAY-MAILCONFIG-2026-12-30-01.md) pel transport SMTP fix, mantenint interfície i perfils; el perfil `autentificacioInscripcio` continua separat. S'actualitzen els avisos interns del GRUP a `inscripcions@formacio.prisma.cat` i `resguard.secretaria@formacio.prisma.cat` sense alterar els correus dels participants, plantilles, composició acadèmica, `IDPAG`, COMMIT ni SIF. **SUPERADA PARCIALMENT** la clau `params` de la decisió [04/11](DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01.md), i la PR #1739 de reversió del CURS queda desfasada; es consoliden les correccions tècniques de PACK #1731 i GRUP #1737. [Decisió completa](DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md). Els tres escriptors complementaris també tenen corregits els SELECT SMTP reexecutats i els INSERT sense cursor, sense alterar la semàntica. **IMPLEMENTAT A MAIN (PR #1748, commit 595cac7e08c672eaeb54911a3f4a181dc39eacbb) / PROVES ESTÀTIQUES**, MySQL8/SMTP Comvive/bústia QA/FTP/host pendents. No s'ha repetit cap inscripció ni enviat cap correu real.

---

## 2026-11-15 · DEC-UC058-WORKER-DENEGATS-2026-11-15-02 — Un sol worker de denegacions per CURS/PACK/GRUP

**ACORDADA expressament:** el correu de pagament denegat no es tramita des de PHP-FPM, sinó des d'un **únic worker privat Comvive** per als tres tipus CURS/PACK/GRUP. Es notifica el comprador o responsable, Gestió i `resguard.gestio@formacio.prisma.cat` només per KO Redsys definitiu i signat. Outbox idempotent, permisos/identitats congelats, tres missatges per comanda, cap factura ni CHARGE, QA exclusiu a DEV. **SUPERADA PER aquesta decisió la via post-ACK de DEC-UC058-CORREU-IMMEDIAT-DENEGAT-2026-11-15-01.** Implementació en PR #1801 (integració de codi a main autoritzada 16/11/2026), PHP/MySQL/SMTP/Comvive pendents. [Decisió vigent](DEC-UC058-WORKER-DENEGATS-2026-11-15-02.md) · [auditoria dels correus originals](../../documentacio/04-casos-us/UC-058/2026-11-15-auditoria-correus-pagament-denegat.md).

## 2026-11-15 · DEC-UC058-CORREU-IMMEDIAT-DENEGAT-2026-11-15-01 — Avís de denegació al comprador i Resguard després del callback Redsys

**SUPERADA PEL WORKER ÚNIC (DEC-UC058-WORKER-DENEGATS-2026-11-15-02).** Aprovació històrica: quan un pagament CURS té un resultat bancari **definitiu, signat i sense CHARGE**, avisar immediatament el comprador i `resguard.gestio@formacio.prisma.cat` sense esperar al cron ordinari. L'ACK de Redsys es completa abans de fer cap outbox/SMTP; no s'envia dins la transacció bancària. La via curta només és PAY-DEV/QA (FastCGI, cutoff i flags explícites), amb els crons idempotents existents com a recuperació i sense correus per estats intermedis/REVIEW. **Implementat a PR #1801; fusió de codi autoritzada 16/11/2026, PHP natiu/MySQL/SMTP/hosting/FTP, enviament real i PRE/PROD PENDENTS**. [Decisió i controls](DEC-UC058-CORREU-IMMEDIAT-DENEGAT-2026-11-15-01.md).

---

## 2026-11-16 · DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01 — Recuperar el correu original de denegació

**ACORDADA per la responsable en una reclamació funcional sobre el worker negatiu integrat:** recuperar el text, requadre de la comanda i **firma de PrisMa de sempre**, la capçalera de redirecció QA `Prova DEV · destinatari original previst: <email>` com a primera línia del correu, i treure «· COMPRADOR» (i qualsevol rol tècnic) dels assumptes de denegació. CURS/PACK/GRUP utilitzen `OriginalPaymentMailTemplate::denied()` i el mateix footer que el pagament confirmat; el transport només canvia el banner per al missatge negatiu. Les URLs antigues amb tokens AES i IBAN històrics no es publiquen sense validació de vigència; es conserva el consell de targeta/transferència. **Aquesta és una correcció de presentació sense modificacions de Redsys, facturació, cuers AEAT o idempotència.** [Decisió i abast](DEC-UC058-CORREU-DENEGAT-PARITAT-ORIGINAL-2026-11-16-01.md) · [auditoria](../../documentacio/04-casos-us/UC-058/2026-11-15-auditoria-correus-pagament-denegat.md). Implementat en candidata, proves PHP/MySQL/SMTP i desplegament pendents.

---

## 2026-11-16 · DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02 — Assumpte original i reintent amb bancs actualment a la plantilla PAY

**ACORDADA expressament per la responsable:** l'assumpte del correu de pagament denegat no ha de mostrar mai un codi d'exemple sinó el codi real de la inscripció, tal com fa l'original en CURS/GRUP. En PACK, la variable original `$codiCurs` estava indefinida; no substituir-la per dades fictícies. Recuperar els dos IBAN i beneficiaris exactament des de les plantilles WEB/PAY de pagaments `missatgeTextManeresPagar{,2}.php`, i reconstruir una URL funcional de reintent abans d'SMTP amb `CoursePaymentContinuationLink` (CURS) o `GroupedPaymentAccessToken` (PACK/GRUP), llegint `keyEncriptar` vigent, data de tall i custòdia bancària signada, comprovant IDPAG, saldo, permís i revocacions. Caducitat gp2 acotada a 7 dies quan no està configurada una durada inferior; token només a memòria del worker, estable pre/postclaim i compartit en les còpies d'una ordre. **SUPERADA** l'excepció anterior de no incloure IBAN ni URL; el worker únic, la firma original, el banner DEV i els controls SIF continuen vigents. **IMPLEMENTAT EN BRANCA, PHP/MySQL/SMTP/navegador PAY i desplegament no acreditats.** [Decisió i procediment](DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02.md) · [UC-058](../../documentacio/04-casos-us/UC-058/2026-11-15-auditoria-correus-pagament-denegat.md).

---

## 2026-11-16 · DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01 — Nou pagament de CURS després de Redsys denegat definitivament

**Petició de la responsable:** una denegació Redsys definitiva no ha de bloquejar indefinidament un nou intent de pagament. Referència del checkout reportada: `9ee6b0cb3319e596` (el log privat és necessari per identificar la causa exacta, no disponible aquí). **Implementació en branca:** el pagament CURS DEV pot retirar atòmicament la intenció anterior amb notificació signada `ERROR` i una única evidència `CAPTURED`, només si no hi ha cap cobrament, factura, claim, cua Redsys o un altre TPV sense resoldre; es registra prova immutable a `redsys_verified_intent_retirement`, s'allibera la vinculació comercial i es prepara un nou `DS_ORDER`. La via administrativa UC112 sense callback, els altres tipus, PRE i PROD romanen intactes. **Pendent:** execució PHP, MySQL8/Redsys/HTTP/FTP i verificació a PAY-DEV. [Decisió i garanties](DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01.md).


---

## 2026-11-16 · DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01 — Recuperar la paritat visual de «Mostrar un resum»

**ACORDADA EXPRESSAMENT:** la responsable aporta una captura del modal original i indica que el resum de curs actual havia de mantenir exactament aquell estil. La font visual és `original/web/Curs.php::crearTastet()` i `Video::mostrarVideoTastet()`; es manté l'únic renderitzador segur `PublicPrismaSummary` a WEB-DEV. S'estabilitza també dins del fragment AJAX el tancament negre, el vídeo/caràtula superior, les columnes 8/4 i el peu blau clar; portada de vídeo només si l'arxiu existeix, en cas contrari imatge del curs. Invalida CSS v5 per inici, curs, packs, CDD, tastets i perfils, i corregeix el JS obsolet de perfils a v6. Sense ampliar preus, inscripció/regal, PAY/SIF ni PRE/PROD. [Decisió detallada](DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01.md) · [runbook de comprovació FTP/visual](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-VISUAL-ORIGINAL-2026-11-16.md). **DOCUMENTAT i IMPLEMENTAT EN BRANCA, proves natives/HTTP/FTP i comparació visual encara pendents.**

## 2026-11-16 · DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01 — Justificants resolts i missatges sota la taula

**ACORDADA expressament:** la responsable indica que, quan la validació documental ja està resolta, el justificant no s'ha de poder tornar a obrir des de «Validar descomptes», ja que la revisió tancada retorna 409. També exigeix distingir en el missatge els conflictes de resolució, absència de document, integritat i estat, sense interpretar qualsevol 409 com a document inexistent. Els missatges d'estat de validació, avisos a ALUMNE/SECRETARIA i informacions de pagament es traslladen de sota el botó ENVIA/APLICAT a un bloc discret sota la taula corresponent, separat per inscripció; la columna conserva només controls. Els guards de PAY, la custòdia de justificants, el circuit de pagament, el journal idempotent i les notificacions no canvien. [Decisió i casos límit](DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01.md). **IMPLEMENTAT EN BRANCA**, regressions actualitzades, sense proves E2E PHP/MySQL/HTTP/FTP ni desplegament; no fusionat a main.


---

## 2026-11-17 · DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01 — Recuperació real del DOM «Mostrar un resum»

**ACORDADA EXPRESSAMENT («FES»)** després de la constatació que la PR #1868, tot i estar integrada, no s'assemblava a la captura original. **SUPERADA PARCIALMENT** la interpretació visual de [DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01](DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01.md): el nou codi restaura el `p.modal-descripcio-curta` quan la descripció és un paràgraf, el DOM de columnes `d-flex flex-row` / `col-md-8` / `col-md-4`, selecciona imatges grans existents amb fallback a perfil, obliga 16:9 i impedeix que el breakpoint CSS antic oculti el separador dret. Reescriu un únic CSS compartit i el carrega en v6 a tots els consumidors; conserva la càrrega diferida de YouTube i els controls WEB-DEV sense activar pagaments ni inscripcions. Inclou test browser sintètic (1024/784/390px), proves estàtiques i runbook FTP. [Decisió detallada](DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-HTML-ORIGINAL-2026-11-17.md). **IMPLEMENTAT EN BRANCA, QA HTTP/FTP WEB-DEV encara pendent.**


---

## 2026-11-17 · DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02 — Restauració real del lateral de «Mostrar un resum»

**ACORDADA EXPRESSAMENT («restaura»)** arran de dues captures on el lateral nou només contenia «Durada» i «Perfils», però l'original mostrava en aquest ordre **Inscripció, Regala aquest curs, Durada, Nivells, Preu i Edicions amb perfil + info**. Se supera parcialment la restauració de DOM anterior, que no recuperava les dades ni els controls. `PublicPrismaSummary` manté el model read-only: comprova la pròxima edició pública per oferir **enllaços de navegació locals** a WEB, llegeix tarifes vigents base i Alumne PrisMa com a **rang orientatiu** (sense promesa d'elegibilitat; checkout valida preu definitiu), conserva la supressió de regal subvencionat i mostra `+ info` només davant perfils registrats o pendents identificables. Cap alta, Redsys, pagament, factura ni canvi PRE/PROD. CSS v7, una sola plantilla compartida, proteccions i regressions CURS/PACK. [Decisió](DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-LATERAL-ORIGINAL-2026-11-17.md). **DOCUMENTAT/IMPLEMENTAT en branca; les proves reals PHP/MySQL/Chromium/WEB-DEV/FTP segueixen pendents fins a evidència.**

## 2026-11-17 · DEC-UC118-GRUP-CONFIRMACIO-PAGAMENT-2026-11-17-01 — Continuació del pagament des del comprovant grupal

**ACORDADA EXPRESSAMENT:** la confirmació de matrícula de grup recupera el títol real, convocatòria i contacte emmascarat; permet navegar al pagament amb un POST del mateix origen que valida de nou el journal acadèmic i genera una invitació PAY separada, V1 o gp2 segons la política existent. Es mantenen el hash directe a /pagaments/HASH, OTP, pagador, receptor fiscal, Redsys i SIF sense iniciar operacions econòmiques en el rebut. Modifica parcialment la restricció original de lectura estrictament acadèmica, sense convertir gc2 en un token de pagament.

Decisió detallada: DEC-UC118-GRUP-CONFIRMACIO-PAGAMENT-2026-11-17-01.md. IMPLEMENTADA EN BRANCA, PENDENT proves HTTP/MySQL/PAY-DEV i desplegament.

## 2026-11-18 · DEC-UC118-GRUP-CODI-CURS-MAJUSCULES-2026-11-18-01 — Codi acadèmic majúscul abans de la proposta signada

**ACORDADA EXPRESSAMENT** (observació de la responsable sobre matrícules GRUP amb codi en minúscules): normalitzar `codi` a majúscules al primer POST acadèmic i al resum GET, no després de signar el pressupost UC118/UC091. El DOM del catàleg pot conservar l'ID en minúscules. Corregit el selector de targetes amb guions, les entrades per URL directa i la visualització dels codis històrics; no es reescriuen altes ja registrades ni el flux PAY/SIF. [Decisió](DEC-UC118-GRUP-CODI-CURS-MAJUSCULES-2026-11-18-01.md). **CODI EN PR #1936; proves natives i desplegament pendents.**

---

## 2026-11-17 · DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01 — PRE funcional amb dades pròpies i destinataris originals

**ACORDADA expressament:** PRE ha de poder executar els fluxos desenvolupats com DEV, amb `SIF_ENV=preproduction`, `web_pre`/`sif_pre`/`intra_pre` i correus als destinataris corresponents, sense bústia QA. DEV conserva QA; PRE conserva banc i AEAT de proves, flags específiques i controls de negoci. **SUPERADES PARCIALMENT** les exclusions PRE d'OTP, avisos de pagament i Secretaria USOC en l'abast d'aquesta ampliació. [Decisió, aprovació, alternatives i estats](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md). Preparació en branca; proves i hosting s'evidencien separadament, sense atribuir desplegament o correus enviats.

---

## 2026-11-18 · DEC-ENV-CODI-UNIC-MAIN-MULTIENTORN-2026-11-18-01 — Main únic per DEV, PRE i PROD

**ACORDADA EXPRESSAMENT:** un mateix codi a `main` ha de reconèixer `SIF_ENV=development`, `preproduction` i `production` sense duplicar variants PHP. Les branques `preprod` i `prod` són canals de promoció del codi; els servidors defineixen l'entorn i les BD per configuració privada, mai per un valor fix a la branca. Es preserven gates de funcionalitats, SMTP, Redsys, AEAT i secrets propis. [Decisió](DEC-ENV-CODI-UNIC-MAIN-MULTIENTORN-2026-11-18-01.md). Implementació en integració; hosting/E2E pendents.

## 2026-11-18 · DEC-UC118-CONFIRMACIO-PARITAT-PACK-2026-11-18-02 — Presentació de GRUP igual a PACK

**ACORDADA EXPRESSAMENT:** la responsable descarta la fitxa acadèmica de la pantalla grupal i demana reutilitzar la confirmació de PACK, amb títol i textos de confirmació, targeta i transferència, CSS pagamentGrup.min.css i botó «Vull pagar ara», sense dades del curs ni nova pàgina visual diferenciada. Es conserva la verificació gc2, el POST separat d'accés PAY i el control OTP. **SUPERADA PARCIALMENT** la presentació amb dades acadèmiques de DEC-UC118-GRUP-CONFIRMACIO-PAGAMENT-2026-11-17-01. [Decisió](DEC-UC118-CONFIRMACIO-PARITAT-PACK-2026-11-18-02.md). Implementat en PR; verificació real i FTP pendents.

## 2026-11-27 · DEC-UC018-REGAL-PAGAT-SIF-2026-11-27-01 — Unificar la validació del regal pagat

**ACORD FUNCIONAL de la responsable:** el SIF decideix si el regal està pagat; els regals històrics pendents seguiran el mateix contracte després d'una migració acreditada. No utilitzar FACT_REL ni OBSERVACIONS com a prova de pagament. [Contracte, límits i proves](DEC-UC018-REGAL-PAGAT-SIF-2026-11-27-01.md). Candidata en branca; cap merge, migració o desplegament autoritzat.

## 2026-11-23 · DEC-UC017-UC018-REPRESA-2026-11-23-01 — Represa de Regala i bescanvia només en branca

**ACORDADA expressament per la responsable:** reprendre el desenvolupament de compra REGAL (UC-017) i bescanvi (UC-018). **SUPERADA PARCIALMENT** la pausa de priorització registrada a #1916; cap autorització de merge, desplegament, DDL o activació. Recuperar selectivament #837/#160/#1128 sobre `main` sense copiar branches obsoletes; mantenir comprador, PAYER fiscal i bescanviador separats, compra amb 1 factura/1 CHARGE/1 dret i bescanvi amb 1 inscripció/1 consum/0 nous cobraments i factures. **PENDENT VALIDACIÓ FISCAL** restitució, valor residual i canvis de política; proves WEB/PAY/SIF i entorn pendents. [Decisió, gates i abast](DEC-UC017-UC018-REPRESA-2026-11-23-01.md).

---


## 2026-11-28 · DEC-UC017-IDEMPOTENCIA-INTEGRACIO-2026-11-28-01 — Integració selectiva idempotència REGAL

**ACORDADA expressament («doncs fes»):** reconciliar #2021 amb main, preservar #1962, validar i integrar el codi si la revisió és satisfactòria. Complementa la represa #1916 només en aquest abast. 23/23 comprovacions PHP natives amb dobles i lint del servei PASS, MySQL/Redsys/entorn pendents. Cap activació, desplegament o migració. [Decisió i evidència](DEC-UC017-IDEMPOTENCIA-INTEGRACIO-2026-11-28-01.md).

## 2026-11-27 · DEC-UC017-PAGAMENT-RECUPERAT-2026-11-27-01 — Pagament recuperat REGAL

**ACORDADA EXPRESSAMENT:** adaptar la pantalla de pagament recuperat i verificar el codi temporal. Reutilitzar CURS i l'OTP existent, sense canviar la compra immediata ni activar flags. [Decisió i límits](DEC-UC017-PAGAMENT-RECUPERAT-2026-11-27-01.md). Issue #2015. Implementació visual parcial en branca, proves i verificació servidor/entorn pendents.


## 2026-11-27 — DEC-UC017-PAY-BILLING-UI-2026-11-27-01

**ACORDADA en l'abast explícit**: adaptar la confirmació fiscal REGAL a la interfície PAY. [Decisió, límits i proves](DEC-UC017-PAY-BILLING-UI-2026-11-27-01.md). Codi candidat en branca; cap canvi fiscal, merge, desplegament o activació. Proves natives i funcionals pendents.


**Actualització 28/11/2026 — ACORDADA EXPRESSAMENT:** «ignora els github actions i integra. ja quan penji tots els ultims canvis revisarem els errors». SUPERAT el NO-GO de fusió només per a #2020; [autorització i límits](DEC-UC017-PAY-BILLING-UI-2026-11-27-01.md). CI i proves reals pendents, no desplegament ni activació. Integració només acreditada per merged=true.


## 2026-11-28 · DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01 — Extracció del generador PDF comercial REGAL

**ACORDADA expressament** per la responsable: «Extreure el generador PDF de RegalCurs.php». Renderitzador independent WEB i mirall PAY, conserva disseny, guard de reserva legacy i separació de la factura fiscal; no autoritza generació abans del cobrament en SIF ni canvis SMTP. [Decisió i límits](DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01.md). Implementació en branca; PDF real i DEV pendents.

## 2026-11-28 · DEC-UC017-PDF-REGAL-UTF8-2026-11-28-01 — Codificació explícita del PDF comercial REGAL

**ACORDADA** la correcció de la incidència per petició expressa de la responsable: «No s'especifica explícitament la codificació UTF-8 a Dompdf». Declarar UTF-8 a l'HTML i a la càrrega Dompdf; no confiar només en la detecció implícita. Preservar el disseny, les fonts, els camps, el guard legacy i la separació fiscal de DEC-UC017-PDF-REGAL-EXTRACCIO-2026-11-28-01. Aplicar a la font WEB i mirall PAY amb SHA-256 actualitzat. Regressió a `web/tests/gift_card_pdf_generator_no_db.php`; prova Dompdf real i validació visual pendents. Seguiment #1916, #2026 (integrada), #2032 (candidata); no autoritza merge, desplegament, SMTP ni canvi de regles fiscals.


## 2026-11-28 · DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01 — Targeta privada després del cobrament

**ACORDADA per a desenvolupament en branca:** generar la targeta original només amb cobrament i dret GIFT acreditats; guardar-la en custòdia privada, recuperar els mateixos bytes i codi. [Decisió](DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01.md), #2028 / #2026 / #2027 / #2025. Primer tall de snapshot i custòdia implementat en candidata; render, SMTP, autorització de reenviament i proves d'entorn pendents. No merge ni desplegament.


**Actualització 28/11/2026 — ACORDADA EXPRESSAMENT:** integrar #2032 («INTEGRA DONCS»), amb proves globals REGAL ajornades. Còpia KO interna a `resguard.gestio@formacio.prisma.cat` segons decisió expressa; notificació separada sense credencials. Autorització de fusió de codi, no de desplegament, migracions, flags ni SMTP. Integració només acreditada per merged=true.


## 2026-11-28 · DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01 — Recuperació de confirmació de bescanvi caducada

**ACORDADA en l'abast funcional:** via Secretaria com a primera opció («FES»), sense autoservei OTP. Verificar titularitat i consum SIF, generar únicament un nou enllaç temporal de lectura, sense cap mutació econòmica o acadèmica. [Decisió i límits](DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01.md). #2042/#2080. Implementat en branca amb gates OFF; rols concrets, verificació operativa, QA, conciliació i desplegament pendents.

## 2026-11-28 · DEC-UC017-UC018-DOCUMENT-UI-CURS-2026-11-28-01 — Paritat documental REGAL amb CURS
**ACORDADA expressament** en la disposició de la interfície: fila 3/3/2/4 (tipus, número, país emissor, telèfon) en escriptori, vertical en mòbil; la responsable confirma continuar. Mateix contracte UC087, preservació #2012, mutex UC107 i separació comprador/PAYER/receptor fiscal. [Decisió i límits](DEC-UC017-UC018-DOCUMENT-UI-CURS-2026-11-28-01.md). Candidata reconciliada en branca; cap autorització de merge, DDL, desplegament o canvi de flags. #2062/#2067.


**Actualització 28/11/2026 — ACORDADA EXPRESSAMENT:** control del desbordament de la targeta REGAL, no revisió dels estils. [Contracte i límits](DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01.md). Candidata WEB/PAY, QA visual ajornada, sense desplegament.


## 2026-12-07 · DEC-WEB-RECO-CORREUS-2026-12-07-01 — Referències escolars obsoletes als correus

**ACORDADA** la correcció i continuació de la integració per la responsable («fes», després de la proposta de #2084 i la incidència CURS). Quan `DATA_RESOL` és absent, informar que el reconeixement de l'edició no consta confirmat i que s'avisarà quan es publiqui la resolució; no inferir curs escolar ni afirmar una sol·licitud no acreditada. Alternativa descartada: substituir l'any fix per un altre. Conservar les hores, el text de cursos amb resolució, els avisos de perfil i el text neutre de recuperació de #2085; no canviar regles de reconeixement, dades, SMTP, fiscalitat o històric. WEB/PAY i manifest en paritat. Seguiment #2036/#2084/#2085; abast de fusió limitat a aquesta correcció, no desplegament ni activació. Proves de PHP/SMTP/entorn pendents; comprovacions estàtiques i hashes acreditats en la candidata `fix/reconeixement-correus-regal-curs-20261207`.

## 2026-12-07 · DEC-UC017-UC018-ASSUMPTES-ORIGINALS-2026-12-07-01 — Assumptes originals REGALA i BESCANVIA

**ACORDADA EXPRESSAMENT:** mantenir el codi regal a l'assumpte de l'avís curt de compra i el DNI/document a l'assumpte del detall de bescanvi amb `+ O`. **DESCARTADA** #2088; se supera parcialment el criteri d'eliminació dels assumptes, sense alterar la resta de controls. Respectar els fingerprints immutables de l'outbox; cap reenviament d'enviats. [Decisió](DEC-UC017-UC018-ASSUMPTES-ORIGINALS-2026-12-07-01.md) · [PR #2131](https://github.com/orgmeriemprismacat-del/verifactu/pull/2131). Validació i desplegament independents.

## 2026-12-07 · DEC-UC017-UC018-VISUAL-INTEGRACIO-2026-12-07-01 — Integració visual REGAL

**ACORDADA expressament:** la responsable respon «fes» a la proposta d'integrar #2107 reconciliada i ajornar la QA visual completa fins a la QA global de REGAL. Se supera el NO-GO de fusió anterior exclusivament per #2107; es preserva la decisió documental UC087, amb adaptació intermèdia de dues columnes (768–991,98 px). [Autorització, evidència i límits](DEC-UC017-UC018-DOCUMENT-UI-CURS-2026-11-28-01.md). Codi candidat verificat estàticament; integració només acreditada per merged=true. Cap desplegament, migració o activació.


## 2026-12-08 · DEC-UC018-REINTENT-WEB-PAY-2026-12-08-01 — Reintents públics REGAL independents de la recuperació privada

**ACORDADA expressament:** «FES» a la proposta de separar #2089. Recuperar només WEB/PAY sobre main (POST congelat i conflicte terminal en replay); preservar UC087/UC107 i guard servidor. INTRANET/SIF, HMAC de versió, concurrència i notificacions queden ajornats a [#2143](https://github.com/orgmeriemprismacat-del/verifactu/issues/2143), mantenint #2081/#2089. [Decisió i evidència](DEC-UC018-REINTENT-WEB-PAY-2026-12-08-01.md). Implementació candidata; proves aïllades JS 28/28, QA global pendent. No autoritza merge ni desplegament.


## 2026-12-08 · DEC-UC017-FISCAL-DELIVERY-PAY-PROD-2026-12-08-01 — Política fiscal separada REGAL per flags privats
**ACORDADA expressament per a desenvolupament en branca** («fes»): completar política PAY i preparar PROD sense activar. Es preserva UC049/UC069 manual, targeta/resguard independents i evidència immutable; flag fiscal PROD propi a més dels gates comercials. [Decisió i límits](DEC-UC017-FISCAL-DELIVERY-PAY-PROD-2026-12-08-01.md). #2039/#2061 depèn de #2148, proves i validació fiscal/privacitat pendents; NO-GO operatiu.

## 2026-12-08 · DEC-UC017-SMTP-REGAL-PROD-INTEGRACIO-2026-12-08-01 — Integració SMTP REGAL

**ACORDADA expressament:** «Validar i integrar #2148». [Decisió i límits](DEC-UC017-SMTP-REGAL-PROD-INTEGRACIO-2026-12-08-01.md). Capacitat de codi amb flags privats OFF i transport final restrictiu; KO independent i drenatge històric acreditat preservats. Integració condicionada a validació del codi; QA, desplegament i activació independents.

## 2026-12-14 · DEC-INTRA-CUR011-IMPORT-2026-12-14-01 · Recuperació de duplicats a main

**ACORDADA expressament per Meriem:** importar el necessari a main i adaptar-ho al nou entorn. Abast de consulta original CUR-011 en DEV, sense canvi de regles fiscals, permisos o desplegament. Solució tècnica i límits: [dossier CUR-011](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DUPLICATS-CUR011-2026-12-14.md); [inventari](../03-inventaris/inventari-funcional-intranet.md). Les ampliacions funcionals i criteris dubtosos no es consideren aprovats.

## 2026-12-13 · DEC-INTRA-CANVI-V9-20261213 · #2007 · PR #2112

Acord de Meriem per aplicar el modal v9 a INTRA DEV amb la classe Template.php original i sense duplicar #2113, #2179 ni #2181. Es manté #2177. [Abast, motiu, alternatives, dependències i proves](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-ALUMNE-CANVI-TRANSITORI-2007.md). Revisió en branca, confirmació no habilitada. PENDENT VALIDACIÓ FISCAL i d’entorn. Cap desplegament ni activació.


### DEC-INTRA-2008-20261213 · Baixa transitòria, AL-012

ACORDADA per la responsable el 13/12/2026. #2008, #2113, #2177 i #2178. [Contracte, alternatives i proves](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-BAIXA-TRANSITORIA-2008-2026-11-28.md). Conservar per defecte i també el romanent de retorn parcial. La casella d’alumne no anul·la avisos interns ni tutoria. Reutilitzar Template.php i la signatura comuna. Implementació de previsualització en branca, sense execució ni desplegament. PENDENT VALIDACIÓ FISCAL.


## 2026-12-20 · DEC-INTRA-2023-IDENTITAT-ACADEMICA-HISTORICA-2026-12-20-01 — Correcció acadèmica de matrícules amb històric

**ACORDADA expressament** per Meriem («confirmo aquest criteri i  acaba amb la implementacio»). Circuit separat per matrícula amb identitat acadèmica corregida i referències econòmiques i fiscals originals immutables. [Contracte, límits i proves](DEC-INTRA-2023-IDENTITAT-ACADEMICA-HISTORICA-2026-12-20-01.md). PR #2206; pendent validació PHP/MySQL/DEV; no desplegament ni activació.

## 2026-12-20 · DEC-INTRA-CONSULTA-2206-INTEGRACIO-2026-12-20-01 — Integració de Consulta alumne a main

**ACORDADA expressament** per Meriem («revisa perque es pugui utilitzar i integra-la amb el main»). Supera només el bloqueig de merge de la PR #2206. Compatible amb font WEB MyISAM/InnoDB sense convertir taules, context de certificat complet i relectura segura; conciliació de main #2178. [Contracte, proves i límits](DEC-INTRA-CONSULTA-2206-INTEGRACIO-2026-12-20-01.md). Sense autoritzar DDL, activació o desplegament.


## 2026-12-21 · DEC-INTRA-BAIXES-INTEGRACIO-2211-2026-12-21-01 — Integració de la PR de baixes transitòries

**ACORDADA expressament per Meriem el 21/12/2026:** «les proves les farem despres quan etigui tot pujat. per ara integra la pr». Autoritza la integració de la [PR #2211](https://github.com/orgmeriemprismacat-del/verifactu/pull/2211) a main, HEAD de codi `d310490925d705a2249acf760a1ad8ac4102ea9b`, i supera la prohibició anterior de merge exclusivament en aquest abast. Motiu: consolidar el circuit de baixa abans de les proves conjuntes. Alternativa descartada: mantenir-lo obert a l'espera de les proves d'entorn. No autoritza activar flags, desplegar, executar DDL, moure diners ni emetre documents o avisos reals. IDPAG, mode transitori, absència de saldos disponibles i decisions fiscals/concessions existents preservats.

**Conciliació de fonts:** main entrat `91d4d40ad3831fe9d799f6446397e84f2873d6fa` (71 commits des de la base original `10a4802b6bc063ffb198e9cda31eddd5d6757362`): solapament al registre, inventari i plantilla DEV; s'afegeixen les decisions i la fila AL-012 sense perdre els canvis de main, es preserven també els exemples OFF del fence de projecció de #2210. Es mantenen els propietaris FAC044/V5 i motor monetari de main; les signatures de reserveCancellation, lockedAvailability, cancellationDecision, devSessionIdentity i manageEnrollmentCancellation contrastades. [Dossier](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-BAIXA-TRANSITORIA-2008-2026-11-28.md). **GO integració del codi per decisió expressa; NO GO operatiu.** Proves efectives PHP/MySQL/HTTP/Moodle/SMTP ajornades a la càrrega conjunta, productor/autoritats i classificació fiscal pendents d'acceptació. No s'han consultat Actions ni atribuït PASS addicionals. PENDENT VALIDACIÓ FISCAL.


## DEC-CUR010-ACTIU-PENDENT-2026-12-15-01 — Abast transitori i coordinació

**ACORDADA expressament per Meriem el 15/12/2026** (instrucció de treball de la funcionalitat CUR-010): recuperar ACTIU/PENDENT en mode transitori, preservar l'operativa original compatible, reutilitzar PAY/OTP/IDPAG i contractes compartits; no recuperar els apartats d'avisos en paral·lel, no reactivar automàticament matrícules anul·lades ni modificar diners, PR independent sense merge ni deploy. Motiu: separar estats acadèmics dels econòmics i evitar regressions o duplicació. Es descarten restauració directa del mètode legacy, emissió de nous IDPAG i un motor fiscal paral·lel. No autoritza reobrir edicions anul·lades, enviar correu real ni activar flags.

**PENDENT DE DECISIÓ** (no aprovat): abast dels flags de tutor/aula, reobertura d'edicions anul·lades, codi UDG real/drift, elegibilitat dels alumnes avisats amb INSC CURS 1/M, tractament del flag general, destinatari pagador i comportament dels avisos en concurrència. Propostes conservadores amb REVIEW sense moviments. Vegeu [contracte candidat](../../documentacio/03-contractes-i-integracions/CUR-010-ACTIU-PENDENT-TRANSITORI-2026-12-15.md), PR #2192, #1575 (paraigua), #2177/#2181/#2182 i DEC-PAY-ACCESS-OTP-2026-11-14-01. No substitueix decisions prèvies. DOCUMENTAT i IMPLEMENTAT PARCIAL en branca; PROVAT, VERIFICAT i DESPLEGAT: no acreditats; NO-GO fins conciliació amb gestor i servei de correu/PAY, validació de decisions i proves reals.


## DEC-CUR010-ACTIU-PENDENT-2026-12-15-02 — Ratificació de l'operativa original

**ACORDADA expressament per Meriem, 15/12/2026:** no crear circuit específic per recuperar edició anul·lada; mantenir el gestor comú i les baixes només recuperables manualment (criteri acordat prèviament). Separar curs de catàleg, edició ANY/MES/CURS i aula. Conservar les consultes originals per a avisos de tutors i alumnes, inclòs INSC CURS=0 amb un dels dos flags=1; no ampliar a 1/M. No reiniciar avisar_tutor en ACTIU. Protegir altres valors de codi_udg fins a revisar-ne la funció; comprovada exclusió de # a IniciPujadaInsc_vella (original/intranet/Intranet.php L511–518). Motiu: recuperar funcionalitat original sense decisions noves ni efectes econòmics. **SUPERADA PARCIALMENT** DEC-CUR010-ACTIU-PENDENT-2026-12-15-01 quant a les preguntes funcionals reobertes i al bloqueig acadèmic de reobertura. Es mantenen els límits de mode transitori, cap reactivació automàtica de matrícula, cap canvi de diners, cap merge/deploy. [Contracte candidat](../../documentacio/03-contractes-i-integracions/CUR-010-ACTIU-PENDENT-TRANSITORI-2026-12-15.md), PR #2192. DOCUMENTAT i codi candidat en branca; proves i integració pendents.

## 2026-12-15 · DEC-INTRA-CUR010-ANULLACIO-TRANSITORI-2026-12-15-01

**ACORDADA expressament per Meriem:** recuperar anul·lació acadèmica massiva d'Estat dels cursos amb confirmació, expedients/reserves compartits i recuperació de fallades; no SQL directe de baixa, ni motor paral·lel, rectificatives, compensacions, saldos comercials, devolucions automàtiques o AEAT. Seguir #2177. Alternativa legacy descartada per eludir controls. Contracte tècnic candidat i fiscalitat pendent de validació; execució bloquejada fins dependències acreditades. [Contracte i contrast](../../documentacio/03-contractes-i-integracions/CUR-010-ANULLACIO-MASSIVA-TRANSITORI-2026-12-15.md). No autoritza merge ni desplegament.


### Aclariment 15/12/2026 · DEC-INTRA-CUR010-ANULLACIO-TRANSITORI-2026-12-15-01

**ACORDADA expressament per Meriem:** preservar la selecció original `INSC CURS = '0'`. L'actualització acadèmica SQL és legítima dins del circuit compartit; la factura era font del mitjà de pagament en el model original. Adaptar reserves, recuperació i GET→POST. No imposar vista prèvia ni confirmació visual addicional al desament habitual. La proposta de resum d'impacte és opcional i PENDENT D'APROVACIÓ per l'equip. Supera qualsevol ampliació 1/M o exigència de modal anterior. Mantenir execució real bloquejada fins dependències acreditades.

## 2026-12-16 · DEC-CUR010-COMUNICACIONS-POSTCOMMIT-2026-12-16-01 — Simplificació ordinària i preview opcional

**ACORDADA expressament per Meriem**, 16/12 (acord consignat als HEAD de #2192 i #2195 i ratificat al full de ruta 21/12): ACTIU/PENDENT i reobertura acadèmica d'ANUL·LAT pel mateix gestor; selecció en memòria dins de la transacció WEB, commit acadèmic primer, comunicacions a la mateixa petició postcommit. Errors individuals no desfan l'estat i QA no acredita acceptació natural. No reenviar automàticament enviaments incerts; no es garanteix recuperació automàtica de correus si cau la petició o detectabilitat durable ABA. **SUPERADA** l'exigència anterior de staging/outbox atòmic ordinari a DEC-CUR010-ACTIU-PENDENT-2026-12-15-01 i contractes candidats. Motiu: no imposar registre duplicat ni falsa atomicitat inter-BD. Alternativa descartada: journal genèric nou i SMTP dins la transacció. La previsualització visual ANUL·LAT és opcional, però el propietari revalida sempre el pla intern sota fences i contrasta fingerprint quan es proporciona. No se simplifiquen les garanties durables d'anul·lació massiva de DEC-INTRA-CUR010-ANULLACIO-TRANSITORI-2026-12-15-01. No autoritza cap escriptura HTTP, activació, correu real, DDL, canvi monetari, merge o desplegament. [Contracte ACTIU/PENDENT](../../documentacio/03-contractes-i-integracions/CUR-010-ACTIU-PENDENT-TRANSITORI-2026-12-15.md), [gestor](../../intranet/docs/course-state-manager-transitional-20261215.md). DOCUMENTAT/IMPLEMENTAT PARCIAL en candidata; verificació d'entorn NV.

## DEC-INTRA-CONSULTA-INFORMACIO-ABAST-2026-12-22-01 — Connexió mínima del modal compartit

**ACORDADA expressament** per Meriem el 22/12/2026 («Sí, autoritzo únicament aquesta connexió mínima del modal»): es permet modificar exclusivament la lectura/render del modal de Consulta informació dins IntranetEnrollmentAcademicReader.php, encara que el fitxer contingui la previsualització de baixa. Motiu: recuperar camps i valors acreditats sense duplicar el lector ni tocar l'altra funcionalitat. Alternativa descartada: deixar un component nou sense connexió. La resta de fitxers compartits de Consulta alumne, baixa, canvi, pagaments, PAY i pagador no es modifiquen. No autoritza merge, activacions, DDL, enviaments, desplegament ni mutacions econòmiques. [Inventari i contrast](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-22-consulta-informacio-paritat.md). La denominació exacta de GENERAT=2 i els altres editors amb efecte extern continuen pendents de verificació/decisió; no es canvia la semàntica ni es recuperen escriptures legacy.

## DEC-INTRA-CONSULTA-INFORMACIO-EDICIO-2026-12-22-02 — Connexió exclusiva de l'edició del modal

**ACORDADA 22/12/2026 per la responsable:** a la pregunta «Per connectar l’edició ja preparada dins del mateix modal, confirmes que puc tocar només les branques `scope=enrollment` de `consulta.php` i `alumnes-mostrar-alumne.js`, mantenint intactes la resta de Consulta alumne i els circuits econòmics?» respon «Sí, autoritzo aquestes connexions exclusives del modal». Amplia DEC-INTRA-CONSULTA-INFORMACIO-ABAST-2026-12-22-01 únicament per aquesta connexió; l'autorització de lectura/render i tots els límits anteriors continuen vigents. Alternativa descartada: copiar o fusionar tota #2208, modificar editor general, escriptor CUR-019 o circuits compartits. #2229 connecta el servei exclusiu, sota gate DEV i ACL/CSRF existents, sense modificar altres scopes, diners, PAY, pagador, canvi o baixa. L'acció de correcció del resultat aplica estrictament la regla CUR-019 existent a resultat acreditat no emès, amb el seu ACL, gate i credencial dedicats. No equival a autorització per canviar estats o certificats emesos, executar migracions, activar flags, desplegar o fusionar a main. Vegeu [inventari i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-22-consulta-informacio-paritat.md). DOCUMENTAT/IMPLEMENTAT en candidata, QA real encara no verificat.

## DEC-INTRA-CONSULTA-INFORMACIO-PROVES-2026-12-22-03 — Actualització acotada del contracte compartit

**ACORDADA 22/12/2026 per la responsable:** a la pregunta «Per completar la regressió del modal, autoritzes actualitzar únicament les assercions de Consulta informació que han quedat obsoletes dins de `consulta-alumne-dev-seguretat.test.cjs`? No es modificarà cap altre test, ACL ni circuit compartit.» respon «Sí, només les assercions específiques del modal». Motiu: la prova exigia el SQL Moodle antic i el payload anterior, no el servei exclusiu amb identitat exacta i token. Alternativa descartada: relaxar els controls de seguretat o canviar tests generals. #2229 actualitza només contractes de lectura del modal i branques d'edició del modal, mantenint les comprovacions anteriors d'ACL, CSRF, POST, llista, fitxa general, pagament i resta d'accions; els dos errors de baseline generals no es modifiquen. No amplia les autoritzacions de codi compartit de DEC-INTRA-CONSULTA-INFORMACIO-ABAST-2026-12-22-01 i DEC-INTRA-CONSULTA-INFORMACIO-EDICIO-2026-12-22-02. DOCUMENTAT / IMPLEMENTAT / PROVAT contracte Node (94 PASS); PHP/BD/DEV real NV. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-22-consulta-informacio-paritat.md).

## DEC-INTRA-CONSULTA-INFORMACIO-INTEGRACIO-2026-12-22-04 — Integració de #2229 a main

**ACORDADA 22/12/2026 per la responsable:** «integra en el main doncs.» després de comunicar-li el tancament de la implementació, 17/17 contractes propis, 94/94 seguretat, 12/14 suites compartides (dues fallades preexistents) i els límits de verificació. Supera únicament la restricció anterior de no fusionar aquesta PR #2229. S'autoritza integrar el codi revisat a main sense esperar Actions, amb gates i mode transitori preservats i sense activar flags, executar DDL, desplegar, ni modificar circuits propietaris; no autoritza fusionar #2208 en bloc. Alternativa descartada: mantenir aquesta candidata sense integrar. PHP/MySQL/Moodle/HTTP/UI real NV; semàntica nominal de GENERAT=2 pendent. La fusió de codi no acredita QA real ni producció. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-22-consulta-informacio-paritat.md).

## 2026-12-02 — DEC-DOC-QR-ABSENCIA-2026-12-02-01 · Verificació de factures amb i sense QR

**ACORDADA** expressament per la responsable: verificar amb QR exactament un QR fiscal correcte; sense QR, absència acreditada per ALTA immutable. [Contracte, límits i proves](DEC-DOC-QR-ABSENCIA-2026-12-02-01.md). Complement de DEC-DOC-2026-10-12-01, PR #2000. Codi candidat, proves i desplegament pendents.


## 2026-12-02 · DEC-AEAT-FLOW-GUARD-2026-12-02-01 — Barrera pròpia de FlowControlledTransport

**ACORDADA tècnicament** per instrucció expressa de la responsable (auditoria 01: comprovar `FiscalRuntimeFlags::aeatEnabled()` abans de qualsevol SQL o delegació). A la PR #2000 es corregeix el bypass de la pausa AEAT en invocació directa: excepció `AeatNotSentException('AEAT_SEND_DISABLED')` abans del HOLD i fora de les captures. Es descarta confiar únicament en el worker o SOAP perquè el primer UPDATE ja hauria ocorregut. Es preserven DEC-UC077-WORKER-2026-10-26-01, els gates, l'espera, el QR independent i els registres immutables. [Contracte i proves candidates](../../sif/docs/fiscal-runtime-flags.md#auditoria-01--barrera-pròpia-de-flowcontrolledtransport-02122026). Implementat en candidata; proves pendents, sense autorització fiscal nova, merge, activació o desplegament. La política del backlog transitori resta pendent.

## 2026-12-02 · DEC-AEAT-PREFLIGHT-FLAG-2026-12-02-01 — Separació de preparació tècnica i activació fiscal

**ACORDADA tècnicament** per instrucció expressa de la responsable (auditoria 03). El preflight CLI/API/Comvive/Intranet ha de distingir preparació tècnica d'enviament fiscal activat; es descarta tant mostrar fals GO amb flag 0 com ometre els diagnòstics tècnics durant la pausa. Contracte candidat [flags fiscals](../../sif/docs/fiscal-runtime-flags.md). Es mantenen la resta de gates, el QR independent i la decisió pendent sobre el backlog; els codis de sortida i aliases conservadors són una elecció tècnica de la implementació, pendent de revisió. No autoritza enviar, activar flags ni desplegar. Implementació candidata sobre #2000; proves i hosting pendents.

## 2026-12-30 · DEC-MIG-INCREMENTAL-DEV-2026-12-30-01

**ACORDADA per Meriem.** Revisar i integrar el migrador incremental de gestio a gestio_dev, web_dev i sif_dev en mode transitori, sense activar cap flag ni executar la migració. Conservar les correccions anteriors i les proves a DEV. L'eina privada i les proves són a [sif/private/migration/incremental-dev](../../sif/private/migration/incremental-dev/README.md). La finestra del 31/12 és un objectiu de planificació. [Aïllament i criteris de retorn](../../documentacio/07-operacio-i-desplegaments/MIGRACIO-INCREMENTAL-2026-12-31.md). Es descarta copiar dades DEV a producció pel risc de barrejar proves i activitat real. Cap canvi de connexió, autorització d'escriptura, desplegament ni decisió fiscal nova. Canvi a producció pendent d'assaig i decisió explícita.

## 2026-12-30 · DEC-MIG-FTP-SIF-2026-12-30-01

**ACORDADA per Meriem el 30/12/2026.** Integrar els migradors dins de PAY perquè FileZilla pugui transferir les mateixes rutes relatives des de sif fins a htdocs de cada domini. No hi ha cap arrel FTP comuna.

**Abast i motiu.** Es traslladen els motors, plantilles i eines a [private/migration](../../sif/private/migration/lots/README.md) i el controlador a [public/migracio.php](../../sif/public/migracio.php). Es manté el cron privat sense arguments. Es descarten duplicats i enllaços simbòlics que exigirien redistribució manual. Es conserva el mode transitori de DEC-MIG-LOTS-FTP-2026-12-30-01. No s'autoritza cap execució, activació de flags o desplegament.

**Evidència.** IMPLEMENTAT i PROVAT localment amb distribució FTP sintètica, sense BD. Pendent validar les regles Apache i el servidor real.

## 2026-12-30 · DEC-MIG-LOTS-FTP-2026-12-30-01

**ACORDADA per Meriem el 30/12/2026** la preparació i integració de lots per navegador i estimació de temps en DEV i producció. L'allotjament permet FTP i crides cron sense arguments. Prioritat WEB i SIF, amb dos dies més de marge per INTRA i interès a consultar la vista anterior durant un mes.

**Motiu i abast.** Evitar dependència d'una consola SSH. Controlador privat separat de les aplicacions, inventari i mostreig independents de l'aplicació, progrés compartit, execució explícita per navegador o cron i credencials per entorn. Es descarten entrades públiques sense autenticar i la connexió de producció a DEV. L'opció d'arxiu de consulta i la topologia de BD són propostes pendents. No s'autoritza cap migració, flag, cron, canvi d'accés o desplegament.

**Traçabilitat.** [Controlador FTP i instruccions](../../sif/private/migration/lots/README.md), DEC-MIG-PROD-RETORN-2026-12-30-01 i DEC-MIG-INCREMENTAL-DEV-2026-12-30-01. IMPLEMENTAT i PROVAT amb dades sintètiques. Pendent validació amb MySQL i allotjament.

## 2026-12-30 · DEC-MIG-PROD-RETORN-2026-12-30-01

**APROVADA per Meriem el 30/12/2026** la preparació i integració del migrador de producció i el pla de retorn en mode transitori, amb continuïtat d'intranet-dev i sense traslladar proves. No s'autoritza cap execució, desplegament, canvi de flag o tall.

**Motiu i abast.** Evitar contaminar la producció i conservar la feina de desenvolupament. Origen productiu gestio, WEB candidata web, SIF factures, INTRA intranet_prisma sense escriptura del migrador, subjectes a comprovació física. Es descarten la clonació de DEV i el retorn destructiu després de moviments reals. Els noms nous proposats no s'aproven com a canvi de topologia.

**Traçabilitat.** [Eina](../../sif/private/migration/produccio/README.md) i [retorn](../../documentacio/07-operacio-i-desplegaments/PRODUCCIO-RETORN-2026-12-30.md). IMPLEMENTAT amb proves sintètiques. Pendent validació integral MySQL, restauració i durada. Sense desplegament.

## 2026-12-24 · DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01 — Consolidació AEAT/QR

**ACORDADA** per Meriem («fes» a la proposta de consolidar les cinc PR i completar previsualització, correus, manifests i proves en branca). [Contracte, límits i alternatives](DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01.md). Complement acotat de DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01: lliurament de factures noves emeses amb pausa acreditada, mai reclassificar ACCEPTED ni relaxar custòdia/destinatari. No autoritza reactivació #2119, merge, desplegament ni efectes reals. PENDENT VALIDACIÓ FISCAL.


## 2026-12-24 · DEC-UC004-EFACT-TRANSITORI-2026-12-24-01 · Casella de factura electrònica

**ACORDADA expressament per Meriem.** UC004/FAC-009/FAC-037: mateix circuit transitori, pregunta opcional E_FACT, emissió abans de cobrament sempre 1; sense format/canal electrònic específic ara, ni CHARGE inicial. Reutilitzar l'emissor amb extensió signada i hash de preview; preservar IDPAG i contractes existents. [Decisió, alternativa, criteris i proves](DEC-UC004-EFACT-TRANSITORI-2026-12-24-01.md). Codi candidat, QA parcial JS; PHP/MySQL/HTTP NV; PENDENT VALIDACIÓ FISCAL; cap activació, merge ni desplegament.

## 2026-12-24 · DEC-UC004-DEV-RELEASE-2026-12-24-02 — Accés transitori DEV

Meriem demana no bloquejar UC004 i informar dels flags, amb QA ajornat. [Contracte candidat](DEC-UC004-DEV-RELEASE-2026-12-24-02.md): switch únic UC004 a INTRA/PAY DEV, AEAT explícitament pausada, QR independent, ACL i HMAC preservats; no obrir altres emissions. Supera únicament els hard-503 UC004 en la candidata #2234. Sense activació, merge ni desplegament; QA i acceptació fiscal pendents.

## 2026-12-24 · DEC-UC004-CONTACTE-CORREU-2026-12-24-03 — Estètica i contacte mestre

**ACORDADA expressament per Meriem:** adaptar estètica, mostrar el correu i permetre editar/desar responsable també a fitxa mestre (com Factura manual). [Contracte candidat](DEC-UC004-CONTACTE-CORREU-2026-12-24-03.md). Reutilitzar escriptor i historial amb canvis exclusius de contacte, sense alterar fiscalitat; mostra del compositor compartit, sense enviar ni encolar el correu directe. #2234, QA ajornat, sense merge ni desplegament.


## 2026-12-24 · DEC-UC004-CORREU-EMISSIO-2026-12-24-04 — Confirmació del correu UC004

**ACORDADA expressament per Meriem:** com a Factura manual, triar destinatari, revisar i confirmar enviament amb l'emissió; autoritzats canvis acotats a UC004 en els serveis compartits. [Decisió](DEC-UC004-CORREU-EMISSIO-2026-12-24-04.md). SUPERADA PARCIALMENT la limitació de DEC-UC004-CONTACTE-CORREU-2026-12-24-03. #2234, QA ajornat, sense merge ni desplegament.

## 2026-12-24 · DEC-SIF-CRON-MANUAL-2026-12-24-01 — Correcció dels crons manuals

**ACORDADA expressament per Meriem:** corregir incidències de monitorització i bootstrap i integrar a main, mode transitori i cap flag activat. [Decisió i límits](DEC-SIF-CRON-MANUAL-2026-12-24-01.md). Es preserva DEC-SIF-CRON-ALERTA-WORKERS-2026-11-18-01 i DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01; es descarta duplicar els crons o saltar la validació DEV. No afecta decisions fiscals, #2119, migracions, dades ni funcionalitats INTRANET. Proves natives i desplegament pendents de verificació.

## 2026-12-24 · DEC-SIF-CRON-AEAT-RUTES-2026-12-24-01 — Reconciliació de crons AEAT

**ACORDADA expressament per Meriem:** corregir rutes i dependències de la reorganització de crons AEAT i integrar amb main, mantenint el mode transitori i cap flag activat. [Decisió i límits](DEC-SIF-CRON-AEAT-RUTES-2026-12-24-01.md). Es conserven els motors, gates, informes i #2119; sense desplegament ni canvi funcional INTRANET. Es descarten duplicats i ampliació de paths arbitraris.

### DEC-SIF-CRON-PRE-PROD-TRANSITORI-2026-12-24-01
- [Decisió expressa i abast](./DEC-SIF-CRON-PRE-PROD-TRANSITORI-2026-12-24-01.md): corregir incidència 4 i preparar PRE/PROD transitori; integració sense activació; gates i NO-GO conservats, cap desplegament o execució real.

### DEC-SIF-CRON-PRE-PROD-CONSUMIDORS-2026-12-24-01
- [Decisió expressa i abast](./DEC-SIF-CRON-PRE-PROD-CONSUMIDORS-2026-12-24-01.md): completar els consumidors Comvive PRE/PROD transitoris amb gates i drenatges independents; sense autoritzar emissió, terminal de negoci, desplegament o execució real.

### DEC-SIF-BUSINESS-PRE-PROD-2026-12-25-01
- [Decisió expressa i abast parcial](./DEC-SIF-BUSINESS-PRE-PROD-2026-12-25-01.md): productors de negoci PRE/PROD i terminal manual; gates OFF, AEAT/QR pausats; UC004 lectura preparada, escriptures i validació física pendents. No autoritza activació o desplegament.

### DEC-SIF-MANUAL-LINKED-PRE-PROD-2026-12-25-01
- [Decisió expressa i límits](./DEC-SIF-MANUAL-LINKED-PRE-PROD-2026-12-25-01.md): frontera de terminal vinculat PRE/PROD, gates independents OFF, mode transitori i NO-GO operacional; no allibera l'emissor independent ni els endpoints genèrics.

### DEC-SIF-CONCURRENCIA-WEB-PAY-INTRA-2026-12-25-01
- [Decisió expressa i límits](./DEC-SIF-CONCURRENCIA-WEB-PAY-INTRA-2026-12-25-01.md): reforçar concurrència transversal i recuperació del terminal vinculat; mode transitori, flags OFF, qualificació física pendent.

### DEC-SIF-ESCRIPTORS-LEGACY-GRANTS-PRE-PROD-2026-12-25-01
- [Decisió expressa, inventari i límits](./DEC-SIF-ESCRIPTORS-LEGACY-GRANTS-PRE-PROD-2026-12-25-01.md): frontera SQL llegat, separació de comptes, plantilles de grants i comprovació readonly. NO-GO operacional; no desplegament ni activació.

## 2026-12-25 · DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01

**ACORDADA expressament:** aïllament dels escriptors i comptes dedicats, transitori sense activar flags. [Decisió](DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01.md). Preparació de codi i permisos, QA real i concessió NV.

## 2026-12-25 · DEC-INTRA-RUNTIME-EXTRA-KEYS-2026-12-25-01

**ACORDADA expressament** per Meriem: ignorar claus privades addicionals sense importar-les, conservar gates i mode transitori, i distingir diagnòstics d'accés DEV sense valors sensibles. [Contracte i límits](DEC-INTRA-RUNTIME-EXTRA-KEYS-2026-12-25-01.md). ACC-001, codi i regressions candidates; PHP/hosting NV, cap activació ni desplegament.

## 2026-12-25 · DEC-INTRA-RUNTIME-ALLOWLIST-2026-12-25-01

**ACORDADA expressament** per Meriem: reconciliar els consumidors INTRA amb 249 noms exactes nous i plantilla inert de configuració; preserva mode transitori, cap valor real o flag activat. [Decisió i evidència](DEC-INTRA-RUNTIME-ALLOWLIST-2026-12-25-01.md). SUPERADA PARCIALMENT només l'allowlist de DEC-INTRA-RUNTIME-EXTRA-KEYS-2026-12-25-01; resta vigent la seva política de desconegudes i diagnòstic. ACC-001, PHP/hosting NV, NO-GO operatiu.

## 2026-12-25 · DEC-INTRA-FAC044-CANCEL-RETURN-2026-12-25-01 — Cancelar retorn i tornar a pendent de decidir

**ACORDADA expressament per Meriem (25/12/2026):** afegir «Cancelar retorn» al costat d'«Indicar un problema» de Gestió de devolucions, tornar el retorn a pendent de decidir i respectar la rectificativa ja emesa. Abast FAC-044/UC028, mode transitori. [Contracte i límits](DEC-INTRA-FAC044-CANCEL-RETURN-2026-12-25-01.md). No anul·lar la factura, repetir el retorn ni alliberar reserves. Controls existents, sense activació ni desplegament.

**Autorització d'integració 25/12/2026:** Meriem demana explícitament integrar #2245 a main, mantenint mode transitori i sense activar cap flag. Contrast base `feccbc73`, HEAD de codi `d13235c8`; 3/3 tests Node no-DOM + sintaxi PASS. PHP/MySQL/HTTP i QA d'entorn NV. GO integració exclusiva de codi, NO GO operatiu; cap desplegament ni activació.


## 2026-12-25 · DEC-INTRA-ACCESSIBILITAT-2026-12-25-01 — revisió transversal amb mode transitori

Meriem autoritza explícitament la fusió #2249 i demana acabar de revisar l'accessibilitat dels apartats programats, mantenint mode transitori i sense activar cap flag. Correcció tècnica sota DEC-INTRA-PUBLIC-2026-11-04-01 i DEC-INTRA-INVENTARI-2026-11-27-01. En resposta al dubte sobre la URL FAC044 sota Facturació, compatibilitat HTTP entre les dues adreces amb resolució de **la mateixa única fila real**; si manca o és ambigua, denegació. No és un acord de canviar ACL, concedir rols, activar gates, canviar fiscalitat, migrar BD ni executar/desplegar. Es descarten duplicar una fila d'ACL o unir rols. [Inventari tècnic i proves](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-ACCESSIBILITAT-2026-12-25.md). Integració de #2249 acreditada; verificació física pendent.


## 2026-12-25 · DEC-SIF-DEV-TRES-FLAGS-2026-12-25-01

**ACORDADA expressament:** completar la frontera DEV i integrar codi amb flags OFF. Decisió i límits [DEC-SIF-DEV-TRES-FLAGS-2026-12-25-01](DEC-SIF-DEV-TRES-FLAGS-2026-12-25-01.md); [dossier](../../documentacio/07-operacio-i-desplegaments/DEV-TRES-FLAGS-TRANSVERSALS-2026-12-25.md). Sense autorització operativa: drenatge, grants, propietaris i QA física pendents.

## 2026-12-25 · DEC-CUR010-FAC044-NATIVE-2026-12-25-01

**ACORDADA** la integració exclusiva de codi per corregir escriptors i connectar propietaris CUR-010/FAC-044, mode transitori i cap flag activat. Increment parcial: handoff FAC044 natiu de baixa ordinària acreditada sense diners ni factura, desvinculació del master manual, revalidació connectors WEB/INTRA/PAY. Especialistes econòmics, retenció, reutilització positiva i verificació física pendents. [Decisió i evidència](DEC-CUR010-FAC044-NATIVE-2026-12-25-01.md). NO GO operatiu.

## 2026-12-25 · DEC-CUR010-FAC044-RESERVA-2026-12-25-01

**ACORDADA** integració exclusiva de codi, mode transitori i cap flag activat. Increment parcial: reutilització nativa de reserva ordinària acreditada, revalidació del hash dels lots originals i ACK UC028, protecció directa de taules comercials i candidata respGrups. Especialistes econòmics, split posterior, escriptors externs i QA física pendents. [Decisió](DEC-CUR010-FAC044-RESERVA-2026-12-25-01.md). NO GO operatiu.

## 2026-12-25 · DEC-UC004-INITIAL-VIEW-503-2026-12-25-01 — Renderitzat inicial i diagnòstic UC004

**ACORDADA per Meriem:** vista inicial sense monòlit legacy, diagnòstic segur correlacionat i error al panell; integració a main autoritzada, mode transitori i gates/ACL/flags intactes. [Decisió i evidència](DEC-UC004-INITIAL-VIEW-503-2026-12-25-01.md). Node 9/9 PASS; PHP i HTTP/hosting NV, cap desplegament.


## 2026-12-25 · DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01 — Recuperació de Consulta alumne V12

**ACORDADA expressament per Meriem:** «corregeix la connexió i recupera la pantalla de Consulta alumne segons la maqueta V12, integrant totes les funcionalitats com havíem acordat. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag». Es preserven DEC-INTRA-2006-V3-20261212-01 i DEC-UC002-CONSULTA-ALUMNE-MINIMA-2026-10-23-01. La lectura no necessita credencials d'escriptura; UC007/UC116/UC002 s'exposen contextualment amb els permisos i gates existents. No es recuperen writers GET, saldo fictici ni migracions. [Decisió i abast](DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01.md) · [Dossier](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-25-consulta-alumne-v12-connexio.md). Proves Node offline; QA DEV/BD/PHP/HTTP/desplegament NV.

**Seguiment DEC-UC004-INITIAL-VIEW-503-2026-12-25-01 (25/12)**: correcció de regressió #2265 detectada amb referència DEV, `$root` reassignat pel bootstrap → `app/app/`. Includes UC004 independents del scope, 10 Node PASS offline, PHP i retest DEV NV; sense canvi de decisió, flags ni desplegament. [Contracte i evidència](DEC-UC004-INITIAL-VIEW-503-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-CONSULTA-V12-SHELL-2026-12-25-01 — Shell comú i cerca DEV

**ACORDADA per Meriem:** correcció del menú i consulta V12, integració mode transitori sense activar flags. Lector base independent, fallada del journal acadèmic opcional explícita, diagnòstic SQL correlacionat. 8 suites Node PASS; MySQL/PHP/HTTP/visual i desplegament NV. [Decisió](DEC-INTRA-CONSULTA-V12-SHELL-2026-12-25-01.md) · [Dossier](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-25-consulta-alumne-v12-shell-cerca.md). NO GO operatiu.


## 2026-12-25 · DEC-CUR010-FAC044-SPLIT-2026-12-25-01 — Reserva protegida i escriptors concurrents

**ACORDADA per Meriem:** completar propietaris PACK/GRUP/USOC/REGAL, retenció/repartiment i escriptors; main transitori, sense activar cap flag. Increment PARCIAL: propietari natiu amb dos lectors privats independents, endpoint i UI de split protegit, reutilització CUR010 de split segellat, dos escriptors amb barrera. Els quatre productors especialistes reals, provisió independent, qualificació externa i QA continuen pendents. [Decisió i evidència](DEC-CUR010-FAC044-SPLIT-2026-12-25-01.md). PHP WASM i node offline PASS; MySQL/HTTP/desplegament NV.

## 2026-12-25 · DEC-INTRA-CONSULTA-V12-PARITAT-2026-12-25-01 — Paritat Consulta alumne

**ACORDADA per Meriem:** completar original/V12 i integrar main transitori sense activar flags. Correcció d'accions sobre vuit columnes, lectura parcial diners, runtime Moodle i certificats segregats. Increment PARCIAL (9 suites Node PASS; DOM/PHP/MySQL/HTTP NV); #2208/#2210 no fusionades en bloc. [Decisió](DEC-INTRA-CONSULTA-V12-PARITAT-2026-12-25-01.md). NO GO operatiu.

## 2026-12-25 · DEC-INTRA-CONSULTA-CINC-HTML-2026-12-25-01 — Referència visual Consulta alumne i modals

**ACORDADA per Meriem:** seguir els cinc HTML lliurats i completar les diferències sobre l'aplicació real, main transitori i flags intactes. Selects natius, sis controls, pestanyes/camps, expedients per cas i altres matrícules en lectura. 10 suites Node PASS; visual/PHP/MySQL/HTTP NV, #2208/#2210 continuen pendents. [Decisió](DEC-INTRA-CONSULTA-CINC-HTML-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-CONSULTA-2208-2210-READ-2026-12-25-01 — Reconciliació incremental #2208/#2210 i cerca 503

**ACORDADA per Meriem:** completar PRs i corregir 503, main transitori, cap flag activat. Increment parcial: cerca/selector WEB independent, audit general sota gate existent, font comptable amb aprovació privada independent i verificació multifactura REVIEW. 11 Node, PHP WASM contractes PASS; Sodium positiu/QA MySQL/HTTP/visual i propietaris/evidència fiscal NV. [Decisió](DEC-INTRA-CONSULTA-2208-2210-READ-2026-12-25-01.md). NO GO operatiu.


## 2026-12-25 · DEC-INTRA-CONSULTA-V12-CSS-2026-12-25-01 — Cerca V12 i navegació comuna

**ACORDADA per Meriem:** mantenir sidebar i hamburguesa del shell; contingut interior segons V12. Cerca nativa sense classes centrades legacy, layout responsive, fons uniforme, cache bust. 11 suites Node i un contracte PHP WASM sense BD PASS; navegador no disponible, DEV/MySQL/HTTP NV. Propietaris econòmics i d'identitat #2208/#2210 encara pendents; cap flag activat. [Decisió](DEC-INTRA-CONSULTA-V12-CSS-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-SHELL-COMU-2026-12-25-01 — Regla transversal de disseny i navegació INTRANET

**ACORDADA expressament per Meriem:** shell comú, hamburguesa circular i títol, sidebar inicialment ocult segons ACL, sessió i logout, fons gris clar complet, sense breadcrumbs/avisos redundants; CSS interior encapsulat i alertes operatives intactes. Aplicar a totes les pantalles noves i redissenyades, mantenint diferenciació d'entorns. Primera aplicació FAC044 / #2290; Node PASS offline, PHP lint/visual/HTTP/BD/FTP NV, sense flags ni desplegament. [Decisió](DEC-INTRA-SHELL-COMU-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-CONSULTA-OWNERS-2026-12-25-01 — Traspàs reservat ordinari i identitat vinculada

**ACORDADA per Meriem:** completar propietaris reals i substituir #154f78 per #496baa, main transitori, cap flag activat. Increment PARCIAL: propietari natiu FAC044 de traspàs íntegre de baixa ordinària, PREPARE/ACK, evidència i signatura fiscal privada, ruta HMAC interna; revisió d'identitat PAY PACK/GRUP vinculada a revisions WEB sota gate existent. No s'actualitzen comptes Moodle ni titularitats fiscals; segueixen pendents escriptors d'identitat vinculada i casos parcials/multiàmbit/especialistes. PENDENT VALIDACIÓ FISCAL. Node, contractes PHP WASM i regressió handoff/runtime PASS; MySQL/HTTP/visual i provisioning NV. [Decisió](DEC-INTRA-CONSULTA-OWNERS-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-CONSULTA-TRANSFER-UI-2026-12-25-01 — Gestió de diners, connexió FAC044 ordinària

**ACORDADA per Meriem:** completar traspassos parcials/multifactura, interfície i identitats Moodle/PAY/SIF, integrar en mode transitori i no activar flags. Increment PARCIAL: selector WEB i revisió/confirmació de la reserva íntegra de baixa ordinària mitjançant propietari FAC044, ACL, CSRF, aprovació privada i tiquet de sessió; correcció del doble commit HTTP. Sense escriptura alternativa, fiscalitat nova ni activacions. Parcials/multifactura i escriptors vinculats pendents; QA MySQL/HTTP/visual i provisioning NV. [Decisió](DEC-INTRA-CONSULTA-TRANSFER-UI-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-SHELL-AUDITORIA-2026-12-25-01 — Adopció transversal del shell

[Decisió i matriu de 94 controladors](DEC-INTRA-SHELL-AUDITORIA-2026-12-25-01.md). Petició expressa de Meriem: shell compartit i 26 adaptadors DEV, REGAL GET, correcció de Consulta alumne/FAC044/morosos, sense canviar ACL, modes, gates o flags. Proves offline i lint; QA visual/HTTP/BD NV. Documents autònoms pendents explícits.

## 2026-12-25 · DEC-INTRA-CONSULTA-TRANSFER-PARCIAL-2026-12-25-01 — Traspàs parcial amb romanent FAC044

**ACORDADA per Meriem:** completar parcials/multifactura, integrar V12 i escriptors Moodle/PAY/SIF, mode transitori, cap flag activat. Increment PARCIAL: selecció explícita per lot, execució real nativa sota aprovació privada sense reassignació fiscal, conservació de romanents i confirmació ACK per tram; V12 i V5. Casos de múltiples rebuts/factures d'origen amb aprovació de no reassignació; propietari de reassignació multifactura i escriptors d'identitat vinculada pendents. QA MySQL/HTTP i configuració privada NV. [Decisió](DEC-INTRA-CONSULTA-TRANSFER-PARCIAL-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-CONSULTA-TRANSFER-MULTIFACTURA-2026-12-25-01 — Reassignació multifactura i disposició del romanent

**ACORDADA per Meriem:** integració de codi en main transitori, sense activar flags. Increment PARCIAL: propietari de baixa ordinària amb aprovació fiscal privada exacta per lot i parella de factures, journal de decisió/manifest i verificació de recuperació; conservació/split protegits sobre romanent post-ACK i V12/V5. No modifica documents emesos. Identitat vinculada #2208 pendent; PENDENT VALIDACIÓ FISCAL, QA MySQL/HTTP/visual i provisioning NV. [Decisió](DEC-INTRA-CONSULTA-TRANSFER-MULTIFACTURA-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-2023-IDENTITAT-VINCULADA-2026-12-25-01 — Correcció acadèmica explícita vinculada

**ACORDADA per Meriem:** escriptors reals Moodle, PAY i SIF, integració transitoria sense activar flags. Candidata DEV de primari únic InnoDB: correu Moodle inequívoc amb CAS, revocació OTP PAY, revisió d'accés vinculada i auditoria SIF transaccionals; identitat fiscal i pagador immutable. Manté la correcció local separada. Límit: sense propietari de campus remot ni acreditació de caches/sessions Moodle; MyISAM vinculat i conflictes es bloquegen, no simulacions. Proves de contracte PHP i 11 suites Node PASS; MySQL/HTTP/campus, grants i desplegament NV. [Decisió](DEC-INTRA-2023-IDENTITAT-VINCULADA-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-FAC044-EXEMPLES-DEV-2026-12-25-01 — Expedients ficticis FAC044

[Decisió](DEC-INTRA-FAC044-EXEMPLES-DEV-2026-12-25-01.md): mostra GET DEV explícita i separada amb 17 projeccions sintètiques, sense escriptures, SIF, Redsys, correus, flags o dades reals. Proves offline PASS; HTTP/visual/desplegament NV.

## 2026-12-25 · DEC-INTRA-2023-IDENTITAT-CAMPUS-REMOT-MYISAM-2026-12-25-01 — Campus Moodle natius i font MyISAM

**ACORDADA per Meriem:** propietari remot, invalidació de sessions i memòria cau i MyISAM, main transitori sense activar flags. Candidata DEV: plugin Moodle amb HMAC/HTTPS i rebut idempotent APPLIED/DONE, API nativa, segell PENDING i recuperació V12, bloqueig PAY fins a seal causal, font MyISAM READ amb journals InnoDB. Supera les limitacions de primari Moodle i WEB InnoDB de #2306; immutabilitat fiscal/històrica i pagador intactes. Instal·lació plugin, permisos, QA MySQL/Moodle/HTTP i desplegament NV, proves PHP/SQLite/Node PASS. [Decisió](DEC-INTRA-2023-IDENTITAT-CAMPUS-REMOT-MYISAM-2026-12-25-01.md).

## 2026-12-25 · DEC-UC004-QUATRE-PASSOS-2026-12-25-01 — Quatre passos i preemplenament fiscal

**ACORDADA expressament per Meriem:** UX de quatre passos, alerta de cerca mínima, dades fiscals preemplenades i línies autoritatives, previsualització només al pas de factura; gate/ACL/contracte V4/flags intactes. Node 13/13, PHP WASM 7/7 i lint PASS, QA DEV NV. [Decisió](./DEC-UC004-QUATRE-PASSOS-2026-12-25-01.md).


## 2026-12-25 · DEC-INTRA-FAC044-EXEMPLES-SQL-2026-12-25-01 — Mostra de prova SQL

[Decisió](DEC-INTRA-FAC044-EXEMPLES-SQL-2026-12-25-01.md): substituir la font en memòria per 17 casos i 108 registres relacionats en taules aïllades `intra_dev.fac044_qa_*`; SQL de càrrega, revisió i neteja; mateixa UI, sense barrejar ni escriure registres de negoci, flags intactes. QA offline PASS, MySQL/FTP/HTTP NV.

## 2026-12-25 · DEC-CUR010-LECTURA-ESTIL-2026-12-25-01

**ACORDADA per Meriem:** recuperar paritat funcional/visual de la intranet original i el patró de les pantalles adaptades; es corregeix incompatibilitat WITH/SELECT-only del cens #2308 i es mantenen ACL, flags, mode transitori i desament real sense simulació. [Decisió i evidència](DEC-CUR010-LECTURA-ESTIL-2026-12-25-01.md). Proves PHP/Node i fixture SQL locals PASS; QA visual i MySQL/HTTP, migracions i desplegament NV. NO GO operatiu.


## 2026-12-25 · DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01

**ACORDADA per Meriem:** retirar mostra alternativa #2309/#2316 i taules QA intra_dev; SQL manuals sobre taules reals SIF DEV sense flags ni devolucions. [Decisió](./DEC-INTRA-FAC044-SIF-DEV-2026-12-25-01.md) · [SQL i límits](../../sif/database/dev-fixtures/fac044/README.md). Node i lint PASS; MySQL/HTTP/FTP NV. Els casos de conciliació absent són negatius, no completen el flux fiscal.

## 2026-12-25 · DEC-UC004-LINIA-AGRUPADA-2026-12-25-01 — Una línia fiscal agrupada

**ACORDADA expressament per Meriem:** nom del curs, detall automàtic «Realitzat per:» amb text addicional, sense convocatòria; una línia total, relacions i imports individuals congelats, contracte signat V5 i cobrament ordinari per capacitat individual. Supera desglossament fiscal #2315 sense reescriure factures anteriors. Proves locals PASS, QA DEV/fiscal pendent, flags intactes. [Decisió](./DEC-UC004-LINIA-AGRUPADA-2026-12-25-01.md).

## 2026-12-25 · DEC-INTRA-UC004-MAIL-PAY-2026-12-25-01 — Plantilla UC004 i PAY per factura

[Abast parcial i política pendent de confirmar](./DEC-INTRA-UC004-MAIL-PAY-2026-12-25-01.md). Nova plantilla v2 directa amb compatibilitat v1; terminal TPV i revocació per cobertura pendents, gates intactes.


## 2026-12-25 · DEC-INTRA-FAC044-REUTILITZAR-CATALEG-DEV-2026-12-25-01

**ACORDADA expressament per Meriem:** reutilitzar cursos i tarifes existents del WEB DEV; només matrícules fictícies i reserva d'IDPAG. Supera la creació de catàleg fictici de #2323. [Decisió](./DEC-INTRA-FAC044-REUTILITZAR-CATALEG-DEV-2026-12-25-01.md). Sense flags ni canvi runtime. MySQL/HTTP/FTP NV.

## 2026-12-25 · DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01 — Cobraments i rectificació agrupada UC004
**ACORDADA per Meriem:** completar revisió del circuit agrupat, mode transitori, flags intactes. [Seguiment implementat parcialment](./DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01.md): cobertura de membre, CURS/terminal vinculat i comprovacions de devolució, rectificació total negativa inequívoca; parcial/substitució i baixes especialistes pendents, NO GO fiscal ni QA física.

## 2026-12-25 · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 — Revocació selectiva per cobertura

**ACORDADA expressament per Meriem.** [Decisió i estat](./DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md). Quota USOC independent, avís de revocació confirmada amb referència, contracte pur; terminal i gestió operativa pendents. Cap flag.


**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01:** preflight intern de l'àmbit de cobrament (origins UC004 nous, una o diverses matrícules, capacitat fiscal individual i conciliació WEB/SIF, intents Redsys). USOC finançat requereix propietari específic; no es revoca ni publica cap enllaç. Terminal TPV, liquidació, projecció, gestió i verificació de concurrència pendents; mode transitori i flags intactes. [Decisió](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md).


## 2026-12-25 · DEC-UC004-RECTIFICACIO-MEMBRES-2026-12-25-01 — Rectificatives agrupades per matrícula
**ACORDADA expressament per Meriem.** [Decisió i límits](./DEC-UC004-RECTIFICACIO-MEMBRES-2026-12-25-01.md). Contracte I/S individual signat, prova ALTA i UC005, baixes i UC028 amb atribució individual. Cobrament posterior, UI i QA matriculació/retorn pendents. Mode transitori, cap flag, NO GO.


## 2026-12-25 · DEC-UC004-RECTIFICACIO-CONTINUITAT-2026-12-25-01
**Acord Meriem:** completar continuïtat del circuit agrupat, mode transitori, cap flag. [Abast, implementació i pendents](./DEC-UC004-RECTIFICACIO-CONTINUITAT-2026-12-25-01.md). QA física i validació fiscal pendents; NO GO operatiu.

- **25/12/2026 · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (seguiment)**: [terminal candidat DEV i gestió d'enllaços](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md), sense activar flags ni executar DDL. Quota finançada USOC i cobertura parcial no autoritzades; pendent validació real.

## 2026-12-26 · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 — Paritat visual i recuperació de lectures

**ACORDADA expressament per Meriem:** «acaba de corregir tot el que queda pendent de Consulta alumne a nivell de codi i adapta tots els apartats als cinc HTML adjunts. integra-ho amb el main, mantenint el mode transitori i sense activar cap flag». Es manté DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01, shell comú i fronteres dels propietaris WEB/Moodle/PAY/SIF. Increment: camps de document i països sense inferència, observacions natives amb DNI binari i visibilitat, recuperació del context de canvi sense confirmar quan les fonts auxiliars no són verificables; presentació de dades de matrícula, històric, diners, baixa i pagador. Alternatives descartades: copiar simuladors HTML, imputar imports WEB com a saldo, ometre permisos o gates, substituir evidència absent per zeros. Scope de desenvolupament i integració main; no desplegament, migracions, canvis de flags ni noves autoritzacions. Paritat visual en navegador i QA física pendents; no es declara completitud operativa. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-consulta-alumne-v12-cinc-html.md).

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01:** a petició de Meriem, contractes de lectura DEV independents (identitat, Moodle, PAY, SIF i factures), errors de certificats diferenciats i revisions de traspassos per expedient. Es conserven els gates, l'actor signat, els propietaris reals i la comprovació de matrícula; sense activar flags ni executar operacions. [Evidència i límits](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-consulta-alumne-lectures-acotades.md).

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01:** Meriem sol·licita reparar la suite de seguretat i revisar els escriptors externs, sense activar cap flag. S'aïlla a l'origen PAY/SIF la lectura documental exacta per matrícula, amb audit i permisos FULL; es conserva l'evidència parcial d'identitat, no es revifa el correu històric en PAY davant una correcció buida i es vincula la selecció FAC044 als lots vigents. No es canvien els propietaris de Moodle ni s'autoritza cap mutació de producció. [Evidència i límits](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-consulta-alumne-seguretat-documents-propietaris.md).

- **26/12/2026 · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (ampliació expressa)**: [terminal USOC entitat separat, recuperació i prova de cobertura parcial](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md). Codi candidat DEV sense activar cap flag; romanent UC014 i retirada caducada sense prova bancària pendents.


## 2026-12-26 · DEC-INTRA-FAC044-AUTOMATIC-INTAKE-2026-12-26-01 — Incorporació automàtica de FAC044

**ACORDADA expressament per Meriem.** [Decisió v1.0](./DEC-INTRA-FAC044-AUTOMATIC-INTAKE-2026-12-26-01.md). Retirada d'alta manual #2213/#2332, consumidor privat de peticions amb fonts independents, gates i ACL intactes. Productors comercials d'acreditació i QA física pendents; no GO, cap flag.


## 2026-12-26 · DEC-INTRA-FAC044-NATIVE-PRODUCERS-2026-12-26-01 — Productor UC090 i cron FAC044
**ACORDADA expressament per Meriem.** [Decisió v1.0](./DEC-INTRA-FAC044-NATIVE-PRODUCERS-2026-12-26-01.md): font real UC090 individual, exportació per lots, signants independents, cron privat INTRA preparat OFF. CUR010 PACK/GRUP/USOC/REGAL natius revisats; excedents/duplicats sense lot i famílies fora de CUR010 pendents; no GO, cap flag.

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01:** Meriem sol·licita continuar la revisió de paritat i escriptors sense activar flags. La previsualització de certificats vincula sempre l'àmbit revisat, també amb revisió històrica 0; la recuperació WEB mostra camps i observacions verificables en només lectura; l'escriptor Moodle valida el pla i normalitza exclusivament tipus de transport dels identificadors. No es canvien regles acadèmiques/fiscals, permisos, propietaris ni dependències de PAY/SIF. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-consulta-alumne-context-certificat-recuperacio.md).


## 2026-12-26 · DEC-INTRA-FAC044-SIGNED-RECEIPT-REVIEW-2026-12-26-01

**Acord exprés de Meriem:** completar productors i UC071 en mode transitori, cap flag. [Diagnòstic incremental i límits](./DEC-INTRA-FAC044-SIGNED-RECEIPT-REVIEW-2026-12-26-01.md): classificació d'incidències Redsys amb custòdia, operació exacta i cobrament canònic; excés tipat CURS. Sense reserva d'import no assignat. UC071 handoff existent, draft #2221 i especialistes fora CUR010 no tancats; QA física i validació fiscal pendents, NO GO.

- **26/12/2026 · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (ampliació expressa)**: [romanent CURS simple seqüencial i conciliació externa UC112](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md). Codi candidat, sense activar flag; agrupades/rectificades/especials i validació física pendents.

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01:** Meriem demana revisar Baixa, Pagador i Gestió de diners i integrar-ho mantenint el mode transitori. Validació del resguard exacte amb ACL, conservació d'imports i cinc opcions de navegació a expedients i traspassos autoritzats, sense nous escriptors ni gates. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-consulta-alumne-baixa-pagador-diners.md).

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01:** Meriem demana nova revisió d’original i cinc HTML mantenint transició. Es recupera l’ordenació natural original i es tanca la regressió de concurrència de les observacions amb consulta explícita si el resultat és incert. No es canvien el propietari GESTIÓ, l’ACL ni els gates. [Regressió V12 26/12/2026](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-consulta-alumne-observacions-ordre.md).

- **26/12/2026 · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (ampliació expressa)**: [romanent UC004 per membre, cobraments previs i diferències acreditades](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md). Codi candidat DEV sense flags; topologies especialistes i validació física pendents.


## 2026-12-26 · DEC-INTRA-FAC044-UNALLOCATED-OWNER-2026-12-26-01

**Acord exprés de Meriem:** propietari de conciliació, especialistes i UC071 en mode transitori, cap flag. [Implementació incremental](./DEC-INTRA-FAC044-UNALLOCATED-OWNER-2026-12-26-01.md): propietari privat de custòdia, expedient REVIEW real sense lot/retorn, seguiment assignació i cron candidat, cinc canals; nova comprovació UC071 abans del traspàs. Pendent disposició monetària/fiscal de rebuts no assignats i productors familiars, #2221; QA física NV, NO GO.


## 2026-12-26 · DEC-INTRA-FAC044-QUARANTINE-DISPOSITION-2026-12-26-01

**Acord exprés de Meriem:** completar disposició, quarantena, especialistes i UC071 en mode transitori, cap flag. [Increment i límits](./DEC-INTRA-FAC044-QUARANTINE-DISPOSITION-2026-12-26-01.md). Quarantena només lectura i derivació al propietari directe acreditat; productors monetaris familiars, fiscalitat, resolució positiva i UC071 ampliat pendents. NO GO operatiu.

- 2026-12-26 · FAC-009/FAC-013/FAC-021/AL-022 · Continuïtat del cobrament UC004 per substitució amb document efectiu i lots històrics íntegres acreditats; comprovació propietaris PACK/GRUP i quota USOC entitat. Abast i exclusions a `DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md`. Mode transitori, cap flag activat.

- 2026-12-26 · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (ampliació) · Deltas d'assignació històrica i fragments acreditats en cobrament natiu PACK/GRUP. Abast, exclusions i proves a la decisió UC004. Cap flag ni migració aplicada.

- **26/12/2026 · DEC-USOC-ENTITY-REFUND-OWNER-2026-12-26**: [propietari monetari independent](DEC-USOC-ENTITY-REFUND-OWNER-2026-12-26.md). Petició expressa de Meriem; ABSTENCIÓ d'activació, executor individual FAC044 pendent, QA física NV.


## 2026-12-26 · DEC-INTRA-FAC044-INDEPENDENT-DISPOSITION-2026-12-26-01

**Acord exprés de Meriem:** completar els quatre pendents en transició, cap flag. [Disposició independent](./DEC-INTRA-FAC044-INDEPENDENT-DISPOSITION-2026-12-26-01.md): recepció de dues fonts signades, revisió terminal NO_CAPTURE o ACCOUNTED_NO_REFUND_DUE, cinc canals, graf fiscal complet i fence UC071 revalidable. Resta aplicació de nous moviments, especialistes monetaris fora CUR010 i UC071 ampliat. NO GO operatiu.

- **26/12/2026 · DEC-INTRA-INDIVIDUAL-SPECIALIST-CANCELLATION-2026-12-26:** [baixa especialitzada individual](DEC-INTRA-INDIVIDUAL-SPECIALIST-CANCELLATION-2026-12-26.md), acord exprés de Meriem; gates intactes, propietari privat i DDL a provisionar, USOC entitat FAC044 i QA física pendents.

- 26/12/2026 — [DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): candidat d'emissió manual íntegra REGAL amb propietari natiu, cobrament i dret atòmics. Cap flag ni GO; projecció WEB i proves físiques pendents.

- 26/12/2026 · [DEC-INTRA-FAC044-FULL-RETURN-2026-12-26-01](./DEC-INTRA-FAC044-FULL-RETURN-2026-12-26-01.md) · terminal de retorn bancari íntegre ja acreditat, CHARGE/REFUND atòmics i relectura UC071, sense assignació, cap flag. Productors familiars monetaris complexos, rebuts amb saldo / parcial / fiscalitat deguda i UC071 multiàmbit pendents. NO GO operatiu.

- 26/12/2026 — [DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): recuperació de projecció versionada REGAL i de comanda TPV original USOC alumne, perfil UC047 ajustat, gates intactes; proves locals sense BD, QA física pendent.

- **26/12/2026 · DEC-INTRA-SPECIALIST-NOTICES-USOC-FAC044-2026-12-26:** [avisos i derivació independent](DEC-INTRA-SPECIALIST-NOTICES-USOC-FAC044-2026-12-26.md), acord exprés Meriem, gates intactes; terminal FAC044 de quota entitat i QA física pendents.

- 26/12/2026 · [DEC-INTRA-FAC044-CUSTODY-BALANCE-HANDOFF-2026-12-26-01](./DEC-INTRA-FAC044-CUSTODY-BALANCE-HANDOFF-2026-12-26-01.md): saldo de custòdia i retorns parcials acumulats, claims exclusius, derivació multi-reserva, diagnòstic sobreimport/duplicat UC088 i fence membres UC071. Sense cap flag. Resten atribució positiva amb fiscalitat, productors sense reserva real (REGAL assignat) i UC071 executor multiàmbit. QA física NV; NO GO.

- 26/12/2026 · [DEC-INTRA-FAC044-CUSTODY-GIFT-2026-12-26-01](./DEC-INTRA-FAC044-CUSTODY-GIFT-2026-12-26-01.md): aplicació fiscal tipada de CHARGE en custòdia a F1 REGAL pendent, sense lots ni drets nous; increment parcial, resta atribució matrícula, propietaris especialistes i UC071 multiàmbit. OFF, QA física NV.

- 26/12/2026 · [Actualització DEC-INTRA-FACTURA-MANUAL-TERMINALS-2026-12-25-01](./DEC-INTRA-FACTURA-MANUAL-TERMINALS-2026-12-25-01.md): ACK de factura i cobrament USOC entitat dins els propietaris, reconciliació separada; substitueix només el checkpoint postcommit antic per als nous comandaments. Proves pures PASS, QA física NV i flags intactes.

- 26/12/2026 · [DEC-INTRA-FAC044-REMAINDER-MASS-SCOPE-2026-12-26-01](./DEC-INTRA-FAC044-REMAINDER-MASS-SCOPE-2026-12-26-01.md): aplicació fiscal del saldo residual REGAL després de retorns acreditats i executor privat de reserva per anul·lació UC071 multiàmbit amb segells i ACK. Increment parcial, resta matrícula, especialistes i UC071 ordinari/connexió pública. OFF, QA física NV.

- 26/12/2026 · [Terminal compartit PACK/GRUP i caducitat REGAL](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): F1 íntegra sense diners ni TPV previs, revocació IDPAG i lots natius; dret REGAL fraccionat a partir del pagament íntegre (implementació parcial REGAL pendent). Cap flag, migració o GO.

- 26/12/2026 · [DEC-INTRA-FAC044-ENROLLMENT-CUSTODY-2026-12-26-01](./DEC-INTRA-FAC044-ENROLLMENT-CUSTODY-2026-12-26-01.md): propietari privat signat de custòdia CURS cap a F1 prèvia i arrel nativa amb WEB ja conciliat, primer cobrament o fracció, consumidor connectat. Codi incremental; no GO, flags OFF, QA física NV.

- 26/12/2026 · [Romanent PACK/GRUP acreditat i REGAL fraccionat manual](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): una F1 nativa, lots i rebuts previs verificats; F1 REGAL amb primer ingrés parcial i dret atòmic a la totalitat. Cap flag, QA física NV; multi-F1, rectificatives especialistes, USOC alumne parcial i històric complex pendents.

- 26/12/2026 · [Cobrament PAY PACK/GRUP multi-F1 íntegre](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): arrel compartida única, assignacions nadiues per F1/línia, titularitat i rebuts previs acreditats, reserva de la família, consulta i correu. QA offline PASS, física NV; altres terminals pendents, cap flag ni GO.

- 26/12/2026 · [DEC-INTRA-FAC044-CUSTODY-PROJECTION-2026-12-26-01](./DEC-INTRA-FAC044-CUSTODY-PROJECTION-2026-12-26-01.md): romanent CURS després de retorn acreditat i projecció WEB zero→saldo amb PREPARE/ACK compartits, consumidor i quarantena UC071 condicionada a ACK. Increment parcial, flags OFF, QA física NV.

- 26/12/2026 — [REGAL romanent TPV i antecedents històrics PACK/GRUP](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): mateixa F1 i dret en completar total, custòdia signada, antecedents de TPV compartit acreditats per línia. USOC alumne parcial i rectificatives especialistes pendents; cap flag i QA física NV.

- 26/12/2026 — [REGAL fraccions TPV consecutives](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): import exacte dins del saldo, rotació sobre la F1 després d'ACK, dret únicament amb saldo zero. 7 suites sense BD PASS; QA física NV i cap flag. Primera fracció exclusivament TPV i altres especialistes pendents.

- 26/12/2026 · [DEC-INTRA-FAC044-UC071-ORDINARY-SCOPE-2026-12-26-01](./DEC-INTRA-FAC044-UC071-ORDINARY-SCOPE-2026-12-26-01.md): executor privat UC071 ordinari amb mapping independent de documents existents, segell multiàmbit i projecció compartida; reserva excedent atòmica. Increment parcial, saldos preexistents i terminals especialistes pendents, NO GO i flags OFF.

- 26/12/2026 · [DEC-INTRA-FAC044-CUSTODY-PREEXISTING-2026-12-26-01](./DEC-INTRA-FAC044-CUSTODY-PREEXISTING-2026-12-26-01.md): atribució CURS amb fraccions prèvies directes acreditades en mateixa F1, digest de graf i PREPARE/ACK absolut; increment parcial, terminals especialistes pendents, NO GO i flags OFF.

- 26/12/2026 · [DEC-INTRA-FAC044-SPECIALIST-CUSTODY-GRAPH-2026-12-26-01](./DEC-INTRA-FAC044-SPECIALIST-CUSTODY-GRAPH-2026-12-26-01.md): reserva especialitzada PACK/GRUP acreditada de duplicat/excés i atribució CURS F1 amb descomptes i graf històric mateix àmbit; QA física NV, flags OFF, terminal fiscal/multiàmbit nou pendent.

- 26/12/2026 — [REGAL primera fracció TPV](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): F1 íntegra i primer CHARGE parcial en una transacció, import HMAC congelat, romanent després d'ACK, dret i caducitat quan s'ha completat el total. QA física NV i cap flag; els altres especialistes continuen pendents.

- 26/12/2026 — [REGAL fresh i reintents signats; antecedent CURS UC004](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): primera fracció després de verificació fresh o retirada signada, antecedent natiu ordinari d'IDPAG nul amb lot/ACK exactes. Increment parcial, QA física NV i cap flag; USOC alumne parcial i rectificatives especialistes pendents.

- 26/12/2026 · [DEC-INTRA-FAC044-SHARED-REFUND-FISCAL-HANDOFF-2026-12-26-01](./DEC-INTRA-FAC044-SHARED-REFUND-FISCAL-HANDOFF-2026-12-26-01.md): projecció UC028 PACK/GRUP per membre amb roster i bloqueig de família; handoff privat UC071 de parella fiscal ja emesa amb UC074/UC005. Increment parcial, QA física NV, flags intactes, NO GO global.

- 27/12/2026 — [REGAL UC112 i retirades en atribució històrica](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): retirada privada d’ordre REGAL amb verificació externa definitiva, reutilització de l’owner en transferència i context UC004 ordinari retirat acreditat. Increment parcial, QA física NV i cap flag; USOC alumne parcial i rectificatives especialistes pendents.

- 27/12/2026 · [DEC-INTRA-FAC044-USOC-STUDENT-RETURNED-GRAPH-2026-12-27-01](./DEC-INTRA-FAC044-USOC-STUDENT-RETURNED-GRAPH-2026-12-27-01.md): quota USOC alumne acreditada, custòdia CURS mateix document amb retorn UC028 previ i correcció del handoff UC071. Increment parcial; QA física NV, flags intactes, NO GO.

- 27/12/2026 — [Atribució històrica amb consums interns de família](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md): recupera assignació original amb graf de traspassos interns PACK/GRUP, sense nova factura ni moviment; QA no BD PASS, física NV, flags intactes. Increment parcial, USOC alumne i rectificatives especialistes pendents.

- 27/12/2026 · [DEC-INTRA-FAC044-REGAL-BUYER-EXCESS-2026-12-27-01](./DEC-INTRA-FAC044-REGAL-BUYER-EXCESS-2026-12-27-01.md): retorn bancari acreditat d'excés íntegre al comprador REGAL, compte fiscal independent i dret intacte. Increment parcial, QA física NV, flags intactes, NO GO.

- 27/12/2026 · [DEC-INTRA-FAC044-REGAL-PRINCIPAL-2026-12-27-01](./DEC-INTRA-FAC044-REGAL-PRINCIPAL-2026-12-27-01.md): terminal de retorn extern íntegre al comprador original del regal no consumit, rectificativa UC074/005 acreditada, cancel·lació del dret SIF i expedient completat atòmics. Cron candidat; increment parcial, QA física NV, flags intactes, NO GO.


**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (27/12):** Meriem demana completar USOC alumne parcial, rectificatives especialistes i atribució històrica amb devolucions, compensacions, crèdits i traspassos externs. Increment acotat: graf de consum extern i retorns amb procedència íntegra des de lots originals amb punter fiscal immutable; exclusivament recuperació d'assignació existent, sense nova factura ni moviment. Altres owners pendents. PHP WASM i SQLite PASS; QA física NV, cap flag activat. [Detall](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md).

- 27/12/2026 · [DEC-INTRA-FAC044-REGAL-RESERVATION-PARTIAL-2026-12-27-01](./DEC-INTRA-FAC044-REGAL-RESERVATION-PARTIAL-2026-12-27-01.md): preautorització íntegra REGAL no bescanviat i retorns parcials acreditats, reserva del dret, conciliació acumulativa i protecció canònica. Increment parcial, QA física NV, flags intactes, NO GO.


**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (27/12):** a petició de Meriem, context de devolucions directes UC028 completades sobre F1 immutable, inclosa una devolució repartida entre factures/membres. Relectura nativa, imports bruts/net separats i exclusivament recuperació d'assignació existent; no es reexecuta el retorn. Proves PHP WASM i regressió SQLite PASS; MySQL/HTTP NV. Altres grafs, USOC alumne parcial i rectificatives especialistes pendents; cap flag activat. [Detall](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md).

- 27/12/2026 · [DEC-INTRA-FAC044-MULTI-FISCAL-PRIOR-SCOPE-2026-12-27-01](./DEC-INTRA-FAC044-MULTI-FISCAL-PRIOR-SCOPE-2026-12-27-01.md): increment parcial; handoff UC071 amb múltiples documents fiscals ja emesos, claims i relectura; custòdia CURS amb múltiples F1 i graf previ de traspassos tancat. QA PHP WASM PASS, MySQL/HTTP NV, migració no aplicada, flags intactes. Resta emissió fiscal automàtica, REGAL amb romanent bescanviable/consumit i grafs amb saldo extern/altres consums. NO GO operatiu.


**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (27/12):** Meriem demana acabar la implementació. Terminal DEV de transferències parcials de l’alumne USOC, multi-F1 amb CHARGE/lots/ACK atòmics, expedient de l’entitat només en completar quota i projecció WEB recuperable. ACL/gates intactes; proves pures i SQLite PASS, MySQL/HTTP NV. TPV parcial/mixt alumne, rectificatives especialistes i grafs històrics complexos pendents. [Detall](DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01.md).

- 27/12/2026 · [DEC-INTRA-FAC044-RESIDUAL-EXTERNAL-PRODUCER-2026-12-27-01](./DEC-INTRA-FAC044-RESIDUAL-EXTERNAL-PRODUCER-2026-12-27-01.md): increment REGAL romanent bescanviable després de retorn parcial acreditat, custòdia amb saldo fiscal/net separats i consums externs directes i productor privat UC071 amb PREPARED/READY i emissors natius. Aprovació original independent i QA física pendents; abast ordinari acotat, flags intactes, NO GO.


**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 (27/12/2026):** Meriem demana reestructurar la interfície segons els cinc HTML i els acords del 25/12, integrar a main i mantenir el mode transitori sense activar flags. Es decideix reemplaçar la redistribució de camps a partir d’etiquetes antigues per grups natius PHP amb IDs estables, conservar el shell i els canals propietaris, unificar la consulta contextual de factures i separar els imports per expedient dels indicadors de saldo global no acreditats. Alternativa descartada: copiar dades/accions fictícies dels HTML o habilitar escriptors per obtenir paritat aparent. QA offline Node 34/34 i DOM PHP PASS; acceptació visual/HTTP/MySQL/serveis externs NV. Increment parcial, no nou GO ni flags. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-v12-reestructuracio.md).

## 2026-12-27 · DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01

**ACORDADA per Meriem:** centralitzar la configuració privada CUR010 en el runtime INTRA i reutilitzar DSN WEB sense compartir credencials ni duplicar PHP/secret. SUPERADA exclusivament la provisió del PHP privat específic i pin manual del dossier CUR010 anterior. Propietari qualificat co-localitzat, comptes dedicats, gates i autoritzacions preservats. [Decisió i configuració](DEC-CUR010-CONNEXIO-CENTRAL-2026-12-27-01.md). PHP WASM bridge/loader PASS locals, hosting i MySQL NV. Sense flags ni desplegament.


- 27/12/2026 · [DEC-UC004-ISSUE-PREFLIGHT-RECOVERY-2026-12-27-01](./DEC-UC004-ISSUE-PREFLIGHT-RECOVERY-2026-12-27-01.md): FAC-009, preflight central sense emissió, recuperació exacta amb evidència immutable i cua PDF central única; destí documental DEV canònic. PHP WASM/SQLite, Node i lint PASS locals; QA física NV i flags intactes.

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 (27/12/2026):** disponibilitat individual del wallet amb el propietari FAC044 existent, feblesa de l'ACL/conciliació → null, peticions acreditades contextuals amb relectura signada i confirmació explícita. No s'infereix titularitat, no s'afegeixen flags ni es decideixen operacions sense font independent. Node 34/34, PHP/SQLite PASS; àmbits compartits, productor genèric i validació HTTP/MySQL/visual pendents. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-wallet-acreditada.md).


- 27/12/2026 · [DEC-INTRA-FAC044-UC071-CUSTODIA-GRAF-CREDIT-2026-12-27-01](./DEC-INTRA-FAC044-UC071-CUSTODIA-GRAF-CREDIT-2026-12-27-01.md): mandat de Meriem de continuar FAC044 i integrar main amb mode transitori, sense activar cap flag. Connexió privada de prova real UC071 i preflight titularitat/protecció, preparació V2 i conservació del graf extern incloent crèdits terminals verificats. 9 scripts PHP WASM no-db PASS; staging/publicador/ACK final i grafs complexos fora d'abast encara pendents, QA MySQL/HTTP/hosting NV. NO GO operatiu.

- 26/12/2026 · [DEC-INTRA-FAC027-FINAL-SENSE-PRORROGA-2026-12-26-01](./DEC-INTRA-FAC027-FINAL-SENSE-PRORROGA-2026-12-26-01.md): acord explícit de Meriem; conservar criteris originals de reclamació FINAL sense dependència d'UC096, reutilitzar UC006 i aplicar shell comú del 25/12. Exclusiu FAC-027, no canvia els altres estadis, flags ni desplegament; contractes estàtics i JS PASS, QA física NV. PR #2224.

- 27/12/2026 · [Continuació FAC027 / UC006 natiu](DEC-INTRA-FAC027-FINAL-SENSE-PRORROGA-2026-12-26-01.md): vinculació tècnica de l’ACK PACK sense fons ni document fiscal a la cua FINAL, amb els mateixos permisos UC006/UC012, lease, journal i comunicacions. X responsable amb deute postbaixa i PACK amb imports/documents pendents de conciliació; cap regla nova, flags intactes, 96 proves JS offline PASS, QA física NV. PR #2224.

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 (27/12/2026):** resum econòmic amb lectura de membre PACK/GRUP i USOC finançat, via prova nativa de rebut i protecció vigent, família exacta i bloqueig FLOW de tots els membres; dret REGAL verificat separat dels diners del comprador. L'afiliació USOC continua amb l'adaptador individual. Inclou dependències del wallet i del circuit FAC044 al manifest PAY. No és una autorització de debit; no modifica flags ni configura connexions. [Evidència i límits](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-wallet-families.md).

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 (27/12/2026):** traspàs lliure sense expedient fictici des de Gestió de diners. Proposta de lectura no executable, autorització fiscal independent per lots i documents emesos, executor únic SIF, FLOW amb mutex per petició, manifest fiscal segellat i PREPARE/ACK reutilitzat. Destí individual actiu amb ledger conciliat, capacitat fiscal conservadora descomptant assignacions i traspassos entrants previs, documents directes emesos no migrats i saldo de titular acreditat; la resta en revisió especialista. No s'afegeixen flags, no s'activen existents ni es publica cap signatura. [Evidència i contracte](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-traspas-lliure.md).


**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (27/12/2026):** factura manual transitòria: redempcions de crèdit monetari acreditades pel cas UC028 completat i el seu pla/signatura, sense doble debit WEB; context de rectificatives encadenades amb ALTA immutable i capacitat original íntegrament atribuïda; selecció explícita de línies fiscals especialistes (PACK/GRUP/REGAL/USOC) per diferències i substitució des del mateix circuit UC074/UC005, PDF/correu de mostra. Codi candidat, no flags, no GO operatiu. Vegeu [contracte i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-factura-manual-rectificacio-i-redempcions.md).

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 (27/12/2026):** ampliació del propietari FAC044 lliure a membre PACK/GRUP/USOC amb rebut, consentiment i factura acreditats, capacitat directa per membre i dependències de PREPARE/ACK de tota la família. REGAL no és caixa; sense nova emissió, sense alterar flags ni configuració. Es completen dependències del manifest PAY. [Contracte, proves i pendents](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-traspas-families.md).

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 / FAC044 / UC071 (27/12/2026):** mandat de Meriem de continuar els traspassos fiscals, històrics i del dret REGAL en mode transitori. Increment: cadena de lots entrants amb segells natius FAC044 / UC071 i ACK, revalidació del cobrament original i consentiment vigent; UC071 productor fiscal existent amb repartiment multifactura d’un mateix cobrament completament acreditat. No s’aprova cap nova regla fiscal ni cap escriptor REGAL. Sense flags ni GO de desplegament. [Contracte, proves i pendents](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-traspas-historic-multi-fiscal.md).


**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (27/12/2026):** ampliació expressament demanada per Meriem del circuit transitori de factura manual a rectificacions especialistes successives per línia fiscal amb ALTA i aprovació UC074/UC005, i atribució històrica de famílies parcialment cobertes i moviments independents acreditats. Es conserva el criteri fiscal existent de diferències successives i substitució terminal de la base acumulada; cap nou cobrament, cap nova capacitat R, cap flag activat. Alternativa descartada: imputar el romanent de la factura original sense provar-ne el lot. [Contracte i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-factura-manual-rectificatives-successives.md). Pendent validació fiscal i QA física.

## 2026-12-27 · DEC-FAC044-ARRELS-REBUTS-MIXTS-2026-12-27-01

**ACORDADA per Meriem:** completar conciliació d'arrels monetàries externes sense punter fiscal i rebuts amb múltiples compres en mode transitori, integrar main sense activar flags. Lectura dels bindings/slices i assignació fiscal existent exacta; partició contextual de rebuts UC028 COMPLETED i CHARGE ja atribuïts sense retallar el rebut ni duplicar diners. Alternatives inferides/rebuts amb manca d'evidència en REVIEW. [Contracte i evidència](./DEC-FAC044-ARRELS-REBUTS-MIXTS-2026-12-27-01.md). Proves focals PASS; UC028 63 PASS / 20 FAIL vs base 62/20, mateixos errors; QA física NV i NO GO operatiu.

**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 (27/12/2026):** revisió de factura manual sol·licitada per Meriem; recuperació exacta de propostes UC074 per actor i font, previsualització PDF/correu i efecte per línia, protecció de la cadena especialista i descoberta/recuperació del punter històric sobre la mateixa ALTA immutable. [Contracte i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-factura-manual-revisio-recuperacio.md). No nova regla fiscal ni nova autorització econòmica; PHP WASM/SQLite i Node PASS local, QA física NV, flags intactes.


**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 / FAC044 / UC071 (27/12/2026):** increment demanat per Meriem en mode transitori: propietari acadèmic separat del dret REGAL per destí existent i origen tancat, autorització independent, PREPARE/CAS USAT/ACK i recuperació; no reconsumeix ni modifica compensació, principal o factura. El lector separa dret traslladat de disponibilitat monetària. Correcció del doble COMMIT exterior de wallet i revalidació d’afiliació USOC històrica explícita. Sense flags ni GO. Creació/baixa acadèmica de REGAL, noves F1/rectificatives lliures i grafs complexos no acreditats continuen pendents. [Contracte i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-traspas-dret-regal.md).

**Seguiment tècnic · DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 / DEC-INTRA-FACTURA-MANUAL-TERMINALS-2026-12-25-01 (27/12/2026):** Meriem demana eliminar bloquejos de codi per les proves DEV i integrar a main, mode transitori sense activar flags. Correcció del transport HMAC del workspace manual i de la dependència d’entitats INTRA en STATUS/SEND_OPTIONAL de factura independent; ACL, gates, fonts fiscals, idempotència i propietaris intactes. [Evidència i passos QA](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-factura-manual-dev-runtime.md). Codi/proves locals, HTTP/MySQL/hosting NV; cap canvi de política fiscal.

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 / FAC044 / UC071 (27/12/2026):** mandat de Meriem de completar el mode transitori. 27/12/2026: [Productor acadèmic REGAL](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-regal-productor-academic.md); origen sense aula activa, reserva real IDPAG i creació/tancament transaccionals, autorització independent, PREPARE/CAS/ACK i recuperació UUID. Proves SQLite/Node PASS; MySQL/HTTP/Moodle NV; MyISAM multifila, campus actiu, fiscalitat lliure i grafs complexos pendents. Gates intactes, NO GO.

## 2026-12-27 · DEC-FAC044-CONCILIACIO-REBUT-MIXT-TPV-2026-12-27-01

**ACORDADA per Meriem:** completar els rebuts mixtos encara no conciliats i els que requereixen una nova assignació TPV, integrar main en mode transitori i sense activar flags. Conciliació completa del CHARGE bancari ordinari acreditat amb assignació fiscal append-only; recuperació nativa del CHARGE ordinari INVOICE_COLLECTION multi-IDPAG sota ordre signada, amb el mateix cobrament i només lots absents. [Contracte, límits i evidència](./DEC-FAC044-CONCILIACIO-REBUT-MIXT-TPV-2026-12-27-01.md). Proves focals SIF (7) / INTRA (5) i regressions locals PASS; QA MySQL8/HTTP/hosting NV, NO GO operatiu.

**Seguiment tècnic · DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01 / FAC044 / UC071 (27/12/2026):** mandat de Meriem en mode transitori. 27/12/2026: [REGAL Moodle, recuperació i lots històrics](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-regal-moodle-myisam-historic.md); pla natiu i ACK, reserva i CAS recuperables InnoDB/MyISAM, lots lògics verificats contra moviment físic. Proves SQLite/Node PASS; MySQL/HTTP/Moodle NV; noves F1/rectificatives FAC044 lliures i grafs sense partició durable pendents. Gates intactes, NO GO.


## 2026-12-27 · DEC-FAC044-TPV-ASSIGNACIONS-LOTS-PARCIALS-2026-12-27-01

**ACORDADA per Meriem:** completar els casos TPV amb assignacions fiscals preexistents parcials i lots monetaris parcials, integrar main en mode transitori i sense activar flags. Terminal INVOICE_COLLECTION ordinari multi-IDPAG: deltes fiscals i monetaris exactes append-only, journal V2 amb identitats originals i finals, relectura estricta de les files, reserves i saldo WEB; V1 preservat. [Contracte, límits i evidència](./DEC-FAC044-TPV-ASSIGNACIONS-LOTS-PARCIALS-2026-12-27-01.md). 14 proves focals i 16 regressions sense BD PASS; MySQL8/HTTP/hosting NV, NO GO operatiu.

## 2026-12-27 · DEC-INTRA-FAC044-FISCAL-HANDOFF-COMPENSACIO-2026-12-27-01

**ACORDADA per Meriem:** completar FAC044 i els orígens mixtos i compensacions històriques, mode transitori sense flags. [Contracte i límits](./DEC-INTRA-FAC044-FISCAL-HANDOFF-COMPENSACIO-2026-12-27-01.md): handoff de rectificatives i F1 natives, claims immutables, atribució contextual exacta quan la partició existent és única. Emissió automàtica i particions no acreditades pendents. Proves focals i regressions locals PASS; MySQL/HTTP/hosting NV, NO GO.

## 2026-12-27 · DEC-INTRA-FAC044-NATIVE-FISCAL-PRODUCER-PARTICIO-2026-12-27-01

**ACORDADA per Meriem:** automatitzar l'emissió FAC044 i els traspassos històrics complexos en mode transitori. [Contracte V3, recuperació i límits](./DEC-INTRA-FAC044-NATIVE-FISCAL-PRODUCER-PARTICIO-2026-12-27-01.md): propietaris UC074/005 i InvoiceService, PREPARED/READY, doble confirmació fiscal/monetària, prova de partició integral única amb links/slices existents. No es reconstrueix una procedència sense evidències. Proves locals PASS; MySQL/HTTP/hosting NV, NO GO; flags intactes.


## 2026-12-27 · DEC-INTRA-FAC044-FAMILIA-FISCAL-CONSUMS-2026-12-27-01

**ACORDADA per Meriem:** automatitzar casos fiscals compartits i traspassos històrics amb consums i compensacions pendents de conciliació; mode transitori, cap flag activat. [Contracte i límits](./DEC-INTRA-FAC044-FAMILIA-FISCAL-CONSUMS-2026-12-27-01.md): V3/V2 amb F1 individuals de membres PACK/GRUP acreditats, validació de conjunt fiscal destí i aïllament de germans; restriccions de consums natius i capacitat fiscal en compensacions, lectura de porció històrica única pel consumidor explícit, sense reescriptura de provinença. Documents comuns multimembre, USOC/REGAL especialista i provinença no acreditada continuen REVIEW. Proves focals i regressions locals PASS; MySQL/HTTP/hosting NV, NO GO.


## 2026-12-27 · DEC-UC004-LINIA-ESBORRANY-AUTORITZACIO-2026-12-27-01

**ACORDADA per Meriem:** correccions de cerca, fitxa fiscal i línia UC004 amb dades calculades abans de la previsualització, detalls editables i una sola línia curs/participants sense convocatòria. [Decisió i evidència](./DEC-UC004-LINIA-ESBORRANY-AUTORITZACIO-2026-12-27-01.md). Diagnòstic PAY explícit per rols UC004 no configurats o dependència d’autorització absent, mantenint ACL, fingerprint, capacitats individuals i flags. Node 24 comprovacions i PHP WASM focals/regressions PASS; hosting/configuració efectiva i retest DEV NV, NO GO.

## 2026-12-27 · DEC-INTRA-FAC044-MULTIRECEPTOR-USOC-REGAL-CONSUMS-2026-12-27-01

**ACORDADA per Meriem:** completar reassignacions fiscals multireceptor, USOC, REGAL i consums històrics sense flags. [Decisió](./DEC-INTRA-FAC044-MULTIRECEPTOR-USOC-REGAL-CONSUMS-2026-12-27-01.md). Partició per titular i lot en l'aprovació V2/V3, quota estudiant USOC nativa existent, verificació fiscal del dret REGAL i atribució additiva immutable de consums històrics exactes. Migració DEV no aplicada; proves locals PASS, MySQL8/HTTP/hosting NV, NO GO i pendents explícits.


### DEC-INTRA-FAC044-RECT-MULTIALUMNE-USOC-COMPENSACIONS-2026-12-27-01

**ACORDADA per Meriem:** completar rectificatives multialumne, correccions fiscals USOC d'alumne i entitat i persistència de compensacions històriques en mode transitori, cap flag activat. [Decisió](./DEC-INTRA-FAC044-RECT-MULTIALUMNE-USOC-COMPENSACIONS-2026-12-27-01.md). Abast: reducció especialista per línia original acreditada; verificació del cas natiu USOC i ACKs diferenciats; vinculació additiva immutables de compensacions ja aplicades. No es creen cobraments ni es reobren crèdits. MySQL8/HTTP/hosting NV; migració DEV no aplicada.


### 27/12/2026 · DEC-INTRA-MANUAL-ACL-DEV-2026-12-27-01

Meriem sol·licita corregir la duplicació de llistes de rols i comptes dedicats a Factura manual, perquè la BD d’Intranet ja controla visualització i edició. Candidata DEV: revalidació PAY de l’ACL exacta després de HMAC, connexió centralitzada amb pausa fiscal, cerca de lectura, recuperacions i previsualització canònica. Servei independent pendent només si realment prestat; UC004 per matrícula. TPV independent sense evidència no habilitat. Es preserven els gates i propietaris fiscals; no es canvia cap flag ni s’executen efectes. [Decisió, alternatives i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-factura-manual-acl-cerca-preview-dev.md). Codi candidat, QA DEV NV; no GO.

## 2026-12-27 · DEC-UC004-MULTILINIA-2026-12-27-01

**ACORDADA per Meriem:** model multilínia, curs i participants agrupats, descompte de grup editable, línies lliures de l'entitat amb descompte i IVA explícit. Supera parcialment la limitació d'una línia per document (DEC-UC004-LINIA-AGRUPADA-2026-12-25-01 i DEC-UC004-LINIA-ESBORRANY-AUTORITZACIO-2026-12-27-01); conserva agrupació i origen individual. [Decisió, límits i evidència](./DEC-UC004-MULTILINIA-2026-12-27-01.md). **IMPLEMENTACIÓ PARCIAL:** V7 i previsualització amb imports i atribucions congelades, barrera d'emissió central fins a completar propietaris econòmics i rectificació. V5/V6 intactes. Proves locals PASS; QA física i criteris fiscals nous NV. NO GO V7, cap flag activat.

### DEC-INTRA-FAC044-SUCCESSIVES-USOC-COMP-SENSE-ASSIGNACIO-2026-12-27-01

**ACORDADA per Meriem:** rectificatives multialumne consolidades i successives, reassignacions fiscals lliures USOC i compensacions històriques sense atribució fiscal; main, mode transitori, cap flag. [Decisió](./DEC-INTRA-FAC044-SUCCESSIVES-USOC-COMP-SENSE-ASSIGNACIO-2026-12-27-01.md). Reducció per membre UC004 i cadena nativa especialista, claims originals successius només amb traspàs precedent acreditat; quota estudiant USOC (no entitat), recuperació append-only d'assignacions CREDIT_COMPENSATION amb línia immutable o consumidor natiu inequívoc i graf tancat; persistència conjunta quan falten també els punters. PHP WASM/SQLite focals PASS; MySQL8/HTTP/hosting NV, NO GO i límits explícits.

### 27/12/2026 · DEC-INTRA-MANUAL-TPV-UC023-DEV-2026-12-27-01

**ACORDADA per Meriem:** completar els cobraments TPV de factura manual i els terminals UC023, integrar main en mode transitori sense activar flags. Continuació de DEC-INTRA-MANUAL-ACL-DEV-2026-12-27-01: terminal UC023/LATER amb ACL DEV vinculada a l’actor i request signats, rol 0 vàlid, comprovació compte abans de journal, projecció postcommit central DEV sota els gates existents. TPV vinculat: entrada a propietari històric per DS_ORDER original, comprovació d’atribució íntegra i ACK sense duplicats; consulta d’entitat amb indici IDPAG només acreditat. TPV independent sense propietari de fons/intent acreditat continua bloquejat. [Contracte, alternatives i evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-factura-manual-tpv-uc023-terminals-dev.md). PHP WASM/Node/SQLite focals PASS; MySQL/HTTP/hosting NV, NO GO i cap flag activat.

### 27/12/2026 · DEC-INTRA-FAC044-COMP-RECTIFICADES-2026-12-27-01

**ACORDADA per Meriem:** completar reassignacions lliures de l'entitat USOC, noves factures USOC, compensacions sobre factures rectificades i traspassos multialumne d'origen en mode transitori, cap flag. [Decisió](./DEC-INTRA-FAC044-COMP-RECTIFICADES-2026-12-27-01.md). Implementada recuperació de l'assignació/punter original de compensacions F1 rectificades amb prova cronològica nativa, cap monetari immutable i repartiment exacte dels membres. La nova autorització atòmica multiorigen i els nous propietaris USOC romanen pendents; QA física NV, PENDENT VALIDACIÓ FISCAL. Cap flag ni migració aplicada.

### 2026-12-27 · Seguiment DEC-UC004-MULTILINIA-2026-12-27-01 · Liquidació

**ACORDAT per Meriem:** completar emissió, cobraments totals/parcials i rectificatives/devolucions UC004 amb descomptes i línies lliures, mode transitori, cap flag activat. **IMPLEMENTACIÓ PARCIAL:** mapa econòmic exacte per matrícula i línia independent, previsualització PAY i journal additiu verificat en fixtures SQL; no terminal operatiu. Mantenir bloqueig V7 fins a connexió de cobraments, projecció WEB del descompte i autorització de rectificacions/devolucions de l'entitat. Vegeu [decisió i evidència](./DEC-UC004-MULTILINIA-2026-12-27-01.md). Sense desplegament ni GO; proves físiques pendents.


### 27/12/2026 · DEC-INTRA-MANUAL-TPV-INDEPENDENT-2026-12-27-01

**ACORDADA per Meriem:** completar TPV independent d'emissió i cobrament posterior amb font autoritzada; integrar main en mode transitori, cap flag activat. Supera parcialment DEC-INTRA-MANUAL-TPV-UC023-DEV-2026-12-27-01: nou propietari natiu DEV amb intenció congelada, DS_ORDER i custòdia de notificació Redsys signada; emissió F1+CHARGE atòmica o assignació total/parcial al mateix original, reserva concurrent i recuperació, correus amb evidència TPV sense inventar transferències. No s'autoritza cap TPV històric sense vincle ni es retiren intents amb resultat incert. [Decisió, contracte, alternatives i evidència](./DEC-INTRA-MANUAL-TPV-INDEPENDENT-2026-12-27-01.md). **IMPLEMENTAT:** codi candidat i proves focals PHP WASM/Node sense BD PASS; HTTP/MySQL/terminal/SMTP/FTP NV, NO GO i cap flag activat.

### 27/12/2026 · DEC-INTRA-MANUAL-TPV-RECOVERY-2026-12-27-01

**ACORDADA per Meriem:** retirada autoritzada de TPV independents denegats, caducats o incerts i conciliació de cobraments històrics; mode transitori, cap flag activat. Retirada signada o amb prova bancària de tancament/no cobrament, auditories i revalidació, reintents sobre esborrany congelat. Conciliació privada de rebut verificat amb F1 independent original o proposta ISSUE original congelada, reutilització de CHARGE i protecció de claims. Sense F1 ni proposta fiscal original: atribució i emissió específica pendents. [Decisió i evidència](./DEC-INTRA-MANUAL-TPV-RECOVERY-2026-12-27-01.md). PHP WASM/Node i contracte sense BD PASS; MySQL/HTTP/terminal/FTP NV, migració no aplicada, NO GO.

### 27/12/2026 · DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01

**ACORDADA per Meriem:** completar reassignacions lliures entitat USOC, noves F1 USOC i traspassos conjunts d'orígens diversos, mode transitori sense activar flags. **IMPLEMENTACIÓ PARCIAL:** [DEC](DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01.md): propietari multiorigen amb famílies/arrels disjuntes, consentiment i autoritzacions V1/V2, savepoint, un commit/unitat de projecció WEB i recuperació conjunta; entrada FAC044 a UC086 per F1 entitat amb estudiant pagat i deute fiscal natiu. Pendents reassignació monetària lliure entitat USOC, productor de F1 alumne sense rebut natiu, orígens compartits i preparació fiscal V3 conjunta. PHP WASM/Node focals PASS; MySQL/HTTP/FTP NV. Gates intactes; NO GO.

### 27/12/2026 · DEC-INTRA-MANUAL-TPV-HISTORICAL-ISSUE-2026-12-27-01

**ACORDADA per Meriem:** nova F1 independent per cobrament TPV històric sense F1 ni proposta original, mode transitori sense activar flags. Autorització privada duradora, comprovació GESTIO/SIF/INTRA, nova proposta i confirmació fiscal, CHARGE o assignació original amb consum únic atòmic, STATUS i correu. [Decisió i evidència](./DEC-INTRA-MANUAL-TPV-HISTORICAL-ISSUE-2026-12-27-01.md). **IMPLEMENTAT:** codi i migració additiva; PHP WASM/Node i contracte sense BD PASS. MySQL/HTTP/FTP NV, migració no aplicada, NO GO.

### 2026-12-27 · DEC-UC004-MULTILINIA-MEMBRES-2026-12-27-01
Meriem demana cobraments directes i devolucions individuals V7 i especialistes. [Decisió i límits](./DEC-UC004-MULTILINIA-MEMBRES-2026-12-27-01.md): adaptadors UC002/014/026/074/028/FAC044, terminals PACK/GRUP amb materialització acreditada, USOC afiliació ordinària. Emissió V7 bloquejada, propietaris comercials/projecció especialistes i USOC finançat pendents, validació física NV, flags intactes.

### 27/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-V12-PANTALLA-PRINCIPAL-2026-12-27-01

**ACORDADA per Meriem:** separar pantalla principal dels diàlegs; recuperar cerca, grups, colors/estats, dades personals i accessos segons V12 i original. Shell i mode transitori intactes, cap flag activat ni escriptor modificat. [DEC](DEC-INTRA-CONSULTA-ALUMNE-V12-PANTALLA-PRINCIPAL-2026-12-27-01.md) · [Evidència, proves i pendents DEV](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-v12-pantalla-principal.md).

### 2026-12-27 · DEC-UC004-MULTILINIA-REBUTS-COMERCIAL-2026-12-27-01
Meriem demana completar propietaris comercials i rebuts/devolucions V7. [Decisió i límits](./DEC-UC004-MULTILINIA-REBUTS-COMERCIAL-2026-12-27-01.md): materialització PACK/GRUP acreditada, projecció WEB P/G, diari multi-origen i lector de cas USOC. Es mantenen gates, pendents de contracte comercial rectificat, alta/ACK inicial, USOC V7 finançat i devolució E multi-origen. Migració 999008 no aplicada, MySQL/HTTP NV, NO GO i cap flag activat.


## 2026-12-27 · DEC-INTRA-CONSULTA-FACTURES-2026-12-27-01 — Consulta contextual de factures

**ACORDADA expressament per Meriem:** consulta de factures des de cada matrícula, visor, històric, múltiples factures i rectificatives, permisos SIF de lectura, sense pàgina JSON d'error. Shell i colors corporatius, mode transitori i integració main sense flags. Es conserva DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01, DEC-INTRA-SHELL-COMU-2026-12-25-01 i DEC-INTRA-ERROR-PAGE-2026-11-15-01. Implementació: modal contextual FULL quan disponible, ruta UC007 independent només amb els gates i READ Factures; PDF READY/ARCHIVED del mateix UC080, errors de pàgina GET en HTML amb estat HTTP original. Alternatives descartades: GET legacy, rescatar PDF del WEB, mostrar JSON de fallada al navegador, autorització derivada de la mera presència de fitxers o inventar factures/imports. Cap nova regla fiscal ni activació. Proves locals focalitzades; DEV física/visual i desplegament NV. [Dossier i matriu d'acceptació](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-factures.md).
### 27/12/2026 · DEC-INTRA-CONSULTA-DINERS-FAC044-2026-12-27-01

**ACORDADA per Meriem:** Gestió de diners exclusiva, disseny acordat, correcció FAC044 i preservació dels propietaris natius, mode transitori i flags intactes. [Decisió](DEC-INTRA-CONSULTA-DINERS-FAC044-2026-12-27-01.md) · [evidència i pendents](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-consulta-alumne-gestio-diners-fac044.md). Implementació parcial; QA local de contractes, DEV NV.


## 2026-12-27 · DEC-INTRA-CONSULTA-ALUMNE-V12-AMBIT-MATRICULES-2026-12-27-01

**ACORDADA expressament per Meriem:** completar la revisió funcional i estètica de la pantalla principal, mantenir mode transitori sense flags. Àmbit WEB exacte, grups coherents i recuperació parcial de lectura; no canvis fiscals ni de permisos. [Decisió](./DEC-INTRA-CONSULTA-ALUMNE-V12-AMBIT-MATRICULES-2026-12-27-01.md).

### 2026-12-27 · DEC-UC004-MULTILINIA-REMANENTS-DEV-2026-12-27-01
[Decisió i límits](./DEC-UC004-MULTILINIA-REMANENTS-DEV-2026-12-27-01.md): nets comercials signats PACK/GRUP i romanents positius, quota USOC amb oferta aprovada (migració 999009 no aplicada), devolució conjunta E directa amb justificant i expedients autoritzats. Compensació indirecta, casos especialistes excepcionals i alta V7 pendents; MySQL/HTTP NV, NO GO i cap flag activat.


### 27/12/2026 · DEC-CUR010-PAY-HMAC-2026-12-27-01

**ACORDADA expressament per Meriem:** naturalitzar el coordinador CUR010 a PAY amb HMAC i propietaris acadèmics/econòmics existents; sense arrel privada entre vhosts, comptes dedicats, duplicació de credencials, flags ni simulacions. [Decisió, desplegament i evidència](./DEC-CUR010-PAY-HMAC-2026-12-27-01.md). Contractes locals PASS; verificació física NV, NO GO.


## 2026-12-27 · DEC-INTRA-CONSULTA-ALUMNE-V12-RECUPERACIO-LECTURES-2026-12-27-01

**ACORDADA expressament per Meriem:** corregir la pantalla principal (AL-001/AL-002). Recuperació de lectures, verificació de llistat i criteri WEB literal de documents/visibilitat; estils V12, sense canvis a escriptors ni flags. [Decisió](./DEC-INTRA-CONSULTA-ALUMNE-V12-RECUPERACIO-LECTURES-2026-12-27-01.md).
## 2026-12-19 · DEC-INTRA-CANVI-OWNER-CONTRACTS-20261219 — Contractes propietaris UC071/FAC044

**ACORDADA expressament per Meriem:** ampliació tècnica mínima dels serveis propietaris #1986 i V5 per a l'àmbit fiscal explícit i consum atòmic de la reserva pròpia de canvi procedent d'anul·lació. Mantenir IDPAG, titularitat, lots arrel, traçabilitat i absència de saldo o consentiment addicional. No autoritza cap nova regla fiscal ni desplegament. [Decisió](DEC-INTRA-CANVI-OWNER-CONTRACTS-20261219.md) · [PR #2205](https://github.com/orgmeriemprismacat-del/verifactu/pull/2205). Candidata parcial; PHP/MySQL/HTTP NV, NO GO.

## 2026-12-20 · DEC-INTRA-CANVI-PAY-20261220 — Reconeixement del traspàs UC071 en PAY

**ACORDADA expressament per Meriem** («si fes si es el que tocaria»): connectar prova propietària del canvi transitori als controls PAY/Redsys, cobertura prèvia, fraccions i projecció WEB, sense alterar motor de diners, V5, IDPAG, titularitat ni crear saldos. Un rebut original de 80 € en un destí de 100 € deixa 20 € pendents, no 100 €. Únic reconeixement de l'àmbit verificat, cap nova regla fiscal ni claim fictici. [Decisió](DEC-INTRA-CANVI-PAY-20261220.md) · [PR #2205](https://github.com/orgmeriemprismacat-del/verifactu/pull/2205). Candidata DEV DRAFT, PHP/MySQL/HTTP NV, no merge/desplegament/flags.

## 2026-12-20 · DEC-INTRA-CANVI-DESPESES-20261220 — Acumulació de les despeses de gestió en canvis successius

**ACORDADA expressament per Meriem** («Acumular les despeses de gestió quan un mateix alumne fa diversos canvis de curs»; «Anul·lacions massives → d'acord» a la delimitació Estat de cursos). En la mateixa cadena de matrícules: preu nou + despesa històrica acreditada + despesa nova; restar només diners pagats acreditats. No tornar a cobrar una despesa ja pagada ni barrejar matricules independents. [Decisió i límits](DEC-INTRA-CANVI-DESPESES-20261220.md) · [PR #2205](https://github.com/orgmeriemprismacat-del/verifactu/pull/2205). Candidata: càlcul, revisió i intent amb imports separats; 85+108 casos JS PASS, prova PHP/BD/DOM NV. Execució amb despesa i emissió/rectificació nova no operatives encara; PENDENT VALIDACIÓ FISCAL. Sense migració, merge, desplegament o flags.

## 2026-12-21 · DEC-INTRA-CANVI-COBRAMENT-DESPESES-20261221 — Curs primer i despeses dins el pendent

**ACORDADA expressament per Meriem** («elsdiners ess mantenen pel curs i despres que es pagui el que queda inclos les despes de gestio»). [Decisió, exemples, alternatives i límits](DEC-INTRA-CANVI-DESPESES-20261220.md#21122026--dec-intra-canvi-cobrament-despeses-20261221--curs-primer-despeses-dins-el-pendent) · [PR #2205](https://github.com/orgmeriemprismacat-del/verifactu/pull/2205). SUPERADA PER aquesta decisió la cobertura prèvia obligatòria de despeses en nous casos parcials. V2 candidata DEV amb prova signada i F1 completa; recuperació V1 intacta. PENDENT VALIDACIÓ FISCAL; PHP/BD/PAY NV; sense merge, flags o desplegament. Ratificació de Meriem 21/12: rectificativa de la factura anterior quan existeix i nova factura amb les despeses separades; sense factura anterior, cap rectificativa fictícia. [Aclariment i límits pendents](DEC-INTRA-CANVI-DESPESES-20261220.md#ratificació-de-la-regla-de-factures--21122026) · [#2221](https://github.com/orgmeriemprismacat-del/verifactu/pull/2221).

**Seguiment tècnic 21/12 · #2221 (DEC-INTRA-CANVI-CURS-SENSE-CONSENTIMENT-20261218 i DEC-INTRA-CANVI-OWNER-CONTRACTS-20261219):** IMPLEMENTAT en candidata el receptor UC071 de titularitat per lots de traspàs successiu, recuperant l'arrel física amb l'IDPAG original i verificant cobertura/certificat canònics sota els locks del snapshot. La nova empremta vincula l'amo, lot residual, matrícula i IDPAG actuals; no s'accepta una aprovació antiga d'un altre lot ni s'afirma consentiment. No introdueix una regla nova ni altera el motor de diners, la devolució V5 o el tractament fiscal. Alternatives descartades: inferir propietari per DNI o import, re-etiquetar traspàs com cobrament, reutilitzar signatures de l'origen. [Evidència i límits](../../documentacio/05-proves-i-evidencies/UC071-RECONCILIACIO-2026-12-21.md). PHP/BD/QA DEV NV; NO GO operatiu.

## 2026-12-22 · DEC-INTRA-CANVI-INTEGRACIO-2221-2026-12-22-01 — Integració condicionada de la PR UC071

**ACORDADA expressament per Meriem el 22/12/2026:** «Sí, autoritzo fusionar-la a main quan estigui completada» ([PR #2221](https://github.com/orgmeriemprismacat-del/verifactu/pull/2221)). Autoritza la fusió de codi quan s'hagi completat el circuit de canvi de curs; supera únicament la prohibició anterior de merge a main sota aquesta condició. La reconciliació de main dins la branca candidata és prèvia. No autoritza fusionar una implementació incompleta, desplegar, executar migracions reals, activar flags ni canviar a mode definitiu. Es mantenen IDPAG, titularitat/procedència dels diners, V5, motor compartit, Template.php i absència de moneder/saldos disponibles i consentiment addicional. Motiu: reunir els canvis amb el main actual i permetre la posterior validació funcional DEV per la responsable. Alternatives descartades: fusió immediata amb pendents o sobreescriptura dels nous circuits de facturació manual. Evidència i estat: [dossier UC071](../../documentacio/05-proves-i-evidencies/UC071-RECONCILIACIO-2026-12-21.md). **PENDENT de completitud funcional; no autoritza una fusió anticipada.**

**Seguiment tècnic 22/12 · DEC-INTRA-CANVI-INTEGRACIO-2221-2026-12-22-01:** conciliació del HEAD CUR010 de main `88f586b04f26`, preservant exclusió d'edicions, lease UC071, recuperació i IDPAG. L'owner fiscal impagat també comprova l'àmbit d'edició original sota el mateix ordre de locks. No és una nova regla funcional, ni una autorització de reobrir anul·lacions. Es preserven les plantilles originals de main, es renoven les empremtes del release UC071. [Evidència i NV](../../documentacio/05-proves-i-evidencies/UC071-RECONCILIACIO-2026-12-21.md). Pendent completitud fiscal; no fusió anticipada.

### 22/12/2026 · Evidència tècnica UC071 — adaptació UC004 (PR #2221)

No és una nova decisió fiscal ni un GO: es manté el criteri de rectificativa
quan hi ha factura prèvia i nova F1 amb el curs i les despeses acumulades
desglossats. La proposta del destí staged es deriva de la reserva i les
dades comercials verificades. La classificació fiscal de la línia de
despeses no es pressuposa: cal política fiscal aprovada explícitament,
compatible amb la família UC004 vigent; sense ella, REVIEW. Es mantenen
les portes d'emissió i rectificació (hard-503, TERMINAL_RELEASED=false).
No s'ha configurat cap política ni activat cap flag; no s'incorpora cap
consentiment addicional de l'alumne. Validació fiscal i DEV pendents.

### 22/12/2026 · Evidència tècnica UC071 — ajust comercial revisat

Es materialitza la petició persistent del modal V9 i el criteri
d'ajust justificat ja existent: tarifa acreditada, import final i
ajust es concilien i preserven separadament de les despeses
acumulades, sense canviar el règim fiscal o crear consentiment.
S'admet la línia antiga amb descompte intern només al document
d'origen, sota verificació de l'evidència fiscal canònica. No és
una nova decisió fiscal ni un GO; els emissors i controls OFF
es mantenen. [Evidència i límits #2221](../../documentacio/05-proves-i-evidencies/UC071-RECONCILIACIO-2026-12-21.md).

**Seguiment tècnic · DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01 / DEC-INTRA-CANVI-INTEGRACIO-2221-2026-12-22-01, 26/12:** perfils UC071 INTRA i SIF DEV restringits a alta/estat/diari/avisos, CHECK GRANTS, allocator i projector de diners separats, sense ampliar PRE/PROD. Conciliació amb el nou contracte d'àmbit de factures de main, mantenint separat l'àmbit de rectificativa/despeses signat. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-26-uc071-escriptors-fiscal.md). No s'apliquen permisos, flags, migracions ni desplegaments.

**Seguiment tècnic UC071 · 27/12:** conciliació #2221 amb productor i handoff fiscal multiàmbit natius de main; es manté el contracte de despeses separat i s'evita el prebloqueig del diari anterior al CAS. [Revisió i límits](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-uc071-reconciliacio-main.md). Sense nova decisió fiscal ni activació.


### 28/12/2026 · Gestió de diners · Confirmació i projecció WEB

Seguiment de la petició de Meriem de completar els traspassos a Consulta alumne. La confirmació directa i multiorigen deixava la projecció WEB per a una segona acció manual. Ara, només davant PROJECTION_PENDING acreditat pel SIF sobre la referència confirmada, la intranet demana una vegada la projecció al mateix propietari FAC044 amb el mateix actor i matrícules. No reenvia imports ni el testimoni de confirmació. Sense ACK exacte es manté la recuperació manual. Les consultes i fases fiscals no activen aquest pas. Sense canvis de flags. Proves de contracte PHP i de pantalla locals, DEV autenticat pendent.

### 28/12/2026 · Gestió de diners · Petició de devolució i decisió ajornada

Seguiment de la petició de Meriem sobre les accions V3. Consulta alumne passa matrícula WEB, referència, motiu, import i intenció a la ruta d’operador FAC044. El SIF distingeix RETURN_REQUESTED de DECIDE_LATER i conserva el valor anterior quan manca la intenció. Comprovació prèvia i confirmació separades, sense autorització de retorn ni acció bancària. La conservació continua exigint la reserva protegida. No es crea cap saldo nou. Proves locals Chromium i PHP. Cap flag activat. DEV autenticat pendent.

### 28/12/2026 · Gestió de diners · Verificació del repartiment

Seguiment de la petició de Meriem sobre Gestió de diners. El total conjunt no permetia detectar imports intercanviats. FAC044 exposa els imports per matrícula ja calculats a la proposta fiscal i monetària. La intranet valida les claus i la suma i presenta import i romanent per origen. Si hi ha imports introduïts discrepants no ofereix la confirmació. Es conserva la revisió per referència sense imports manuals i la validació del servidor. Proves Chromium locals amb el mateix total i imports invertits, PHP i SQLite. Cap canvi de flags ni moviment real. DEV pendent.

### 28/12/2026 · Gestió de diners · Origen i imports conjunts

Seguiment de la petició de Meriem de prioritzar els casos ordinaris i recuperar el disseny V3. El traspàs entrant mostra el romanent i permet triar el total amb la mateixa lectura de la llista, sense sumar inscripcions ni deduir titularitat. FAC044 conserva la decisió i es rebutja una previsualització directa amb import diferent. El formulari multiorigen adapta les files i suma únicament els imports introduïts. Chromium local i SQLite, sense activar flags ni executar moviments reals. DEV pendent.

### 28/12/2026 · Gestió de diners · Revisió visual i casos ordinaris

Per petició de Meriem, primer es comproven les accions ordinàries. En mòbil els camps buits de traspàs eren invisibles. Es delimiten els camps i el focus només a Gestió de diners, preservant el shell. Chromium local comprova import parcial, romanent, excés, total i canvi de sentit. La prova SQLite REGAL comprova les dues guardes FAC044 incloent walletMulti i usocInvoice, en lloc de pressuposar l’ordre antic. Sense canvis al motor ni als flags. DEV autenticat pendent.

### 28/12/2026 · Gestió de diners · Conservació protegida FAC044

Seguiment de la petició de Meriem de recuperar Gestió de diners en mode transitori. «Conservar els diners» només navegava a l’expedient. Ara permet conservar la reserva individual de baixa o anul·lació, amb acord i justificació, o autoritzar explícitament un retorn parcial per lots i conservar la resta. Es reutilitza FAC044 amb permisos, versió i relectura WEB i SIF. Es descarten el saldo genèric i l’execució bancària des de Consulta alumne. Cap flag activat. Proves locals de contracte PHP i Chromium. Pendent de sessió i validació DEV.

### 28/12/2026 · Gestió de diners · DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01

Implementació de l’encàrrec de Meriem sobre l’HTML Consulta-alumne-DEV-v3 (1).html. Es manté el shell de Consulta alumne. Targetes, columnes, dates, cinc accions principals i navegació a l’històric. El resum seleccionat de FAC044 serveix entrades i sortides brutes per traspàs del mateix diagnòstic conciliat. Queden sense acreditar si manquen. No es dedueixen del pagament WEB. Les altres inscripcions mostren només imports acreditats pel lector existent. El titular i el destí s’han de validar al servidor. El càlcul provisional del romanent lliure no substitueix ni l’aprovació ni el romanent fiscal. Es protegeix la referència de recuperació en canviar de sentit.

Proves locals en Chromium sense serveis ni diners a 1280, 768, 390 i 320 px. Proves de resum PHP (164) i contracte estàtic DEV (95). Sense canvi de flags, permisos ni desplegament. No verificat a DEV amb dades, captures o moviments reals. Continuen oberts els límits de factures compartides, USOC i compensacions de la continuació FAC044.

### 28/12/2026 · FAC044 · Continuació de DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01

Gestió de diners. Implementació de la petició de Meriem sobre traspassos històrics, sense canviar la titularitat. FAC044 V2/V3 pot corregir la F1 vigent dedicada d’un lot rebut per traspàs intern acreditat. Es conserva el rebut original i es revalida el moviment d’arribada, la matrícula, el document, el romanent i l’ACK de la projecció. Es rebutja extrapolar la línia del rebut antic a la nova factura. Cal una única línia amb relació ORIGIN i IDPAG de la matrícula actual. Es mantenen UC074/UC005 i el productor natiu F1.

Proves locals PHP WASM i SQLite de diari (247) i productor (74). Cap emissió ni desplegament. DEV pendent. No autoritza COMPENSATION_ALLOCATION, rectificacions conjuntes de diversos membres sobre el mateix original ni finançament USOC sense expedient natiu. Vegeu DEC-INTRA-FAC044-RECT-MULTIALUMNE-USOC-COMPENSACIONS-2026-12-27-01 i DEC-UC004-MULTILINIA-COMPENSACIO-NATIVA-2026-12-28-01.

### 28/12/2026 · FAC044 · Implementació parcial de DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01

Gestió de diners, abast sol·licitat per Meriem. Sense nou criteri fiscal. StudentWalletMultiOriginTransfer i PendingRefundRuntimeOwner accepten un conjunt signat íntegrament V3 amb originals independents. Per evitar una doble emissió, el conjunt reserva tots els originals en una transacció SIF i vincula cada fill al resum de la signatura conjunta. UC005 i InvoiceService conserven les seves transaccions. La represa exigeix la mateixa autorització vigent, els mateixos bloquejos i evidències natives. No hi ha rollback global d’emissions fiscals. READY requereix contrastar totes les F1 i el pla conjunt. L’operador ha de revisar de nou abans de moure diners. Es descarta tractar documents compartits per diversos fills com a originals independents.

Proves locals PHP WASM i SQLite de contractes i diari, 61 comprovacions del productor i 63 multiorigen. Sense activació, desplegament ni verificació de MySQL, HTTP, concurrència o aspecte a DEV. Continuen pendents les rectificatives conjuntes sobre un mateix original, compensacions històriques V3 i els tres circuits USOC de la decisió anterior. No tancat.

### 28/12/2026 · DEC-INTRA-FAC044-HISTORIC-USOC-V2-2026-12-28-01

Abast demanat per Meriem, completar Gestió de diners en mode transitori. Increment de DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01. StudentWalletFamilyEvidence revalida el rebut STUDENT original de finançament USOC amb el mateix propietari especialitzat, model, IDPAG, quota i historial confirmat abans de vincular el romanent al lot entrant. No inferir titularitat del DNI ni imputar la factura d'entitat. StudentWalletMultiOriginTransfer valida a previsualització i confirmació el conjunt de F1 dedicades de destí PACK/GRUP d'un pare signat íntegrament V2, sense compartir rectificativa, classificació ni F1 entre fills. Es descarta ometre la comprovació de conjunt o executar emissió dins del commit monetari. Proves locals PHP WASM i SQLite (222 directa, 62 multiorigen, 13 UC086, 40 fiscal V2, 42 productor V3). Sense moviments reals, flags ni desplegament. DEV NV. Pendents reassignació entitat, F1 alumne per traspàs sense rebut, automatització quota des de rectificativa, V3 multiorigen i documents compartits. NO GO complet.

### 27/12/2026 · DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01

**ACORDADA (abast) per Meriem:** completar Gestió de diners i multiorigen/històric, mode transitori sense flags. [Implementació i límits](DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01.md): lots residuals diferents d'una arrel conciliada, orígens PACK/GRUP amb cens natiu idèntic, factura comuna V1 només amb línies directes independents, ACK conjunt i dependències de germans no afectats. SUPERADA PARCIALMENT la disjunció absoluta DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01. Sense nova regla fiscal ni activació. PHP WASM focal PASS; DEV/PRE/PROD NV; V3 coordinada i operacions USOC pendents, NO GO complet.


### 28/12/2026 · DEC-CUR010-INTRA-ECONOMIC-HMAC-2026-12-28-01

**ACORDADA per Meriem:** recuperar el coordinador CUR010 a INTRA i limitar PAY a operacions econòmiques i rebuts vinculats per HMAC. Supera la composició de #2466, elimina mirall i callbacks inversos; mateixa lease global MySQL, actors, propietaris i política econòmica. [Decisió i FTP](./DEC-CUR010-INTRA-ECONOMIC-HMAC-2026-12-28-01.md). Sense flags/DDL/simulació; QA física NV i NO GO.

### 28/12/2026 · DEC-UC004-MULTILINIA-ESPECIALISTES-2026-12-28-01

**Acordada (abast) per Meriem:** completar els quatre circuits en mode transitori, cap flag activat. [Implementació acotada i límits](DEC-UC004-MULTILINIA-ESPECIALISTES-2026-12-28-01.md): separació de línies E/propietari PACK-GRUP, membres tancats amb saldo zero i TPV USOC quota pròpia sobre F1 V7; conciliació de retorns M/E, però execució conjunta i compensació indirecta encara bloquejades. Proves locals PASS, MySQL/HTTP/DEV NV, alta V7 NO GO.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-V12-PANELS-LECTURA-2026-12-28-01

**Abast demanat per Meriem:** revisió incremental de la pantalla principal respecte a V12 i original. [Decisió tècnica i límits](DEC-INTRA-CONSULTA-ALUMNE-V12-PANELS-LECTURA-2026-12-28-01.md): panells estables, transport HMAC UC111, UC042 acotat, ancoratge, reintents i imports no acreditats. Sense flags nous/activats, migracions ni GO; proves físiques NV.

### 28/12/2026 · DEC-INTRA-MANUAL-UX-COBRAMENT-2026-12-28-01

**Abast demanat per Meriem:** cobrament independent integrat a la targeta i al resultat, etiquetes amb icona/color, detall modal de lectura, recuperació TPV separada d'un nou cobrament i diagnòstic de transferència INTRA/PAY. [Decisió i evidència](DEC-INTRA-MANUAL-UX-COBRAMENT-2026-12-28-01.md). Sense regla fiscal nova ni flags: reutilització d'UC106/consulta factura i terminal independent existent, cap iniciador genèric de TPV compartit. Sis suites Node i lint PHP WASM PASS; error operatiu DEV, MySQL/HTTP/Redsys i paritat visual física NV, NO GO nou.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-V12-CONTEXT-NOTES-2026-12-28-01

**Abast demanat per Meriem:** revisió incremental de la pantalla principal V12/original (AL-001/002/005). [Decisió tècnica i límits](DEC-INTRA-CONSULTA-ALUMNE-V12-CONTEXT-NOTES-2026-12-28-01.md): validació abans de muntar la fitxa, reconsulta independent de notes, no disponible/límit diferenciats, recuperació només lectura, timeout de lectures principals. Sense flags nous/activats, migracions ni GO; proves físiques NV.

### 28/12/2026 · DEC-UC004-MULTILINIA-RETORN-MIXT-2026-12-28-01

[Decisió i evidència](DEC-UC004-MULTILINIA-RETORN-MIXT-2026-12-28-01.md): retorn conjunt M/E, compensació indirecta aplicada i reservada, i PACK/GRUP històric/V7 de membres disjunts amb cens exacte. Proves focals PASS; no GO emissió ni compensació nativa V7; MySQL/HTTP/hosting NV, flags intactes.

### 28/12/2026 · DEC-INTRA-MANUAL-CORREU-TPV-2026-12-28-01

Meriem demana recuperar el disseny pactat del correu de factura, revisar els casos TPV, corregir la previsualització i el resultat i utilitzar la URL de factura segura PAY. [Decisió i evidència](DEC-INTRA-MANUAL-CORREU-TPV-2026-12-28-01.md). Nova plantilla versionada, comparació fiscal normalitzada amb declaració explícita de província absent, enllaç curt amb fragment signat per evitar logs, TPV independent sobre comanda o F1 existent i confirmació de saldo al SIF. Flags, ACL i esquema intactes; proves pures PASS, comprovació visual, DEV real i desplegament NV.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-DEV-VISUAL-2026-12-28-01

[Decisió i evidència real DEV](DEC-INTRA-CONSULTA-ALUMNE-DEV-VISUAL-2026-12-28-01.md): cercador, shell, fitxa i 11 registres verificats; notes llegides i editor cancel·lat; correcció del filtre avançat i estils; diagnòstic correlacionat UC111/UC042 (403/502 encara pendents de causa real). 21 suites Node, lint PHP WASM i prova de transport PASS; nova versió DEV NV. Mode transitori, cap flag ni ACL canviats.

### 28/12/2026 · DEC-INTRA-UC004-CORREU-UNIC-2026-12-28-01

**Acordada per Meriem:** [unificar correu fiscal UC004 i enllaç PAY; adaptar modalitats vinculades al disseny PrisMa](DEC-INTRA-UC004-CORREU-UNIC-2026-12-28-01.md). Supera parcialment la separació automàtica de la invitació i la plantilla v1 nova a DEC-INTRA-MANUAL-CORREU-TPV-2026-12-28-01. Versions antigues intactes, custòdia i saldo revalidats abans d'SMTP, còpia interna separada, cap flag, DDL ni canvi d'ACL. Proves locals PASS; MySQL/HTTP/SMTP/Redsys i DEV/PRE/PROD NV.

### 28/12/2026 · DEC-FAC044-ESSENTIAL-DEMO-2026-12-29

[Perímetre imprescindible i desplegament](DEC-FAC044-ESSENTIAL-DEMO-2026-12-29.md): fonts reals, diagnòstic d’incorporació, circuits ordinaris i proves locals; mode transitori sense activar flags, casos complexos ajornats i DEV no verificat.

### 28/12/2026 · DEC-FAC044-COURSE-OWNER-SOURCE-2026-12-28

[Decisió i operació](DEC-FAC044-COURSE-OWNER-SOURCE-2026-12-28.md): font independent de titularitat CURS a FAC-044, transport privat de peticions signades i revalidació. Sense activar flags ni certificar cobraments automàticament.

### 28/12/2026 · DEC-FAC044-COURSE-OWNER-SOURCE-2026-12-28 · complement emissió per lots

**ACORDADA expressament per Meriem**: completar productor d'acreditacions,
documents signats i peticions autoritzades, main transitori, sense activar
flags ni simulacions. Emissió separada sobre aprovacions reals de les dues
custòdies, cobertura revalidada, contracte signat existent i diagnòstic
FTP; no inferir titularitat o causa de retorn del cobrament. [Contracte i
estat](DEC-FAC044-COURSE-OWNER-SOURCE-2026-12-28.md). Fonts externes,
provisionament i proves reals pendents; no GO operatiu.


### 28/12/2026 · DEC-UC004-MULTILINIA-COMPENSACIO-NATIVA-2026-12-28-01

[Decisió i evidència](DEC-UC004-MULTILINIA-COMPENSACIO-NATIVA-2026-12-28-01.md): crèdit i compensació natius, reserva del lot aplicat amb orígens acreditats, lectura fiscal superposada de membres tancats; arrels actives superposades i propietaris no acreditats encara REVIEW. Cap flag ni GO; proves físiques NV.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-UC007-2026-12-28-02

[Continuació de #2497: frontera PDF i relacions fiscals](DEC-INTRA-CONSULTA-FACTURES-UC007-2026-12-28-02.md). Revalidació documental de la matrícula abans de UC080 i després del transport, relacions per línia rectificada i paginació de resultats visibles. Proves focals, SQLite i fixtures CLI PASS; HTTP/DEV/PRE/PROD NV. Cap flag ni canvi d'ACL.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-UC007-2026-12-28-01

[Consulta contextual UC007](DEC-INTRA-CONSULTA-FACTURES-UC007-2026-12-28-01.md): lectura independent de UC042, vinculació WEB exacta, ACL Factures i paginació de resultats visibles, PDF UC080 i cancel·lació del visor. Codi transitori; DEV/PRE/PROD i HTTP físic NV, sense canviar flags ni propietaris.

### 28/12/2026 · DEC-INTRA-MANUAL-PARITAT-2026-12-28-01

[Revisió funcional i visual de factura manual](DEC-INTRA-MANUAL-PARITAT-2026-12-28-01.md) segons la instrucció de Meriem: cerca exacta de F1 independent i saldo verificat abans del TPV, recuperació original, cerca històrica explícita, revisió/correu separats i resultat fiscal acreditat. Codi candidat, proves focals PASS; no es declara disponible la UI de transferència posterior independent ni validat el hosting, cap flag, DDL ni ACL nou.

### 28/12/2026 · DEC-UC004-MULTILINIA-ARRELS-ACTIVES-2026-12-28-01

[Decisió i evidència](DEC-UC004-MULTILINIA-ARRELS-ACTIVES-2026-12-28-01.md): conciliació de porcions actives PACK/GRUP amb materialització completa, projecció agregada, UC086 a F1 ordinària i reserves històriques amb cessió explícita; ambigüitats en REVIEW, devolucions subjectes a UC028. Sense flags ni GO.

### 28/12/2026 · DEC-INTRA-MANUAL-TRANSFERENCIA-POSTERIOR-2026-12-28-01

[Transferència posterior independent i prova de correu](DEC-INTRA-MANUAL-TRANSFERENCIA-POSTERIOR-2026-12-28-01.md): modal contextual amb transferència rebuda parcial/total, comprovació i confirmació humana, CHARGE/assignació sobre la F1 original i auditoria UC086 atòmica, recuperació i tancament durable; ACL i gates vigents sense canvis, cap DDL. 25 Node + 4 PHP no BD PASS, HTTP/MySQL/hosting NV, NO GO operatiu.

### 28/12/2026 · DEC-INTRA-MANUAL-REVISIO-PREDEV-2026-12-28-01

[Revisió prèvia a DEV](DEC-INTRA-MANUAL-REVISIO-PREDEV-2026-12-28-01.md): proposta i correu fiscal exactes sense renovació silenciosa, tancament durable de comanda independent sense efectes verificats, resultat TPV i saldo posterior revalidats. Codi candidat, QA focal sense BD; HTTP/MySQL/SMTP/Redsys/visual i desplegament NV. Mode transitori, cap flag, ACL, DDL ni GO.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-DEV-ACL-2026-12-28-01

**Acord exprés de Meriem:** [reutilitzar l'ACL real de Consulta alumne sense llistes de rols paralleles](DEC-INTRA-CONSULTA-ALUMNE-DEV-ACL-2026-12-28-01.md). Supera parcialment la font FULL dels panells V12: PAY revalida lectura actual a usuaris/apartats després d'HMAC; sense escriptura, flags o secrets nous. 403 reproduït; 502 encara pendent causa exacta de hosting. Altres consumidors SIF mantenen política; UI i proves locals corregides, desplegament nou NV.

### 28/12/2026 · DEC-UC004-MULTILINIA-DESTINS-HISTORICS-2026-12-28-01

[Decisió i evidència](DEC-UC004-MULTILINIA-DESTINS-HISTORICS-2026-12-28-01.md): UC086 amb destí F1 no natiu de diverses matrícules, net directe i especialistes PACK/GRUP amb vinculació completa; ajust històric acreditat per rebut/lot i cas UC028. Límits explícits USOC, línies lliures, rectificacions i arrels pendents no conciliades. QA física NV i cap flag activat.


### 28/12/2026 · DEC-CUR010-DIALEGS-I-DIAGNOSTIC-2026-12-28-01

**ACORDADA per Meriem:** millor ressaltat sense contorn discontinu, conservar i millorar resum, impacte i confirmació de desament en modal. [Decisió i evidència](./DEC-CUR010-DIALEGS-I-DIAGNOSTIC-2026-12-28-01.md). Diagnòstic segur correlacionat, comprovació d'admissió existent abans d'efectes, càrrega diferida i diferenciació dels canvis no executats. Contractes locals PASS; causa concreta dels 503 i operació real encara NV, no flags ni simulació.


### 28/12/2026 · DEC-CUR010-ESPAI-OPERATIU-2026-12-28-01

[Implementació i límits](./DEC-CUR010-ESPAI-OPERATIU-2026-12-28-01.md): mantenir el disseny aprovat, recompte, consulta independent, impacte i resum, separar desament ordinari i admissió específica, recuperar referències originals a la pestanya i conservar ACL/leases. Proves de contracte locals; navegador/DEV i qualificació física dels escriptors NV. Cap flag, DDL, simulació ni desplegament.

### 28/12/2026 · Seguiment tècnic DEC-CUR010-INTRA-ECONOMIC-HMAC-2026-12-28-01

Meriem demana corregir HTTP 503 sense flags ni simulacions. [Evidència i desplegament](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-cur010-correccio-503.md): ACTIU/PENDENT no exigeix una columna d'admissió d'anul·lació absent acreditada, però exigeix lease global i ingress SIF, marker buit si existeix; ANUL·LAT i reobertura mantenen proteccions. Comunicació diferida, conflicte d'arrel original 409. Contractes locals PASS, causa exacta de l'error real i DEV NV. No nova política econòmica, cap flag activat.

### 28/12/2026 · DEC-UC004-MULTILINIA-RECTIFICADES-USOC-2026-12-28-01

[Decisió i evidència](DEC-UC004-MULTILINIA-RECTIFICADES-USOC-2026-12-28-01.md): ampliació UC086 a F1 agrupada rectificada per membre, net workspace signat, particions especialistes i quota USOC alumne aprovada; lectura UC028 mixta multiorigen amb prova completa. Entitat USOC, línies lliures positives no natives i arrels/retorns sense prova suficient pendents. QA local i DEV NV, cap flag activat.


### 28/12/2026 · DEC-UC004-MULTILINIA-TITULARS-INDEPENDENTS-2026-12-28-01

[Decisió i evidència](DEC-UC004-MULTILINIA-TITULARS-INDEPENDENTS-2026-12-28-01.md): propietari independent UC086 de la quota USOC de l'entitat i de línies lliures positives no natives, aprovació UC029 i journal d'atribució, conciliació de terminals històrics de línia única amb titularitat acreditada. Caixa vs compensació separades, devolució indirecta i ajustos sense prova encara pendents. Candidat DEV transitori, proves locals, QA real NV, cap flag activat.


### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-DEV-READ-DB-2026-12-28-01

[Diagnòstic i correcció de lectura DEV](DEC-INTRA-CONSULTA-ALUMNE-DEV-READ-DB-2026-12-28-01.md): refs UC111/UC042 502 correlacionats amb 503 a PAY; deslligar només els lectors signats de la qualificació dels escriptors, sessió MySQL no persistent i només lectura verificades, ACL actual sense rols nous. Lint i contractes sense BD PASS; acceptació MySQL/HTTP DEV pendent. Cap flag ni canvi d'escriptors.


### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-DEV-PANEL-STATUS-2026-12-28-01

[Verificació visual posterior a #2519 i correcció dels estats de lectura](DEC-INTRA-CONSULTA-ALUMNE-DEV-PANEL-STATUS-2026-12-28-01.md): fitxa real autoritzada 11 registres, UC111/UC042 HTTP 502 reproduïts amb refs noves b9ec05fca9e28b9d/cfad6e120ea1ae6d; motiu PAY pendent log. UI advertència diferenciada, missatges específics 401/403/409/503 i reintent contextual només quan correspon. Cap canvi de permisos/flags. Proves de contracte PASS, nova candidata no desplegada.

### 28/12/2026 · DEC-INTRA-MANUAL-COBRAMENT-UX-2026-12-28-01

[UX, condicions de cobrament i invitació OTP](DEC-INTRA-MANUAL-COBRAMENT-UX-2026-12-28-01.md): quatre opcions principals coherents; detall de matrícula sense imports duplicats; import positiu i quadratura de la transferència independent; invitació OTP original PAY per CURS elegible; registre TPV amb evidència original i anti-duplicació. Lectura DEV separada dels writers i ref PAY visible; causa exacta de 503 pendent de log PAY i prova MySQL/HTTP. Cap flag ni migració canviat.


### 28/12/2026 · DEC-UC004-MULTILINIA-RETORNS-INDIRECTES-2026-12-28-01

[Retorns indirectes, rectificatives i reserves](DEC-UC004-MULTILINIA-RETORNS-INDIRECTES-2026-12-28-01.md): propietari separat de la caixa i de les aplicacions de crèdit USOC; expedient de retorn per línia lliure no nativa després de correcció signada; debit històric CREDIT_CREATE agrupat acreditat i verificació reforçada de reserva mixta nativa. 19 contractes i 22 proves SQLite independents PASS; límits multiorigen i ajustos sense prova documentats; MySQL/HTTP/Sodium NV, cap flag activat.

### 28/12/2026 · DEC-CUR010-PENDENT-AVIS-SECRETARIA-2026-12-28-01

**ACORDADA expressament per Meriem («1. FEM-HO»):** si no hi ha tutor elegible en passar realment a PENDENT, enviar només un avís al resguard de Secretaria; amb tutor es mantenen els dos sobres originals, no un tercer. [Decisió](./DEC-CUR010-PENDENT-AVIS-SECRETARIA-2026-12-28-01.md). SUPERADA PARCIALMENT la regla original de 15/12 només en aquest supòsit. Selecció en memòria, postcommit, DEV QA, cap ACK tutor ni avís alumne, cap flag. Contractes locals PASS, SMTP/MySQL/desplegament NV.

### 28/12/2026 · DEC-CUR010-ADMISSIO-TAULA-AUXILIAR-2026-12-28-01

**ACORDADA per Meriem:** substituir la columna `curs.CUR010_ADMISSION_REQUEST` per la taula auxiliar WEB `intra_cur010_edition_admission`; SUPERADA PARCIALMENT la ubicació física anterior, no els locks, els owners, HMAC, l'ACL ni el root SIF. [Decisió i verificació](./DEC-CUR010-ADMISSIO-TAULA-AUXILIAR-2026-12-28-01.md). Codi i contractes locals PASS; DDL, concurrència real, hosting i desplegament NV. Mode transitori, cap flag ni simulació operativa.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01

[Consulta alumne V12 · icones i disponibilitat individual](DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01.md): acord explícit; retirar targeta inferior UC042, recuperar SVG del prototip ampliats i consultar saldo acreditat per inscripció; reserva separada; no flags ni ACL nous. Proves locals PASS; DEV/visual/HTTP NV.

### 28/12/2026 · DEC-UC004-MULTILINIA-TPV-RETORNS-TRANSFERENCIES-2026-12-28-01

[Retorn TPV indirecte, titularitats i conciliació històrica](DEC-UC004-MULTILINIA-TPV-RETORNS-TRANSFERENCIES-2026-12-28-01.md): Retorn TPV indirecte amb origen Redsys acreditat, reserves de línies lliures de titularitats diferents amb dret provat, conciliació de dèbit/crèdit de transferències històriques i partició exacta PACK/GRUP. Terminals heterogenis i casos sense evidència inequívoca en revisió; MySQL/HTTP/TPV reals NV, cap flag.

### 28/12/2026 · DEC-INTRA-FAC036-DISSENY-2026-12-28-01

[Factura manual · resum lateral, verificació mixta, editor comú i correu/resultat A](DEC-INTRA-FAC036-DISSENY-2026-12-28-01.md). Aprovació explícita Meriem; versions de correu noves amb compatibilitat antiga, validació fiscal intacta. Proves locals sense BD; DEV pendent. Sense flags ni migració.

### 28/12/2026 · DEC-INTRA-FAC036-VISOR-TPV-CORREU-2026-12-28-01

[Factura manual · visor PDF i TPV extern v9](DEC-INTRA-FAC036-VISOR-TPV-CORREU-2026-12-28-01.md). Acord Meriem, consulta DEV read-only sota ACL de factura manual, PDF immutable verificat, CSP blob limitada, nova plantilla amb recuperació v6 intacta; diagnòstic ADMISSION, sense flags ni SQL. Node 12/12 i PHP WASM PASS; QA física i desplegament NV.


### 28/12/2026 · DEC-INTRA-FAC036-TPV-EXTERN-ESPECIALISTES-2026-12-28-01

[Conciliació TPV extern especialitzada amb F1 existent](DEC-INTRA-FAC036-TPV-EXTERN-ESPECIALISTES-2026-12-28-01.md): propietari privat de rebut i repartiment acreditat per pagador; PACK/GRUP, USOC entitat, REGAL i UC004 natiu; reserva d'àlies i recuperació postcommit. Migració additiva 000098, cap flag activat. No GO: primera emissió especialitzada sense cobertura, quota alumne USOC fora d'UC004 natiu, grafs multireceptor i QA MySQL/HTTP DEV pendents.

### 28/12/2026 · Seguiment de DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01 i DEC-INTRA-CONSULTA-ALUMNE-DEV-READ-DB-2026-12-28-01

[Auditoria conjunta Consulta alumne](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-consulta-alumne-v12-revisio-conjunta.md): aplicació dels acords vigents; doble ACL real per al context de factures i disponibilitat individual FAC044, imports pendents de retorn/decisió, diagnòstic acotat i versió coordinada dels assets. Cap nova decisió fiscal ni ampliació de permisos, flags, migracions o escriptures. Codi candidat, proves locals PASS; DEV sessió caducada, HTTP i visual NV; deute individual i acreditació dels lots pendents de font/prova transversal.

### 28/12/2026 · DEC-UC004-MULTILINIA-RETORN-CONJUNT-APLICACIONS-2026-12-28-01

[Retorn conjunt USOC, matrícula, línies lliures i aplicacions múltiples](DEC-UC004-MULTILINIA-RETORN-CONJUNT-APLICACIONS-2026-12-28-01.md): coordinació FAC044 d'un rebut físic amb titularitats i reserves separades; journal v3, selectors d'aplicació signats, reconciliació per expedient i continuïtat WEB. Sense migració, desplegament ni flags. Acceptació MySQL/HTTP/TPV pendent.

### 28/12/2026 · DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01

[Auditoria transversal SMTP INTRANET](./DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01.md): acordada per Meriem, MailConfig i perfils PAY compatibles amb Workspace relay i Comvive, QA restringida dels propietaris UC071/CUR010, contingència de migració vençuda retirada. Cap flag, ACL, DDL ni desplegament; SMTP/recepció d'entorn NV.

### 28/12/2026 · Seguiment de DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01

[Imports pendents i diners en altres inscripcions](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-consulta-alumne-v12-saldos.md). Aplicació dels acords V12: preu pendent WEB informat amb font diferenciada de deute fiscal; contrast directe de rebuts i prova nativa de l'obligació quan FAC044 l'acredita; indicador d'altres orígens verificats sense sumar-los. Lectures acotades i ACL real, cap nou flag, migració o mutació de negoci. No s'infereix titularitat, disponibilitat ni fiscalitat de la projecció WEB. Proves locals de contracte PASS; MySQL/HTTP i verificació visual DEV pendents.

### 28/12/2026 · DEC-UC004-MULTILINIA-RESERVES-CONJUNTES-2026-12-28-01

[Fusió de reserves signades de diferents expedients de matrícula](DEC-UC004-MULTILINIA-RESERVES-CONJUNTES-2026-12-28-01.md): acord explícit de Meriem; mateix REFUND/registre i PREPARE, liquidació per expedient amb autorització i lots propis, selectors signats i importadors HTTP/CLI compartits. Migració 999010 pendent d'aplicar. Proves locals parcials; MySQL/HTTP/TPV i signatura real pendents. Mode transitori, cap flag activat, cap desplegament.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-EXTERN-PRIMERA-EMISSIO-2026-12-28-01

[Primera emissió de TPV extern especialitzat](DEC-INTRA-FAC036-TPV-EXTERN-PRIMERA-EMISSIO-2026-12-28-01.md): propietaris natius PACK/GRUP/USOC/REGAL, quota alumne separada, prova i custòdia 000098; diagnòstic de rebuts multifiscals i incompatibles, sense executor multifiscal. Mode transitori, cap flag ni migració nova, QA MySQL/HTTP DEV pendent.

### 28/12/2026 · DEC-UC004-MULTILINIA-EMISSOR-EXTERN-2026-12-28-01

[Emissor independent de selectors signats UC028](DEC-UC004-MULTILINIA-EMISSOR-EXTERN-2026-12-28-01.md): acord explícit de Meriem, continuació #2538/#2541; productor CLI extern amb manifest revisat, selectors exactes, digest, signatura Ed25519 i custòdia privada, verificador compartit. Cap nova clau, migració, flag ni desplegament. Proves de format i Ed25519 natiu sobre missatge PHP; emissió real, Sodium/FS natius i autoritats externes pendents de QA.

### 28/12/2026 · DEC-CUR010-CONCURRENCIA-PHP-2026-12-28-01

[Concurrència PHP centralitzada CUR010](DEC-CUR010-CONCURRENCIA-PHP-2026-12-28-01.md): acord Meriem; barrera auxiliar reutilitzada per INTRA, UC107 i ingress PAY. Parcial: es conserva readiness físic fins a qualificar tots els escriptors concurrents, MySQL i recuperació. Cap DDL, flag, desplegament ni simulació operativa.

### 28/12/2026 · DEC-INTRA-FAC044-PROCEDENCIA-HISTORICA-LECTURA-2026-12-28-01

[Consulta alumne, procedència històrica i disponibilitat operativa](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-consulta-alumne-procedencia-historica.md). Separació entre procedència acreditada per proves natives persistides i disponibilitat operativa de traspàs; propietaris mixtos de reserva, lectura d'arribades UC071/CANCEL amb terminal completat, protecció familiar i restricció explícita. Sense flags ni ACL nous, ni migració, ni proves DEV físiques. Ambigüitat, titularitat o partició no provada roman en revisió.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-EXTERN-MULTIFISCAL-2026-12-28-01

[Primera emissió multifiscal TPV extern i correu PACK/GRUP](DEC-INTRA-FAC036-TPV-EXTERN-MULTIFISCAL-2026-12-28-01.md): acord Meriem; excepció històrica privada amb graf acreditat, un CHARGE i diverses F1, cua de correus v6 i diagnòstic d’assignacions incompatibles. Correcció econòmica de moviments erronis i QA DEV pendents; cap flag, DDL ni desplegament.

### 28/12/2026 · DEC-CUR010-CONCURRENCIA-FAMILIA-2026-12-28-01

[Continuació de la concurrència PHP CUR010](DEC-CUR010-CONCURRENCIA-FAMILIA-2026-12-28-01.md): acord Meriem; marcadors de la família comercial i escriptor acadèmic especialista sota lease, identitat directa amb mutex canònic. Parcial: no retirar readiness físic fins a qualificar els call sites legacy i prova MySQL. Cap canvi de fiscalitat, flags, DDL, desplegament o simulació operativa.

[TPV extern multifiscal amb cobertura parcial i accés privat](DEC-INTRA-FAC036-TPV-EXTERN-COBERTURA-PARCIAL-2026-12-28-01.md): acord Meriem; conciliació d’F1 prèvies, emissió només del descobert PACK/GRUP, recuperació additiva d’assignacions absents, handoff FAC-036 DEV. Regularització de moviments erronis i diferents IDPAG/propietaris pendents; QA DEV NV; cap flag/DDL ni desplegament.

### 28/12/2026 · DEC-CUR010-CATALEG-LEGACY-INTRA-2026-12-28-01

[Qualificació del catàleg legacy INTRA](DEC-CUR010-CATALEG-LEGACY-INTRA-2026-12-28-01.md): acord Meriem; 48 sentències catalogades + una inline + una línia de depuració; 19 camins legacy amb mutex per edició i 30 reservats al propietari canònic; modificacions de metadades acotades i lease previ al parell de taules. Sense DDL, flag, simulació operativa o desplegament. Readiness físic no retirat: escriptors d'altres canals i prova real pendents.

[TPV extern dins l’assistent i correcció migrada](DEC-INTRA-FAC036-TPV-EXTERN-ASSISTENT-REGULARITZACIO-2026-12-28-01.md): acord Meriem; doble autenticació i ACL/CSRF existents, proposta/confirmació/recuperació integrada, correcció acotada del punter materialitzat migrat amb abans/després auditat i lot immutable. Multifamília, consums i QA DEV pendents; cap flag/DDL ni desplegament.

### 28/12/2026 · DEC-CUR010-ESCRIPTORS-EXTERNS-PDO-2026-12-28-01

[Concurrència PHP dels escriptors externs PDO](DEC-CUR010-ESCRIPTORS-EXTERNS-PDO-2026-12-28-01.md): acord Meriem; UC020b, UC116, validació USOC i dos projectors de descomptes sota lease d'edició DEV; miralls PAY i manifest. Lint/contracte pur PASS; cobertura externa i MySQL pendents; readiness físic mantingut. Cap flag, DDL, simulació ni desplegament.

### 28/12/2026 · DEC-UC004-MULTILINIA-ALTA-INICIAL-2026-12-28-01
[Alta inicial V7, vinculació comercial i projecció](DEC-UC004-MULTILINIA-ALTA-INICIAL-2026-12-28-01.md): propietari qualificat vinculat a lease i UC069/ALTA, PACK/GRUP i quota pròpia USOC, ACK/reintent WEB independent del link. Implementació parcial; GRUP amb descompte addicional i scopes heterogenis pendents. Proves locals PASS; QA MySQL/HTTP/hosting NV, flags intactes.

### 28/12/2026 · DEC-INTRA-FAC044-COMP-ACCOUNTING-MEMBER-2026-12-28-01

**Acordada (abast) per Meriem:** completar compensacions indirectes i acreditació comptable per membre, mode transitori sense flags. [Decisió i límits](DEC-INTRA-FAC044-COMP-ACCOUNTING-MEMBER-2026-12-28-01.md): lectura contextual amb cadena UC029 i destí exacte, cobertura comptable V2 PACK/GRUP per membre, draft privat, manifest PAY completat. PHP WASM i SQLite focal PASS; QA física NV; sense permisos, DDL, flags, desplegament ni dades reals canviades. REVIEW si falta evidència real.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-EXTERN-ENTRE-EXPEDIENTS-2026-12-28-01

[Repartiment TPV extern entre expedients i regularització vectorial](DEC-INTRA-FAC036-TPV-EXTERN-ENTRE-EXPEDIENTS-2026-12-28-01.md): PACK/GRUP amb UC088 acreditat, una CHARGE, cobertura fiscal i projecció per família; regularització de lots directes migrats ordinaris acreditats amb auditoria. Parcial: CURS/USOC/REGAL/V7 mixtos i arrels consumides pendents; QA MySQL/HTTP i desplegament NV. Cap DDL, flag ni canvi de configuració.

### 28/12/2026 · DEC-CUR010-PROJECCIONS-EDICIO-2026-12-28-01

[Mutex d’edició als projectors PAY](DEC-CUR010-PROJECCIONS-EDICIO-2026-12-28-01.md): continuació de l’acord Meriem; frontera comuna de projecció/settlement, UC023 i confirmació de condicions econòmiques sota el mateix lease CUR010. Identitat física i roster revalidats; proves pures PASS, QA física NV. No flags, DDL, simulacions o desplegament. Readiness físic conservat.

### 28/12/2026 · DEC-UC004-MULTILINIA-FAMILIES-2026-12-28-01
[Preus originals i arrels comercials V7](DEC-UC004-MULTILINIA-FAMILIES-2026-12-28-01.md): acord d'abast Meriem; vinculació per membre, arrels disjuntes acreditades, preu GRUP UC091 i pendent efectiu, comprovació de cobraments històrics. Particions heterogènies sobreposades, USOC combinat, quote/atribució absent i contracte bancari opcional pendents. Proves pures locals PASS, QA DEV NV; cap flag/DDL/desplegament.


### 28/12/2026 · DEC-INTRA-FAC044-CREDIT-CROSS-IDPAG-2026-12-28-01

[Acreditació de crèdit llegat i rebuts comptables multi-IDPAG](DEC-INTRA-FAC044-CREDIT-CROSS-IDPAG-2026-12-28-01.md): acord d'abast Meriem; productor natiu i acreditació Ed25519 independent amb domini propi, cadena monetària i custòdia; cobertura V3 completa i aprovacions per membre/IDPAG, lease de totes les famílies, CLI drafts privats. Proves locals focalitzades PASS; Sodium positiu/QA MySQL/HTTP/hosting NV; no s'activen flags ni es creen aprovacions reals.

### 28/12/2026 · DEC-CUR010-ESCRIPTORS-INDEPENDENTS-2026-12-28-01

[UC047, REGAL i escriptors independents sota lease PHP](DEC-CUR010-ESCRIPTORS-INDEPENDENTS-2026-12-28-01.md): abast Meriem; resum versionat i recuperacions, dret consumit UC018, pagament directe REGAL, marcatge FINAL i reclamació, manifest PAY. Proves locals PASS; QA física NV i NO GO per retirar triggers/rutines, sense flags ni desplegament.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-EXTERN-V7-CONJUNT-2026-12-28-01

[Custòdia TPV externa conjunta V7 i preservació de parts consumides](DEC-INTRA-FAC036-TPV-EXTERN-V7-CONJUNT-2026-12-28-01.md): una CHARGE, PACK/GRUP, membres V7 CURS/USOC, F1 especialistes REGAL/USOC entitat existents i correcció de les parts lliures d'un rebut amb parts consumides intactes. Parcial per a primera emissió especialista conjunta o canvi de destí consumit; QA física pendent, cap flag ni DDL.

### 28/12/2026 · DEC-UC004-MULTILINIA-COORDINACIO-2026-12-28-01

[Coordinació de particions, USOC V7 i banc UC091](DEC-UC004-MULTILINIA-COORDINACIO-2026-12-28-01.md): acord d'abast Meriem; projector comú del component fiscal, una quota finançada amb altres membres, contracte bancari original/efectiu verificat i conciliació només amb proves durables. 354 proves locals PASS; MySQL/HTTP/Redsys/hosting i proves històriques reals NV, cap flag ni desplegament.

### 28/12/2026 · DEC-INTRA-FAC036-DEMO-2026-12-29-01

[Recorreguts imprescindibles de Factura manual](DEC-INTRA-FAC036-DEMO-2026-12-29-01.md): proposta pendent dins l’assistent, previsualització DEV read-only autoritzada, imports i diagnòstics correlacionats; terminals i flags intactes. 29 Node i 74 PHP locals sense errors; MySQL/HTTP/Redsys/SMTP DEV NV i NO GO operatiu. Cap migració nova; multifiscal excepcional i fons consumits ajornats.

### 28/12/2026 · DEC-INTRA-FAC044-PARITAT-V53-2026-12-28

[Paritat V5.3 i controls de tramitació](DEC-INTRA-FAC044-PARITAT-V53-2026-12-28.md): cerca a tota amplada, peu del modal, formulari complet, consulta contextual de factura i accés al propietari de traspàs. Proves de codi locals; prova visual Chromium i DEV pendents; mode transitori sense flags ni moviments.

### 28/12/2026 · DEC-CUR010-PHP-RETIRADA-SQL-2026-12-28-01

[Readiness PHP i retirada SQL CUR010](DEC-CUR010-PHP-RETIRADA-SQL-2026-12-28-01.md): acord d'abast Meriem; HMAC amb prova privada real, checks de schema PHP, WEB/checkout shared writer, pares UC107/TALLER i GRUP; candidats de taules sense rutines i retirada exacta de 17 objectes. Sense flags ni DDL/desplegament; no GO operatiu amb SQL extern/portals/crons no qualificats. Cap evidència operativa fabricada.

### 28/12/2026 · DEC-INTRA-FAC036-DEMO-UX-2026-12-28-01

[Revisió final de l'assistent FAC-036](DEC-INTRA-FAC036-DEMO-UX-2026-12-28-01.md): tria del cobrament segons el context real, capçalera de compra, imports desconeguts no presentats com a zero, estats de factura en català, aclariment del circuit independent i recuperació agrupada amb diagnòstics. 29/29 Node i lint PHP WASM PASS; navegador i DEV NV. Sense flags ni DDL; conserva els terminals i les condicions d'autorització.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-V12-MINI-ACL-2026-12-28-01

[Restauració de mini icones i ACL del saldo](DEC-INTRA-CONSULTA-ALUMNE-V12-MINI-ACL-2026-12-28-01.md): acord Meriem; SUPERA PARCIALMENT DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01 pel que fa a les mides. Paleta i mides exactes de l'HTML acordat; fletxa centrada, acció DNI/correu a Editar amb permisos existents, ACL PAY amb una única ruta FAC044 antiga/nova i lectura individual sense propagar 403. Proves Node/PHP WASM PASS; Chromium/DEV/MySQL NV. Cap flag ni dades modificats.

## 2026-12-28 · DEC-UC004-DEMO-TPV-PARCIAL-2026-12-28-01 — Tram parcial i consulta de factura

**Derivació d'abast exprés de Meriem:** completar la demo UC004 sense flags ni simulacions. Import parcial exacte, imputació ordenada i una F1 original, prova signada i ACK per renovar el token, botó de saldo pendent i URL canònica, alineació monetària en el disseny vigent. 18 Node + PHP pur PASS; hosting NV; PACK multiedició i supòsits ajornats preservats. [Decisió](DEC-UC004-DEMO-TPV-PARCIAL-2026-12-28-01.md) · [Runbook](../../documentacio/07-operacio-i-desplegaments/UC004-DEMO-DEV-2026-12-29.md). NO GO fins proves reals.

### 28/12/2026 · DEC-FAC044-SIMPLIFICACIO-CIRCUIT-2026-12-28-01

**Acord d’abast Meriem:** distingir cobrament i titularitat, simplificar els circuits ordinaris a WEB/PAY/INTRA. [Decisió i límits](DEC-FAC044-SIMPLIFICACIO-CIRCUIT-2026-12-28-01.md): mateixa cua automàtica, classificació privada de registres de titularitat vigents, signatura REQUEST de reducció UC090 amb aprovació nativa real sense esborrany intermedi, diagnòstic de l’última incorporació a INTRA. Sense canvi de política de reserva, flags, DDL, moviment o nou servei. Node PASS; PHP i DEV físic NV, les 15 proves independents i motius reals pendents.

### 28/12/2026 · DEC-INTRA-FAC036-DEV-FUNDS-CORREU-2026-12-28-01

[Acord Meriem i correcció FAC-036/FAC-004](DEC-INTRA-FAC036-DEV-FUNDS-CORREU-2026-12-28-01.md): errno 1271 a les vistes SIF, unificació visual del TPV, mostra del correu canònic inert, resultat i PDF, diagnòstic OTP correlacionat. Migració 999004 només vistes. Mode transitori, cap flag ni dada econòmica modificats, validació física DEV pendent.


### 28/12/2026 · DEC-UC004-UX-GRUP-PREVISUALITZACIO-2026-12-28-01

[Acord Meriem, formulari vertical, preu GRUP original i revisió separada](DEC-UC004-UX-GRUP-PREVISUALITZACIO-2026-12-28-01.md): PDF de mostra compartit amb factura manual, missatge canònic inert amb CSS local, tarifa original UC091 verificada i import net invariant; diagnòstic de preflight sense relaxar gates. 20 Node i 33 comprovacions PHP V7 PASS; lint i contracte PDF PASS; DEV/visual/SMTP/TPV NV. Sense flags ni DDL.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-V12-COMPACT-BADGES-2026-12-28-01

[Indicadors econòmics compactes, com a la maqueta](DEC-INTRA-CONSULTA-ALUMNE-V12-COMPACT-BADGES-2026-12-28-01.md): acord Meriem; SUPERA PARCIALMENT DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01 en la presentació d'avisos genèrics. Una línia, imports positius, fonts/motius als detalls i ajudes accessibles; incidència no duplicada, reserves diferenciades, origen independent acreditat. Cap canvi d'autoritat, càlcul, flag ni permís. Proves Node/PHP lint PASS; visual i DEV NV.

### 28/12/2026 · DEC-CUR010-PARITAT-D-RECUPERACIO-2026-12-28-01

[Aprovació de Meriem i implementació](./DEC-CUR010-PARITAT-D-RECUPERACIO-2026-12-28-01.md): excloure D de l'impacte segons cens original, impacte només al resum d'anul·lació, recuperació manual només Developer i diagnòstic PHP real sense cron. No es concedeix admissió sense acreditació ni es canvien flags. DEV real NV.


### 28/12/2026 · DEC-FAC044-TPV-ORIGINAL-SENSE-TITULARITAT-2026-12-28-01

**Acord exprés Meriem:** retorn al rebut original WEB o factura manual TPV nativa sense acreditar el titular nominal. [Decisió, límits i operació](./DEC-FAC044-TPV-ORIGINAL-SENSE-TITULARITAT-2026-12-28-01.md). SUPERADA PARCIALMENT la regla anterior de reserva amb titularitat per aquest cas. V3 REQUEST independent, abast original verificat PAY, liquidació UC028 al mateix instrument, no transferència ni lliure disposició; no crear falsos certificats. 10 comprovacions Node i dos checks JS, PHP/MySQL/DEV NV; cap flag, cap DDL, cap moviment. Pendents els motius reals dels 15 i els circuits fora d'abast.

### 28/12/2026 · DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01

[Acord exprés de Meriem](DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01.md): ajornar la prova documental de concurrència per poder provar anul·lacions DEV, preservar l’esquema, leases efectius, marcador i controls de negoci. No és una acreditació fictícia. SUPERADA PARCIALMENT la condició d’admissió de les decisions CUR010 PHP retirada SQL i paritat D; cap flag/cron/DDL, QA real i acreditació operativa NV.

### 28/12/2026 · DEC-UC004-WEB-SNAPSHOT-42000-2026-12-28-01

[Correcció UC004 de lectura WEB i diagnòstic 503](./DEC-UC004-WEB-SNAPSHOT-42000-2026-12-28-01.md): refs DEV 42000 reals, errno desconegut. Snapshot PHP RR READ ONLY en UC004 DEV, lector bancari i evidència intactes; diagnòstic de fase/errno sense dades personals. 45 PHP lector, 35 PHP V7, 20 Node i lint PASS; MySQL/HTTP/FTP DEV NV. Sense flags ni DDL.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-PARITAT-MAQUETA-2026-12-28-01

[Paritat visual de Consulta alumne i Consulta informació amb la maqueta de Meriem](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-MAQUETA-2026-12-28-01.md): llistat compacte, quatre pestanyes, disseny i imports reals amb procedència; complementa DEC-INTRA-CONSULTA-ALUMNE-V12-COMPACT-BADGES-2026-12-28-01. Sense canviar la lògica econòmica, ACL, mode transitori o flags. Node 25/25 i lint PHP; acceptació visual i HTTP DEV pendents.

### 28/12/2026 · DEC-FAC044-RETORN-DIRECTE-2026-12-28-02

[Retorn directe de cobrament confirmat, també per transferència](DEC-FAC044-RETORN-DIRECTE-2026-12-28-02.md). Supera parcialment DEC-FAC044-TPV-ORIGINAL-SENSE-TITULARITAT-2026-12-28-01. Baixa, anul·lació, factura manual independent i TPV extern reconciliat: no certificat personal per al retorn directe inequívoc; justificació real del retorn efectiu, autorització, reserva, font, fiscalitat i traçabilitat intactes. Mode transitori, sense flags ni DDL. Codi i contractes locals; DEV pendent.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01

[Revisió completa de llistat i modals amb les quatre maquetes](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01.md). Paritat de presentació, sis posicions mini, compositor inline acotat, capçalera comuna i imports acreditats prioritzats a Gestió de diners; CSS escriptori recuperat del bloc mòbil. Conserva shell/cerca acordats i controls reals. 30 Node PASS (certificat 92 contractes), lint PHP PASS; navegador i HTTP DEV NV. Mode transitori, cap flag ni DDL.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-ANALITZADOR-SIMPLIFICAT-2026-12-28-01

[Registre ordinari de TPV efectuats des del CSV real de Redsys](DEC-INTRA-FAC036-TPV-ANALITZADOR-SIMPLIFICAT-2026-12-28-01.md). Acord explícit de Meriem: FAC-001/FAC-036, context de sessió i ACL ordinària, registre CURS idempotent i continuació fiscal, sense flags nous o activats; terminals especialistes conservats. QA física DEV pendent.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-ANALITZADOR-FAMILIES-2026-12-28-01

[Registre simplificat de TPV des de l'Analitzador per a famílies especialistes i factura independent](DEC-INTRA-FAC036-TPV-ANALITZADOR-FAMILIES-2026-12-28-01.md). Acord explícit de Meriem. Mateixa custòdia CSV, ACL ordinària, emissió o conciliació pels propietaris originals, autorització independent i reintent congelat; cap flag ni DDL. QA física DEV pendent.

### 28/12/2026 · DEC-INTRA-FAC001-CSV-PRIVAT-2026-12-28-01

[Custòdia privada del CSV original de FAC-001](DEC-INTRA-FAC001-CSV-PRIVAT-2026-12-28-01.md): acordada per Meriem, cada CSV analitzat es desa a private/analitzador-tpv i es consulta per FTP; sense UI, endpoints de lectura, índex, flag o DDL. Històric ajornat [#2616](https://github.com/orgmeriemprismacat-del/verifactu/issues/2616). PHP/Node PASS, FTP/HTTP real i desplegament NV.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-UC080-DIAGNOSTIC-2026-12-28-01

[Consulta factures · visor i diagnòstic UC080](DEC-INTRA-CONSULTA-FACTURES-UC080-DIAGNOSTIC-2026-12-28-01.md): estats humans, total documental FULL, diagnòstics de preflight i metadata, errors HTTP sense JSON. Proves locals PASS, DEV físic NV, flags i ACL intactes.

### 28/12/2026 · DEC-INTRA-FAC036-REVISIO-DEV-2026-12-28-01

[Revisió prèvia DEV de factura manual](DEC-INTRA-FAC036-REVISIO-DEV-2026-12-28-01.md): entrada directa TPV amb CSV custodiat, context persistent i desvinculació explícita, recuperació per ACK original, resultat fiscal/PDF/correu de lectura i diagnòstics; mode transitori i cap flag. Proves sense BD; DEV pendent.

### 28/12/2026 · DEC-UC004-MANUAL-PARITY-PREVIEW-WIRE-2026-12-28-01

[Acord Meriem, targetes de conceptes i correcció de revisió](./DEC-UC004-MANUAL-PARITY-PREVIEW-WIRE-2026-12-28-01.md): camps calculats gris neutre, paritat estructural Factura manual, separació de preview fidel i admissió V7, diagnòstic segur. 24 Node (contracte PHP–JS), 35 V7, 45 lector i lint PASS; visual/MySQL/HTTP/FTP DEV NV. Sense flags ni DDL.

### 28/12/2026 · DEC-CUR010-CONTRACTE-HMAC-ADMISSIO-2026-12-28-01

[Correcció i traçabilitat](DEC-CUR010-CONTRACTE-HMAC-ADMISSIO-2026-12-28-01.md): incorporar les dues accions d’admissió al client HMAC CUR010 DEV existent que les rebutjava localment; diagnòstic segur, sense flags, cron ni DDL. QA DEV NV.

**Correcció FAC-036 · 28/12/2026 (després de #2623):** [DEC-INTRA-FAC036-REVISIO-DEV-2026-12-28-01](DEC-INTRA-FAC036-REVISIO-DEV-2026-12-28-01.md#correcció-urgent-de-la-càrrega-inicial-28122026). Eliminat ReferenceError d'inicialització de l'assistent; diagnòstic visible i bloqueig de controls en cas de fallada. Reproducció i prova JS d'arrencada PASS; desplegament DEV pendent.

### 28/12/2026 · DEC-UC004-DESGLOSSAMENT-PDF-CORREU-2026-12-28-01

[Desglossament de factura, PDF i correu](DEC-UC004-DESGLOSSAMENT-PDF-CORREU-2026-12-28-01.md): aprovat per Meriem. Textos signats editables, 2 × 90 − 26 = 154 quan el preu original acreditat és uniforme, files documentals congelades sense canviar propietaris; NO inicial E_FACT; correu directe v7, previsualització sense iframe. Correcció SELECT autocommit i diagnòstic 1142. Node 25/25, PHP contractes offline PASS; MySQL/HTTP/FTP DEV NV; cap flag ni DDL.

### 28/12/2026 · DEC-CUR010-ESQUEMA-ORIGINAL-DEV-2026-12-28-01

[Paritat d’esquema DEV](DEC-CUR010-ESQUEMA-ORIGINAL-DEV-2026-12-28-01.md): admetre PK ID_CURS original amb edició exacta sota lock, separar requisits comuns i fills, diagnòstic concret; certificació posterior estricta conservada. Sense flags ni DDL, DEV real NV.

**FAC-036 · 28/12/2026:** [Selecció sense desplaçament i diagnòstic fiscal vinculat](DEC-INTRA-FAC036-REVISIO-DEV-2026-12-28-01.md#selecció-sense-desplaçament-i-diagnòstic-fiscal-vinculat-28122026), acord explícit de Meriem; es conserva l'acció UC023 i la referència/origen de PAY sense relaxar controls. 12 suites Node i lint PASS; causa del 409 i DEV físic pendents. Alternatives estètiques pendents de ratificació.

### 28/12/2026 · DEC-CUR010-EXECUTOR-PDO-2026-12-28-01

[Correcció tècnica](DEC-CUR010-EXECUTOR-PDO-2026-12-28-01.md): namespace PDOStatement reproduït i corregit, disponibilitat dels fills HMAC al propietari PAY abans del root, diagnòstics concrets i ACL/locks/criteris preservats. Mode transitori, cap flag activat, cap DDL/cron; proves locals, LOGO DEV físic NV.

### 28/12/2026 · DEC-UC004-UX-PDF-ADMISSION-2026-12-28-01

[UX final, PDF real i admissió WEB](./DEC-UC004-UX-PDF-ADMISSION-2026-12-28-01.md): especificació visual Meriem; unitats editables amb brut invariant, descompte separat i sense addicional, Sí/No modern, diagnòstics privats, mostra tFPDF autèntica, correu directe versionat v8 i correcció del SELECT 1142 al confirm. 27/27 Node i 15/15 PHP PASS, cap flag/grant/DDL, DEV MySQL/HTTP/visual NV.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-PARITAT-ABAST-2026-12-28-01

[Segona revisió de paritat i abast](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-ABAST-2026-12-28-01.md): criteri compartit de diners disponibles per IDPAG acreditat, consistència llistat/modals i invalidació, accions realment desactivades en edició/ACL, neteja de duplicats i tancament. Sense activacions, mode transitori; proves locals PASS, navegador/DEV real NV.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-DISPONIBILITAT-2026-12-28-01

[Consulta factures · disponibilitat exacta per matrícula](DEC-INTRA-CONSULTA-FACTURES-DISPONIBILITAT-2026-12-28-01.md): referència WEB original o prova SIF positiva, indicador deshabilitat en absència, diagnòstic històric WEB separat. Node PASS; PHP i DEV NV, cap flag ni ACL nou.

### 28/12/2026 · DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01

[Paritat V9 i consulta de baixes](DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md): mandat de Meriem per corregir disseny i incidències UC071, sense modificar el mode transitori. Imatges/iconografia V9, tarifa, distinció WEB/Moodle, relectura de formes de pagament, X amb comparació de tarifes sense autoritzar moviments. Node/DOM PASS; PHP i DEV 9.20 NV; NO GO operatiu i flags intactes. Seguiment 9.21: [revisió i esborrany immutable](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-uc071-revisio-immutable-v9.md), Node PASS; DEV observat encara a 9.17, sense verificació 9.21.

### 28/12/2026 · DEC-INTRA-CONSULTA-CERTIFICATS-VISOR-2026-12-28-01

[Paleta corporativa i visor de Consulta certificats](DEC-INTRA-CONSULTA-CERTIFICATS-VISOR-2026-12-28-01.md): acord exprés Meriem («aplica»), capçalera #486aa9 amb creu blanca, formats centrats, escala de visor amplada/finestra/real, inici del document i estat de PDF. SUPERADA PARCIALMENT la regla de blau petroli i creu en requadre només per Certificat de DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01. AL-007/AL-026; cap canvi de plantilles, propietaris, ACL o flags; 96 contractes Node PASS, acceptació DEV pendent.

### 28/12/2026 · DEC-CUR010-CANVI-HISTORIC-IDPAG-2026-12-28-01

[Correcció tècnica de paritat](./DEC-CUR010-CANVI-HISTORIC-IDPAG-2026-12-28-01.md): canvi històric amb IDPAG conservat, un destí I i antecedents C a zero; relectura de la família exacta i verificació fiscal/monetària independent. CUR-010 DEV transitori, cap flag/SQL/cron. Unitats i contracte HMAC PASS, E2E i FTP NV.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-COPIA-WEB-2026-12-28-01

[Acord Consulta alumne · còpia històrica WEB](DEC-INTRA-CONSULTA-FACTURES-COPIA-WEB-2026-12-28-01.md): recupera grup original exacte i còpia de files ja generades independent de SIF, amb ACL/CSRF i sense escriptura; proves locals Node/PHP, DEV real NV. Flags intactes.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-AUDITORIA-DEV-2026-12-28-01

[Auditoria autenticada DEV de Consulta alumne](DEC-INTRA-CONSULTA-ALUMNE-AUDITORIA-DEV-2026-12-28-01.md): acord Meriem de comparar amb maqueta i corregir en mode transitori; versió DEV anterior a main, correcció de capçalera, euros WEB, camps, accessos, estats i panells buits verificats; diagnòstic correlacionat de wallet i família. Node/lint PASS, Chromium local indisponible, acceptació de la candidata al hosting i 503 pendents; cap flag activat.

### 28/12/2026 · DEC-CUR010-UC006-HMAC-LECTOR-2026-12-28-01

[CUR-010 · Lector UC006 i diagnòstic de recuperació](./DEC-CUR010-UC006-HMAC-LECTOR-2026-12-28-01.md). Correcció de contracte local HTTP 403, cerca d'una matrícula sota scope CUR010 i AL012 independent preservat; només Developer rep diagnòstic normalitzat. Contracte HMAC, Node i lint PHP WASM PASS; no DB/HTTP DEV, desplegament NV, cap flag ni SQL.

### 28/12/2026 · DEC-UC004-REVIEW-TABS-CONFLICT-2026-12-28-01

[Opció B, descompte GRUP editable i conflictes UC004](./DEC-UC004-REVIEW-TABS-CONFLICT-2026-12-28-01.md). FAC-009/FAC-037: dues pestanyes, sense visor PDF incrustat, PDF real obrible/descarregable; una sola fila negativa GRUP amb mínim acreditat i repartiment per matrícula; mateixa admissió V7 en preflight i confirm, diagnòstic 409 correlacionat i sense reintent automàtic, v8 sense segon correu TPV. Node 30/30, PHP 23/23 i 36/36 PASS locals. Causa exacta 409 original no acreditada, DEV HTTP/MySQL/visual NV; cap flag ni desplegament.


### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-LECTURES-503-2026-12-28-01

[Consulta alumne · Correcció de lectures 503](./DEC-INTRA-CONSULTA-ALUMNE-LECTURES-503-2026-12-28-01.md): acord Meriem de corregir wallet, detall de família i Moodle; HMAC/ACL/FULL i família exacta, font acreditada i fence preservats, pin dbmood confirmat exclusiu de lectura de campus DEV amb sessió verificada, cap flag activat. 60 Node i 25 PHP sense BD PASS, lint 13 PHP; DEV coordinat i retest NV, causa concreta dels 503 PAY no acreditada sense logs PAY.

### 28/12/2026 · DEC-CUR010-RECUPERACIO-IDENTITAT-2026-12-28-01

[CUR-010 · Identitat d'edició i recuperació del lot](./DEC-CUR010-RECUPERACIO-IDENTITAT-2026-12-28-01.md): acord Meriem de corregir els bloquejos de codi i integrar en mode transitori. Identitat única WEB abans del lock, recuperació exclusiva de l'arrel original, exclusions UI sense distinció de grafia, lector UC006 sense render Consulta alumne i scope HMAC acotat; fence PAY i evidència econòmica intactes. Tests locals PASS, HTTP/MySQL DEV i desplegament NV, cap flag/SQL/cron.

### 28/12/2026 · DEC-FAC044-DECISIO-TARGETES-2026-12-28-08

[Paritat HTML i targetes de decisió](DEC-FAC044-DECISIO-TARGETES-2026-12-28-08.md): aprovació explícita de Meriem de mantenir l'opció A i afegir targetes explicatives als botons reals originals en Pendent de decidir. ACL i handlers intactes; accions de prova read-only deshabilitades amb el motiu; cap flag/SQL/cron. Sis suites Node PASS; visual i funcional DEV NV.

### 28/12/2026 · DEC-CUR010-FINALITZACIO-RECUPERACIO-2026-12-28-01

[CUR-010 · Revisió del circuit fins al tancament](./DEC-CUR010-FINALITZACIO-RECUPERACIO-2026-12-28-01.md): sentinel de factura buit i recuperació del REVIEW original, rectificació íntegra de F1 exclusiva no cobrada via UC074/UC005 i ACK FAC044 sense expedient, cadena històrica en conciliació FAC044, avisos amb els quatre mètodes del scope CUR010 i preflight acadèmic abans del PREPARE. Tests PHP/Node i lint locals PASS; DEV HTTP/MySQL/SMTP i FTP NV, cap flag/SQL/cron. No inferir rebuts ni commit en cas d'incertesa.

### 28/12/2026 · DEC-INTRA-FAC036-PARITAT-RESULTAT-2026-12-28-01

[Factura manual · paritat visual i resultat autorefrescable](DEC-INTRA-FAC036-PARITAT-RESULTAT-2026-12-28-01.md): acord Meriem; diagnòstic previ UC023 sense saltar la conciliació, targetes i línies comunes, resultat amb lectura periòdica i correu opcional independent v4; versions prèvies conservades. Flags intactes, DEV NV.

### 28/12/2026 · DEC-CUR010-CONCILIACIO-COBRAMENTS-HISTORICS-2026-12-28-01

[CUR-010 · Conciliació dels cobraments històrics](./DEC-CUR010-CONCILIACIO-COBRAMENTS-HISTORICS-2026-12-28-01.md): conciliació de CHARGE confirmat i íntegrament atribuït, lectura de titularitat independent a l'arrel física, reserva REVIEW i ACK FAC044 del mateix fill, refresc de la vista original i diagnòstic de domini. Mode transitori, cap flag/SQL/cron. PHP/Node locals PASS; DEV HTTP/MySQL/SMTP i FTP NV; casos sense evidència real segueixen REVIEW.

### 28/12/2026 · DEC-SIF-CRON-MANUAL-CORREU-2026-12-28-01

[Factura manual · consumidor SMTP recurrent](DEC-SIF-CRON-MANUAL-CORREU-2026-12-28-01.md): acord Meriem de corregir cron sense activar flags; selecció coherent amb gates, preflight DB/custòdia/SMTP, diagnòstic i ajornament preclaim, bloqueig de solapaments i report agregat. No reenviament ni reemissió; DEV SMTP real NV.

### 28/12/2026 · DEC-UC004-FISCAL-GRAPH-OWNER-2026-12-28-01

[UC004 · Propietari V7 en graf fiscal](./DEC-UC004-FISCAL-GRAPH-OWNER-2026-12-28-01.md). Log DEV real `ff3a57811af0c4c5` CONFIRM 409 a Uc004MultilineModel.php:338. Traspassar a InvoiceRepository el propietari de V7 ja acreditat, comprovant PDO, transacció, FLOW, hash i graf únic; guard sense owner intacte. Diagnòstic específic i fallback preview diferenciat. 43/43 PHP, 31/31 Node i lint PASS locals. Sense flags ni desplegament; retest DEV pendent.

### 28/12/2026 · DEC-INTRA-CONSULTA-INFORMACIO-NETEJA-2026-12-28-01

[Neteja de Consulta informació i recuperació de lectures](./DEC-INTRA-CONSULTA-INFORMACIO-NETEJA-2026-12-28-01.md): estat del curs, aula a Inscripció, cinc fletxes, avisos lila només compte autenticat Meriem, descompte de consulta compacte; editor exacte sense connexió redundant i alternativa de lectura parcial PAY acreditada. No canvis de descompte, ACL, audit, flags o escriptors. 61 Node, proves PHP sense BD i lint PASS; desplegament/acceptació DEV NV i motiu concret dels errors d'edició pendent de logs.

### 28/12/2026 · DEC-INTRA-FAC036-OPERACIO-PREVIEWS-2026-12-28-01

[Factura manual · compra i previsualitzacions UC004](DEC-INTRA-FAC036-OPERACIO-PREVIEWS-2026-12-28-01.md): acord Meriem; fitxa destacada, resum compacte i bloc pendent centrat, previsualitzacions compatibles amb el disseny de factura abans de pagar. TPV PENDING requereix conciliació real; filtre de comanda i recomprovació, sense retirar guards ni flags. Codi i proves locals; DEV pendent.

### 28/12/2026 · DEC-CUR010-HANDOFF-ARREL-ORIGINAL-2026-12-28-01

[Traspàs del fill des de l'arrel persistent](DEC-CUR010-HANDOFF-ARREL-ORIGINAL-2026-12-28-01.md): diagnòstic DEV 11f8df2e5dcb3054 a OWNER_PREPARE_CANONICAL_HANDOFF. Reutilitzar el mapa de peticions verificat a PAY HMAC open, mantenir actor, digest, cens, lease, UC006/FAC044 i fets durables; sense segon GET, flags, SQL ni cron. 18 contractes nous i regressions locals PASS; DEV HTTP/MySQL/SMTP i FTP NV.

### 28/12/2026 · DEC-INTRA-FAC036-TPV-INTENT-SENSE-COBRAMENT-2026-12-28-01

[Registre manual del mateix DS_ORDER d'una intenció sense cobrament](DEC-INTRA-FAC036-TPV-INTENT-SENSE-COBRAMENT-2026-12-28-01.md): acord Meriem; admissió CURS exacta amb comprovant real autoritzat, conservació intent i graf, CHARGE únic i ACK tardà de factura existent. No equival a renovar checkout ni a autoritzar una transferència amb una altra comanda oberta. Sense canvi ACL, flags, DDL ni desplegament; DEV real pendent.


### 28/12/2026 · DEC-INTRA-STUDENT-JOURNAL-OWNER-2026-12-28-01

[Propietat INTRA de les auditories i correcció de lectures](./DEC-INTRA-STUDENT-JOURNAL-OWNER-2026-12-28-01.md): acord Meriem. SUPERADA PARCIALMENT la ubicació WEB de les auditories d’edició i condicions; registre únic INTRA, evidència intacta, rebuts i seguiment a GESTIÓ. 27 Node, 28 PHP pur, 27 SQLite i 21 SQL d’atribució, tests PHP de camps/editor i lint PASS. Cap flag activat; migració física, grants, DEV HTTP/MySQL i FTP NV.

### 28/12/2026 · DEC-INTRA-FAC036-TRANSFER-INTENT-PENDENT-2026-12-28-01

[Transferència acreditada amb intenció TPV pendent](DEC-INTRA-FAC036-TRANSFER-INTENT-PENDENT-2026-12-28-01.md): acord Meriem. SUPERADA PARCIALMENT la prohibició de transferència amb intenció oberta de DEC-INTRA-FAC036-OPERACIO-PREVIEWS-2026-12-28-01 i DEC-INTRA-FAC036-TPV-INTENT-SENSE-COBRAMENT-2026-12-28-01. CURS primera fracció exacta sense cobrament ni cobertura, mateix graf i import, order lock abans de FLOW, evidència durable i incidència per ingrés TPV tardà diferent. Sense flags ni DDL; DEV físic i imports no coincidents pendents.

### 28/12/2026 · DEC-INTRA-FAC036-TRANSFER-INTENTS-MULTIPLES-2026-12-28-01

[Transferència independent amb imports diferents i múltiples intencions pendents](DEC-INTRA-FAC036-TRANSFER-INTENTS-MULTIPLES-2026-12-28-01.md): acord Meriem. SUPERADA PARCIALMENT la limitació d'una sola intenció i import idèntic de DEC-INTRA-FAC036-TRANSFER-INTENT-PENDENT-2026-12-28-01. CURS ordinari, primera i posteriors fraccions acreditades; graf TPV intacte, set complet i locks Redsys, clau de transferència separada, notificacions tardanes al circuit natiu. QA local PASS; DEV físic NV, sense flags, DDL ni desplegament.


### 28/12/2026 · DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01

[Propietat de les altres taules intra_](./DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01.md): acord Meriem. Revisió 402 SQL; SUPERADA PARCIALMENT la ubicació WEB de l’avís UC071 i el lector genèric de condicions #2682. Trasllat de l’avís a INTRA, conservant mateixa transacció InnoDB i resguards CAS; cinc fences/journals transaccionals romanen a WEB. Perfil de condicions PAY dedicat i permisos exactes; tall amb arxiu de l’origen verificat, cap flag activat. Node/PHP/SQLite locals PASS; migració física, grants, MySQL/HTTP DEV i FTP NV, NO GO operatiu.

### 28/12/2026 · DEC-CUR010-PREPARACIO-COBRAMENT-OBSERVAT-2026-12-28-01

[Preparació UC006 i cobrament observat](DEC-CUR010-PREPARACIO-COBRAMENT-OBSERVAT-2026-12-28-01.md): diagnòstic DEV a33f8ae48968b646 en preparar el fill. Import positiu només REVIEW; conciliació PAY abans d'efectes, zero amb prova negativa, lector sota arrel HMAC i mètodes dels lots originals. 16 contractes nous i regressions locals PASS, cap flag/DDL/cron; DEV HTTP/MySQL/SMTP i FTP NV.

### 28/12/2026 · DEC-UC004-GRUP-PREU-NET-2026-12-28-01

[Compatibilitat comercial net-only de GRUP](DEC-UC004-GRUP-PREU-NET-2026-12-28-01.md): log real fe23274491bd693a en stager; acceptar únicament equivalència neta exacta de família completa amb prova UC091 independent, conservar snapshots i UUIDs. Readiness prèvia de lectura, classificació de conflictes i diagnòstic fix. 83 asserts PHP i 31 Node, lint local PASS; dades concretes de DEV i emissió real NV. Sense DDL/flags.

### 28/12/2026 · DEC-FAC044-BAIXA-OPERADOR-FACTURA-CONTEXTUAL-2026-12-28-09

[Correcció de la baixa i la factura contextual](DEC-FAC044-BAIXA-OPERADOR-FACTURA-CONTEXTUAL-2026-12-28-09.md): abast acordat per Meriem després de retest físic; dades de signatura opcionals, identitat/ACL vigents; PAY retorna tipus fiscal real i detalls només de la matrícula directa. Suite completa baixa, contracte FAC044 i SQLite PAY→INTRA PASS. Quatre QA només consulta; alta real i visor postdesplegament NV. Cap flag, SQL, cron ni moviment.

### 28/12/2026 · DEC-CUR010-PREPARACIO-EDICIO-DIAGNOSTIC-2026-12-28-01

[Preparació de l'edició i diagnòstic CUR010](DEC-CUR010-PREPARACIO-EDICIO-DIAGNOSTIC-2026-12-28-01.md): consulta DEV de LOGO descarta falta d'aula; sis fills intactes sense journal WEB, causa genèrica anterior no acreditada. Snapshot de lot vinculat a l'edició original i perfil privat sense signatura inventada; diagnòstic de condició/fill/pas només Developer, controls i flags existents intactes. Preserva #2689/#2690. 12 suites PHP, Node i lint PASS locals; DEV final, FTP, PRE/PROD NV.

### 28/12/2026 · DEC-UC004-GRUP-UC088-2026-12-28-01

[Reús del propietari UC088 de GRUP](DEC-UC004-GRUP-UC088-2026-12-28-01.md): log 8e1a13b7c23e1f4d i fila DEV acrediten representació recipient-scoped net-only, no propietari GROUP_OBLIGATION. Reutilització de UUIDs només amb prova exacta UC091/UC088, receptor final i bindings existents; no reescriptura, no nova operació. 24 noves regressions PHP/SQLite + 83 PHP prèvies + 31 Node i lint PASS locals. DEV real NV, cap flag/DDL.

### 28/12/2026 · DEC-INTRA-FAC036-TRANSFER-TPV-DENEGAT-2026-12-28-01

[Transferència amb notificació TPV denegada autenticada](DEC-INTRA-FAC036-TRANSFER-TPV-DENEGAT-2026-12-28-01.md): correcció del bloqueig indiscriminat de qualsevol notificació (SUPERADA PARCIALMENT la regla de #2684). Admissió exclusiva d’ERROR autenticat i coherent amb la intenció, journal compatible si existeix; locks, claims, cues, identitat i no duplicació intactes. 4 proves PHP WASM i lint PASS; verificació del codi de resposta concret i DEV HTTP/MySQL/FTP NV. Cap flag ni DDL.

### 28/12/2026 · DEC-INTRA-COURSE-TERMS-REUSE-2026-12-28-01

[Reutilització de credencials WEB i INTRA de condicions](DEC-INTRA-COURSE-TERMS-REUSE-2026-12-28-01.md): acord Meriem. SUPERADA PARCIALMENT la necessitat de compte i secrets dedicats de #2686. Owner DEV intern, mateix PDO WEB i prova INTRA read-only del servidor físic, SQL fix i EXPLAIN sense mutació; no canvia cap flag, autoritat ni import. Proves locals PASS; MySQL/HTTP/grants/FTP NV.

### 28/12/2026 · DEC-UC004-RESULTAT-ESTATS-2026-12-28-01

[Pantalla de resultat UC004 i seguiment](DEC-UC004-RESULTAT-ESTATS-2026-12-28-01.md): petició Meriem; paritat amb factura manual, cinc estats independents i lectura de seguiment del mateix UUID/número, ACL documental coherent amb emissió. Captura DEV d'emissió A2026/2964 facilitada; PDF, correu, enllaç, cobrament real i QA visual/HTTP NV. 36 Node i 10 PHP/SQLite PASS locals, lint PASS. Cap flag ni DDL ni desplegament.

### 28/12/2026 · DEC-CUR010-UC006-AUTORITAT-ARREL-2026-12-28-01

[Autoritat original del fill UC006 i enllaç PAY](DEC-CUR010-UC006-AUTORITAT-ARREL-2026-12-28-01.md): log DEV 6f5d308484a4bb63, la línia 74 no identifica l'HTTP/causa exacta. Context HMAC original de CUR010 i ACL real, lease/admissió, child/digest/journal/IDPAG i fases verificats; revocació, baixa i avisos amb executors existents, zero vs pagat i FAC044 intactes. 27 contractes, 16 suites PHP, Node i lint PASS locals; DEV/FTP/CI completa NV, cap flag/SQL/cron.

### 28/12/2026 · DEC-INTRA-FAC036-PAY-INVITACIO-OTP-2026-12-28-01

[Invitació CURS i OTP de Factura manual](DEC-INTRA-FAC036-PAY-INVITACIO-OTP-2026-12-28-01.md): mirall privat PAY desactualitzat detectat per comparació WEB. Restaurar el helper UC2172, continuació amb view canònic després d’OTP, còpia completa de la invitació i errors honestos per ci2 autenticada; ACL, contacte, saldo, privacitat i gates intactes. 3 suites i lint locals PASS; DEV correu, OTP real, HTTP i FTP NV. Mode transitori, cap flag ni DDL.


### 28/12/2026 · DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01

[Perfil autenticat i pins UC080](DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01.md): acord Meriem després de verificar factura contextual i nova denegació de baixa en DEV. Refresc NOM/COGNOMS/DEPARTAMENT de la fila acreditada després de credencial/rols; actor, ACL, gates i flags intactes. PHP WASM 22 comprovacions noves, suite baixa i 16 de factura PASS; #2698 preservada. Pins candidats exactes; HTTP/MySQL/PDF/FTP del canvi NV; no expedients ni moviments creats.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-VISOR-WEB-2026-12-28-01

[Visor WEB independent del motor PDF](DEC-INTRA-CONSULTA-FACTURES-VISOR-WEB-2026-12-28-01.md): previsualització HTML aïllada i PDF separat, diagnòstics, ACL/gates i disseny corporatiu preservats. Node/PHP WASM PASS; DEV 401 i PDF real NV, cap flag activat.

### 28/12/2026 · DEC-INTRA-FAC036-DEMO-FINAL-2026-12-28-01

[Repàs final de la demo de factura manual](DEC-INTRA-FAC036-DEMO-FINAL-2026-12-28-01.md): cobrament posterior independent amb format humà, fallback d'enllaç complet, consulta exacta read-only de rectificativa ja emesa i contracte de prova TPV actualitzat. 17 Node + 14 PHP WASM i lint PASS locals. Informe antic de cron BLOCKED; DEV HTTP/MySQL/SMTP/OTP/PDF/FTP NV. Cap SQL, flag ni emissió real.

## 2026-12-28 · Consulta alumne: revisió DEV i paritat V3 final

**ACORDADA per Meriem:** restaurar la paleta i neteja de la maqueta, imports parcials només amb la ruta independent acreditada, diagnòstics de journal i família sense relaxar ACL, proves locals i mode transitori. HTTP anterior observat; nou FTP/HTTP i activació de l’escriptor físic NV. [Decisió](DEC-INTRA-CONSULTA-ALUMNE-DEV-FINAL-2026-12-28-01.md).

### 28/12/2026 · DEC-CUR010-FAC044-FI-CIRCUIT-2026-12-28-01

[Continuïtat FAC044 i finalització CUR010](DEC-CUR010-FAC044-FI-CIRCUIT-2026-12-28-01.md): propietari de l'arrel HMAC per handoff ordinari COMPLETE/X, ACL i gates existents, leases familiars i validació independent de la reserva/ACK; ordre JSON especialista i estabilitat del snapshot privat d'avisos. 2 contractes finals, 10 suites PHP, Node i lint PASS locals; DEV/FTP/HTTP/MySQL/SMTP NV. Cap flag/DDL/cron.

### 28/12/2026 · DEC-INTRA-CONSULTA-FACTURES-PALETA-REVALIDACIO-2026-12-28-01

[Consulta factures · paleta i revalidació](DEC-INTRA-CONSULTA-FACTURES-PALETA-REVALIDACIO-2026-12-28-01.md): recupera blau corporatiu contextual i reautoritza selecció després de transport UC080, ref segura i PDF complet; proves Node/PHP WASM PASS, DEV real NV. Flags intactes.

### 28/12/2026 · DEC-CUR010-FAC044-MOODLE-AVISOS-2026-12-28-01

[Revisió final de FAC044, Moodle i avisos](DEC-CUR010-FAC044-MOODLE-AVISOS-2026-12-28-01.md): reserva històrica completa amb traça i arrel original, retirada Moodle verificada en ambdós campus, pla d'avisos canònic entre PAY/INTRA, perfil de Secretaria i dades opcionals, preflight QA i recuperació del mateix ACK sense reenviar SMTP. 19 comprovacions noves en 2 suites, 21 regressions PHP, Node i lint PASS locals; DEV/FTP/HTTP/MySQL/Moodle/SMTP NV. Sense flags ni DDL.

### 28/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-QUATRE-PENDENTS-2026-12-28-01

[Acord i diagnòstic DEV](DEC-INTRA-CONSULTA-ALUMNE-QUATRE-PENDENTS-2026-12-28-01.md): quatre pendents; journal amb etapa i preflight exactes, contacte GRUP byte-idèntic, Pagament 409 separat amb prova FULL independent, owner PAY absent confirmat i REVIEW sense imports. Sense flags ni canvis de criteri fiscal. Proves locals PASS; DEV candidata NV, fitxer privat d'owner absent.

### 28/12/2026 · DEC-FAC044-PROJECTION-OWNER-2026-12-28-01

[Composició privada nativa PAY DEV](DEC-FAC044-PROJECTION-OWNER-2026-12-28-01.md): implementació autoritzada de fac044-projection-owner.php, comptes centrals existents i els mateixos mutexes, identitat i abast exacte dels membres. Acreditació independent FAC044 preservada; wallet REVIEW sense imports si falta custòdia. PHP WASM 18 + 164 comprovacions i regressió fence PASS; FTP/HTTP/MySQL i cobertura efectiva DEV NV. Cap flag, secret, DDL ni efecte econòmic.

### 29/12/2026 · Confirmació DEC-FAC044-PROJECTION-OWNER-2026-12-28-01

Meriem confirma expressament «Mantenir l'acreditació real per a operacions econòmiques; no simular-la». [Decisió](DEC-FAC044-PROJECTION-OWNER-2026-12-28-01.md). [#2718](https://github.com/orgmeriemprismacat-del/verifactu/pull/2718) fusionada; cap ajornament FAC044; DEV nou NV (401 en recarregar: sessió caducada). Cap canvi de runtime, flags ni dades.

### 29/12/2026 · DEC-CUR010-AVIS-INDIVIDUAL-SUPRIMIT-2026-12-29-01

[Recuperació del fill amb avís individual suprimit](DEC-CUR010-AVIS-INDIVIDUAL-SUPRIMIT-2026-12-29-01.md): diagnòstic DEV a765aca7806e80dc, validació sameMailContext; estabilitat del digest amb metadades de presentació canviants, identitat, edició, dia i tipus acreditats; quatre punts de recuperació; baixa individual i segell compartit intactes. 48 checks PHP focals, regressions i Node PASS locals, DEV nou/FTP NV, sense flags/SQL.

### 29/12/2026 · DEC-UC004-RESULTAT-RECUPERACIO-2026-12-29-01

[Revisió del resultat i accés sense reemissió](DEC-UC004-RESULTAT-RECUPERACIO-2026-12-29-01.md): recuperació exacta de F1 directa pel mateix actor, amb ACL/gates i proves de procedència existents; PDF en revisió sense ocultar altres estats, polling link pendent i lectura d'ACK WEB inicial acreditat. DEV carrega el workspace i assets de la revisió anterior; QA final nova, HTTP/MySQL, SMTP/TPV i FTP NV. 37 Node + 15 lookup + 10 resultat + set scripts PHP de regressió PASS locals; lint PASS. Cap flag, DDL, secrets ni operació econòmica.

### 29/12/2026 · DEC-FAC044-TRANSPORT-PDF-2026-12-29-01

[Transport individual UC006 i visor PDF FAC044](DEC-FAC044-TRANSPORT-PDF-2026-12-29-01.md): Meriem autoritza corregir, verificar i integrar en mode transitori. Es preserva #2727 i l'ACL real; transport limitat al propietari DEV, diagnòstic dels pins i visor del PDF original. 9 Node, 33+16 PHP i suite baixa PASS offline. DEV abans del canvi: 4 QA només consulta, factura consultable, UC080 READ_GATE. Sense flags, mutacions, acreditacions simulades ni crons; NO GO operatiu fins a desplegament i proves reals.

### 29/12/2026 · DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01

[Consulta econòmica i acreditació real](DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01.md): Meriem confirma #2718 desplegada i exigeix acreditació real, no simulada. DEV observat: 11 inscripcions, IA 80 € cobrament/reserva, saldo no acreditat; log OWNER_PERMISSIONS_UNSAFE i artefactes de proves absents. Diagnòstic segur, manifest de casos amb cobertura d'entrades concretes, custòdia de lectura nativa i preflight DEV autenticat sense activació. Proves sense BD positives; nou candidat NV a DEV, no escriptors ni titularitats declarats acreditats.

### 29/12/2026 · DEC-CUR010-QUOTA-NO-INICIADA-2026-12-29-01

[Quota no iniciada, abast fiscal exacte i diagnòstic de REVIEW](DEC-CUR010-QUOTA-NO-INICIADA-2026-12-29-01.md): LOGO 3/6 acreditades, tres fills REVIEW confirmats per consultes DEV; correcció del pla no iniciat a zero, lector exacte de línies i relacions SIF i diagnòstic Developer de fills pendents. Proves de contracte locals PASS; documents HISTORICAL A2026/2440 i A2026/2611 localitzats per grup, atribució fiscal/monetària pendent, FTP i retest DEV NV. Sense flags ni SQL.


### 29/12/2026 · DEC-UC004-RESULTAT-CORREU-COBRAMENT-2026-12-29-01

[Continuïtat del resultat, correu i cobrament UC004](DEC-UC004-RESULTAT-CORREU-COBRAMENT-2026-12-29-01.md): autoritzada la correcció dels tres bloquejos i fusió sense activar flags. GRUP UC088 amb una sola F1 nativa acreditada: receptor fiscal signat i participants/bindings originals, sense PAYER artificial; cron primari recupera publicació dins propietari UC004, checkout verifica bearer abans d'accedir, Veure factura reutilitza document privat i ACL UC004, diagnòstic 503 UC001 amb gates intactes. 39 Node i 20 proves noves PHP PASS, regressions PHP/SQLite i lints PASS; sense desplegament, SMTP/TPV ni MySQL/HTTP DEV de la nova revisió. No reemissió, canvis de dades, grants, flags ni secrets.

### 29/12/2026 · DEC-FAC044-PREFLIGHT-REAL-DEV-2026-12-29-01

[Preflight FAC044 real DEV](DEC-FAC044-PREFLIGHT-REAL-DEV-2026-12-29-01.md): Meriem aporta la resposta real de #2740: connexions físiques i mutex verificats, runtime schema READY, owner/proof directory permissions unsafe, strict digest null. Correcció del perfil FAC044 del diagnòstic, diferenciació del probe aïllat i de l'acreditació, modes efectius i crons de titularitat, i lectura segura de manifests. Proves sense BD positives; candidat nou NV. No s'ha aprovat cap escriptor/titular real ni s'han activat flags o fet DDL; la regla estricta es manté.


### 29/12/2026 · DEC-UC004-RESUM-DIAGNOSTIC-JSON-2026-12-29-01

[Resum i diagnòstic de confirmació JSON](DEC-UC004-RESUM-DIAGNOSTIC-JSON-2026-12-29-01.md): Meriem aprova simplificar resum fiscal i demana corregir HTTP 500. Es treuen els títols visibles i camps tècnics duplicats, es conserva el contracte fiscal i s'afegeix diagnòstic segur de fitxer/línia, error JSON i operació, també en fallada de recuperació. 41 Node, 8 PHP i tres regressions PASS locals; causa concreta del 500 no acreditada, DEV/FTP/HTTP/MySQL NV. No reemissió, flags, DDL, secrets ni canvis de dades.

## 2026-12-29 · UC-107: missatge explícit de matrícula duplicada (ACORDADA)
[DEC-UC107-MISSATGE-DUPLICAT-2026-12-29-01](DEC-UC107-MISSATGE-DUPLICAT-2026-12-29-01.md): Meriem aprova l'avís explícit al POST ordinari CURS, només HTTP 409 i duplicat confirmat. Sense codi ni referència visible, log privat preservat, header de màquina compatible, cap canvi de predicat, flags o desplegament. Node de contracte PASS, PHP/DEV NV.


### 29/12/2026 · DEC-FAC044-VERIFICACIO-PERMISOS-DEV-2026-12-29-01

[Verificació real després de #2754 i cobertura per canal](DEC-FAC044-VERIFICACIO-PERMISOS-DEV-2026-12-29-01.md): permisos corregits 0550/0440, owner LOADED, parell DEV i mutex correctes. PROOF_MISSING, índex estricte absent, 15 drafts sense acreditació demostrada; fitxa 401. Correctiva validador: totes les parelles grup/canal aplicables, proves locals PASS. Cap relaxació, flag ni DDL; candidat FTP/HTTP NV, escriptors i titularitat pendents.

### 29/12/2026 · DEC-UC004-CHECKOUT-ORIGIN-2026-12-29-01

[Checkout, collation i estat real UC004](DEC-UC004-CHECKOUT-ORIGIN-2026-12-29-01.md): log CHECKOUT:30 i 1267 físics, Origin/CSRF preservats, política same-origin només al terminal de factura i sense referrer extern, comparació binària de UUID, estat A2026/2967 còpia SENT/primari PENDING/link absent. Resultat de lectura amb actualització acotada i diagnòstic de caller del 409; no prova de resolució de publicació, 11 Node PASS, Chromium SKIP, PHP/Apache/MySQL/HTTP/FTP NV. Cap flag, DDL, secrets, enviament manual o reemissió.

### 29/12/2026 · DEC-FAC044-ESQUEMA-WEB-ORIGINAL-2026-12-29-01

[Esquema WEB original i abast real](DEC-FAC044-ESQUEMA-WEB-ORIGINAL-2026-12-29-01.md): acord explícit de Meriem, perfil FAC044_WEB_SCOPE_V1 separat, totes les taules/identitats transaccionals, cens exacte IDPAG i edició única real sota locks existents, CUR010 estricte intacte. Sessió DEV restaurada, 12 inscripcions i imports pendents visibles, IA 80 EUR cobrats/reservats però saldo encara REVIEW de procedència. Proves locals PASS; nou candidat FTP/HTTP/MySQL NV. Fonts de titularitat i casos d'escriptors reals pendents de verificació. Cap DDL, flag, secret ni moviment.


### 29/12/2026 · DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01

[Conciliació cadena fiscal DEV](DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01.md): Meriem autoritza recuperació i revisió en mode transitori, cap flag. Àncora 36, màxim 29, registre 36 absent; diagnòstic SQL només lectura i verificador UC035 privat amb àncora original, restauració exclusiva d'evidències completes acreditades. 36 PASS SQLite + regressió predecessor PASS; cerca DEV de lectura respon, sessió phpMyAdmin tancada; dades, MySQL, FTP i E2E no verificats. No s'ha modificat la cadena ni activat cap flag; NO GO de l'emissió.


**Actualització DEV de DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01:** Meriem confirma eliminació expressa de dades de prova; nova lectura cap/màxim/comptatge 32/32/32, 30–32 PENDING, hash complet i origen del canvi de cap pendents. Preview fiscal real MICRO 70 − 14 = 56 €, EXEMPT E1 IVA 0,00 €, PDF de mostra disponible i previsualització de correu. No s'ha emès ni enviat. No restaurar l'interval antic sobre estat nou, cal comprovar cues/dependències i atribució. Flags intactes.

### 29/12/2026 · DEC-WEB-LECTURES-PUBLIQUES-2026-12-29-01

[Separació de lectures WEB i verificació d'escriptors](DEC-WEB-LECTURES-PUBLIQUES-2026-12-29-01.md): acord Meriem; sessió i statements READ ONLY encapsulats, metadades, catàlegs, models, AJAX i preflight, diagnòstic segur i mirall PAY. Guards d'escriptura i mode transitori preservats. Cap flag, DDL, permisos ni desplegament; MySQL/HTTP DEV NV.

### 29/12/2026 · DEC-UC004-EXCLUSIO-ORIGEN-RECOVERY-2026-12-29-01

[Recuperació acotada d'exclusió original UC004](DEC-UC004-EXCLUSIO-ORIGEN-RECOVERY-2026-12-29-01.md): només V7 original íntegre pendent, sota propietari i gate existents, reclamació fiscal exclusiva i cap altre enllaç/arrel/intent/moviment. Conserva l'exclusió INVOICE_COVERAGE, rebutja qualsevol altra causa i impedeix reiniciar una versió amb historial existent. 60 assertions PHP WASM, 3 regressions i 4 lints PASS locals; 409 real A2026/2967 encara no correlacionat amb caller, MySQL/HTTP/FTP/SMTP/Redsys NV. Cap flag, DDL, reemissió o modificació de dades.


### 29/12/2026 · DEC-SIF-DEV-VERIFICACIO-CUES-HASH-2026-12-29-01

[Verificació global de cues i hashes](DEC-SIF-DEV-VERIFICACIO-CUES-HASH-2026-12-29-01.md): ampliació només lectura del CLI privat amb UC035, HashCalculator i consistència terminal AEAT en una mateixa transacció; detecta còpies alterades, cues orfes/duplicades, intents incongruents, REVIEW i evidència terminal absent. 16 + 36 tests SQLite PASS; phpMyAdmin PAY DEV sense sessió autoritzada, hashes/cues reals i emissió NV, previsualització MICRO disponible. Cap canvi dades/flags/ACL/runtime; NO GO fins a verificació real.


### 29/12/2026 · DEC-SIF-DEV-PREFLIGHT-FISCAL-SENSE-PHPMYADMIN-2026-12-29-01

[Preflight fiscal PAY DEV sense phpMyAdmin](DEC-SIF-DEV-PREFLIGHT-FISCAL-SENSE-PHPMYADMIN-2026-12-29-01.md): Meriem prohibeix accedir-hi. Ampliació del preflight temporal autoritzat existent amb selector fix i token existent, schema sif_dev, transacció consistent read-only i auditors canònics de cadena/cues/intents/dependències; no ruta pública nova ni flags. 42+16 PASS fixtures i 12 comprovacions estàtiques, lint PASS. Preflight anterior FAC044 i draft MICRO observats, nou selector FTP/HTTP/MySQL i emissió real NV; no GO.

### 29/12/2026 · DEC-UC006-INDIVIDUAL-SPECIALIST-LEASE-2026-12-29-01
[Baixa individual especialitzada PACK/GRUP/USOC](DEC-UC006-INDIVIDUAL-SPECIALIST-LEASE-2026-12-29-01.md): transport HMAC i ACL original, lease individual sense marcador CUR010, exclusió de tota la família, connexions centrals DEV i prova real FAC044 preservada; 29 assercions PHP i lint 12 fitxers. DEV 125448 llegida abans del canvi, sense mutació; FTP, acreditacions i execució NV. Cap flag ni usuari nou.

### 30/12/2026 · DEC-CUR010-CENS-RECUPERACIO-CUR002-2026-12-30-01

[Recuperació del cens i consulta exacta](DEC-CUR010-CENS-RECUPERACIO-CUR002-2026-12-30-01.md): LOGO ref. 1cd8694fc0821fe0; fets de l’arrel preservats, diferència per ID, conciliació només de fills originals verificats i tancament/avisos bloquejats amb excedents actius. CUR-002 lectura sense mysqlnd, fonts parcials i cens sense D. Proves locals; tractament dels excedents, FTP/DEV/MySQL/Moodle/SMTP NV. Sense flags ni SQL.

### Seguiment DEC-CUR013-AVISOS-2026-12-30-01 · auditoria posterior al 503

La responsable demana completar la implementació i integrar a main, amb el disseny comú. Es conserva el contracte aprovat. [Auditoria i evidència](../../intranet/docs/cur013-auditoria-2026-12-30.md). GET DEV va retornar 503 RENDER; sense log correlacionat no s’acredita causa física. Codi revisat, proves locals PASS. Cap flag ni SMTP real, hosting pendent.


### 30/12/2026 · DEC-CUR010-RELECTURA-REBUTS-I-ACK-2026-12-30-01

[Relectura independent i reconciliació del rebut acadèmic](./DEC-CUR010-RELECTURA-REBUTS-I-ACK-2026-12-30-01.md): fallada semàntica de fill no oculta rebuts germans; només ACK original amb readback WEB complet i independent PAY; dates històriques a mitjanit; cap replay, flags, SQL ni mutació DEV. Proves locals, DEV/FTP/Moodle/SMTP NV.

### 30/12/2026 · DEC-INTRA-FAC036-REVISIO-COMUNA-2026-12-30-01

[Resum fiscal i revisió comuna](DEC-INTRA-FAC036-REVISIO-COMUNA-2026-12-30-01.md): aprovació explícita de Meriem; component únic FAC-010/011/036, mateix estil i confirmació del pas 4 abans del correu, columnes només si acreditades, PDF i imports originals. Revisió obsoleta o correu no acreditat no permeten emetre. 8 suites Node PASS (Chromium SKIP), sintaxi JS PASS; PHP linter absent, només HTML modificat. Candidat main, FTP/DEV/MySQL/HTTP i paritat visual real NV. Cap flag, ACL, DDL, API ni escriptor modificat.

**Retest físic DEV 30/12:** [evidència](DEC-INTRA-FAC036-REVISIO-COMUNA-2026-12-30-01.md), #2817 main i pujada confirmada per Meriem. Dues previsualitzacions reals SIF (CURS pendent i independent QA, 70 − 14 = 56 €, IVA 0 €), paritat desktop exacta dels estils mesurats, descàrregues PDF, mostres CONTACT/GESTIO i reinici de casella en reeditar PASS. Avís de fitxa independent sense província, sense desar-la. Cobrament ja facturat identificat, cap duplicació. Emissió, cobrament nou, SMTP, mòbil, PRE/PROD, hashes FTP i MySQL NV; cap flag.

### 30/12/2026 · DEC-INTRA-FAC036-CERCA-FILTRES-2026-12-30-01

**Acord exprés de Meriem:** cerca única FAC-036 amb Totes (per defecte), Pendents i Existents; filtre validat servidor i consulta unificada, mateix àmbit comercial, selecció històrica i ACL/gates. SUPERADA PARCIALMENT la presentació de cerca històrica separada de DEC-INTRA-MANUAL-PARITAT-2026-12-28-01. [Decisió, contracte, proves i FTP](DEC-INTRA-FAC036-CERCA-FILTRES-2026-12-30-01.md). 8 Node i 3 PHP WASM sense BD PASS, 4 lints PHP i JS syntax PASS, MySQL/HTTP/visual/FTP NV; cap flag ni canvi fiscal.


### 30/12/2026 · DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01

**ACORDADA per Meriem:** factura exclusiva de 180 €, devolució parcial de 60 € → rectificativa −60 € i 120 € protegits a l'original. [Decisió](DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md). Supera parcialment -28-03 en l'emissió ordinària individual confirmada, F1 exempta i cobrament íntegre directe; UC074/UC005, tramitació original immutable, reserva FAC044 posterior i cap retorn/traspàs real. CUR010 intacte. Imports fraccionats amb deute, factura prèvia impagada i especialistes mantenen revisió. Criteri PENDENT VALIDACIÓ FISCAL, DEV NV, cap flag.


### 30/12/2026 · DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01

**Acord exprés de Meriem:** recuperar assumptes, HTML i variants originals d'alumnes i tutors, resguards i signatura corporativa. [Decisió](DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01.md). SUPERADA PARCIALMENT DEC-CUR013-AVISOS-2026-12-30-01 en la còpia independent i lectura de resposta històrica. DEV només QA, reserves anteriors intactes, cap enviament retrospectiu, pas parcial en revisió, no activar flags. PHP WASM i Chromium sintètics PASS; SMTP, MySQL, FTP i DEV amb aquesta versió NV.

**Seguiment visual CUR-013 30/12/2026:** a petició expressa de Meriem, restaurats format d'hora, apòstrofs i puntuació originals, signatura coincident i 20/20 comparacions Chromium (10 casos, 2 amplades; imatges locals). Es conserva el termini explícit del recordatori i el contracte de tramesa. [Evidència i FTP](../../intranet/docs/cur013-auditoria-2026-12-30.md). Recepció a la bústia NV, cap flag ni nou SMTP.

**30/12 · Seguiment AL012, DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01 i DEC-FRAC-2026-10-11-01/05:** [aclariment fraccionament](DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md#3012--aclariment-tècnic-primera-fracció-facturada-versus-factura-anticipada). Mateix criteri aplicat a una única factura íntegrament cobrada encara que el curs no estigui pagat íntegrament; original = cobrament, original <= preu. Preu no facturat no entra a la rectificativa. La responsable no ha decidit l'extinció del deute facturat anticipadament: PENDENT DE DECISIÓ; accés fiscal contextual i comprovació amb document real, no automatització del pendent. PENDENT VALIDACIÓ FISCAL, QA local PASS, DEV NV, cap flag.

### 30/12/2026 · DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01

**ACORDADA expressament per Meriem:** el journal INTRA de Consulta alumne reutilitza les credencials de intra_dev, sense crear compte ni triplet addicional. [Contracte](DEC-INTRA-STUDENT-JOURNAL-REUSE-2026-12-30-01.md). **SUPERADA PARCIALMENT** DEC-INTRA-STUDENT-JOURNAL-OWNER-2026-12-28-01 només en la independència del compte; sessió autocommit separada, entorn/taula exactes, UNKNOWN, locks, CAS, ACL i secrets criptogràfics intactes. Codi candidat, 76 Node, 14 PHP de configuració i suites d'edició i projecció PASS; [evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-consulta-informacio-reutilitzacio-intra.md). Cap flag ni secret físic modificat; FTP, MySQL i DEV nou NV.


### 30/12/2026 · DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01

[Acord Meriem: reutilitzar compte WEB existent UC071](DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01.md). SUPERADA PARCIALMENT l'exigència de credencial exclusiva COURSE_CHANGE_INTRA de DEC-SIF-ESCRIPTORS-DEDICATS i DEC-INTRA-TABLE-OWNERSHIP; mateixa frontera DEV, sessió i 15 SQL natius amb EXPLAIN sense DML, control d'aplicació no aïllament físic del compte. Es mantenen SIF/allocator, mode transitori i ACL. Node PASS, PHP/MySQL/HTTP/FTP NV. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-web-reuse-v928.md).


**30/12 · Seguiment AL012 (correcció tècnica, sense nova regla fiscal):** [recuperació de proposta UC074 sense efecte](DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md#3012--recuperació-tècnica-de-proposta-fiscal-sense-efecte). Revalidació de PROPOSED/REVIEW_REQUIRED sota mateixa identitat i intent, amb bloqueig, fingerprint i auditoria; no renovar casos confirmats/incerts/completats. QA local PASS; DEV NV i pendent validació fiscal; cap flag.


### 31/12/2026 · Revalidació UC071 V9.32 DEV: confirmació elegible habilitada

[Revalidació real](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-v932-qualificacio-av-compatibilitat.md#revalidació-31122026-després-de-restaurar-lestructura-dev). Després de manteniment comunicat, historial i Continuar restablerts. MICRO→MED 56→72 € (10 € WEB pagats, 62 € pendent previst) arriba a revisió però conserva bloqueig d'evidència econòmica; CNV→MED 80+20=100 € amb 0 € pagats i factura prèvia arriba a confirmació habilitada. NOTICE_WEB_SOURCE/NOTICE_2 i error d'historial no observats. Resta proveïdor privat d'execució no qualificat i evidència fiscal/Moodle; preflight no equival a tancament. Sense confirmació efectiva, escriptures, efectes o flags. No nova decisió funcional ni fiscal; NO GO terminal.

### 30/12/2026 · Reprova V9.32 DEV després de manteniment comunicat

[Reprova DEV posterior al manteniment](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-v932-qualificacio-av-compatibilitat.md#reprova-dev-posterior-al-manteniment-comunicat). La responsable comunica que la taula INTRA no existia i que no hi ha registres a la font WEB. Nova prova autenticada: oferta MICRO→MED Febrer 2027 seleccionable, origen 56/10/46 €, però canvi en curs UNAVAILABLE, historial pendent de verificar, UNRESOLVED_FEE_HISTORY i Continuar desactivat. No s'ha pogut requalificar NOTICE_WEB_SOURCE/NOTICE_2; no inferir tall correcte ni causa física concreta. Codi UC071 sense canvis respecte main de #2962: les lectures Progress/FeeHistory consulten diaris WEB acadèmics, no el d'avisos. Comprovar ubicació/motor i metadades i conservar historial original, no nous diaris buits ni bypass. NO GO.

### 30/12/2026 · Revalidació real UC071 V9.32: font WEB activa i diari INTRA no resolt

[Evidència V9.32 DEV](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-v932-qualificacio-av-compatibilitat.md#revalidació-real-dev-posterior-a-la-fusió). V9.32 publicada i PHP respon amb diagnòstics tipats nous: NOTICE_WEB_SOURCE i NOTICE_2 · 1146. Selecció i revisió parcial WEB MICRO→MED 56→72 €, amb 10 € projectats i 62 € pendents, observades. Confirmació desactivada; SIF/Moodle/execució/correus NV. No confondre pujada de PHP amb tall físic de BD: cal diagnosi de metadades i procediment manual autoritzat de còpia/reconciliació/arxiu del diari UC071, sense recrear resguards ni retirar gates. NO GO. Cap canvi de decisió o de runtime.

### 30/12/2026 · UC071 V9.32: correcció de qualificació del diari INTRA

[V9.32: qualificació real del diari d’avisos](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-v932-qualificacio-av-compatibilitat.md). Petició de Meriem de resoldre el bloqueig persistent. Es conserva DEC-INTRA-UC071-NOTICE-OWNER i tots els controls: EXPLAIN literal només després dialecte/pla buit de dos SQL INTRA, SELECT FOR UPDATE real amb rollback obligatori, marca de coherència PHP i errors de propietari no emmascarats. Cap DML de prova, grants, flag ni canvi d'imports; V9 intacta. Node PASS, PHP/DEV candidat NV. Causa física encara no confirmada, NO GO terminal.

### 30/12/2026 · Revalidació posterior UC071 V9.31 DEV

[Revalidació V9.31 real i triatge PHP](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-dev-v930-diagnosi-v931.md). Etiqueta pública V9.31 ja observada; previsualització impagat 72→72 operativa, confirmació igualment desactivada amb NOTICE_JOURNAL genèric sense referència. PHP efectiu i causa no acreditats; contrast log privat de l'etapa, fitxers efectius i metadades de només lectura abans de qualsevol canvi. Sense nova decisió, codi, flags ni efectes. NO GO.

### 30/12/2026 · Seguiment UC071 V9.30 DEV i candidata V9.31

[Reprova DEV i diagnosi independent](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-dev-v930-diagnosi-v931.md). V9.30 servida, selecció i revisió real en impagat (72→72) i parcial WEB (56→72; 10 projectats i 62 pendents), disseny i imports verificats fins revisió. Ambdós bloquejats amb NOTICE_JOURNAL, cap confirmació/efecte. V9.31 separa tall WEB de comprovacions INTRA, refereix errors finits i admet fallback de lectura amb lock només davant dialecte EXPLAIN o pla buit, rollback sense DML. No canvia DEC-INTRA-UC071-NOTICE-OWNER, via SIF, guardes, flags o fiscalitat. Node PASS, PHP/MySQL/DEV candidat NV. NO GO terminal.

### 30/12/2026 · DEC-INTRA-UC071-NOTICE-OWNER-2026-12-30-01

[Acord Meriem: WEB utilitza el compte INTRA existent per al diari INTRA](DEC-INTRA-UC071-NOTICE-OWNER-2026-12-30-01.md). SUPERADA PARCIALMENT l'obligació de compte/transacció cross-schema per a UC071 INTRA impagat; 13 DML WEB + 2 INTRA, preflight per propietari, resguard INTRA prèviament compromès i bloquejat durant CAS ACK WEB, sense dues escriptures/commits distribuïts. Via COURSE_CHANGE_SIF i altres propietaris intactes. Node PASS, PHP/MySQL/HTTP DEV NV. [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-notice-owner-v930.md).

### 30/12/2026 · Evidència DEV V9.29 UC071 (NOTICE_2 · 1142)

[Reprova real i resolució operativa proposada](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-dev-v929-notice-permission.md). V9.29 servida; selecció dinàmica, 72 € pendents, gestió 0 i revisió operatives. Confirmació desactivada: MySQL denega el probe UPDATE del diari INTRA al principal WEB existent. No s'ha confirmat, escrit ni enviat res. Pendent contrastar permisos mínims del compte existent; si no es poden assignar, decisió explícita necessària abans de canviar l'atomicitat de DEC-INTRA-TABLE-OWNERSHIP i DEC-INTRA-UC071-WEB-REUSE. Cap grant, flag, canvi de propietat o desplegament executat. AL-010/AL-011: PARCIAL, NO GO execució.

### 30/12/2026 · Seguiment tècnic DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01 (V9.29)

[Reprova DEV i correcció de qualificació](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-uc071-dev-preflight-v929.md). V9.28 observada: selecció i revisió en casos impagat i pagat, bloqueig WRITER_SESSION_UNAVAILABLE reproduït; no es confirma ni es tramita cap operació. V9.29: mode estricte només de sessió si manca, àlies de lectura només davant errno 1193, contrast real EXPLAIN intacte i diagnòstic acotat; release privada SIF reconciliada (18 fitxers, nou guard i hashes de Notice/MailSMTPComvive). Node PASS; PHP/MySQL/FTP candidat NV. No canvi de propietat, grants, flags ni decisió fiscal.


**30/12 · Seguiment AL-008/AL-025/FAC-044 (lot fiscal mixt, correcció tècnica):** continuació de DEC-INTRA-FAC044-NATIVE-FISCAL-PRODUCER-PARTICIO-2026-12-27-01 i DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01, sense nova regla de titularitat ni d'emissió. El pare signat pot combinar V1 amb F1 de destí existent dedicada i V3 amb rectificació UC074/005 i F1 noves dedicades, només destí ordinari i documents independents entre orígens. Validació de capacitat conjunta i del sostre facturat brut abans de cada efecte fiscal; abast V1 immutable, només s'exclouen de l'empremta les F1 V3 recuperades per clau i payload natius. PREPARED/READY del pare i de tots els fills; V1 no emet cap document; un únic lot monetari i PREPARE/ACK WEB. No s'adopten F1 alienes, no es relaxen les guardes ni s'activen flags. Si una interrupció canvia l'abast V1, REVIEW sense executar diners; no es garanteix reversió automàtica de documents fiscals ja emesos. V2+V3, originals fiscals compartits, reassignació de quota USOC entitat i nova F1 USOC sense rebut natiu continuen pendents. PENDENT VALIDACIÓ FISCAL i DEV físic. Proves de contracte/journal local: 108 productor i 66 multiorigen, regressions PHP i Chromium wallet en tres mides PASS; no equivalen a emissió ni traspassos reals. Dues proves transversals ja fallaven al main c18c843dcb (transport de família històrica i avís/atribut Moodle); no s'han modificat altres apartats.


### 30/12/2026 · CERTIFICATE INTRA DEV: reutilització del compte WEB existent

[DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01](DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01.md) · Autorització Meriem («adapta»). Adaptació del propietari lògic exclusiu de certificats a la connexió WEB canònica de DEV amb sessió privada, EXPLAIN natiu i CAS OBS CERT. Sense aïllament físic de privilegis ni nous grants, secrets, flags o desplegaments; PRE/PROD i altres propietaris intactes. 108 contractes Node + async-race PASS; CI i acceptació hosting pendents. NO GO operatiu fins PDF i journal DEV verificats.

### 30/12/2026 · CUR-012/CUR-013 · Auditoria de paritat amb l'original

[Informe de paritat](../../intranet/docs/cur012-cur013-auditoria-paritat-2026-12-30.md): shell i lectura/previsualització DEV acreditats, variants CUR-013 documentades; projecció QA i import registrat CUR-012 corregits sense canviar transport ni gates. **PENDENT DE DECISIÓ** recuperar l'alta/edició de resposta específica CUR-012 i el correu de «Resposta enregistrada», mantenint la nota separada de les observacions de matrícula, resguard i QA; no sobrescriure la regla existent sense aprovació. Cap flag, SMTP ni canvi de dades; nova versió FTP pendent.

### 30/12/2026 · DEC-UC004-GRUP-DENEGACIO-SIGNADA-2026-12-30-01

[Continuïtat UC004 i denegació UC088 acreditada](./DEC-UC004-GRUP-DENEGACIO-SIGNADA-2026-12-30-01.md): informe 17:01 CET amb 3 WAIT_SETTLEMENT, un caller de família bancària i dos de cobertura completa. Reús exclusivament de la denegació TPV definitiva signada de GRUP UC088 amb custòdia/request íntegres, sense cobrament ni nova autorització, sota controls existents. No es retira cap verificació de cobertura. 23 asserts PHP WASM, 3 regressions i 4 lints PASS; A2026/2967 ACTIVE/SENT, dades específiques i FTP/MySQL/SMTP/TPV DEV NV. Cap reemissió, flag ni DDL.


**30/12 · Seguiment AL012, correcció tècnica dels refusos fiscals:** [precomprovació dels propietaris UC074/UC005](DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md#3012--precomprovació-i-refusos-dels-mateixos-propietaris-fiscals). Sense canvi de regla fiscal, flags o ACL: distingir configuració/permís/gate existent i comprovar-lo abans de congelar una proposta fiscal nova. Absència d'efecte i conciliació de casos iniciats preservades. Pendent validació fiscal; DEV de v34 NV.

### 30/12/2026 · DEC-CUR012-RESPOSTES-2026-12-30-01

**ACORDADA per Meriem:** recuperar la resposta específica original, correu i resguard. [Decisió](DEC-CUR012-RESPOSTES-2026-12-30-01.md) i [dossier](../../intranet/docs/cur012-respostes-2026-12-30.md). SUPERADA PARCIALMENT la limitació de lectura històrica de DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01; resolta la decisió pendent de #2873. Journal privat versionat, independent de WEB, ACL i gates QA existents; no natural, DDL, canvi de flag o marca. PHP WASM i Chromium PASS; DEV encara desplega 20261230d, FTP/SMTP del nou circuit NV.


### 30/12/2026 · DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01

**ACORDADA en l'abast rectificatiu DEV** per Meriem, que demana no duplicar `SIF_UC074_CLASSIFICATION_WRITE_ROLES` quan ja té el permís de rectificació. [Decisió](DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01.md). **SUPERADA PARCIALMENT PER** aquesta decisió DEC-UC074-APROVACIO-ROLS-2026-10-24-01 només en recorreguts rectificatius acotats DEV amb llista UC074 buida. Revalida el rol UC005 actual, conserva llista explícita, confirmació humana, gates i autoritats de la resta. 41 proves d'autorització i 7+12 suites regressió PASS; DEV després de desplegament NV, no GO ni flags.


### 30/12/2026 · DEC-WEB-PREU-SENSE-ESPERA-2026-12-30-01

- **ACORDADA:** Meriem, 30/12/2026, «Eliminar l'espera artificial de tres segons. -> fem-ho».
- **Problema:** `calcularPreuSenseCodiPromo()` retardava 3.000 ms el render de l'import ja rebut en el canvi d'edició i obria un modal de càrrega després de rebre la resposta.
- **Regla:** actualitzar el preu immediatament si la resposta és vigent i vàlida, mantenint el comportament existent de l'avís i la confirmació. Es descarta ajornar artificialment el resultat o suprimir les verificacions comercials/fiscals. Es conserva la comprovació de versió, el tractament d'errors i la revalidació del servidor.
- **Abast:** `web/public/js1619773569/mostrarInscripcions.min.js`, el seu mirall `sif/private/checkout-release/js1619773569/mostrarInscripcions.min.js` (preservant les diferències prèvies), SHA-256 al manifest PAY i prova `web/tests/uc020-price-no-artificial-delay.test.cjs`. UC-020 / UI de matrícula CURS. Sense canvis a INTRANET, BD, flags o regles dels descomptes. Dedupe AJAX i optimització SQL són propostes pendents de decisió, no implementades.
- **Proves:** Node natiu: sintaxi dels dos JS i regressió aïllada de render directe, avisos, import igual, obsolescència, resposta invàlida i HTTP 503; SHA-256 del mirall PASS. No acredita navegador real ni latència de DEV. Desplegament FTP i verificació DEV/PRE pendents.


### 30/12/2026 · DEC-UC004-RESULTAT-CUSTODIA-2026-12-30-01

[Custòdia i horari del resultat UC004](DEC-UC004-RESULTAT-CUSTODIA-2026-12-30-01.md). Verificació visual DEV del shell i passos 1/5; factura original emesa, PDF i ACK correctes, primari/enllaç pendents. Correctiva de fetch PDO silenciós, historial orfe, expiració i reintent original acreditat, sense cap canvi de política de publicació ni flag. 15 Node, 19 asserts PHP WASM i quatre regressions PASS; FTP, ACTIVE/SENT i causa residual pendents. No reemissió.

### 30/12/2026 · DEC-WEB-PAY-MAILCONFIG-2026-12-30-01

**ACORDADA per Meriem:** [MailConfig de confirmacions WEB/PAY](DEC-WEB-PAY-MAILCONFIG-2026-12-30-01.md), Workspace relay IP per @prisma.cat i Comvive autenticat per @formacio.prisma.cat, sense contrasenyes Workspace, sense fallback ni flags. **SUPERADA PARCIALMENT** DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01 només pel transport fix. Preserva perfils, plantilles, contracte de pagament, diari i controls; mirall PAY alineat. Proves locals PHP WASM/Node i PDO sintètic PASS; MySQLi CLI i hosting SMTP/QA/FTP NV. Cap alta/cobrament/reintent ni canvi fiscal.


### 30/12/2026 · DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01

[Excepció administrativa WEB DEV de Consulta informació](DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md). **ACORDADA expressament** per Meriem: reutilitzar el compte WEB existent amb sessió verificada, SQL tancat, CAS i auditoria obligatòria només per a dades personals, observacions i reclamacions. Supera parcialment l'exclusivitat física de DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01; resta de propietaris i flags intactes. Journal INTRA i evidències V1 preservats; clau de pagament encara pendent de decisió. 79 Node i PHP WASM PASS, qualificació MySQL/HTTP i desament real pendents.

### 30/12/2026 · DEC-CUR013-QA-VARIANTS-FICTICIES-2026-12-30-01

**ACORDADA per Meriem:** comprovar les dues vies de dues alternatives amb dades fictícies, només SMTP QA real. [Decisió](DEC-CUR013-QA-VARIANTS-FICTICIES-2026-12-30-01.md). Acció acotada al POST CUR013 autenticada, casos constants, constructor compartit i reserva de QA independent, cap matrícula/observació real ni bandera. PHP WASM i lint PASS; FTP i quatre acceptacions SMTP físiques pendents.

**Seguiment 30/12/2026:** verificació en DEV real: 2/2 + 2/2 SMTP QA acceptats per les dues variants fictícies (avisos i resguards), set estats previs intactes, cap flag ni destinatari natural. Recepció física a bústia NV; HTML referencia a malgrat comportament corregit i main b. [Evidència i límits](../../intranet/docs/cur013-auditoria-2026-12-30.md). Sense canvi de decisió ni runtime.


### 30/12/2026 · Reprova i correctiva CURS/agrupades DEV

[DEC-WEB-PAY-MAILCONFIG-2026-12-30-01](DEC-WEB-PAY-MAILCONFIG-2026-12-30-01.md): evidència HTTP real CURS commit=1, MySQL 2014 en INSERT auxiliar; PACK preflight d'enllaç sense COMMIT; GRUP 503, recuperació no concloent. Correcció de cicle de cursors CURS i lectura FEUSOC abans d'efectes, diagnòstic tancat PACK/GRUP sense alterar gates ni criptografia. Proves locals PASS; FTP, lliurament a QA i confirmació de pagaments reals pendents. No esborrar matrícula ni repetir intents incerts.


**Verificació addicional DEC-WEB-PAY-MAILCONFIG-2026-12-30-01:** INTRANET DEV confirma la matrícula sintètica 125471 i IDPAG 3000064, 70 EUR pendents, sense factura ni pagament; no repetir. REGAL 60 EUR, previsualització PASS, submissió incerta ref 2f571860e3562f27. Afegit preflight SMTP DEV i font/SQLSTATE segurs, sense canvi de gates ni transport. 4 PHP parse, 7 casos preflight i verificació mirall PASS; causa hosting REGAL i pagaments reals no acreditats. No reintentar ni esborrar dades incertes.

### 30/12/2026 · DEC-UC118-GROUP-DRAFT-CONTINUITY-2026-12-30-01
[Continuïtat dels participants GRUP](./DEC-UC118-GROUP-DRAFT-CONTINUITY-2026-12-30-01.md): encàrrec de Meriem; draft UC118 separat de la clau legacy, persistència de sessió abans de l'ACK i protecció de recompte regressiu. Reproducció DEV anterior 3→0; causa exacta de hosting NV. Proves de sessió PHP WASM i regressions JS PASS; FTP i nova prova DEV pendents. Cap canvi comercial, fiscal, DDL, flag o cobrament.


### 30/12/2026 · DEC-UC118-GROUP-PARTICIPANT-VIEW-2026-12-30-01
[ACK de participants, canal i document GRUP](./DEC-UC118-GROUP-PARTICIPANT-VIEW-2026-12-30-01.md): encàrrec de Meriem; llista/recompte retornats després de persistir, sense segona lectura de formulari, canal i Altres restaurats, etiqueta de document real. Proves locals de 5/10 PASS; relectura DEV anterior bloquejada, nova candidata FTP i verificació HTTP pendents. Cap flag ni canvi fiscal/comercial.

### 30/12/2026 · DEC-CUR010-AVISOS-ORIGINALS-2026-12-30-01

[Destinataris i resguards originals CUR-010](DEC-CUR010-AVISOS-ORIGINALS-2026-12-30-01.md): plantilla acadèmica original, avisos i resguards separats al pagador acreditat, correu personal opcional de tutor invàlid no bloquejant, nova adreça resguard.secretaria@prisma.cat, segells anteriors intactes. Mode transitori, cap flag; cinc suites locals, DEV pendent.

### 30/12/2026 · DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01

**ACORDADA expressament per Meriem:** «poden ser diferents. [...] Elimina el bloqueig i la confirmacio». Un sol correu a facturació WEB/PAY (CURS, PACK, GRUP i per receptor); no reentrada a facturació ni comparació general del titular/dades fiscals de les factures anteriors a la revisió, intent Redsys i liquidació CURS. Es manté la verificació de l'assignació de la factura efectivament cobrada, la integritat de documents emesos, IDPAG/DS_ORDER, sessió i gates. Inscripcions no afectades. [Decisió, proves i límits](DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.md). PENDENT VALIDACIÓ FISCAL de casuístiques contractuals. Proves locals PASS amb PHP WASM i Node (vegeu document); DEV/FTP/TPV NO verificats. Cap flag ni DDL.

**30/12 · Seguiment AL-008/AL-025/FAC-044 (V2+V3, reserva durable i revisió visual):** continuació tècnica de DEC-INTRA-FAC044-NATIVE-FISCAL-PRODUCER-PARTICIO-2026-12-27-01, DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01 i lot mixt #2870, sense nova regla fiscal ni nova titularitat. Un pare signat amb destí ordinari i documents independents pot combinar V1 (cobertura existent), V2 (rectificativa i F1 reals ja acreditades) i V3 (propietaris UC074/005 + InvoiceService). V2 revalida facts, claims, abast i reserva originals exactes al PREPARED; només V3 confirma/emetrà documents. Tots els fills, també V1, comproven partició i conjunt complet de reserves del request, import, actor, causa, hash i env abans d'avançar/READY; comparació canònica de JSON per al MySQL que reordena claus. Un únic lot monetari i PREPARE/ACK WEB; capacitat conjunta i sostre brut #2870 intactes. La revisió mostra l'import de preparació fiscal per origen i la cobertura ja existent, sense presentar el total com a nova emissió; revalidació i fixació del repartiment i del pla fiscal després d'una confirmació incerta. Sense CSS, flags, DDL, ACL o nous propietaris. Si un altre efecte canvia l'abast, REVIEW sense repetir ni revertir automàticament la fiscalitat. Documents fiscals d'origen compartits entre diversos fills, nova F1 USOC sense rebut natiu i reassignació de quota USOC entitat continuen pendents; no convertir la quota en diners de l'alumne. PENDENT VALIDACIÓ FISCAL. Proves de contracte/journal local: 146 productor, 66 multiorigen, 249 lliure, 58 guardes de transacció i regressions PHP; 8 suites JS, Chromium a 1280/768/390/320 px inclosa preparació mixta i reintent. Dos contractes transversals ja fallaven al main a96c15ddf0 sense pegat (avís/atribut Moodle i transport família històrica); no tocar-los aquí. DEV físic candidat, emissions, MySQL i traspàs real NV; cap desplegament ni flag. Per publicar el candidat coordinadament, PAY: els tres serveis StudentWalletDirectTransfer, StudentWalletFiscalProducer i StudentWalletMultiOriginTransfer; INTRA: IntranetEnrollmentWalletReader, alumnes-mostrar-alumne.php i JS amb la versió wallet-multi-fiscal-split-20261230. No requereix canvis addicionals de configuració.

## 2026-12-30 · DEC-MIG-WEB-REUSE-2026-12-30-01

**ACORDADA expressament per Meriem:** reutilitzar credencials WEB existents per al migrador incremental exclusiu DEV, sense flags ni migrar. [Decisió i límits](DEC-MIG-WEB-REUSE-2026-12-30-01.md) · [Procediment](../../sif/private/migration/lots/README.md). Catàleg i preflight EXPLAIN natiu tancat, verificació de l'SQL real només dins d'un futur apply autoritzat, conservant lector general PAY, permisos, proves, pins i controls originals. No aïllament físic certificat ni GO. PHP WASM PASS, qualificació física nova i execució pendents.

**30/12 · Seguiment AL-008/AL-025/FAC-044 (V2 coordinat amb factura d'origen compartida):** desenvolupament tècnic acotat de DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01 i DEC-INTRA-FAC044-FAMILIA-FISCAL-CONSUMS-2026-12-27-01, sota el mateix mandat de Meriem; no nova regla fiscal ni titularitat. Un pare íntegrament V2, destí ordinari i fonts PACK/GRUP amb mateix IDPAG i cens complet pot proposar i traspassar lots directes de línies diferents de la mateixa F1 original si cada fill té R per diferències, classificació, línia de matrícula i F1 de destí pròpies. El conjunt signat de R és exactament el sufix complet de la cadena nativa comprovada amb UC004 o SPECIALIST_LINE_CHAIN_V1; la comprovació de cada reducció usa l'estat anterior a la seva R, no el brut ni l'últim saldo. Cap R/classificació/F1 o lot repetit i cap document de destí que sigui font. La mateixa prova es rellegeix en confirmar, dins una sola transacció SIF i PREPARE/ACK WEB; manté els claims, les reserves i el replay. V1, V3 automàtic, compensació entrant o línia física comuna, R única per diversos membres, destí especialitzat i lots amb documents no independents fora del cas acotat continuen REVIEW. En revisió monetària el proxy valida el nombre de factures d'origen compartides; el modal les distingeix de nova emissió i no permet canviar aquest nombre en reprendre confirmació incerta. No modifica flags, gates, DDL, CSS ni altres propietaris. PENDENT VALIDACIÓ FISCAL i NV DEV/PRE/PROD. Proves locals: 84 multiorigen, 49 handoff, 146 productor, 249 lliure, 164 wallet, 58 guardes, 68 UC086, 20 terminal USOC, REGAL 90+11, projecció WEB i 8 suites JS (Chromium 1280/768/390/320 px). Queden pendents l'emissió coordinada V3 o una única R conjunta per membres, mateixa línia física i productor monetari de quota de l'entitat USOC / F1 alumne sense rebut natiu; no crear cobrament ni saldo. No desplegat.

**30/12 · Seguiment AL-008/AL-025/FAC-044 (V2 amb rectificativa conjunta):** continuació de #2948 i DEC-INTRA-FAC044-FAMILIA-FISCAL-CONSUMS-2026-12-27-01. En un pare signat V2 amb fonts directes PACK/GRUP, destí ordinari i F1 de reemplaçament diferenciada, la mateixa R nativa per diferències i classificació pot acreditar els membres seleccionats només si el vector íntegre de reduccions coincideix per membre i import amb els lots seleccionats i la R és el darrer document de la cadena nativa. UC004_MEMBER_CORRECTION_V1 permet línia física comuna amb lots/arrels diferents; SPECIALIST_LINE_CHAIN_V1 manté línies separades. Una única reclamació ORIGINAL/R pel fill canònic determinista escrit al final; totes les F1 de destí es reclamen separadament, en el mateix savepoint, amb segell del grup al pare, verificació de recuperació i comprovació del pare abans de reutilitzar l'original. Les reduccions no seleccionades, els grups incomplets, la classificació diferent i documents repetits fora del grup continuen REVIEW. La revisió diferencia les rectificatives conjuntes ja emeses de preparació fiscal i fixa el recompte en recuperar un resultat incert; segueix el shell i CSS originals. No és emissió V3 coordinada ni nova regla fiscal; quota entitat USOC no acreditada i primera F1 sense rebut natiu continuen bloquejades. PENDENT VALIDACIÓ FISCAL i NV DEV/PRE/PROD. Proves locals: 95 multiorigen, 69 handoff (inclou journal i rollback SQLite), 146 productor, 58 guardes, 68 UC086, 164 wallet, 11 REGAL, projecció WEB i 8 suites Node (Chromium 1280/768/390/320 px). Cap flag, DDL, canvi de titularitat ni desplegament.

**30/12 · Seguiment AL-008/AL-025/FAC-044 (V3 emissió conjunta):** continuació de #2952 i DEC-INTRA-FAC044-NATIVE-FISCAL-PRODUCER-PARTICIO-2026-12-27-01. En el lot íntegrament V3 amb destí ordinari i arrels directes diferents de la mateixa F1 PACK/GRUP, tots els fills han d'autoritzar exactament un original i el mateix cas UC074/fingerprint. El pla conjunt signat es contrasta amb la família WEB, els lots i el vector de reduccions natiu UC004 o SPECIALIST abans de qualsevol emissió, amb import íntegre i detall per membre. Una sola reserva PREPARED per l'import conjunt en el fill canònic; la partició i pla complet es segellen en cada fill. El mateix UC074/005 s'executa pel fill canònic una vegada per intent (reutilització del resultat natiu en reintents), i cada fill emet les seves F1 dedicades amb idempotència pròpia. La revisió rellegeix el cas, el resultat i la classificació natius abans de cada efecte i abans de READY, exigeix totes les F1 diferenciades i la reserva íntegra, i resol a V2 conjunt #2952 amb un únic claim i una projecció WEB. El modal diferencia la nova R conjunta de l'emissió de F1 i fixa l'abast fiscal en tornar d'un resultat incert; cap moviment en la primera confirmació. Fora de l'abast: casos UC074 diferents sobre el mateix original, grups parcials o mixtos amb originals compartits, USOC destí i quota entitat sense propietari de reassignació, F1 alumne USOC sense rebut natiu/propietari de l'entrada per traspàs. No inventar CHARGE, crèdits ni saldo d'alumne a partir de quota entitat. Proves locals: 186 productor (journal SQLite + prova de vector generada per UC004), 95 multiorigen, 69 handoff, 58 guardes, 68 UC086, 164 wallet, 11 REGAL, cicle agrupat UC004, projecció WEB i 9 suites Node incl. Chromium a 320/390/768/1280 px. Suites generals UC074 source 29 PASS/8 FAIL i executor 35 PASS/5 FAIL: mateix resultat reproduït al main original f29735aca1 per consultes SQL no previstes pels dobles i controls dependents; no es modifiquen altres propietaris. PENDENT VALIDACIÓ FISCAL i NV DEV/PRE/PROD; sense flags, DDL, canvi de titularitat ni desplegament.

### DEC-MIG-ANALISI-DIRECTA-PAY-DEV-2026-12-30-01 · Inventari i capacitat directes

**ACORDADA expressament per Meriem, 30/12/2026:** adaptar el planificador perquè analitzi les bases directament des de PAY-DEV i calculi el temps, integrar a main, sense activar cap flag ni migrar. [Decisió i límits](DEC-MIG-ANALISI-DIRECTA-PAY-DEV-2026-12-30-01.md). Cron privat lector de gestio i DEV, inventari i escenaris, sense substitució del contrast de quatre fotografies ni qualificació fiscal; NO GO operatiu. Proves locals de contracte PASS, MySQL/hosting pendent.

**30/12 · DEC-INTRA-PAYMENT-NOTE-AUDIT-KEY-2026-12-30-01 (AL-002/009):** Meriem autoritza expressament la subclau versionada d'auditoria INTRA només si no està configurada la clau específica de Pagament. V1 explícita sempre prioritària i evidències antigues intactes; clau curta no buida denegada; V2 DEV amb domini HMAC propi i marcador al JSON existent, mai derivació de contrasenyes. Sense canvi d'ACL, flags, DDL, grants ni escriptors aliens. Es conserva l'excepció WEB administratiu ja integrada amb sessió i CAS exactes. Preflight corregit per al mateix propietari amb EXPLAIN natiu i comprovació de dependències, sense DML. 83 Node PASS, quatre proves PHP 8.5 WASM sense BD i quatre lints PASS; DEV candidata NV (login 403 CSRF), clau específica configurada segons Meriem i bloqueig PHP post #2942 pendent de correlació. [Decisió](DEC-INTRA-PAYMENT-NOTE-AUDIT-KEY-2026-12-30-01.md) · [Evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-consulta-informacio-pagament-clau-v2-preflight.md).


**30/12 · Seguiment AL-008/AL-025/FAC-044 (entrada UC019A de quota alumne USOC):** continuació tècnica de #2954, no nova regla fiscal ni atribució. Gestió de diners permet accedir al propietari natiu d'una primera F1 o instal·lament USOC alumne quan Gestió acredita un ingrés bancari real encara no registrat: dades fiscals de l'alumne, referència/data/banc/import exactes, fingerprint natiu, rols UC019A/UC086 i conciliació, bloquejos i detecció de rebut existent del terminal original. L'ordre de l'alumne és independent de l'ordre de facturació de l'entitat. Reutilitza el guard FAC044 de les transaccions externes; confirmació explícita, ACK fiscal i UUID del cobrament separats de la projecció WEB i reserva de correu. Recuperació de la mateixa referència sense duplicar factura ni ingrés. Interfície incrustada al bloc USOC i CSS comú, sense flags, desplegament ni DDL. Les dues operacions pendents de #2954 (finançar la primera F1 mitjançant traspàs intern sense propietari natiu i reassignar quota acreditada de l'entitat) **no** es resolen amb un ingrés bancari: cal propietari monetari específic amb journal, relectura i controls de devolució; no crear CHARGE ni crèdit fictici. [Evidència i límits](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-fac044-usoc-ingres-alumne.md). JavaScript i contractes Node executats; PHP i navegació Chromium no executables en aquesta sessió. DEV/PRE/PROD NV; no GO ni validació fiscal.

### DEC-MIG-FONT-EXISTENT-FTP-2026-12-30-02 · Captura font amb compte existent

**ACORDADA expressament per Meriem, 30/12/2026:** no es poden crear usuaris SELECT-only; adaptar la captura de gestio amb les credencials existents sense migrar ni activar flags. [Decisió i límits](DEC-MIG-FONT-EXISTENT-FTP-2026-12-30-02.md). Superació parcial de DEC-MIG-ANALISI-DIRECTA-PAY-DEV-2026-12-30-01: només la captura al PAY de producció admet el compte original; el mode directe a DEV conserva el lector estricte. Configuració credencials privada a producció, manifest/digests per FTP, import DEV sense secrets productius. NO GO operatiu; proves locals de contracte PASS, MySQL/CLI real pendent.

### 30/12/2026 · DEC-CUR012-CUR013-PARITAT-2026-12-30-02

**ACORDADA per Meriem:** corregir cinc diferències: última observació CUR012/primera CUR013, resguard primer, ordre, edicions buides, obertura passada. [Decisió](DEC-CUR012-CUR013-PARITAT-2026-12-30-02.md) i [dossier](../../intranet/docs/cur012-cur013-auditoria-paritat-2026-12-30.md). SUPERADA PARCIALMENT la lectura de primera coincidència de DEC-CUR012-RESPOSTES-2026-12-30-01. Mode transitori, no canvis de flags/ACL/canals. 15 suites PHP WASM i Chromium dels dos espais i resposta PASS; FTP, MySQL i recepció real de la versió nova NV.


**30/12 · CUR-010, evidència DEV CEMI (sense nova decisió fiscal):** [Comprovació de l'arrel original](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-cur010-cemi-dev-conciliacio-historica.md). 2/3 baixes acreditades; 124722 amb grup fiscal i cobrament WEB confirmats però atribució PAY/GESTIO pendent; cap nou intent ni canvi de PHP/flags. NO GO per tancament, Moodle i avisos/resguards.

### DEC-MIG-FONT-DIRECTA-COMPTE-EXISTENT-PAY-DEV-2026-12-30-03 · Tot l'inventari a PAY-DEV

**ACORDADA expressament per Meriem, 30/12/2026:** adaptar-ho tot a PAY-DEV amb el compte existent de gestio en fitxer privat, només consultes de lectura, sense flags ni migració. [Decisió i límits](DEC-MIG-FONT-DIRECTA-COMPTE-EXISTENT-PAY-DEV-2026-12-30-03.md). Superació parcial de DEC-MIG-ANALISI-DIRECTA-PAY-DEV-2026-12-30-01 i DEC-MIG-FONT-EXISTENT-FTP-2026-12-30-02 exclusivament a l'inventari CLI; `direct-existing-account` amb fitxer 0600, DSN exacte, sessió i transacció READ ONLY verificades, catàleg SELECT tancat, risc residual del compte escriptor documentat. NO GO operatiu. Proves locals de contracte PASS, MySQL/CLI real pendent.


### 30/12/2026 · FAC-044 · Paritat final de modal i documents amb HTML V5.3

**ACORDADA per Meriem:** corregir les diferències de revisió, observacions, permisos, historial i documents dels comptes independents. [Evidència i abast](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-fac044-paritat-html-v53-revisio-retorn.md). Sense nova decisió fiscal, flags o simulacions operatives; QA física pendent.


### 30/12/2026 · DEC-MIG-PRIORITAT-LOTS-HISTORICS-2026-12-30-01

**ACORDADA expressament per Meriem:** revisar projeccions imprescindibles i preparar lots DEV i PROD amb font real GESTIO, excloent proves, sense flags ni migrar. [Decisió, revisió de consumidors i límits](DEC-MIG-PRIORITAT-LOTS-HISTORICS-2026-12-30-01.md). Candidats per rang i digest; P0 família sencera quan hi ha deute, edició activa o discrepància; P2 només revisió comercial potencialment ajornable, no exclusió de fiscalitat/fons. Cua de producció font GESTIO, destins encara no inspeccionats; manifest no executable, sense aprovació. PHP 8.3 WASM contracte/lint PASS, MySQL/cron/FTP NV. Cap canvi de motor, flags, DDL, ACL o autorització; NO GO operatiu.


**30/12 · Seguiment tècnic DEC-MIG-PRIORITAT-LOTS-HISTORICS-2026-12-30-01:** Meriem informa que no es genera cap lot i que no pot veure el retorn del cron. Correcció d'arrencada: el cron d'anàlisi completada en mode directe cedeix al preparador observacional en el següent tick; manté el cron separat com a alternativa. Heartbeat i diagnòstic privat abans de validar configuració o connexions; fallback a analysis-live si no es pot crear preparation-live, panell mostra etapa/error encara que no hi hagi informe. No es confirma la causa física sense diagnòstic. Mateixos pins, locks, READ ONLY, classificació i NO_GO; cap flag ni migració. PHP 8.3 WASM contractes, lint i arrencada aïllada PASS; MySQL/CLI/FTP reals pendents.[Detall](DEC-MIG-PRIORITAT-LOTS-HISTORICS-2026-12-30-01.md#seguiment--arrencada-i-diagnòstic-sense-sortida-del-cron)

### 30/12/2026 · DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02

[Correcció de discrepàncies de Consulta alumne](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02.md): recuperació dels quatre editors, resum acreditat, preu i previsualització PAY, distinció de disponibilitat i consulta/recuperació d'expedients. Mode transitori, cap flag, cap simulació. Node --check PASS; DEV 401, FTP i verificació funcional pendents.


### 31/12/2026 · DEC-MIG-CENS-PROD-CUA-MINIMA-2026-12-31-01

**ACORDADA expressament per Meriem:** verificar destins PROD i reduir lots imprescindibles, sense flags ni migrar; comunica creació de `web_prisma` com a destí candidat. [Decisió i límits](DEC-MIG-CENS-PROD-CUA-MINIMA-2026-12-31-01.md). Cens privat READ ONLY PAY-DEV amb web/web_prisma i factures, mateix origen segellat; diferències i propietat observada, conflictes no aprovats, primera cua de saldos/edicions actives i altres P0 pendents, P2 només candidat a ajornament comercial. Àlies físic opcional del migrador inactiu lligat al pin i rebut de còpia; runtime PROD intacte. PHP WASM lint/contractes/arrencada PASS; MySQL/hosting, pins independents, esquema, còpies/retorn, tall i aprovació pendents. NO_GO. No es declara que el termini sigui garantit ni s'ha executat cap migració.


**31/12 · Seguiment DEC-MIG-CENS-PROD-CUA-MINIMA-2026-12-31-01:** Meriem confirma el nom definitiu `web`, estructura creada i INTRANET ajornada. Panell real PAY-DEV: 00:55:01 CET amb web i factures LECTURA_OK, aturada MAP_VERSION a SCHEMA_INVENTORY. Correcció del pin de catàleg: empremta SHA-256 semàntica de tot el JSON, tolera únicament representació equivalent i conserva contrast de mapa segellat; reproducció LF/CRLF local, causa física pendent. Lector i motor inactiu, diagnòstic finit i hash, sense flags ni aplicació. Contractes PHP WASM PASS, cens real corregit pendent. [Detall](DEC-MIG-CENS-PROD-CUA-MINIMA-2026-12-31-01.md#seguiment-3112--destí-definitiu-i-diagnòstic-real-del-catàleg).


## 2026-12-31 · DEC-UC014-DEV-TRANSPORT-DEADLINE-2026-12-31-01 — Timeout de checkout CURS PAY DEV

**ACORDADA EXPRESSAMENT** per la responsable («Sí, integra-ho a main»): corregir el timeout total de CURS de 10s a 30s exclusivament a PAY DEV pinat, mantenint 5s de connexió i un únic POST HMAC, sense reintents automàtics ni flags. Evidència: una petició signada registrada a les 01:15:14 falla al client a les 01:15:24 i l'intent nou PENDING es persisteix a les 01:15:27; no és caducat per diferència UTC/CET. Diagnòstics numèrics i temporals privats, sense dades personals. Preserva DEC-UC014-PAY-INTENT-2026-10-12, DEC-PAY-CHECKOUT-WEB-READER-2026-12-30-01 i les regles de fraccionament/idempotència. Causa SQL precisa pendent d'acreditar. [Contracte, proves i FTP](DEC-UC014-DEV-TRANSPORT-DEADLINE-2026-12-31-01.md). **IMPLEMENTAT EN CANDIDATA; proves PHP offline, verificació real DEV/FTP pendent.** No pagaments, modificacions de dades ni activació.


### 31/12/2026 · DEC-MIG-PROD-LOTS-2026-12-31-02

**ACORDADA expressament per Meriem:** corregir els bloquejos del cens PROD i optimitzar la càrrega inicial per lots, en mode transitori, sense activar flags ni executar la migració. Vegeu [DEC-MIG-PROD-LOTS-2026-12-31-02](DEC-MIG-PROD-LOTS-2026-12-31-02.md). Cens de lectura versionat amb represa i diagnòstic d’estructura; insercions WEB agrupades, finestres d’originals fiscals i cron acotat amb les mateixes portes d’autorització. Estat NO_GO per a escriptures fins a validació del servidor i autorització expressa. Proves locals PHP WASM conformes; MySQL/hosting, reparacions físiques i durada d’aplicació NV.


### 31/12/2026 · DEC-WEB-PREU-CICLE-2026-12-31-01

**ACORDADA EXPRESSAMENT** per Meriem: solucionar les tres incidències de recàlcul WEB, verificar DEV, integrar a main i no recuperar l'espera artificial ni activar flags. [Decisió, contracte i FTP](DEC-WEB-PREU-CICLE-2026-12-31-01.md). SUPERADA PARCIALMENT la deduplicació pendent de DEC-WEB-PREU-SENSE-ESPERA-2026-12-30-01; conservada la supressió dels 3.000 ms. Clau volàtil exacta, control de versió, render segur, tancament d'errors/excepcions, bloqueig temporal del botó, 20 s de límit per preview de lectura sense espera artificial ni reintent genèric. Preservats fallback CJ, regles de descompte i POST autoritatiu. 21 escenaris per còpia WEB/PAY, 11 CJ, modal CJ, 14 ACUM, sintaxi i manifest PASS offline. Verificació real DEV després de FTP separada; no s'han activat flags ni formalitzat matrícules/cobraments.


### 31/12/2026 · DEC-MIG-PROD-INITIAL-2026-12-31-03

**ACORDADA expressament per Meriem:** implementar la càrrega massiva inicial de WEB i SIF PROD directament des de gestio, sense arrossegar proves DEV, en mode transitori, cap flag ni migració. [Decisió i controls](DEC-MIG-PROD-INITIAL-2026-12-31-03.md). Lector de GESTIO exclusiu i resum dels manifests; fases INITIAL_WEB (INSERT/SAME acreditat) i INITIAL_DOCUMENTS (decisions revisades i justificants originals) per lots independents, cursors segellats, fins a 32 passos/tick acotats, pins, freezes, previsualització, permís, conciliació i retorn intactes. Proves de contracte PHP WASM i regressions PASS. PENDENT evidència fiscal i econòmica, rendiment real, desplegament i autorització separada. No GO.


## 2026-12-31 · DEC-UC112-AUTOMATED-RECOVERY-2026-12-31-01 — Automatització transversal d'intents caducats

**ACORDADA (objectiu):** Meriem demana completar CURS/PACK/GRUP/USOC/REGAL sense activar flags ni pagar; no disposa del contracte bancari. Cron privat Comvive DEV/sif_dev, descoberta UTC paginada, manifest autentificat de productor i digest de prova privada, comparació d'identitat sota locks, executors originals i ACL de panell/REGAL intactes. PREFLIGHT per defecte, cap nova migració o ruta pública. 76 proves offline CLI + 37/26 retirades + 58 diagnòstic + 25 venciment PASS; actualització fixture compartida preexistent pel journal UC004. No es declara API de Redsys: productor bancari real, contracte/identitat original, MySQL/FTP/QA i activació pendents; cap cobrament, factura ni retirada real. [Decisió](DEC-UC112-AUTOMATED-RECOVERY-2026-12-31-01.md) · [#2995](https://github.com/orgmeriemprismacat-del/verifactu/issues/2995).


### 31/12/2026 · Seguiment tècnic FAC044 / USOC (AL-008, AL-025)

Seguiment de la petició de completar Gestió de diners i de la #2961, sense nova decisió fiscal: [primera F1 alumne per traspàs intern](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-31-fac044-usoc-traspas-alumne.md). Quota d’alumne íntegra, origen directe únic, propietaris WEB/PAY/SIF i aprovació fiscal vigents; sense ingrés/credit fictici, flags o desplegament. Codi candidat, PHP/DEV no verificats; PENDENT VALIDACIÓ FISCAL. La reassignació de quota entitat i les combinacions no suportades segueixen pendents.

### 31/12/2026 · Seguiment de DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01 i #3009

Gestió de diners, AL-008, AL-025 i FAC-044. Es corregeix el formatador de la proposta i s’inclou Fac044UsocStudentTransfer al manifest PAY. Una matrícula pot aportar diversos originals a la primera F1 íntegra de l’alumne amb correcció per original, comprovació del titular, arrel física i traça de cada arribada anterior. Sense flags ni desplegament. Node PASS en 10 suites, inclosa execució del formatador i contracte de les dues guardes FAC044. Prova PHP ampliada però sense executable local. Chromium local sense binari i pestanyes DEV amb 401. PENDENT VALIDACIÓ FISCAL i DEV. Queden la quota parcial, el destí nou compartit per diverses matrícules simultànies i la reassignació independent de l’entitat. No crear crèdits ni reutilitzar l’assignació de l’alumne.

### 2026-12-31 · FAC-044 · Aportacions a la quota de l’alumne USOC

Seguiment tècnic de DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01 i #3010. Parcial. PENDENT VALIDACIÓ FISCAL.
En mode transitori, cada origen signat conserva F1, rectificacions i arrels de cobrament. El lot natiu comparteix projecció WEB. Es contrasta l’acumulat amb el contracte aprovat i el registre de moviments. L’emissió d’entitat exigeix cobertura íntegra i ACK. Sense canvis d’ACL, flags ni desplegament.
Queden fora la barreja amb quotes bancàries i la reassignació de diners de l’entitat. Cal provar en DEV emissió parcial, segon ingrés, lot, recuperació, concurrència i devolució per F1. No s’acrediten operacions reals.


### 31/12/2026 · DEC-MIG-EVIDENCIA-HISTORICA-2026-12-31-04

**ACORDADA (objectiu i aclariment):** Meriem confirma que les factures antigues no es generaven llevat que se sol·licitessin i que a PAY-DEV hi ha històrics reconstruïts. [Decisió](DEC-MIG-EVIDENCIA-HISTORICA-2026-12-31-04.md). Cron privat lector sobre fotografia gestio, contrast de facts_rels, estats documentals i grups sencers/indicis de tarifa; SIF DEV en lectura només comparació d'històrics per clau original i camps coincidents, mai font PROD. No reemissió de referències no generades; conservar-ne traça i revisar-ne seqüència/economia. Esborranys privats no aplicables, cap flag, cap DML i escenaris parcials separats de WEB. Contractes PHP 8.3 WASM PASS; MySQL/FTP, validació fiscal, temps d'escriptura i autorització pendents. NO GO.
### 31/12/2026 · DEC-DB-RUNTIME-COMERCIAL-2026-12-31-01

**ACORDADA expressament per Meriem:** corregir les validacions perquè utilitzin les connexions dels runtimes. [Decisió i controls](DEC-DB-RUNTIME-COMERCIAL-2026-12-31-01.md). Una única destinació comercial explícita per runtime, WEB nou web en PROD i GESTIÓ històric separat; cap fallback a gestio. Guard de grants, segregació de credencials, entorn i aprovacions intactes. Proves focals offline; validació MySQL/FTP real i aprovació del pin candidat pendents. Cap flag, migració o cobrament.


### 31/12/2026 · DEC-MIG-FONT-FACTURES-2026-12-31-05

**ACORDADA expressament per Meriem:** la font original és gestio.factures; el pont fact_rels/facts_rels no és una taula requerida de GESTIO, es disposarà en el model posterior. [Decisió](DEC-MIG-FONT-FACTURES-2026-12-31-05.md). SUPERADA PARCIALMENT DEC-MIG-EVIDENCIA-HISTORICA-2026-12-31-04 únicament quant a la dependència de relacions noves per evidència font. V2 classifica marcador de generació observat/absent/invàlid, conserva excepcions i família original, compara DEV sense convertir-la en font PROD. El cens V1 ha detectat 64.674 RELATION_NOT_FOUND per l'assumpció superada. Estat V2 privat separat, mateix manifest, no repetir cens inicial. Escenaris parcials, cap aprovació fiscal ni disposició automàtica de referències. PHP 8.3 WASM contractes PASS. MySQL, FTP, validació fiscal, temps d'escriptura i retorn pendents; cap flag, DDL, DML o migració. NO GO.

### 31/12/2026 · Seguiment de DEC-DB-RUNTIME-COMERCIAL-2026-12-31-01

**Acord exprés de Meriem:** comprovar WEB, PAY/SIF i INTRANET a producció, corregir el pendent i integrar a main, sense flags ni migracions. [Evidència HTTP, correccions i cron privat](../../documentacio/07-operacio-i-desplegaments/PROD-CONNEXIONS-RUNTIME-2026-12-31.md). HTTP 200 dels tres portals; no acredita MySQL. Un únic grup de credencials PROD WEB, mirall PAY canònic, port separat i comprovació real d'SIF contra runtime, cap canvi d'identitat INTRANET. Diagnòstic privat CLI READ ONLY per host, sense registres, gates conservats. 13 suites offline PASS; MySQL/FTP pendent dels tres informes. No GO de tall ni activació.

### 31/12/2026 · Seguiment tècnic PROD connexions runtime — diagnòstic V2

Evidència PAY V1 real: `PRODUCTION_DB_CHECK_LAYOUT_AMBIGUOUS`, cap connexió; l'operadora comunica absència d'informe WEB i INTRANET. [Runbook V2](../../documentacio/07-operacio-i-desplegaments/PROD-CONNEXIONS-RUNTIME-2026-12-31.md). Fitxer explícit per portal, prerequisits, PHP/SAPI/extensions, fallback privat i stdout, sense deduir ni canviar destí de BD. Proves PHP WASM de frontera i arrencada PASS; MySQL/FTP pendents de V2 real. Continuació de l'acord existent, cap nova regla funcional, flag, migració o canvi de pin.


### 31/12/2026 · DEC-MIG-EXECUTOR-PROD-2026-12-31-06 — Executor inicial WEB/SIF i prioritat operativa

Acord exprés de Meriem: preparar executor massiu WEB/SIF, projeccions imprescindibles i tall, sense flag ni migració, integrar a main. [Decisió](DEC-MIG-EXECUTOR-PROD-2026-12-31-06.md). SUPERADA PER aquesta decisió l'obligatorietat de connexió a intranet_prisma per INITIAL_WEB/INITIAL_DOCUMENTS/CHECK establerta a DEC-MIG-PROD-INITIAL-2026-12-31-03; retorn de l'entorn antic preservat. Preflight únic lector PAY-DEV, classificació activa de GESTIO, IDPAG monotònic dins transacció futura autoritzada, finestres SIF homogènies, família completa diferent de membres documentals acreditats, recuperació només lectura i ETA agrupada. 75 PHP sintaxi 8.3, set suites sense BD PASS. Sense desplegament, cap decisió fiscal ni econòmica inferida, cap aprovació, cap flag, cap aplicació. PENDENT VALIDACIÓ FISCAL i comprovació/mesura real. NO GO.

### 31/12/2026 · Seguiment de DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01 — passarel·la i callback Redsys

**Sol·licitud expressa de Meriem:** corregir `pagina_deute_baixa_confirmar.php`; AEAT, QR i Google Calendar no són prioritat del tall actual (no canviar els seus gates). [Correcció WEB/PAY i proves](../../documentacio/04-casos-us/UC-006/2026-12-31-deute-baixa-gateway-runtime.md). Codi tècnic: ús dels guards comuns, entorn canònic DEV/TEST i gate existent, configuració de passarel·la i callback exacta abans de reservar DS_ORDER, còpia privada PAY i manifest alineats. Sense canvi d'ACL, flags, escriptures, SIF fiscal o inventari funcional INTRANET. Proves focals PHP 8.3 WASM 44 + 23 PASS sense xarxa; desplegament i verificació DEV/TEST pendents, PRE/PROD bloquejats. No autoritza cap cobrament.

### 31/12/2026 · Seguiment tècnic PROD Redsys, SMTP i PDF

Encàrrec exprés de Meriem: tancar correccions dels tres circuits actius, excloent AEAT, QR i Google Calendar, sense flags ni pagaments. [Correccions, rutes selectives i proves](../../documentacio/07-operacio-i-desplegaments/PROD-REDSYS-SMTP-PDF-2026-12-31.md). Callback multireceptor exacte abans d'intent i runtime PROD d'exemple completats; validació TLS/PHPMailer i sobre CURS abans del claim; preflight del mateix logo aprovat abans de claim PDF. Sense canvi funcional INTRANET, codi fiscal, decisions de negoci, flags, credentials ni recursos. Proves locals sense BD o xarxa; desplegament, recursos, SMTP real i Redsys real pendents de verificació autoritzada.

### 31/12/2026 · DEC-MIG-EXECUTOR-PROD-2026-12-31-07 — Preflight V2 i anomalies originals

Encàrrec exprés de Meriem: preparar executor inicial WEB/SIF, revisar l'informe i integrar a main sense flags ni migració. [Correcció tècnica, evidència i FTP](DEC-MIG-EXECUTOR-PROD-2026-12-31-07.md). V1 FINISHED: 64 EXPLAIN 1792 no equivalen a 64 denegacions; V2 manté lectura i aïlla EXPLAIN, reforça només perfils de sessió i identifica dades manuals sense adoptar-les. SUPERADA PER aquesta correcció tècnica la interpretació de DEC-MIG-EXECUTOR-PROD-2026-12-31-06 que exigia cursos unitari i impedia copiar els duplicats originals: catàleg WEB curs i conjunt exacte original amb propietat i postflight; anomalies de runtime, no aprovació d'obertura. Mateix cron lector PAY-DEV, cap migració. Set suites sense BD PASS; PENDENT VALIDACIÓ FISCAL, pins, còpies/retorn, frescor, runtime i escriptura mesurada. NO GO.

### 31/12/2026 · DEC-MIG-PROD-CONCILIACIO-2026-12-31-08 — Reutilització segura de taules WEB preimportades

Acord exprés de Meriem: ja ha importat taules DEV a PROD; verificar-les contra GESTIO i no copiar de nou files idèntiques, cap flag ni migració. [Decisió, política de projeccions i FTP](DEC-MIG-PROD-CONCILIACIO-2026-12-31-08.md). SUPERADA PER aquesta correcció tècnica l'obligatorietat de journal previ de tota fila manual a DEC-MIG-EXECUTOR-PROD-2026-12-31-07: només INITIAL_WEB (no inscripcions), coincidència exacta, extres default/null, destí preexistent complet revisat sota tall; ADOPT registra només propietat futura autoritzada, INSERT només per absents; cap update/delete, es mantenen les barreres. Mateix cron lector PAY-DEV, informe separat amb cens per taula i camp nou; no equival a tall congelat ni acredita imports ni propietat. Classificació explícita de 18 taules noves i fact_rels, no crear events/ACK/quotes/cobraments ficticis. 77 PHP i set suites sense BD PASS. PENDENT evidència V2/frescor real, conciliació, autoritzacions, validació fiscal, acceptació i escriptura mesurada. NO GO.

### 31/12/2026 · Seguiment posterior FTP de Redsys, SMTP i PDF PROD

Encàrrec de Meriem: comprovar després del PR #3027, corregir el pendent i integrar a main sense flags o pagaments. [Evidència HTTP, identitat SIF i diagnòstic privat](../../documentacio/07-operacio-i-desplegaments/PROD-REDSYS-SMTP-PDF-HOSTING-2026-12-31.md). GET públic callback PAY retorna 404 en el transport disponible, portada placeholder: verificació virtualhost/DocumentRoot pendent, no es declara GO. PACK/GRUP signats i REGAL SIF usen la identitat íntegra canònica; cap terminal per defecte, preflight crypto abans d'intent; legacy conservat. Cron privat només qualificació de runtime, lectura WEB, TLS bancari i STARTTLS sense AUTH/envio, preflight PDF sense render; únic fitxer JSON privat. Tests locals 47 + 24 + 23 + 15 + 25 +10 i regressions focals PASS; no activació, no cobrament, enviament, persistència de factura, migració o canvi de negoci/inventari INTRANET.

### 31/12/2026 · Conciliació WEB PROD: diagnòstic de discrepàncies per columna i temps

[DEC-MIG-PROD-DIFERENCIES-2026-12-31-09](DEC-MIG-PROD-DIFERENCIES-2026-12-31-09.md). Informes reals 05:42 CET: 30.974 files candidates a conservar en taules netes, 31.422 discrepants, 4 exclusives destí, 267.340 absents; SIF buit al cens. Coincidència de TIMESTAMP com a hipòtesi, no prova. Cron lector V2 separa diferències de representació temporal (epoch verificat), contingut i tipus, i comprova les 1.165 evidències preexistents contra snapshots GESTIO, sense acreditar relacions fiscals ni aprovar lots. Mateix cron i informe, únicament dos fitxers FTP. 77 PHP i set suites locals PASS, MySQL real pendent. No altera l'executor ni la política d'adopció, manté NO GO; cap escriptura de BD, migració o flag.

### 31/12/2026 · DEV primer i traspàs manual PROD filtrat

[DEC-MIG-DEV-TANCAMENT-2026-12-31-10](DEC-MIG-DEV-TANCAMENT-2026-12-31-10.md). Segons Meriem, prioritat DEV: 211 matrícules absents, 1.161 diferents al cens, 323 referències sense cobertura i 22 amb camps originals discrepants al contrast. Cron privat lector reprenible sense arguments amb GESTIO/DEV, UTC local, catàleg curs, selecció estrictament candidata d'origen (exclusives DEV excloses), claus i hashes privats, classificació de projeccions i tancament històric SIF observat. Compilació opcional de lots DEV revisats per prova explícita, no aplica. Futur singleton IDPAG només dins transacció autoritzada, màxim font/DEV i SIF; 201 EXPLAIN shapes (revalidació real pendent). 80 PHP, vuit suites, scope WEB i preparació locals PASS; MySQL real, evidències i tall/exportació pendents. PROD manual després; cap flag, cap escriptura de BD, cap migració. NO GO.

### 31/12/2026 · Cron DEV: arrencada observable i represa

[DEC-MIG-DEV-ARRANCADA-2026-12-31-11](DEC-MIG-DEV-ARRANCADA-2026-12-31-11.md). Lock i run buits realment observats; causa exacta no determinada. El cron anterior retardava informes fins després del primer lot. Heartbeat i report immediats, etapa/errno sanejats, checkpoint abans de scan i cada pas; recomptes de projeccions al final un per pas i segell per finestres de 50. Substituir dos fitxers FTP, conservar run i configuració. Pausar només crons inventari/migració anteriors, no crons operatius. 80 PHP, vuit suites i arrencada simulada amb error de connexió/configuració PASS. MySQL real pendent. Cap migració, flag, DML o permís modificat; NO GO.

### 31/12/2026 · Cron DEV: sortida silenciosa en CONNECT_READ_ONLY

[DEC-MIG-DEV-CONNEXIO-2026-12-31-12](DEC-MIG-DEV-CONNEXIO-2026-12-31-12.md). Estat real 06:52 CET, 0 pàgines: el cron no definia el marcador privat que exigeix connection-check.php i el guard feia exit(1). Mateix marcador intern CLI dels crons anteriors, sense habilitar cap flag fiscal o escriptura; shutdown també publica UNEXPECTED_EARLY_EXIT. Prova del recorregut real open amb dependència i configuració fixture abans de PDO i sortida injectada PASS; 80 PHP, vuit suites PASS. Només un fitxer FTP, conservar run. MySQL real pendent, cap migració. NO GO.

### 31/12/2026 · Evidència posterior a la pujada completa PROD de Redsys, SMTP i PDF

Meriem confirma tots els fitxers penjats; encàrrec de revalidar, sense flags ni pagaments. [Evidència externa i regressions](../../documentacio/07-operacio-i-desplegaments/PROD-REDSYS-SMTP-PDF-HOSTING-2026-12-31.md#revalidació-posterior-a-la-pujada-completa-31122026). PAY/WEB/INTRA HTTP 200; callback GET ara 405 + Allow POST; paths privats observats HEAD 404. Resolució observada del bloqueig públic anterior, no nova prova bancària ni confirmació dels recursos privats. main conté #3031; 14 suites focals locals PASS, cap nou defecte de codi detectat. Pendent informe privat del cron existent per qualificar runtime efectiu, TLS sortint, SMTP i PDF; sense GO de tall ni canvi d'inventari funcional INTRANET. Cap nou fitxer FTP requerit per aquesta evidència.


### DEC-MIG-SIF-DEV-TRANSFER-2026-12-31-01 — Migrador massiu i incremental SIF DEV contrastat

**ACORDADA expressament per Meriem, 31/12/2026:** preparar el trasllat SIF DEV a PROD contrastant GESTIO, excloure proves, integrar main, cap flag ni migració. [Decisió i límits](DEC-MIG-SIF-DEV-TRANSFER-2026-12-31-01.md). SUPERADES PARCIALMENT les restriccions de font DEV de DEC-MIG-PROD-INITIAL-2026-12-31-03, DEC-MIG-EVIDENCIA-HISTORICA-2026-12-31-04, DEC-MIG-FONT-FACTURES-2026-12-31-05 i DEC-MIG-EXECUTOR-PROD-2026-12-31-06 només per a reutilització del material històric contrastat i revisat; GESTIO i justificants originals conserven autoritat. Inventari lector, grafs de candidats, manifests, delta, compilació amb comprovació de proves, ponts i fons per la via canònica. NO GO: cap prova, operació nativa, seqüència/cadena o cas no qualificat passa automàticament; no aplicació, flags, DDL, desplegament ni rendiment real acreditat. Contracte PHP WASM i regressió PROD sense BD PASS; MySQL/FTP i fiscal pendents.

### 31/12/2026 · Primer informe privat PROD serveis PAY — diagnòstic V2

Evidència real 06:12:01 UTC: V1 desat a PRIVATE_LOGS, environment_verified=false, release/Redsys/SMTP/PDF buits. Meriem confirma SIF_ENV="production" al runtime privat. [Seguiment V2 i única ruta FTP](../../documentacio/07-operacio-i-desplegaments/PROD-REDSYS-SMTP-PDF-HOSTING-2026-12-31.md#primer-informe-real-del-cron-i-diagnòstic-v2-31122026). Millorem només l'observabilitat de selecció/lectura INI, valors d'entorn allowlisted i hashes de codi bootstrap, sense secrets, sense forçar entorn ni canviar el carregador/flags, gates o inventari INTRANET. 22 comprovacions offline PASS, desplegament i informe V2 pendents; cap prova de banc/SMTP/PDF acreditada, no GO.


### 31/12/2026 · DEC-MIG-DEV-PERIMETRE-2026-12-31-13
**ACORDADA expressament per Meriem:** les taules packs, filtres, mailing, aula, curs i respGrups ja tenen el contingut original a PROD segons l'operadora; calendaris roman GESTIO. Només inscripcions i factures, més càlcul dels camps afegits. [Decisió i límits](DEC-MIG-DEV-PERIMETRE-2026-12-31-13.md). SUPERADA PARCIALMENT DEC-MIG-DEV-TANCAMENT-2026-12-31-10 i resum V1 #3041 quant a l'abast general. V2 focalitzat reaprofita el cens existent, revalida empremtes, deriva quantitats i referències observades i classifica els quatre camps WEB sense inventar dades històriques ni aprovar cap lot. 82 PHP, nou suites locals PASS; MySQL/FTP del codi nou NV. Cap flag, migració o aprovació fiscal. NO GO.

### 31/12/2026 · Seguiment DEC-INTRA-CONSULTA-ALUMNE-PARITAT-2026-12-30-02

[Contrast de paritat del resum natiu](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-31-consulta-alumne-paritat-resum-natiu.md): la pestanya Pagament consulta les fonts WEB/SIF autoritzades de la matrícula exacta i revalida en tornar de Gestió de diners, sense calcular disponibilitat per inferència, sense canviar ACL/gates ni regles. Correcció d'expectatives d'HTML i fixtures; Node --check PASS, simulacions no executades, DEV 401 i verificació real/FTP pendents. Cap flag ni operació econòmica.

### 2026-12-31 · AL-008, AL-025 i FAC-044 · Límit dels traspassos a Gestió de diners

Seguiment tècnic de #3013 i de l’HTML acordat. En ambdós sentits es limita la proposta al menor import entre disponibilitat acreditada i pendent del destí. El romanent es calcula sobre l’origen. Es preserva la consulta per referència. L’indicador d’excés lliure exclou imports protegits sense alterar la conciliació. El lot contrasta la suma amb el pendent conegut. Es mantenen ACL, validació final PAY, mode transitori i flags.
Proves locals Node del formulari i contractes FAC-044. Sense validació visual ni operacions DEV. Reassignació d’entitat USOC fora d’aquest canvi. PENDENT VALIDACIÓ FISCAL.


### 31/12/2026 · DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14
**ACORDADA expressament per Meriem:** classificar tipus DNI/NIE i emissor ES únicament si format i checksum vàlids, sense inferir domicili ni identitat fiscal. [Decisió i límits](DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14.md). SUPERADA PARCIALMENT DEC-MIG-DEV-PERIMETRE-2026-12-31-13 només per aquesta inferència. Lots reals privats sobre manifests V2, no DEV-only, diferències abans/després i projeccions basades en prova original, pla independent DOC_FIELDS per a files MATCH amb camps buits i timestamp preservat; preview/permís/ledger existents, sense modificar pla actiu. Resta de conflictes i material fiscal segueixen en revisió, no es fabriquen documents, snapshots, pagaments o cues. 84 PHP i deu suites locals PASS; MySQL/FTP no verificat. Cap flag ni DML executat, NO GO.

### 31/12/2026 · DEC-MIG-DEV-PROD-COORDINACIO-2026-12-31-15

**ACORDADA expressament per Meriem:** coordinar els dos migradors, evitar factures duplicades i preparar el traspàs incremental definitiu DEV → PROD sense PRE; cap flag ni migració. [Decisió, contracte i límits](DEC-MIG-DEV-PROD-COORDINACIO-2026-12-31-15.md). SUPERADA PARCIALMENT la referència a PRE de DEC-MIG-SIF-DEV-TRANSFER-2026-12-31-01 i càrrega independent dels índexs d'INITIAL_DOCUMENTS. Reutilitza #3049, dos manifests revisats segellats, mateix tall i prova original. Identitat GESTIO, deduplicació exacta i conflictes bloquejats, un pla i delta, journal PROD canònic; no confondre pla amb commit. Controlador i motor mantenen gates i exigeixen pla coordinat, cap nou escriptor. 11 lint PHP, 27 contractes coordinació, fixture CLI privada, 40 contractes SIF DEV, regressions PROD, panell i DEV FINAL PASS. NO GO: verificació MySQL/FTP, fiscal, conciliació WEB, rendiment i autorització pendents. Cap flag, DDL, DML, cron real, pagament o migració.

### 31/12/2026 · DEC-PAY-SMTP-PERFIL-CIRCUIT-2026-12-31-01

**ACORDADA per Meriem:** [perfils de correu per circuit PAY/SIF](DEC-PAY-SMTP-PERFIL-CIRCUIT-2026-12-31-01.md). Els workers DEV/PRE/PROD recuperen la identitat vigent original de WEB.params via la connexió WEB definida al runtime; Gestió en tots dos correus de devolució UC028/FAC044. Elimina la dependència del compte global SMTP i adapta les preflights. Manté els gates, QA i destinataris anteriors; acceptació FTP/PROD pendent, sense flags, migracions, pagaments ni lliurament de correu.

### 31/12/2026 · Seguiment DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14 (MATERIALIZE)

[Incidència i FTP](../../sif/private/migration/lots/DEV-FINAL-BATCHES.md#incidència-real-del-31122026-0833-cet-materialize-pàgina-0). Informe real: ERROR, 0/920 pàgines, línia 14, crida a funció nova de l'executor. El lector reutilitza checksum V2 sense dependre de les noves funcions de panell, amb la mateixa regla aprovada i advertiment separat d'executor. Un únic fitxer FTP, represa existent. 85 PHP parse, onze suites i fixture amb helpers absents PASS; hosting pendent. No altera executor, flags, DML o permís d'aplicació. NO GO.

### 31/12/2026 · Seguiment DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14 (primer preview)

[Procediment de preview](../../sif/private/migration/lots/DEV-FINAL-BATCHES.md#primer-preview-real-del-pla-doc_fields-31122026). Informe real FINISHED 920/920 pàgines, 594 jobs i 116.925 files DOC_FIELDS, primer job 200. Meriem encarrega continuar. Cron CLI sense paràmetres revalida exactament font i DEV, pin i prova segellats, EXPLAIN natiu i executor existent exclusivament en preview rollback amb configuració temporal en memòria. No es modifica el pla actiu, els permisos, les credencials ni cap flag. 22 PHP parse, contracte de primer lot, hash/recompte del report real i arrencada amb executor antic PASS local; execució al hosting pendent. Cap migració/DML ni autorització d'aplicar. NO GO.

### 31/12/2026 · DEC-MIG-DEV-CONNEXIO-2026-12-31-12 — Extensió SIF DEV → PROD

Informe real 13:04 CET: SIF transfer RUNNING READ_ONLY_CONNECTIONS, 0 pàgines; es reprodueix el mateix exit(1) d'inclusió privada de #3037. [Correcció](DEC-MIG-DEV-CONNEXIO-2026-12-31-12.md): marcador intern CLI, shutdown d'errors també no fatals, subpassos i temps. 42 contractes SIF DEV, dos lint i fixture CLI amb dependència real abans de PDO i exit injectat PASS. Un sol fitxer FTP runtime, cap canvi de flags ni migració, hosting/MySQL pendent. NO GO.


### 31/12/2026 · DEC-MIG-PROD-INSC-FIRST-2026-12-31-01 — Primera fase exclusiva de matrícules
Acord exprés de Meriem: començar per inscripcions GESTIO → WEB PROD (lot de 500, 118.986 originals i 0 destí observats); confirma còpies GESTIO/WEB i possibilitat d'aturar escriptors. [Decisió i límits](DEC-MIG-PROD-INSC-FIRST-2026-12-31-01.md). Selector existent INITIAL_WEB, manifest segellat complet, només inscripcions; SUPERADA PARCIALMENT DEC-MIG-PROD-INITIAL-2026-12-31-03 pel perímetre, sense adoptar catàlegs manualment importats. Dependència d'edició verificada només lectura (ANTIBUG preservat a proofs independents, cap adopció), epochs físics d'inscripcions abans del commit, mateixa traça, col·lisions i IDPAG. No camps moderns inferits, flags, SIF, PRE o INTRANET. PHP 8.3 WASM 23 parse i dues suites PASS; hosting, revalidació del tall, pins, còpies/restauració i autorització real pendents; cap lot aplicat.

### 2026-12-31 · FAC-044 · Proposta de reassignació de la quota d’entitat USOC

Continuació tècnica de #3048 a petició de Meriem. PR separada, sense integració ni activació. PENDENT VALIDACIÓ FISCAL i DEV. La proposta admet una sola quota íntegra del mateix titular i alumne. Exigeix expedient UC013 amb accés, retenció total, rectificativa íntegra i cobrament físic únic. La F1 de destí ha d’estar pendent pel mateix import, amb el contracte vigent i la quota de l’alumne acreditada. L’autorització independent i la doble prova SIF vinculen el cobrament original amb l’aplicació a destí. No modifica PAGAMENT, ni crea crèdit, ingrés bancari o lot de l’alumne. S’exclouen fraccionaments d’entitat, canvi de titular, devolucions posteriors automàtiques i recol·locacions encadenades. Cap canvi de flags ni desplegament.

Revisió de la PR #3075. La repetició de la confirmació exigeix el mateix resum signat. La recuperació consulta la traça de les dues factures, la rectificativa i els cobraments. La custòdia de la signatura és independent dels proveïdors de traspàs de l’alumne.

01/01/2027 · Ampliació tècnica proposada a la PR #3075, pendent de validació fiscal i DEV. La quota d’entitat USOC es pot repartir entre factures per trams signats. Es conserva la procedència per UUID de cobrament. Si es pot escollir entre diversos cobraments, la proposta requereix un repartiment explícit abans de signar. La signatura vincula cada UUID amb el seu import. No hi ha cap prioritat fiscal implícita per ordre d’UUID. El retorn acreditat identifica un únic cobrament per justificant. Sense activació ni fusió.

PR #3075 · Consulta dels justificants propis des de les dues matrícules. WEB acredita la vinculació de l’alumne i SIF valida el graf de moviments, l’actor i el permís vigent de cada expedient. La lectura no necessita una nova signatura ni genera assentaments. Proposta pendent de verificar a DEV.

PR #3075 · La revisió comprova l’autorització de la custòdia independent i només ofereix confirmar quan és vigent. El servidor continua exigint la signatura abans de l’efecte i abans de confirmar la transacció. Les comprovacions d’historial també contrasten els imports de factura, l’estat de cobrament i les rectificatives amb les assignacions. Pràctica tècnica pendent de validació fiscal i DEV.

PR #3075 · Després d’una confirmació incerta, la consulta del justificant USOC conserva la referència, comprova el permís sobre l’expedient original i contrasta la compensació amb les dues traces. Sota bloqueig de petició, només l’absència de totes les evidències permet tornar a revisar. Cap reintent automàtic. La consulta és independent de la projecció necessària per a noves operacions.

PR #3075 · La confirmació ordinària torna a contrastar la selecció i el límit vigent. Els terminis de consulta i confirmació no activen reintents. L’historial de l’entitat exigeix el mateix vincle entre expedient, factura original i operador que la recuperació.

PR #3075 · S’admet completar un destí parcialment pagat amb diners conservats si WEB, llibre SIF, titularitat i F1 coincideixen. No es pot superar el pendent ni la capacitat fiscal. Els traspassos històrics esgotats amb una sola arrel es verifiquen separadament dels lots vius. Els imports amb atribució pendent segueixen bloquejats. El motiu de confirmació es conserva en la traça del moviment. Sense canvis de flags ni d’exercici fiscal real.

PR #3075 · 2027-01-02 · Per als traspassos del mateix alumne, els diners cobrats d’USOC computen com a pagament de l’alumne sense consentiment addicional de l’entitat. Se’n conserva l’origen fiscal. El total pagat es calcula amb els dos imports nets i no crea crèdit. Es mantenen els permisos, la revisió prèvia i els controls contra el doble ús.

PR #3075 · Traspàs conjunt opcional des del destí quan el tram directe completa la quota de l’alumne i la procedència USOC és inequívoca. Una confirmació dels imports i revisió fiscal independent. El segon tram requereix ACK WEB del primer, mateixa referència, operador, expedient, contracte i cobraments. Les dues operacions es registren per separat i la recuperació no reenvia el moviment.

PR #3075 · S’amplia el traspàs conjunt als repartiments manuals. Gestió pot escollir imports per cobrament per sota del màxim. El SIF torna a verificar cada import i en conserva la distribució amb la referència original. Si hi ha diverses combinacions possibles, cal revisar explícitament el repartiment abans d’incloure USOC. Recuperar un justificant no envia ni el motiu ni les instruccions de pagament.

PR #3075 · Represa dels traspassos conjunts des de l’historial de destí. El SIF identifica la darrera aportació directa que completa la quota, contrasta l’operador i l’accés actual a l’expedient i diferencia la projecció WEB, l’emissió fiscal, l’aplicació de la quota i el justificant final. La consulta no emet factures, no reserva correus i no reenvia cobraments.

### 31/12/2026 · DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01

**Acord exprés de Meriem:** [traspassar registres SIF DEV sense dependre dels PDFs](DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01.md), conservar identificadors fiscals originals i preparar els documents després. Nova fotografia segellada, evidència canònica de registre (no prova fiscal ni bancària), compilació automàtica de registres validats i coordinador únic. Sense factura_documents, numeració nova, cobrament o flags; excepcions i moviments econòmics no acreditats separats. 57 + 27 contractes locals i regressions PROD/DEV final PASS (PHP 8.3 WASM); falta desplegament, hosting/MySQL, conciliació i permís de cada lot. NO GO.

### 31/12/2026 · DEC-MIG-DEV-APLICACIO-2026-12-31-01 — Inici operatiu DEV separat de PROD

**Encarregat per Meriem:** acabar DEV i indicar com començar ja, sense repetir els altres xats. [Decisió i límits](DEC-MIG-DEV-APLICACIO-2026-12-31-01.md). Extensió del pla DOC_FIELDS existent (594 jobs, 116.925), primer preview real PASS, 209/202 originals absents candidats (ROW), 1.178/42 divergents en revisió; no sobreescriure proves/camps moderns ni crear fiscalitat. Permís privat explícit lligat al manifest, còpies restaurables, finestra DEV, workers en repòs, font viva incremental, expiració i receipts; preview immediat per rang seguit d'aplicació canònica, checkpoints, drift i col·lisions en revisió. No tocar PROD, flags, altres crons funcionals ni crear un escriptor duplicat. 26 parse, proves contractuals PHP 8.3 WASM, entrada real metadata WAITING_PERMIT sense connexió. Escriptura al hosting i rendiment PENDENTS; cap migració aplicada des d'aquesta PR, NO GO PROD.


### 31/12/2026 · DEC-MIG-PROD-COPIA-OPCIONAL-2026-12-31-01

**ACORDADA per Meriem:** [justificant opcional, sense simular còpies](DEC-MIG-PROD-COPIA-OPCIONAL-2026-12-31-01.md). SUPERADA PARCIALMENT l'obligatorietat de còpia/restauració en DEC-MIG-PROD-INSC-FIRST-2026-12-31-01, DEC-MIG-SIF-REGISTRES-SENSE-PDF-2026-12-31-01 i DEC-MIG-DEV-PROD-COORDINACIO-2026-12-31-15 només per inscripcions INITIAL_WEB focalitzat i INITIAL_DOCUMENTS coordinat. Renúncia privada explícita, tall/escriptors/expiració vigents, empremta separada del pla i rebut BACKUP_WAIVED. Rebut existent verificat o falla; cap fallback implícit. Resta gates, pins, preview, permís, conciliació, journal i integritat preservats; altres modes no canvien. 26 parse i tres suites locals PASS, cap DML, cron real, flag ni desplegament; MySQL/hosting pendents. NO GO fins controls restants.

### 31/12/2026 · DEC-MIG-SIF-REFERENCIES-ORIGINALS-2026-12-31-01

**ACORDADA per Meriem:** [preservar forma de pagament, referències de línia i DS_ORDER històrics en la mateixa migració per lots](DEC-MIG-SIF-REFERENCIES-ORIGINALS-2026-12-31-01.md). Recuperar forma de pagament de GESTIO quan falta al pont, sense inferir cobrament; remapar PK de línia per ORDRE i conservar DS_ORDER acreditat. Pla suplementari disjunt del primer, proves canòniques i controls de lot intactes. No modificar l'execució en curs, flags, PDFs, pagaments ni numeració. Proves locals PHP 8.3 WASM, hosting i autorització de lots pendents; NO GO.

### 31/12/2026 · DEC-MIG-SIF-RESTA-2026-12-31-01

**ACORDADA la preparació per Meriem:** [tercer pla de casos documentals residuals i vinculacions no resoltes](DEC-MIG-SIF-RESTA-2026-12-31-01.md). Preservar descripcions existents, modes canònics i notes textuals de rectificació amb original prèviament acreditat; casos discordants o referències locals no resoltes en revisió. Claus disjuntes dels dos plans, mateix executor INITIAL_DOCUMENTS, cap modificació del lot actiu. Provat localment PHP 8.3 WASM, hosting i autorització pendents. NO GO.

### 31/12/2026 · DEC-MIG-SIF-STRUCTURED-BRIDGES-2026-12-31-01

**ACORDADA per Meriem la conservació dels ponts inequívocs:** [metadades estructurades i camps històrics opcionals](DEC-MIG-SIF-STRUCTURED-BRIDGES-2026-12-31-01.md). Quart lector sobre els 293 resultats de metadades i 194 ponts en revisió; IDs originals exactes, cap mètode ni matrícula inventats, NULL només amb absència acreditada. Famílies/IDPAG divergents fora d'aquest pla, a revisar amb prova original. Plans previs intactes, cap aplicació ni flag. NO GO fins controls de producció.

### 31/12/2026 · DEC-MIG-SIF-VINCLES-HISTORICS-2026-12-31-01

**ACORDADA per Meriem:** [cinquè pla, vincles històrics originals](DEC-MIG-SIF-VINCLES-HISTORICS-2026-12-31-01.md). Separar la vinculació documental de la matrícula actual; preservar valors originals i NULL, remap de línia i DS_ORDER acreditat, prova d'identitat en GESTIO i WEB DEV, pin de GESTIO i WEB PROD, lectura postcommit. 724 casos a reavaluar, no 724 aprovats. Famílies o IDPAG no acreditats i altres tipus en revisió. Quatre plans disjunts intactes, cap execució, flag o cobrament. NO GO fins controls de producció.


### 31/12/2026 · DEC-MIG-SIF-RECTIFICATIVES-RESIDUALS-2026-12-31-01

**ACORDADA per Meriem la preparació:** [sisè pla, 10 rectificatives residuals](DEC-MIG-SIF-RECTIFICATIVES-RESIDUALS-2026-12-31-01.md). Recuperar només els 10 IDs segellats al quart lector i els seus ponts; empremta exacta de l'original acreditada pels cinc manifests o entrada GESTIO del primer pla coordinat. Original absent o discrepant en revisió; no reemissió, cobrament o PDF. Cinc plans anteriors intactes. 23 comprovacions de contracte i parse local PHP 8.3 WASM, hosting pendent. NO GO; no flags ni execució.

### 01/01/2027 · DEC-MIG-WEB-PROD-PHASE2-2027-01-01-01

**Preparació acordada per Meriem:** segon pla WEB PROD, camps moderns i projeccions històriques pendents, mentre continua SIF. [Decisió i operativa](DEC-MIG-WEB-PROD-PHASE2-2027-01-01-01.md). Lectura independent PAY DEV, 118.986 matrícules de la foto renovada, contrast GESTIO/WEB PROD/claim i verificació DEV; candidat de tipus DNI/NIE i emissor ES segons DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14. No deduir domicili, model USOC ni condicions econòmiques. Inventari de projeccions per referències originals i prova pendent; excloure journals operatius i UUID DEV. Sense canvis al motor o estat SIF, sense dades modificades ni flags. Pla de revisió NO_GO; aplicació i validació al hosting pendents.


### 01/01/2027 · DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01

**ACORDADA expressament per Meriem:** preparar una recuperació de l'error VERSION a INITIAL_DOCUMENTS PROD conservant el progrés, sense modificar el migrador ni activar flags. [Decisió, contracte i FTP](DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01.md). Únic CLI a tools fora del fingerprint, run i pla fixats, prova exacta de l'empremta anterior amb canvis independents revisats, lock compartit i còpia 0600, cursor/grups/comptadors/pla preservats; desarmament i nova comprovació/autorització obligatòria. Canvi del motor/config o resultat incert: aturada sense modificar l'estat. Proves locals PHP WASM amb controlador real i fixture privada PASS. Verificació al hosting pendent; no s'han executat lots, DDL, DML, cron productiu o flags. No GO per a escriptures amb l'eina.


### 01/01/2027 · DEC-MIG-SIF-RECTIFICATIVES-ORIGINALS-2027-01-01-01

**Preparació autoritzada de les deu rectificatives:** [originals F1 acreditades i recuperació focalitzada](DEC-MIG-SIF-RECTIFICATIVES-ORIGINALS-2027-01-01-01.md). Consultes GESTIO i SIF DEV i deu pàgines v2 coincidents; recuperar exclusivament parelles canòniques en run independent, F1 fase 0 i rectificativa fase 1. No emetre, no inferir dades, generada NULL preservat com a registre històric. Plans previs intactes; 11 contractes PHP WASM locals PASS, hosting pendent. NO GO.


### 01/01/2027 · DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01 · Addenda V2

Continuació urgent de la recuperació aprovada: l'informe V1 real NO_SAFE_MATCH amb 85 lots i 1.430 unitats sense escriptura incerta identifica dates recents de fitxers compartits. [Contracte V2 i evidència](DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01.md). SUPERADA PARCIALMENT la limitació V1 de només lectors independents per a transicions endavant de bytes exactes #3072/#3076/#3077/#3081/#3082/6f0da79 i bulk WEB #3086, amb reconstrucció exacta de l'empremta anterior i comprovació de tots els manifests segellats, absència de les branques canviades i igualtat dels grups originals. Cap canvi del migrador, configuració, flags, BD ni cursor; bloqueig si la prova no és completa, còpia i nova previsualització/autorització si RECOVERED. PHP WASM V1 + V2 amb 1.470 entrades fixture, segell alterat i política activa rebutjats, PASS; hosting i conciliació reals pendents.


### 2027-01-01 · DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01 · Addenda V3

- Informe V2 real: `NO_SAFE_MATCH` (5.184 combinacions), run `prod-sif-relacions-20261231-02`, 85/3918 lots, 1.430/75.091 unitats, checkpoint net. Empremtes anterior `85a76afaaeabc19fdf82fac1ab8f792010d2caa87f8a187a895fb00a23d62afa` i actual `81d7ba328e8a21a435a5b224e703ce6550b24c64d2b9061b0fd9b094197a932d`.
- SUPERADA PARCIALMENT l'exigència de reconstrucció de l'empremta anterior exclusivament per al run/pla/parella/comptadors pinats: alternativa de verificació de tots els manifests i grups exactes, 85 lots i 1.430 unitats confirmades amb clau/body_hash/verifyCommitted del diari del motor actual en preview, sense apply, amb rebuts i perímetre fiscal verificats. Qualsevol divergència bloqueja sense avançar ni modificar l'estat. Còpia, nova empremta, desarmament i nova previsualització/autorització només després de prova completa; cap generalització a altres versions.
- IMPLEMENTAT i PROVAT localment amb PHP WASM i contracte de rebuts de prova (V1/V2/V3 PASS); MySQL i verificació efectiva de hosting PENDENTS del report V3. No s'ha modificat el migrador aplicador, configuració/flags ni dades BD; no s'ha executat producció. Vegeu [DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01.md](DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01.md).

## 2027-01-01 · DEC-MIG-PACK-FINAL-2027-01-01-01

**ACORDADA per Meriem**: preparar com a últim pas de la migració la normalització proporcional d'A_PAGAR dels packs vigents amb tarifa original i suma exacta en cèntims; PAGAMENT per ID, despeses/excedents, C/X i D protegits. [Decisió i runbook](DEC-MIG-PACK-FINAL-2027-01-01-01.md). Lector privat independent després de l'auditoria fiscal estable, informe i proposta segellats, sense escriptura de BD ni canvi de migrador/flags. Proves pures PHP 8.3 WASM, MySQL/FTP NV. Pendent paritat de l'allocator WEB greedy respecte de preu proporcional, conciliació de casos facturats/pagats i aprovació del manifest real i executor separat. NO GO d'aplicació.

### 01/01/2027 · DEC-PAY-PROD-TRANSITIONAL-PARITY-2027-01-01-01

**ACORDADA expressament per Meriem:** paritat dels pagaments a PROD transitori, cap flag ni cobrament. [Decisió, abast i límits](DEC-PAY-PROD-TRANSITIONAL-PARITY-2027-01-01-01.md). SUPERADA PARCIALMENT la limitació tècnica de #3106 exclusiva CURS: lectors OTP i intents per font ja qualificada, timeout canònic PROD 30s sense retry, diagnòstic privat, reserva manual sota fence i retirada CURS només amb prova bancària signada terminal. Miralls i hashes alineats. Proves PHP WASM 68 + 47 + 137; especials UC071/UC004, recuperació sense prova bancària, writers, MySQL/FTP i verificació real pendents. No canvi de dades, fiscalitat, flags ni inventari INTRANET.


### 01/01/2027 · DEC-MIG-COBERTURA-WEB-SIF-2027-01-01-01 — Migrar originals, després reconstruir
**ACORDAT l'objectiu i l'ordre de treball per Meriem:** primer inventari i cobertura de les dades a migrar WEB/SIF, després reconstrucció acreditada. [Decisió i límits](DEC-MIG-COBERTURA-WEB-SIF-2027-01-01-01.md) · [runbook](../../sif/private/migration-coverage/README.md). Catàleg separat de 221 SQL del tall, 104 noms WEB i 200 SIF, inventari de les taules físiques visibles, recompte exacte o desconegut, contrast per claus de GESTIO.inscripcions i factures històriques en les dues direccions i cua diferida de reconstrucció. Cap canvi del migrador actiu ni del perímetre, ni còpia indiscriminada de DEV, execució, activació de flags o merge autoritzat. PROVAT parcialment (contracte estàtic i comprovació lèxica); contractes PHP i hosting/MySQL pendents. NO GO. PENDENT VALIDACIÓ FISCAL i decisió per a qualsevol nou executor.


**Seguiment 01/01/2027:** Meriem autoritza expressament integrar la PR #3111 a `main` i sol·licita les rutes FTP, configuracions i crons per obtenir els informes DEV i PROD, sense activar cap flag ni modificar dades. L'autorització s'acota a la fusió del lector independent i les instruccions de desplegament manual; no autoritza la reconstrucció, aplicació de lots ni l'execució del cron per part de l'assistent. Es manté NO_GO per a escriptures i validació PHP/hosting pendent. No es modifiquen paths inclosos en `lotVersion()`.


## DEC-MIG-PACK-FINAL-2027-01-01-02 — Normalització executable i paritat de l'alta PACK

- **Estat:** ACORDADA quant a programació; aprovació de dades NO. Meriem, 01/01/2027.
- Regla: preu proporcional original, cèntims exactes, atribució cobrament per ordre numèric. PREPARE/APPLY/RECONCILE separats del migrador. Reatribució neutra només dins la mateixa factura i amb procedència exacta, autorització posterior del pla; preservació de documents, moviments i claims originals. Casos sense prova REVIEW. No dades, flags, DDL, secrets o crons modificats.
- [Decisió i límits](DEC-MIG-PACK-FINAL-2027-01-01-02.md). [Runbook](../../documentacio/07-operacio-i-desplegaments/PROD-PACK-FINAL-NORMALIZATION-2027-01-01.md).

## 2027-01-01 · DEC-UC112-RECOVERY-PROD-2027-01-01-01 — Paritat cron privat de recuperació

**ACORDADA expressament per Meriem:** adaptar la recuperació d'intents caducats a PROD transitori, sense activar flags ni cobrar. [Decisió i límits](DEC-UC112-RECOVERY-PROD-2027-01-01-01.md). SUPERADA PARCIALMENT la restricció tècnica DEV de #3008: esquema factures, manifest i cursor lligats a entorn/comerç, gate transversal qualificat i gate de font als executors. PREFLIGHT per defecte; font bancària autèntica, autorització APPLY, FTP i MySQL pendents. 114 + 37 + 26 proves offline PASS; cap pagament, retirada real, DDL, flag o canvi fiscal. No es dedueix impagament de temps/silenci.

**01/01/2027 · Seguiment DEC-UC112-RECOVERY-PROD-2027-01-01-01:** Meriem aprova desar l'informe privat del cron per FTP (incloent errors capturables). [Decisió i evidència](DEC-UC112-RECOVERY-PROD-2027-01-01-01.md#seguiment-01012027--informe-privat-del-cron). Fitxer latest + arxiu UTC, publicació atòmica sense identificadors ni secrets; stdout/stderr conservats. 51 comprovacions offline PASS, hosting NV, cap flag, cobrament o mutació de BD.


## 2027-01-01 · DEC-MIG-D17-2027-01-01-01 — Àlies històrics duplicats

**ACORDADA la programació i integració a main per Meriem.** [Decisió](DEC-MIG-D17-2027-01-01-01.md) · [runbook](../../sif/private/migration/lots/D17-COMPLEMENT.md). 17 casos privats (16 candidats a arxiu D i un pendent d'emissió preservat); catàleg d'empremtes exactes, cron lector independent, setè pla disjunt, SQL privat previsualitzable i conciliació de set plans. 291 comprovacions PHP WASM de política amb fixture privat i dades sintètiques; MySQL/FTP i compilació real pendents. NO GO: cap dada, flag, pla anterior o configuració de PROD modificats. Sense impacte WEB/INTRANET.


## 2027-01-01 · DEC-UC112-RECOVERY-MERCHANT-FORMAT-2027-01-01-01 — Compatibilitat literal FUC 8/9 al cron privat

**ACORDADA expressament per Meriem:** el banc li va facilitar el codi de vuit dígits utilitzat històricament; adaptar el cron a 8/9 dígits, sense modificar credencials, activar flags ni cobrar. [Decisió](DEC-UC112-RECOVERY-MERCHANT-FORMAT-2027-01-01-01.md). SUPERADA només validació de longitud exacta 9 d'UC112; identitat literal estricta (cap padding/coerció), entorn, HMAC, proves de tancament definitiu, custòdia i propietaris amb gates/locks intactes. 183 + 37 + 26 + 51 proves offline PASS; hosting/FTP/banc/retirada reals pendents. Cap flag, cobrament, factura ni canvi de BD.


### 01/01/2027 · DEC-MIG-COMPLEMENT-WEB-SIF-2027-01-01-01 — Perímetre complementari i saldos diferits

**ACORDADA la preparació per Meriem:** [decisió i límits](DEC-MIG-COMPLEMENT-WEB-SIF-2027-01-01-01.md). Promocions/codis_errors_web/tramitsDep importació manual; provincies/keywords excloses; REGAL només necessitat acreditada (criteri concret pendent); credit_balance diferit, no backfill ni esborrat. Deu taules amb SELECTs privats de PK absents, divergències i extres en revisió; lector independent de claims WEB/inscripcions, diagnòstic de rellotge i residuals fiscals, no executor ni classificació definitiva dels set plans. [Runbook](../../sif/private/migration-complement/README.md) i [roadmap](../../sif/private/migration-complement/ROADMAP.md). 27 contractes PHP WASM i lint, prova estàtica PASS; MySQL/hosting i verificació fiscal pendents. Cap canvi del migrador, dades, flags, DDL, secrets, plans o codi de runtime. NO GO d'aplicació.


## 2027-01-01 · DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01 — Recuperació sense bloqueig indefinit

**ACORDADA (objectiu) per Meriem:** completar recuperació automàtica de cinc circuits sense flags ni cobrament. [Decisió i límits](DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01.md). Protocol de no-exposició de dues fases PENDENT; mai inferir prova de no-exposició d'absència de registre històric, timeout o caducitat. Productor bancari segueix pendent del contracte; no tocar regles UC112/owners. Implementat només SQL de contrast exacte de custòdia i owner, 61 fixtures SQLite PASS; MySQL/ordre real no resolta, cap mutació, cobrament o activació.


**01/01/2027 · Seguiment DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01:** Meriem reitera completar la recuperació dels cinc circuits sense flags ni cobrar. [Nucli de custòdia](DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01.md#seguiment-01012027--nucli-de-custòdia-de-lliurament) implementat candidat, INSERT nou i capacitat opaca, estats monotònics i transaccions/locks, marca local separada del banc, DDL no aplicat. 115 proves PHP WASM offline PASS. Pendent integració indivisible emissors/replays/owners/callback i font bancària per exposats/històrics. Cap desplegament, dada real, flag o cobrament; no retirada de l'ordre PROD.


**01/01/2027 · Seguiment DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01:** [integració parcial](DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01.md): barrera de sortida dels cinc orígens i productor privat de sobre HMAC via adaptador bancari de confiança, 63 + 42 comprovacions PHP WASM i sintaxi PASS. Sense adaptador real ni renovació local connectada; pendent protocol complet, MySQL i consulta bancària autenticada. Ordre real no retirada; cap flag, DDL, cobrament o mutació de PROD.


## 2027-01-01 · DEC-MIG-ECONOMIC-RECONSTRUCTION-2027-01-01-01 — Migració econòmica i reconstrucció

**ACORDADA quant a preparació, per Meriem:** [decisió i límits](DEC-MIG-ECONOMIC-RECONSTRUCTION-2027-01-01-01.md); [runbook](../../sif/private/migration-economics/README.md). Cens per lots i conciliació de rebuts/assignacions/roots, no inferir cobraments de factures ni usar liquidacions de tutors. Candidats CHARGE/REFUND/PRICE amb originals revisats, grafs/claims, imports exactes, deduplicació i set plans/auditoria abans de considerar noves decisions a PROD. Cobertura prèvia i partició fiscal única via propietaris, matriu 11 WEB + 22 SIF, resta en revisió amb originals. credit_balance diferit. 26 contractes PHP WASM, lint i contracte estàtic PASS. MySQL/hosting, fiscalitat i executors/especialistes restants pendents; no es declara migració completa. Cap canvi del motor existent, plans, flags, dades ni desplegament. NO GO.


## 2027-01-01 · DEC-MIG-PACK-FINAL-QA-2027-01-01-01 — Validació PACK DEV no destructiva

**ACORDADA per Meriem:** [decisió i límits](DEC-MIG-PACK-FINAL-QA-2027-01-01-01.md). Ajust als set plans fiscals, cens segellat, verificació estricta de procedència i moviments, dependències PAY i cron privat DEV de lectura. 10.000 propietats, 125 proves PHP WASM i sintaxi PASS. Pendent execució real del cron DEV i report; la conciliació es projecta en memòria i no aplica ni certifica una escriptura real. Cap canvi del migrador actual, dades, DDL, flag o cobrament. NO GO productiu.


## 2027-01-01 · DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01 — Reintent local sense consulta bancària

**ACORDADA expressament per Meriem:** [decisió transversal](DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01.md). SUPERADA PARCIALMENT la necessitat de consulta bancària/prova definitiva per preparar un nou checkout CURS/PACK/GRUP/USOC/REGAL DEV/PROD. SUPERSEDED preserva l'intent, allibera l'owner local sota transacció, no acredita impagament ni altera saldo. Cinc custòdies locals, replay idempotent, incidència HIGH de possible doble cobrament per autoritzacions solapades, sense assignació automàtica del segon resultat. 99 comprovacions PHP WASM amb PDO doble, lint PASS. MySQL/HTTP/concurrència/hosting pendents; cap flag, DDL, cobrament o consulta bancària. No s'ha retirat l'ordre real.


**01/01/2027 · Seguiment DEC-MIG-PACK-FINAL-QA-2027-01-01-01:** [informe DEV_ONLY i correcció](DEC-MIG-PACK-FINAL-QA-2027-01-01-01.md#seguiment-01012027--informe-dev-dev_only). Diagnòstic separat del propietari de migració, exclusiu a les tres DSN DEV, read-only i veta AEAT PROD/perfils escriptors; QR/AEAT de proves no bloquegen la lectura ni es modifiquen. 23 contractes nous; regressió 10.148 PASS. Cal tornar a executar al hosting. Cap canvi del migrador, dades, flags, secrets o cobrament.

## DEC-UC020-PAY-APPROVED-NET-2027-01-01-01

**ACORDADA expressament per Meriem:** respectar el descompte ja validat i l'import de les matrícules antigues en checkout canònic CURS. [Decisió, límits i proves](DEC-UC020-PAY-APPROVED-NET-2027-01-01-01.md). SUPERADA PARCIALMENT la reavaluació d'elegibilitat a cada pagament de ALUMNE_PRISMA_WEB_LEGACY_V2. Net A_PAGAR i base històrica acreditada, validació prèvia compatible i locks conservats. PHP WASM 33 comprovacions i sintaxi PASS; MySQL/HTTP/FTP pendents, cap flag, cobrament o consulta bancària.

## 2027-01-01 · DEC-MIG-SIF-RECTIFICATIVES-SOURCE-2027-01-01-01 — Font segellada del sisè lector

**ACORDADA per Meriem.** [Decisió](DEC-MIG-SIF-RECTIFICATIVES-SOURCE-2027-01-01-01.md) · [manual](../../sif/private/migration/lots/SIF-DEV-RESIDUAL-RECTIFICATIONS.md). Nova font prior-only opcional per acreditar el cinquè manifest definitiu, per defecte v2 per compatibilitat; controls d'empremtes, cadena, deu parelles i binding intactes. Lint PHP WASM i 47 contractes PASS. Sense dades, flags, plans previs, executor PROD ni impacte WEB/INTRANET. Hosting i BD pendents; NO GO.

## 2027-01-01 · DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01 — Executor complementari històric WEB/SIF

**ACORDADA per Meriem només la programació i integració.** [Decisió](DEC-MIG-ECONOMIC-EXECUTION-2027-01-01-01.md) · [runbook](../../sif/private/migration-economic-final/README.md). Cua privada DEV/PROD; executor revisat CHARGE/REFUND, assignacions i roots exactes, MATCH_REDSYS inequívoc, PRICE, CHANGE, BRIDGE i cobertura prèvia. PREVIEW/APPLY/VERIFY futurs, set plans immutables, auditoria estable, backup verificat, lot atòmic, sense flags. Matriu 33 propietaris, DDL només referenciades (UC106 obsoleta), crèdit diferit. PHP WASM 25 contractes i lint; cens PROD offline complet; cap connexió BD, aplicació, desplegament ni impacte funcional INTRANET. PENDENT VALIDACIÓ FISCAL i hosting. NO GO operatiu.

## 2027-01-01 · DEC-UC112-FRESH-CHECKOUT-2027-01-01-01 — Nova comanda immediata sense esperar el TTL

**ACORDADA expressament per Meriem:** [decisió transversal](DEC-UC112-FRESH-CHECKOUT-2027-01-01-01.md). SUPERADA PARCIALMENT DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01 per a la nova confirmació PAY signada DEV/PROD i clau nova UC088: substitució local immediata del PENDING, replay tècnic preservat, comanda nova, custòdia local i detecció de duplicats intactes. 196 comprovacions offline i lint PHP WASM PASS; MySQL/HTTP/concurrència/FTP pendents. Cap flag, consulta bancària, cobrament o mutació de dades de producció.


## DEC-MIG-MASTER-PANEL-2027-01-01-01 — Full mestre de migracions WEB / SIF

- **Data i aprovació:** 2027-01-01. Meriem aprova centralitzar el seguiment i
  diferenciar el que cal per operar WEB/SIF del que resta per importar i
  reconstruir els registres. No equival a autorització de producció, tall,
  escriptura de dades, canvi de flags o reexecució de plans.
- **Decisió:** afegir al panell existent un full de seguiment A (prerequisits
  operatius, inclosa cobertura fiscal/econòmica activa) i B (històric i registres
  derivats). Mantenir ordre i identitat dels set plans, proves d'origen,
  conciliacions i propietaris. Els casos actius dependents de l'històric
  continuen subjectes a prova; cap manifest segellat es divideix.
- **Alternatives descartades:** un migrador nou o executable genèric que
  repetiria lògica i podria saltar-se permisos; considerar FINISHED sinònim
  de GO; declarar els dos runs fets sense vincular-ne l'evidència exacta.
- **Abast:** `sif/private/migration-master/` i vista GET autenticada
  `sif/public/migracio.php`. Registre local opcional per run i hash del
  controlador; lectura limitada d'informes privats; proposta de configuració
  d'un nou pla coordinat amb permit nul. Els propietaris especialitzats
  mantenen els crons separats. Cap canvi al motor, BD, flags o secrets.
- **Desplegament:** fitxer públic dins el fingerprint VERSION. Només canviar-lo
  després de finalitzar i conciliar tots els runs actius de la versió anterior,
  aturar cron i confirmar absència d'estat incert. No tocar checkpoints.
- **Traçabilitat i acceptació:** `sif/private/migration-master/README.md`,
  `tests/contract.php`. Documentat i implementat al repositori amb proves
  locals de contracte; acceptació HTTP autenticada i desplegament PAY pendents.
  Les decisions específiques de migració fiscal, econòmica, WEB fase 2 i PACK
  continuen vigents.


## DEC-MIG-MASTER-WORKFLOW-2027-01-01-01 — Cua única de propietaris de migració

- **Aprovació i abast:** 01/01/2027, Meriem demana finalitzar programació i
  integrar processos de migració al mateix panell i main, sense repetir
  plans executats, modificar dades ni activar flags. SUPERADA PARCIALMENT
  DEC-MIG-MASTER-PANEL-2027-01-01-01 només en la limitació a lectura i crons
  dispersos. No s'autoritza cap execució, tall, DML o canvi de criteri fiscal.
- **Decisió:** cua privada d'una sola plaça, catàleg fix, POST amb
  autenticació/origen/CSRF i revisió, run explícit i hashes de fitxers.
  Un cron CLI delega a propietaris natius, un tick cada vegada; el controlador
  de lots conserva la seva autorització, cursor i fingerprint. No s'executen
  tasques encadenades ni scripts lliures. Resultat terminal atura; crash
  d'escriptura queda incert; cap retry o renovació de permís implícits.
- **Alternatives descartades:** executar des de GET/HTTP, crear permisos
  automàticament, reconstruir checkpoints, invocar SQL genèric, substituir
  proves originals o inventar operacions/consentiments/owners.
- **Límits:** els modes i configuracions reals dels propietaris es conserven;
  canvis de fase/pla i evidències/decisions humanes segueixen regulats pel
  runbook. No saltar gates de set plans/auditoria/backup. Sense canvis al
  motor, schemas, fiscalitat, flags, dades o manifests. Aturar crons antics
  i no modificar fitxers actius; public/migracio.php és dins VERSION.
- **Traçabilitat:** [runbook](../../sif/private/migration-master/README.md),
  tasks.php, workflow.php, cron.php, public/migracio.php,
  tests/workflow-contract.php. Implementació i proves locals de contracte,
  acceptació HTTP/CLI real, MySQL i desplegament pendents; cap prova amb
  dades reals o aplicació a PROD.

## DEC-MIG-REBUILD-SPECIALISTS-2027-01-01-01 — Reconstrucció específica i recuperació del mateix run

**ACORDADA quant a programació/integració per Meriem, 01/01/2027.** [Decisió i límits](DEC-MIG-REBUILD-SPECIALISTS-2027-01-01-01.md) · [runbook](../../sif/private/migration-economic-final/README.md). Candidats originals de fons amb partició exclusiva, link/slices append-only, vincle d'una línia comercial/fiscal existent, recuperació de fotos originals temporal i combinada WEB. Una prova revisada per lot, mateix propietari i PREVIEW/APPLY/VERIFY, set plans, auditoria, backup/freeze. VERIFY després de resultat incert del mateix run; cap repetició cega. 31 proves noves, 25 anteriors, 20 panell i 41 cua PASS PHP 8.3 WASM, lint PASS. Sense MySQL ni hosting, cap DML, DDL, flag, run o desplegament real. No es declara completitud de 33 taules; els propietaris no derivables i credit_balance es mantenen en revisió/diferit. PENDENT VALIDACIÓ FISCAL, NO GO.

## DEC-MIG-OPERATIONAL-PRIORITY-2027-01-01-01 — Primer operativa WEB/SIF, després històric

**ACORDADA quant a prioritat, programació i integració per Meriem, 01/01/2027.** [Decisió](DEC-MIG-OPERATIONAL-PRIORITY-2027-01-01-01.md) · [A](../../sif/private/migration-priority/README.md) · [B custòdia](../../sif/private/migration-custody-preview/README.md). Cens per IDPAG de només lectura, camps actius i deutes, intents no processats, originals/ponts, indicis econòmics i PACK. Cua A/B, mateix panell i cron. Custòdia PREVIEW d'un original exacte; cap custòdia PROD autoritzada. No depèn dels set plans per llegir, no canvia portes d'APPLY, manifests ni ordres. 29 proves noves, 56 reconstrucció, 20 panell i 41 cua PASS PHP 8.3 WASM, parser PASS. Cap MySQL, prova real, DML, DDL, flag, run o desplegament, ni repetició. PENDENT VALIDACIÓ FISCAL, NO GO.

### DEC-PAY-RETURN-STATUS-NAVIGATION-2027-01-01-01

- Retorns CURS, PACK, GRUP, USOC (via CURS) i REGAL, inclòs el retorn per receptor de PACK/GRUP: recuperar el disseny comú i les còpies privades, preservar els missatges aprovats de confirmació, correu (5 minuts) i imports confirmats.
- Retorn OK: mostrar «Torna a la pàgina de pagament» únicament amb cobrament CONFIRMED/PARTIAL_CONFIRMED verificat i accés original encara disponible. KO: incentivar la consulta del pagament, distingint rebuig/cancel·lació signada, intents substituïts i pendents locals sense afirmar que el banc no ha cobrat. Conservació de REVIEW davant evidència ambigua.
- Navegació per sessió local acotada; revalidació d'accés original, OTP i saldo al checkout. No es creen comandes, no s'activen flags, no s'efectuen cobraments ni consultes bancàries. Vegeu `documentacio/07-operacio-i-desplegaments/PAY-RETORNS-CINC-CIRCUITS-2027-01-01.md`.


## DEC-MIG-PROD-OPERATOR-FORM-2027-01-01-01 — Formulari HTML d'accés a PAY PROD

**ACORDADA quant a programació i integració per Meriem, 01/01/2027.** [Decisió](DEC-MIG-PROD-OPERATOR-FORM-2027-01-01-01.md) · [runbook](../../sif/private/migration-master/README.md). Substitueix el repte Basic de l'operadora de PROD, mateix URL, usuari i hash, no el Basic independent del cron ni el formulari diagnòstic DEV de #2929. Sessió de 15 min i CSRF separat, limitador privat, sense secrets a URL ni bypass. Es mantenen gates i cues originals. 138 + 29 + 56 + 20 + 41 comprovacions i regressió HTTP amb bootstrap actual/anterior PASS PHP 8.3 WASM. Pendent acceptació hosting; no desplegament, migració, MySQL, dades, flags, crons ni permisos. No substituir el controlador fixat a VERSION fins a conciliar runs previs i verificar absència de tasques pendents.

### 2027-01-01 · Correcció tècnica DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01 / DEC-UC112-FRESH-CHECKOUT-2027-01-01-01 — Identitat de terminal Redsys

El callback signat pot expressar el mateix terminal com `1` o `001`; comparar identitat numèrica de terminals positius d'1–3 dígits sense tocar el DS_ORDER, el comerç, el MAC o les dades arxivades. La recuperació local autoritzada anteriorment admet únicament la negativa final signada arxivada amb causa exacta `SIGNED_INTENT_MISMATCH` si revalida el MAC amb la clau i comerç vigents, el mateix ordre/import/divisa, la diferència exclusivament de padding, incident/hash exactes i absència de notificacions, altres evidències, cobrament, claim, cua i vincle fiscal. No es modifica el diari ni l'incident, no s'insereix una notificació retrospectiva ni s'envia correu. Es conserva la política de revisió per a qualsevol altre cas i la detecció de duplicats. [Nota tècnica i desplegament](../../documentacio/07-operacio-i-desplegaments/PAY-REDSYS-TERMINAL-PADDING-2027-01-01.md). Proves PHP WASM: 57 + 196 comprovacions sintètiques sense MySQL, SMTP ni banc. Validació HTTP/FTP/BD real pendent. Cap nova decisió fiscal ni activació de flags.


### Addenda tècnica DEC-MIG-OPERATIONAL-PRIORITY-2027-01-01-01 — PDO_1146 en observació A

Correcció d'implementació del contracte A, no nou criteri fiscal. Report PROD `priority-prod-20270101-01`, ERROR, zero famílies/escriptures; cobertura PROD anterior acredita `historical_pending_issue` no present. Reutilitza el contrast opcional de cobertura, null i revisió quan no és observable, preserva original claims i error SQL efectiu. Report amb diagnòstic d'etapa fixa. No crear taules ni iniciar B. Conservar run anterior i fer nou cens de lectura amb fingerprint corregit. [Addenda i proves](DEC-MIG-OPERATIONAL-PRIORITY-2027-01-01-01.md) · [runbook](../../sif/private/migration-priority/README.md). 44 proves prioritats + 138 auth + 56 reconstrucció + 20 panell + 41 cua PASS PHP 8.3 WASM. Pendent hosting. NO GO.


## DEC-MIG-MASTER-REFRESH-2027-01-01-01 — Seguiment automàtic cada 10 segons

**ACORDADA quant a presentació per Meriem, 01/01/2027.** [Decisió](DEC-MIG-MASTER-REFRESH-2027-01-01-01.md) · [runbook](../../sif/private/migration-master/README.md). Cua activa del mateix entorn: GET autenticat cada 10 s; refresc regió mestre amb nonce existent, desplegables/posició intactes, sense POST, aturada terminal o sessió no disponible. Únic fitxer runtime panel.php, fora dels fingerprints; no tocar public, cron, configuracions o estat. 38 proves panell (18 noves), 138 auth, 44 prioritat, 56 reconstrucció i 41 cua PASS PHP 8.3 WASM; fixture Chromium GET/503/terminal PASS. Cap execució real ni dades/flags canviats; pendent hosting. Es manté NO GO.


## DEC-MIG-MASTER-PROGRESS-2027-01-01-01 — Progrés de tots els propietaris sense reiniciar el cens

**ACORDADA quant a presentació i telemetria de lectura per Meriem, 01/01/2027.** [Decisió](DEC-MIG-MASTER-PROGRESS-2027-01-01-01.md) · [runbook](../../sif/private/migration-master/README.md). Comptadors natius per run/fase, percentatge, pendents i ETA de mostres reals; volum auxiliar rolling de prioritat per unió de claus distinctes, transaccions de lectura, pressupost acotat després del tick. No reinici, no repetir, no DML/DDL ni flags. Excepció FTP de quatre fitxers no pinats, preservant propietaris, cua, checkpoints i autoritzacions. Proves de contracte PHP WASM i parser PASS; hosting i volum real pendents. NO GO.


### Addenda tècnica DEC-MIG-WEB-PROD-PHASE2-2027-01-01-01 — CHECK del panell i PREPARATION_HASH

Informe PROD `ERROR / check / PROOF / PREPARATION_HASH / state=null`. Propietari nou de només lectura per a `web-check`, biblioteques exactes, mateixa normalització de proves ja aprovada per a l'entrada simplificada, no saltar divergències reals. L'antic APPLY es manté byte-exacte; si el resultat és DIRECT_ONLY no admet permís ni encàrrec d'aquella via. Report i panell amb etapa/codi/prova fixa, no escriptures ni reproducció de lots. [Addenda i procediment](DEC-MIG-WEB-PROD-PHASE2-2027-01-01-01.md) · [runbook](../../sif/private/migration/tools/WEB-PROD-PHASE2-EXECUTION.md). FTP només un cop finalitzat el cens prioritari i cua inactiva. Tests PHP 8.3 WASM, 29 CHECK, direct, 48 cua, 41 panell i altres regressions PASS. Pendent hosting. NO GO.


## DEC-MIG-MASTER-INCIDENTS-2027-01-01-01 — Gestió d'incidències del cens prioritari

**ACORDADA quant a presentació/contrast per Meriem, 01/01/2027.** [Decisió](DEC-MIG-MASTER-INCIDENTS-2027-01-01-01.md) · [runbook](../../sif/private/migration-master/README.md). Cens A: recomptes per motiu solapables, files sense IDPAG separades, 24 motius del propietari, prioritat suggerida, ruta de resolució, consulta per IDPAG i blocs acotats de famílies compromeses del mateix run. Cap marcat artificial de resolució, no POST, no SQL ni escriure dades/estats/flags; A/B i portes d'APPLY intactes. Excepció FTP de dos fitxers de presentació fora dels fingerprints; mateix cron, mateix run. 35 proves incidències, 44 panell i regressions PHP WASM/Chromium PASS; informe parcial real contrastat localment, no publicat. Pendent hosting. NO GO.

**Correcció d'integració (01/01/2027):** la consulta GET de filtres aprovada queda admesa al formulari PROD sense obrir POST amb query. Únic runtime `form-operator.php` fora de pins; 175 auth, 35 incidències i regressions PASS. Pendent FTP, mateix run, NO GO. Vegeu addenda de la decisió.


### DEC-MIG-ECONOMIC-PREPARE-2027-01-01-01 · Preparació automàtica de lots econòmics

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-MIG-ECONOMIC-PREPARE-2027-01-01-01.md) · [runbook](../../sif/private/migration-economic-final/README.md). Cua existent, originals revisats per hash, prioritat WEB/SIF actives 0/1/M i saldo observat, lots segellats per propietari, sense repetir cens ni plans, sense escriptura de BD, flags o permisos. Sense originals genera peticions de prova, mai CHARGE/REFUND inferits. 23 proves de contracte i regressions PHP WASM PASS; sense MySQL/hosting. PENDENT VALIDACIÓ FISCAL · NO GO.

### DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01 · Composició exacta i recàlcul operatiu PACK

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PROD-PACK-FINAL-NORMALIZATION-2027-01-01.md). Corrigeix lector de composició A: conjunt exactament inscrit vs catàleg complet o conjunt de checkout publicat, tarifes originals úniques, equivalència econòmica entre GESTIO/WEB, estats 0/1/M, C/X estrictament protegits, snapshots immutables i evidència econòmica directa. Revisa només l'exclusió indiscriminada de C/X de la ruta A; porta de set plans B intacta. PREVIEW nou, PREPARE segellat, zero READY bloqueja APPLY, mateix panell. Contractes PHP 8.3 WASM PASS; pendent PROD/MySQL. No modifica dades, flags, permisos ni plans originals. NO GO.

### DEC-PAY-CRON-PROD-DIAGNOSTIC-2027-01-01-01 · Diagnòstic crons PAY PROD

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-PAY-CRON-PROD-DIAGNOSTIC-2027-01-01-01.md). Rutes canòniques, heartbeat separat Redsys, portes SMTP explícites i supervisor amb diagnòstic sanititzat; cap canvi de flags, permisos, dades, idempotència, migració o AEAT. Verificació hosting i cobrament concret pendents.


### DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01 · Repartiment únicament de PACK íntegrament actius

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PROD-PACK-FINAL-NORMALIZATION-2027-01-01.md). **SUPERADA PARCIALMENT** l'excepció C/X de DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01 i el repartiment històric massiu de DEC-MIG-PACK-FINAL-2027-01-01-01/02: diferir tota família mixta i pack sense prova de conjunt actual publicat; canvi de curs futur, no implementat aquí. A només OPERATIONAL_UNPAID amb membres 0/1/M íntegrament actius, prova original exacta i portes existents. Bloqueig de noves tasques B, PREVIEW nou, sense alterar runs anteriors, conciliacions, migracions, dades ni flags. Contractes PHP 8.3 WASM PASS; pendent PROD. NO GO.

### DEC-PAY-PROD-CRON-SHARED-FENCE-2027-01-01-01 · Connexió segura compartida per crons PAY PROD

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-PAY-PROD-CRON-SHARED-FENCE-2027-01-01-01.md). Compatibilitat de fence coherent i compte compartit només a Redsys CLI; sessions WEB de lectura verificades pels crons revisats, escriptors específics i gates intactes. Sense efectes reals, flags, dades ni migracions. Validació hosting pendent.

### DEC-MIG-DEV-FIRST-2027-01-01-01 · DEV primer i signe residual

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-MIG-DEV-FIRST-2027-01-01-01.md) · [runbook](../../sif/private/migration-economic-final/README.md). DEC-MIG-ECONOMIC-PREPARE-2027-01-01-01 i DEC-MIG-ECONOMIC-RECONSTRUCTION-2027-01-01-01 **SUPERADES PARCIALMENT PER DEC-MIG-DEV-FIRST-2027-01-01-01**, només criteri de font de la reconstrucció comptable disjunta. DEV històric primer, residual per signe, no banc verificat, propietaris i portes canòniques intactes. PENDENT VALIDACIÓ FISCAL i MySQL real; cap dades, flags, plans anteriors ni GO.


### DEC-PAY-PROD-UC047-SCHEMA-2027-01-01-01 · Dependències d'esquema UC047

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-PAY-PROD-UC047-SCHEMA-2027-01-01-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-PROD-UC047-SCHEMA-2027-01-01.md). Inventari WEB PROD sense les dues taules operatives; reutilització dels SQL canònics, detecció anticipada de taules/columnes inclosa SUPERSEDED_BY, diagnòstic segur. No DDL automàtica, no dades, flags, recobrament ni plans de migració modificats. Pendent desplegament i verificació MySQL/hosting.


### DEC-PAY-PROD-UC047-OPTIONAL-2027-01-01-01 · UC047 opcional al cron transitori

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-PAY-PROD-UC047-OPTIONAL-2027-01-01-01.md). **SUPERADA PARCIALMENT** DEC-PAY-PROD-UC047-SCHEMA-2027-01-01-01 només per la via OFF explícita: no exigir les sis taules UC047. Compte compartit CLI, fence qualificat ON, escriptor monetari intacte i resum no versionat verificat en sessió SQL limitada. ON conserva schema, revisions i journal. Operadora ha de posar UC047=0 després de desplegar; no s'han canviat flags, dades ni migracions. Proves de contracte PASS, hosting pendent.

### DEC-MIG-DEV-GRAPH-2027-01-01-01 · Traspàs incremental dels grafs històrics DEV → PROD

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-MIG-DEV-GRAPH-2027-01-01-01.md) · [runbook](../../sif/private/migration-dev-graph/README.md). DEC-MIG-DEV-FIRST-2027-01-01-01 **SUPERADA PARCIALMENT PER DEC-MIG-DEV-GRAPH-2027-01-01-01**: el graf complet substitueix el filtre V1 d'un rebut/una assignació; originals acreditats i relacions mapejades, PREVIEW/APPLY/VERIFY separats, residual només després de l'exclusió verificada. Plans documentals i PACK intactes; PENDENT VALIDACIÓ FISCAL del signe residual i MySQL real; cap dades, flags ni GO.


### DEC-PAY-PROD-HISTORICAL-VIEWS-2027-01-01-01 · Recuperació de vistes fiscals PAY PROD

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-PAY-PROD-HISTORICAL-VIEWS-2027-01-01-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-PROD-HISTORICAL-VIEWS-2027-01-01.md). Reparació explícita de vistes de famílies ja instal·lades, preservant compensacions i consums, sense repetir migracions; auditoria de dependències i bloqueig de claim si l'esquema històric parcial no és llegible. Absència completa DEV admesa; idempotència, gates i registres intactes. 24 comprovacions PHP WASM i lint PASS; MySQL/hosting, rebut real i correus pendents. Cap dada, flag, pla o cobrament modificat.


**Seguiment 01/01/2027 · DEC-PAY-PROD-HISTORICAL-VIEWS-2027-01-01-01:** confirmades quatre col·lisions BASE TABLE a factures i BD_ACTUAL=information_schema en la consulta inicial. Reparació SQL explícita només de ranures buides amb forma exacta i sense índexs/FK/triggers, còpies reservades amb un RENAME atòmic, revalidació del buit; la resta conserva la guarda. No DROP/DML ni flags; cap canvi de PHP runtime. La consulta buida DEV no acredita absència: contrast físic amb filtre sif_dev pendent. 30 proves PHP WASM i lint PASS, MySQL/hosting NV.


### DEC-PAY-PROD-PDF-FONT-CACHE-2027-01-01-01 · Recuperació PDF postpagament sense caches de DEV

**Acordada per encàrrec tècnic de Meriem, 01/01/2027.** [Decisió](DEC-PAY-PROD-PDF-FONT-CACHE-2027-01-01-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-PROD-PDF-FONT-CACHE-2027-01-01.md). tFPDF ignora caches PHP/binàries de fonts d'altres entorns, mètriques per font actual en memòria, errors del parser capturables i report PDF amb estats i comptadors de cua. Custòdia, idempotència, portes SMTP, cobrament, factura, flags i migracions intactes. Reproducció antiga i regressió PHP 8.3 WASM PASS; causa concreta, hosting i lliurament SMTP pendents.


### DEC-MIG-BULK-RESIDUAL-2027-01-01-01 · Traspàs optimitzat i preparació residual WEB/SIF

**Acordada per Meriem, 01/01/2027.** [Decisió](DEC-MIG-BULK-RESIDUAL-2027-01-01-01.md). Consultes i INSERT compatibles per lots dins de cada graf, transport gzip verificat, PREVIEW paginat i preparació residual per pàgines amb proves revisades dels propietaris. Mestre, crons, transaccions, gates, plans i originals fiscals preservats. NO GO operatiu: MySQL/hosting, volum i conciliació final pendents; cap dada ni flag modificat.


### DEC-MIG-DEV-BULK-2027-01-02-01 · Compatibilitat DEV real i traspàs incremental

**Acordada per Meriem, 02/01/2027.** [Decisió](DEC-MIG-DEV-BULK-2027-01-02-01.md). Complementa el motor massiu ja integrat (#3174), no el duplica: clau històrica DEV acreditada, imports tancats SNAPSHOT_COMPLETED, perfils i contexts de relació tipats, punter fiscal exacte i preservació dels snapshots històrics. Exclou auditoria nativa DEV. 83 comprovacions de contracte PHP WASM i lint PASS; verificació MySQL/hosting, desplegament i aplicació pendents. No es modifica cap BD ni flag ni es repeteix cap pla.

### DEC-PAY-INVITACIONS-OPAQUES-PERMANENTS-2027-01-02-01 · Enllaços opacs reutilitzables

**Acordada per Meriem, 02/01/2027.** [Decisió](DEC-PAY-INVITACIONS-OPAQUES-PERMANENTS-2027-01-02-01.md). SUPERADES PARCIALMENT DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 i DEC-PAY-CURS-INVITACIONS-PROD-2026-12-31-01 només format i caducitat de noves invitacions. Còdec opac permanent, lectors previs i OTP/revocació vigents; errors privats classificats. Cap dada, flag, secret ni desplegament modificat; verificació hosting pendent.


### DEC-MIG-RESIDUAL-PARALLEL-2027-01-02-01 · Preparació residual anticipada i revisió dels retinguts

**Acordada per Meriem, 02/01/2027.** [Decisió](DEC-MIG-RESIDUAL-PARALLEL-2027-01-02-01.md) · [runbook](../../sif/private/migration-residual-stage/README.md). Revisió de holds a partir de snapshot privat del checkpoint, arrels i dependències exactes, candidat suplementari segregat; preparació provisional d'originals i prioritat WEB/SIF PROD amb el cens existent. Mateix panell, sense alterar el hash ni el checkpoint DEV i sense proves aplicables abans de VERIFY. Proves de contracte locals PHP WASM i regressions PASS; MySQL/hosting, resolució individual, desplegament i exclusió final pendents. Cap dada, flag, permís ni pla anterior modificat. NO GO.

### DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01 · Destinatari sota el codi

**ACORDADA per Meriem, 02/01/2027.** [Decisió](DEC-PAY-OTP-MASCARA-TOTS-CIRCUITS-2027-01-02-01.md). Recuperar la màscara SMTP sota el codi en totes les pantalles OTP; pont històric només si el localitzador està íntegrament autenticat, mantenir CBC i errors neutres. Sense dades, flags, pagaments ni desplegament.

### DEC-UC112-CONSOLIDATED-RECEIPT-2027-01-02-01 · Fracció prèvia liquidada no és intent pendent de retirar

**Acordada per Meriem, 02/01/2027.** [Decisió i evidència](DEC-UC112-CONSOLIDATED-RECEIPT-2027-01-02-01.md). CURS/AP, USOC/directe, PACK i GRUP: prova positiva de les cinc custòdies i assignacions completes abans d'ometre la retirada del PENDING ja liquidat. Nou checkout sota els guards de saldo, no mutació de cobrament/owner, replays i SUPERSEDED/REVIEW no relaxats. 413 comprovacions UC112 i regressions específiques PASS; fallades prèvies de suites antigues contrastades a la base. MySQL/HTTP/FTP pendents; cap modificació de dades ni flag.

### DEC-PAY-OTP-CBC-EVIDENCIA-2027-01-02-01 · Màscara del destinatari per a CBC original acreditat

**ACORDADA per Meriem, 02/01/2027.** [Decisió](DEC-PAY-OTP-CBC-EVIDENCIA-2027-01-02-01.md). Mateixa màscara sota el codi; llegeix evidència privada del token original complet, entorn, ruta, font i IDPAG, només després d'abast i SMTP acceptat. Contacte OTP vigent, CBC no acreditats neutres. Cap DML, flag o desplegament; originals reals pendents d'acreditar.

### DEC-WEB-PUBLIC-PROD-2027-01-02-01 · Pàgines públiques WEB PROD i slider

**ACORDADA per Meriem, 02/01/2027.** [Decisió](DEC-WEB-PUBLIC-PROD-2027-01-02-01.md) · [runbook FTP](../../documentacio/07-operacio-i-desplegaments/WEB-PROD-PUBLIC-PAGES-2027-01-02.md). Lectures WWW amb production sense flags de preview, DEV/PRE intactes; resum AJAX scoped compartit, contacte POST amb flag independent, slider PHP 8.2 amb grups i cas buit, layout public/app/vendor/private i retirada prudent de còpies antigues. SUPERADES PARCIALMENT restriccions PROD de perfils/resum/contacte i ampliació topologia WEB DEV; no relaxar escriptors, PAY, SIF, dades o flags. Proves PHP 8.2 WASM i Node PASS, MySQL/HTTP/FTP/SMTP i dependència app reglets pendents. Cap desplegament.

### DEC-WEB-PROD-INCIDENCIES-2027-01-02-02 · Incidències de posada en servei WEB

[Correcció i límits](DEC-WEB-PROD-INCIDENCIES-2027-01-02-02.md) · [runbook FTP](../../documentacio/07-operacio-i-desplegaments/WEB-PROD-INCIDENCIES-2027-01-02.md). Dins recuperació original aprovada DEC-WEB-PUBLIC-PROD-2027-01-02-01: 1201 títol slider opcional, targetes docents/autors i destí públic compartit amb noindex, avís festius HTML limitat, etiqueta regal sense filtrar codi. Diagnòstic reproduït allowlist DEV stale (configuració manual PROD), clau params curta incompatible amb PROD; política criptogràfica nova pendent de decisió. Proves locals PASS; BD/HTTP/FTP/SMTP/TPV i desplegament no acreditats. No dades ni flags.

### DEC-UC017-PROD-CLAU-LEGACY-2027-01-02-01 · Compatibilitat clau curta REGAL PROD

**ACORDADA per Meriem, 02/01/2027.** [Decisió](DEC-UC017-PROD-CLAU-LEGACY-2027-01-02-01.md) · [runbook](../../documentacio/07-operacio-i-desplegaments/UC017-PROD-CLAU-LEGACY-2027-01-02.md). SUPERADA PARCIALMENT la limitació a DEV de DEC-UC107-REGAL-RECONCILIACIO-DEV-2026-12-30-04 i el NO-GO per longitud de DEC-WEB-PROD-INCIDENCIES-2027-01-02-02. Acceptar clau vigent no buida (sense mínim) només per v2 PROD, BD gestio/web, HKDF de domini estable; clau llarga i DEV anteriors compatibles, no s'amplia CBC curt ni PRE/TEST. Lector KO, còpia PAY i manifest alineats. HKDF no augmenta entropia. Slider sense títol confirmat. Proves PHP sense BD PASS; cap dada, flag o desplegament.


### DEC-WEB-PROD-TUTORS-REGAL-2027-01-02-03 · Cursos del docent i reserva REGAL PROD

[Correcció i evidència](DEC-WEB-PROD-TUTORS-REGAL-2027-01-02-03.md). Dins l'abast de recuperació original acordat: relació activa de tutories i targetes públiques, eliminar el fetch posterior a INSERT regal (2014 HY000) sense relaxar replays/locks, mirall PAY i hash alineats. PACK v2 format coherent; pendent diagnòstic de PAY PROD. Proves locals PASS; BD/HTTP/FTP i recuperació del regal possiblement inserit pendents. No dades, flags ni desplegament.


### DEC-PAY-GROUPED-PROD-RENDER-OTP-2027-01-02-01 · Render OTP agrupat PROD

[Correcció i evidència](DEC-PAY-GROUPED-PROD-RENDER-OTP-2027-01-02-01.md). Dins paritat transitòria aprovada: substituir guard DEV/PRE obsolet en render PACK/GRUP per la mateixa política SIF de font PROD qualificada, sense relaxar OTP/token/checkout o gates. Diagnòstic de la referència afbda29e971e6901 a VIEW_RENDER; miralls/hashes alineats. 80 comprovacions PHP offline PASS; BD/SMTP/HTTP/FTP pendents, no dades, flags, pagament ni desplegament.

### DEC-PAY-PREFLIGHT-PAGAMENT-PROD-2027-01-02-01 · Validació abans d'OTP i pàgines PACK/GRUP PROD

**ACORDADA per Meriem, 02/01/2027.** [Decisió](DEC-PAY-PREFLIGHT-PAGAMENT-PROD-2027-01-02-01.md). Preflight de localitzador autenticat/CBC acreditat; no OTP per D/C/X sense abast actiu; CBC no acreditat neutre, original agrupat i generació de checkout preservats; nous gl1 PACK/GRUP si clau apta, CBC compatible amb cutover OFF, CURS ci3 pel gate existent. Proves locals PHP 166+33+84, 16 sintaxis i Node PASS. Hosting i desplegament pendents; cap dada ni flag.
