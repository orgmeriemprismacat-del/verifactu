# Consulta alumne V12 · correctiva de connexió i composició · 25/12/2026

Base main `8a634630e6e4d9f378c7777a2dd35d6436877613`. Log DEV aportat: INTRA_LEGACY_DB_CREDENTIALS_NOT_SEPARATE profile=INTRA_LEGACY_WEB_DB, INTRA_DEV_STUDENT_CONSULTATION_FAIL action=page class=RuntimeException status=503. Les tres claus desconegudes són avisos independents; no es canvia el loader ni la configuració efectiva. Fonts: original/intranet/Intranet.php, auditoria #2206, maqueta Consulta-alumne-DEV-v3.html de Library (referència V12, dades de simulació no publicades), decisió [DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01](../../../00-control/01-governanca/DEC-INTRA-CONSULTA-V12-READ-2026-12-25-01.md).

## Implementat
- Intranet.php: mode de lectura explícit només al consumidor consulta.php (!write); els 17 punts de construcció del connector en la cadena de cerca/fitxa/observacions són acotats i els altres callers segueixen igual. No consultar factures WEB per poblar mètodes ni marcar la fila: catàleg existent i UC007. S'evita la consulta aliena de contacte en el fragment. La resta del monòlit i la configuració dels writers intactes.
- Lectors de llistat, mètode, matrícula, tipus, pagament, historial, devolució, snapshots i projecció: ConnexioWeb. prepareIndependent reutilitza la barrera SELECT i permet tancar el statement propietari sense tancar consultes ni doble-close. La font d'edició/confirmació i guards de mutació originals es mantenen.
- Una sola cerca amb contingut dins mainpanel, cap panell independent de proves, estat/error/reintent. V12 targetes, colors, quatre pestanyes, accions compactes preservades. UC007 gate explícit i factura contextual incloent SIF-only; UC116 resum contextual amb ID exacte, UC002 consulta contextual Pagament (read-only, sense editor legacy), històric secundari. Es conserven els serveis canònics, la consulta PAY, pagador, canvi/baixa, certificats, notes i FAC044 existents. Cap dada fictícia, saldo calculat o enviament.

## Proves
- node --check dels tres JS modificats PASS.
- Sis suites Node: consulta-alumne-v3, async-race, economic-race, reminder-payer, economic-history, pay-invitation PASS amb fixtures sintètiques.
- consulta-alumne-v12-context.test.cjs PASS (mount contextual, ID exacte, resposta obsoleta, error, CSRF i fronteres estàtiques).
- PHP CLI absent a l'entorn; PHP lint, MySQL grants/DDL/connexió, HTTP sessió/ACL i verificació visual V12 contra dades reals NO EXECUTATS. No afirmar eliminat 503 al hosting fins a desplegament i prova. Cal que SIF_LEGACY_DB_DSN/USER/PASSWORD tinguin lectura de les taules acadèmiques necessàries (no ampliar grants a escriptura). Els writers continuen necessitant credencial independent i els gates existents.

## Acceptació DEV pendent
1. Obrir ruta i comprovar GET consulta.php?action=page 200; no canviar cap flag. Cercar per DNI/nom/cognom/correu i avançada; zero/un/múltiples i navegació.
2. Fitxa: tots els grups, tipus, observacions, notes, curs/Moodle i certificat, quatre pestanyes. Verificar permisos READ/WRITE i error controlat.
3. Cada matrícula: factures incloses SIF-only, descompte amb ACL, Pagament/gestió de diners/expedients i enllaços; comandes de pagador, baixa i canvi només pels serveis i gates existents. Comprovar respostes tardanes i absència de GET monetaris. Revisar escriptura amb compte dedicat i permisos si s'ha d'executar.
4. Comparar desktop/mòbil amb V12, no copiar les dades fictícies. No es desplega, modifica runtime-secrets, activa flags, aplica DDL, envia correu ni registra diners.

Reconciliació precommit: main avançat a `a9ee576097a599eec07567c2872fa3955ff652b6`; comparació mostra 8 commits nous, només solapament al registre/inventari; s'han actualitzat additivament sobre el nou HEAD, sense substituir canvis de cursos/FAC044/factura manual/UC004.
