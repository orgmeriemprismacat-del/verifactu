# UC-023 · No confirmar fiscalment operacions que el SIF no pot emetre

**24/10/2026 · consolidació de contracte entre productor i consumidor fiscal.**

La proposta de receptor fiscal `Uc023FiscalApprovalProposal::fromServerSources` ja llegia `CURS_PAYMENT`, el curs WEB, el destinatari INTRANET i la classificació E1. Però encara podia aprovar un fingerprint persistent quan la mateixa operació no tenia `PRICE_SNAPSHOT_JSON` o `TAX_SNAPSHOT_JSON` **suficients per a l'emissor atòmic**: imports de contracte (base/descompte/net), components de descompte aprovats o classificació temporal `fiscal_timing=ON_RECEIPT` i `fiscal_classification=ADVANCE|POST_SERVICE`.

## Correcció

**Abans de retornar cap fingerprint PREVIEW**, el productor crida la política **pura existent** `Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation()`, amb el mateix `commercial_operation`, proposta fiscal, matrícula/IDPAG i import. La política rebutja imports comercials sense font, descomptes sense components, altres monedes, receipt inadequat i taxes/temps fiscals desconeguts; cap decisió s'infereix de dades del navegador o del curs.

Aquesta és **la mateixa política fiscal i monetària** que s'utilitza abans del despatx final de #1274. No es crea un segon validador comercial o una nova norma E1; només se n'avança el control al moment de PREVIEW. Sense dades SIF congelades suficients no es pot crear `uc023_fiscal_approval` i l'operació va a revisió en lloc de guardar una confirmació impossible de consumir.

`run-uc023-first-manual-settlement-release-fence-no-db.php` incorpora un marcador de composició per aquesta barrera, sense augmentar el recompte de suites acceptades. El test pur `run-uc023-first-manual-settlement-dispatch-pure.php` ja versiona exemples de timing desconegut i descompte sense components. **Ni un ni l'altre s'han executat en aquesta integració.**

## Límits de la implementació conjunta

**Segueix pendent verificar el productor real d'operacions SIF** que ha d'omplir de manera immutable `contract_gross`, `contract_discount`, `discount_components`, `fiscal_timing` i `fiscal_classification` amb aprovació fiscal. No migrar ni reescriure silenciosament operacions històriques: registrar-les en incidència si no tenen font qualificada. El `SAVE_SEND` d'Intranet és independent.

Totes les rutes 503, GET monetaris 410 i flags OFF es preserven. Cap MySQL8/HTTP/SMTP/AEAT/FTP/DDL aplicada, pagament/F1 real, ni proves completes executades; acceptació conjunta ajornada #1239 i classificació fiscal de casos especials PENDENT VALIDACIÓ FISCAL.
