# DEC-PAY-PACK-INFO-MAIN-2026-11-15-01 — Integració del fix de visualització PACK a main

- **Data d'aprovació:** 15/11/2026.
- **Responsable:** responsable del projecte PrisMa.
- **Origen verificable:** sol·licitud expressa «integra» en el fil de revisió de la PR #1810.
- **Estat de decisió:** ACORDADA.
- **Abast d'autorització:** fusionar la PR #1810 a `main` amb els seus dos fitxers de visualització WEB, les dues còpies privades PAY, els hashes reconciliats del manifest, la prova source-only i el runbook. Preservar la resta dels hashes actuals de `main`.

## Motiu i alternativa

La confirmació i el pagament de PACK utilitzen `PagamentGrupAutomatic`, que instanciava `EdicioPack` i cridava `Info::__construct()` encara que el checkout només necessita metadades ja disponibles a `Curs`. `Info.php` conté usos de `mysqli_stmt::num_rows()`, que poden interrompre el renderitzat. La correcció elimina aquesta càrrega només del camí de visualització PACK i aprofita `Curs::obtenirTitol()`, sense reescriure l'objecte `Info` editorial ni tocar altres usos.

No s'opta per modificar globalment `Info.php` ni per alterar l'autenticació, l'import o el flux bancari perquè ampliarien innecessàriament l'abast i el risc.

## Condicions i límits

- **MERGE a `main`:** autoritzat per preparar el desplegament selectiu DEV.
- **FTP, secrets, flags, Redsys, factura, workers, AEAT, PRE i PROD:** no autoritzats per aquesta decisió.
- **No repetir cobraments amb estat incert:** conciliar abans el ledger SIF, els intents i les notificacions Redsys signades.
- **Qualitat:** les comprovacions estàtiques de mirall/hash i els guards de codi han passat; els checks GitHub Actions no han executat suites reals i no es consideren PASS. Lint PHP natiu, MySQL8, HTTP, Redsys TEST i validació de l'host pendents.
- **Dependència separada:** PR #1794 de diagnòstic de confirmació; no es fusiona implícitament.

## Traçabilitat i estat

`DEC-PAY-PACK-INFO-MAIN-2026-11-15-01 → UC-015 → PR #1810 → web/app/{PagamentGrupAutomatic,EdicioPack}.php → sif/private/checkout-release → manifest → sif/tests/run-pay-pack-info-render-no-db.php`.

**Documentat:** sí. **Implementat en branca:** sí. **Provat:** comprovacions estàtiques de font, paritat i hash. **Verificat al hosting:** no. **Desplegat:** no. **Integració a main:** autoritzada, efectiva només després de verificar la resposta de fusió de GitHub.

## Seguiment tècnic del 16/11/2026 — getter tolerant a `Info` nul

La traça posterior `PAY_GROUP_VIEW_1501 stage=VIEW_RENDER site=EdicioPack.php
line=121 class=Error` exposa un accessor antic que depèn de `Info` quan
el checkout PACK ja no l'inicialitza. La correcció **no introdueix una
regla funcional nova**: fa servir el títol de `Curs` ja disponible
només en absència d'`Info`; manté el comportament editorial original
quan `Info` està carregat, sense SQL ni modificació econòmica.

Fitxers `web/app/EdicioPack.php` i
`sif/private/checkout-release/EdicioPack.php` sincronitzats;
manifest i prova PHP nativa `sif/tests/run-pay-pack-info-render-no-db.php`
actualitzats. El canvi preserva el límit de la decisió aprovada:
no s'afegeix la crida a `setInfo()`, ni s'alteren imports, tokens,
Redsys, SIF, factures, AEAT o altres pàgines editorials.

La hipòtesi d'una còpia PAY antiga/OPcache és plausible, però
**no està acreditada** fins a comprovació per FTP i GET real.
