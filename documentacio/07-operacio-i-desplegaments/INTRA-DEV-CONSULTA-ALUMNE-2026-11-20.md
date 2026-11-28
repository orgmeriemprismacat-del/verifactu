# Consulta/Modifica alumne a INTRA DEV — restauració selectiva (20/11/2026)

**Estat de la branca:** codi preparat; QA PHP/HTTP/MySQL/Comvive, manifest V2 i acceptació funcional **pendents**. No és una instrucció per publicar directament. PRE/PROD no es modifiquen.

## Objectiu i criteri

Recuperar a `https://intranet-dev.prisma.cat/alumnes/mostrar-alumne/` la consulta original dels alumnes amb el mateix `Intranet.php` com a font de lectura: cerca simple i avançada, intersecció de filtres, selecció/ordenació de resultats, dades personals **només de consulta**, llistats d'inscripcions (pendents, actives, acabades, totes) i observacions generals. **El detall per matrícula queda ocult** fins a reconciliar els camps econòmics i de facturació. Separar expressament de les operacions econòmiques i de les dues operacions de cicle de matrícula pendents de reconciliar.

La referència comparada és `original/intranet/`, `codi-drive/intranet-actual/` i `intranet/app/Intranet.php`. **No** hem copiat `tools/dev-shell-migration/candidates-js/alumnes-mostrar-alumne.js` a públic: conté GET mutadors antics de dades de cobrament, baixa i canvi.

## Implementació a la branca

- `intranet/app/pages/alumnes-mostrar-alumne.php`: token CSRF de consulta per a les peticions de lectura amb dades personals i per a les observacions generals autoritzades, càrrega de nou JS de consulta, sense incloure scripts de canvi de curs ni baixa. Es mantenen els consumidors UC007/UC116 i els guards UC002 existents.
- `intranet/public/js/alumnes-mostrar-alumne.js`: adaptació de la UX de cerca original; sense GET escriptors; botó de factura dirigit a `/alumnes/factura/`; conserva l'esdeveniment `prisma:alumne:loaded` per als consumidors independents autoritzats.
- `intranet/public/ajax/alumnes/consulta.php` i `intranet/app/ajax/alumnes/consulta.php`: gateway fix i endpoint amb GET únicament `page`; POST **de només lectura** `search`, `list`, `student`, `notes` amb CSRF; POST d'edició `add_note`, `hide_note`. Les accions anteriors `enrollment` i `contact` no existeixen en la llista d'operacions disponibles. No es reinstal·la `mostrarMain_v5.php` ni un dispatcher arbitrari.
- `intranet/app/IntranetStudentConsultationAccess.php`: host i SIF_ENV DEV, sessió recertificada, permisos READ/WRITE per `intra_dev.apartats` o RBAC normalitzat, CSRF per POST; sanitització dels HTML antics i retirada al servidor del botó **Informació** del detall de matrícula, del modal antic, de l'edició personal i de les accions de canvi de curs, baixa i edició d'import/fracció/factura.
- **Sense escriptures personals** ni canvi de DNI; les dades identificatives només es mostren. Les observacions generals continuen amb control de permisos i POST. Els estats/imports a les llistes són **històrics WEB**, no una lectura comptable SIF completa.

## Què NO s'activa

- Fitxa detallada **Informació** per matrícula i edició de dades personals (enllaç/UI i rutes server-side tancades fins a la revisió).
- Canvi de curs, baixa, rectificació/devolució, modificació de PAGAMENT/A_PAGAR/IDPAG/FRACCIO/factures i nous cobraments.
- GET històrics `guardarDadesPagament_ConsultaInformacio.php`, `guardarEnviarDadesPagament_ConsultaInformacio.php`, ni els altres mutadors de cicle de matrícula.
- Certificats acadèmics: **la previsualització i descàrrega segures ja estan implementades a la branca**, sense reactivar els GET antics ni registrar res al SIF. Vegeu l'apartat «Certificats acadèmics» més avall. **Pendent de validar amb PHP, Dompdf i navegador real a INTRA DEV** abans de desplegar o integrar a `main`.
- El modal econòmic UC002 i les seves rutes 503 mantenen el bloqueig existent; no es desactiven altres proteccions del SIF.

## Comprovacions

```sh
node intranet/tests/consulta-alumne-dev-seguretat.test.cjs
node intranet/tests/consulta-alumne-async-race.test.cjs
php intranet/tests/test-intra-dev-consulta-syntax.php  # PHP CLI privat; 12 fitxers amb TOKEN_PARSE
php intranet/tests/test-academic-certificate-html-sanitization.php  # DOM real, HTML acadèmic sintètic
php -l intranet/app/IntranetStudentConsultationAccess.php
php -l intranet/app/ajax/alumnes/consulta.php
php -l intranet/public/ajax/alumnes/consulta.php
php -l intranet/app/pages/alumnes-mostrar-alumne.php
php intranet/tests/test-direct-public-ajax-gateways.php
php intranet/tests/test-dev-student-menu-read.php
```

