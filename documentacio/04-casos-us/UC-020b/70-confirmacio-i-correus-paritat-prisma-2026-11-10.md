# UC-020b — Confirmació i correus amb presentació original PrisMa

**Data:** 10/11/2026. **Estat:** DOCUMENTAT / IMPLEMENTAT en branca. **No desplegat ni verificat a WEB-DEV.**  
**Decisions vigents:** [DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01](../../../00-control/01-governanca/DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01.md) **parcialment superada** per [DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01](../../../00-control/01-governanca/DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01.md). Sense nova autorització de pagament, SMTP real o desplegament.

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

## Correu: text original i explicació documental restaurada (11/11/2026)

Per a l'alumne i el resguard de Secretaria es torna a utilitzar **el fitxer original** `web/app/templates/inscripcions/enviamentInscripcioAmbDescompte.php`, a través de `Template::getTemplate_Inscripcions_EnviamentInscripcioAmbDescompte(false)`, i `MailSMTPComvive` continua afegint la signatura corporativa original.

La responsable prefereix el correu original i ha indicat expressament que cal recuperar **l'explicació documental del descompte**. Es mantenen la salutació, el requadre de dades del curs (nom, títol, dates), el paràgraf original «Un cop confirmat, acabarem el procés de reserva ...», el tancament i la signatura originals. La frase inicial torna a distingir per categoria 5–8, com a **sol·licitud pendent de verificar**:

> Hem rebut la teva sol·licitud amb les dades següents i des de PrisMa validarem els documents que ens has enviat per aplicar els descomptes per ser titular d’un [carnet de discapacitat / carnet de família nombrosa / carnet de família monoparental].
>
> Per al tipus 8, la mateixa frase acaba amb «per la situació de víctima de violència de gènere», evitant l'error gramatical del codi original.
>
**No s'afegeix** el paràgraf proposat «Secretaria revisarà la documentació abans de confirmar la plaça...» ni «No hi ha plaça reservada ni factura» al correu. L'estat pendent continua acreditat pel flux i per la plantilla original, sense prometre reserva o pagament confirmat.

Assumpte alumne i Secretaria seguint original: `Inscripció al curs {títol}` (el resguard hi incorpora data/hora). Avís a Inscripcions amb codi/edició i marca `+ O`, però **sense document/DNI**. Còpia administrativa curta per evitar informació personal innecessària.

**Diferències respecte de la plantilla antiga:** per instrucció explícita de la responsable, l'alumne i el resguard restringit de Secretaria **sí que reben la categoria 5–8 al cos** per explicar la comprovació documental. El correu genèric `INSCRIPCIONS`, l'assumpte, la pàgina pública i les URLs no revelen la categoria; no s'envien documents identificatius, justificants, import encara no validat, URL o IDPAG. Enviament real pendent de validació de privadesa i de les garanties de la bústia de destinació.

## Fronteres i validacions

- **Sense tocar:** la redirecció només després de `READY`, verificació hash de custòdia, outbox idempotent per destinatari, estats `REVIEW_REQUIRED`, aïllament SMTP DEV `mock/sink/redirect`, protecció HttpOnly de sessió o pagaments SIF/Redsys.
- **Canvis:** `pagina_confirmacio_descompte_pendent.php`, CSS acotat, `Uc020bDocumentReadyNotifier.php` i tres proves associades.
- **Evidència:** comprovacions estàtiques sobre 17 invariants de fonts, 17/17 conformes. Les suites PHP/Node reals, el navegador i el transport SMTP/hosting **no s'han executat ni acreditat** per aquesta revisió.
- **Aclariment de la responsable (10/11/2026):** a la pàgina queda «De moment no has de fer cap pagament», sense la frase de plaça/factura; el correu es manté com l'original, retirant els paràgrafs nous. Aclariment **11/11/2026**: la referència al motiu de descompte es **restaura als correus a l'alumne i Secretaria**, com al codi original; aquesta part de la decisió UC020b anterior queda superada de manera acotada. PR separada; no es fusiona ni es desplega automàticament.

## Actualització 15/11/2026 — paritat completa dels correus (PR #1670)

La responsable confirma que cal **recuperar la presentació original dels tres correus amb descompte**, mantenint només la referència interna afegida. Es reutilitzen les plantilles originals per als expedients nous amb dades completes; els expedients històrics sense dades queden en resum verídic. La consulta de notificació de la candidata ometia **`i.DNI` i `i.POBLACIO`**, cosa que hauria activat permanentment el correu reduït tot i haver guardat les dades del formulari; la consulta s'ha corregit i els tests estructurals ho exigeixen. Les dates recuperen el format llarg en català de `Date.php` tal com el construïa l'original. Vegeu [decisió aprovada del 15/11](../../../00-control/01-governanca/DEC-UC020B-CORREUS-ORIGINALS-COMPLETS-2026-11-15-01.md).

**Abans d'integrar:** executar els tests PHP/Node reals, comprovar els camps i el contingut dels tres missatges en `WEB-DEV` amb bústia de proves, validar el risc de privadesa i no activar ni generar enllaços de pagament abans de la validació documental. Integració a `main`, FTP i SMTP real **encara pendents**.
