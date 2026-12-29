# DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01

**Acordada 29/12/2026 per Meriem:** completar la conciliació de la cadena fiscal DEV, revisar el circuit d'emissió i integrar la feina a main en mode transitori, sense activar cap flag. Continuïtat de [DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01](DEC-INTRA-FAC036-PREU-DESCOMPTE-CADENA-2026-12-29-01.md) i [sortida de resultat pendent](DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01.md).

**Motiu:** resposta de consulta real de Meriem: cap de cadena 36, fila 36 absent, MAX_ORDER 29. És una incoherència de dades, no prova que els set registres assolissin commit o AEAT, ni que es puguin reconstruir. GET manual DEV accessible després de refrescar CSRF; cerca PROVA: 0 compres i 1 àmbit pendent de conciliació; no s'ha emès ni cobrat. Sessió phpMyAdmin no autenticada; còpia original i resultat de l'inventari encara no acreditats.

**Decisió i abast:** mantenir immutabilitat, ancoratge original, gates, mode i autoritats actuals. Diagnòstic SQL DEV només lectura, verificador privat reutilitzant l'auditoria global UC035 amb àncora original obligatòria i procediment de recuperació de còpia autèntica. No escriure cap registre sense evidència d'identitat, estat i llinatge; ni tornar a executar una comanda incerta. No hi ha nou terminal d'escriptura. Sense canvis de criteri fiscal, ACL, config o flags.

**Alternatives descartades:** baixar LAST_FISCAL_ORDER a MAX_ORDER, regenerar hashes, reemetre files, usar fiscal_queue com a còpia completa de la fila o fer RESET/DELETE de DEV sense decisió separada i còpia verificable. Si manca font original: NO GO.

**Traçabilitat:** [runbook](../../documentacio/07-operacio-i-desplegaments/SIF-DEV-CONCILIACIO-CADENA-2026-12-29.md); `sif/database/diagnostics/2026_12_29_dev_fiscal_chain_reconciliation_readonly.sql`; `sif/scripts/verify-dev-fiscal-chain-recovery.php`; regressió UC035.

**Estat:** DOCUMENTAT i IMPLEMENTAT eines de diagnòstic; PROVAT PHP WASM 36 PASS (SQLite inclou cua final 30–36 absent i recuperació exacta de files originals sintètiques sense moure cap) i regressió predecessor PASS; lints PHP PASS. SQL MySQL físic, reconciliació de dades reals, publicació FTP, E2E emissió, PDF, correu i cobraments NV. NO GO fins a recuperar i verificar evidències reals. L'autorització no equival a conciliació executada.

## Actualització DEV real (29/12/2026, posterior a la PR #2763)

Meriem confirma l'eliminació expressa de dades de prova. Nova consulta real aportada: `LAST_FISCAL_ORDER=32`, `MAX_ORDER=32`, `RECORD_COUNT=32`. Les files 26–29 són ALTA ACCEPTED; 30–32 són ALTA PENDING. Els prefixos visibles del HASH_FACT_ANT concorden amb els prefixos de HASH_FACT precedents i el del cap amb 32; els hashes estan truncats a la sortida. No s'ha acreditat encara el canvi d'àncora de 36 a 32, ni si 30–32 són originals o noves emissions. **No restaurar automàticament 30–36 ni aplicar l'àncora antiga al DEV actual.** Cal capturar estat actual, atribuir el reancoratge/eliminació, comparar hashes complets internament i distingir els possibles registres eliminats/noves files, reconciliar cua i factures.

Navegació DEV real amb la matrícula del cas original (IDPAG 3000049): cerca 7 compres, 3 àmbits en conciliació; selecció correcta; preu original 70,00 €, descompte 14,00 €, net i pendent 56,00 €. Preparació pendent de cobrament comprovada pel SIF; editor amb dues línies i sense detall redundant; província original buida va requerir introducció manual de Girona al draft. La revisió fiscal retorna esborrany sense número, dues línies, règim EXEMPT E1, IVA 0,00 €, total 56,00 €, link PDF de mostra i pantalla de previsualització de correu amb imports correctes. Retorn a revisió, cap confirmació, factura nova, enviament o cobrament executats. La previsualització fiscal no és emissió ni prova de verificació de cadena. 

Continua pendent verificació de hashes complets, dependències i acceptació E2E; no GO d'emissió acreditat encara.
