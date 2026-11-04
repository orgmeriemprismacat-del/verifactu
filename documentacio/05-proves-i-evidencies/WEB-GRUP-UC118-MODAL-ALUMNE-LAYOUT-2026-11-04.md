# WEB-DEV · UC-118 — Etiquetes superposades al modal «Dades personals»

**Data d'incidència:** 04/11/2026. **Tipus:** regressió de presentació.
**Evidència:** captura aportada per la responsable del formulari d'inscripció
per grups. Les etiquetes del selector de document, número, país emissor i
telèfon es trepitgen; l'input del país emissor ocupa una segona línia
desalineada.

## Causa contrastada amb `main`

El renderer `DescompteGrup::__modalAfegirAlumne()` produïa una fila amb
**3 + 3 + 6** columnes, però el país emissor s'afegia després com
`$formSelectDniTel .= "<div class='form-group'>..."`, **fora de la
fila Bootstrap**. Això l'obligava a ocupar l'amplada sencera sense un
contenidor adequat.

El CSS `descompte-grup.min.css` té una regla global
`.prisma-container label { position:absolute; ... }` per als labels
flotants. La nova etiqueta del selector de document no estava tractada
com a flotant i quedava **damunt del text del select**. La del camp
número de document era massa llarga per a `col-md-3`; l'etiqueta del
país emis­sor, també absoluta, no disposava d'un ancestre
`position-relative` propi.

No és un canvi de MySQL, `respGrups`, preu de grup, tipologia documental,
PAY ni identificació fiscal.

## Correcció selectiva

- `web/app/DescompteGrup.php`: els quatre controls originals
  (`group-student-type`, `nif`, `group-student-issuer`, `telf`)
  es mantenen dins d'una mateixa fila responsive, en ordre
  tipus → número → país emissor → telèfon. Distribució
  3/3/2/4 d'escriptori i 100% apilat en mòbil. Etiquetes més
  curtes i associades als controls mitjançant `for`; els textos
  complets s'ofereixen com `aria-label` o `title`.
- `web/public/css1619773569/descompte-grup.min.css`:
  només a `#modalAfegirAlumne .uc118-group-student-document-row`,
  els labels passen de `position:absolute` a `position:static`,
  amb espai real abans del control i cap transformació flotant
  al focus. Es defineix localment l'amplada 16,6667% de la
  columna de país (el Bootstrap retallat de PrisMa no exposa
  necessàriament `col-md-2`). Als mòbils les etiquetes
  no conserven altura buida d'escriptori.
- `web/public/pagina_descompte_grup.php`:
  nova versió de l'URL de CSS per evitar una versió antiga en caché.
- `web/tests/uc118_group_student_modal_layout_contract.cjs`:
  contracte de font per confirmar estructura, inputs, etiquetes,
  mides responsive, classes d'estil, CSS scoped i IDs usats pel JS.

**No s'ha modificat** la validació UC-087 (codi document, país emissor),
l'objecte de sessió, IDPAG, les tarifes, la quota UC-091, els
POST d'inscripció, la confirmació de facturació, SIF ni Redsys.

## FTP selectiu WEB-DEV

| Repositori | Destinació FTP |
| --- | --- |
| `web/app/DescompteGrup.php` | `htdocs/app/DescompteGrup.php` |
| `web/public/css1619773569/descompte-grup.min.css` | `htdocs/public/css1619773569/descompte-grup.min.css` |
| `web/public/pagina_descompte_grup.php` | `htdocs/public/pagina_descompte_grup.php` |

No pujar JS, no executar SQL i no reconfigurar cap servidor per
aquesta correcció visual. Conservar totes les altres versions de
`main` ja desplegades.

## Acceptació

Obrir de nou el curs DOL → grup → dades de contacte → Dades del grup →
«Afegeix un alumne», a WEB-DEV. Revisar en Chrome 375px, 768px i
aprox. 940px:
- Les quatre etiquetes no trepitgen ni el select ni altres inputs.
- Tipus, número, país emissor i telèfon alineats en escriptori;
  quatre camps apilats al mòbil.
- El valor inicial de país emissor és `ES` i només lectura per
  DNI/NIE; canviar a passaport o document estranger desbloqueja
  el país i manté l'esquema d'errors existents.
- La modal es pot tancar i reobrir, i els controls
  `perfil/titulacio`, correu i botó «Afegir alumne» resten funcionals.
- Cap dada de participants real es comparteix en una captura de QA.

**DOCUMENTAT:** aquest dossier. **IMPLEMENTAT:** en PR i codi GitHub.
**PROVAT:** comprovació de codi/contracte i sintaxi JS del test;
no constitueix prova visual amb Chrome real. **VERIFICAT HTTP/FTP:**
NO. **DESPLEGAT:** NO.
