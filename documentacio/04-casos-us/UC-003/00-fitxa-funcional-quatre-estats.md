# UC-003 — Fitxa funcional contrastada i quatre estats

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-003.** Recepció de notificació, execució del worker i resultat econòmic són etapes diferents. Un callback rebut no acredita una factura ni una projecció acadèmica completades.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

**Data / baseline:** 09-10-2026 / `main eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. **Estat:** auditoria parcial contrastada; **NO ENTREGABLE** funcionalment fins integrar el hardening, validar MySQL/CI i preproducció. No confondre fitxer versionat, prova escrita ni fusió amb desplegament.

## 1. Identitat, actors, permisos i frontera

**Objectiu:** transformar una notificació Redsys autenticada en un cobrament vinculat a una factura SIF, amb correlació `DS_ORDER` → intenció → notificació → cua → factura/pagament, sense doble emissió ni mutació fiscal en HTTP.

**Actors:** Redsys (POST servidor a servidor), receptor HTTP SIF, worker CLI amb identitat pròpia, serveis d'intenció, emissors fiscals, sincronitzadors del llegat i personal que revisa incidències. L'usuari/alumne navega pel checkout/retorn però el retorn al navegador **no** és prova de cobrament. Autenticació del callback per signatura i `merchant_code`; autorització operativa del worker per entorn/configuració i propietat de claim. La CSRF pròpia de formularis de sessió no substitueix ni s'aplica com a mecanisme d'autenticació d'una notificació servidor-servidor; no implica relaxar mesures al checkout.

**Dependències UC:** UC-063 (crear intenció), UC-014/015/016/017/019 (canals/variants), UC-001 (factura SIF), UC-002 (registre de cobrament), UC-004 (factura anterior al pagament), UC-051 (anomalia de callback), UC-052 (operació de cua), UC-081 (incidències), UC-111 (benefici condicionat a pagament segons context). Canvis als serveis compartits requereixen regressió transversal.

## 2. Precondicions i entrada

Una intenció `redsys_payment_intent` existent i identificable per `DS_ORDER` (UNIQUE) ha de conservar import esperat, moneda, terminal, tipus/origen i `SNAPSHOT_JSON` immutable o congelat segons la política d'intencions. El callback ha de dur els camps signats; les claus de comerciant provenen de configuració del runtime SIF, no del navegador. Requereix migracions de `redsys_payment_intent`, `redsys_notifications`, `redsys_callback_queue` i les taules fiscals/cobraments corresponents.

`sif/public/api/redsys/callback.php` L15–36 crea el validador, descodifica/verifica `$_POST` i crida `receiveCallback(..., true)`; `RedsysCallbackService` L21–92 correlaciona intenció, comprova coherència d'import/moneda/terminal, registra notificació i crea job només per resposta `VALIDATED`. Un codi denegat és `ERROR` i no s'encua. Es retorna confirmació de recepció, **no** un comprovant fiscal.

## 3. Flux i postcondicions

1. Checkout (UC-063 i variant comercial) genera intenció i `DS_ORDER` amb import i facturació autorizats pel servidor.
2. Redsys envia el callback. `RedsysSignatureValidator::decodeAndVerify` valida signatura i configuració. Sense validació correcta: no es registra un cobrament.
3. `RedsysCallbackService::receiveAuthorizedCallback` obre transacció, bloqueja l'intent per `DS_ORDER`, comprova import/moneda/terminal, registra notificació i encua si validat; deduplicació a `RedsysNotificationRepository::recordReceived` i restricció UNIQUE per notificació a la cua.
4. Worker CLI fa `recoverStaleLocks` i `claimNext` (SELECT ... FOR UPDATE), delega a `RedsysCallbackDispatcher` per `SOURCE_TYPE`/`SNAPSHOT_JSON`: CURS, PACK, GRUP, REGAL, USOC_ALUMNE segons handlers configurats.
5. Els handlers relacionen cobrament i factura mitjançant serveis SIF; un origen amb factura UC-004 prèvia ha de reutilitzar-la quan la cobertura sigui inequívoca, no emetre una segona.
6. **Objectiu FINAL, no realitat de main:** només marcar `PROCESSED` amb resultat `ok=true` i `uuid_factura` + `uuid_payment` no buits; claim del worker protegit per identitat + generació (`LOCKED_BY` i `ATTEMPTS`). Errors transitoris → `RETRY` amb backoff; funcionals/definitius → `INCIDENT` amb evidència redaccionada i sense atribuir l'incident a un worker que ha perdut el claim.
7. Postcondició de negoci: factura/pagament únics, associació d'orígens i traça `DS_ORDER`→`UUID_JOB`→`UUID_FACTURA`→`UUID_PAYMENT`, sincronització llegat/outbox només després dels efectes canònics confirmats.

## 4. Alternatives i excepcions

- Callback idèntic: notificació reutilitzada, sense cobrament duplicat (verificar conjunt complet de camps signats).
- `DS_ORDER` inexistent, signatura/merchant_code invàlid o divergència d'import, moneda, terminal: error segur, sense emissió.
- Redsys denega pagament: registre `ERROR` sense job validat.
- Intent concurrent: claim serialitzat a nivell de BD; job recuperat després d'un lock caducat no pot ser finalitzat per l'anterior propietari.
- Resultat processador incomplet, absència de cobertura UC-004, sobrepagament o origen ambigu: FAIL-CLOSED; no considerar `PROCESSED`.
- Fallada de BD o sincronització: retry/incident segons contracte, amb deduplicació i auditoria; no confirmar desplegament sense evidència.

## 5. Comparació dels quatre estats

| Àmbit | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT (Git) | FINAL |
|---|---|---|---|---|
| Checkout CURS | `original/web/pagina_efectuar_pagament_automatic.php`: merchant URL al callback llegat, dades en query (L112–133) | **NO VERIFICAT** | `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php`, cutover i intenció SIF amb gates (L8–75, L223–295); no implica desplegament | Intenció SIF i callback SIF amb finestres de tall controlades |
| Callback CURS | `original/web/realitzaPagamentAutomatic.php` modifica factura/`inscripcions` al mateix callback (L240–280), secret hardcoded (L46: NO reproduir) | **NO VERIFICAT** | `sif/public/api/redsys/callback.php` + servei + repositoris a main; còpia llegat sota `codi-drive/` | Callback curt, signat, idempotent, sense mutació fiscal HTTP |
| Worker i cua | Sense prova de cua SIF a ORIGINAL revisat; no inferir inexistència global | **NO VERIFICAT** | main implementa claim, retry, incident i processador; #211 introdueix comprovació de resultat; #267 fencing per claim/attempt | Fencing íntegre i resultats terminals complets |
| Factura preexistent | mutació directa llegat | **NO VERIFICAT** | Reutilització UC-004 desenvolupada a #211, no integrada a main | Guard transaccional i una sola factura per origen compatible |
| Documents i UI | `original/web/js1619773569/mostrarEfectuarPagamentAutomatic.js` | **NO VERIFICAT** | asset de `codi-drive/web-actual/` té SHA idèntic a original; nova proposta d'asset JS a #211 | Moure només divergències demostrades a `web/`; assets pay amb desplegament separat |
| Operació/CI | No demostrable | **NO VERIFICAT** | #211 conté workflow i runbook però està en conflicte; runner sense passos en evidència 08/10 | CI real executada + preproducció + rollback/observabilitat |

## 6. Troballes P0 i seguretat

**P0-003-01 — MAIN accepta `PROCESSED` incomplet:** `sif/src/Service/RedsysCallbackWorker.php` L29–32 no valida `ok/uuid_factura/uuid_payment`. `RedsysCallbackQueueRepository.php` L98–122 persisteix els UUID opcionals. #211 sí incorpora `assertCompletedResult` (L127–145); #267 no l'incorpora. Cal combinar els dos contractes amb proves.

**P0-003-02 — MAIN no protegeix el claim a les transicions finals:** `RedsysCallbackQueueRepository.php` L98–155 fa UPDATE per `ID + STATUS` però sense `LOCKED_BY` ni generació; després de `recoverStaleLocks` L157–170, un worker anterior podria competir amb el nou. #267 inclou `LOCKED_BY + ATTEMPTS`; #211 inclou `LOCKED_BY`. Cal privilegiar el fencing més fort després de provar-lo amb l'assertion de resultat complet.

**P0-003-03 — Credencial històrica al repositori:** `original/web/realitzaPagamentAutomatic.php` L46 conté material de clau de merchant en codi llegat. **No es reprodueix el secret ni es modifica `original/`.** Cal tractar-lo com exposat i verificar rotació/revocació del valor si encara és vàlid; guardar-ne l'evidència en canal restringit, no a Git.

**P0-003-04 — Inseguretat de fusió:** #211/#209/#156 marquen conflicte respecte de main i #267 comparteix fitxers; no fusionar sencers. Altres bloquejos: validació del ledger/cobertura multiorigen, variacions PACK/GRUP/USOC, prova DB real i evidència de desplegament.

**Atribució rigorosa:** `main` i les branques Git són DESENVOLUPAT, mai per defecte ACTUAL PRODUCCIÓ. Aquest document és **DOCUMENTAT i CONTRASTAT ESTÀTICAMENT**; cap prova nova executada, ni desplegament.
