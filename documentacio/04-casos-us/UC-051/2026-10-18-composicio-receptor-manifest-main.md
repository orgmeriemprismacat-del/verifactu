> **ACTUALITZACIÓ POSTMERGE 18/10/2026:** Aquesta és la fotografia històrica de la composició prèvia al merge. El codi de la PR #968 ja és a **`main@bdc13ab8`**, i el manifest final integrat declara **963 SIF / 124 WEB / 673 WEB-runtime** després d'afegir sis classes PHP ja presents a main; cap font absent ni runtime sense declarar. L'estat canònic de codi i el NO-GO operatiu consten a [dossier postmerge](2026-10-18-estat-postmerge-main.md). **SUPERADA PARCIALMENT** la fotografia de 957 SIF i «encara en branca» que segueix per traçabilitat.

# UC-051 — Composició selectiva del receptor i manifest PAY (18/10/2026)

**Font de veritat contrastada:** main `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`; cap preproducció ni dades operatives.
**Candidata:** PR #968, traça d'origen `5f9a2c553c112ee926b90ef308d5b05381b98d5e` preservada a `archive/uc051-before-manifest-reconcile-5f9a2c55-20261018`.
**Propietat de release:** PR #976, commits `b6a915a51ee41588fbaf5c9d93a1f242692a7628` / `777d9138ac1f25458cb276fb863bd5eef90075fe`.

## Composició del codi

S'han traslladat selectivament **36 fitxers propis** de #968 sobre el main vigent, sense cap solapament amb els 300 paths alterats pels 227 commits nous. Això inclou el callback Redsys, el servei `RedsysSignedCallbackReviewService`, el validador, els tests de regressió i el dossier. No s'han tornat a portar l'endpoint d'intents genèrics ni el guard de fonts ja integrats via #1057.

Del manifest de release de **main** s'ha pres la llista actual de `956` fitxers SIF, preservant tot l'inventari i les llistes WEB. S'hi ha integrat literalment la **única dependència UC-051** aprovada i ja implementada al front propietari #976: `src/Service/RedsysSignedCallbackReviewService.php`. Manifest candidat: **957 SIF / 124 WEB / 673 WEB-runtime**. No s'ha substituït el manifest actual per l'antiga versió de #976 (que estava desfasada per altres UC). Aquest delta és integració d'una dependència existent, no una segona implementació funcional.

## Verificació i límits

- **PASS històric reexecutat localment sobre blobs exactes:** 120/120 assercions en 8 runners PHP 8.4.24; el paquet ZIP i els SHA estan a `evidencia-php-8-runners-2026-10-17.json`.
- **PASS estàtic previ a composició:** absència de solapaments de paths entre main i #968; manifest de main sense rutes absents a l'arbre Git; nova entrada UC-051 sense duplicats ni eliminacions; API dedicada i guard genèric que ja són a main preservats.
- **NO EXECUTAT:** el 9è runner UC-063 del conjunt, MySQL 8 amb dues connexions, Redsys real HTTP/HMAC, doble worker, conciliació bancària, PHP/Node complet de la release, SMTP, PDF/QR, AEAT, PRE/PROD i hosting.
- GitHub Actions de #968 ha informat `failure` amb jobs `steps=[]`, sense logs disponibles: **no és prova que hagin fallat els tests PHP**, però tampoc és CI PASS.

**Restriccions:** cap migració, credencial, activació de flags, FTP ni desplegament. La composició del codi no equival a verificar l'entorn. Les proves posteriors es registren a [issue #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085).

**Decisions:** DEC-REDSYS-2026-10-12-01 i DEC-REDSYS-REVIEW-FIRST-2026-10-12-01: recepció signada tardana/no PENDING → REVIEW, evidència i una incidència idempotent, mai un segon treball fiscal; conciliació manual obligatòria.
