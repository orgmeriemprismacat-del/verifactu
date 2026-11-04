# WEB-DEV · Recuperar els accordions CMS de Metodologia i Reconeixements (03/11/2026)

## Incidència i causa

- URLs: `/metodologia` i `/reconeixements-certificacio`.
- Ambdues són rutes del mateix lector `web/app/inc/PublicGenericContentPage.php`, amb HTML de `contingut.CONTINGUT`.
- `sanitize()` preservava les classes `panel-heading`, `panel-collapse collapse`, però eliminava els atributs Bootstrap 4 `data-toggle`, `data-target`, `data-parent` i els atributs ARIA; també rebutjava els elements `button`. Resultat: el panell pot ser visualment col·lapsat i els controls no l'obren.
- La capçalera canònica `PublicPrismaShell` **ja** incorpora jQuery 3.5.1 i Bootstrap 4.5.0 (localment); no cal un segon Bootstrap ni un script per ruta.
- Les pàgines poden mostrar variants d'HTML conservades a la BD WEB. Aquesta correcció preserva el contracte Bootstrap 4 sense canviar les dades.

## Abast de la correcció

1. Només un disparador `data-toggle="collapse"` d'un element editorial segur (`a`, `button`, `div`, encapçalaments, etc.) pot mantenir l'acció. El selector ha de ser `#id`, identificar un panell `.collapse` existent **dins del document CMS** i contenir caràcters acotats.
2. `data-target` i els fragments `href="#id"` només es conserven si referencien aquest panell. El grup `data-parent="#id"` només es conserva quan l'element referenciat és un avantpassat del control/panell.
3. Es conserven `aria-expanded`, `aria-controls`, `aria-labelledby`, `role` i `tabindex` només en els casos vàlids de col·lapse. `button` només s'admet si és un disparador de col·lapse verificat.
4. Es continuen eliminant `onclick`, altres `on*`, scripts, modal, formularis, URLs executables, selectors externs i atributs no autoritzats.
5. No s'alteren els gates DEV, les consultes SQL ni les rutes, la capçalera compartida, CSS o JS generals, els pagaments ni SIF.

Aquest canvi restaura una interacció preexistent; no crea una nova regla funcional aprovada ni modifica cap decisió fiscal. `AGENTS.md` i el registre de decisions s'han consultat.

## Fitxers

- Codi: `web/app/inc/PublicGenericContentPage.php`.
- Regressió: `web/tests/public_generic_content_page_test.php`.
- Aquesta nota documenta diagnòstic, abast, FTP i estats; no cal modificar el contingut de la BD.

## Proves i estats

**DOCUMENTAT:** aquesta fitxa.  
**IMPLEMENTAT:** branca `fix/web-cms-accordions-2026-11-03`.  
**PROVAT:** les noves proves cobreixen `div`, `a`, `button`, agrupament, ARIA, scripts i selectors fora de l'àmbit, però **no consta execució PHP completa** d'aquesta prova en entorn amb `ext-dom` ni execució amb MySQL.  
**VERIFICAT:** pendent navegador, consola i clic real en ambdues pàgines.  
**DESPLEGAT:** pendent FTP WEB-DEV.

Comandes a executar en un entorn amb PHP 8.4 + `ext-dom`:

```sh
php -l web/app/inc/PublicGenericContentPage.php
php -l web/tests/public_generic_content_page_test.php
php web/tests/public_generic_content_page_test.php
php web/tests/public_prisma_shell_test.php
```

Validació funcional al navegador (amb les dades reals CMS del DEV):
1. Obrir `https://web-dev.prisma.cat/metodologia` i comprovar obrir, tancar i navegar amb teclat pels panells; especialment les seccions de tutorització i avaluació.
2. Obrir `https://web-dev.prisma.cat/reconeixements-certificacio` i comprovar els panells de certificació / XTEC, grups d'accordions i l'accés a contingut.
3. Repetir en mòbil i escriptori; inspeccionar errors de consola i comprovar que les icones i els estats visuals són coherents amb l'original.
4. Validar `/qui-som` i `/preguntes-frequents` per regressió de contingut i capçalera.

## FTP WEB-DEV

Actualitzar només el fitxer executable:
`web/app/inc/PublicGenericContentPage.php` → `/htdocs/app/inc/PublicGenericContentPage.php`.

Els tests i aquest document romanen al GitHub i **no** s'han de copiar a `htdocs/public/`.
No pujar `original/`, `codi-drive/`, carpetes completes ni secrets. La modificació a GitHub no acredita la transferència per FTP.

## Límits

La causa està confirmada al codi de `main` auditat. El contingut CMS de l'entorn no s'ha exportat i no hi ha prova de clic real; si una secció concreta encara usa un marcador diferent de Bootstrap 4, caldrà capturar només l'HTML d'aquell bloc i revisar-lo, sense reintroduir scripts inline.
