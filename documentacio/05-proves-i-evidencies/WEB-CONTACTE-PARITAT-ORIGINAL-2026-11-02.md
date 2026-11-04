# WEB-DEV /contacte — correcció de paritat visual original

**Data:** 02/11/2026  
**Estat:** implementat en branca i comprovació estàtica; pendent PHP, HTTP, MySQL i navegador reals.  
**Motiu:** després de la recuperació inicial #1446 i del CSP de Font Awesome #1448, la responsable comunica que la pàgina conté elements, textos i icones diferents dels originals i l'avís visible de proves no era acceptable.

## Fonts originals de veritat

- `codi-drive/web-actual/Contacte.php`: `mostrarIcones()`, `mostrarFormulari()`, `mostrarInput()`, modals i horaris.
- `codi-drive/web-actual/pagina_contacte.php`, `ajax/mostrar_contacte.php` i `css1619773569/contacte.min.css`.
- `web/public/ajax/mostrar_header_2.php` i `web/public/ajax/mostrar_footer_2.php`: navegació i peu reals.
- Decisió vigent `DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01`: totes les pàgines usen `PublicPrismaShell` i no fabriquen capçaleres particulars.

## Paritat restablerta

- Text introductori original exacte: «Si tens qualsevol pregunta sobre els cursos o serveis de PrisMa, no dubtis a visitar-nos o a contactar amb nosaltres per telèfon o mitjançant el nostre formulari.»
- Tres columnes originals «Horari / Telèfons / WhatsApp» i icones `fas fa-user-clock`, `fa fa-phone` girada 90°, `fab fa-whatsapp` amb mida i separació originals.
- El mòbil a WhatsApp torna a mostrar el **número**, no la paraula «WhatsApp» com a text de l'enllaç. En escriptori, «Fix: ... / Mòbil: ...»; en mòbil els enllaços `tel:+34`.
- Horari d'estiu només juny–setembre; avisos opcionals `festius_text`/`festius_dates` si les taules existeixen, sense bloquejar la pàgina si encara no estan migrades.
- Formulari «Deixa'ns la teva consulta» amb camps Nom, Adreça electrònica, Telèfon i Missatge, el format visual i classes originals, etiquetes flotants, icones, errors i modals.
- Eliminats el bloc afegit d'adreça/correu, el text introductori alterat, l'avís «L’enviament del formulari està pendent d’activació en aquest entorn de proves.», el paràgraf de privacitat redactat de nou i el menú/peu específics inventats.
- El CSS original es conserva bit a bit. `contacte-recovery.css` ara és només una capa mínima d'ajust de les icones/telèfon, no un redisseny.
- El header/peu són els compartits `PublicPrismaShell` amb les fonts locals del WEB i l'actual Font Awesome (CSS local, fonts externes originals); no s'ha canviat la política acordada.

## Seguretat i paritat funcional: límit explícit

L'antic `mostrarContacte.min.js` enviava dades personals a `ajax/enviarConsulta.php` per **GET** a `www.prisma.cat`; això **no** es reobre. La nova pàgina manté POST del mateix origen, CSRF/honeypot/validacions i el transport de correu DEV condicionat. Visualment el botó és l'original però continua `disabled` si `WEB_CONTACT_FORM_ENABLED` no està autoritzat, sense afegir cap avís al cos de la pàgina. No confondre paritat visual amb enviament validat.

El nou `web/public/js1619773569/contacte-form.js` només tracta els camps i modals de contacte. El menú, les galetes, el butlletí i el peu es gestionen pel **mateix** `public-prisma-shell.js` existent, no per una segona implementació.

## Fitxers i còpia selectiva a WEB-DEV

- Substituir `web/app/inc/PublicContactPage.php` → `htdocs/app/inc/PublicContactPage.php`.
- Substituir `web/public/css1619773569/contacte-recovery.css` → `htdocs/public/css1619773569/contacte-recovery.css`.
- Afegir `web/public/js1619773569/contacte-form.js` → `htdocs/public/js1619773569/contacte-form.js`.
- Comprovar dependències preexistents de `main`: `htdocs/app/inc/PublicPrismaShell.php`, `htdocs/public/js1619773569/public-prisma-shell.js`, `htdocs/public/ajax/mostrar_header_2.php`, `htdocs/public/ajax/mostrar_footer_2.php`, CSS original i Font Awesome. No cal substituir-les si ja són actuals.
- `sif/config/pay-domain-deployment.json` només és el manifest de build/FTP, no un fitxer de runtime a `htdocs/`.

