# P0 · Compatibilitat d'URL de pagament històriques (#2172)

## Estat i límits

No és una nova ruta de cobrament. CURS i REGAL ja disposen de descodificació
històrica; PACK/GRUP disposa de compatibilitat V1 amb flag, data límit i
allowlist SHA-256 exacta. La llista no es pot reconstruir des de l'IDPAG: el
token antic porta IV aleatori i la MAC no autentica aquest IV. No s'ha de
permetre a una petició del client autoinscriure el seu hash.

Aquest lot prepara la llista a partir d'evidència fiable. No valida emissió,
titularitat, deute, revocació, clau o drets econòmics per si mateix. No activa
flags ni substitueix verificació OTP, guards SIF o el lector actual.
El compilador és CLI privat i no és un endpoint FTP/PAY públic.

## Procediment operatiu

1. Obtenir d'arxius de correu **originals emesos**, no de peticions entrants,
   les URL de pagament PACK/GRUP de producció. Revisar la vigència i emissió,
   excloure les revocades, canvi de pagador/baixes i casos ambigus. Preservar
   l'original exactament; no copiar al repositori ni a Trello.
2. En un fitxer privat, una URL completa per línia, sense HTML ni paràmetres
   de seguiment. No usar cap token de proves o DEV en producció.
3. En una còpia local del repositori amb PHP CLI:
   `php sif/scripts/compile-grouped-legacy-link-inventory.php < urls-verificades.txt > hashes-privats.txt`.
   Protegir ambdós fitxers i evitar el terminal compartit. Si hi ha una línia
   invàlida no es produeix cap allowlist. Revisar-ne el motiu amb l'original;
   no alterar ni inventar tokens.
4. La sortida conté únicament els SHA-256 separats per comes i deduplicats.
   Després de QA i aprovació explícita, el valor es pot copiar a
   GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST del runtime privat corresponent.
   No modificar GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT ni la data límit fins
   que s'acordi. Si el volum excedeix els límits de l'entorn, implementar una
   font privada escalable abans d'activar; no truncar ni ampliar l'accés.
5. Als enllaços no recuperables, Secretaria ha de verificar la titularitat
   i facilitar un enllaç nou canònic; no tornar a inscriure l'alumne ni
   reactivar l'antic TPV. El missatge de suport no ha de demanar token ni DNI.

## Acceptació pendent

- Verificar cobertura d'arxiu, fonts d'emissió i rotacions de clau, incloses
  URL amb + / =, %2B %2F %3D, redirecció WEB→PAY, cookies i 303.
- Provar CURS, PACK, GRUP, REGAL, TALLER i confirmacions separadament.
- Casos amb pagament parcial/total, factures prèvies, canvis/baixes,
  pagadors tercers, deute pendent, callbacks tardans i revocació.
- QA OTP, saldo i idempotència SIF a DEV/PRE; no activar PROD.
- Inventari real absent: no es pot declarar cobertura total ni GO transitori.

## Evidència local 11/12/2026

PHP 8.4.24 CLI: 20/20 assertions PASS. Lints PASS dels dos fitxers nous i tres dependències reals (autoload, PayWebRouter i GroupedPaymentLegacyCompatibility), amb blobs SHA idèntics a la branca. Fixture reduïda del registre de rutes (totes les pàgines reals; altres tipus de ruta buits) i de PayBrowserPrivacy (constant TOKEN_ROUTES real; no execució de cookies). Execució CLI amb línia invàlida: exit 1 i stdout 0 bytes. No és una prova HTTP/Apache, MySQL, OTP, Redsys ni de producció. Dates de les proves són sintètiques, no configuració aprovada.

