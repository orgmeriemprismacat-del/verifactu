# Peces que cal crear o ampliar

Proposta derivada del codi de GitHub. Els identificadors GAP/AMP/FOR només organitzen aquesta revisió; no s’han creat IDs canònics, fitxes ni incidències al repositori.

## 18 famílies candidates a cas específic

Cada família pot acabar en un cas amb variants. Cal definir actor, disparador i resultat abans de numerar-lo.

### GAP-01 · Consultar i filtrar el catàleg públic

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Visitant.
- **Disparador:** Cerca cursos, edicions, packs o formació CDD.
- **Resultat a especificar:** Troba una oferta disponible i accedeix a la fitxa o inscripció.
- **Buit:** UC-114 tracta canvis de producte; no descriu completament la descoberta pública, filtres, paginació i resultats buits.
- **Fonts:** [web-actual/pagina_cursos.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/pagina_cursos.php#L1) · [web-actual/pagina_packs.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/pagina_packs.php#L1) · [web-actual/pagina_cdd.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/pagina_cdd.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-02 · Enviar i tramitar consultes, queixes i suggeriments

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Visitant, alumne, col·laborador i suport.
- **Disparador:** Envia una petició de contacte o suport.
- **Resultat a especificar:** Petició registrada/enviada amb destinatari, tipus i seguiment definits.
- **Buit:** UC-08/81 se centren en incidències del SIF. Els formularis de suport acadèmic i general necessiten abast propi; el seguiment final s’ha de definir, no es dona per implementat.
- **Fonts:** [web-actual/pagina_contacte.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/pagina_contacte.php#L1) · [intranet-alumne-actual/js/contacte.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-alumne-actual/js/contacte.js#L64) · [intranet-collaboradors/consultes/js/contacte-prisma.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/consultes/js/contacte-prisma.js#L46).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-03 · Consultar trobades i demanar-ne l’avís

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Visitant i administració.
- **Disparador:** Consulta una trobada o demana recordatori; gestió prepara l’avís previ.
- **Resultat a especificar:** Subscripció i enviament vinculats a la trobada, amb consentiment separat.
- **Buit:** UC-14b de compra de jornada no substitueix aquest circuit. Reutilitzar UC-43/58/125 per notificació i consentiment.
- **Fonts:** [web-actual/pagina_trobada.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/pagina_trobada.php#L1) · [web-actual/ajax/afegeix_usuari_mailing_trobada.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/ajax/afegeix_usuari_mailing_trobada.php#L1) · [intranet-actual/web-trobades-linia-avis-pre-trobada.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/web-trobades-linia-avis-pre-trobada.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-04 · Proposar, assignar i confirmar una tutorització

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Administració i tutor.
- **Disparador:** Cal cobrir una edició amb tutor.
- **Resultat a especificar:** Assignació i confirmació traçables, amb refusos/reassignacions definits.
- **Buit:** UC-65/66 són honoraris i UC-99 és el perímetre d’accés. Falta el procés acadèmic d’assignació.
- **Fonts:** [intranet-actual/cursos-previ-inici-cursos-proposta-tutoritzacio.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-previ-inici-cursos-proposta-tutoritzacio.php#L1) · [intranet-actual/tutors-confirmacio-tutoritzacio.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/tutors-confirmacio-tutoritzacio.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-05 · Registrar el resultat acadèmic i comunicar-lo

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Gestió acadèmica/tutor.
- **Disparador:** Finalitza el curs o es revisa una qualificació.
- **Resultat a especificar:** Superat/no superat coherent amb l’edició, alumne i notificacions.
- **Buit:** UC-95/124 tracten la relació acadèmica amb deute/baixa; no cobreixen tota l’avaluació pedagògica i rectificació de resultats.
- **Fonts:** [intranet-actual/cursos-fi-cursos-curs-superat-no-superat.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-fi-cursos-curs-superat-no-superat.php#L1) · [intranet-actual/cursos-fi-cursos-curs-superat-no-superat-curs-aula.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-fi-cursos-curs-superat-no-superat-curs-aula.php#L1) · [intranet-actual/cursos-ultimes-tasques-curs-superat.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-ultimes-tasques-curs-superat.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-06 · Executar el tancament operatiu del curs al campus

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Gestió acadèmica.
- **Disparador:** Arriba el final del curs.
- **Resultat a especificar:** Bloqueig i canvi de fòrums aplicats al curs correcte, amb recuperació d’errors.
- **Buit:** UC-127/129 són dependències d’estat i reconciliació. Cal descriure les ordres específiques de bloqueig i canvi de tipus de fòrum.
- **Fonts:** [intranet-actual/cursos-ultimes-tasques-bloquejar-cursos.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-ultimes-tasques-bloquejar-cursos.php#L1) · [intranet-actual/cursos-fi-cursos-canviar-forums-debat-simple.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-fi-cursos-canviar-forums-debat-simple.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-07 · Gestionar certificació i preparació GTAF

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Administració acadèmica.
- **Disparador:** Hi ha alumnes certificables.
- **Resultat a especificar:** Certificació preparada i estat actualitzat amb traça de lliurament/confirmació.
- **Buit:** El codi llegit actualitza dades de certificat; el nom «pujar GTAF» no prova una tramesa automàtica a GTAF. UC-124 només cobreix la conciliació amb deute/baixa.
- **Fonts:** [intranet-actual/cursos-fi-cursos-pujar-gtaf.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-fi-cursos-pujar-gtaf.php#L1) · [intranet-actual/js/cursos-fi-cursos-pujar-gtaf.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/js/cursos-fi-cursos-pujar-gtaf.js#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-08 · Preparar i confirmar informes d’Educació i FISS

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Administració acadèmica.
- **Disparador:** Tanca un curs que requereix informe.
- **Resultat a especificar:** Fitxer i data de generació/confirmació associats a l’edició.
- **Buit:** UC-37 és exportació fiscal. Cal un cas acadèmic amb variants Educació i FISS i evidència de què significa marcar «generat».
- **Fonts:** [intranet-actual/cursos-ultimes-tasques-fer-informes-educacio.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-ultimes-tasques-fer-informes-educacio.php#L1) · [intranet-actual/cursos-ultimes-tasques-fer-informes-fiss.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/cursos-ultimes-tasques-fer-informes-fiss.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-09 · Emplenar i presentar l’informe pedagògic del tutor

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Tutor.
- **Disparador:** Finalitza la seva tutorització.
- **Resultat a especificar:** Informe validat i presentat per curs, amb correccions i permisos.
- **Buit:** UC-99 limita l’accés, però no defineix l’elaboració de l’informe. Agrupar plantilles de cursos sota un cas i documentar-ne les variants.
- **Fonts:** [intranet-collaboradors/informes/informes.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/informes/informes.php#L1) · [intranet-collaboradors/informes/jasom.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/informes/jasom.php#L1) · [intranet-collaboradors/consultes/consulta-informes.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/consultes/consulta-informes.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-10 · Revisar continguts i presentar la revisió d’un curs

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Revisor/col·laborador.
- **Disparador:** Rep un curs o material per revisar.
- **Resultat a especificar:** Apartats desats i revisió presentada, amb errors i versió del material.
- **Buit:** Les pantalles per hores/curs tenen desament i enviament propis; no queden descrites per UC-65/66/99.
- **Fonts:** [intranet-collaboradors/revisions/30_hores.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/revisions/30_hores.php#L1) · [intranet-collaboradors/revisions/js/revisions.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/revisions/js/revisions.js#L133) · [intranet-collaboradors/consultes/consulta-revisions.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/consultes/consulta-revisions.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-11 · Fer una consulta acadèmica al tutor

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Alumne i tutor.
- **Disparador:** L’alumne selecciona tutor i envia una consulta.
- **Resultat a especificar:** Consulta enviada al tutor correcte, amb permisos i resposta/seguiment definits.
- **Buit:** Separar l’objectiu docent de la incidència fiscal i del contacte administratiu general.
- **Fonts:** [intranet-collaboradors/alumnes/tutories.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/alumnes/tutories.php#L1) · [intranet-collaboradors/alumnes/js/tutoria.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/alumnes/js/tutoria.js#L119).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-12 · Gestionar l’agenda acadèmica

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Tutor/col·laborador.
- **Disparador:** Consulta, crea o modifica un esdeveniment.
- **Resultat a especificar:** Agenda del curs actualitzada amb permisos, dates i errors controlats.
- **Buit:** Hi ha formularis/calendari específics. Cal resoldre quina de les rutes alternatives és la vigent.
- **Fonts:** [intranet-collaboradors/agendes/agenda.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/agendes/agenda.php#L1) · [intranet-collaboradors/agendes/afegir_calendari.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/agendes/afegir_calendari.php#L1) · [intranet-collaboradors/tutors/calendari/agenda.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-collaboradors/tutors/calendari/agenda.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-13 · Planificar tasques i comunicacions en calendaris interns

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Equip intern.
- **Disparador:** Programa una tasca, mailing o publicació.
- **Resultat a especificar:** Planificació desada amb responsable, data i estat.
- **Buit:** UC-43/58/125 cobreixen avisos i consentiment, però no la planificació de màrqueting, xarxes, desenvolupament i publicacions mensuals. No s’ha acreditat publicació automàtica a xarxes.
- **Fonts:** [intranet-actual/calendar.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/calendar.php#L1) · [intranet-actual/mailing-calendar.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/mailing-calendar.php#L1) · [intranet-actual/marqueting-calendar.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/marqueting-calendar.php#L1) · [intranet-actual/devolper-calendar.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/devolper-calendar.php#L1) · [intranet-actual/xarxes-mensual.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/xarxes-mensual.php#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-14 · Consultar estadístiques d’alumnes

- **Prioritat:** P2 (ordre de documentació proposat).
- **Actor:** Equip intern.
- **Disparador:** Selecciona un període o criteri de recompte.
- **Resultat a especificar:** Obté un nombre d’alumnes amb definició i filtres explícits.
- **Buit:** UC-34 és el dashboard SIF. Falta definir el recompte acadèmic, duplicats i inclusió/exclusió d’inscripcions.
- **Fonts:** [intranet-actual/dades-nombre-alumnes.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/dades-nombre-alumnes.php#L1) · [intranet-actual/js/dades-nombre-alumnes.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/js/dades-nombre-alumnes.js#L84).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-15 · Sol·licitar accés individual a una aula oberta

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Alumne.
- **Disparador:** Des de «Els meus cursos» demana accés a AO.
- **Resultat a especificar:** Sol·licitud registrada i comunicada; accés final confirmat quan pertoqui.
- **Buit:** El flux existeix al portal i modifica PERENNE; cal distingir petició i alta efectiva. No ampliar el cas acordat del CSV massiu AO per incloure la pujada posterior al campus.
- **Fonts:** [intranet-alumne-actual/js/meus-cursos.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-alumne-actual/js/meus-cursos.js#L371) · [intranet-alumne-actual/IntranetAlumne.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-alumne-actual/IntranetAlumne.php#L1919).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-16 · Accedir a la intranet i gestionar credencials del perfil

- **Prioritat:** P1 (ordre de documentació proposat).
- **Actor:** Personal intern; variants alumne/tutor delegades al campus.
- **Disparador:** Inicia/tanca sessió o canvia contrasenya.
- **Resultat a especificar:** Sessió i canvi de credencials amb permisos i errors definits.
- **Buit:** UC-99/102 són límits de permisos. Cal completar el flux de sessió/perfil; no inventar un registre autònom d’alumnes perquè depenen de Moodle.
- **Fonts:** [intranet-actual/pagina.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/pagina.php#L1) · [intranet-actual/perfil-info.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/perfil-info.php#L1) · [intranet-actual/js/perfil-info.js](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/js/perfil-info.js#L1).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-17 · Comprovar recursos gràfics del catàleg

- **Prioritat:** P2 (ordre de documentació proposat).
- **Actor:** Equip de continguts.
- **Disparador:** Prepara o revisa les imatges d’un curs.
- **Resultat a especificar:** Detecta imatges disponibles o pendents i sap quina acció cal fer.
- **Buit:** El recorregut llegit consulta/prepara imatges. No acredita un CMS complet de pujada/edició ni els sliders esborrany.
- **Fonts:** [intranet-actual/web-creacio-curs-imatges.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/web-creacio-curs-imatges.php#L1) · [intranet-actual/Intranet.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/intranet-actual/Intranet.php#L31368).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

### GAP-18 · Gestionar preferències de galetes i analítica

- **Prioritat:** P2 (ordre de documentació proposat).
- **Actor:** Visitant.
- **Disparador:** Accepta o modifica preferències del navegador.
- **Resultat a especificar:** Preferència i càrrega de serveis coherents, amb revisió posterior definida.
- **Buit:** UC-125 tracta comunicacions comercials. Cal cobertura de preferències del navegador diferenciada; això és una proposta funcional, no una auditoria legal.
- **Fonts:** [web-actual/index.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/index.php#L7) · [web-actual/pagina.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/codi-drive/web-actual/pagina.php#L7).
- **Feina:** fitxa funcional ACTUAL/FINAL, activitats, seqüència, classes/dades, permisos, errors, criteris d’acceptació i traça amb les pantalles. Auditar després el codi i les proves; la presència de codi legacy no implica haver d’implementar-ho tot de nou.

## 10 ampliacions d’UC existents

| ID | Àmbit | Casos | Què falta completar |
| --- | --- | --- | --- |
| AMP-01 | Manteniment inicial de cursos i edicions | UC-114, UC-127 | Afegir alta inicial, importació d’edicions, ordre, dades d’aula i errors de fitxer. UC-114 cobreix especialment el canvi amb operacions obertes. |
| AMP-02 | Avisos acadèmics i comprovacions abans de començar | UC-43, UC-58, UC-126, UC-129 | Traçar avisos d’inici, secretaria, suport, IA, tancament, foto i correus divergents. Definir destinataris, reenviaments i què queda registrat. |
| AMP-03 | Honoraris i situació laboral del col·laborador | UC-65, UC-66, UC-99 | Vincular estat laboral, consulta i gestió de cobraments; contrastar les pantalles noves amb el circuit procedimental antic. Els cossos buits no acrediten gestió acabada. |
| AMP-04 | Consulta d’alumnes per un tutor | UC-42, UC-99, UC-102 | Afegir visibilitat restringida a cursos/alumnes assignats, camps permesos i enllaç al campus. |
| AMP-05 | Els meus cursos: consulta i pagament | UC-61, UC-102, UC-124, UC-129 | Traçar cada botó: informació de curs, accés al campus, estat, pagament i compartir enllaç. L’accés individual AO queda a GAP-15. |
| AMP-06 | CDD i variants del catàleg comercial | UC-14, UC-14a, UC-14b, UC-15, UC-106, UC-109, UC-114, UC-115, UC-122 | Explicitar CDD, estiu i subvencionats en els casos aplicables; la descoberta pública queda a GAP-01. |
| AMP-07 | Consentiment a totes les entrades | UC-125 | Reconciliar peu de web, subscripcions dels portals, formularis i trobades amb consentiment/revocació i evidència. No duplicar automàticament la subscripció del tastet. |
| AMP-08 | Accions de la fitxa d’alumne i pagaments | UC-01, UC-02, UC-04, UC-07, UC-21, UC-22, UC-23, UC-25, UC-26, UC-27, UC-28, UC-29, UC-42, UC-62, UC-70, UC-71, UC-72, UC-90, UC-94, UC-120 | Conservar traça separada per cada acció/modal i variant de pagador, factura, canvi, baixa i descompte. El fet d’assignar diversos UC a la pantalla no la tanca. |
| AMP-09 | Retorns i rutes del cobrament web | UC-03, UC-14, UC-17, UC-50, UC-51, UC-61, UC-63, UC-68 | Confirmar homòlegs web/pay, retorn OK/KO, origen autoritatiu i ruta efectiva desplegada. |
| AMP-10 | Certificat i avisos de certificació | UC-43, UC-95, UC-124, UC-129 | Enllaçar el nou procés de certificació amb les condicions econòmiques i les rutes virtuals d’avís. |

## 2 casos documentats que cal formalitzar

| ID de revisió | Peça | Feina | Font existent |
| --- | --- | --- | --- |
| FOR-01 | Preparar CSV d’alumnes per a Moodle | Registrar al catàleg, assignar ID i completar traça amb UC-113/129; conservar els diagrames que ja existeixen. | [Fitxa/activitats](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/documentacio/07-uml-integrat/uc-moodle-pujada-alumnes-fitxa-activitats.md) |
| FOR-02 | Preparar CSV massiu d’aules obertes | Registrar al catàleg i vincular la fitxa funcional. Respectar l’abast acordat: el CSV no inclou la pujada posterior al campus. | [Fitxa/activitats](https://github.com/orgmeriemprismacat-del/verifactu/blob/d3fcc829c319b27ec97d8e02d1cf800ec953739b/documentacio/07-uml-integrat/uc-moodle-aules-obertes-fitxa-activitats.md) |

## Abans de documentar esborranys

- Definir l’objectiu de «Cursos no realitzats», les pantalles d’imatges/sliders, les dades del tutor i el resum de trobades. Hi ha carcasses o mètodes buits.
- Confirmar el recorregut d’alta de curs i el de gestió d’honoraris: no és suficient que existeixi el fitxer PHP.
- Resoldre les rutes públiques a destinacions absents descrites a [rutes-web.md](rutes-web.md). No es conclou que estiguin trencades en producció sense veure la configuració desplegada.

## Ordre proposat

1. Formalitzar FOR-01/02 i documentar GAP-04/05/06/07/08/15: matrícula, tancament, avaluació i certificat.
2. GAP-09/10/11/12 i AMP-03/04: treball del tutor, revisions i permisos.
3. GAP-01/02/03/16 i ampliacions d’entrades web/portals.
4. GAP-13/14/17/18: planificació, estadístiques, imatges i preferències.
5. Per cada peça: auditoria de codi → ajustar implementació on calgui → proves del recorregut → comprovació d’entorn → tancament amb evidència.