## Evidència i proves pendents

- **Comprovació estàtica PASS** amb blobs de fonts reals GitHub de branca i assercions originals/manifest/orígens Font Awesome. Parse JS `contacte-form.js` PASS a l'entorn V8.
- **No executat encara:** `php -l web/app/inc/PublicContactPage.php`, `php web/tests/public_contact_page_test.php`, `node web/tests/public_contact_recovery_static_no_db.cjs` amb checkout complet, tests HTTP/DB de `web_dev`, navegadors desktop/mòbil i SMTP.
- Abans de desplegar, provar que `PublicPrismaShell` és al servidor amb la mateixa versió de `main`, que `/ajax/mostrar_footer_2.php` retorna fragment vàlid i que els recursos retornen HTTP 200; `festius_*` poden no estar migrats.
- Cap FTP, BD, SMTP real, flags, PRE/PROD o PAY/SIF afectats per aquest canvi.

**Cal confirmar amb navegador abans de considerar tancada la paritat visual i el formulari.**

## Incidència de prova POST: WEB_CONTACT_ORIGIN_REJECTED (02/11/2026)

La responsable confirma que `WEB_CONTACT_FORM_ENABLED=1` i `WEB_DEV_SMTP_MODE=mock` ja estaven configurats i que el navegador retornava `WEB_CONTACT_ORIGIN_REJECTED` en intentar enviar el formulari. El codi de `PublicContactPage::render()` emetia `Referrer-Policy: no-referrer` i, simultàniament, `submit()` exigia `HTTP_ORIGIN === https://web-dev.prisma.cat`.

**Causa plausible basada en el comportament del navegador:** en POST de formulari HTML, `Referrer-Policy: no-referrer` provoca `Origin: null` segons MDN. Això viola l'allowlist exacta del POST encara que el formulari provingui de la mateixa pàgina. No s'han obtingut les capçaleres reals d'aquella petició, per tant aquesta explicació és una hipòtesi ben fonamentada, no un diagnòstic del trànsit real verificat.

**Correcció:** `Referrer-Policy: same-origin` només a la ruta `/contacte`. Això permet un `Origin` correcte en POST local, sense revelar `Referer` a altres dominis; `HTTP_ORIGIN`, `Sec-Fetch-Site`, `form-action 'self'`, CSRF de sessió, `SameSite=Strict`, honeypot, validació i modes `mock/sink/redirect` es mantenen exactament igual.

**Prova de regressió:** `web/tests/public_contact_recovery_static_no_db.cjs` comprova la política de referència i la conservació de la validació estricta. Pendent E2E HTTP/Chrome. No es modifiquen flags ni credencials. En mode `mock`, l'enviament correcte no fa cap SMTP real.

## Actualització AJAX POST sense recàrrega — 02/11/2026

**Decisió autoritzada:** [DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01](../../00-control/01-governanca/DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01.md). La responsable confirma que el formulari original enviava per AJAX i mostrava un modal sense reobrir la pàgina. La primera restauració amb POST/303/GET era funcional com a alternativa, però no reproduïa la UX.

**Nou flux en navegador amb JS:** l'event `submit` es cancel·la amb `preventDefault`; `fetch('/contacte', {method:'POST', credentials:'same-origin', headers:{Accept:'application/json', X-Requested-With:'XMLHttpRequest'}, body:URLSearchParams(FormData)})`. La resposta JSON es mostra als modals originals; no hi ha GET ni redirect associat a l'enviament. El formulari manté els valors si hi ha error, neteja els camps quan el POST té èxit, renova el CSRF des de la resposta i bloqueja dobles enviaments. En mode `mock` indica explícitament que **no s'ha enviat cap correu**.

**Fallback sense JS:** POST tradicional, rotació CSRF i missatge flash, redirecció 303 a GET i modal després de tornar a mostrar HTML. Les dues vies fan servir la mateixa validació servidor i el mateix `PublicContactSubmission::dispatch()`, sense activar `ajax/enviarConsulta.php` ni dades personals a l'URL.

**Proves disponibles al checkout complet:**

```bash
php -l web/app/inc/PublicContactPage.php
php web/tests/public_contact_page_test.php
node web/tests/public_contact_ajax_post_no_db.cjs
node web/tests/public_contact_ajax_dom_no_db.cjs
node web/tests/public_contact_recovery_static_no_db.cjs
node web/tests/public_contact_gate_test.cjs
```

