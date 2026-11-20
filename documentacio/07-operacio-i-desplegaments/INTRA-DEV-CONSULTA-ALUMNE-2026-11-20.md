# Consulta/Modifica alumne a INTRA DEV — restauració selectiva (20/11/2026)

**Estat de la branca:** codi preparat; QA PHP/HTTP/MySQL/Comvive, manifest V2 i acceptació funcional **pendents**. No és una instrucció per publicar directament. PRE/PROD no es modifiquen.

## Objectiu i criteri

Recuperar a `https://intranet-dev.prisma.cat/alumnes/mostrar-alumne/` la consulta original dels alumnes amb el mateix `Intranet.php` com a font de lectura: cerca simple i avançada, intersecció de filtres, selecció/ordenació de resultats, dades personals **només de consulta**, llistats d'inscripcions (pendents, actives, acabades, totes) i observacions generals. **El detall per matrícula queda ocult** fins a reconciliar els camps econòmics i de facturació. Separar expressament de les operacions econòmiques i de les dues operacions de cicle de matrícula pendents de reconciliar.

La referència comparada és `original/intranet/`, `codi-drive/intranet-actual/` i `intranet/app/Intranet.php`. **No** hem copiat `tools/dev-shell-migration/candidates-js/alumnes-mostrar-alumne.js` a públic: conté GET mutadors antics de dades de cobrament, baixa i canvi.

## Implementació a la branca

- `intranet/app/pages/alumnes-mostrar-alumne.php`: token CSRF propi només per gestionar observacions generals autoritzades, càrrega de nou JS de consulta, sense incloure scripts de canvi de curs ni baixa. Es mantenen els consumidors UC007/UC116 i els guards UC002 existents.
- `intranet/public/js/alumnes-mostrar-alumne.js`: adaptació de la UX de cerca original; sense GET escriptors; botó de factura dirigit a `/alumnes/factura/`; conserva l'esdeveniment `prisma:alumne:loaded` per als consumidors independents autoritzats.
- `intranet/public/ajax/alumnes/consulta.php` i `intranet/app/ajax/alumnes/consulta.php`: gateway fix i endpoint només amb GET `page`, `search`, `list`, `student`, `notes`; POST `add_note`, `hide_note`. Les accions anteriors `enrollment` i `contact` no existeixen en la llista d'operacions disponibles. No es reinstal·la `mostrarMain_v5.php` ni un dispatcher arbitrari.
- `intranet/app/IntranetStudentConsultationAccess.php`: host i SIF_ENV DEV, sessió recertificada, permisos READ/WRITE per `intra_dev.apartats` o RBAC normalitzat, CSRF per POST; sanitització dels HTML antics i retirada al servidor del botó **Informació** del detall de matrícula, del modal antic, de l'edició personal i de les accions de canvi de curs, baixa i edició d'import/fracció/factura.
- **Sense escriptures personals** ni canvi de DNI; les dades identificatives només es mostren. Les observacions generals continuen amb control de permisos i POST. Els estats/imports a les llistes són **històrics WEB**, no una lectura comptable SIF completa.

## Què NO s'activa

- Fitxa detallada **Informació** per matrícula i edició de dades personals (enllaç/UI i rutes server-side tancades fins a la revisió).
- Canvi de curs, baixa, rectificació/devolució, modificació de PAGAMENT/A_PAGAR/IDPAG/FRACCIO/factures i nous cobraments.
- GET històrics `guardarDadesPagament_ConsultaInformacio.php`, `guardarEnviarDadesPagament_ConsultaInformacio.php`, ni els altres mutadors de cicle de matrícula.
- Certificats PDF: el generador acadèmic original **es pot reutilitzar** i **no és un flux fiscal SIF**. Ara mateix el botó de certificat no genera ni descarrega res, perquè el consumidor antic fa GET a `mostrarCertificat.php`, escriu PDF amb `file_put_contents($filename, $pdf)` a ruta relativa i fa `unlink($filename)` des de `eliminarArxiu.php` amb paràmetre GET. Cal només adaptar el lliurament/temporal a una ruta privada segura amb sessió/ACL i eliminar l'esborrat arbitrari; no refent plantilles ni contingut si superen la revisió.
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

**Proves HTTP obligatòries a DEV amb comptes reals de rols 2 i 3 (i un rol sense edició):** accés a ruta, cerca per document/correu/nom i combinacions avançades, resultats múltiples i ordenació, fitxa bàsica i inscripcions d'estats diferents, notes afegir/ocultar amb permisos, absència del botó d'informació detallada i edició personal (inclosa denegació server-side de `enrollment` i `contact`), consulta factures amb lector autoritzat, descompte UC116, bloquejos 403/405/503, CSRF incorrecte, no aparició ni execució de canvi de curs/baixa, inexistència d'escriptura fiscal. Validar que l'estat econòmic de les llistes es llegeix com a informació històrica WEB, sense donar peu a registrar cobraments ni a obrir el modal pendent.

No s'ha comprovat des d'aquest treball el contingut real del servidor Comvive, connexió Moodle, integritat de l'entorn PHP o el `PRISMA_INTRA_DEV_ACCESS_V2`; **cap deploy o declaració PASS funcional** fins a executar aquests punts.

Referència: [issue #1568](https://github.com/orgmeriemprismacat-del/verifactu/issues/1568) (JS original de consulta pendent de reconciliació).
