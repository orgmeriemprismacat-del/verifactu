# DEC-INTRA-FAC044-MULTI-FISCAL-PRIOR-SCOPE-2026-12-27-01

Data: 27/12/2026. Sol·licitud de Meriem: acabar la implementació de Gestió de devolucions, especialment l'atribució amb múltiples factures i traspassos previs, el circuit REGAL i l'emissió fiscal multiàmbit UC-071; integrar a main, mode transitori, cap flag activat. Continuació de #2394.

**Estat: IMPLEMENTACIÓ PARCIAL.** No modifica cap criteri fiscal ni amplia permisos. No equival a verificació funcional ni desplegament.

## UC-071: handoff fiscal multiàmbit

- El contracte privat `UC071_MULTI_FISCAL_HANDOFF_V1` identifica tots els originals amb la seva rectificativa UC074/005 i classificació acreditada, i totes les F1 de destí amb import exacte. Els parells origen/destí deriven dels lots de l'aprovació durable; el preu compta cada destí una sola vegada.
- Només F1 ordinàries dedicades, mateix receptor, rectificació íntegra per diferències, relacions originals completes, documents terminals congelats. No es pressuposen documents omesos ni imports sobrants; les factures especialistes o els documents sense lot queden en revisió.
- El propietari transitori torna a llegir la prova sota transacció; conserva l'ancoratge `course_change_fiscal_effect` i registra tots els documents en la nova taula filla SIF `course_change_fiscal_effect_document`, amb empremta canònica, integritat referencial i exclusió de reutilització del mateix rol. El propietari definitiu respecta les reserves existents si la migració ja està instal·lada. La relectura i la recuperació comproven el mateix conjunt i cada parell de factures.
- Alternativa descartada: limitar-se a guardar una rectificativa i una F1 de destí o inferir parells per import. La migració additiva no s'aplica en aquesta PR.
- **Pendent:** productor autoritzat que emeti les noves factures/rectificatives mitjançant els propietaris fiscals natius amb confirmació i recuperació durable. Aquest handoff consumeix documents efectivament emesos: no els crea ni obvia les autoritzacions. No canvia la regla fiscal existent.

## FAC-044: cobrament en custòdia amb factures i traspassos previs

- Es conserva el CHARGE original; una única assignació al destí UC004 acreditat pel snapshot del rebut. Es permeten diverses F1 dedicades de la mateixa matrícula i titular quan totes les altres estan íntegrament pagades, la suma coincideix amb el contracte i el saldo fiscal de destí cobreix el rebut.
- Es comproven físicament factures, snapshots, titular, originals CHARGE, assignacions, lots, reserves, procedència, retorn de traspassos i saldo disponible. Es reutilitza el graf històric natiu quan els traspassos són íntegrament acreditats, no tenen àmbit fiscal propi i el saldo anterior torna a la matrícula original. Cap cobrament extern nou, reassignació de factura anterior ni projecció manual.
- Empremta canònica del conjunt anterior, comprovada després de l'escriptura i en la recuperació causal PREPARE/ACK WEB. Es mantenen els controls transitoris anteriors i el propietari de pagaments original.
- Alternativa descartada: calcular cobertura únicament amb el camp WEB PAGAMENT, sumar totes les F1 sense distingir deute o deduir lots de l'IDPAG.
- Pendent: grafs amb saldo net extern, diferents titulars, rectificatives, crèdits i devolucions en l'àmbit multi-F1, o consums sense procedència acreditable; mantenir revisió i no inferir atribució.

## REGAL

Es conserva el circuit integrat anterior de preautorització íntegra i liquidacions parcials amb dret reservat. Queda pendent la devolució comercial d'una part amb la resta del dret bescanviable i la variant consumida: cal compatibilitzar el valor nominal immutable del dret, el saldo monetari disponible, el bescanvi WEB/SIF i la rectificació parcial nativa. No s'ha alterat el dret ni el seu propietari en aquest increment.

## Proves i operació

- PASS PHP WASM: proves noves de handoff multiàmbit, saldo multi-F1 i graf de traspassos tancat; regressions handoff anterior, disposicions FAC044, principal REGAL i preautorització REGAL.
- Sense proves reals MySQL 8, HTTP, concurrència, TPV, AEAT ni desplegament. Migració només versionada; no hi ha efectes a DEV/PRE/PROD, ni activació de flags. NO GO operatiu.
