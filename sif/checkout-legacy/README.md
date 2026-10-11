# Checkout i confirmacions transaccionals a PAY — overlay privat

Aquest directori conté el **codi canònic candidat** de les pàgines,
AJAX, JavaScript i callbacks de transició que pertanyen a
`pay.prisma.cat`, promogut des del commit `ef4d4b35` de
`codi-drive/web-actual` el 11/10/2026.

**No és un DocumentRoot i no és una aplicació independent desplegable.**
No instal·lar directament sota `sif/public/`.
`sif/public/pay-web.php` és l'única entrada pública del checkout
legacy, i delega en `SIF_PAY_WEB_ROOT`, que ha d'estar fora de `public/`.

## Frontera canònica

| Origen font controlat | Responsabilitat |
| --- | --- |
| `web/` | Inscripció, producte, URLs de confirmació/enllaços de correu, formularis de la WEB |
| `web/inc/PrismaPayUrls.php` | Únic helper PHP d'URLs i validació d'host per entorn |
| `web/js1619773569/prisma-pay.js` | Únic helper JS d'URLs per entorn |
| `sif/checkout-legacy/` | Controllers i AJAX transaccionals **de transició** al domini PAY, retorns i drenatge legacy |
| `sif/src/`, `sif/public/api/` | SIF final: intencions, Redsys, firma, cobrament i factures |
| `intranet/` | Accions pròpies d'intranet; cap fitxer d'aquest commit s'ha de traslladar aquí |
| `codi-drive/` | Referència històrica, no origen executable del desplegament |

Es conserven les regles WWW a `web/pay-redirects.htaccess`
(com a fragment separat) i les de PAY a `sif/public/.htaccess`.
No moure ni desplegar `codi-drive/web-actual/.htaccess` com a
`.htaccess` principal.

## Contracte de preparació del runtime PAY privat

1. Disposar d'una **base legacy de checkout comprovada i sanejada** al
   directori privat de l'entorn PAY, amb `Template.php`,
   `ConnexioBBDD_PreparedStatment.php`, classes `Pagament*`,
   `inc/`, altres dependències requerides, CSS i configuració privada.
   Les dependències completes **encara no formen part d'aquest overlay**.
2. Superposar els fitxers d'aquest directori sobre el runtime privat
   respectant exactament els camins relatius.
3. Afegir només les dues dependències compartides als destins següents:
   - `web/inc/PrismaPayUrls.php` → `SIF_PAY_WEB_ROOT/inc/PrismaPayUrls.php`.
   - `web/js1619773569/prisma-pay.js` →
     `SIF_PAY_WEB_ROOT/js1619773569/prisma-pay.js`.
   - `web/inc/PublicWebMutationAuthorization.php` →
     `SIF_PAY_WEB_ROOT/inc/PublicWebMutationAuthorization.php`
     quan els AJAX del checkout requereixin el guard compartit.
   La font es manté única al repositori; aquests dos són fitxers de
   distribució, no còpies de codi font amb manteniment separat.
4. Executar `php sif/scripts/preflight-pay-domain.php` amb les
   variables d'entorn del servidor destinació. Comprovar que el
   preflight troba **tots** els handlers i les dependències carregables.
5. Verificar les rutes efectives a `pay-dev` i després `pay-pre` amb
   BD i secrets de l'entorn corresponent. No configurar PROD fins
   superar la matriu funcional E2E i l'aprovació.

**No és acceptable** fer `SIF_PAY_WEB_ROOT=codi-drive/web-actual`:
això evitaria el desplegament canònic i mantindria la dependència del
repositori històric. Tampoc apuntar PAY al DocumentRoot WWW.

## Limitacions i riscos

- Els endpoints de `realitzaPagament*.php` preservats són
  **callbacks legacy en drenatge**. No poden reemplaçar automàticament
  `/api/redsys/callback.php`: algunes comandes antigues no tenen
  `redsys_payment_intent` al SIF. No activar una segona escriptura fiscal.
- Les crides relatives `./` i `../` requereixen una distribució
  privada completa i una connexió autoritzada a BD. Aquest overlay
  no garanteix la resolució de classes, plantilles, ni secrets.
- Els POST de formularis nous han d'anar directament a PAY; no
  fer 301/302 per canviar el seu host. Tokens i cookies de PACK
  necessiten un handoff POST host-only verificat.
- Els retorns Redsys del navegador no són la confirmació del cobrament:
  l'autoritat és la notificació signada i la conciliació SIF.
- El codi encara és de transició i requereix auditoria funcional,
  de permisos, CSRF i idempotència per UC. No autoritza producció.
- Els helpers `PrismaPayUrls` depenen de `SIF_ENV` explícit,
  fins i tot quan la WEB genera enllaços per correu.
- Tot nou codi fiscal/monetari va a `sif/src`, no a
  `checkout-legacy/`. Aquesta carpeta s'ha de reduir a mesura que
  els serveis definitius substitueixin l'execució legacy.

## Cobertura de la migració de codi

- **24 fitxers modificats del commit** situats a `web/`.
- **35 fitxers modificats** situats en aquest overlay.
- **16 handlers addicionals** (4 retorns i 12 AJAX) provinents de
  l'última còpia legacy i necessaris pel mapa `sif/config/pay-web-routes.php`.
- `web/js1619773569/mostrarInscripcionsTastets.min.js` ja
  existia a `web/` amb la migració de l'URL i altres millores:
  preservat, no sobreescrit.
- El `.htaccess` legacy de WWW no s'ha replicat; les regles
  canòniques ja existien.
- `sif/` conserva el router i els serveis SIF ja implementats
  als commits originals; no se'n creen duplicats.
- **Cap canvi necessari a `intranet/` per aquests dos commits**.
  Integracions futures de la intranet amb PAY són un altre flux.

## Validació de fonts

```sh
php sif/tests/run-pay-domain-tests.php
node web/tests/pay_domain_frontend_test.cjs
node web/tests/pay_domain_http_test.cjs
node web/tests/uc108_frontend_contract_test.js
php sif/scripts/preflight-pay-domain.php
```

El preflight exigeix runtime i configuració; les proves pures no
proven la instal·lació FTP ni l'activació real d'Apache, MySQL i Redsys.

## Correccions detectades durant la promoció

- **UC-108 tastets**: el JS de `codi-drive/` reenviava `keyEncr`
  al query-string AJAX, però la versió canònica de `web/` ja tenia
  el contracte de token al cos POST. El JS de PAY reutilitza ara el
  blob canònic segur; el handler PAY llegeix `$_POST['keyEncr']`
  i el router rebutja GET/HEAD per aquest AJAX.
- **Autorització AJAX per entorn**: `web/inc/PublicWebMutationAuthorization.php`
  ja accepta origin propi de `web-dev` i `web-pre` en lloc de
  fallback a WWW producció; hosts desconeguts fallen sense origen.
- Les tres correccions anteriors fan que **tres dels 75 fitxers
  promocionats** difereixin intencionadament dels blobs de la còpia
  `codi-drive/`; els altres 72 es conserven byte a byte.
  `codi-drive/` no ha estat modificat.
