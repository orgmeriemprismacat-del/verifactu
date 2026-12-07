# WEB-DEV · Perfils professionals: enllaços i contingut dels acordions (04/11/2026)

## Evidència i abast

Comparació aportada per la responsable entre WEB-DEV i l'original:
- «Procediment automàtic»: la referència ENS/1128/2016 no és clicable a DEV.
- «Normativa»: les tres resolucions mostren el text però no els enllaços a DEV.
- «Més informació»: el paràgraf «Recordeu que si sou...» es talla abans d'«alumnes de PrisMa ... Intranet», però el paràgraf de contacte posterior sí apareix.
- El HTML públic de WEB-DEV observat el 04/11 també conté aquest truncament; no és únicament un defecte del CSS.

El renderer és `web/app/inc/PublicProfilesOriginalLayout.php::renderFaq()`, que llegeix `faq.RESPOSTA` de la BD `web_dev` i passa el contingut per `PublicCddCmsLayout::sanitize()`. L'original emetia la resposta HTML de la FAQ sense aquest filtratge. No es tracta d'un canvi en les dades fiscals o d'acreditació.

## Correcció de codi (PR #1534)

- Els enllaços institucionals antics `http://*.gencat.cat` i els propis `http://*.prisma.cat` es normalitzen a HTTPS; l'origen públic propi es reescriu a ruta relativa, com ja passava amb HTTPS. No s'admeten enllaços HTTP a hosts arbitraris, ni credencials ni ports.
- Les etiquetes de presentació antigues (`font`, `center`, `big`, `tt`, `nobr`, `s`, `strike`) es desempaqueten *després* de sanejar els fills, conservant els paràgrafs, el text i els enllaços. `u` és segura com a etiqueta de format.
- Es mantenen les restriccions contra `script`, `form`, `iframe`, atributs `on*`, URLs `javascript:` i imatges remotes.

Aquest canvi restaura el comportament editorial del sistema anterior; no es copien textos de les captures al codi, ni s'altera la BD.

## Verificació pendent: HTML vs dades migrades

El símptoma de l'últim paràgraf pot tenir dues causes: una etiqueta no permesa eliminava el contingut, o el text de `faq.RESPOSTA` ja és incomplet a `web_dev`. El segon cas **no es pot solucionar només amb PHP**.

1. Executar `web/database/diagnostics/WEB_PROFILES_FAQ_EDITORIAL_PARITY_DEV_READ_ONLY.sql` per separat a `gestio` i `web_dev`; comparar pregunta/ordre, longitud i SHA-256, i comprovar el HTML complet de «Més informació».
2. Si les cadenes SQL coincideixen, desplegar la versió del sanitizer i verificar el DOM final, enllaços clicables, paràgraf complet, obertura/tancament amb teclat i mòbil.
3. Si `web_dev` no conté el paràgraf complet, reconciliar només aquesta fila amb l'origen, amb un pla de migració/validació separat. **No executar cap UPDATE improvisat**.
4. Verificar també /competencia-digital, que usa el mateix sanejador compartit, i comprovar que cap contingut actiu o URL no segura s'ha reactivat.

### Comandes i estat

```sh
php -l web/app/inc/PublicCddCmsLayout.php
php -l web/tests/public_profiles_editorial_links_test.php
php web/tests/public_profiles_editorial_links_test.php
php web/tests/public_profiles_original_layout_test.php
php web/tests/public_cdd_cms_structural_test.php
```

- **DOCUMENTAT/IMPLEMENTAT EN BRANCA:** sí.
- **TEST PHP COMPLET AMB ext-dom / BD / NAVEGADOR:** pendent (entorn d'execució local sense ext-dom).
- **VERIFICAT A WEB-DEV:** pendent, fins a publicar via FTP.
- **DESPLEGAT:** no hi ha accés FTP en aquesta sessió.

Publicar només `web/app/inc/PublicCddCmsLayout.php` a `/htdocs/app/inc/PublicCddCmsLayout.php` després d'integrar i validar; no pujar tests, SQL, `original/`, SIF ni altres carpetes.

## Reconciliació 07/12/2026

- Correcció necessària per a la WEB completa; no és una dependència del cobrament per sessió ni del SIF.
- Reconciliada amb main sense substituir cap fitxer aliè a la PR. Es mantenen les comprovacions SQL només lectura i el desplegament FTP selectiu.
- Reforç de la validació d’URL: es rebutgen també credencials buides i port zero; fixtures de credencials, ports, URL relatives a protocol i formatadors niats.
- Validació estàtica de canvis; execució PHP amb ext-dom, MySQL i navegador encara pendent. No implica autorització de desplegament ni modificació de dades.
