# INTRANET-DEV · Recuperació del perfil original (04/11/2026)

## Evidència de l'original

- original/intranet/js/general_v5.js: tant .sidebar .photo com .sidebar .user-info naveguen a /perfil/mostra-perfil/.
- original/intranet/.htaccess: /perfil/mostra-perfil/ i /perfil/meu-perfil/ redirigeixen internament a /perfil-info.php.
- original/intranet/Intranet.php, __mostrarPage_Perfil_MostrarPerfil: fotografia, acció de contrasenya, NOM, COGNOMS, DEPARTAMENT, ROLS amb noms de la taula rols.
- El JavaScript original enviava passAct, passNew i passConfNew per GET: no recuperar aquest mecanisme.

## Composició candidata, sense modificar cap fitxer existent del shell

Amb DocumentRoot previst a htdocs/public:

| Repo | Destí |
| --- | --- |
| intranet/IntranetProfileReadPage.php | htdocs/IntranetProfileReadPage.php (privat) |
| intranet/ProfileSelfController.php | htdocs/ProfileSelfController.php (privat) |
| intranet/inc/comprovarSessio.php i dependències existents | htdocs/inc/ i classes privades existents |
| intranet/public/perfil-info.php | htdocs/public/perfil-info.php |
| intranet/public/perfil/mostra-perfil/index.php | htdocs/public/perfil/mostra-perfil/index.php |
| intranet/public/perfil/meu-perfil/index.php | htdocs/public/perfil/meu-perfil/index.php |
| intranet/public/css/perfil-info.css | htdocs/public/css/perfil-info.css |
| intranet/public/js/profile-sidebar-navigation.js | htdocs/public/js/profile-sidebar-navigation.js |

La ruta física /perfil/mostra-perfil/ existeix sense necessitar RewriteRule. Si el .htaccess actual encara reescriu l'URL a /perfil-info.php, l'entrada pública compatible també es troba versionada. **No substituir el .htaccess del servidor a cegues.** El controlador reutilitza exclusivament el bootstrap de sessió existent i ConnexioIntranet (SELECT-only), que requereix SIF_ENV=development i les credencials de lectura de intra_dev. No copiar contrasenyes ni secrets al DocumentRoot.

### Integració del clic de la fotografia (pendent de conciliar el shell real)

La capçalera actual de htdocs/public no està versionada a main: l'usuària ha observat que genera /?vista=perfil. Preferir canviar-ne directament l'anchor per **href="/perfil/mostra-perfil/"** tant en la foto com en el nom. Com a compatibilitat, incloure **una sola vegada** el fitxer /js/profile-sidebar-navigation.js amb defer al shell autenticat; intercepta els dos controls originals i els anchors /?vista=perfil. No copiar general_v5.js antic, que apuntava a serveis i URLs absoluts de producció.

L'adaptador no s'injecta automàticament al shell: **fins que s'integri aquesta dependència, el clic existent pot continuar obrint ?vista=perfil**, encara que la ruta nova es pugui visitar directament. Si la capçalera real no fa servir .sidebar .photo/.user-info ni l'anchor històric, adaptar els selectors a les classes reals després de revisar el codi del servidor.

### Abast funcional

- Pàgina de perfil *self*: nom, cognoms, departament, imatge de IMG_PERFIL i rols via taula rols.
- Només GET autenticat; valors i rols escapats per HTML; URL de foto restringida; cap PII de tercers.
- Disseny a partir de l'original card-blau / img-profile / rols rol-N, amb lectura mòbil.
- **Canvi de contrasenya deshabilitat intencionadament**: la connexió actual és read-only i el writer original tenia comprovació GET i POST desacoblades. Cal una UC de contrasenya independent, transaccional i amb invalidació de sessions.
- SIF_ENV=preproduction/production retorna 503: no hi ha cutover implícit.

### Proves i criteris de GO

1. Executar php -l sobre cadascun dels PHP nous i php intranet/tests/intranet-profile-original-route.php. Aquestes proves NO s'han executat al hosting.
2. Amb SIF_ENV=development i sessió real: GET /perfil/mostra-perfil/ retorna 200 sense fer servir /ajax/mostrarMain.php; GET /perfil/meu-perfil/ també. GET /perfil-info.php, si la regla original és present, rendeix la mateixa pantalla.
3. Sense sessió: la pàgina no revela dades i retorna a l'accés. Amb POST: 405. Amb PRE/PROD: 503, sense consultar DB.
4. Verificar a intra_dev una sola fila per USUARI autenticat, fotos carregades i valors NOM/COGNOMS/DEPARTAMENT/ROLS coincidents amb l'original; provar rols múltiples/revocats, escapament XSS i manca de imatge.
5. Des de la pàgina d'inici, clicar la foto **i** el nom: tots dos han de navegar a /perfil/mostra-perfil/. Provar mòbil, tecla Enter i clic amb nova pestanya, sense enviar l'usuari a producció.
6. Canvi de contrasenya ha de quedar desactivat sense peticions GET/POST amb secrets. No introduir permisos administratius nous ni provar credencials reals en scripts.
7. Confirmar que les consultes fiscals UC-001/007 i els altres enllaços del menú no han canviat.

### Estat i reversió

Codi candidat en branca; documentat, sense proves natives ni navegació de servidor, sense instal·lació FTP ni SQL. Per revertir, retirar entrades de perfil i l'adaptador del shell, no tocar usuaris ni dades fiscals. Evitar reemplaçar tot el htdocs/public del servidor; publicar només les peces verificades després de conciliar el paquet real.

Referència: 00-control/01-governanca/DEC-INTRA-PERFIL-ORIGINAL-2026-11-04-01.md.
