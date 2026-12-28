# Consulta alumne · imports pendents i altres inscripcions · 28/12/2026

Seguiment de DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01 i de l'auditoria conjunta V12 del mateix dia. Correcció sol·licitada explícitament per Meriem; conservar mode transitori, permisos canònics i tots els gates. No és un canvi de política fiscal.

## Contrast amb el prototip i l'original

La funció badges del prototip V12 presenta «X € pendents de pagar», «Diners en altres inscripcions» quan hi ha pendent i una altra inscripció amb diners, «X € disponibles», i reserves de devolució/decisió separades. En la implementació anterior només es consultava disponibilitat FAC044 i el resum de pagament fixava «No acreditat» per al pendent; faltava l'indicador creuat. Es recuperen els dos distintius en les files agrupades i completes, sense recuperar la targeta inferior UC042.

- WEB: A_PAGAR i PAGAMENT de la inscripció exacta, en cèntims enters. Pendent = max(0, preu - pagament registrat). Import comercial informatiu, no deute fiscal. Estat de baixa/canvi, dades absents o ambigües: no afirmar deute; dret REGAL no aplicable. La font no conciliada és explícita.
- Rebuts contrastats: família IDPAG completa, comprovació de recepcions confirmades i assignació a la línia/inscripció, totes les assignacions del rebut, doble lectura WEB/SIF, accions i conciliació pendents excloses. Sense inferir deute de factura; casos mixtos, compensacions, USOC i històrics sense prova directa es mantenen WEB-only fins que el propietari natiu acredita el cas.
- SIF natiu: només si el propietari FAC044, fence, preu actiu no limitat pels diners retinguts i concordança WEB/ledger ho acrediten. No confondre protecció limitada, reserva i preu total; disponible és el límit verificat de lots.
- Dues consultes en paral·lel acotat i lots de lectura de fins a deu files al navegador (màxim quaranta al servidor). No es torna a comptar una matrícula per existir a dues taules; no es suma disponibilitat d'orígens possiblement compartits. Un distintiu indica nombre d'orígens positius diferents del destí; la validació del traspàs continua sent de Gestió de diners. Resultats obsolets, imports discrepants i respostes fora d'àmbit no creen deute ni saldo.
- Quan PAY no respon o dóna indisponibilitat, la lectura de la projecció WEB ja autoritzada és independent, amb la seva etiqueta. No és un fallback a factures/cobraments ni es dona davant 401/403/409. Es comprova també el mateix snapshot WEB local abans/després i es valida la resposta signada. Si la BD WEB no està disponible, no s'inventa cap import.
- Les crides de mètodes de la pestanya Pagament i Canvi de curs utilitzen ara la ruta signada específica de Consulta alumne (ACL apartats/usuaris), no el resolver de rols fiscals genèrics. La lectura FAC044 conserva el seu propi permís.

## Verificació

- Node: 22 suites consulta-alumne; contractes PASS. Fixture de navegador condicionada per Chromium/jQuery omesa. Nou escenari: dues taules, font positiva abans del pendent, dues fonts duplicades, REGAL, matrícula sense botó de diners, 0, conflicte, resposta desfasada i denegació.
- PHP WASM: lint de PHP modificats/nous; student-enrollment-balance-no-db, student-wallet-summary-no-db, student-economic-panel-read-acl-no-db, test-student-scoped-transport-no-db PASS. Proves locals sense BD, no equivalen a acceptació real.
- Pendents: MySQL/HTTP DEV i inspecció visual autenticada del nou desplegament; no executar operacions de pagament/traspàs per validar una lectura. Verificar casos amb saldo real positiu i pendent real, parcial/fraccionat, PACK/GRUP, USOC, REGAL, historial i falta de procedència. Si manca prova del lot, no mostrar diners disponibles ni canviar flags per simular.
- Cap bandera nova o modificada, cap SQL/migració, cap escriptor ni canvi de permisos. No es declara paritat global tancada: titularitats/conciliació històrica sense prova continuen en revisió.

## Desplegament coordinat

PAY-DEV: `sif/public/api/students/economics.php`, `sif/src/Service/{AcademicNoticePaymentRead,StudentEnrollmentBalanceRead,PendingRefundRuntimeOwner}.php`.

INTRANET-DEV: `intranet/app/{IntranetEnrollmentBalanceReader,IntranetEnrollmentWalletReader,IntranetEnrollmentPaymentReader,IntranetCourseChangeTerms,SifInternalApiClient}.php`, `intranet/app/ajax/alumnes/consulta.php`, `intranet/app/pages/alumnes-mostrar-alumne.php`, `intranet/public/{js/alumnes-mostrar-alumne.js,css/alumnes-mostrar-alumne.css}` (mateixa versió d'actius). Pujar amb els paths canònics del canal, sense activar cap flag.
