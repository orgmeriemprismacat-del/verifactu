# DEC-UC088-IMPLEMENTACIO-2026-10-27-01 — Continuació fins a completar el desenvolupament

**Data:** 27/10/2026. **Estat:** ACORDADA com a encàrrec de desenvolupament.
**Aprova:** responsable del projecte, instrucció expressa «continua implementant fins acabar la implementacio del cas», després del lliurament parcial de l'auditoria UC-088.

## Abast autoritzat i contracte conservat

Completar el codi, la persistència, els adaptadors de checkout, els intents independents, el callback, les factures, les assignacions i la recuperació de l'UC-088. S'aplica la [decisió funcional vigent](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md): un receptor fiscal per pagament, diverses compres possibles al mateix IDPAG i pagaments separats quan difereixen els receptors. Es mantenen DEC-FRAC-01..06, els límits de servei educatiu ja classificat i la distinció entre pagador, participant i receptor.

La confirmació fiscal procedeix del checkout autenticat i del seu consentiment exacte de selecció/import; **no s'introdueix una revisió manual addicional de personal**. La qualificació jurídica del destinatari en serveis especials o tercers continua PENDENT VALIDACIÓ FISCAL. L'encàrrec no aprova una classificació tributària nova ni reactiva amics o llibres.

## Aplicació tècnica

- Una taula de binding de receptor conserva intactes les identitats acadèmiques; cada línia seleccionada conserva el primer receptor confirmat. Cada nou intent congela la seva adreça/contacte sense alterar documents anteriors.
- Una petició durable enllaça clau idempotent, hash, operació, scope, receptor, UUID_INTENT i DS_ORDER. La liquidació afegeix UUID_PAYMENT i resultat en la mateixa transacció que factura, assignacions, fons, auditoria i outbox.
- Operació comercial bloquejada abans de qualsevol intent o liquidació; doble petició equivalent reutilitza l'ordre. Un altre intent no conciliat bloqueja un nou cobrament.
- El protocol explícit `UC088_V1` té adaptadors propis. Els writers antics continuen rebutjant selectors que no executen; el planificador retirat de receptors diferents sota un únic CHARGE continua inhabilitat.
- Un resultat `SETTLED` amb signatures, hash, factures, assignacions i fons reconciliats acredita el cobrament encara que la projecció postcommit resti pendent. Un error posterior es recupera sense repetir factura o CHARGE. Les cues amb identitat contradictòria continuen en revisió.
- Una denegació bancària definitiva només permet una petició nova si l'evidència signada original és íntegra, sense contradiccions ni diners registrats; no es recicla l'ordre antiga ni s'infereix que una simple expiració significa impagament.

**Alternatives descartades tècnicament:** copiar les PR obertes en bloc, interpretar PAYER o participant com a receptor, reemplaçar el consentiment per un mapa del navegador, duplicar el motor fiscal o de correu i convertir una fallada postcommit en un nou cobrament.

## Traçabilitat i estats separats

Implementació i acceptació local al [dossier de completitud UC-088](../../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Migració additiva `2026_10_27_000001_add_recipient_scoped_checkout.sql`; endpoints signats `recipient-scope`, `recipient-intent` i `recipient-status`; nou checkout PAY i protocol de worker, amb reús del nucli fiscal/econòmic existent.

**DOCUMENTAT / IMPLEMENTAT / PROVAT:** estat i evidència exactes al dossier. **VERIFICAT AL HOSTING / DESPLEGAT:** no. El flag `SIF_UC088_RECIPIENT_PAYMENTS_ENABLED` roman OFF a les plantilles, exigeix DEV/TEST i les proves no envien operacions reals a Redsys, AEAT o SMTP. La instrucció completa el desenvolupament; no autoritza fusió, migracions de dades reals, activació ni desplegament.
