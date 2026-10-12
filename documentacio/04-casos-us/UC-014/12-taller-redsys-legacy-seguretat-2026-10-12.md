# TALLER — enduriment mínim del bridge Redsys legacy i bloqueig de GO (12/10/2026)

**Relació funcional:** DEC-PAY-BILLING-CONFIRM-2026-10-12-01 (aprovat i registrat a `main`), #713 (documental), #743 (implementació parcial només CURS SIF). **No es canvia la decisió aprovada.**

## Troballa al fitxer antic

La pantalla `web/pagina_efectuar_pagament_taller_automatic.php` — canal TALLER — contenia:
- clau d'operació Redsys i codi de comerç literals al repositori;
- contingut de diversos camps `$_POST` injectat directament al HTML;
- destí Redsys literal en lloc de configuració privada i comparació de host;
- callback legacy amb identificadors personals i import en la query, sense encapsulació fiscal SIF;
- import de pagament acceptat des del navegador i ordre generat per temps, sense el contracte canònic de cobertura, idempotència, confirmació fiscal ni snapshot immutable.

Aquestes troballes són de **seguretat i arquitectura del codi**, sense prova que el fitxer concret s'estigui executant al hosting de producció.

## Correcció limitada preparada en branca

- Secrets/merchant/terminal via `REDSYS_MERCHANT_KEY`, `REDSYS_MERCHANT_CODE`, `REDSYS_TERMINAL` (no valors versionats).
- `REDSYS_GATEWAY_URL` exacte de la llista Redsys real/sandbox i comprovació obligatòria `SIF_REDSYS_EXPECTED_GATEWAY_HOST`; absència de configuració implica error, no suposicions.
- HTML: escapat de tots els punts de presentació directament provinents del POST, inclosos atributs; headers `no-store`, `no-referrer`, `noindex`, mètode POST obligatori.
- Query legacy: `rawurlencode` per impedir que un valor alteri paràmetres. **La PII continua viatjant en la URL legacy**: el canvi NO resol la privadesa fins substituir el callback.
- Prova estàtica nova `web/tests/uc014_taller_legacy_hardening_test.cjs` comprova els guards; no acredita cap processament econòmic.

## Bloquejos de seguretat i funcionals que NO s'han resolt

1. **Rotar/revocar fora de GitHub les credencials Redsys antigues que estiguin o hagin estat incrustades a l'històric.** Eliminar literals en un commit **no** revoca secrets ja exposats a Git. Fer servir gestor privat/INI del hosting; no enganxar claus al xat, Trello ni PR.
2. El callback `realitzaPagamentTallerAutomatic.php` encara rep dades identificatives per query i encara no aplica el circuit SIF signat, workers, conciliació, idempotència, fraccionament i destinatari fiscal confirmat.
3. Abans de cobrar, s'han de carregar import/inscripció/dades fiscals des de font autoritativa al servidor i preservar `DS_ORDER` amb unicitat/confirmació. Aquesta PR **no** impedeix manipulació econòmica d'un POST al circuit legacy.
4. Cal afegir a TALLER el pas exacte: pàgina de pagament → **confirmar dades de facturació** (editable + guard server-side) → Redsys. Confirmació no és cobrament ni factura.
5. Revalidació integral del PDF/QR i AEAT, callbacks normals/tardans, `REVIEW`, intents duplicats, errors i rollback en DEV quan existeixi infraestructura.

**Estat:** correcció tècnica parcial en branca, tests estàtics disponibles, **cap test PHP/MySQL/Redsys de servidor acreditat, cap desplegament**. NO-GO per activació/preproducció/producció fins a migració fiscal del TALLER i revocació confirmada de les credencials històriques.

**Accés operatiu:** la responsable només té FTP al hosting; no pressuposem shell/Bash. La publicació s'ha de planificar sobre la release completa i amb secrets privats, un cop certificat el flux.