**Desplegament WEB-DEV, únicament dos fitxers de runtime:**
- `web/app/inc/PublicContactPage.php` → `htdocs/app/inc/PublicContactPage.php` (substituir).
- `web/public/js1619773569/contacte-form.js` → `htdocs/public/js1619773569/contacte-form.js` (substituir).

La ruta CSS, les icones i els fitxers compartits no canvien. La URL de JS es versiona com `?ver=20261102ajax1` per invalidar la memòria cau. **Cap FTP, SMTP, SQL o activació de flags** derivada de la fusió. Acceptació HTTP/Chrome i tests PHP nadius pendents.

## Restauració de les validacions originals per camp (02/11/2026)

**Incidència reportada:** la responsable mostra el formulari amb etiquetes vermelles «Camp obligatori» i explica que els errors no concreten el motiu com feia la implementació original. La visualització «Camp obligatori» és correcta per a camps realment buits, però en el JS recuperat a #1455 faltava el càlcul dels errors específics i els handlers de validació per camp.

**Font canònica de comparació:** \`codi-drive/web-actual/js1619773569/mostrarContacte.min.js\`, funcions \`afegirValidacions\`, \`validacioTelefon\`, \`validacioCorreu\`, \`correuAdvert\`, \`validacioCampBuit\`, \`mostrarError\` i \`eliminarError\`. El CSS vermell \`.erroni\` i els spans \`nom_erroni\`, \`correu_erroni\`, \`telf_erroni\` i \`message_erroni\` ja existien; no crear una maquetació nova.

**Errors i amplades originals:** camp buit → «Camp obligatori» (115px), correu mal format → «Correu electrònic no vàlid» (180px), símbols prohibits → «Caràcters no permesos» (170px en correu; 160px en telèfon), telèfon amb longitud incorrecta → «Llargada incorrecta» (130px). Per compatibilitat amb la validació del backend també s'admet el prefix \`+34\`. L'antic formulari avisava dels dominis Hotmail, Outlook, Live, MSN i Yahoo; es recupera l'avís del \`modalCorreuValid\`, sense reactivar cap enviament per GET.

**Interacció:** en \`focus\` l'error d'aquell camp s'esborra; en \`change\` i \`blur\` es valida de nou. En prémer Envia es validen tots els camps, es mostren els errors individuals amb text concret i també el resum original del modal \`modalErrors\` (llista dels camps). Si el POST AJAX és correcte, es netegen els errors, es gira el token CSRF i es mostra \`modalSuccess\` sense recarregar. Els textos s'assignen amb \`textContent\`, no amb \`innerHTML\`.

**Canvis de runtime:** només \`web/public/js1619773569/contacte-form.js\` i la query de versió del fitxer \`web/app/inc/PublicContactPage.php\` (\`?ver=20261102errors1\`). Ni CSS ni PHP de validació del servidor canvien.

**Proves:** \`web/tests/public_contact_original_errors_no_db.cjs\` cobreix errors per tipus, amplades, focus/blur/change, modal d'avís, resum d'errors i POST AJAX. Es mantenen \`public_contact_ajax_dom_no_db.cjs\` i \`public_contact_recovery_static_no_db.cjs\`, ampliades per la recuperació original. Les proves de navegador i el desplegament FTP continuen pendents.

## Correcció addicional de paritat mòbil i HEAD (02/11/2026)

- La font històrica `Contacte.php::mostrarIcones()` fa que en mòbil **la icona** del telèfon també sigui un enllaç `tel:` (mentre que en escriptori és estàtica). El WEB recupera la distinció sense modificar el full CSS original; si falta el fix, usa el mòbil existent.
- Els tres modals recuperen el símbol blanc de tancament `text-white` sobre els colors originals. Es manté `data-contact-modal-close` sense duplicar els handlers de Bootstrap.
- Amb `WEB_CONTACT_FORM_ENABLED=1`, `HEAD /contacte` podia retornar 503 perquè s'exigia un CSRF només creat a GET. Ara HEAD renderitza sense habilitar el formulari ni exigir sessió/token; GET i POST mantenen els controls.
- Assercions de paritat afegides a les proves PHP del renderitzador i al control estàtic. **No executats** PHP/Node en un checkout íntegre, ni comprovació HTTP, navegador o FTP en aquesta intervenció.

### Ajust de memòria cau dels estils

El canvi del CSS de paritat mòbil també actualitza l'URL de la capa de compatibilitat a `contacte-recovery.css?ver=20261102c` per evitar que els navegadors continuïn utilitzant la versió antiga amb expiració llarga. El CSS original `contacte.min.css` i el JS AJAX conserven els seus fitxers i contractes. Prova de navegador encara pendent.

## Restabliment del moment de neteja del formulari (02/11/2026)

El JavaScript original `codi-drive/web-actual/js1619773569/mostrarContacte.min.js::mostrarModalSuccess()` netejava els valors en tancar el modal (`hide.bs.modal`), no abans de mostrar-lo. Ara l'AJAX POST manté els camps visibles fins que es tanca `#modalSuccess` i els buida tant amb Bootstrap (`hidden.bs.modal`) com amb el control alternatiu sense Bootstrap. El CSRF girat pel servidor es conserva després de `form.reset()`; mentre el modal de confirmació és pendent no es permet un altre POST. Els errors no buiden camps.

