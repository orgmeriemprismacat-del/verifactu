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
│   ├── legacy-root/             # Classes PHP originalment a web/ arrel
│   └── templates/               # Parcials de PHP/vistes; revisar recursos
├── vendor/
│   ├── phpmailer/               # WEB; separat del PHPMailer de PAY/SIF
│   └── dompdf/                  # autoload.inc.php + vendor/ intern intacte
├── scripts/                     # Només CLI/diagnòstics aprovats i estrictament privats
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

A més, `web/templates/` es projecta com a privat `app/templates/`; `web/vendor/` com a `vendor/`; `web/scripts/` només amb els scripts PHP realment necessaris fora de `public/`; `web/tests/` i `web/database/` queden fora del paquet FTP. `web/ajax/` requereix inspecció mètode/CSRF/HMAC/autenticació per **cada endpoint**, inclosos els que contenen `Internal` al nom.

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

L'antic `web/.htaccess` queda intacte; els builders actuals encara no recullen `web/public/.htaccess`. No activar el nou DocumentRoot fins a substituir les regles i les dependències en una release validada.

## Proves preparades, no desplegament

- Planificador de només lectura: `node web/tools/audit-public-private-layout.cjs`
- Inventari detallat JSON: `node web/tools/audit-public-private-layout.cjs --json`
- Regressions sense BD: `node web/tests/audit-public-private-layout-no-db.cjs`

El planificador proposa destins per a les classes i carpetes conegudes, marca les entrades HTTP com a **REVIEW REQUIRED**, mai mou fitxers, ni crea carpetes, ni genera ZIP, ni obre MySQL, ni fa FTP. Els resultats porten `decisionApproved=true` (decisió aprovada), però **`deploymentAuthorized=false` i `runtimePathsAdapted=false`** fins a finalitzar els canvis i superar les proves. Els tests en aquesta PR **s'han escrit però encara no s'ha aportat evidència d'execució Node sobre el checkout complet**.

## Criteris de continuació

- [ ] Executar inventari i suite local en un checkout net de la branca, arxivar-ne resultat i SHA.
- [ ] Inventariar els cridadors reals de les sis carpetes, `legacy-root/`, `templates/`, HTTP/AJAX i assets.
- [x] Aprovar el nou DocumentRoot físic i el destí de Dompdf. Decisió registrada en aquesta branca; pendent d'integrar a `main` amb revisió.
- [ ] Implementar la reubicació **en una altra fase d'aquesta mateixa branca o en PR coordinades**, amb adaptació de PHP/Apache/builder. Cap renomenat UC innecessari.
- [ ] Provar el `web-dev/htdocs/public/` generat, dependències, PHP `-l`, JS, regressions Apache/HTTP, preflight WEB-DEV, idempotència i WEB→PAY.
- [ ] Reconciliar #688, #720, #1409 i #1426; distingir codi complet, proves locals, verificació al hosting, desplegament i activació.
- [ ] Només després d'una autorització de DEV fer FTPS controlat, sense sobreescriure secrets, SQL, flags, SMTP, Redsys o AEAT.

**NO-GO de desplegament:** l'arquitectura està aprovada, però aquest document **no** és una ordre de canvi immediat del vhost ni autorització d'executar `mv`, `git rm`, scripts de migració, DDL, FTP o reconfiguració Apache fins que el paquet complet sigui verificat.
