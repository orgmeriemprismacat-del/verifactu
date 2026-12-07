# INTRA DEV · Validar descomptes amb l’estructura original

> **Estat funcional revisat:** [auditoria de tots els circuits i correus](INTRA-DEV-DESCOMPTES-AUDITORIA-CASOS-CORREUS-2026-11-12.md).
> La paritat dels correus i diversos casos continuen incomplets; les proves
> locals d’aquesta pantalla no acrediten enviament ni funcionament global.

> **Correcció posterior de càrrega (12/11/2026):** s’ha reproduït un 503 en
> combinar el controlador de la cua amb el bootstrap de sessió real. Les
> proves d’aquest lliurament no exercien aquesta combinació. [Reparació,
> regressió i aplicació incremental de dos fitxers](INTRA-DEV-DESCOMPTES-CUA-503-2026-11-12.md).

**Data:** 12/11/2026 (Europe/Madrid).
**Decisió:** [DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md).
**Base de la correcció:** #1673 ja integrada a `1dd2f8c9773cd227a108371496d49ef1f02b03c3`,
reconciliada amb #1712 a `07bd9ec4405df96ab38fefb7064bfa611f5df7e4`.

## Resultat funcional

La pantalla de validació recupera les dues taules de l’original, en el mateix
ordre: **Validar recent titulat!** i **Validar descomptes!**. Cada fila mostra
tipus, nom, cognoms, DNI, correu, el selector SÍ/NO i ENVIA. La càrrega és
automàtica i les cues preserven els filtres i l’ordre originals, amb pàgines
de 50. Les files contradictòries, no migrades o d’un curs encara no suportat
es mantenen visibles. No s’introdueixen dades d’exemple al producte.

L’històric existent, de tipus documentals 5–8, passa a
**Dades → Històric → Validació de descomptes**, ruta
`/dades/historic/validacio-descomptes/`. L’URL física antiga redirigeix a
aquesta ruta sense reenviar paràmetres. La pàgina nova i l’acció `history`
tenen autorització READ pròpia; el detall continua respectant el seu context
de Consulta alumne o Històric. L’ACL de Validar no és un fallback d’Històric.

## Accions de les files

| Fila | Consulta o acció |
|---|---|
| Recent titulat | Cua original completa; el writer existent permet resoldre JASOM. Els altres cursos es mostren sense acció executable. |
| USOC, tipus 4 | ENVIA utilitza la decisió USOC existent i verifica inscripció, sentit i identificador de petició. |
| Documentals, tipus 5–8 | La icona resol l’expedient pel número de matrícula, amb READ actual i concessió individual; comprova UUID, mida, MIME i SHA-256 abans de descarregar. |
| ENVIA documental | Revisió manual → resolució → import aprovat si escau → consulta/preparació de tarifa → aplicació → registre de l’avís. El navegador no aporta preus, actor ni categoria. |
| Resposta incerta | REPRÈN conserva sentit i identificadors. Després de `complete` incert només crida `reconcile`, sense repetir l’escriptura WEB. |

La vinculació inscripció/expedient es torna a consultar en cada reintent
documental. Una vinculació, concessió o capacitat revocada bloqueja l’acció.
L’emmagatzematge de sessió conté només identitats tècniques, sentit, fase i
hash; no hi desa DNI, correus o bytes del justificant. Un avís pendent no
es presenta com a enviat.

## Fitxers i dependències

- `IntranetDiscountValidationView.php`, `pages/alumnes-validar-descomptes.php`
  i `public/js/validar-descomptes-taules.js`: dues taules i accions per fila.
- `DiscountValidationQueueReader.php` i els adapters `discountValidationQueue.php`:
  metadades originals amb READ, CSRF i cursors signats per sessió.
- `SifInternalDiscountEvidenceQueueClient.php`, l’adapter `uc116-justificants.php`
  i `DiscountEvidenceEnrollmentLookup.php`: lookup signat, sense administrar
  concessions ni exposar rutes de custòdia.
- `IntranetDiscountHistoryAccess.php`, la pàgina/gateway d’Històric, l’adapter
  de resum i els menús: ruta i READ propis.
- `public/css/table.css` i `table-responsive.css` són dependències canòniques
  ja existents. `alumnes-validar-descomptes.css` es promou de l’original;
  `validar-descomptes-taules.css` adapta els controls semàntics i l’amplada
  dels botons només en aquesta pantalla.

