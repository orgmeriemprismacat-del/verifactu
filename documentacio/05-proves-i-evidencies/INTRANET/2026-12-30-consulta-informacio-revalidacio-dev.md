# AL-002 · Revalidació autenticada de Consulta informació (30/12/2026)

Abast: modal de la matrícula seleccionada, mode transitori. Sense desar dades, generar certificats, emetre factures, enviar correus, activar flags ni executar migracions. Es preserven els propietaris i els permisos. Les observacions no inclouen noms, identificadors d'alumne ni dades de contacte.

## DEV real (versió anterior a les darreres correctives)

Sessió INTRA DEV recuperada. Verificació a l'edició de destinació ART novembre 2026, l'origen ART juliol 2026 i una baixa històrica CLEE juliol 2012.

| Comprovació | Resultat observat |
|---|---|
| Modal i disseny | Quatre pestanyes obertes, amplada 980 px al desktop i sense desbordament horitzontal en Curs. Capçalera rgb(20,86,128) (#145680) i enllaç secundari blanc (#ffffff), diferents del criteri corporatiu #486aa9 / #f0f8ff ja implementat a main per #2784. |
| Curs | Identitat completa de l'edició/aula, hores, dates, GTAF, tutor, inscripcions, estat temporal i tipus visibles. |
| Dades personals | Blocs d'identificació, contacte, adreça i perfil visibles. Els camps no acreditats es mostren com a tals. |
| Editar dades personals | Bloqueig AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT, referència 4b172871a26ad970. No es van carregar camps ni es va desar. |
| Inscripció | Data, estat, aula, mailing, certificat, GENERAT=0 «No generat», observacions, seguiment i baixa visibles. Descompte consultat a la matrícula exacta: Alumne PrisMa; validat al WEB; preu WEB 80,00 €. |
| Editar inscripció | Mateix bloqueig AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT, referència 19fd887f910226c0. No es va desar. |
| Pagament | A pagar 80,00 €, pagament WEB 80,00 €, pendent 0,00 € amb estat pendent de conciliació; la lectura de mètodes té avís parcial TPV temporalment no disponible. Es conserva l'avís i no es dedueix cap moviment confirmat. |
| Canvi de curs | Origen i destinació amb codi i data d'inscripció propis. Origen estat Canvi, data/motiu de baixa corresponent i seguiment «enviat correu per traspàs edició»; destinació estat No inscrit. Resultats de lectura, sense inferir conciliació econòmica. |
| Baixa històrica | Estat Baixa i observació existent visibles; els camps data/motiu/actor de baixa sense dada es mostren amb guió. No es va reconstruir informació. |
| Moodle | Cinc botons amb fletxa, quatre accessos Moodle desactivats per curs no localitzat al Moodle actual en mostres recent i històrica. Sense cas positiu acreditat en aquesta prova. |
| Dades del curs | Enllaç same-origin amb edició exacta i sessió autenticada; CUR-002 retorna «Consulta no disponible» per l'edició ART. |

L'editor desplegat encara conserva Cancel·la, Desa desactivat i el botó de reintent després del 503. La versió JS servida acaba en `wallet-form-29` i no correspon a la pàgina de main, que acaba en `gift-resume-20261230`. El CSS servit i la pàgina de main comparteixen l'etiqueta `invoice-multi-evidence-20261229`, però els colors computats a DEV corresponen al CSS anterior. La coincidència de l'etiqueta no acredita el contingut; cal desplegament coordinat i invalidació de memòria cau. No s'ha publicat cap fitxer al hosting en aquesta revisió. Durant la revisió, main `ab3c146647ed845aca3a5062897603ddd6159190` ha incorporat etiquetes diferents per als recursos compartits (CSS `usoc-wallet-grid-20261230`, JS `usoc-mail-recovery-20261230`); no cal editar la pàgina compartida només per invalidar la memòria cau. S'ha de comprovar el contingut efectivament servit després del desplegament.

## Main i proves locals

- #2784 (paleta i recuperació del modal després d'error) i #2793 (límit de 25 segons per a la lectura dels editors de matrícula i recuperació davant de resposta invàlida) integrades.
- A main `46cd0a8a2e945fb82afd5249117e6704918a701e` s'havia recuperat una versió antiga del test específic del modal: 47 PASS, 1 FAIL. La restauració exacta de la versió de test de #2793 dona 50 PASS. En revalidar main `137fa8a909d2d84ff71dcee11f9ee7fccfb736f9`, el test ja era idèntic al restaurat. 50/50 PASS sobre les quatre suites Node de Consulta informació, sintaxi JS PASS. No cal sobreescriure la conciliació concurrent. Revalidació posterior amb els fitxers actualitzats de main `ab3c146647ed845aca3a5062897603ddd6159190`: les quatre suites tornen a donar 50/50 PASS i `node --check` PASS.
- La PR #2804, del responsable del gestor de cursos, ja és a main. Recupera la consulta exacta amb mysqli bind_result i fonts parcials, amb diagnòstic per font. El resultat a DEV després del desplegament continua NV. Cal verificar la font històrica GESTIÓ segons la decisió de propietat i #2022.
- Maqueta V3 de referència `Info-alumne-dev-v3.html`, SHA-256 `c26ea10d2db52f7b230697e2f5b23ce21f271e7bfbdcf7539b0210d9cadaa8ce`. Les regles d'estil corporatiu i el contracte de les quatre pestanyes es mantenen a main. No s'ha validat la paritat visual de la candidata desplegada.

## Tancament operatiu pendent

1. Desplegar la versió conjunta de main a DEV, amb la pàgina propietària de Consulta alumne i els recursos CSS/JS actuals. Comprovar el contingut servit i els colors computats: #486aa9 i #f0f8ff. Cal invalidar la memòria cau dels actius si l'etiqueta no identifica una versió nova.
2. El propietari de la configuració privada ha d'executar `php intranet/bin/consulta-informacio-dev-preflight.php`. El diagnòstic EDITOR_INTRA_AUDIT_CONFIG indica el perfil USER o PASSWORD duplicat sense mostrar valors. Ajustar el compte independent d'INTRA_STUDENT_AUDIT_DB a intra_dev amb SELECT/INSERT/UPDATE sobre intra_student_edit_audit segons DEC-INTRA-STUDENT-JOURNAL-OWNER-2026-12-28-01. Preservar el secret criptogràfic i l'històric, no retirar el guard. Acreditar EDITOR_INTRA_AUDIT_SCHEMA PASS. Validar obertura, desament i relectura només amb matrícula de prova autoritzada i registre durable.
3. Reprovar Moodle amb una edició existent i un usuari vinculat; reproduir el cas absent i el cas no atribuïble. No inventar identificadors ni redirigir a producció.
4. Reprovar #2804 amb el propietari de CUR-002 i comprovar la lectura històrica/normalitzada, les fonts parcials i la procedència.
5. Contrastar la font TPV parcial amb el propietari PAY/SIF (#2006) abans de donar per confirmat el mètode o el conjunt de pagaments.

**Estat AL-002: parcial.** Lectura de les quatre pestanyes, descompte, canvi i baixa comprovades a DEV en versió anterior. Edició, Moodle positiu, CUR-002 posterior, mètode TPV parcial i paritat visual de la candidata pendents. Cap flag activat.
