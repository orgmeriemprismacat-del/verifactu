## 2026-11-11 · DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01 — Notificacions per rols i apartat sense .php

**ACORDADA expressament:** les notificacions es mostren segons els rols vigents de la intranet i els permisos de la fila real d'`apartats`; l'apartat té URL neta `/notificacions/` i es resol pel despatxador existent, no per una URL `.php` desada a BD. Els correus d'errors continuen intactes; campana i safata són complements. **Codi revisat en PR #1691 DRAFT, no fusionat, sense SQL/HTTP/HMAC executat ni desplegament.** [Decisió i riscos](DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01.md).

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