Es versiona `contacte-form.js?ver=20261102close1` per invalidar la memòria cau. Test DOM simulat i assertions de font actualitzats. Execució real de Node/PHP, navegador, HTTP i SMTP/FTP encara pendent.

## Correcció de dos errors confirmats amb captura de mòbil — 02/11/2026

La responsable ha aportat una captura (amplada aproximada 372 px) on la creu `×` del menú apareix superposada al botó d'obrir-lo i les dues icones `fa-phone` comparteixen el mateix cercle.

**Diagnòstic contrastat amb `main`:** `public/ajax/mostrar_header_2.php` generava `.closebtn` visible per defecte i l'antic `mostrarContacte.min.js` l'ocultava en carregar el header (`$('.closebtn').css('display', 'none')`), però el shell actual no feia aquesta inicialització. L'HTML de `PublicContactPage.php` conté dos glifs `fa-phone`, confiant a `contacte-recovery.css` la visibilitat exclusiva per breakpoint, fràgil davant CSS no carregat o desactualitzat.

**Correcció:** el botó de tancament es genera ocult des de la **capçalera canònica compartida** amb `style='display:none'` (sense afegir una capçalera local); `public-prisma-shell.js` i `public-prisma-cdd-shell.js` el mostren/amaguen en obrir/tancar el menú. Contacte passa a generar una **sola** icona de telèfon enllaçada amb `tel:` per a tots els dispositius, amb preferència pel fix i alternativa al mòbil. No es modifica el CSS original de PrisMa ni el POST AJAX/CSRF/SMTP; només la capa `contacte-recovery.css`, que passa a `?ver=20261102d` per invalidar memòria cau. S'actualitzen les assercions de render i shell.

**Estats:** implementació a GitHub; comprovar en navegadors mòbils abans de declarar-ho VERIFICAT i DESPLEGAT. Fitxers FTP actualitzats: `htdocs/public/ajax/mostrar_header_2.php`, `htdocs/app/inc/PublicContactPage.php`, `htdocs/public/css1619773569/contacte-recovery.css`.

## Paritat d'identitats SMTP de Contacte — 03/11/2026

**Font original:** `codi-drive/web-actual/ajax/enviarConsulta.php` utilitzava `Mail::addHeaders()` dues vegades: confirmació (From `no-reply@prisma.cat`, Reply-To `secretaria@prisma.cat`, To visitant) i avís intern (From visitant, Reply-To visitant, To `secretaria@prisma.cat`). La nova versió WEB-DEV implementa la configuració de cadascun dels missatges en `PublicContactSubmission::mailMessages()`, amb el From de l'avís intern canviat a `secretaria@prisma.cat` per compatibilitat segura amb SMTP autenticat i Reply-To del visitant preservat.

Es retiren del contracte d'identitat de Contacte `WEB_SMTP_FROM_EMAIL`, `WEB_SMTP_FROM_NAME` i `WEB_CONTACT_TO_EMAIL`; no s'eliminen els secrets de transport `WEB_SMTP_USERNAME` i `WEB_SMTP_PASSWORD`. Es conserven `mock`, `sink` i `redirect` cap a QA, sense SMTP real activat. Prova offline afegida `web/tests/public_contact_smtp_identity_no_db.php` amb doble enviament interceptat (PHPMailer simulat), identitats originals per missatge, host local de sink, redirect segur i error abans de qualsevol correu si falta l'adreça QA.

