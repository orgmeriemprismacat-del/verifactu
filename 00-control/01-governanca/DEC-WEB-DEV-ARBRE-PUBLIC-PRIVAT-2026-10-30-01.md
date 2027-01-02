# DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01 — DocumentRoot WEB-DEV i Dompdf privat

> **02/01/2027 — SUPERADA PARCIALMENT PER [DEC-WEB-PUBLIC-PROD-2027-01-02-01](DEC-WEB-PUBLIC-PROD-2027-01-02-01.md)** la limitació anterior a DEV/PRE, només en el perímetre WEB públic exprés de la nova decisió. Conservar les validacions de negoci/dades, els límits PAY/SIF i els estats de desplegament independents.

**Autorització posterior de fusió:** «llavors fusiona amb el main», registrada
a [EXEC-WEB-DEV-INTEGRACIO-MAIN-2026-10-30-01](EXEC-WEB-DEV-INTEGRACIO-MAIN-2026-10-30-01.md).
**SUPERADA només la restricció de merge a main** de les fotografies anteriors;
validació de hosting, desplegament i operacions reals continuen separats.

**Data d'aprovació:** 30/10/2026  
**Estat de decisió:** ACORDADA expressament per la responsable del projecte.  
**Abast:** només la disposició del futur codi WEB-DEV i la preparació del seu desplegament; no autoritza automàticament PRE, PROD, dades, pagaments o canvi operatiu de vhost.  
**Font:** conversa de desplegament WEB-DEV del 30/10/2026, confirmació literal «regal/dompdf/ no es millor que estigui a vendor sense lacarpeta de regal entremig? l'htaccess sha de rectificar. fare que el documentroot sigui directe a public».  
**Issue de seguiment:** [#1437](https://github.com/orgmeriemprismacat-del/verifactu/issues/1437).  
**PR:** [#1439](https://github.com/orgmeriemprismacat-del/verifactu/pull/1439).  
**Protocol:** [DEC-GOV-2026-10-11-01](PROTOCOL-DECISIONS-2026-10-11.md).

## Regles aprovades

**Concreció expressa posterior de la responsable (mateix 30/10, continuació #1439):**
«La preferència és tenir les pàgines PHP reals a `public/` i les classes a `app/`,
amb els camins adaptats correctament. No considero acabada la migració només
perquè un generador copiï adaptadors amb el nom de les pàgines.» Aquesta instrucció
**SUPERA la implementació provisional amb `_web-entrypoint.php`** descrita més avall,
que es conserva només com a antecedent. S'autoritza completar els trasllats i els
includes a la mateixa branca i PR, fer commits i actualitzar la PR; el merge a
`main` i el desplegament continuen separats.

El codi canònic passa físicament a `web/public/` (pàgines, AJAX i assets),
`web/app/` (classes, `inc`, `checkout-support`, templates i scripts CLI) i
`web/vendor/` (Dompdf i PHPMailer). El helper privat `PrismaWebLayout` resol
dependències de fitxer sense canviar CWD, `include_path` ni variables de servidor.
El seu únic cas de compatibilitat és la projecció privada plana de PAY que ja
consumeix el router SIF existent: es distribueixen els mateixos bytes canònics,
sense segon router ni implementació de negoci. Els IDs lògics dels manifestos
PAY es conserven perquè els lectors del checkout privat continuïn trobant-los.

1. La futura WEB-DEV ha de publicar únicament `htdocs/public/` com a **DocumentRoot físic**, no `htdocs/`. El subdomini del projecte és `web-dev.prisma.cat`. El canvi del vhost/DocumentRoot el gestionarà la responsable amb el hosting **quan s'hagi generat i validat un paquet compatible**.
2. Les biblioteques de Dompdf actualment sota `web/regal/dompdf/` **es desplegaran sota `htdocs/vendor/dompdf/`**, sense el directori intermedi `regal/`. Mantenir el subarbre intern de Composer/Dompdf sense reescriure les biblioteques ni suprimir l'autoloader `autoload.inc.php`.
3. `htdocs/app/`, `htdocs/vendor/`, `htdocs/private/`, `htdocs/scripts/`, els secrets i SQL no poden quedar accessibles via HTTP. El codi `web/inc/`, `web/checkout-support/` i classes heretades han de viure fora de `public/` quan s'adapti el runtime. Els endpoints legítims `public/ajax/` es revisaran un a un.
4. **Corregir `.htaccess` per al nou DocumentRoot:** crear la configuració futura sota `web/public/.htaccess`, preservar els patrons de rutes antigues, bloquejos, resposta 404 i redireccions WEB-DEV→PAY-DEV. Mantenir l'original `web/.htaccess` intacte com a referència mentre no hi hagi paquet i proves. No canviar silenciosament la política de PAY ni convertir POST en GET.
5. **No** canviar ara els noms de classes `Uc*`; la nomenclatura va a [#1438](https://github.com/orgmeriemprismacat-del/verifactu/issues/1438), sense perjudicar la revisió dels controls de seguretat.

## Exemple de destinacions

```text
web-dev/htdocs/
  public/                  # Únic DocumentRoot
    .htaccess              # Rutes i controls d'accés
    index.php
    pagina*.php
    ajax/                  # HTTP controlat
    js1619773569/
    css1619773569/
  app/
    inc/
    checkout-support/
    templates/
    [classes PHP d'arrel]
  vendor/
    phpmailer/
    dompdf/
      autoload.inc.php
      vendor/               # Dependències internes de Dompdf
  scripts/
  private/config/
```

## Alternativa superada i matisos

- **SUPERADA per aquesta aprovació** la proposta de `htdocs/vendor/regal/dompdf/` de l'issue #1437 i del document provisional. El directori `regal/` continua com a **URL amigable** de compra/regal; no és una carpeta pública de biblioteques.
- No es traslladen fitxers manualment ni es canvia el DocumentRoot en un servidor encara sense WEB compatible: en cas contrari trencaria `require/include` i l'encaminament. La confirmació de la disposició no és una ordre de publicació immediata.
- `web/config/` conserva manifestos JSON del repositori i no és el lloc dels secrets. Les credencials efectives de WEB provenen actualment de `getenv()` i requereixen configuració separada; no inventar un autoload d'INI.
- El `.htaccess` actual conté directives `ErrorDocument 404` duplicades; la proposta futura en conserva només la semàntica operativa vigent, fins que es revisi la política de la pàgina 404.

## Estat d'execució posterior comunicat (30/10/2026)

La responsable indica expressament que **ja ha canviat el DocumentRoot real al hosting** de WEB-DEV. Aquesta acció externa no acredita una WEB funcionant: encara resta adaptar i carregar la distribució de codi completa. La decisió d'arquitectura està aprovada; el canvi de vhost queda **COMUNICAT per la responsable, no VERIFICAT per lectura independent del hosting**.

La continuació dins la PR #1439 conserva els fitxers PHP WEB originals dins de `htdocs/app/` amb les seves relacions de carpetes intactes, en lloc de reescriure sense control `__DIR__` i `../`. El builder existent rep l'opció `--web-public-layout` i prepara `htdocs/public/` amb només wrappers PHP als endpoints HTTP revisats i amb assets estàtics, `htdocs/app/` amb les classes i els AJAX originals, `htdocs/vendor/phpmailer/` i `htdocs/vendor/dompdf/`. El canal PAY conserva el layout preexistent. Les dues inclusions de Dompdf/PHPMailer tenen fallback per al checkout privat antic.

El punt de control d'integració no canvia: cap pagament Redsys, migració de BD, SMTP, AEAT, activació de flags ni tall a PRE/PROD fins a comprovar efectivament la nova distribució i els fluxos. Si el nou vhost publica una carpeta `public/` encara buida, pot retornar 403/404; **no** traslladar classes o secrets dins de `public/` com a solució.

## Reconciliació de commits concurrents de la mateixa PR

La comprovació final troba `1f633dd983e0f0dccf5fddc5667ea70fdf8569e6` i
`57b5215ccefe8e37003eaa4d5b33edfd99f9a067`, afegits mentre es completava
la migració. Es conserven com a pares de la integració a la **branca de treball**,
sense fusionar a main. Afegien un compilador de pàgines i `WebPublicBootstrap`
amb `chdir`, `set_include_path` i substitució de `__DIR__`/`__FILE__`.

**SUPERADA aquesta implementació provisional** per la migració física i els
includes explícits d'aquesta continuació: les pàgines reals ja són a `public/`
i les dependències a `app/`; no hi ha font privada duplicada de la pàgina.
No s'activa un segon bootstrap ni el compilador. El contingut exacte dels dos
commits es conserva també a
[patch del prototip concurrent](../../documentacio/05-proves-i-evidencies/WEB-DEV-2026-10-30/concurrent-compiler-prototype.patch)
per revisió. Aquesta reconciliació conserva la història i una única via operativa.

El segon contrast previ a push troba tres continuacions del mateix prototip fins
a `0e324356cc493f4c36ce21bfea63bfe349318f32` (SHA curt `0e324356c`):
compilació al builder, recompilació al verificador i les proves corresponents.
Es preserven igualment com a pares i al patch complet; es resolen els tres
solapaments conservant les fonts reals, els hashes byte a byte i les proves
de la migració física ja executades. No aporten canvi de negoci ni s'activa
el compilador retirat.

## Dependències obligatòries abans del desplegament

- Inventari complet de rutes/serveis `require/include`, inclòs `web/ajax/enviarInscripcioRegal.php` que carrega `../regal/dompdf/autoload.inc.php`; adaptar-lo al nou `vendor/dompdf`.
- Regenerar els builders i manifestos de release. El builder de main encara distribueix la WEB sota `web-dev/htdocs/` i no `web-dev/htdocs/public/`.
- Tests Node/PHP sintètics i d'integració, Apache 2.4, errors 404, recursos públics, redireccions, sessió i HMAC WEB↔PAY; DocumentRoot i permisos reals del hosting.
- Reconciliar [#688](https://github.com/orgmeriemprismacat-del/verifactu/issues/688), [#720](https://github.com/orgmeriemprismacat-del/verifactu/issues/720), [#1426](https://github.com/orgmeriemprismacat-del/verifactu/pull/1426) i [#1439](https://github.com/orgmeriemprismacat-del/verifactu/pull/1439).

## Estats independents

- **DOCUMENTAT:** sí, en aquesta branca. No és font de veritat a `main` fins a fusió.
- **IMPLEMENTAT:** migració física, includes, biblioteques, Apache i generador en aquesta candidata; recursos públics restants de #688 i validació de hosting separats.
- **PROVAT:** suites locals i paquet real en checkout complet; resultats i SHA a les evidències versionades i al lliurable final. No equival a MySQL/hosting/E2E.
- **VERIFICAT WEB-DEV:** no.
- **DESPLEGAT:** no.
- **GO/NO-GO:** NO-GO de FTP, canvi de vhost i activació fins que hi hagi paquet WEB complet i validat. No toca SIF-DEV ja configurat.


La prova concurrent posterior `b14d89297` s'integra per fast-forward; el seu
contingut de prototip queda preservat al mateix patch. Es manté l'ordre
`php web/tests/real-public-entrypoint-no-db.php` com a alias de la suite canònica
`public-runtime-paths-no-db.php` de 31 casos; no es recupera el compilador ni el
bootstrap superats. Així es conserva el nou cridador sense una segona implementació.


## Continuació del mateix encàrrec després de «continua» (30/10/2026)

Es completa la revisió de recursos i de frontera UC088: tres TTF originals
recuperats byte a byte de la cache revisada amb traça URL/hash; fonts CSS locals
sense inventar OTF. Els tres consumidors de retorn/estat per receptor queden
exclusius del checkout PAY privat, igual que CURS/GRUP/PACK; els serveis compartits
necessaris per a WEB es conserven. No es canvien imports, fiscalitat, HMAC,
idempotència, emissors SMTP ni flags.

El builder canònic afegeix l'informe de literals públics i el gate optatiu
`--require-public-assets`, que falla abans de crear sortida si falta un literal.
El resultat complet dels includes continua sent una dimensió separada dels
recursos. La verificació recalcula l'informe, el hash i les declaracions; cap
informe positiu de literals acredita recursos dinàmics, hosting ni activació.
La responsable situa els recursos originals restants al hosting de la WEB actual;
l'entorn no té credencials FTP ni s'ha rebut encara la còpia dels recursos.


## Continuació expressa: request de butlletí i titulació recent

L'ordre posterior «continua» s'aplica als dos fluxos legacy identificats. No és
una nova política de consentiment, elegibilitat, fiscalitat o activació.

- **UC111:** s'incorpora selectivament l'endpoint de quarantena de #878 al blob
  `baf60d3c3fcad7acd56d04e8b60a8a0d0203668d`, byte a byte: 503 abans d'IO/BD/correu.
  La prohibició existent de reactivar la pujada pública es respecta. WEB informa
  de la documentació pendent i remet al portal autenticat existent, sense fitxer,
  DNI, token o grant a l'URL, ni considerar l'evidència aportada. Es corregeixen
  els paths privats i el bootstrap del portal, conservant els gates UC106/UC111.
  La carpeta del repositori `intranet-alumne/` i l'URL instal·lada
  `/intranet-alumnes/` es distingeixen segons el mòdul existent.
- **Butlletí:** s'adapten només la petició i el seu transport: POST, correu i
  honeypot del formulari correcte, origen/entorn i enllaç codificat al WEB
  corresponent. S'hi mostra REQUESTED/pendent, mai CONFIRMED/actiu. Es conserva
  l'únic sistema i el writer preexistent; no s'inventa un master de consentiment.
  Sense el consumidor original local revisable `mailing/subscripcio.php`, es
  respon 503 abans de BD o correu. La seva disponibilitat i l'esquema efectiu de
  `subscriptors` continuen sense verificar; cap confirmació activa és acreditada.
- **Release:** `--require-integration-sources` al mateix builder exigeix les
  fonts externes requerides abans de crear sortida. L'informe separat, lligat
  per hash i recalculat al verificador, mesura només presència de font regular;
  mai acredita semàntica de consentiment, configuració o hosting. La candidata
  de codi pot declarar el pendent explícitament sense publicar cap placeholder.

No es copia el component privat del portal a `public/`, ni s'inclouen classes
PAY-only a WEB per satisfer-lo. El seu tancament privat de vuit fitxers es
manté fora de qualsevol DocumentRoot. No hi ha merge, SQL executat, enviament,
FTP, cutover o reinstal·lació de SIF.

## Font original aportada i recursos gestionats directament al hosting

La responsable comunica «acabo de penjar el fitxer de subscripcio a original».
`main@c42655dd4c289b28ba9d05e82b7adbbe3f9135bf` incorpora aquesta font, que
s'integra a la branca de #1439 sense modificar `original/`. **SUPERADA la manca
de font local** indicada a la continuació anterior. La promoció és selectiva:
el consumidor real consulta i insereix `mailing(mail)`; no necessita el motor
ListMessenger, les pantalles d'administració, els uploads, dades de subscriptors,
logs de trànsit ni preferències privades del paquet antic.

L'adaptació encarregada conserva aquest únic master, el writer de peticions
`subscriptors(CORREU, DATA)` i les identitats de correu separades. Corregeix la
lectura de paràmetres, l'escapat, els camins i els orígens, i substitueix
l'escriptura anònima en GET per previsualització i confirmació POST explícita.
La capacitat aleatòria d'un sol ús, amb caducitat tècnica i estat privat fora del
DocumentRoot, és una mesura d'implementació: no és una segona subscripció, ni una
taula de consentiment o una nova política comercial. Un enllaç antic `mail=`
només dona instruccions per demanar-ne un de nou; no reactiva cap adreça. Les
notificacions de confirmació es preparen després d'una inserció reeixida.
Els detalls, la procedència i els límits de concurrència/configuració consten al
[runbook](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30.md).

La responsable també aclareix que pujarà ella mateixa els originals d'`img/`
directament al hosting. No cal disposar de les imatges al checkout per completar
l'adaptació de **codi**: destí `htdocs/public/img/`, respectant noms/subcarpetes,
i favicon a `htdocs/public/favicon.ico`. L'inventari conservador de literals i el
gate optatiu d'assets continuen disponibles; no equivalen a un bloqueig per
escriure i lliurar el codi. La validació visual i de recursos dinàmics del hosting
continua sent un estat separat. Aquesta concreció no autoritza FTP, merge a main,
SQL executat, correus reals, pagaments ni canvis de flags.
