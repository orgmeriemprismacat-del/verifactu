# DEC-UC017-IDEMPOTENCIA-INTEGRACIO-2026-11-28-01 — Integració selectiva de la idempotència de REGAL

**Estat:** ACORDADA per a la integració de codi de #2021, subjecta a la revisió satisfactòria. **Data:** 28/11/2026.
**Aprovació:** la responsable respon «doncs fes» a la proposta de reconciliar #2021 amb main, validar el codi disponible, integrar-lo si la revisió és satisfactòria i conservar QA d'entorn a #1916.
**Abast:** UC-017 compra de regal; complementa DEC-UC017-UC018-REPRESA-2026-11-23-01 únicament per aquesta integració. No autoritza cap desplegament, migració, flag, canvi fiscal, conciliació bancària real ni tancament global UC.

## Motiu, alternatives i contracte
- #2021 tenia 3 commits propis i 52 de deriva; #1962 i #2009 ja fusionades. No descartar la correcció d'identitat del rebut; no recuperar la versió de floats anterior a #1962 ni fusionar branques històriques en bloc.
- Es manté 1 compra → 1 factura, 1 CHARGE, 1 dret GIFT. La clau de factura/dret es vincula a regal.ID; la del cobrament a DS_ORDER. El worker exigeix intenció REGAL autoritativa, origen exacte i snapshot congelat; no reassigna un rebut validat a un altre regal.
- Es preserva la via manual històrica sense intenció només amb cutover OFF; no és prova d'identitat del regal ni un nou circuit autoritzat. Cal conciliació històrica abans d'utilitzar-la. Un segon cobrament bancari real requereix revisió, no un altre dret ni ignorar els fons.

## Evidència
- Base main e948a7e9bdaa6c96a210c481e9b438310822208f; merge de reconciliació 9a2bafc86525201ee7c34fb207dc009b0b3d182c, 4 ahead / 0 behind. Diff de codi/proves: exactament tres fitxers; dos fitxers de proves no havien canviat a main.
- Blob reconciliat RedsysGiftInvoiceService.php: 9dadbbde81a3fa21de7ab6ad06251b238ecc0b9f; DecimalAmount.php: 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9; SifException.php: 666b776e462322f5112b52908a178e9a026cc979. Git hash-object de les còpies locals concordant.
- PHP 8.4.24: lint del servei PASS; 23/23 comprovacions natives dels mètodes reals boundSnapshot/amount amb doble del repositori d'intencions i PDO sense connexió. Cobreixen origen, comanda, IDPAG, snapshot, codi i regal diferents, intent absent, recuperació amb cutover OFF/ON, imports exactes i invàlids. No són proves del repositori SQL ni E2E.
- Les noves regressions MySQL de #2021 (segona ordre, recuperació postcommit, snapshot alterat) estan escrites, NO EXECUTADES. Runtime local sense pdo_mysql; Actions anterior reporta failure sense passos/logs. Pendent validar índexs, concurrència real, cues, recuperació, outbox, Redsys TEST i entorn.
- Seguiment: #2021, #1916, #1135. **NO-GO operatiu**; integració de codi no equival a validació física.
