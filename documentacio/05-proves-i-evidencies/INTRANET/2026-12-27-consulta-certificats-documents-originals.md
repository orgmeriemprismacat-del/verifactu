# Consulta alumne · certificats acadèmics originals (AL-007 / AL-026)

Base de reconciliació: `faae38c9d89f809cf65147c4f1789f97269ab2ba` (main, inclou Consulta informació #2455, Baixa #2458 Factures #2459 i Gestió de diners #2460). Abast exclusiu Consulta certificats. Mode transitori, cap flag, permís, writer, DDL, SMTP, PAY o SIF modificat. Decisió vigent: [DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01](../../../00-control/01-governanca/DEC-INTRA-DEV-CERTIFICATS-ACADEMICS-2026-11-20-01.md); aclariment POST/context del 26/12.

## Contrast de codi i referències
- Original: `original/intranet/ajax/alumnes/mostraModalConsultaCertificat.php`, `mostrarCertificat.php`, JS i CSS originals; generador conservat `intranet/app/Intranet.php::generaCertificat`. La modal mostra Digital, Paper i Sobre per al certificat final, i Cursant el curs per al d'inscripció. APROFITAMENT continua suportat pel generador/API, sense botó nou (decisió 20/11). A4 i format de sobre es conserven, igual que textos, signants, GTAF/FISS, fons i data. No es canvien CERTIFICAT ni GENERAT ni s'infereix qualificació Moodle o disponibilitat de diners.
- HTML a Biblioteca `Consulta-alumne-DEV-v3 (1).html` (simulació v6): defineix l'acció contextual i els camps CERTIFICAT, GENERAT i Observacions del certificat; no conté la plantilla específica del modal. No s'han rebut captures DEV de certificats en aquest torn.
- WEB és propietari de matrícula, reconeixement, dades acadèmiques i OBS CERT. Moodle conserva el resultat del seu circuit existent CUR-019; ni es requereix cridar Moodle per obrir el PDF ni es copia la seva qualificació. No hi ha dependència PAY/SIF per generar el document acadèmic; no s'interpreten imports com saldos.

## Implementat
1. El hash de context de la previsualització inclou el contingut del document original, no només les columnes de la matrícula. Es contrasta amb la plantilla d'impressió abans de Dompdf i abans de registrar OBS CERT: canvis en GTAF/FISS/resolució, text, data, titular o adreça del sobre no poden passar amb context anterior. Es rebutja una plantilla sense document o destinatari. No es canvia la plantilla ni es generen PDFs públics.
2. El mateix predicat de dret REGAL del generador original s'aplica en lectura WEB i al CAS final del journal, també amb projecció desactivada. No s'autoritzen drets de regal per inferència, ni s'introdueix una connexió nova. Es manté CAS MyISAM amb DNI binari i fins a tres intents, journal D/P/A/I, límit 150 caràcters, sense anotació per a Sobre. La previsualització no escriu.
3. Modal del shell existent: botó natiu Descarrega PDF, focus, estats desactivats i selecció accessible, #486aa9/#f0f8ff, contenidor amb desplaçament horitzontal en pantalles petites, feedback específic d'error i confirmació després d'actualitzar les observacions. El format documental roman independent del CSS de navegació. JS/CSS versionats conjuntament.
4. Se segueixen exigint sessió, ACL READ per a final, WRITE per a inscripció i tota descàrrega, CSRF, POST, previsualització prèvia i context de matrícula. No s'activen controls.

## Proves executades
- `node --check` del JS reconciliat.
- `academic-certificate-dev-static.test.cjs`: 72 PASS / 0 FAIL, incloent fons original i assets verificats per blob.
- `consulta-alumne-async-race.test.cjs`: PASS (fixture, no HTTP).
- `consulta-alumne-academic-projection.test.cjs`: PASS.
- `consulta-alumne-v3.cjs`: contractes i preview pagament PASS.
- Preparades proves PHP de context i digest de document (inclou canvis de reconeixement i adreça, sobre buit), i ajust del test de projecció; no executades: l'executor no disposa de PHP/DOM/Dompdf operatiu.

## Pendent / NV
- Accés real a `https://intranet-dev.prisma.cat/alumnes/mostrar-alumne/`: ERROR 401 (sessió caducada/no iniciada). No s'ha autenticat, modificat dades, descarregat PDFs ni fet deploy.
- Matriu d'acceptació DEV: curs futur/actiu, final APTE/ESTUDIANT i no aprovat, baixa/canvi/morós, pagament pendent, GRATUÏT/REGAL amb o sense dret, PACK/GRUP, jornades, llistat Tots els cursos (el renderitzador històric etiqueta com a final les files del llistat Tots, fins i tot si són futures/actives; comprovar i reconciliar la selecció a origen sense relaxar l'elegibilitat). Verificar titulacions/reconeixements i plantilles originals, permisos, descàrregues D/P/A/I, sobre sense journal, journal complet, canvi concurrent de format/dades i rol lectura.
- Desplegar conjuntament el controlador, servei i assets només segons el circuit de desplegament autoritzat. QA MySQL/HTTP/Dompdf visual, equivalència original i grants del writer acadèmic NV. No declarar tancat ni GO operatiu.
