# DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01 — DocumentRoot WEB-DEV i Dompdf privat

**Data d'aprovació:** 30/10/2026  
**Estat de decisió:** ACORDADA expressament per la responsable del projecte.  
**Abast:** només la disposició del futur codi WEB-DEV i la preparació del seu desplegament; no autoritza automàticament PRE, PROD, dades, pagaments o canvi operatiu de vhost.  
**Font:** conversa de desplegament WEB-DEV del 30/10/2026, confirmació literal «regal/dompdf/ no es millor que estigui a vendor sense lacarpeta de regal entremig? l'htaccess sha de rectificar. fare que el documentroot sigui directe a public».  
**Issue de seguiment:** [#1437](https://github.com/orgmeriemprismacat-del/verifactu/issues/1437).  
**PR:** [#1439](https://github.com/orgmeriemprismacat-del/verifactu/pull/1439).  
**Protocol:** [DEC-GOV-2026-10-11-01](PROTOCOL-DECISIONS-2026-10-11.md).

## Regles aprovades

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
    legacy-root/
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

## Dependències obligatòries abans del desplegament

- Inventari complet de rutes/serveis `require/include`, inclòs `web/ajax/enviarInscripcioRegal.php` que carrega `../regal/dompdf/autoload.inc.php`; adaptar-lo al nou `vendor/dompdf`.
- Regenerar els builders i manifestos de release. El builder de main encara distribueix la WEB sota `web-dev/htdocs/` i no `web-dev/htdocs/public/`.
- Tests Node/PHP sintètics i d'integració, Apache 2.4, errors 404, recursos públics, redireccions, sessió i HMAC WEB↔PAY; DocumentRoot i permisos reals del hosting.
- Reconciliar [#688](https://github.com/orgmeriemprismacat-del/verifactu/issues/688), [#720](https://github.com/orgmeriemprismacat-del/verifactu/issues/720), [#1426](https://github.com/orgmeriemprismacat-del/verifactu/pull/1426) i [#1439](https://github.com/orgmeriemprismacat-del/verifactu/pull/1439).

## Estats independents

- **DOCUMENTAT:** sí, en aquesta branca. No és font de veritat a `main` fins a fusió.
- **IMPLEMENTAT:** parcial (inventari, nova política .htaccess en branca, contracte de destinació); encara no s'han adaptat totes les classes, AJAX ni el generador complet.
- **PROVAT:** pendent de proves reals en checkout complet.
- **VERIFICAT WEB-DEV:** no.
- **DESPLEGAT:** no.
- **GO/NO-GO:** NO-GO de FTP, canvi de vhost i activació fins que hi hagi paquet WEB complet i validat. No toca SIF-DEV ja configurat.