La UI PACK/GRUP d'accés denegat evita el bucle de tornar a obrir el mateix enllaç: indica verificació i reemissió si escau, sense nova inscripció ni duplicació. S'ha incrementat la versió de l'script en el shell WEB; pendent comprovar el mirall/manifest de PAY i el render real. No s'ha acreditat emissor INTRA general per PACK/GRUP (l'emissor CURS existeix); recuperar els casos no inventariats segueix pendent a #2172.

## Decisió posterior: recuperar l'IDPAG i redirigir (11/12/2026)

La via preferent és la recuperació automàtica; l'inventari de correus queda com a eina auxiliar, no com a requisit del recorregut nou. La PR #2173 incorpora:

- Entrada històrica de CURS, PACK/GRUP i REGAL al controlador PAY abans de renderitzar el checkout; pantalla neutra, identificador de vista aleatori, cookie privada HttpOnly/Secure/SameSite Strict i resposta 303. El GET no fa consultes de negoci ni enviaments.
- Lectura de la clau històrica activa única de params; descodificació legacy com a candidat, no com a autorització. Resolució actual de tots els membres de l'IDPAG, producte i estat; rebuig d'ambigüitats. REGAL resol CODI a regal.ID, no a inscripcions.IDPAG.
- L'usuari indica el correu del pagador actual; la mateixa instantània de contacte OTP valida la coincidència abans de l'enviament. La resposta de sol·licitud no revela l'existència ni el correu. Es reutilitzen els límits, verificació i grant dels serveis OTP existents.
- Després de verificar, es rellegeix l'abast i es revalida el grant actual. Només llavors es lliura el token nou (CURS v1, PACK/GRUP gp2, REGAL v2) en cookie canònica de vista, amb redirecció 303 i sense token nou a URL/HTML.
- Barreres contra replay directe de la cookie legacy als AJAX antics mentre el flag està actiu. Rebuig d'overflow numèric del desxifrador compartit.
- Flag SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED=0 per defecte; activable només DEV/PRE i amb OTP, revocació i cutover canònics. El GRUP requereix també confirmació explícita del drenatge legacy: verificar el nom i disponibilitat del flag en el catàleg runtime abans d'activar. Cap canvi de secrets reals, DDL, pagaments o desplegament.

Limitacions: no s'han inclòs TALLER ni rutes de confirmació en aquesta conversió. Tokens de claus rotades o absents, rutes no reconegudes, IDs no migrats/reutilitzats, formats no canònics i casos revocats/ambigus necessiten revisió de Secretaria. Enllaços amb query no buida es deneguen. No es pot inferir el dret econòmic a partir del token CBC; els guards canònics continuen sent obligatoris. El recorregut REGAL pagat/revocat segueix les regles del servei OTP existent.

Proves afegides: sif/tests/Unit/HistoricalPaymentAccessTest.php (forma CBC, rutes, tipus i cardinalitat IDPAG, estats, cookies/selector, exclusió de modern/confirmació, flags i desxifrat/overflow/MAC). En aquesta iteració no s'ha executat encara el fitxer complet ni les proves HTTP/MySQL/SMTP. No confondre amb els 20 PASS del lot anterior (compilador). Abans de GO: validar amb enllaços reals desidentificats, claus i migració IDPAG, pagaments/fraccions, descompte, baixa, pagador delegat, intents tardans, canvi de contacte, rate-limit global antiabús, replay i same-origin; verificar mirall PAY, resposta de la UI, cookies i accés amb el nou token. PROD requereix una decisió i QA separats, inclosa la disponibilitat de l'OTP canònic.

## 13/12/2026 — Simplificació UX definitiva acordada

Aquesta secció substitueix el recorregut intermedi descrit l'11/12.
- Es retira /recuperarPagament/ i el formulari de correu manual. L'enllaç CBC antic de CURS, PACK/GRUP o REGAL redirigeix directament amb 303 a /pagament/, /pagaments/ o /regal/pagament/ amb selector opac de vista. El GET no genera enviaments ni consultes de negoci; en carregar el panell OTP habitual, el servei resol l'IDPAG/codi REGAL automàticament en les operacions OTP existents.
- La vista històrica només renderitza el component de codi d'accés, sense formulari de pagament, imports, curs, identitat, correu ni token canònic. Es reutilitza fresh-paid-access-code.js (mateixos IDs/classes i endpoints d'UC-1764) dins els shells habituals, no un formulari ni un OTP paral·lel. Es manté el comportament dels enllaços nous; els dos fitxers OTP originals han recuperat exactament els blobs originals (0d6a84f6 i ab04ad3a).
- Cookie històrica host-only, HttpOnly/Secure/SameSite Strict, segell HMAC separat pel selector i caducitat de 900 s al servidor; h1.<view> només acceptat pel gateway OTP, mai pels serveis de cobrament. S'elimina la cookie històrica en promocionar l'accés; el token modern v1/gp2/v2 va a la cookie canònica de nova vista, amb redirecció interna després de revalidar el grant, el contacte i l'abast. El navegador rebutja URLs externes, altres rutes i selectors incorrectes.
- L'OTP s'envia només per acció de l'usuari al pagador vigent resolt pel servei. No es demana l'email, no es retorna masked_destination al candidat i el resultat públic de sol·licitud és neutre. Es conserva el límit per inscripció/IDPAG de l'OTP; nou límit agregat conservador de 20 challenges/minut (compta tots els challenges, limita només peticions històriques) amb GET_LOCK MySQL sense espera, alliberat en finally. El valor és una decisió tècnica provisional i requereix proves de concurrència i capacitat; també cal rate-limit d'ingrés contra abús de peticions i correus abans d'activar PROD. El format CBC no acredita emissió/identitat.
- CURS incorpora missatge d'error AJAX neutre; no es reactiven writers, callbacks ni automatitzacions fiscals.