Requisit PHP al servidor: extensió **DOM**, necessària per netejar el HTML de la font llegada. Si no està disponible, la consulta falla en mode segur 503.

**Proves HTTP obligatòries a DEV amb comptes reals de rols 2 i 3 (i un rol sense edició):** accés a ruta, cerca per document/correu/nom i combinacions avançades, resultats múltiples i ordenació, fitxa bàsica i inscripcions d'estats diferents, notes afegir/ocultar amb permisos, absència del botó d'informació detallada i edició personal (inclosa denegació server-side de `enrollment` i `contact`), consulta factures amb lector autoritzat, descompte UC116, bloquejos 403/405/503, CSRF incorrecte, no aparició ni execució de canvi de curs/baixa, inexistència d'escriptura fiscal. Validar que l'estat econòmic de les llistes es llegeix com a informació històrica WEB, sense donar peu a registrar cobraments ni a obrir el modal pendent.

No s'ha comprovat des d'aquest treball el contingut real del servidor Comvive, connexió Moodle, integritat de l'entorn PHP o el `PRISMA_INTRA_DEV_ACCESS_V2`; **cap deploy o declaració PASS funcional** fins a executar aquests punts.

Referència: [issue #1568](https://github.com/orgmeriemprismacat-del/verifactu/issues/1568) (JS original de consulta pendent de reconciliació).


## Actualització del 23/11/2026 — fonts acadèmiques HTML i nous commits MAIN

La PR incorpora els 61 commits posteriors de `main` al merge `e4fccfe35a407e9d78f2d83a64cb67cf178151c2`, sobre 63 fitxers de WEB/PAY sense solapaments amb la PR. `main` queda intacte.

S'han corregit dos riscos de representació de dades d'alumnes/certificats:

- `Intranet::mostrarInformacioUsuari_Alumnes()` comprova ara que la consulta del DNI retorna exactament una fila i que `fetch()` funciona; sinó, retorna 404 o 503 sense construir la fitxa. S'ha afegit un contracte de regressió.
- El generador original `generaCertificat()` escapa amb `__escapeHtmlValue()` els camps dinàmics que s'imprimeixen a DIGITAL/PAPER/INSCRIT/APROFITAMENT i al SOBRE: identitat, curs, hores, adreça i codis acadèmics. S'escapen en inserir-los a HTML, no abans de les consultes ni de formar textos. Això impedeix interpretar com a marques HTML les dades històriques de l'alumnat.
- El servei de Dompdf delega en el mètode pur privat `sanitizePdfHtml()`. Manté el CSS del `<head>` només si coincideix exactament amb els marges originals de certificat A4 o SOBRE, elimina `<style>` afegits a les dades i rebutja URL CSS alienes al JPEG local validat, a més d'etiquetes SVG i actives. No activa recursos remots.
- Nou test privat `intranet/tests/test-academic-certificate-html-sanitization.php`: **PHP CLI + extensió DOM** amb noms catalans i continguts de prova, CSS/marges originals, JPEG fictici autoritzat, estils injectats i URLs remotes; no requereix Dompdf, BD, certificat real ni dades personals. **Pendent d'executar a Comvive**.
- El preflight de sintaxi `intranet/tests/test-intra-dev-consulta-syntax.php` inclou també aquest test: **12 fitxers PHP** (amb `Intranet.php`).

El test estàtic acadèmic ha passat **63/63** i el de consulta **57/57** en simulació V8 sobre els fitxers vigents; la prova d'AJAX de navegació i modal es manté en **107/107**. El JPEG original no s'ha verificat físicament en aquest entorn, la mida/existència es simula al contracte estàtic. **No són proves de sintaxi PHP nativa, Dompdf real o MySQL.** Cal comprovar visualment que l'HTML escapat conserva el format dels certificats i sobres amb accents i noms amb apòstrof abans del GO.

## Actualització de branca i control de noms del llistat (23/11/2026)

La PR incorpora els dos commits nous de `main` sobre formularis WEB i les decisions aprovades del 20–22/11, amb fusió de `00-control/01-governanca/registre-decisions.md` que **preserva els dos blocs de decisions**. Commit de merge: `efbd52131e5a20998a08423067c9331576e13a29`; `main` no s'ha modificat.

S'ha corregit `Intranet::mostrarTaulaUsuaris_Alumnes()`: reinicialitza `NOM` i `COGNOMS` en cada DNI i comprova `mysqli_stmt::fetch()`. Això impedeix que un identificador sense matrícula existent mostri per error el nom/cognoms de la fila anterior. Es conserva el SELECT original (`ORDER BY DATA_INSC LIMIT 1`), l'ordenació i el HTML retornat. Prova contractual estàtica afegida a `consulta-alumne-dev-seguretat.test.cjs`. **No s'ha executat una BD MySQL real**; les cerques de 300/2.000 identificadors encara requereixen una prova de rendiment per les consultes per fila.

## Observacions generals — escriptures comprovades (20/11/2026)

Les observacions acadèmiques generals continuen a `web_dev.aobservacions`, no al SIF. Els POST mantenen sessió, permisos d'edició, CSRF, comprovació d'origen i els mateixos camps de l'esquema original:

- `add_note`: `INSERT INTO aobservacions ... SELECT DNI, ?, CURRENT_DATE, ? FROM inscripcions WHERE DNI=? LIMIT 1`. Verifica que existeix almenys una matrícula de l'alumne al mateix SQL i que s'insereix exactament una observació, abans de respondre `ok`.
- `hide_note`: `UPDATE aobservacions SET VISIBLE=0 WHERE ID=? AND DNI=? AND VISIBLE=1`. DNI, ID i visibilitat es validen **en la mateixa escriptura**, amb la mateixa comparació de DNI sense distinció de majúscules/minúscules que aplica l'esquema WEB original (`latin1_spanish_ci`), sense un SELECT previ susceptible de quedar desfasat. Verifica `affected_rows=1`; si no, respon 404.
- `add_note`, `hide_note` i `download` de certificat accepten claus d'objectes JSON en qualsevol ordre, sense acceptar claus addicionals.
- Com que les taules WEB originals són MyISAM, no es pressuposa que hi hagi transaccions ni bloquejos `FOR UPDATE`.

**QA mínim:** amb un rol autoritzat, afegir una observació i comprovar que apareix una sola vegada; ocultar-la i comprovar que desapareix; provar una segona ocultació, una ID inexistent, una observació d'un altre DNI i un CSRF invàlid (han de ser rebutjats sense modificar res). Amb rol només lectura, provar tots dos POST (403). Provar JSON amb camps reordenats i extres (reordenats admesos, extres rebutjats).

## Llistats de consulta per POST segur (20/11/2026)

Per a una cerca que retorna molts alumnes, el navegador ja **no** envia `ids=...` amb tots els DNI a `GET /ajax/alumnes/consulta.php`. L'URL podia superar el límit de línia d'Apache i filtrar DNI a logs d'accés. Ara el llistat i les reordenacions fan `POST /ajax/alumnes/consulta.php?action=list` amb JSON: `ids` (1-2000 valors), `orderBy` (`cog`, `nom`, `dni`) i `asc` (0/1). La petició exigeix sessió, origen de la mateixa intranet i token CSRF de la pàgina, **sense requerir el permís WRITE**, ja que no escriu res a WEB/SIF. Els DNI no apareixen a la URL; les altres consultes de cerca, fitxa i notes també utilitzen POST de només lectura amb CSRF (vegeu l'apartat següent).

