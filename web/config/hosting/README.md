# WEB-DEV: fitxers i comprovació de la migració

Guia única del lliurament revisat de la PR #1442. Els fitxers són a aquesta
branca; no són a `main` fins que es fusioni la PR. Aquesta guia substitueix
les instruccions parcials anteriors per a noms, ordre i resultats esperats.

La base del hosting confirmada és:
`/furanet/sites/web-dev.prisma.cat/web/htdocs/`

El DocumentRoot del domini ha de ser la seva carpeta `public/`.

## 1. Descarregar els fitxers correctes

Obrir cada enllaç i prémer **Download raw file**. El diagnòstic i el bootstrap
ja tenen exactament el nom final: conservar-lo. Evitar extensions `.txt`.

| Fitxer de GitHub | Destí relatiu a `htdocs/` | Ús |
| --- | --- | --- |
| [dev-runtime-status.php](dev-runtime-status.php) | `public/ajax/dev-runtime-status.php` | Diagnòstic temporal públic; marcador `WEB_DEV_RUNTIME_STATUS_V2`. |
| [web-runtime-bootstrap.php](web-runtime-bootstrap.php) | `private/config/web-runtime-bootstrap.php` | Carregador privat; comentari `Explicit WEB-DEV auto_prepend_file template`. |
| [dev-course-preflight.php](../../public/ajax/dev-course-preflight.php) | `public/ajax/dev-course-preflight.php` | Formulari amb token i comprovació de només lectura. |
| [web-dev.user.ini.example](web-dev.user.ini.example) | Integrar a `public/.user.ini` | Directiva PHP del domini. |
| [web-dev-runtime-secrets.example.ini](web-dev-runtime-secrets.example.ini) | Model per a `private/config/runtime-secrets.ini` | Conservar els valors privats ja configurats; no substituir-los pels marcadors. |
| [.htaccess](../../public/.htaccess) | `public/.htaccess` | Regles de la migració; guardar còpia abans de substituir-les. |

El fitxer públic `dev-runtime-status.php` ha de començar amb el comentari
`WEB_DEV_RUNTIME_STATUS_V2`. El carregador privat comença amb el comentari
`Explicit WEB-DEV auto_prepend_file template`. No són intercanviables.
Els noms font antics `web-dev-runtime-diagnostic.php` i
`web-dev-runtime-bootstrap.php` queden substituïts per aquests noms finals.

## 2. Corregir la instal·lació actual

La responsable ha confirmat que el fitxer públic del diagnòstic conté el
comentari del carregador. Guardar una còpia local i substituir
`public/ajax/dev-runtime-status.php` pel primer fitxer de la taula.
El 503 `WEB_RUNTIME_LAYOUT_INVALID` que retorna aquella còpia no demostra
que PHP hagi aplicat el prepend: també apareix en executar el bootstrap
amb aquest nom públic. Cal obtenir el JSON del diagnòstic correcte.

Comprovar que el carregador és a `private/config/web-runtime-bootstrap.php`
i que al costat hi ha `runtime-secrets.ini`. Aquests dos fitxers requereixen
permisos `0600` i lectura per a PHP; els directoris han de permetre l'accés a
PHP sense escriptura de grup o altres. Si ja estan bé, conservar-los.

La directiva confirmada de `public/.user.ini` és:

```ini
auto_prepend_file="/furanet/sites/web-dev.prisma.cat/web/htdocs/private/config/web-runtime-bootstrap.php"
```

Conservar les altres directives existents. `.user.ini` requereix PHP CGI/FPM
compatible i que el domini n'habiliti la lectura. La presència d'aquesta línia
no prova que sigui efectiva. Si s'ha canviat, refrescar el procés PHP des del
panell; la cache del servidor pot retardar-ne l'aplicació.

La plantilla INI cobreix 117 noms revisats: set obligatoris i 110 opcionals.
Els secrets i gates opcionals comentats es deixen així fins que s'hagin de fer
servir. El bootstrap complet s'instal·la abans d'un INI ampliat. Cap valor real
es copia al repositori o al xat.

## 3. Comprovar l'arrencada de PHP

Obrir **https://web-dev.prisma.cat/ajax/dev-runtime-status.php**.
El diagnòstic no depèn de `SIF_ENV`, no mostra secrets i no consulta la BD.

El resultat esperat és:

