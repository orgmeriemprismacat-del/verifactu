# DEC-CUR010-DESAMENT-TRANSITORI-2026-12-25-01 — Connexió preparada de desament

**Aprovació:** Meriem, 25/12/2026, demana acabar el circuit de desament i enviament dels canvis d'estat i integrar-ho a main, mantenint mode transitori i sense activar cap flag.

**Abast:** CUR-010. Complementa DEC-CUR010-INTEGRACIO-2026-12-21-01 i DEC-CUR010-COMUNICACIONS-POSTCOMMIT-2026-12-16-01 exclusivament en l'encaix de codi i autorització de fusió. No autoritza cap escriptura real, correu natural, desplegament, migració o canvi monetari. Preserva els propietaris de baixes, FAC044, PAY, els locks, els rebuts i el mode transitori.

**Implementació tècnica:** una única frontera de desament, amb gate DEV explícit OFF per defecte i factory fixa privada pinada per SHA-256, que només el propietari de desplegament pot provisionar. La ruta de lectura d'impacte continua separada i no pot escriure. El POST torna a qualificar sessió, ACL READ+WRITE, origen i CSRF abans de construir el runtime. La presència del fitxer o el seu hash no acredita els locks ni la qualificació del hosting. No es concedeix accés directe SIF des de la Intranet ni es dona per existent una factory que encara no ha estat provisionada.

**Motiu:** connectar de manera segura la UI i el controlador amb els serveis privats ja integrats, sense saltar els controls de concurrència. Alternatives descartades: restaurar l'SQL/SMTP legacy; invocar un runtime amb closures de readiness fictícies; activar el gate per defecte; fer que el navegador decideixi l'autorització.

**Estat:** implementat el handoff de codi; propietari real de composició i prova all-channel pendents, NO GO operatiu. Vegeu [dossier](../../intranet/docs/course-status-execution-bridge-20261225.md).

**Continuació tècnica (25/12):** plantilla versionada del propietari privat i composició concreta amb el mutex SIF canònic, sense crear cap flag ni modificar secrets. Revalidació del fence en staging, commit i comunicacions postcommit; les sessions s'han de provisionar pel propietari co-localitzat després de qualificar grants i totes les entrades. La plantilla no és una credencial SIF de la Intranet pública ni un GO. Es preserva l'exclusió dels especialistes que encara no tenen handoff verificat.

**Continuació tècnica (25/12):** barrera WEB candidata sobre la fila de l’edició, abans de congelar el cens, amb exclusió persistent fins a reconciliació del root SIF original. S'afegeixen els ingressos natius d'USOC, REGAL i canvi de pagador GRUP al mutex existent; els fills amb autoritat econòmica especialitzada queden identificats i no executen UC006 ordinària. Cap nova regla econòmica, cap canvi de secrets i cap DDL executat. Documentació i limitacions: [qualificació de concurrència i especialistes](../../intranet/docs/course-status-specialist-concurrency-20261225.md).
