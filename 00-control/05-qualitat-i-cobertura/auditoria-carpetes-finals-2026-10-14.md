# Carpetes finals — definició i auditoria inicial de consolidació

**Data:** 14/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`.
**Main consultat i fixat:** `ca9ad9f5c944f206932d912e8ff2b87767b3b01e`.
**Arbre arrel del tall:** `12fc9e1463fd207f0cd64a4a9dd67d0d6f4d0c9e`.
**Revalidació abans de publicar:** main `ecd3690a8d24122ab54eed01e4272c8c55175453`, tres commits després. El diferencial només modifica `codi-drive/README.md` i `00-control/02-planificacio/pla-reorganitzacio-repositori-2026-10-08.md`; cap font executiva ni `AGENTS.md` ha canviat. S'han llegit els nous avisos de vigència, es preserven i la branca es crea sobre aquest main més recent. Les proves continuen ancorades als blobs del tall anterior, que no han canviat.

**Abast real:** inspecció de l'arbre arrel, fonts i dependències seleccionades de WEB/PAY/intranet, comparació de blobs de procedència i lectura dels instruments existents. És una **auditoria inicial acotada**, no l'inventari exhaustiu de tots els fitxers ni el tancament transitiu de totes les dependències. No s'ha disposat d'un checkout complet per executar els inspectors de tota la release. Els resultats antics no es traslladen a aquest SHA.

**Lliurament:** aclariment a `AGENTS.md`, matriu següent i evidència reproduïble de quatre PHP. Cap canvi als executables dels canals, al nucli `sif/`, a `codi-drive/`, a `original/`, a BDs, flags o servidors. Aquesta branca no modifica `main` ni autoritza merge automàtic o desplegament.

## 1. Definició aplicable

Aplicació del criteri de promoció selectiva ja establert a [AGENTS.md](../../AGENTS.md), amb l'aclariment encarregat expressament per Meriem en aquesta tasca: **«Codi del canal més totes les dependències revisades necessàries; codi-drive conserva procedència i comparació»**. No s'introdueix una arquitectura alternativa ni una nova regla funcional o fiscal. Es manté el [protocol de decisions](../01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) i el [registre canònic](../01-governanca/registre-decisions.md).

| Carpeta canònica | Contingut objectiu |
|---|---|
| `web/` | Codi WEB i dependències revisades necessàries: classes, includes, plantilles, formularis, AJAX, JS, CSS i biblioteques requerides pels recorreguts inclosos. També dependències que no necessiten canvis funcionals. |
| `sif/` | PAY i nucli fiscal ja existents: router, API, serveis, repositoris, workers, configuració versionada, recursos i dependències. **No crear `pay/` ni duplicar/reconstruir el SIF.** |
| `intranet/` | Codi de gestió i dependències revisades. Prioritzar els recorreguts imprescindibles per operar P1, corregir vendes i gestionar incidències; no convertir tota la intranet en bloqueig global. |
| `intranet-alumne/`, `intranet-tutor/` | Codi dels portals i dependències revisades quan es consolidi cada recorregut. El nom de la carpeta no acredita que el portal existeixi funcionalment. |
| `codi-drive/` | Procedència, comparació i traçabilitat. No és una font executable final ni un fallback silenciós en producció. |
| `original/` | Referència immutable. No és un paquet de desplegament. |

**SUPERADA PER aquest aclariment:** exclusivament la interpretació dels textos antics «canvis» / «només codi modificat o nou» com una prohibició de consolidar dependències revisades sense canvis. L'antecedent es conserva a `README.md` i `intranet/README.md`; el criteri actual queda explícit a `AGENTS.md`. **No queda superada** l'obligació de comparar abans de promocionar, preservar millores i separar completitud, proves i desplegament. La resta de notes històriques dels README no queda revalidada en bloc.

Una còpia generada del codi WEB dins el runtime privat de PAY **no és una segona font canònica**: cal traçar font → destí de paquet → hash. Secrets, certificats, credencials, dades i custòdia es configuren fora de les fonts i de DocumentRoot; no s'incorporen al repositori per fer-lo «complet».

## 2. Resultats verificats i instruments a reutilitzar

**CF-01 — Nomenclatura corregida.** L'arbre arrel té `web/`, `sif/`, `intranet/` i els dos portals; no té una carpeta `pay/`. `AGENTS.md` assigna expressament PAY a `sif/`. La menció anterior a una carpeta final `pay/` era incorrecta.

**CF-02 — L'inventari de procedència no és una certificació de l'estat actual.** [web-pay-dependency-inventory.json](../../sif/config/web-pay-dependency-inventory.json) està ancorat al baseline `5dd50b55f2926b7142ef2780cd04bfedf3c3749b`. La mostra `GiftCheckoutToken.php` ja té un blob diferent a main. Això és evolució respecte del snapshot, **no prova d'un defecte ni ordre de restaurar el blob antic**. Conservar el snapshot i afegir el delta auditat.

**CF-03 — Fonts i runtime privat són conceptes diferents.** [pay-web.php](../../sif/public/pay-web.php) requereix l'autoload, la configuració privada i el mapa de rutes, resol `SIF_PAY_WEB_ROOT`, comprova que el fitxer resolt queda dins del runtime i canvia el directori de treball abans d'incloure'l. Revisar les dependències des d'aquest context, no només des de la ubicació Git.

**CF-04 — Ja hi ha generador i inspector; no crear-ne un segon.** [build-pay-dev-overlay.cjs](../../sif/scripts/build-pay-dev-overlay.cjs) empaqueta fonts `web/` i `sif/`, conserva `sourceCommit`/`sourceWorkingTreeModified`, rebutja fonts fora de l'allowlist i comprova PHP/SQL SIF no declarats. [inspect-web-pay-release.php](../../sif/scripts/inspect-web-pay-release.php) combina rutes, AJAX detectats en JS, includes, imports dinàmics i sintaxi. El seu abast continua essent el circuit principal, no tota la WEB. Un manifest FTP per si sol no prova completitud.

**CF-05 — Defecte documental confirmat, no incident monetari.** [RELEASE-WEB-PAY-DEV-2026-10-12.md](../../documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md) encara conté `<<<<<<< HEAD`, `=======` i `>>>>>>> 05a49d8d9f6522396d0e2e948cf7ceab148e1579` al primer bloc. El generador copia aquesta guia a `LLEGIU-ABANS-DE-PUJAR.md`. Cal reconciliar tots dos textos preservant els avisos històrics; aquesta auditoria **no ha modificat la guia ni demostra conflictes als executables**.

**CF-06 — Dos portals sense codi funcional consolidat.** Els arbres d'`intranet-alumne/` i `intranet-tutor/` són idèntics (`7c81d3931108050541b86b2ada2b99cd3167fd0d`) i només contenen `Nuevo Documento de texto.txt`, buit. És absència de codi en aquestes carpetes finals, no absència de fonts històriques: l'arbre de `codi-drive/` conté `intranet-alumne-actual/` i `intranet-collaboradors/`. No s'ha revisat tot el contingut d'aquests orígens. **No bloqueja automàticament P1.**

**CF-07 — La #578 no és una PR pendent d'integrar.** Consulta en directe: [#578](https://github.com/orgmeriemprismacat-del/verifactu/pull/578), `state=closed`, `merged=false`. La seva proposta `sif/checkout-legacy/` no es pot donar per integrada a partir de la descripció de la PR. L'autoritat per aquesta auditoria són els fitxers del SHA fixat. No es reobre ni es recupera aquella branca.

**CF-08 — Controls retirats no equivalen a funcionalitat completa.** El mutador GET antic d'intranet mostrejat ha estat substituït per un endpoint 410 autònom; no s'han de recuperar les dependències d'escriptura antigues per «omplir» la carpeta. S'ha de verificar el consumidor i el procediment legítim substitutiu abans del cutover.

## 3. Matriu inicial de procedència i dependències

`INTEGRAT` indica presència material comprovada, no validació funcional. `ADAPTAT` indica diferència amb origen i adaptació identificada en el consumidor; no certifica totes les seves branques. `SUBSTITUÏT` identifica un reemplaçament deliberat. `PENDENT DE REVISIÓ` no implica absència. La prioritat és tècnica d'auditoria, no una exclusió comercial aprovada.

| Canal | Fitxer origen o referència | Destinació canònica | Dependències identificades | Estat observat | Acció concreta | Prioritat | Evidència |
|---|---|---|---|---|---|---|---|
| WEB | `codi-drive/web-actual/Article.php` | `web/Article.php` | No tancades en aquesta mostra | INTEGRAT literalment | No tornar a copiar; traçar consumidors quan entrin al recorregut | Segons consumidor P1 | Blobs idèntics E1 |
| WEB | `codi-drive/web-actual/ConnexioBBDD.php` | `web/ConnexioBBDD.php` | `inc/WebDatabaseConfig.php`, `mysqli`, configuració `WEB_*` | ADAPTAT; configuració externalitzada | Conservar l'adaptació; revisar helper i esquema del mateix entorn, sense restaurar credencials legacy | P1 | Comparació E2; `require_once` al constructor |
| WEB/PAY | `codi-drive/web-actual/GiftCheckoutToken.php` | `web/GiftCheckoutToken.php` | Secret HMAC d'entorn, hash, rellotge | ADAPTAT respecte del snapshot | Preservar suport `SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET`; sincronització de secrets WEB/PAY i E2E pendents | P1 REGAL | E3; cinc proves pures d'aquesta mostra |
| WEB/PAY | Pont de biblioteca ja consolidat | `web/PHPMailerAutoload.php` | `vendor/phpmailer/src/{Exception,OAuthTokenProvider,SMTP,PHPMailer}.php` | INTEGRAT; requereix quatre fitxers | Revisar les quatre fonts, llicència i wrappers; no considerar el lint del pont prova de la biblioteca o SMTP | P1 si el recorregut envia correu | E4; quatre `require_once` literals |
| WEB/PAY | Històric del callback GRUP, conservat a Git | `web/realitzaPagamentGrupAutomatic.php` | `inc/apiRedsys.php`, `inc/GroupLegacyCallbackVerifier.php`, `inc/GroupLegacyReviewInbox.php`; configuració i custòdia privada | SUBSTITUÏT per verificació + custòdia, no liquidació | Preservar el receptor actual; completar revisió transitiva i proves del drenatge. No recuperar l'emissor fiscal antic | P1 | E5; verificació abans de `store`; helper verificador present, blob `14f7562310577950079f102124de916c27e787a7` |
| PAY/SIF | Implementació canònica existent | `sif/public/pay-web.php` | `src/autoload.php`, `config/load-runtime-secrets.php`, `config/pay-web-routes.php`, classes de router/privadesa i runtime privat | INTEGRAT; cadena d'entrada llegida | Resoldre includes amb el directori de treball efectiu i comprovar mateix entorn | P1 | Blob `6e902ab0ae3864f44e370366cd3707b4075a41fb` |
| PAY/SIF | Mapa existent, no mapa nou | `sif/config/pay-web-routes.php` | Pàgines, POST, callbacks, retorns, AJAX i scripts enumerats | INTEGRAT; no prova dels consumidors | Reutilitzar mapa i inspector; comprovar cada ruta i dependència, no només existència del nom | P1 | Blob `d7c2c11fa2987a327810c6d6bbc992f2f7981fd9` |
| WEB/PAY | Fonts canòniques `web/` i `sif/` | Paquet generat WEB + runtime privat PAY | Dos manifestos, inspectors i guia de release | EINA EXISTENT; paquet no regenerat aquí | No duplicar generador; executar completitud sobre un checkout íntegre del SHA seleccionat | P1 tècnic | CF-03/04; generador blob `ebc6c93f03f4534cd4cfc47148d9afa1b7d2c24a` |
| INTRANET | `codi-drive/intranet-actual/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` | `intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` | Cap include al reemplaçament; consumidor i workspace separats | SUBSTITUÏT per 410 autònom | No restaurar mutador GET; verificar continuïtat funcional i operació mínima P1 | P1 si aquest recorregut és necessari | E6; dues proves CLI, no HTTP |
| INTRANET | `codi-drive/intranet-actual/`, `intranet-nova-canvis-verifactu/` | `intranet/` | Sessions, permisos, UI, clients SIF i connexions segons cada recorregut | PENDENT DE REVISIÓ completa | Reutilitzar dossiers/controls existents; separar pantalles completes d'operació mínima | P1 selectiu | `intranet/README.md`; els recomptes datats no es revaliden aquí |
| ALUMNE | `codi-drive/intranet-alumne-actual/` | `intranet-alumne/` | No auditades | CODI FINAL ABSENT al tall | Consolidació per recorregut; no copiar en bloc ni declarar portal acabat | A delimitar, no bloqueig P1 global | CF-06, arbre exacte |
| TUTOR | `codi-drive/intranet-collaboradors/` | `intranet-tutor/` | No auditades | CODI FINAL ABSENT al tall | Mateix criteri; conservar procedència i determinar dependència P1 real | A delimitar, no bloqueig P1 global | CF-06, arbre exacte |
| DOCUMENTACIÓ | Dos blocs en conflicte de la guia de release | Mateixa guia, sense crear-ne una segona | Generador que la copia al paquet | DEFECTE DOCUMENTAL CONFIRMAT | Reconciliar blocs i conservar evidència històrica; sense inventar PASS o GO | Abans d'usar la guia | CF-05 |

### Blobs de contrast de les mostres

Tots els blobs «origen actual» següents s'han consultat expressament al mateix commit, no s'han deduït únicament del manifest històric.

| ID | Origen actual / snapshot | Destí actual | Resultat |
|---|---|---|---|
| E1 | `9f025d31b494357d14218245cd60b73baa7e6e45` | `9f025d31b494357d14218245cd60b73baa7e6e45` | Article: idèntic; presència, no certificació funcional. |
| E2 | `e31fc8ebde37d0d82046873e6c63f1c97b95a063` | `4373672b759eab05075fa7d3e88a72cd13327568` | Connexió: diferent, adaptació de configuració identificada. |
| E3 | `b18e01604a693c96afe28df3288a4b655c99cbaa` | `6f585b1fd1900457c7f2f92169b698880160752d` | Token REGAL: el snapshot continua sent de procedència. |
| E4 | Biblioteca prèvia no contrastada íntegrament aquí | `2f9985006a2dfd6459c50c1aab9d5af11f56aa35` | Pont actual llegit; quatre dependències identificades, no executades. |
| E5 | Històric del callback no reexecutat ni copiat | `240bb671b7dc96ccc24c3a86f27506f48fc31796` | Receptor actual llegit i lintat; transitius no tancats. |
| E6 | `46d8277e43e58f57bf91a8dd5346089b22c36b5f` | `2baa1dd17eef3a195bd03bd4cc4998771526647d` | Mutador GET → 410 autònom, no workspace complet. |

## 4. Validació efectivament executada

**PHP 8.4.24, còpia local de quatre blobs seleccionats, SHA Git de cadascun verificat contra GitHub abans d'executar-los.** No és un clon complet del repositori.

- `php -l`: **4/4 PASS**, només token REGAL, pont PHPMailer, receptor GRUP i tombstone intranet de la matriu.
- Proves aïllades: **7/7 PASS**. Token: round-trip, ID invàlid, signatura alterada, caducitat i secret absent. Tombstone: GET i POST retornen 410 amb `ok=false` i `mutation_performed=false`, en PHP CLI.
- **No s'ha executat** el receptor GRUP ni PHPMailer: només lint. No s'han provat les seves dependències, custòdia, xarxa o enviaments.

[Resultats exactes](../../documentacio/05-proves-i-evidencies/carpetes-finals-2026-10-14/resultats.json) i [reproductor aïllat amb pins de blob](../../documentacio/05-proves-i-evidencies/carpetes-finals-2026-10-14/comprova-mostres.php). El reproductor rebutja fonts que no coincideixen amb aquest snapshot; no s'han d'actualitzar els pins per obtenir verd sense reauditar.

```sh
php documentacio/05-proves-i-evidencies/carpetes-finals-2026-10-14/comprova-mostres.php /ruta/al/checkout-o-mostres
```

### Inspecció global pendent, reutilitzant les eines existents

En un checkout complet, amb entorn de proves i sortida nova, **encara no executat en aquesta auditoria**:

```sh
php sif/scripts/inspect-web-pay-release.php web
php sif/scripts/inspect-sif-code-release.php sif
node sif/scripts/build-pay-dev-overlay.cjs .codex-temp/carpetes-finals-ca9ad9f5 --require-complete
```

Conservar sortida completa, codis de retorn, SHA, estat del working tree i tots els pendents dinàmics. El tercer comandament genera un paquet local; no transfereix fitxers ni executa migracions. No substituir comprovacions independents d'assets, rutes externes al circuit principal, intranet i E2E per un `complete=true` del manifest.

## 5. Tasques obertes separades

**Documentació:** resoldre CF-05 i continuar la reconciliació selectiva dels README antics, sense esborrar l'històric.

**Completitud de codi:** obtenir el tancament transitiu de cada recorregut P1 i revisar includes dinàmics, JS/AJAX, biblioteques i assets. Si una referència no resol, distingir fitxer absent, substitució, canvi de ruta i endpoint retirat abans de copiar res.

**Funcionalitat:** una pàgina, preview, planner o tombstone no és un executor. Aplicar la [matriu canònica P1](matriu-canonica-p1-web-pay-sif-2026-10-14.md); no reobrir incidents corregits a main ni tancar recorreguts amb proves d'una mostra.

**Dades:** la migració històrica de `WEB.fact_rels` comunicada com a feta no es reobre basant-se en notes de l'11/10. La sincronització de noves dades, els índexs, duplicats i la conciliació efectiva són una verificació separada. Aquesta auditoria no ha llegit bases reals ni revalidat dumps.

**Entorn/proves posteriors:** hosting, PHP/extensions, MySQL, SMTP, Redsys, AEAT, navegador, callbacks/replays/concurrència i recuperació després del commit. Que siguin posteriors no justifica deixar una dependència de codi sense resoldre.

**Decisions:** cap exclusió comercial nova, ni aprovació fiscal, ni canvi de prioritat comercial. Una pantalla completa d'intranet o un portal absent només bloqueja P1 si se'n demostra la dependència real.

## 6. Acceptació de la consolidació final

Per cada recorregut inclòs: origen i destí traçables; dependències literals i dinàmiques revisades; fonts canòniques sense fallback a `codi-drive/`; millores de main preservades; mateix entorn WEB/PAY; configuració privada explícita; procediment legítim substitutiu per als endpoints retirats; proves i evidències vinculades al mateix SHA. La inspecció sobre el paquet generat ha de ser independent de la carpeta font.

**Estat d'aquest lliurament:** DOCUMENTAT en branca; codi dels canals NO MODIFICAT; PROVAT només el perímetre anterior; tancament global NO VERIFICAT; DESPLEGAT: NO. La presència d'aquesta auditoria o la seva fusió no concedeix GO de P1 ni de producció.
