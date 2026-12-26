# Revisió transversal d'accessibilitat INTRA DEV · 25/12/2026

Base `1cab5e499d90991241607586593dce222204f92a`, després de la fusió #2249 autoritzada per Meriem.

## Resultat d'inventari del repositori

- 94 pàgines PHP privades a app/pages/ i 94 gateways públics corresponents. Notificacions és una vista del dispatcher index.php, amb redirect històric.
- 98 PHP a l'arrel public/ (4 infraestructures: index, foto perfil, comprovació i preparació accés DEV).
- 177 endpoints privats AJAX / 176 gateways públics: el duplicat antic app/ajax/analitzadorTPV.php no té gateway i es conserva privat; el circuit actual és ajax/facturacio/analitzadorTPV.php. Se'n corregeix el path privat sense publicar-lo.
- 112 scripts public/js analitzats: les referències literals AJAX detectades tenen gateway. Els recursos actius de les pàgines tenen correspondència, excepte alumnes-pagaments.js: pàgina sota 503 incondicional, sense activar ni reinstal·lar l'antic circuit.
- Dependències PHP estàtiques de l'app: queda un adapter MailMigration.php de font externa no localitzada, sense consumidor PHP actiu detectat. Configuracions i vendors privats són prerequisits de hosting, no demostren operativitat.

## Menú i fronteres

Un mateix catàleg explícit per als dos menús reconeix les rutes netes existents i els gateways PHP de pàgines presents. Els accessos contextuals explícitament no muntats (recuperació V1, pagaments compartits) segueixen així; les infraestructures i les rutes desconegudes no es converteixen en links. Els nodes agrupadors sintètics no adquireixen links ni ACL. Una fulla visible amb ancestres no accessibles/cíclics conserva un accés de navegació; una pàgina visible que també és grup té el seu propi accés. Els rols existents, filtres de propietari SUPERADMIN, autoritzacions dels endpoints i flags continuen com a frontera. Alumnes/pagaments segueix sota el 503 deliberat.

## FAC044: dos URLs, només una ACL

- /gestio/devolucions/ i /facturacio/gestio-devolucions/ arriben al mateix gateway privat. No redirect de POST ni nova ruta d'escriptura. Els enllaços antics, fragments i fetch continuen treballant sobre el mateix controlador.
- La fila ACL real es resol exactament entre les dues URLs. Zero files o qualsevol duplicat (incloent una fila per URL) bloqueja lectura i escriptura; mai combinar rols ni concedir permisos. Mateixa resolució en READ, WRITE, lector normalitzat si està habilitat, resum alumne i audiència/notificacions. No canvia cap rol o concessió.
- Comprovació read-only a intra_dev:

```sql
SELECT ID, NOM, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ROLS_EDITAR
FROM apartats
WHERE BINARY URL IN ('/gestio/devolucions/', '/facturacio/gestio-devolucions/');
```

Per consulta DEV autoritzada, INTRANET `INTRA_PENDING_REFUNDS_DEV=1` i PAY `SIF_PENDING_REFUNDS_DEV=1` (no aplicats); el primer controla la UI, el segon la consulta PAY, més ACL, HMAC, drets del cas i dades. No activa emissió fiscal o AEAT; mantenir escriptura/conciliació/registre OFF fins a QA i autorització. No s'activa cap flag ni es canvia cap fitxer de runtime. Consulteu el dossier FAC044.

## Verificació

Contracte Node estàtic `node intranet/tests/private-runtime-navigation-no-db.cjs` PASS. També PASS `refund-course-change-link-no-dom.cjs`, `refund-inbox-v5-projection-no-dom.cjs`, `refund-inbox-v53-change-option-no-dom.cjs` i `refund-inbox-v53-transfer-recovery-no-dom.cjs` (captura local dels fitxers de GitHub). PHP/HTTP/MySQL/FTP NV (executor sense PHP). Proves PHP de ruta única i graf preparades. No s'ha verificat el catàleg físic d'apartats ni el desplegament. No GO operatiu, sense canvis de motor transitori, fiscalitat o dades. En FTP actualitzar també public/.htaccess i app/PendingRefundRoute.php; combinar amb tots els fitxers modificats per #2249.