```json
{
  "diagnostic_revision": "WEB_DEV_RUNTIME_STATUS_V2",
  "state": "READY_FOR_PREFLIGHT",
  "auto_prepend_matches_expected": true,
  "bootstrap_was_included": true,
  "bootstrap_matches_reviewed_source": true,
  "environment_is_development": true,
  "database_is_web_dev": true
}
```

Aquest és un extracte; el JSON complet conté altres comprovacions.
Si l'estat és diferent, compartir el JSON complet abans d'executar el preflight.
`PREPEND_NOT_EFFECTIVE` indica que PHP no aplica el prepend en aquella petició;
els camps SAPI, nom d'INI i override a `ajax/` en precisen el context. Si el
hosting ignora `.user.ini`, cal configurar aquest mateix `auto_prepend_file`
a la configuració PHP del domini o resoldre'n l'override existent.
Un 503 amb `X-Prisma-Runtime-Error` indica que el carregador ha aturat la
petició abans del diagnòstic; anotar aquest codi constant, sense compartir l'INI.

## 4. Comprovar codi, BD i IDPAG

Quan l'arrencada sigui correcta, obrir
**https://web-dev.prisma.cat/ajax/dev-course-preflight.php**. Ha d'aparèixer
el formulari **Comprovació DEV — WEB**. Introduir-hi privadament el valor de
`WEB_DEV_PREFLIGHT_TOKEN` i prémer **Executar comprovacions**.

El POST comprova PHP/extensions, fitxers essencials, connexió a `web_dev`,
taules requerides i comptador persistent `IDPAG`, amb SELECT i metadades.
No modifica files, reserva números, crea alumnes, envia correu o pagaments.
Comprova la URL configurada de PAY-DEV; no fa una petició HTTP a PAY.

| Resultat | Criteri |
| --- | --- |
| `gates.GO_UPLOAD_CODE_DEV=true` | Codi essencial i entorn segurs segons el preflight. |
| `checks.web_dev_database_connects=true` | Connexió de lectura WEB validada. |
| `checks.idpag_sequence_innodb=true`, `idpag_counter_initialized=true` i `idpag_counter_not_behind_legacy=true` | Comptador persistent present, inicialitzat i no endarrerit respecte de les taules comprovades. |
| `gates.GO_NORMAL_ENROLLMENT_SMOKE_DEV=true` | Prerequisits per planificar la prova d'inscripció controlada; encara no és una inscripció executada. |

Compartir el JSON complet, que no conté token o credencials.
`GO_REAL_CREDIT_SPENDING` i `GO_PRODUCTION` són `false` expressament.
El gate de promocions també pot continuar fals mentre el pont corresponent
no estigui acreditat. No cal posar totes les opcions a `1` ni tots els checks
a `true`; per exemple, la presència del SQL font és informativa i no exigeix
pujar migracions a la WEB. Els flags no s'activen per passar una comprovació.

## 5. Comprovar la WEB al navegador i tancar

Revisar l'inici, catàleg i una fitxa de curs: estils, JS, fonts, imatges,
documents i enllaços han de carregar sense errors de PHP o recursos essencials
absents. Les pàgines i AJAX WEB han de romandre a WEB-DEV, i les destinacions de
confirmació/pagament han d'apuntar a PAY-DEV. Els assets es poden completar
directament al hosting, segons l'acord existent.

Aquesta revisió és de navegació: no enviar formularis d'alta, butlletí o compra
com a comprovació de la còpia. `WEB_DEV_SMTP_MODE=mock` només afecta el wrapper
que el consumeix; no intercepta universalment `Mail::sendMessage()/mb_send_mail()`.
Les proves amb efectes requereixen el seu circuit controlat i configuració
acreditada. PAY-DEV conserva la seva instal·lació; no s'ha de tornar a pujar SIF.

La migració de desplegament bàsica queda validada quan consten el diagnòstic
correcte, el preflight amb els gates exigits i la navegació revisada.
Això no certifica el circuit complet UC-014, SMTP o Redsys, que tenen una prova
posterior pròpia. Retirar `public/ajax/dev-runtime-status.php` quan es resolgui
l'arrencada i l'endpoint temporal del preflight després de l'acceptació.

[Procediment tècnic i reversió](../../../documentacio/07-operacio-i-desplegaments/WEB-DEV-INI-PRIVAT-PHP-2026-10-30.md).
[Catàleg de paràmetres i consumidors](web-dev-runtime-parameters.json).
