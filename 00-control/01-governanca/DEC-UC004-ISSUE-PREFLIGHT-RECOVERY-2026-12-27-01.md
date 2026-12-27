# DEC-UC004-ISSUE-PREFLIGHT-RECOVERY-2026-12-27-01

**Data:** 27/12/2026 · **Responsable:** Meriem (petició explícita de revisar i corregir bloquejos de previsualització/emissió, integrar a main, mode transitori, cap flag activat).

## Abast i motiu

FAC-009 / UC-004 directe a DEV, després de l'extensió de contacte només per factura. La previsualització comprovava acceptació fiscal i cobertura però no totes les validacions del terminal central; el mateix comandament no es podia reconciliar després de projectar la factura a WEB o de canviar el contacte mestre. La cua de PDF es demanava des de dos propietaris i el proxy documental no reutilitzava el destí canònic quan mancaven URLs redundants.

## Decisions tècniques

- Presentar un esborrany llegible amb l'estat i la causa segura de disponibilitat d'emissió. Executar les mateixes validacions pures de payload, digest, classificació, any, identitat emissor/sistema i configuració de cua; consultar factures existents, intencions Redsys i fence de descomptes sense locks de mutació, número fiscal ni escriptura fiscal. La confirmació central conserva íntegres els bloquejos i la relectura sota locks. Cap nova autorització.
- Recuperar una confirmació exacta des de SIF abans de llegir fonts mutables: mateixa clau canònica de selecció, actor, digest immutable, dades declarades, ALTA, prova UC069, vincles ORIGIN i decisió de lliurament original. Cap nova emissió, registre, pagament, projecció, publicació de link, correu o job. Si manca prova o discrepa, conflicte; si la factura és acreditada però el lliurament no es pot llegir, estat de revisió de correu. El navegador manté la confirmació mentre el resultat és incert i verifica la resposta abans del pas 4.
- Un únic propietari de la cua de PDF: el terminal central amb la versió de config compartida. L'adaptador antic només és fallback si no hi ha job central ni PDF READY. El document resol el destí canònic PAY-DEV també sense URL separada; rebutja qualsevol host o path diferent.
- Comprovar abans de la consulta la mateixa identitat de BBDD SIF DEV que ja requereix el terminal de correu. Preservar ACL, CSRF, HMAC, l'acceptació fiscal explícita, una línia agrupada i vincles individuals, responsable temporal, observacions, E_FACT i EMESA_ABANS_COBRAMENT. No canviar els criteris fiscals, cap flag, cap secret, cap DDL i cap configuració efectiva.

**Alternatives descartades:** continuar amb una previsualització que aparenta autoritzar sense revisar els prerequisits, saltar les validacions/consentiment, tornar a emetre després d'una resposta perduda, generar un PDF paral·lel o inventar configuració, vincular a un altre entorn.

## Evidència i estat

IMPLEMENTAT en candidata a main; PHP WASM: 22 comprovacions noves SQLite (fixtures exclusivament locals), 20 regressions contacte i preview, 17 agrupació, 77 frontera HTTP i comprovació de classificació de claus. Node: tres proves noves, tres de contacte i 14 contractes inicials. Lint PHP dels fitxers canviats PASS. Manifest PAY actualitzat amb les dues noves classes.

**MySQL real, HTTP amb sessió, emissió real, projecció WEB, PDF real, SMTP i hosting DEV/PRE/PROD: NV.** No s'ha fet desplegament ni activació. Provar després de la migració amb el flux previst i verificar la configuració efectiva si es presenta una referència de diagnòstic. NO GO operatiu fins a l'acceptació prevista.
