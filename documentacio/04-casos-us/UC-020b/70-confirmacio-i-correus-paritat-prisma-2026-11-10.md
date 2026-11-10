# UC-020b — Confirmació i correus amb presentació original PrisMa

**Data:** 10/11/2026. **Estat:** DOCUMENTAT / IMPLEMENTAT en branca. **No desplegat ni verificat a WEB-DEV.**  
**Decisió vigent:** [DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01](../../../00-control/01-governanca/DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01.md). No es proposa una autorització nova de pagament, SMTP o desplegament.

## Referència i motiu

La captura de WEB-DEV mostra una targeta nova «Matrícula pendent de verificació», absent del model original, i text de diagnòstic SMTP de desenvolupament que no ha de ser visible. La captura original «Confirmació de la inscripció» usa el títol de la plantilla, paràgrafs dins `container/row` i el footer/contacte compartit.

Fonts originals consultades:
- `original/web/pagina_confirmacio_inscripcio.php`
- `original/web/templates/vistes/paginaPagamentVistaHeader.php`
- `original/web/templates/vistes/paginaPagamentVistaFooter.php`
- `original/web/ajax/enviarInscripcio.php`
- `original/web/templates/inscripcions/enviamentInscripcioAmbDescompte.php`

## Pàgina: text concretat per la responsable (10/11/2026)

**Títol:** Confirmació de la inscripció

> Hem rebut la teva sol·licitud d'inscripció i el document acreditatiu, que hem desat en custòdia privada. Des de PrisMa revisarem la documentació per validar el descompte sol·licitat.
>
> Un cop confirmat, acabarem el procés de reserva de la plaça i t'enviarem les dades per fer el pagament amb el descompte.
>
> De moment no has de fer cap pagament.
>
> Referència de la sol·licitud: [ID]

Tancament **reutilitzat literalment** de `getTemplate_Pagament_VistaPagFooter()`: telèfon, correu Secretaria i «Gràcies per confiar en PrisMa».

**Diferències intencionades amb l'original ordinari:** no s'hi indica import a pagar, adreça on comprovar un correu ni cap accés al checkout, perquè l'evidència ja està rebuda però no hi ha reserva/factura/cobrament i el transport DEV no acredita lliurament a l'alumne. S'eliminen per complet els paràgrafs d'estat SMTP públics (`DEV_REDIRECTED`, `MOCKED`, `ACCEPTED`, `PENDING`), no els registres interns. La vista continua protegida per sessió i per la ruta WEB `/inscripcions/confirmacio-pendent/`.

## Correu: text original i adaptacions proposades

Per a l'alumne i el resguard de Secretaria es torna a utilitzar **el fitxer original** `web/app/templates/inscripcions/enviamentInscripcioAmbDescompte.php`, a través de `Template::getTemplate_Inscripcions_EnviamentInscripcioAmbDescompte(false)`, i `MailSMTPComvive` continua afegint la signatura corporativa original.

La responsable prefereix el correu original, no la redacció nova proposada. Per tant, es mantenen la salutació, el requadre de dades del curs (nom, títol, dates), el paràgraf original «Un cop confirmat, acabarem el procés de reserva ...», el tancament i la signatura originals. L'única adaptació necessària és neutralitzar la referència específica al motiu sensible en l'entrada original:

> Hem rebut la teva sol·licitud amb les dades següents i des de PrisMa validarem els documents que ens has enviat per aplicar el descompte.
>
**No s'afegeix** el paràgraf proposat «Secretaria revisarà la documentació abans de confirmar la plaça...» ni «No hi ha plaça reservada ni factura» al correu. L'estat pendent continua acreditat pel flux i per la plantilla original, sense prometre reserva o pagament confirmat.

Assumpte alumne i Secretaria seguint original: `Inscripció al curs {títol}` (el resguard hi incorpora data/hora). Avís a Inscripcions amb codi/edició i marca `+ O`, però **sense document/DNI**. Còpia administrativa curta per evitar informació personal innecessària.

**Diferències justificades de privadesa respecte de la plantilla antiga:** no es revela categoria sensible 5–8, document identificatiu, preu o descompte no aprovat, ni URL o IDPAG, ni es fan servir adjunts. La visibilitat del nom i títol als correus dirigits al propi alumne i Secretaria segueix el patró dels correus originals, sense detallar la categoria protegida.

## Fronteres i validacions

- **Sense tocar:** la redirecció només després de `READY`, verificació hash de custòdia, outbox idempotent per destinatari, estats `REVIEW_REQUIRED`, aïllament SMTP DEV `mock/sink/redirect`, protecció HttpOnly de sessió o pagaments SIF/Redsys.
- **Canvis:** `pagina_confirmacio_descompte_pendent.php`, CSS acotat, `Uc020bDocumentReadyNotifier.php` i tres proves associades.
- **Evidència:** comprovacions estàtiques sobre 17 invariants de fonts, 17/17 conformes. Les suites PHP/Node reals, el navegador i el transport SMTP/hosting **no s'han executat ni acreditat** per aquesta revisió.
- **Aclariment de la responsable (10/11/2026):** a la pàgina queda «De moment no has de fer cap pagament», sense la frase de plaça/factura; el correu es manté com l'original, retirant els paràgrafs nous. En la plantilla original, la referència específica al motiu de descompte es neutralitza per la decisió UC020b de privadesa. PR separada; no es fusiona ni es desplega automàticament.
