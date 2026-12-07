> **ACTUALITZACIÓ 02/11/2026 — PARITAT ORIGINAL:** la descripció visual d'aquesta primera recuperació (#1446) ha quedat **SUPERADA** per la correcció documentada a [WEB-CONTACTE-PARITAT-ORIGINAL-2026-11-02.md](WEB-CONTACTE-PARITAT-ORIGINAL-2026-11-02.md). Ja no hi ha capçalera/peu particulars, bloc d'adreça/correu ni avís d'activació a la vista; s'utilitza `PublicPrismaShell` compartit segons `DEC-WEB-CAPCALERA-COMPARTIDA-2026-11-02-01`. El POST segur i els flags d'activació continuen vigents. Conservar l'acta inicial com a històric, no com a instruccions actuals de desplegament.

# Recuperació WEB-DEV /contacte — 02/11/2026

## Incident i origen

A `https://web-dev.prisma.cat/contacte` la ruta respon però no té el disseny habitual, la capçalera ni el formulari. No és només una incidència CSS: `web/app/inc/PublicContactPage.php` havia estat refeta com a pàgina *read-only* DEV amb una capçalera mínima, sense formulari, sense el CSS específic i amb CSP `form-action 'none'`.

Fonts contrastades: `codi-drive/web-actual/pagina_contacte.php`, `Contacte.php`, `css1619773569/contacte.min.css`, `js1619773569/mostrarContacte.min.js`, `ajax/mostrar_contacte.php`, `ajax/enviarConsulta.php`, `ajax/mostrar_header_2.php` i `ajax/mostrar_footer_2.php`.

El sistema antic enviava nom, correu, telèfon i consulta per GET en la query string `apartats`, fins a `www.prisma.cat`. No restaurar aquests endpoints ni fer peticions cross-environment de DEV a PROD.

## Abast de la branca

- `web/app/inc/PublicContactPage.php`: HTML server-rendered del contacte, capçalera/menú amb identitat PrisMa, logo, horaris, telèfons, WhatsApp, adreça, formulari, peu i estat d'enviament, sense JavaScript extern ni AJAX legacy.
- `web/public/css1619773569/contacte.min.css`: CSS original recuperat de l'arxiu `codi-drive`.
- `web/public/css1619773569/contacte-recovery.css`: adaptacions de capçalera, peu, formulari i responsive. Carrega també les CSS existents d'estructura, header, footer i icones del *mateix* origen WEB-DEV.
- `web/app/inc/PublicContactSubmission.php`: valida POST amb camps limitats, honeypot, token CSRF de sessió, validació de capçaleres d'origen, antirepetició, resposta PRG 303, i transport DEV separat. El formulari visible és desactivat fins a l'autorització independent d'enviament.
- `sif/config/pay-domain-deployment.json`: afegides les tres noves fonts de runtime/estils per incloure-les al builder i al verificador WEB del manifest.
- Proves: `web/tests/public_contact_page_test.php`, `web/tests/public_contact_submission_no_db.php`, `web/tests/public_contact_gate_test.cjs`, `web/tests/public_contact_recovery_static_no_db.cjs`.

El menú i peu recuperen la presentació bàsica, però no es reactiven el login modal, el butlletí, el tracking ni les mutacions heretades. La paritat exhaustiva de tots els elements del header/footer legacy necessita revisió funcional específica.

## Flags (només WEB-DEV)

1. `SIF_ENV=development`, `HTTP_HOST=web-dev.prisma.cat` i `WEB_CONTACT_READ_ONLY_ENABLED=1` per mostrar la pàgina. Es requereix exactament **una** fila `contacte.ESTAT=1` i l'adaptador BD de `web_dev` operatiu.
2. El formulari s'ensenya sempre, però es deixa disabled amb avís si `WEB_CONTACT_FORM_ENABLED` no és `1`.
3. Per validar formulari **sense cap correu real**: `WEB_CONTACT_FORM_ENABLED=1` i `WEB_DEV_SMTP_MODE=mock`. En aquest cas el flash indica que s'ha validat però **no s'ha enviat**.
4. Només després d'autorització de proves, `WEB_DEV_SMTP_MODE=sink` envia a servidor local `127.0.0.1:1025` (Mailpit/MailHog) i `WEB_DEV_SMTP_MODE=redirect` envia amb credencials SMTP a l'únic `WEB_DEV_SMTP_TEST_RECIPIENT`. Cal definir `WEB_SMTP_FROM_EMAIL`, `WEB_SMTP_FROM_NAME`, `WEB_CONTACT_TO_EMAIL`; i en redirect també `WEB_SMTP_USERNAME` i `WEB_SMTP_PASSWORD`. No publicar contrasenyes al repositori.
5. PRE/PROD: el guard *exact-host* + `SIF_ENV` nega tot el flux; no reactivar fins al circuit de correus de producció revisat.

## Proves que cal executar al checkout complet

```bash
php -l web/app/inc/PublicContactPage.php
php -l web/app/inc/PublicContactSubmission.php
php web/tests/public_contact_page_test.php
php web/tests/public_contact_submission_no_db.php
node web/tests/public_contact_gate_test.cjs
node web/tests/public_contact_recovery_static_no_db.cjs
node web/tools/audit-public-private-layout.cjs
```

Després: builder `--web-public-layout` en un checkout net, verificar hashes i inclusió de les CSS en `htdocs/public/css1619773569` i classe a `htdocs/app/inc`, i només llavors provar GET/HEAD/POST en HTTP real amb `WEB_DEV_SMTP_MODE=mock`. Comprovar estat 200, HTML/recursos 200 amb tipus CSS correctes, CSP, logo, capçalera, peu, responsive, token, 303 sense dades a URL, bloqueig 403 origen, 422 validació, 429 reintents i 405/503 flags/hosts.

Una successiva prova de redirecció SMTP exigeix una bústia de test autoritzada. Comprovar que **cap missatge** arriba a Secretaria ni a un alumne real.

## Estat i limitacions

**Codi preparat en branca; NO-GO de desplegament o d'activació.** No s'ha modificat `main`, no s'ha transferit res per FTP, ni canviat flags/BD/SMTP, ni verificat MySQL, HTTP del hosting o navegadors. Les proves automàtiques s'han d'executar amb el checkout privat complet; aquest front no disposa d'un checkout local del repositori ni pot certificar la paritat visual o un lliurament de correu real.

No confondre aquesta reparació de `/contacte` amb les altres pàgines `WEB_GENERIC_PAGE_NOT_READY` o `WEB_CATALOG_NOT_READY`: mantenen els seus gates i treballs propis.
