# WEB 29 rutes — proves i paquet FTP preparats (sense executar)

Data 12/10/2026 · Continuació selectiva de #697 i #558, sobre `main` després de #794, #796, #799, #800 i #801.

S'han incorporat les **30 proves PHP/Node** recuperades de #697 per a les pàgines informatives, l'inspector V1 i els cinc camins transaccionals bloquejats. També els SQL només de diagnòstic `WEB_GENERIC_FAQ_FISS_DEV_READ_ONLY.sql` i `WEB_LEGACY_PAYMENTS_PHP_MYADMIN_READ_ONLY.sql`, la guia completa de 29 destinacions i el checklist d'INTRANET V1. El generador `sif/scripts/build-web-pay-ftp.cjs` incorpora una auditoria estàtica de les **24 candidates OFF i 5 transaccionals 404**, i desa `inventory/full-web-staging.json` i `WEB-FULL-NO-GO-CHECKLIST.md` al paquet.

No s'ha generat ni pujat en aquesta operació cap ZIP. La validació real de PHP/Node, Apache, MySQL, navegador, privadesa i FTP la farà la responsable després de pujar el codi integrat a DEV. El workflow `web-gestio-split-safety.yml` queda amb execució manual (`workflow_dispatch`) per no confondre un PASS estàtic amb el GO.

**No activar rutes per presència de fitxers**: el manifest inclou pàgines informatives read-only per DEV i manté fora de `webFiles` els cinc PHP transaccionals. `confirmacio_antic`, `pagament_antic` i `efectuarPagament_antic` també continuen 404. Cap reconeixement del deute, emissió de factura, redempció de regal o descompte es pot resoldre amb token V1.

Després de les proves FTP: registrar estat per URL (HTTP GET/HEAD/POST, CSS/imatges, WCAG, canonical/noindex, SEO, SQL/fixtures, rols i HMAC), validar el treball sobre WEB/PAY/INTRANET per separat, i aprovar PRE/PROD només amb evidència real.
