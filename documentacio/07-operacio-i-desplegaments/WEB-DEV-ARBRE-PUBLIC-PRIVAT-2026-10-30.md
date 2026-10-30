# WEB-DEV · Classificació física de la WEB abans del primer desplegament

**Data:** 30/10/2026  
**Estat:** ARQUITECTURA ACORDADA / IMPLEMENTACIÓ PARCIAL EN BRANCA / NO-GO de desplegament.  
**Decisió:** [DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01](../../00-control/01-governanca/DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).  
**Issue propietària:** [#1437](https://github.com/orgmeriemprismacat-del/verifactu/issues/1437).  
**Nomenclatura `Uc*` diferida:** [#1438](https://github.com/orgmeriemprismacat-del/verifactu/issues/1438).  
**Orígens revisats:** `main/web/`, `web/.htaccess`, `sif/scripts/build-pay-dev-overlay.cjs` i manifest `sif/config/pay-domain-deployment.json`.

La responsable **ja disposa de la còpia Git local** i fa `git pull` per actualitzar `web/`. Aquesta proposta no requereix clonar o tornar a descarregar el repositori. **WEB-DEV encara no s'ha desplegat**. PAY/SIF-DEV ja té el seu `htdocs/public` i preflight de configuració verificat; aquesta proposta no el modifica.

## Proposta d'arbre per al vhost WEB-DEV

> **Decisió aprovada:** el DocumentRoot WEB-DEV serà `htdocs/public/` i Dompdf es desplegarà a `htdocs/vendor/dompdf/` sense `regal/`. L'efectivitat del DocumentRoot al hosting i el canvi físic continuen pendents fins que el runtime i el builder s'hagin adaptat i provat. El codi legacy i el builder actual encara publiquen WEB directament a `web-dev/htdocs/`. **No** moure fitxers ni canviar el vhost abans de completar la migració.

```text
web-dev/htdocs/
├── public/                      # DocumentRoot futur, pendent
│   ├── .htaccess                 # Candidata versionada a web/public/.htaccess; requereix proves
│   ├── index.php
│   ├── pagina*.php               # Entrada HTTP, amb autorització/rutes revisades
│   ├── resposta*.php             # Entrada HTTP, validació d'origen/metode
│   ├── realitzaPagament*.php     # Entrada HTTP, flags OFF fins a E2E
│   ├── ajax/                     # Només endpoints HTTP revisats (incloent UC)
│   ├── errors/404.html           # Estàtic opcional: actualment /pagina.php fa 404
│   ├── css1619773569/
│   ├── js1619773569/
│   └── [imatges, fonts, recursos públics inventariats]
├── app/                         # PHP privat, mai DocumentRoot
│   ├── inc/                     # Classes, serveis UC, helpers i subcarpetes
│   ├── checkout-support/        # PayPackEditionSummary.php
│   └── [classes PHP d'arrel]      # Conservar l'arrel relativa del codi original
│   └── templates/               # Parcials de PHP/vistes; revisar recursos
├── vendor/
│   ├── phpmailer/               # WEB; separat del PHPMailer de PAY/SIF
│   └── dompdf/                  # autoload.inc.php + vendor/ intern intacte
│   └── scripts/                 # CLI WEB privat; dirname(__DIR__) continua resolent app
└── private/
    └── config/                  # Secrets WEB-DEV (fora de Git i del DocumentRoot)
```

### Classificació de les sis carpetes consultades

| Origen a `web/` | Destinació física proposta | Evidència / condició |
|---|---|---|
| `inc/` | `htdocs/app/inc/` | Classes PHP i `inc/uc087/`; **no** són destinacions HTTP. Revisar tots els `require/include` i els cridadors de PHP públic/CLI |
| `errors/` | `htdocs/public/errors/` només per a `404.html` si s'usa | Conté només `404.html`. La `.htaccess` actual fa `ErrorDocument 404 /pagina.php`; no canviar-la per la pàgina estàtica sense revisar el comportament |
| `regal/` (no `regak/`) | `htdocs/vendor/dompdf/` per al subarbre `dompdf/` | Conté `autoload.inc.php` i `vendor/` amb Dompdf, Composer, masterminds i sabberworm. No publicar el PDF renderer com a asset |
| `tools/` | **No desplegar** | Només codi de preparació/auditoria i probes UC108 PHP per operador, no HTTP |
| `config/` | **No desplegar** | Tres JSON de decisions/diagnòstics de rutes i compatibilitat, no un fitxer runtime amb passwords. Els secrets reals WEB van a `htdocs/private/config/` o al mecanisme privat aprovat, mai a `web/config/` |
| `checkout-support/` | `htdocs/app/checkout-support/` | Conté `PayPackEditionSummary.php`; dependència PHP de checkout, no endpoint públic |

A més, `web/templates/` es projecta com a privat `app/templates/`; `web/vendor/` com a `vendor/`; `web/scripts/` només amb els scripts PHP realment necessaris a `app/scripts/`, fora de `public/`; `web/tests/` i `web/database/` queden fora del paquet FTP. `web/ajax/` requereix inspecció mètode/CSRF/HMAC/autenticació per **cada endpoint**, inclosos els que contenen `Internal` al nom.

### Classes amb prefix `Uc`

No són necessàriament provisionals ni exposables. Exemples reals: `inc/Uc107ConfirmationRecovery.php` carrega `inc/Uc107ConfirmationTokenV2.php`, i `checkout-support/PayPackEditionSummary.php` és una classe de càlcul. Els canvis de noms UC queden ajornats a #1438; **els seus requeriments funcionals i de seguretat no queden ajornats**.

## Dependències que impedeixen un `mv` immediat

1. **`__DIR__` i `dirname(__DIR__)`:** `web/ajax/uc116-submeter-justificant.php` carrega `../inc/` i `../ConnexioBBDD_PreparedStatment.php`; després del moviment quedarien fora de `public/`, per tant cal migrar els `require` de totes les entrades i adaptar `web/scripts/preflight-course-dev.php`.
2. **Dompdf i PHPMailer:** preservar els autoloaders interns i els camins dels consumidors; no barrejar les còpies WEB i PAY.
3. **Apache:** `web/.htaccess` assumeix l'arrel legacy, conté l'encaminament cap a PAY i els bloquejos de rutes, `ErrorDocument`, Host, GET/POST. Copiar-lo a `public/` sense prova pot provocar 404, 500 o regressions de seguretat.
4. **Assets i plantilles:** mantenir les URLs dels `js1619773569/`, `css1619773569/` i dels recursos de `regal/` que realment siguin públics.
5. **Builder/manifest:** `sif/scripts/build-pay-dev-overlay.cjs` actualment empra `web-dev/htdocs/<fitxer>`; si s'aprova aquest arbre cal canviar la projecció, el manifest i els verificadors, sense alterar el checkout privat PAY.
6. **Host físic:** confirmar la ruta i el DocumentRoot efectius de `web-dev.prisma.cat` abans de modificar vhost ni transferir amb FileZilla. Mai aplicar aquests canvis a WEB-PRE o WWW sense proves independents.


### `.htaccess` de DocumentRoot en branca

El fitxer nou `web/public/.htaccess` es basa en `web/.htaccess` de `main` i corregeix dues directives `ErrorDocument 404` contradictòries (conserva `/pagina.php`, que era l'última directiva i la semàntica efectiva). Manté les redireccions condicionades cap a PAY per entorn, les rutes `/regal/*`, i la denegació per IP original amb sintaxi Apache 2.4 `Require not ip`. Afegeix un bloqueig preventiu d'accés directe a `app/`, `inc/`, `vendor/`, `checkout-support/`, `scripts/`, `tools/` i `regal/dompdf/` en cas de pujada accidental. **Només és un candidat de codi**: s'ha de contrastar amb Apache real i la configuració de Comvive abans de publicar-lo.

L'antic `web/.htaccess` queda intacte. El builder canònic `sif/scripts/build-pay-dev-overlay.cjs` ja pot preparar **opcionalment** la nova estructura amb `--web-public-layout`, però la candidata encara no és una release validada al hosting. No copiar el fitxer `_web-entrypoint.php` com a URL pública: el builder en distribueix les còpies únicament als endpoints aprovats.

## Adaptació del runtime WEB aprovada a la branca #1439

**Situació física:** la responsable ja ha canviat el DocumentRoot de `web-dev.prisma.cat` a `htdocs/public/`. El vhost ha de continuar sense activació econòmica fins que el codi adaptat estigui transferit i comprovat. Si no hi ha `public/index.php` i les classes privades, s'esperen errors 403/404/503: no es resol amb canviar una contrasenya ni amb posar classes a `public/`.

**Estratègia compatible:** el codi PHP antic de `web/` es projecta a `htdocs/app/` **conservant la seva estructura relativa original** (p. ex. `web/RegalCurs.php` → `app/RegalCurs.php`, `web/inc/` → `app/inc/`, `web/ajax/enviarInscripcio.php` → `app/ajax/enviarInscripcio.php`, `web/scripts/` → `app/scripts/`). Així els `__DIR__`, `dirname(__DIR__)`, `../Classe.php` i `include("./inc/..")` continuen resolent correctament dins el runtime privat.

Al DocumentRoot només es publiquen els CSS/JS i recursos explícitament aprovats, `public/.htaccess`, la denegació `ajax/carnets/.htaccess` i les còpies del **mateix adaptador revisat** `web/public/_web-entrypoint.php` a les URL PHP declarades (p. ex. `public/index.php` i `public/ajax/enviarInscripcio.php`). L'adaptador valida que `SCRIPT_FILENAME` sigui dins `DOCUMENT_ROOT`, denega un PHP no permès, resol el mateix nom relatiu sota `htdocs/app/`, canvia el directori de treball al directori de l'entrada privada, i executa aquesta font. La plantilla original **no** queda accessible a `public/_web-entrypoint.php` després de la construcció.

**Dependències adaptades als dos layouts** (WEB privat nou i PAY privat antic): `web/PHPMailerAutoload.php` prova `htdocs/vendor/phpmailer/src/` i, si no existeix, la ubicació heretada; `web/ajax/enviarInscripcioRegal.php` prova `htdocs/vendor/dompdf/autoload.inc.php` i conserva el fallback cap a l'antic `regal/dompdf/`. La biblioteca física es copia directament a `htdocs/vendor/dompdf/`; no es fa pública ni se'n modifica l'autoload intern.

### Construcció de la candidatura (PC amb Node i checkout complet)

Les ordres següents es fan des de l'arrel local del repositori, **a la branca** `feature/web-dev-public-private-layout-20261030`. Usar un destí nou per a cada intent; el generador es nega a sobreescriure un destí existent.

```powershell
node web/tests/audit-public-private-layout-no-db.cjs
node web/tests/public-htaccess-docroot-no-db.cjs
node web/tests/public-private-release-layout-no-db.cjs
php web/tests/public-entrypoint-adapter-no-db.php
node sif/scripts/build-pay-dev-overlay.cjs .codex-temp/web-dev-public-candidate --web-public-layout --require-complete
node web/tools/verify-web-dev-public-staging.cjs .codex-temp/web-dev-public-candidate
```

**Només** el subdirectori generat `.codex-temp/web-dev-public-candidate/web-dev/htdocs/` és el candidat WEB-DEV (no el `pay-dev/htdocs/` que el builder també produeix per comprovacions de dependències). Les variables, els secrets, la BD i les sessions no s'inclouen ni es creen amb aquest codi.

Aquest adaptador de compatibilitat requereix **PHP 8.2+** i el `DOCUMENT_ROOT` del procés PHP establert efectivament a la ruta `.../htdocs/public`. No activem `SIF_ENV=production`, SMTP, Redsys real ni cap worker durant aquestes comprovacions.

**Proves:** l'adaptador i un simulador de sis casos PHP s'han exercitat en un directori sintètic local, amb `php -l` sense errors. Els tests de l'arbre real, generació integral, Apache 2.4, MySQL, HMAC i E2E WEB→PAY continuen pendents d'evidència. `--require-complete` i el verificador independent han de retornar satisfactòriament abans de plantejar FTP.


## Proves preparades, no desplegament

- Planificador de només lectura: `node web/tools/audit-public-private-layout.cjs`
- Inventari detallat JSON: `node web/tools/audit-public-private-layout.cjs --json`
- Regressions sense BD: `node web/tests/audit-public-private-layout-no-db.cjs`

El planificador proposa destins per a les classes i carpetes conegudes, marca les entrades HTTP com a **REVIEW REQUIRED**, mai mou fitxers, ni crea carpetes, ni genera ZIP, ni obre MySQL, ni fa FTP. Els resultats porten `decisionApproved=true` (decisió aprovada), però **`deploymentAuthorized=false` i `runtimePathsAdapted=false`** fins a finalitzar els canvis i superar les proves. Els tests en aquesta PR **s'han escrit però encara no s'ha aportat evidència d'execució Node sobre el checkout complet**.

## Criteris de continuació

- [ ] Executar inventari i suite local en un checkout net de la branca, arxivar-ne resultat i SHA.
- [ ] Inventariar els cridadors reals de les sis carpetes, `app/` de classes arrel, `templates/`, HTTP/AJAX i assets.
- [x] Aprovar el nou DocumentRoot físic i el destí de Dompdf. Decisió registrada en aquesta branca; pendent d'integrar a `main` amb revisió.
- [ ] Implementar la reubicació **en una altra fase d'aquesta mateixa branca o en PR coordinades**, amb adaptació de PHP/Apache/builder. Cap renomenat UC innecessari.
- [ ] Provar el `web-dev/htdocs/public/` generat, dependències, PHP `-l`, JS, regressions Apache/HTTP, preflight WEB-DEV, idempotència i WEB→PAY.
- [ ] Reconciliar #688, #720, #1409 i #1426; distingir codi complet, proves locals, verificació al hosting, desplegament i activació.
- [ ] Només després d'una autorització de DEV fer FTPS controlat, sense sobreescriure secrets, SQL, flags, SMTP, Redsys o AEAT.

**NO-GO de desplegament:** l'arquitectura està aprovada, però aquest document **no** és una ordre de canvi immediat del vhost ni autorització d'executar `mv`, `git rm`, scripts de migració, DDL, FTP o reconfiguració Apache fins que el paquet complet sigui verificat.