La mida del cos JSON es limita a **85.000 bytes**; el backend rebutja mètodes, camps o tipus no admesos, manté el límit de 2.000 identificadors i reutilitza el renderer de lectura original. La versió vigent del JavaScript és `2.9-dev-cert-race-20261122`.

**QA HTTP important**: rol amb READ però sense WRITE ha de poder veure i ordenar llistats; POST sense CSRF/amb CSRF erroni ha de donar 403; `GET?action=list&ids=...` ha de donar 405; un POST amb `action=add_note` ha de continuar requerint WRITE. Provar llistat curt, 300 alumnes i llistat proper al límit de 2.000 (amb dades de QA, sense exposar DNI en logs); verificar el temps de resposta de la implementació original, que fa consultes per fila. No s'ha validat a Apache ni a la BD real.

## Lectura privada sense dades personals als URLs (21/11/2026)

Per coherència amb el llistat, també `search`, `student` i `notes` s'han traslladat de GET a **POST de només lectura**. El `GET` conserva exclusivament `action=page` per descarregar l'estructura del cercador. Les cerques per DNI, correu i nom, el DNI de la fitxa i el DNI per carregar observacions es transmeten en el **cos JSON**, mai com a paràmetres de la URL del nou adaptador.

El controlador continua comprovant sessió, host/origen, permís READ i token CSRF per a tots els POST de lectura; el permís WRITE només s'exigeix en `add_note` i `hide_note`. La cerca accepta un objecte JSON `{"filters":{...}}` de màxim 6.000 bytes, `student` només `{"dni":"...","cercaPer":"..."}` (3.000 bytes) i `notes` només `{"dni":"..."}` (1.000 bytes). Per als llistats es manté el límit de 85.000 bytes. S'aplica una llista tancada de camps i tipus i es denega `GET?action=search|student|notes|list` amb 405.