### Proves locals d'aquesta iteració

- PHP 8.4.24 CLI: PASS 55 assertions amb els blobs exactes 90c280f9 (controller), 66bb8591 (service), 2a9006f1 (test), 82eb1ee5 (router), 90a70691 (autoload). Lints dels dos fitxers principals i test PASS. Fixtures reduïdes: constant TOKEN_ROUTES real de PayBrowserPrivacy, llista pages real de routes, mètode enabled() de PaymentAccessOtpService i classe LegacyPaymentToken::decode exacta (sense la segona classe USOC). No s'han executat els serveis OTP o MySQL reals. Proves de format, cardinalitat, ruta, caducitat, manipulació cookie, vista neutra, flags, desxifrat i overflow.
- Node 22.16.0: node --check del JS compartit PASS. HistoricalPaymentOtpUiTest.js PASS (3 rutes històriques, 5 denegacions de redirecció insegura, flux OTP normal i inicialització repetida). Blobs exactes f00d928d i 557f4996. DOM i HTTP simulats; no navegador real.
- Pendent: lint i prova integral del gateway i scripts modificats, MySQL/SMTP/Apache/Redsys, concurrència, verificació de configuració de GRUP, mirall FTP, rotació de claus, casos de baixa/canvi/fraccions i rebuts ja cobrats, TALLER i confirmacions. No validar PROD ni activar flags amb aquestes proves. No s'ha consultat Actions. Cap desplegament ni integració main.

## Seguiment 30/12/2026 · paritat visual

Vegeu [DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01](../../00-control/01-governanca/DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01.md): la verificació neutra s'adapta als contenidors i títols habituals dels quatre tipus sense exposar dades ni alterar el flux OTP. Candidat amb proves locals parcials; validació PHP i visual PAY-DEV pendents.


## Seguiment 31/12/2026 · OTP històric DEV no rebut a QA

Meriem informa que, després de sol·licitar el codi amb un enllaç antic CURS, no arriba a la bústia de proves. Reobertura de l'enllaç original WEB-DEV en navegador: redirecció a PAY-DEV amb selector opac i títol «Pagament d’inscripció» / OTP adaptat (#2921). No s'ha sol·licitat un altre codi (evitar consum/reintent) ni verificat o cobrat res.

**Troballa de codi:** el gateway OTP canònic usa `ConnectionFactory::makePaymentAccessWebReader()`, però el controlador històric feia servir `makeLegacy()` a totes les accions OTP. Amb el fence transitori DEV i la configuració de lector general, pot fallar abans de resoldre l'IDPAG o preparar SMTP; la resposta del candidat CBC és voluntàriament neutra i el catch no registrava el motiu. No hi ha prova que aquesta fos la causa exacta de la petició de Meriem: també poden intervenir clau antiga, gates, pagament sense pendent, contacte, límit, esquema o transport.

**Correctiva tècnica**, continuació de DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 i DEC-PAY-ACCESS-OTP-2026-11-14-01; es reutilitza el lector READ ONLY existent del gateway OTP, incloses les comprovacions d'entorn, host HTTPS, fence, perfil i esquema. Fora del camí DEV qualificat el factory conserva la política original. No es canvien titularitat, claus, revocació, permisos, flags, SMTP QA, dades ni selectors de ruta. No es modifica el GET neutre ni es reactiva cap writer. Afecta els tres endpoints de les quatre famílies CURS/PACK/GRUP/REGAL.

