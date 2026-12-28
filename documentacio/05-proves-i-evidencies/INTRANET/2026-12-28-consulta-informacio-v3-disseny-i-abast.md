# Consulta informació — contrast de disseny i funcionalitats V3

Data: 28/12/2026. Base inspeccionada: `e07ac43b4dcbdd5fc6dbf8770801c5a7e8e350b7`; reconciliada amb main `217ef6e1c50f94296ec8dfe5ce120d0c08070bd5`, conservant els canvis contemporanis de factures i Gestió de diners. Abast exclusiu: modal Consulta informació de la matrícula seleccionada (AL-002), mode transitori. No es desplega, no s'activen flags, no s'executen migracions i no es modifica el gestor de pagador, canvi de curs, baixa, certificats o Gestió de diners.

## Fonts i criteris

- Maqueta acordada `Info-alumne-dev-v3.html`, recuperada de dues còpies facilitades per Meriem, idèntiques (SHA-256 `c26ea10d2db52f7b230697e2f5b23ce21f271e7bfbdcf7539b0210d9cadaa8ce`). Funcions de referència `course`, `dataPage`, `detailsPage`, `frame` i CSS corresponent. No es copia cap registre fictici ni cap URL de la simulació.
- Original: `original/intranet/ajax/alumnes/mostraModalConsultaInformacio.php` i `original/intranet/Intranet.php::modalConsultaInformacio_resultatCerca` (consulta WEB `buscarInfoMostraInfo` i lectures del curs/usuari).
- Codi actual: `IntranetEnrollmentAcademicReader`, `IntranetConsultaInformacioFields`, `IntranetConsultaInformacioEdit`, `IntranetEnrollmentPaymentReader`, `consulta.php`, JS del modal, lector/guard UC116, propietaris PAY/SIF i ACL existents. Es conserven les consultes, identificadors i valors font.
- Color corporatiu #486aa9, botó secundari #f0f8ff i shell vigent. La maqueta de referència conserva botons amb pestanya activa clara i subratllat. S'aplica el color corporatiu en lloc del blau antic de la maqueta.

## Matriu de contrast

| Àmbit | Maqueta i original | Implementació integrada amb el lector existent |
|---|---|---|
| Capçalera i navegació | Alumne, codi i estat de la matrícula; Curs, Dades personals, Inscripció i Pagament; accions al costat del títol | Capçalera amb nom, cognoms, codi, estat textual WEB amb codi original i ID de matrícula. Amplada fins a 980 px per al modal d'informació; quatre pestanyes, subratllat corporatiu, grups oberts i graella de 4, 2 o 1 columnes segons amplada. Manté el botó Tanca del shell. |
| Curs | Codi, hores, dates, GTAF, tutor, inscripcions, estat temporal i tipus; Inscrits, Qualificacions, Participacions, Curs Moodle, Dades del curs | Mateix ordre de camps de la maqueta més Aula i Estat de l'edició WEB. Estat d'inscripció de la matrícula visible al costat del títol. Accessos agrupats; Moodle continua resolent IDs reals de curs/usuari i relació comprovat; accés d'edició amb ACL pròpia, sense enllaços inventats. |
| Dades personals | Identificació (nom, cognoms, tipus de document, DNI, país emissor); contacte (correu, telèfon); adreça, CP, població, província, país; perfil, titulació; Editar | Camps i grups del lector. Edició per ID/DNI, snapshot, auditoria i permisos existents. Correcció d'identitat separada dins Identificació; adreça/país i província respecten el lector postal. Context de matrícula seleccionada visible. |
| Inscripció | Data inscripció, inscripció, aula oberta, mailing; certificat, generat, observacions certificat; observacions, comentaris; data, motiu i qui de baixa | Mateixos grups més seguiment acadèmic atribuïble i observacions humanes. Descompte dins Inscripció mitjançant UC116. L'editor acotat conserva estats i flags de cicle de vida; resultat de certificat subjecte a la política existent; observació de certificat afegida i històric protegit. Baixa i canvi de curs pel seu circuit. |
| Pagament | Resum A pagar / Pagament WEB / Pendent, data, IDPAG, factura, mètode; Modificar preu, Factures, PAY/OTP, pagador; fraccionament, històric, observacions, reclamació, recordatori | Resum únic, manté les dues fonts amb els IDs originals al DOM per als lectors/propietaris. Pendent no inferit a partir de WEB. Accés Gestió de diners destacat, factures i PAY autoritzats agrupats, botó Modificar preu només si ja existeixen permís, font de condicions i editor PAY; obre el mateix editor i enfoca l'import. Sense comandes noves ni canvis de gates. Fraccionament i històric en dues columnes, observacions/reclamació també. Es mantenen notes sobre procedència, conciliació i disponibilitat. |
| Coherència i errors | Canvi de curs, baixa, càrregues parcials | Lectura exacta per ID/DNI; comprova la mateixa matrícula abans i després, empremta Moodle amb estat i data de baixa, marcador de resposta i reintents limitats ja integrats. No es recalcula cap estat econòmic a partir d'una coincidència WEB. |

## Semàntica que no es modifica

L'original vincula `GENERAT=1` amb `buscarHaRealitzatCurs` / `cnsHaRealitzatCurs` i utilitza 1 i 2 en comprovacions de bloqueig en canvi/baixa. `GENERAT=0` conserva la representació del flag WEB no generat; 1 no acredita per si sol l'emissió del PDF i 2 no té significat específic acreditat més enllà de l'ús de bloqueig. Es mostren els codis originals. No es reinterpretaran 1/2 com formats de certificat o com estat de pagament.

La maqueta permet editar camps històrics i calcula imports ficticis. Les transicions d'estat, dates de cicle de vida, PERENNE, GENERAT, observacions d'origen econòmic, finançament i IDPAG continuen protegits pels propietaris/circuits existents. La possibilitat real de cada acció depèn dels permisos i configuració actual. No es declara paritat funcional de cap acció bloquejada a DEV.

## Proves i acceptació

- `node --check intranet/public/js/alumnes-mostrar-alumne.js`: PASS.
- `node --test intranet/tests/consulta-informacio*.cjs`: 34/34 PASS, incloent contractes de disseny, manteniment d'IDs i reutilització de l'editor de condicions i accés Gestió de diners.
- S'ha inspeccionat la maqueta i el codi original. Es valida la correspondència de l'estructura i CSS per inspecció de font i proves de contracte. No hi ha navegador local executable ni PHP en aquest entorn. Sense sessió DEV oberta; visualització real, PHP i verificació amb BD/serveis reals continuen NV.
- Acceptació DEV pendent: obrir les quatre pestanyes amb matrícula activa/històrica/baixa/canvi, comprovar Desktop i mòbil, Moodle per usuari/curs, desament i relectura personal/inscripció, descompte, factures, mètodes, previsualització de condicions i recordatori amb els permisos efectius; comprovar que els errors o accessos denegats s'indiquen sense inventar dades. Proves de mutació només en matrícules i entorn autoritzats.
