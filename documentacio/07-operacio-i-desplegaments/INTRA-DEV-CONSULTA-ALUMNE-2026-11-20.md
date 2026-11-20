# Consulta/Modifica alumne a INTRA DEV — restauració selectiva (20/11/2026)

**Estat de la branca:** codi preparat; QA PHP/HTTP/MySQL/Comvive, manifest V2 i acceptació funcional **pendents**. No és una instrucció per publicar directament. PRE/PROD no es modifiquen.

## Objectiu i criteri

Recuperar a `https://intranet-dev.prisma.cat/alumnes/mostrar-alumne/` la consulta original dels alumnes amb el mateix `Intranet.php` com a font de lectura: cerca simple i avançada, intersecció de filtres, selecció/ordenació de resultats, dades personals, llistats d'inscripcions (pendents, actives, acabades, totes), detall per matrícula i observacions generals. Separar expressament de les operacions econòmiques i de les dues operacions de cicle de matrícula pendents de reconciliar.

La referència comparada és `original/intranet/`, `codi-drive/intranet-actual/` i `intranet/app/Intranet.php`. **No** hem copiat `tools/dev-shell-migration/candidates-js/alumnes-mostrar-alumne.js` a públic: conté GET mutadors antics de dades de cobrament, baixa i canvi.

## Implementació a la branca

- `intranet/app/pages/alumnes-mostrar-alumne.php`: token CSRF propi per edicions de dades no fiscals, càrrega de nou JS de consulta, sense incloure scripts de canvi de curs ni baixa. Es mantenen els consumidors UC007/UC116 i els guards UC002 existents.
- `intranet/public/js/alumnes-mostrar-alumne.js`: adaptació de la UX de cerca original; sense GET escriptors; botó de factura dirigit a `/alumnes/factura/`; conserva l'esdeveniment `prisma:alumne:loaded` per als consumidors independents autoritzats.
- `intranet/public/ajax/alumnes/consulta.php` i `intranet/app/ajax/alumnes/consulta.php`: gateway fix i endpoint només amb GET `page`, `search`, `list`, `student`, `enrollment`, `notes`; POST `contact`, `add_note`, `hide_note`. No es reinstal·la `mostrarMain_v5.php` ni un dispatcher arbitrari.
- `intranet/app/IntranetStudentConsultationAccess.php`: host i SIF_ENV DEV, sessió recertificada, permisos READ/WRITE per `intra_dev.apartats` o RBAC normalitzat, CSRF per POST; sanitització dels HTML antics i retirada al servidor d'accions de canvi de curs, baixa i edició d'import/fracció/factura.
- Escriptures personals limitades a la matrícula exacta, sense canviar DNI; observacions generals amb control de permisos i POST. Les dades econòmiques de la fitxa són **històric WEB**, no constitueixen una lectura comptable SIF completa.

## Què NO s'activa

- Canvi de curs, baixa, rectificació/devolució, modificació de PAGAMENT/A_PAGAR/IDPAG/FRACCIO/factures i nous cobraments.
- GET històrics `guardarDadesPagament_ConsultaInformacio.php`, `guardarEnviarDadesPagament_ConsultaInformacio.php`, ni els altres mutadors de cicle de matrícula.
- Certificats PDF: la consulta d'estat es mostra amb les dades de matrícula, però la generació/descàrrega del certificat antic **no** s'ha restaurat; exigeix adaptador autenticat independent per evitar executar un generador de fitxers no auditat.
- El modal econòmic UC002 i les seves rutes 503 mantenen el bloqueig existent; no es desactiven altres proteccions del SIF.

## Comprovacions

```sh
node intranet/tests/consulta-alumne-dev-seguretat.test.cjs
php -l intranet/app/IntranetStudentConsultationAccess.php
php -l intranet/app/ajax/alumnes/consulta.php
php -l intranet/public/ajax/alumnes/consulta.php
php -l intranet/app/pages/alumnes-mostrar-alumne.php
php intranet/tests/test-direct-public-ajax-gateways.php
php intranet/tests/test-dev-student-menu-read.php
```

Requisit PHP al servidor: extensió **DOM**, necessària per netejar el HTML de la font llegada. Si no està disponible, la consulta falla en mode segur 503.

**Proves HTTP obligatòries a DEV amb comptes reals de rols 2 i 3 (i un rol sense edició):** accés a ruta, cerca per document/correu/nom i combinacions avançades, resultats múltiples i ordenació, fitxa completa, inscripcions d'estats diferents, notes afegir/ocultar amb permisos, editor de dades personals sense canvi DNI, consulta factures amb lector autoritzat, descompte UC116, bloquejos 403/405/503, CSRF incorrecte, no aparició ni execució de canvi de curs/baixa, inexistència d'escriptura fiscal. Validar que la font de pagament mostra clarament la condició d'històric WEB.

No s'ha comprovat des d'aquest treball el contingut real del servidor Comvive, connexió Moodle, integritat de l'entorn PHP o el `PRISMA_INTRA_DEV_ACCESS_V2`; **cap deploy o declaració PASS funcional** fins a executar aquests punts.

Referència: [issue #1568](https://github.com/orgmeriemprismacat-del/verifactu/issues/1568) (JS original de consulta pendent de reconciliació).