**QA a INTRA DEV:** verificar les quatre operacions amb rol READ sense WRITE, sessió i CSRF vàlids; absència de DNI i filtre de correu als registres d'URL; CSRF absent/erroni 403, `GET` antic 405, JSON amb camps sobrants o tipus inesperats 422, i compatibilitat amb la navegació i observacions del navegador. El hash `#/DNI` de la pàgina segueix sent una funció de navegació local (no s'envia en les peticions HTTP), però pot aparèixer a l'historial del navegador; evitar compartir URL personals. **No s'han fet les proves amb navegador autenticat ni la BD real**.

## Protecció de respostes asíncrones (20/11/2026)

La cerca, la selecció d'alumne, l'ordenació de resultats, la neteja de filtres i la lectura d'observacions ara comparteixen un comptador de navegació. La fitxa anterior s'elimina immediatament en canviar de DNI, de manera que no hi ha botons d'un alumne anterior actius mentre arriba la resposta nova; els canvis de cerca i els llistats també eliminen el deep-link amb DNI anterior. Les peticions AJAX obsoletes s'interrompen i, encara que tornin després, es descarten si no corresponen al DNI i a la navegació vigents. Els retorns d'`add_note` i `hide_note` conserven el DNI de la petició i **mai** refresquen la fitxa d'un alumne diferent. Sense noves rutes ni canvis en la font dels pagaments.

- Fitxer: `intranet/public/js/alumnes-mostrar-alumne.js`; versió pública `2.9-dev-cert-race-20261122`.
- Prova sintètica nova: `node intranet/tests/consulta-alumne-async-race.test.cjs` (cerca A/B, selecció ràpida A/C, post d'observació en navegar, resposta d'observacions tardana i neteja de filtres durant una cerca pendent).
- Resultat de la simulació executada: **107 assercions correctes** amb un doble de jQuery/AJAX; això no substitueix la prova HTTP autenticada ni els permisos reals.

## Previsualització de certificats amb POST privat (21/11/2026)

S'ha tancat també la darrera lectura amb identificador de matrícula a la URL dins del nou adaptador. El modal original de certificats envia ara la previsualització per `POST?action=preview`, amb `id_insc` i `tipus` en JSON, `X-CSRF-Token` i origen de la intranet. El backend exigeix READ i CSRF per a DIGITAL/PAPER/SOBRE/APROFITAMENT; el tipus INSCRIT continua exigint WRITE, igual que abans. `POST?action=download` manté WRITE, generació de PDF en memòria i anotació atòmica `OBS CERT`. `GET?action=preview` ara es rebutja amb 405.

A la simulació del client també s'ha comprovat que triar PAPER mentre es carrega DIGITAL cancel·la la previsualització anterior; les peticions són POST autenticades i els identificadors no apareixen a la URL. El bloqueig de descàrrega impedeix dos POST PDF simultanis; els errors de descàrregues antigues no alteren el modal actual, fins i tot canviant DIGITAL → PAPER → DIGITAL. **Prova estàtica i de navegació, no prova funcional del PDF ni del rol en servidor real.**

## Bloqueig de peticions duplicades i preflight PHP (22/11/2026)

A la pantalla `Consulta alumne`, les operacions `add_note` i `hide_note` comparteixen un bloqueig mentre hi ha una mutació AJAX pendent. Això evita dobles clics que podrien duplicar observacions a WEB/MyISAM o generar ocultacions redundants. És una **protecció del client**, no un mecanisme d'idempotència del servidor contra peticions independents o reintents de xarxa.

Per als certificats, `certificateDownloadInFlight` bloqueja descàrregues PDF simultànies en el mateix navegador. El retorn conserva el certificat, el format i la versió de previsualització de la petició original; no mostra un error ni reactiva incorrectament el modal d'un altre certificat. La navegació entre alumnes invalida la previsualització acadèmica antiga, fins i tot si s'ha eliminat el modal del DOM sense emetre l'esdeveniment de tancament. **No es cancel·la un PDF després d'haver-se iniciat al servidor:** pot existir anotació acadèmica i s'ha de lliurar el fitxer corresponent.

Nova comprovació privada, apte per a cron PHP CLI sense SSH ni `exec()`: `php intranet/tests/test-intra-dev-consulta-syntax.php`. Usa `token_get_all(..., TOKEN_PARSE)` per validar la sintaxi d'**12 fitxers PHP**, inclòs el generador històric `intranet/app/Intranet.php` (~1,5 MB). El resultat indica el fitxer relatiu i la línia en cas d'error de parseig, sense exposar credencials. No substitueix les proves HTTP autenticades, MySQL, permisos ni la prova visual del PDF. **No s'ha executat encara al PHP de Comvive.**

Resultat local de regressió simulada amb els fitxers vigents: **107 assercions PASS** de navegació, notes i certificats; contractes estàtics **56 PASS** de consulta i **59 PASS** acadèmics (mida JPEG simulada). Les proves de codi PHP i el runtime Comvive **encara no s'han executat**.

## Certificats acadèmics — reparació del 20/11/2026