En peticions explícites d'OTP DEV, `X-Prisma-Payment-Access-Trace` porta una referència aleatòria (mateixa forma per al candidat vàlid o invàlid). El registre privat `PAY_HISTORICAL_OTP_REQUEST` conté aquesta referència, outcome i, si no s'acredita acceptació, etapa i motiu d'una llista tancada; no hi ha token, matrícula, correu, codi, clau, SQL o text d'excepció cru. La resposta JSON neutra i la denegació de verify es preserven; el missatge SMTP_ACCEPTED no acredita el lliurament a la bústia. Cap canvi del comportament PRE/PROD ni dels missatges d'error d'invitacions natives CURS.

**PROVAT parcialment:** `node sif/tests/Unit/HistoricalPaymentOtpUiTest.js` PASS (contracte de lector/neutralitat, 3 rutes històriques, 5 redireccions insegures, OTP normal/reinicialització). Test PHP ampliat per neutralitat/log privat DEV, no log PRE/status i motius tancats; no executat perquè l'executor no té PHP CLI. No s'ha verificat MySQL ni SMTP. **NV DEV:** després de publicar el controlador, una única petició QA autoritzada amb l'enllaç original, consultar el log PHP pel trace/interval i, si escau, l'estat i acceptació a `payment_access_challenge` (sense recuperar OTP ni revelar PII). No reintentar un SMTP incert a cegues. Cap activació, desplegament o canvi de dades.

## Seguiment 31/12/2026 · Trace DEV amb SCOPE_INVALID

Una única petició explícita en navegador a les 04:20 CET després de #2989 ha retornat el missatge neutre i no ha aparegut cap nou OTP a la bústia QA durant la comprovació. Meriem aporta el log PHP amb `outcome=NOT_CONFIRMED stage=SCOPE reason=SCOPE_INVALID`. El lector WEB i l'etapa de configuració ja s'han superat en aquesta petició; no s'ha arribat a l'OTP/SMTP. No es disposa de l'IDPAG ni de les files físiques de WEB DEV, i la causa exacta de la denegació encara no està demostrada.

El circuit original desxifrava IDPAG i buscava tipus actius, incloent TALLER amb el seu circuit propi. El recuperador actual valida tots els membres d'IDPAG, producte i ruta, cardinalitat i activitat, conforme a DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01 i DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01. No s'ha de canviar el criteri ni convertir un TALLER en CURS per obtenir OTP.

**Ampliació del diagnòstic existent, no nova regla:** excepció tipada `HistoricalPaymentScopeException` amb missatge i codi antics intactes; la traça privada DEV distingeix absència de files, límit, ID de membre invàlid o duplicat, productes barrejats/no suportats, ruta incompatible, CURS no únic/inactiu, membres actius insuficients PACK/GRUP, candidat desactivat/format, REGAL no trobat/no únic/codi no coincident i font signada incompatible. Whitelist tancada; cap identificar personal, IDPAG, clau, token, SQL o correu al log. Neutralitat de resposta, verificació, gates, revocació, pagador i deute intactes. PRE/PROD no guanyen traça CBC; cap canvi de DDL ni de dades.

**PROVAT parcialment:** Node `sif/tests/Unit/HistoricalPaymentOtpUiTest.js` PASS en el codi candidat (lector, resposta neutra i 3 rutes/5 denegacions/fluxe normal). Suite PHP ampliada amb denegacions i whitelist; no executada perquè PHP CLI no està disponible. **NV DEV:** publicar conjuntament el controlador, servei i la nova classe, fer una única petició QA amb l'enllaç original i contrastar el motiu privat amb els registres del pagament a WEB DEV; si es coneix IDPAG, contrastar en només lectura tipus, estat i cardinalitat (sense dades personals). No considerar resolt l'enviament fins a acceptació SMTP i recepció QA. Cap desplegament, flag, pagament o reintent executat en aquesta correctiva.

## 31/12/2026 · Presentació històrica i peu compartit

Seguiment de DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01 i #2172. Reproduït a PAY-DEV abans de demanar cap codi. El peu compartit mostrava l'excepció del bloqueig SQL. El seu únic SELECT consulta events i l'antic catch retornava directament el missatge. La incidència és independent de la denegació SCOPE de #3028.

