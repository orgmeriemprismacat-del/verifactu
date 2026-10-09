# UC-063 — Crear intenció Redsys des de l'ecommerce

**Estat: VALIDACIÓ PARCIAL (2026-10-09)** · Referència històrica de l'auditoria principal: `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`. Complement de codi en desenvolupament: PR #293, mai desplegament acreditat.

Aquest directori conté la documentació vigent d'auditoria contrastada estàticament, no una certificació de producció. Les fonts històriques es conserven sota documentacio-pendent-validacio/.

1. [01 · Fitxa funcional, inventari, 4 estats, traçabilitat i decisions](01-fitxa-inventari-tracabilitat.md)
2. [02 · UML ACTUAL_DESENVOLUPAT i FINAL per pantalla, acció i flux](02-uml-actual-final.md)
3. [03 · Matriu de proves, riscos, CI, PR i acceptació](03-proves-i-riscos.md)
4. [04 · Cursa DS_ORDER, proves regressió, conciliació PRs i gates](04-carrera-ds-order-2026-10-09.md)
5. [05 · Evidència real: 9/9 proves PHP simulades executades](05-evidencia-execucio-php-simulat-2026-10-09.md)

**Revisions pendents abans d'entrega:** fer probes de concurrència MySQL i E2E per canal; confirmar identitats/autorització de les pantalles; reconciliar #227, #240, #211, #267 i verificar paritat preproducció/producció. **Aquesta afirmació s'aplica únicament a PR #286**: no va modificar codi. **PR #293 sí modifica** `sif/src/Service/RedsysPaymentIntentService.php` i fitxers de proves a `sif/tests/`; no toca `original/`, `codi-drive/` ni els adaptadors `web/`. Les modificacions continuen en branca, sense merge ni desplegament acreditat.

**Límit funcional:** UC-063 registra o reutilitza una intenció prèvia al TPV; NO registra cobrament/factura. El procés asíncron és responsabilitat d'UC-003 i UC relacionades.

## Complement posterior a PR #286

La [PR #293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293) conté la correcció de concurrència, dues proves d'integració MySQL encara no executades, **nou proves unitàries simulades EXECUTADES: 9 PASS, 0 FAIL** amb el runner sense MySQL. La còpia local conté nou fitxers PHP amb Git blob SHA verificats, tots amb `php -l` PASS. [Evidència completa](05-evidencia-execucio-php-simulat-2026-10-09.md). La validació MySQL i E2E continua pendent.

L'auditoria principal reflecteix l'estat de `main` abans d'aquesta extensió; el complement distingeix el codi de la nova branca i les nou proves unitàries **executades amb PDO simulat**, sense confondre-les amb la suite d'integració MySQL pendent.
