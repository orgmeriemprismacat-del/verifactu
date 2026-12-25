# DEC-INTRA-FAC001-GESTIO-2026-12-25-01 — Font històrica de l'analitzador TPV

**Data:** 25/12/2026. **Aprovació expressa de Meriem:** «corregeix la connexió de l'analitzador TPV perquè utilitzi ConnexioGestio i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag».

**Motiu:** la responsable ha confirmat que `factures` resideix a `gestio_dev`, amb id (int), tipus (varchar(1)), data_pagament (datetime), num_comanda (int), cif (varchar(9)) i import (decimal(12,2)). La connexió privativa WEB de #2251 obria `web_dev`, on no correspon cercar aquest històric. Les nou taules SIF i quatre columnes de Redsys requerides han estat informades presents; el contracte físic canònic de conciliació no queda certificat amb aquesta comprovació.

**Abast:** FAC-001, ruta `/facturacio/analitzador-tpv/`, acció ANALYZE. L'AJAX obre/tanca el lector existent `ConnexioGestio`; el lector TPV exigeix aquest tipus i només executa SELECT preparats; les etiquetes indiquen GESTIÓ històrica. Es mantenen exactament les classificacions, camps de contracte JSON, límit 5.000, ACL/CSRF i gate de RECONCILE; cap canvi a la sessió WEB, resta de connectors, escriptors fiscals, SIF, migracions, flags ni dades.

**Alternatives descartades:** copiar `factures` a WEB, canviar globalment `ConnexioWeb` o introduir fallback/consulta inter-BD. L'error de connexió continua tancat, no es presenta com a absència de coincidències.

## Runtime DEV (INTRANET)
Conservar les credencials existents si ja hi són; el grup complet autoritzat pel carregador és:
```ini
SIF_LEGACY_HISTORY_DB_DSN="mysql:host=<host-gestio-dev>;dbname=gestio_dev;charset=utf8mb4"
SIF_LEGACY_HISTORY_DB_USER="<compte-de-lectura>"
SIF_LEGACY_HISTORY_DB_PASSWORD="<secret-privat>"
```
El compte necessita SELECT sobre `gestio_dev.factures`, no escriptura. No confondre aquest grup amb `SIF_LEGACY_DB_*`, ni modificar la ruta SIF signada. Cap migració específica nova. No activar ni modificar flags en aquesta intervenció.

**Traçabilitat:** [FAC-001](../03-inventaris/inventari-funcional-intranet.md), [#2251](https://github.com/orgmeriemprismacat-del/verifactu/pull/2251), [#1575](https://github.com/orgmeriemprismacat-del/verifactu/issues/1575), `intranet/tests/tpv-analyzer-shell.test.cjs`. Node regressió estàtica i JS simulada PASS; PHP nadiu, HTTP autenticat, MySQL i CSV Redsys real pendents. Integració autoritzada; no desplegament ni qualificació operativa.