PAY conserva el peu comú amb un enllaç al calendari WEB, sense obrir la connexió antiga. WEB conserva la lectura d'esdeveniments. En cas d'error es registra un motiu fix sense detalls interns al navegador. CURS, PACK/GRUP i REGAL reutilitzen el text de contacte de la plantilla privada i el panell OTP, amb el camp de sis xifres després de demanar el codi o triar «Ja tinc un codi». El GET històric es manté neutre fins a l'OTP. Cap canvi de permisos, excepcions SQL, titularitat, consultes de negoci, flags ni dades.

Prova local Node HistoricalPaymentOtpUiTest.js PASS amb DOM i HTTP simulats, tres rutes, represa sense reenviament, redireccions, separació de calendari i cinc hashes del mirall. PHP CLI no disponible. Pendents PHP, FTP, navegador postdesplegament, calendari WEB, correu i verificació completa de pagament. Desplegar conjuntament el controlador i el mirall PAY (ajax/mostrar_footer_2.php, les tres pàgines, JS compartit i manifest). No implica autorització de producció.

## 31/12/2026 · Reversió selectiva de la presentació de #3034

Meriem informa que el pagament no funciona i ha aparegut el botó de codi. [DEC-PAY-RESTAURA-OTP-UI-2026-12-31-01](../../00-control/01-governanca/DEC-PAY-RESTAURA-OTP-UI-2026-12-31-01.md): controlador i JS restaurats al blob previ a #3034, entrada directa del codi i sol·licitud existents; peu corregit preservat. Versions cache 20261231-otp-restore i hashes del mirall actualitzats. Node PASS (tres rutes, codi preexistent, redirects, OTP normal, hashes). No implica resolució del SCOPE ni verificació de correu o cobrament: pendents hosting i cas concret. Cap flag, dada o desplegament.

## 31/12/2026 · Continuació OTP a la mateixa pàgina

Després de #3054 publicat, Meriem informa de la navegació a /pagament?view=. Localitzats start() i window.location.replace(redirect) de la recuperació històrica #2173/#2214. DEC-PAY-OTP-CONTINUACIO-MATEIXA-PAGINA-2026-12-31-01: GET directe continua al shell amb selector intern; després d'OTP, el client usa el successor només en l'AJAX del renderer normal. REGAL privat s'alinea amb WEB. No retirar OTP/validació/revocació. PHP 8.3 WASM 187 assertions PASS, syntax PASS; Node PASS tres loaders, OTP, denegacions i vuit hashes. [Decisió](../../00-control/01-governanca/DEC-PAY-OTP-CONTINUACIO-MATEIXA-PAGINA-2026-12-31-01.md). Hosting i comparació visual real pendents; no es pot confirmar el cobrament. Cap flag, dada o desplegament.


## 31/12/2026 — Resum original CURS per a ci2

[Meriem confirma el flux original i autoritza restablir-lo](../../00-control/01-governanca/DEC-PAY-CURS-RESUM-ABANS-OTP-2026-12-31-01.md). #3057 eliminava la navegació post-OTP, però no el panell neutre de #2173/#2214. Les invitacions ci2 autenticades i resoltes entren al renderer canònic existent, sense grant; CBC manté OTP previ. PHP 8.3 WASM 201 assertions PASS i Node PASS. Error 1501 a DEV pendent de línia PAY_CHECKOUT_1501; no hi ha verificació/desplegament físic ni cobrament real.

## 31/12/2026 · Reversió del treball de recuperació històrica

Meriem demana desfer els canvis d'aquest fil després d'informar d'incidències de pagament. Abast de la candidata: recuperar la presentació neutra anterior a #2921 per als enllaços antics, recuperar el mètode OTP anterior a #2989 i retirar el diagnòstic detallat de #3028 i la seva excepció. No es modifica el criteri d'unicitat d'IDPAG ni s'autoritza cap cobrament. La interfície de #3034 ja es va retirar a #3054. Es manté provisionalment la correcció del peu que #3054 va conservar expressament, pendent de confirmació. Recuperar la versió anterior del peu reintroduiria la consulta legacy d'events i l'exposició de l'error SQL. No es reverteixen #3057 ni #3059. Es manté l'històric documental de les decisions.

Node HistoricalPaymentOtpUiTest.js PASS local amb simulació i verificació de vuit hashes. PHP, MySQL, SMTP, navegador i desplegament postreversió no verificats. Tornar al lector anterior pot impedir l'accés històric en entorns amb permisos restringits. No emprar el paquet parcial #3028/#3034 per desplegar aquesta versió.
