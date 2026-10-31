# EXEC-WEB-DEV-CONFIGURACIO-PRIVADA-2026-10-30-01 — arrencada PHP amb INI privat

**Data:** 30/10/2026. **Tipus:** concreció tècnica de configuració dins l'encàrrec
de completar WEB-DEV; implementació preparada i en revisió, sense desplegament.
**Fonts comunicades per la responsable:** WEB-DEV ja pujada al hosting;
«es que el runtime-secrets.ini no esta be», «El de WEB-DEV» i
«Només l’he pujat a private/config/». Confirma el DocumentRoot
`/furanet/sites/web-dev.prisma.cat/web/htdocs/public`.
**Antecedent:** [DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01](DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).

## Problema i abast de la correcció

El codi WEB llegeix variables del procés amb `getenv()` i no consumeix un INI
només perquè el fitxer existeixi. PAY té un carregador propi limitat a `SIF_*`.
Els GET de diagnòstic acrediten el codi WEB comprovat i el bloqueig del preflight
abans de BD; no acrediten la sintaxi, valors o permisos de l'INI real.

Es prepara una configuració explícita de PHP `auto_prepend_file`, amb bootstrap
privat només de WEB-DEV i INI germà. Es conserva el contracte `getenv()` de les
aplicacions, sense afegir un autoload implícit a `PrismaWebLayout`, sense reutilitzar
el carregador PAY i sense carregar fitxers privats d'altres entorns.

**Fotografia inicial del mínim de preflight, superada per l'ampliació següent:**
només s'importaven set claus de configuració bàsica: `SIF_ENV`, `WEB_DB_HOST`,
`WEB_DB_PORT`, `WEB_DB_NAME`, `WEB_DB_USER`, `WEB_DB_PASSWORD` i
`WEB_DEV_PREFLIGHT_TOKEN`. El conjunt efectiu es valida abans d'importar-lo;
variables ja configurades al procés tenen prioritat. El host, l'entorn i la BD
han de ser els de WEB-DEV. El path privat queda fora del DocumentRoot real.
Les credencials no es versionen ni es mostren en errors o logs.

Aquesta concreció no aprova cap activació comercial, SMTP, Redsys, fiscalitat,
AEAT o canvi de flags. No s'importen aquests camps del fitxer. No s'ha llegit
l'INI del hosting ni s'ha executat el POST amb consultes SQL. La instal·lació
efectiva per l'operadora i la validació al hosting continuen separades.

## Ampliació de cobertura demanada posteriorment

La responsable assenyala «vale pero falten parametres en el runtime».
**SUPERADA la limitació inicial de set claus admeses**: aquesta era suficient
per a l'arrencada/preflight, però no representava tota la configuració WEB.
Es documenten i admeten les 117 claus trobades als 895 fitxers de release
revisats, amb noms literals i lectures dinàmiques resoltes, sense importar
automàticament namespaces sencers o els recursos nous sense revisar.

Les set claus bàsiques continuen obligatòries. Les altres són opcionals: no
s'exigeixen secrets de funcions inactives ni s'introdueixen defaults que alterin
les decisions existents. En particular, les dues opcions que ja són ON a DEV
quan estan absents continuen absents al model d'INI actiu. Les validacions de
funcionalitat i les separacions HMAC existents es conserven. L'origen PAY i el
gateway sandbox es documenten; el mode SMTP concret és mock. No s'activen
compres, fiscalitat, SMTP real, AEAT, ingresses d'evidència o workers.

El catàleg inclou paràmetres de codi compartit/CLI com a context de consum;
això no afirma que `.user.ini` configuri altres hosts o PHP CLI. Es distingeixen
les credencials SMTP passades pels constructors i el transport natiu `Mail`,
que no són un nou conjunt universal de variables d'entorn.

## Alternatives i recursos nous

La configuració directa de les variables al panell PHP continua sent compatible.
Es prepara la via d'INI perquè la responsable ja disposa d'aquest fitxer privat
i encara no l'ha connectat a PHP. Es descarten el trasllat de secrets a public,
un import indiscriminat de flags i modificar/reinstal·lar SIF per resoldre WEB.

`main@92f6d7568` incorpora recursos i generadors PHP fora del paquet prèviament
revisat. Es bloquegen per HTTP els generadors que escriuen sitemaps i els PHP
de fonts; no s'executen, no es promocionen automàticament al manifest ni es
transformen en endpoints de diagnòstic. Fonts binaris i sitemaps XML es conserven.

## Traçabilitat i estats

### Diagnòstic de càrrega efectiva, 31/10/2026

La responsable comunica el `Not found` del preflight i confirma la directiva
exacta de `public/.user.ini`. El GET de només lectura reprodueix el guard 404;
no es dona per aplicada la càrrega només per haver pujat els fitxers. Aquesta
comprovació corregeix l'ordre operatiu: primer observar la configuració PHP
efectiva i després executar el preflight. No canvia la via `auto_prepend_file`
ni afegeix un carregador a `PrismaWebLayout` o a les pàgines WEB.

Es prepara `web/config/hosting/dev-runtime-status.php`, de publicació
temporal manual a `public/ajax/dev-runtime-status.php`. Admet únicament GET i
host WEB-DEV, sense exigir l'entorn que s'està diagnosticant. Informa només de
SAPI/ajustos públics i booleans; no publica secrets, valors de variables o paths
privats, no consumeix l'INI ni força el bootstrap i no té efectes de negoci.
El contracte de l'eina inclou retirar-la en resoldre la incidència i mantenir-la
fora del paquet automàtic. Aquesta concreció de diagnòstic dins de l'encàrrec no
autoritza ni executa FTP, SQL o activacions i no certifica el hosting.

La responsable demana posteriorment revisar els fitxers, publicar-los a GitHub
i donar les comprovacions de migració. Confirma que el comentari del fitxer
públic és el del bootstrap. Es verifica el contingut remot de les dues fonts
a `ff20ce73e`, es consoliden els noms finals `web-runtime-bootstrap.php` i
`dev-runtime-status.php` sense duplicats i es publica una guia única d'acceptació.
El marcador públic del diagnòstic és `WEB_DEV_RUNTIME_STATUS_V2`. El bootstrap
conserva exactament els bytes ja provats; no canvia la via d'arrencada ni cap
regla de negoci. Un bootstrap executat amb el nom del diagnòstic produeix
`LAYOUT_INVALID` i no prova càrrega global; es corregeix expressament aquesta
interpretació. La verificació del hosting es manté pendent dels resultats reals.

[Procediment i ubicacions exactes](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-INI-PRIVAT-PHP-2026-10-30.md).
Fonts i exemples: `web/config/hosting/`. Proves offline amb credencials sintètiques,
PHP-CGI i Apache; resultats i hashes s'adjunten a l'evidència del mateix canvi.

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT:** segons el commit i els informes
corresponents, sense atribuir resultats abans d'executar-los.
**VERIFICAT HOSTING / DESPLEGAT:** no. **FUSIONAT A MAIN:** independent del canvi
anterior #1439; aquesta correcció té la seva pròpia revisió.
