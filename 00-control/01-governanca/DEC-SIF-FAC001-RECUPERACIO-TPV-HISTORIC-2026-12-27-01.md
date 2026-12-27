# DEC-SIF-FAC001-RECUPERACIO-TPV-HISTORIC-2026-12-27-01

**ACORDADA per Meriem, 27/12/2026:** preparar SQL o codi de recuperació de cobraments TPV històrics aptes que consten a GESTIÓ i no al SIF, sense duplicar cobraments ni factures, mantenint mode transitori. No autoritza l'execució ni l'extensió a PROD.

## Implementació i abast

S'adopta un importador privat CLI PAY-DEV, en lloc d'INSERT SQL directes: reusa PaymentService, PaymentActionGateway, auditoria i reserva de rebut DS_ORDER. L'analitzador continua de només lectura; no s'incorpora cap botó ni flag. El resum aportat és 1.519 candidats (130.148,52 EUR), 4 comandes repetides (240 EUR) i 335 factures rectificades (28.562 EUR). Es tracta com a sostre, no com a autorització per importar totes les files sense verificació. Es deixa fora tota ambigüitat, registre fiscal, moviment/assignació/rebut preexistent o evidència TPV pendent de tractar pel propietari corresponent.

En cas d'èxit: CHARGE REDSYS amb SOURCE_CHANNEL MIGRATION, data original, idempotència estable per font i comanda, assignació a la factura HISTORICAL/NO_VERIFACTU existent; sense emetre ni tornar a facturar, sense fabricar callbacks o evidència signada, ni enviar AEAT o correus. L'estat econòmic es recalcula per l'owner canònic; les dades fiscals i data de pagament existent es preserven.

**Estat:** implementat en branca; proves PHP WASM de sintaxi i pla pur locals PASS; MySQL/hosting, permisos, recompte DEV real, execució i desplegament NV. No GO de PROD. Cap canvi de runtime-secrets ni activació de flags. Vegeu [runbook](../../documentacio/07-operacio-i-desplegaments/FAC001-RECUPERACIO-TPV-HISTORIC-DEV-2026-12-27.md).

## Adaptació aprovada després de la PR #2437

Meriem confirma que el cron del hosting només admet URL i autoritza explícitament adaptar i integrar amb main sense flags, preservant mode transitori. **SUPERADA PARCIALMENT** la limitació CLI-only: es conserva la CLI i es reutilitza el mateix runner privat des d'una ruta HTTPS de manteniment exclusivament DEV, amb capacitat aleatòria en el camí i autorització puntual per FTP fora de public. La URL no conté dades de negoci ni accepta paràmetres, i no retorna cap dada econòmica. Una petició consumida no es reexecuta; continuació opcional de lots només amb el hash del restant del manifest ja aprovat, sense renovar la caducitat, i s'atura si divergeix o falla. No s'amplien permisos d'Intranet ni s'afegeixen flags.
Proves locals PHP WASM de validació de peticions, consum únic, informes i continuació PASS; HTTP Apache, MySQL, permisos i execució hosting NV.

## Correcció d'accés real DEV (27/12/2026)

La previsualització preview-001 real ha consumit la petició i escrit l'informe, però ha acabat amb MySQL 1142 SELECT denegat a sif_env_dev sobre gestio_dev.factures; zero commits. Meriem confirma que no pot donar permisos. **SUPERADA PARCIALMENT** la consulta cross-schema i el bloqueig FOR UPDATE a GESTIÓ: reutilització del lector existent SIF_LEGACY_HISTORY_DB_* amb sessió READ ONLY, schema gestio_dev verificat i cap fallback; SIF fa les seves consultes i transaccions amb la connexió pròpia. Dades font parametritzades, mateix manifest, comprovació abans i abans de commit; no hi ha atomicitat distribuïda i la finestra de manteniment és imprescindible. No crear comptes ni ampliar grants ni activar flags. PHP WASM lint i proves pures PASS; nova previsualització i execució real NV.

## Segona previsualització DEV (27/12/2026)

Informe real a les 21:39:44 UTC: MySQL HY000/1267, mescla utf8mb4_unicode_ci i utf8mb4_0900_ai_ci, zero commits. Corregides comparacions d'identitats UUID i claus d'idempotència amb col·lació explícita de consulta i sessió local, comanda parametritzada, mantenint exclusions, lector separat READ ONLY i hash del manifest. Diagnòstic d'etapa/SQLSTATE/codi de driver sense detalls de credencials. Cap ALTER, grant, flag ni escriptura de dades. Sintaxi i proves pures PHP WASM PASS; engine SQL i nova previsualització al hosting NV.

## Cron físic i optimització (27/12/2026)

**Acordat per Meriem:** el cron URL no executa la ruta reescrita, manualment sí; adaptar a PHP físic i optimitzar pendents, integrar main, mode transitori i cap flag. Evidència aportada: preview real 1.519 / 130.148,52 EUR exit 0; primer APPLY real manual 25 / 1.882,60 EUR COMMITTED, 25 UUID únics, exit 0 i continuació programada; 1.494 pendents en aquell instant. No verificació SQL directa. **SUPERADA PARCIALMENT** la consulta global a cada lot: PHP físic amb token al nom (còpia FTP de plantilla, sense secret Git, GET HTTPS i autorització privada intactes), instantànies privades content-addressed, validació SHA i canonicalitat del manifest i recheck natiu de cada fila/assignació. Primer lot d'un treball antic sense instantània requereix un únic bootstrap i hash exacte; continuacions només suffix aprovat, no nous candidats. Fitxer corrupte o persistència fallida aturen, sense reexecució cega. No hi ha canvis de grants/flags/BD ni desplegament. Proves pures PHP WASM PASS; cron/Apache i rendiment real pendents.