La configuració privada, els flags i els workers són els del
[procediment anterior](INTRA-DEV-DESCOMPTES-POSADA-EN-SERVEI-2026-11-12.md).
No es creen credencials, permisos globals ni concessions documentals.

## Instal·lació DEV

Aquest és un canvi de codi sobre una instal·lació canònica existent, no una
instal·lació completa dels portals. El merge a GitHub no actualitza Comvive.

1. Desplegar a PAY-DEV el lookup nou, el servei i la classificació READ del
   contracte intern, juntament amb les dependències SIF existents.
2. Desplegar els PHP/JS/CSS d’INTRA, incloent la pàgina nova, els gateways,
   els dos endpoints de consulta i `.htaccess`. Conservar
   `intranet/public/` com a DocumentRoot i la configuració privada existent.
3. Executar en una mateixa sessió de phpMyAdmin, amb còpia prèvia de les files
   afectades, [la migració de menú](../../intranet/database/migrations/2026_11_12_000002_discount_validation_history_menu_dev.sql).
   No usa IDs fixos ni modifica inscripcions. Exigeix una única entrada Dades,
   política de Validar inequívoca, InnoDB i jerarquia no contradictòria.
   El resultat esperat és `applied_or_already_correct=1` i les tres files de
   Dades/Històric/Validació de descomptes. Si el preflight falla, no s’aplica.
4. Recarregar la intranet. Verificar amb un usuari READ i un WRITE que el menú
   mostra la ruta nova, que Validar carrega amb els serveis de decisió apagats
   i que cada acció disponible acaba amb l’estat real corresponent.

L’alta inicial de l’històric copia el READ de Validar per conservar els
lectors de la consulta traslladada. Després són polítiques independents a
Gestionar accessos. Si ja hi ha una entrada d’Històric, la migració conserva
les seves ACL, també si són NULL; una reexecució no les sobreescriu.

## Verificació local

Les suites executen classes, controladors, renderer i JS reals amb IO i dades
sintètiques. Els tests de lookup fan servir SQLite i el comprovador real de
concessions. Les respostes documentals del DOM passen pels `publicResult()`
PHP reals. No equivalen a MySQL, SMTP o navegador desplegat.

| Suite | Comprovacions |
|---|---:|
| `test-discount-validation-queue-reader.php` | 53 |
| `test-discount-validation-queue-endpoint.php` | 23 |
| `test-discount-history-route.php` | 41 |
| `test-discounts-apartats-runtime.php` | 86 |
| `uc116-secretary-enrollment-lookup-test.php` | 40 |
| `discount-evidence-enrollment-lookup-test.php` (SIF) | 59 |
| `discount-validation-tables-dom.test.cjs` | 46 |
| `discount-validation-documentary-dom.test.cjs` | 92 |
| `test-discount-history-menu-shell.php` | 41 |
| Regressió de menú de pagaments de #1712 | 22 |
| `test-validation-page-bootstrap.php` | 99 |
| `discounts-ui-permissions.test.cjs` | 42 |
| **Total: 12 suites** | **644 PASS** |

PHP 8.4.27, Node 24.22.1 i jsdom. [Evidència reproduïble](../05-proves-i-evidencies/INTRA-DEV/descomptes-pantalla-original-2026-11-12.json). Els tests PHP s’executen amb
`php intranet/tests/<suite>.php` (lookup SIF sota `sif/tests/`). Els dos tests
DOM accepten `INTRA_TABLES_PHP_BIN` i requereixen `jsdom` a `NODE_PATH` o a
les dependències locals. No hi ha cap test de navegador declarat PASS:
l’intent anterior de Chromium fallava abans d’arrencar amb socket `EPERM`.

## Límits que continuen oberts

- No s’ha desplegat per FTP, executat la migració real ni provat una sessió
  autenticada al hosting. Els flags no s’han activat des d’aquest canvi.
- El visor privat del resguard de recent titulat continua pendent. El
  selector i l’acció exigeixen confirmar-ne la revisió pel circuit autoritzat;
  no es recuperen les URL públiques amb DNI de l’original.
- La paritat completa dels cossos de correu i còpies de Secretaria continua
  fora d’aquesta correcció. Els avisos utilitzen els contractes existents.
- Una fila documental sense expedient/custòdia/concessió continua visible,
  però no es converteix en una aprovació executada ni en una autorització nova.
