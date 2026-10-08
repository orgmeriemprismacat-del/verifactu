# UC-014 — Tancament d'auditoria i implementació

> **Estat revalidat 08/10/2026:** aquest tancament queda temporalment reobert. El nucli SIF no es considera regressat, però la [reauditoria 08/10](uc-014-auditoria-tracabilitat-2026-10-08.md) ha detectat i corregit a branca P1 de token/checkout/cutover/gateway; cal gate efectiu i verd abans de restaurar `AUDIT_CLOSED`.

**Data:** 02/10/2026  
**Cas:** UC-014 · Comprar curs normal per Redsys  
**Estat històric a 02/10/2026:** **AUDITORIA TANCADA · IMPLEMENTACIÓ TANCADA · ACCEPTACIÓ OPERATIVA PENDENT**. **Estat vigent:** substituït per la reauditoria 08/10 i el PR #227 en draft.

## 1. Abast que es va considerar tancat el 02/10

En el tall del 02/10 es van considerar tancats dins el repositori: fitxa funcional reconciliada; inventari PHP/JS ACTUAL, pont candidat i SIF; classes, seqüències i activitats ACTUAL/FINAL; intenció Redsys server-authoritative; validació criptogràfica i de merchant/order/import/divisa/terminal/resposta; cua/worker; factura i cobrament SIF; `EXTERNAL_ALLOCATION` per inscripció; sincronització llegada; retorn navegador read-only; productor d'outbox; hardening del fallback; cutover en dues fases; proves unitàries, integration/boundary i E2E simulat.

## 2. Evidència

El paquet de l'auditoria anterior va quedar verd als heads documentats al PR #105. L'atribució per inscripció va quedar integrada al PR #95 amb **841 proves SIF passades i 0 fallades** i els workflows documentats. Aquest tancament reconcilia el paquet amb el `main` vigent del 02/10/2026 i preserva els canvis posteriors d'altres UC en fitxers compartits.

## 3. Acceptació operativa que restava separada el 02/10

No són gaps de programació del UC-014: executar una compra real Redsys de preproducció; conservar evidència del `DS_ORDER` i UUIDs; rotar/configurar secrets a l'entorn objectiu; executar drenatge/cutover productiu; acreditar transport UC-058 si el rollout exigeix correu efectiu. Si una prova real falla per una regressió reproduïble del codi, el cas es reobre amb aquella incidència concreta.

## 4. Resultat històric del 02/10

En aquell tall no es considerava pendent cap fitxa, diagrama, inventari, traçabilitat, boundary o implementació pròpia de l’UC-014. **Aquesta conclusió ja no és l’estat vigent.** La reauditoria del 08/10 va reobrir el cas per hardening de frontera; el PR #227 continua en draft i no es pot restaurar `AUDIT_CLOSED` fins a una execució efectiva i verda del gate UC-014.


## 5. Reconciliació neta CI 04/10/2026

El tancament del PR #118 es manté vigent. El PR #119 es conserva com a evidència diagnòstica, però la seva branca va quedar divergent i **no s'ha de fusionar**. El PR #149 ha integrat al `main` la correcció canònica del vector `payload_hash` Redsys i els boundaries PACK que mantenien la suite compartida en vermell.

El PR #153 és la continuació neta d'UC-014 sobre `main@2bd2a751832fc3f767b1e250b955922145a5577a`: afegeix un runner/workflow selectiu UC-014 i elimina el warning d'interpolació de `$fractional` al boundary llegat.

Evidència històrica del gate específic: **125 passed / 0 failed**.

Vegeu [Reconciliació neta CI UC-014 — 04/10](uc-014-reconciliacio-ci-main-2026-10-04.md).

Aquest era l'estat del 02/10. Des del 08/10 queda **SUPERSEDIT** per la reauditoria de frontera: nucli SIF implementat, hardening P1 al PR #227 i reexecució efectiva del gate encara pendent.
