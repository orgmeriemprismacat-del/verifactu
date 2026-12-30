# AL-002 · Recuperació de Consulta informació i contrast de la maqueta V3 (30/12/2026)

**Abast i autorització:** Meriem demana verificar errors, completar l'apartat Consulta informació amb el disseny i funcions acordats, i integrar amb main. Continuació tècnica de DEC-INTRA-CONSULTA-INFORMACIO-NETEJA-2026-12-28-01, DEC-INTRA-SHELL-COMU-2026-12-25-01 i DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01. No s'estableix cap regla de negoci nova; es conserven permisos, propietaris, mode transitori, gates i flags. Base `46cd0a8a`; reconciliat amb `ab3c1466` (#2809), i evidència física de #2810 (`6cb13cee`). Es mantenen intactes els altres apartats.

## Defectes de codi i correctiva

- Pagament: la consulta `personal_fields` d'aquest modal podia quedar pendent indefinidament o conservar l'editor bloquejant les pestanyes després d'un error. Ara disposa del mateix límit de 25 segons que els dos editors de matrícula; en error, resposta malformada o claus duplicades, no es crea cap control, es recupera el botó Editar i la navegació, i es preserva un missatge segur. No es canvien l'editor general, els POST d'escriptura ni els seus guards.
- Curs: davant de 503, timeout, resposta incompleta o 409, es mantenen els quatre accessos Moodle deshabilitats inicialment acreditats pel fragment WEB. Durant una reconsulta es retiren els enllaços antics; els enllaços només s'obtenen del lector vigent. Un 409 continua exigint la relectura de la matrícula exacta. La cinquena acció Dades del curs conserva el seu propietari.
- Una resposta HTML amb marcador final però sense els tres panells esperats (o grups de pestanya vàlids) ja no deixa una vista sense la navegació V3: s'ofereix relectura de la mateixa matrícula, sense escriptura.
- La maqueta `Info-alumne-dev-v3.html` s'ha recuperat de Library i el SHA-256 és `c26ea10d2db52f7b230697e2f5b23ce21f271e7bfbdcf7539b0210d9cadaa8ce`. Contrast de `course`, `dataPage` i `detailsPage`: quatre pestanyes, cinc accessos, agrupació i Gestió de diners com a acció primària. La regla final de paleta ara manté aquest botó primari #486aa9, només a Consulta informació; els botons secundaris conserven #f0f8ff. No es copia cap dada fictícia de la maqueta. Versió de CSS i JS actualitzada conjuntament, preservant claus concurrents.

Alternatives descartades: eliminar l'auditoria, habilitar enllaços Moodle sense evidència, convertir lectures parcials en zeros, modificar els gates o restaurar escriptors legacy per aconseguir una paritat aparent.

## Proves locals

- `node --check intranet/public/js/alumnes-mostrar-alumne.js`: PASS.
- `node --test intranet/tests/consulta-informacio*.cjs`: 53 PASS, 0 FAIL, quatre suites, incloent execució dels callbacks amb jqXHR i DOM de contracte simulats, validació de respostes, límit temporal, estructura i CSS. Les mateixes 53 comprovacions sobre el runtime anterior donen 47 PASS i sis regressions de la correctiva FAIL. Repetides sobre runtime conciliat amb #2809: 53 PASS.
- `consulta-alumne-async-race.test.cjs` falla abans i després a l'assertion de navegació UC007 de factures (espera ruta legacy, obté cap navegació); fora d'aquest abast. No es declara PASS de suite compartida.
- PHP CLI i binari navegador no disponibles; no es declara validació PHP, DOM real, MySQL, HTTP ni visual del runtime nou. El PHP de pàgina només canvia els dos identificadors d'actius.

## DEV i següents passos

La [revalidació real #2810](2026-12-30-consulta-informacio-revalidacio-dev.md) acredita lectura de les quatre pestanyes i descompte, canvi i baixa amb la versió anterior. Bloqueig físic `AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT` en ambdós editors: executar el preflight privat existent i acreditar perfil independent/grants d'INTRA_STUDENT_AUDIT_DB. CUR-002 #2804 ja integrat pel seu propietari, validació física posterior pendent; Moodle amb relació personal positiva, TPV parcial i paritat visual de la candidata també pendents. Publicar els tres fitxers runtime (pàgina, JS, CSS) de manera coordinada i verificar contingut servit i colors computats. No s'ha desplegat, no s'han activat flags ni s'han fet mutacions reals. **GO integració de codi transitori; NO GO operatiu complet.**
