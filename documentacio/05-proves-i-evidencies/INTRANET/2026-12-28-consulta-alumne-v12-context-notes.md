# Consulta alumne V12 · context de fitxa i observacions

28/12/2026 · AL-001, AL-002, AL-005. Seguiment de #2475; només pantalla principal.

## Contrast
- Referència HTML aportada per Meriem: `Consulta-alumne-DEV-v3 (1)(2).html` (maqueta principal, títol intern v6). Confirmades targetes diferenciades per dades personals, inscripcions per estat/totes, observacions plegables; es conserva l'edició ja acotada. Es mantenen els ajustos posteriors acordats (shell sense capçalera duplicada, cerca habitual NIF/NIE, email, cognoms, telèfon; avançada amb nom; blau #486aa9, secundaris #f0f8ff). Les dades de mostra i xips econòmics simulats no són una font de negoci.
- Original: `original/intranet/alumnes-mostrar-alumne.php`, `original/intranet/js/alumnes-mostrar-alumne.js` i renderitzadors conservats de fitxa/observacions de `Intranet.php`. No es restaura el circuit de mutacions llegat.
- La fitxa normal i la nativa parcial ara acrediten la referència de DNI visible i l'àncora. El client valida el fragment inert abans de muntar; no accepta un login HTTP 200, perfil d'altre DNI, àncora incoherent, duplicat de perfil o contenidor de formulari/script com a fitxa.
- Les notes tenen estat explícit ready/unavailable/limit, botó de reconsulta i targeta plegable compartida. Si el lector falla en la càrrega inicial o truncament no es presenta un buit fals ni accions d'edició. Només la lectura completa autoritzada desbloqueja l'edició normal. La recuperació nativa continua essent només lectura fins que es torni a obtenir la fitxa normal.
- Timeout 25 s a page/search/list/student/notes, preserva descart d'obsolets, recuperació i controls de mutació originals. Sense modificar els escriptors, la configuració, la ruta, ACL, flags, migracions o les portes SIF. Versions CSS/JS renovades.

## Proves executades
- `node --test intranet/tests/consulta-alumne-*.test.cjs intranet/tests/consulta-alumne-v3.cjs`: 21 fitxers PASS, inclosa seguretat 94 comprovacions estàtiques; AJAX/DOM sintètic, amb perfil d'una altra identitat, resposta d'autenticació, reintents, límit, incertesa i conservació de només lectura.
- PHP WASM lint: NotesReader, ProfileRecovery, ProfileDetails, pàgina PHP: PASS.
- PHP WASM CLI `test-student-native-recovery-no-db.php`: 31 PASS; `test-student-v12-native-notes-no-db.php`: PASS.
- No s'ha executat Chromium real ni peticions autenticades DEV o bases de dades. El contrast és de codi i HTML font, no de píxels. Les proves de navegador opcionals requereixen PRISMA_JQUERY/PRISMA_CHROMIUM. Estat DEV/PRE/PROD i gates: NV, sense GO.

## Comprovació posterior a DEV
Amb usuari de proves i dades de prova: cerca exacta i múltiple; perfil correcte amb DNI i regles originals; fitxa parcial; observacions buides/reals/indisponibles; reconsulta sense perdre fitxa; reintents amb resposta obsoleta; comportament amb READ i WRITE i verificació del plegat i espaiat a escriptori/mòbil. Verificar errors de transport reals i no registrar contingut personal als logs. Cap activació requerida per aquesta correcció.
