> **CONTROL DE VIGÈNCIA (14/10/2026) — SUPERADA PER [Matriu canònica P1 WEB–PAY–SIF](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md)** quant a «no implementat fora del curs» i als estats de les PR. Ara hi ha confirmacions PACK/GRUP/REGAL a main (#756/#777/#788); continuen flags OFF i cobertura incompleta de multi-receptors, TALLER i legacy. El cos original queda intacte com a auditoria històrica del 12/10.

# UC-014 / transversal PAY — aplicació de la confirmació fiscal als altres canals

**Data:** 12/10/2026. **Decisió:** DEC-PAY-BILLING-CONFIRM-2026-10-12-01 (documentada a #713).  
**Estat:** auditoria de punts d'entrada del `main` contrastat, **NO IMPLEMENTAT** fora del curs SIF de #743. Sense tests E2E ni desplegament. No substituir decisions fiscals aprovades.

## Regla transversal aprovada

Pàgina de pagament → pantalla que mostra/edita **les dades exactes de la futura factura** → confirmació persistida i vinculada al snapshot de cobrament/intenció → executar pagament. Un POST directe a Redsys no pot evitar la confirmació. El pagador declarat segons el canal es conserva **separat** del destinatari fiscal.

## Inventari físic revisat

| Canal | Preparació actual | Criteri d'implementació que falta |
| --- | --- | --- |
| Curs UC-014 | `web/PagamentCursAutomatic.php` → `/efectPagAuto/`; `sif/public/api/redsys/course-intent.php` | #743 afegeix confirmació en modalitat SIF `1/1`; manca executar PHP/DB/Redsys. La via legacy `0/0` segueix sense el pas. |
| PACK UC-015 | `web/PagamentGrupAutomatic.php` → `/efectPagGrupsAuto/`; `web/pagina_efectuar_pagament_grup_automatic.php` passa `PackPaymentGate` i `SifPaymentIntentClient` | Cal congelar **tots els destinataris facturables** i inscripcions cobertes, validant coherència amb `LegacyPackInvoicePayloadBuilder::consistentBilling`; no permetre un destinatari únic inventat si hi ha cobertures separades. Persistència abans d'intent i conciliació de replay. |
| GRUP | Mateix `/efectPagGrupsAuto/`; quan està habilitat entra a `SifRedsysGroupIntentClient` i `RedsysGroupPaymentIntentService` | Confirmar el destinatari fiscal de l'operació (actualment `LegacyGroupInvoicePayloadBuilder` el deriva del responsable de grup) **abans** del client intern, preservant responsables, participacions, cobrament fraccionat i assignacions. No canviar pagador per destinatari. |
| REGAL UC-017 | `web/PagamentRegalAutomatic.php`: URL `SIF_GIFT_CHECKOUT_URL` en fase SIF i handler propi `/regal/efectuarPagament/` de compatibilitat | Integrar confirmació al client/intent del regal i vincular el destinatari fiscal del comprador al snapshot fiscal, amb versió/expiració i protecció replay; no enviar només formulari visual. |
| TALLER | `web/PagamentTallerAutomatic.php` → `/tallers/efectuarPagament/`; `web/pagina_efectuar_pagament_taller_automatic.php` conserva dades procedents del POST i callback antic | Abans d'afegir una pantalla, migrar la creació d'intent i el callback al circuit SIF autoritatiu. Fer editable la factura en un flux legacy no elimina la confiança en imports i identitats del navegador. |
| Transferència manual | Via intranet/registre de transferències | **Sense pàgina intermèdia online**: validar dades operatives del registre de transferència i preservar-ne origen; no imposar-la com a pas per al personal intern. |

## Invariants obligatoris per tancar #713

1. Confirmació visible i editable per cada nova operació PAY, amb dades servides des de fonts autoritatives i correccions persistides.
2. Token/CSRF, same-origin, caducitat i comparació server-side d'identitat, import, inscripcions afectades, destinatari(s) fiscal(s), i pagador declarat.
3. Cap intenció `DS_ORDER`, pagament, factura ni enviament AEAT creat només per obrir o confirmar la pantalla.
4. Si ja existeix intenció congelada, només replay compatible. Canvi material exigeix nova confirmació i conciliació; no reescriure la instantània ni alterar factures emeses.
5. SIF, workers, factura, PDF i AEAT utilitzen **el mateix snapshot fiscal**. Tot cobrament compartit preserva l'ordre d'inscripció aprovat a #713 i no reparteix per ordre Redsys.
6. Proves per canal: modificació de dades, salt directe del pas, duplicats/doble clic, caducitat, REVIEW, import canviat, callback tardà, factura prèvia i cobrament fraccionat; evidència en DEV/PRE quan la infraestructura FTP i BDs siguin completes.

**Decisió d'execució:** no activar ni declarar completada la pantalla transversal amb una implementació de curs només. No desplegar el codi a PRE/PROD sense les proves ni modificar les dades d'una factura ja emesa. Aquesta auditoria és un inventari de treball, no una decisió fiscal nova.