**Pendents:** test PHP natiu/HTTP SMTP real a Comvive, confirmació de send-as per `no-reply@prisma.cat` i `secretaria@prisma.cat`, autorització de la bústia de proves i desplegament. El primer missatge pot haver estat acceptat quan falla el segon; no automatitzar reintents sense conciliació. [Decisió](../../00-control/01-governanca/DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01.md).

**Pujada selectiva WEB-DEV després del merge de PR #1512 (`68746b0361`):** només `web/app/inc/PublicContactSubmission.php` → `htdocs/app/inc/PublicContactSubmission.php`. No pujar `web/tests/` ni el registre de decisions com a PHP de runtime. Abans d'activar `redirect` cal comprovar que el compte SMTP està autoritzat per enviar com a `no-reply@prisma.cat` i `secretaria@prisma.cat`; la bústia de redirecció ha de ser de QA. Resten pendents proves reals HTTP/SMTP i confirmació de desplegament.

## Contacte — restitució del transport natiu `Mail.php` (03/11/2026)

La responsable confirma que `codi-drive/web-actual/ajax/enviarConsulta.php` creava dos objectes `Mail` i els enviava amb `mb_send_mail()`, sense consultar `params` ni credencials SMTP. **SUPERAT** el disseny anterior amb PHPMailer a `/contacte` (#1512), únicament en el transport. `web/app/inc/PublicContactSubmission.php` ara genera tiquets mitjançant `Mail::addSubject()`, `addHeaders()`, `addTo()`, `addMissatgeTiquet()` i `sendMessage()`. Es recuperen el format de tiquet i el termini de resposta de 24–48 hores; el `Reply-To` lògic del visitant es conserva i l'avís intern evita usar el domini del visitant com a From. `Mail::sendMessage()` retorna el booleà real de `mb_send_mail()` per detectar errors de l'MTA sense falsejar èxits; no s'alteren crides dels altres fluxos que no utilitzen el retorn.

**DEV:** `mock` no envia, `redirect` exigeix `WEB_DEV_SMTP_TEST_RECIPIENT` i envia **exclusivament a QA**, amb `Reply-To` QA i assumptes marcats `[DEV]`. `sink` es desactiva per a Contacte, perquè `mb_send_mail()` no força l'ús de MailHog/1025. La variable manté el nom compatible `WEB_DEV_SMTP_MODE` tot i que Contacte ja no envia via classe SMTP. Sense SMTP username/password ni `params` per a Contacte. 

**Proves:** `web/tests/public_contact_mail_identity_no_db.php` (composició real de Mail.php amb callback sense xarxa); `public_contact_smtp_identity_no_db.php` queda com a alias de compatibilitat; prova de contracte `public_contact_recovery_static_no_db.cjs` i suite de POST/CSRF existents. Tests PHP nadius, HTTP, enviament real via PHP mail a QA i FTP encara pendents.

**Fitxers per FTP WEB-DEV:** `web/app/inc/PublicContactSubmission.php` → `htdocs/app/inc/PublicContactSubmission.php` i `web/app/Mail.php` → `htdocs/app/Mail.php`. No pujar els tests a `htdocs/public`, ni modificar les variables d'altres pantalles. [Nova decisió](../../00-control/01-governanca/DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02.md).

## From actual de la confirmació — 04/11/2026

Per decisió explícita de la responsable, **ara** el missatge de confirmació del formulari `/contacte` utilitza `From: Secretaria PrisMa <no-reply@formacio.prisma.cat>` (en lloc de l'emissor original `no-reply@prisma.cat`, documentat als apartats històrics d'aquest fitxer). L'avís a Secretaria continua enviant-se lògicament des de `secretaria@prisma.cat`; `Reply-To`, destinataris i textos no es canvien. En WEB-DEV, `redirect` continua enviant els dos correus **només a** `WEB_DEV_SMTP_TEST_RECIPIENT` (amb Reply-To QA), mitjançant `Mail.php` i `mb_send_mail()`.

**Lliurable runtime únic d'aquest canvi:** `web/app/inc/PublicContactSubmission.php` → `htdocs/app/inc/PublicContactSubmission.php`. Prova actualitzada: `web/tests/public_contact_mail_identity_no_db.php` i contracte estàtic `public_contact_recovery_static_no_db.cjs`. Verificació d'acceptació real pel servei de correu del hosting, autorització del nou domini i FTP **pendents**. [Decisió](../../00-control/01-governanca/DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01.md).
