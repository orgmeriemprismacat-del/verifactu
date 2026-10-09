# Revisió de cobertura de pantalles i funcionalitats

**Conclusió: el catàleg de 142 casos encara no cobreix tota l’aplicació.** La part comercial i fiscal té casos identificats, amb feina pendent de traçabilitat, implementació i acceptació segons el cas. La gestió acadèmica, el treball del tutor i diversos serveis de web necessiten cobertura pròpia.

La revisió proposa **18 famílies candidates a cas específic**, **10 grups d’ampliacions de casos existents** i **2 casos de CSV ja documentats que cal incorporar al catàleg**. Són peces per preparar després; no s’han creat casos, issues ni canvis d’aplicació a GitHub.

## Font i abast

Revisió del repositori de GitHub [orgmeriemprismacat-del/verifactu](https://github.com/orgmeriemprismacat-del/verifactu/tree/d3fcc829c319b27ec97d8e02d1cf800ec953739b), amb tall fixat el **04/10/2026 a les 14:09 UTC**, commit `d3fcc829c319b27ec97d8e02d1cf800ec953739b`.

- Arbre remot complet: **7.457 entrades**, sense truncament.
- **351 fonts** recuperades de GitHub per als inventaris, pantalles, accions i controladors; contingut contrastat amb el hash Git del tall.
- **393 documents** reutilitzats de la revisió dels UC, amb hash comprovat contra el mateix arbre remot.
- **239 entrades** a la matriu: 233 fitxers de pàgina/entrada, 2 rutes virtuals i 4 components de calendari. Inclou 72 entrades d’intranet, 61 de web pública, 6 del portal d’alumne, 93 de col·laboradors, 6 de pagament candidat i 1 panell SIF.
- Annex de **60 plantilles i alternatives**, totes incorporades a la matriu i contrastades pel que fa a estructura i accions. Inclou 54 formularis d’informe pedagògic i el seu índex, agrupats sota el mateix objectiu funcional. Les variants de formulari comparteixen desament, enviament, seguiment i actualització de data d’informe; no es compten com 54 casos nous.
- Annex de les **192 pantalles/accions conceptuals** de la documentació anterior. Aquestes files se solapen amb el codi i no s’han sumat al recompte físic.

El repositori descriu `codi-drive` com a còpies de referència de les aplicacions. La revisió identifica comportament i cobertura documental; la versió desplegada, els menús de BD i les dades del campus continuen requerint comprovació d’entorn. [Abast declarat del codi](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/README.md).

## Resultat pantalla per pantalla

| Estat de cobertura | Entrades | Interpretació |
| --- | ---: | --- |
| Cas corresponent identificat | 49 | Hi ha UC per a l’objectiu principal. Cal consultar el seu estat d’auditoria i implementació. |
| Cobertura parcial | 50 | Hi ha UC relacionats, però falten variants o traça de les accions de la pantalla. |
| Sense cas específic | 112 | Inclou variants de formulari; es proposa agrupar-les en les famílies funcionals següents. |
| Documentat sense ID canònic | 2 | Hi ha fitxa/activitats; falta incorporar-ho al catàleg. |
| Esborrany o ruta per acreditar | 13 | Carcassa, mètode buit o recorregut específic no acreditat. |
| Contingut o suport | 13 | Navegació, redirecció o informació; no exigeix necessàriament un UC independent. |
| **Total** | **239** | Inclou plantilles i alternatives; no equival a 239 casos d’ús ni a 239 recorreguts provats. |

La [matriu detallada](cobertura-pantalles.md) identifica **fitxer, funcionalitat, UC relacionats, cobertura, peça pendent i enllaç al codi** per a cada entrada. «Cas corresponent identificat» no vol dir «tancat».

## Quins casos específics falten

| ID provisional | Família funcional a documentar |
| --- | --- |
| GAP-01 | Consultar i filtrar el catàleg públic de cursos, edicions i packs. |
| GAP-02 | Enviar i tramitar consultes, queixes, suggeriments i suport. |
| GAP-03 | Consultar trobades en línia, demanar recordatori i preparar l’avís previ. |
| GAP-04 | Proposar, assignar i confirmar tutoritzacions. |
| GAP-05 | Registrar superat/no superat i comunicar el resultat acadèmic. |
| GAP-06 | Tancar operativament el curs al campus: bloqueig i canvi de fòrums. |
| GAP-07 | Gestionar certificació i preparació GTAF. |
| GAP-08 | Preparar i confirmar informes d’Educació i FISS. |
| GAP-09 | Emplenar i presentar informes pedagògics dels tutors. |
| GAP-10 | Revisar continguts i presentar revisions de cursos/materials. |
| GAP-11 | Fer consultes acadèmiques de l’alumne al tutor. |
| GAP-12 | Gestionar l’agenda acadèmica. |
| GAP-13 | Planificar tasques, màrqueting, mailings i publicacions en calendaris interns. |
| GAP-14 | Consultar estadístiques acadèmiques d’alumnes. |
| GAP-15 | Sol·licitar accés individual a una aula oberta des del portal. |
| GAP-16 | Accedir a la intranet i gestionar credencials del perfil. |
| GAP-17 | Comprovar els recursos gràfics del catàleg. |
| GAP-18 | Gestionar preferències de galetes i analítica. |

Són **famílies candidates**, pendents de concretar com a cas o variants; no s’ha assignat numeració oficial. El [document de peces a crear](peces-a-crear.md) concreta actor, disparador, resultat, per què la cobertura existent és insuficient i fonts de cada proposta.

Precisió sobre les funcions observades:

- «Pujar GTAF» mostra operacions sobre l’estat del certificat; això no acredita una tramesa automàtica a GTAF.
- La petició individual d’aula oberta és una sol·licitud; no acredita per si mateixa que Moodle ja hagi concedit accés.
- La planificació de publicacions no acredita publicació automàtica a xarxes.
- La comprovació d’imatges no acredita un CMS complet d’edició i pujada.

## Què s’ha d’ampliar en casos que ja existeixen

| Àmbit | Casos existents | Pendent principal |
| --- | --- | --- |
| Alta i manteniment de cursos/edicions | UC-114, 127 | Alta inicial, importació, dades d’aula, ordre i errors. |
| Avisos acadèmics previs i de seguiment | UC-43, 58, 126, 129 | Plantilles concretes, destinataris, foto/correu divergent, reenviament i traça. |
| Honoraris del col·laborador | UC-65, 66, 99 | Estat laboral, gestió efectiva, adjunts i ruta vigent. |
| Alumnes consultats pel tutor | UC-42, 99, 102 | Restricció als cursos i dades que li corresponen. |
| «Els meus cursos» | UC-61, 102, 124, 129 | Traçar consulta, accés, pagament i compartir; separar la petició AO. |
| CDD, estiu i variants de producte | UC-14/14a/14b, 15, 106, 109, 114, 115, 122 | Variants explícites de fitxa i inscripció. |
| Consentiment de comunicacions | UC-125 | Totes les entrades web/portals, confirmació i retirada. |
| Fitxa d’alumne i pagaments | UC-01/02/04/07, 21–29, 42, 62, 70–72, 90, 94, 120 | Relació de cada botó/modal amb el cas i les seves variants. |
| Retorns de cobrament web/pay | UC-03, 14, 17, 50, 51, 61, 63, 68 | Retorn OK/KO, font autoritativa i adaptador efectiu. |
| Certificació i avisos | UC-43, 95, 124, 129 | Connectar certificació acadèmica amb estat econòmic i avisos. |

**Honoraris ja té UC-65/66; no cal crear-ne un duplicat.** Igualment, modificar dades personals ja té UC-120 i la reconciliació Prisma/Moodle té UC-129. El que falta és completar-ne l’abast o la traça amb les pantalles concretes.

## Dos casos existents sense entrada canònica

1. **CSV d’alumnes per a Moodle:** [fitxa i activitats existents](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/documentacio/07-uml-integrat/uc-moodle-pujada-alumnes-fitxa-activitats.md). Cal donar-li entrada al catàleg i relacionar-lo amb UC-113/129.
2. **CSV massiu d’aules obertes:** [fitxa i activitats existents](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/documentacio/07-uml-integrat/uc-moodle-aules-obertes-fitxa-activitats.md). Cal formalitzar-lo respectant l’abast acordat: el cas del CSV no inclou la pujada posterior al campus.

## Pantalles i rutes que requereixen aclarir-ne la vigència

Les 13 entrades marcades com a esborrany/ruta per acreditar inclouen «Cursos no realitzats», dades de tutors, alta de curs, algunes consultes antigues i diversos apartats d’imatges/sliders/trobades. Cal decidir-ne l’objectiu i ús abans d’especificar una funcionalitat que el codi no acredita. En concret, el renderer de resum de trobades i el de sliders d’imatges tenen cos buit. [Renderer intranet](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/Intranet.php#L31346).

De **127 regles PHP** de la web, 100 tenen destinació dins la mateixa aplicació i 10 tenen fonts candidates en una altra carpeta del repositori. Queden 17 regles amb destinació no localitzada: 14 corresponen a proves, demostracions o recursos de campus; **3 tenen patró públic sense marca de prova**:

| Ruta | Destinació no localitzada | Font |
| --- | --- | --- |
| Detall d’autor | `pagina_autor.php` | [Regla L114](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/.htaccess#L114) |
| Bescanvi de regal | `pagina_bescanvia_prova.php` | [Regla L164](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/.htaccess#L164) |
| Llistat de tallers | `pagina_tallers.php` | [Regla L199](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/.htaccess#L199) |

Cal contrastar-les amb el desplegament. Aquesta absència al repositori no prova per si sola que fallin en producció. [Annex complet de rutes](rutes-web.md).

## Diagrames, auditoria i implementació

L’[estat dels 142 casos](estat-142-casos.md) conserva, cas per cas, l’abast, diagrames localitzats, auditoria i feina tècnica pendent de la revisió anterior, amb les fonts documentals verificades contra aquest tall de GitHub. L’existència d’un diagrama no acredita que representi tots els botons i variants.

Per a les noves famílies cal preparar fitxa, activitats ACTUAL/FINAL, seqüència, classes/dades i criteris d’acceptació; després contrastar implementació i proves. Les ampliacions han d’actualitzar els artefactes de l’UC existent. Els dos casos CSV ja tenen documentació aprofitable.

**Ordre proposat:** matrícula/campus, avaluació i certificat → treball del tutor → web i suport → planificació i continguts. Un cas només s’hauria de tancar quan les seves accions tinguin documentació coherent, implementació contrastada i evidència de prova en l’entorn corresponent.

## Lliurables i límits

- [Matriu de 239 entrades](cobertura-pantalles.md) · [JSON](cobertura-pantalles.json).
- [Peces a crear/ampliar i ordre proposat](peces-a-crear.md).
- [Estat dels 142 UC](estat-142-casos.md).
- [Annex conceptual de 192 pantalles/accions](annex-192-pantalles.md).
- [Variants i plantilles](variants-plantilles.md) · [Rutes web](rutes-web.md).
- [Manifest de fonts verificades](manifest-final.json) · [Resum de recomptes](resum-final.json).

No s’ha executat l’aplicació productiva, consultat la BD de menús ni provat tots els endpoints. El contrast de variants identifica formularis, entrades, accions i escriptures; no certifica cada regla pedagògica o cada permís en execució. L’històric `old-intranet` i les còpies `temp` necessiten confirmar ús abans d’afegir-los a l’inventari actiu. La proposta de cobertura és una revisió estàtica traçable de GitHub; deixa aquests límits explícits per evitar un tancament aparent de «totes les pantalles».