La generació/descàrrega està implementada en aquesta mateixa branca sense desblocar el detall d'inscripció, l'edició personal, el canvi de curs ni les baixes:

- **Vista de certificat:** icona original del llistat → `#modalConsultaCertificat` → botons originals Digital/Paper/Sobre o Inscripció. El motor acadèmic també conserva `APROFITAMENT`; no apareix un botó nou a la UI.
- **Previsualització:** `POST /ajax/alumnes/certificat.php?action=preview`, amb JSON `{ "id_insc": "...", "tipus": "..." }`. Exigeix sessió DEV, CSRF i ACL READ (i també WRITE en el tipus INSCRIT, igual que a l'original) per `/alumnes/mostrar-alumne/`, comprova l'estat de la matrícula i torna HTML de la plantilla original sanititzat; no escriu dades.
- **Descarregar:** `POST /ajax/alumnes/certificat.php?action=download`, JSON amb `id_insc` (string decimal) i `tipus`. Exigeix ACL WRITE, `X-CSRF-Token` de sessió i origen DEV. PDF en memòria i lliurat amb `Content-Disposition: attachment`, nom `certificat-ID-tipus.pdf` sense DNI ni noms de persona.
- **Traça acadèmica:** només després de renderitzar correctament el PDF, mitjançant un `UPDATE` atòmic amb comparació nul·la segura (`<=>`) i elegibilitat acadèmica comprovada al mateix SQL, s'afegeix la data i el codi D/P/A/I a `web_dev.inscripcions.\`OBS CERT\``. La comparació i els tres reintents són compatibles amb **MyISAM** (motor de l'esquema WEB d'origen), a diferència de `FOR UPDATE`; el camp és `VARCHAR(150)` i s'impedeix truncar-lo; sobre (SOBRE) no fa anotació, com el sistema original. Sense `file_put_contents` o `unlink` de certificats.
- **Motor:** `intranet/app/Intranet.php` admet el quart argument opcional `$returnPrintHtmlOnly`; les crides anteriors de 3 arguments romanen compatibles dins del codi privat, però no es publiquen els endpoints antics. El nou servei `IntranetAcademicCertificateService.php` consumeix el mateix HTML final i Dompdf 3.1.0, que s'ha promogut del `original/intranet/lib/dompdf/vendor/` a `intranet/vendor/` (**367 fitxers, ~10 MB de fonts i dependències ja existents al repositori**); s'han preservat la llicència LGPL i la versió.
- **Codificació PDF:** el HTML original imprès no declara charset; s'estableix explícitament UTF-8 abans de la neteja DOM per preservar accents de noms, cursos i textos catalans, i s'elimina la instrucció temporal abans de Dompdf. Encara cal comprovar visualment un PDF real amb accents.
- **Fons:** el JPEG original `fons_certificat_prisma_sense_adreca.jpg` s'ha promocionat amb el mateix Git blob `e87e1acfe4d6aeb9dd670897579817f99785feb7` a `public/img/`. La previsualització l'utilitza per CSS local i el PDF com a data URI; no cal consultar el host productiu.

### Preflight de codi i QA

```sh
node intranet/tests/academic-certificate-dev-static.test.cjs
php intranet/tests/test-academic-certificate-eligibility.php  # inclou format de registre i límit real de 150 caràcters
php intranet/tests/test-academic-certificate-runtime.php     # NOMÉS després del desplegament de la branca a INTRA DEV, executat per CLI/cron privat; sense alumnes ni SIF
php -l intranet/app/IntranetAcademicCertificateService.php
php -l intranet/app/ajax/alumnes/certificat.php
php -l intranet/public/ajax/alumnes/certificat.php
php -l intranet/app/Intranet.php
php intranet/tests/test-direct-public-ajax-gateways.php
node intranet/tests/consulta-alumne-dev-seguretat.test.cjs
```

**Validar amb dades de QA a INTRA DEV**: lectura de certificat d'inscripció pendent/en curs, lectura digital/paper/sobre d'un curs superat i cobrat, contingut/imatge comparats visualment amb original, selecció de tipus i reobertura, rol amb READ però sense WRITE, rol amb WRITE i CSRF correcte, CSRF absent/erroni, matrícula canviada/de baixa/morosa, resultat «no aprovat» i pendent de pagament, PDF descarregat amb capçalera MIME correcta, canvi d'`OBS CERT` només després de descàrrega i no després de previsualitzar, comprovació que no existeix cap PDF generat al `public/`.

**Dependència d'entorn:** PHP 8.4 amb mbstring, DOM i requeriments de Dompdf 3.1.0; directori `htdocs/private/` fora del DocumentRoot amb capacitat de crear-hi `cache/dompdf` (permissions 0700). `intranet/vendor/` ha d'estar complet a la instal·lació per FTP. Verificar que l'Apache no serveix `vendor/` ni `private/`, que DocumentRoot és `htdocs/public/` i que els rols de `apartats` són els vigents; cap activació cega de flags. L'API no s'ha provat encara amb dades reals, i una prova estàtica positiva no és un GO de desplegament.

**Rollback:** revertir PR i, al servidor, retirar els dos gateways i el codi de certificat nou si s'ha desplegat; l'única escriptura de negoci possible és l'anotació en `OBS CERT` després de la descàrrega autoritzada, que no es reverteix automàticament. No eliminar fitxers PDF de l'usuari ni tocar `original/`.

[Decisió aprovada i traçabilitat](../../00-control/01-governanca/DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01.md).

### Preflight de runtime del PDF, sense dades personals

`intranet/tests/test-academic-certificate-runtime.php` és només CLI (`PHP_SAPI=cli`). En un entorn INTRA DEV on s'hagi instal·lat la branca completa, es pot executar des del cron privat de Comvive amb la ruta absoluta a aquest fitxer. Verifica extensions DOM/mbstring/GD/mysqli, dependències privades de Dompdf, JPEG local, directori privat de cache i renderitza **en memòria** un PDF sintètic amb caràcters catalans després del pas per libxml UTF-8. Retorna només `PASS`/codi genèric `FAIL` (sense DNI ni credencials).

**No s'ha executat a Comvive**: el script no valida connexió a MySQL WEB, el generador de certificats amb una matrícula real, registres `OBS CERT`, permisos HTTP ni el resultat visual exacte. El PDF sintètic valida el motor i la codificació; cal igualment obrir visualment un certificat digital/paper/sobre real a DEV abans de considerar el desplegament acceptat.


## Revisió del 24/11/2026 — equivalència funcional i filtres

Contrastats els JS de `original/intranet/js/`, `codi-drive/intranet-actual/js/`, candidat de migració i JS públic de la branca. Es manté el bloqueig de detall de matrícula, edició personal, canvi de curs, baixa i mutadors econòmics.

- El botó de factura d'una fila conserva l'ID de matrícula WEB (`factura-<ID>`) i navega a la ruta **ja existent** UC007 `/alumnes/factura/#/enrollment/<ID>`, només quan la seva secció habilitada és present. ID validat, cap escriptura, ACL de destinació intacta. Cal validar els casos de factura exclusivament SIF perquè el renderer heretat encara decideix la disponibilitat de la icona a partir de FACTURA_RELACIONADA.
- El filtre històric «Com ha pagat» conserva la igualtat de forma de pagament i la intersecció AND original. El límit 2001 només s'aplica abans de la intersecció si és l'únic filtre; quan es combina, es limita el resultat final a 2000. Es validen tots els filtres abans de consultar-los. Això no converteix el filtre en una cerca de pagaments nous SIF: les opcions i la consulta encara depenen de WEB.factures. Revisar la projecció WEB i, si no n'hi ha, el lector SIF autoritzat abans d'afirmar cobertura de pagaments nous.
- La fitxa ja no falla amb un resum de cerca de més de 400 punts de codi: es retalla només l'etiqueta visual, no els filtres. Versió JS `2.10-dev-consulta-revisio-20261124`.
- El clic original en el tipus de matrícula (I/R/P/G) obria el modal amb informació de la compra, responsable o participants; a la branca només mostra un avís. Queda pendent recuperar una vista estrictament de consulta i limitar-ne les dades i dependències per circuit. No s'ha reactivat el GET antic.
- Rendiment de 300/2000 alumnes, factura nova sense referència llegat, permisos de lectura, forma de pagament històrica i SIF, notes i PDF real: pendents de QA HTTP/MySQL/Comvive. Sense deploy ni merge a main. El codi de Comvive vigent no s'ha contrastat directament.

**Regressió del 24/11:** consulta 59/59, navegació 118/118, certificat 63/63 i pont UC002 33/33 en simulació V8 amb dobles de Node, inclosos existència/mida del JPEG i dependències al contracte acadèmic. Actualitzades les referències de versió JS dels contractes acadèmic i UC002. No són proves Node/PHP/HTTP/MySQL natives ni del servidor Comvive.

## Revisió del 27/11/2026 — consulta econòmica i llistat per lots

Decisions de l'usuària: SIF és la font del mètode dels pagaments nous (ja existeix `payment_transaction.METODE`), adaptar la secció Pagament del modal Informació i mantenir canvi/baixa bloquejats fins a reconciliar-los. Issues: [#2001](https://github.com/orgmeriemprismacat-del/verifactu/issues/2001) filtre Com ha pagat; [#2002](https://github.com/orgmeriemprismacat-del/verifactu/issues/2002) modal Pagament; [#2003](https://github.com/orgmeriemprismacat-del/verifactu/issues/2003) canvi; [#2004](https://github.com/orgmeriemprismacat-del/verifactu/issues/2004) baixa. No s'ha activat ni implementat encara el lector per lots de mètodes SIF; no substituir-lo per crides N+1 al servei econòmic individual. La consulta de WEB.factures és provisional i no prova pagaments SIF.

`Intranet::mostrarTaulaUsuaris_Alumnes()` ara delega la lectura a `IntranetStudentListReader::read()`. Es manté el HTML, les comparacions PHP d'ordenació i el DNI d'entrada. La consulta SQL per lots de 200 conserva la matrícula més antiga per DATA_INSC i resol empats amb ID ascendent (abans no es definia el desempat); LEFT JOIN manté files sense matrícula amb noms buits. Utilitza la col·lació DNI de l'esquema WEB (latin1_spanish_ci), ID clau primària i DNI indexat; tots els DNI s'enllacen com a paràmetres, només els ordinals locals són literals. 300 alumnes: 2 execucions de consulta; 2000: 10 en lloc de 2000. El servidor encara pot fer cerques indexades individuals dins de cada lot; cal EXPLAIN i mesura a WEB DEV, no promesa de latència. Sense migració de BD ni canvis SIF.

Prova nova `php intranet/tests/test-student-list-batch-query.php`: **30/30 PASS en PHP CLI 8.4.24 local**, amb els mateixos blobs SHA del helper i prova, només construcció SQL, mida dels lots i llista buida. Sense mysqli/MySQL local ni dades personals; pendent execució de la consulta real, comprovació de resultats amb DNI de diferents majúscules, accents, inexistents i empats, mesura 300/2000, lint de tota la branca a Comvive. Preflight privat ampliat de 12 a 14 fitxers. PR #1956 continua DRAFT/NO GO, sense desplegament ni activació.

## Recuperació de la informació no econòmica de la matrícula — 27/11/2026

S'ha recuperat l'accés «Consulta la informació» amb un modal independent del legacy `#modalConsultaInformacio`. Motiu: el renderer original no és una lectura acadèmica pura (genera un enllaç de pagament antic llegint keyEncriptar quan hi ha deute, consulta Moodle i activa consumidors UC002/UC106). No s'ha reobert aquest renderer ni els seus GET mutadors.

- `IntranetEnrollmentAcademicReader`: SELECT preparat ID + DNI, recupera els camps acadèmics/personals de la matrícula original; consulta curs/tutor, jornada alternativa, perfils professionals i número d'inscrits amb els criteris originals. Si no hi ha curs coincident, mostra explícitament que no està disponible i manté la matrícula visible. No selecciona imports, factures, IDPAG ni mètodes; no envia notificacions ni genera enllaços. Escapa totes les dades en la sortida. Estat de baixa visible només com a lectura.
- `enrollment_academic`: POST JSON amb ID i DNI, sessió, ACL READ, CSRF, mateix origen, DEV; GET i escriptures no admesos. Icona original substituïda per botó accessible amb id/class nous; modal independent sense hooks UC002/UC106. Tancar, seleccionar altra matrícula o canviar alumne invalida i avorta peticions pendents.
- Seccions Dades del curs i Dades personals recuperades en només lectura; Pagament mostra avís pendent d'adaptació, sense camps econòmics. No es recuperen encara botons Moodle/qualificacions/participacions/fitxa de curs, edició personal ni càlcul textual de temps fins inici/fi. Revisar aquestes parts separadament preservant l'operativa original. Canvi/baixa bloquejats. Fase transitòria #2005–#2008; fase completa #2001–#2004. No depèn de l'activació AEAT/QR.
- JS 2.11-dev-consulta-academica-20261127. Preflight privat ampliat a 16 fitxers; prova CLI `test-enrollment-academic-read.php` preparada (SQL i render amb dades fictícies), pendent executar PHP real. Pendent QA real de consultes WEB, paritat visual, modal, permisos, CSRF i navegació. No desplegat; NO GO.

## Dades del curs: temps i accessos acadèmics — 27/11/2026

- Recuperat el text temporal d'inici/fi del curs amb dates de calendari Europe/Madrid, singular/plural i control de dates buides, impossibles o invertides. Mateix significat que l'original.
- Quatre accessos al Moodle actual: inscrits, qualificacions, participacions i curs. Consulta només lectura a `ConnexioMoodle` amb `mdl_course.shortname` i `mdl_user.username` de la matrícula seleccionada; identificadors únics positius. Si falta usuari, els dos enllaços de curs poden funcionar; si no hi ha curs o falla connexió/configuració, es mostren deshabilitats sense perdre la informació WEB. No s'activa Moodle antic (fallback comentat en original). Les rutes són fixes de campus.prisma.cat, amb permisos del mateix Moodle, sense credencials ni referer. No es consulta ni modifica cap pagament.
- Cinquè botó (dades del curs a la intranet) visible però deshabilitat: a l'arbre DEV actual no s'ha localitzat la pantalla migrada de /curs/mostrar-curs/. No redirigir a producció. Pendent migrar i validar ruta/permisos.
- NOM i COGNOMS continuen separats. Edició de dades personals, camps acadèmics i econòmics continua pendent, sense reactivar GET ni accions de baixa. Preflight ampliat a 18 fitxers. Pendent proves reals de PHP/WEB/Moodle, ACL i visualització.

## Edició de dades personals — 28/11/2026

- Fitxa general: editor dels camps NOM, COGNOMS, TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL i Titulacio de la matrícula més recent (DATA_INSC DESC, ID DESC per desempat). El modal «Consulta la informació» edita aquests vuit camps de la matrícula seleccionada i també OBSERVACIONS/COMENTARIS. No es propaguen a altres matrícules. Nom i cognoms tenen controls independents. Es manté el disseny de consulta i es substitueixen els valors editables in situ.
- POST `personal_fields` (snapshot amb READ+WRITE+CSRF) i `personal_save` (READ+WRITE+CSRF), llista tancada de camps, ID+DNI i àmbit; només camps modificats. UPDATE condicional únic (MyISAM), comparació exacta i null-safe de valors previs, comprovació atòmica de darrera matrícula quan és fitxa general, resultat 409 si ha canviat. UTF-8/latin1 Windows-1252 sense substitucions, longitud segons bootstrap WEB; telèfon compatible amb INT i notes limitades a 4.000 caràcters per camp, valors històrics incompatibles o més llargs en consulta sense truncar. Cap accés al SIF, ni canvi de factures, autoritzacions de pagador o imports; les lectures futures poden veure les dades personals actualitzades. No es modifica el DNI ni CORREU fins a revisar la identitat i els fluxos d'accés PAY/OTP (#1764). No s'editen DATA_INSC, INSC CURS, PERENNE, INSC_MAILING, CERTIFICAT, OBS CERT, GENERAT ni dades de baixa fins a revisar l'efecte i el circuit de cada camp. Aquests no es descarten de l'inventari original.
- Cancel·lar, canviar d'alumne/matrícula i tancar el modal invalida les lectures; una escriptura en curs no s'avorta ni es repeteix, i la seva resposta no modifica una fitxa diferent. Desar rellegeix l'alumne i tanca el modal si correspon; error 409 obliga a reobrir l'edició. JS 2.12-dev-consulta-edicio-20261128; preflight 20 fitxers. Pendent validar schema real/charset/UPDATE MyISAM, permisos i UX en DEV. No s'ha afegit una taula d'auditoria de dades personals. No desplegat/NO GO.

## Modal del tipus d'inscripció — 28/11/2026

- Es recuperen els quatre accessos originals I/P/G/R en el modal independent de consulta. Les icones mantenen color/tipus original i reben ID de matrícula, no IDPAG ni ID de regal. POST `enrollment_kind` amb READ, sessió, CSRF, mateix origen, ID+DNI; el servidor resol el tipus i l'abast. Sense GET antics ni escriptures. Un sol modal, peticions obsoletes invalidades en canviar de registre o tancar; no habilita edició personal des del resum.
- Individual: nom i cognoms de la matrícula seleccionada. PACK: cursos de les inscripcions associades per IDPAG positiu, TIPUS_INSC=P i mateix DNI; valida tots els germans, inclòs històric, i que no hi hagi identificadors PACK contradictoris. No consulta el catàleg actual. GRUP: IDPAG positiu, tots germans G d'una mateixa edició, exactament una persona responsable; mostra responsable, curs i participants 0/1/M com l'original. Abast ambigu (inclòs grup amb edicions històriques diferents) o >500 membres: 409, no es mostra informació d'altres persones. Pendent validar cas real de canvis de curs i col·lisions històriques.
- REGAL: relació correcta `regal.USAT = inscripcions.ID`, no `regal.ID = inscripcions.ID`. També detecta I amb regal bescanviat (inserció antiga no explicitava TIPUS_INSC). Mostra origen, destí, curs regalat i només sufix parcial del codi (4 últims si longitud >=8). No llegeix codi complet ni dades de comprador/fiscals, no dedueix estat SIF del WEB. Sense relació inequívoca, mostra pendent de conciliació; múltiples relacions es rebutgen. Pendent decidir paritat d'accés al codi complet per rol i lectura del dret SIF.
- Observacions de pagament encara pendents #2006/#2002. Els marcadors tècnics comprovats de PACK/RID/RH1 i CURS REGAL en OBSERVACIONS no es poden eliminar/injectar amb l'editor lliure; es mantenen en consulta sense truncar i COMENTARIS continua editable. Pendent separar notes humanes de metadades i revisar tots els altres marcadors.
- Preflight 22 fitxers; JS 2.13-dev-consulta-tipus-20261128. Pendent PHP/MySQL real, dades històriques, visualització i ACL a DEV/PRE. No s'ha modificat main ni desplegat o activat res.
