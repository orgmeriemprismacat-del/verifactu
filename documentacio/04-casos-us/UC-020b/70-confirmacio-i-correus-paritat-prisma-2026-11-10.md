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

## 15/11/2026 — revisió completa de paritat d'alta pendent (PR #1805)

S'han comparat els placeholders de les plantilles originals d'alumne, requadre personal/de curs i missatge administratiu amb el renderitzador UC020b; **no queda cap placeholder sense camp associat**. La recuperació d'URL i IDPAG s'exclou intencionadament fins a validació; també el DNI i el motiu sensible continuen fora dels assumptes.

El writer provisional guardava només dades mínimes i s'amplia perquè persisteixi la informació original acadèmica i de contacte per als nous expedients. La notificació llegia dades incompletes i tenia una omissió concreta de `i.DNI` i `i.POBLACIO` que impedia passar al format detallat; corregit. Textos llargs de dates amb `Date.php`, referència interna a Secretaria i Inscripcions i `Novell: no` quan correspon a JASOM.

La PR #1670 estava 692 commits per darrere i no es fusiona. La PR #1805 torna a aplicar les correccions sobre `main` actual amb selecció de fitxers i fusió acotada del manifest i el registre de decisions. **Sense proves PHP/MySQL/HTTP/SMTP reals acreditades.** El merge no és autorització de desplegament o SMTP real; tractament de categories 5/8 subjecte a validació de privadesa.

**Estat final de la integració del 15/11/2026:** PR #1805 fusionada a `main` en `cbe9e97ac24a701966b277302874d83d4465c784`. Comparació estructural de 22 placeholders i 29 comprovacions dirigides conformes. Execució nativa PHP/Node, MySQL8, HTTP, SMTP i desplegament: **PENDENTS**, sense presentar una fusió de codi com una validació real de l'entorn.
