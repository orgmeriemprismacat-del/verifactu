# DEC-INTRA-UC004-CONTACT-PREVIEW-2026-12-27-01 — Contacte puntual i previsualització UC004

**ACORDADA expressament per Meriem el 27/12/2026:** «doncs implementa aquestes quatre correccions, resol l'error de previsualització i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.» Vol canviar el correu de responsable només per aquesta factura sense desar la fitxa.

**Abast FAC-009 / UC004 i diagnòstic ACC-001.** La fitxa continua sent la font autoritativa del receptor fiscal. Contacte de comunicacions editable per factura (nom, cognoms, correu vàlid); el desament permanent continua explícit i exigeix la revisió/ACL/escriptor de manteniment. El lector del contacte de l'entitat és independent del writer. V6 només quan hi ha sobreescriptura puntual, V5 per defecte, V1–V4 preservades. Contacte normalitzat, signat i congelat al context UC004 i al correu de lliurament del payload; la mateixa acceptació fiscal i decisió de correu exigeixen el fingerprint actual. No altera NIF, adreça, import, cobrament, línia agrupada ni vinculacions individuals. No s'obren UC004 extern o altres terminals. Es descarten modificar el mestre per força, acceptar un contacte que PAY hagi descartat, o fer servir un destinatari mutable després de l'emissió.

**Previsualització:** el signador DEV queda limitat a la ruta exacta UC004 i accions preview/confirm; no depèn de la configuració de transport dels altres apartats. PAY no construeix emissor fiscal/seqüència/adapter PDF per a preview. Continua autenticant, carregant WEB/INTRA i consultant cobertura SIF; cobertura desconeguda o matrícula reclamada mai equival a lliure. Es manté el gate de release, mode transitori i AEAT. El reintent conserva entrada, invalida el fingerprint i exigeix nova acceptació. No es creen factures ni correus de prova en hosting. No es modifica el shell.

**Diagnòstic:** el log del 27/12 mostra claus PAY fora de l'allowlist INTRA; no demostra l'arrel del 502 de previsualització. S'ha detectat un defecte concret de dependència prematura del generador PDF (pot llançar si la versió no està configurada) i del constructor multiterminal del signador. No s'atribueix l'error físic a una causa no observada. Referència de 16 hex derivada del request-id HMAC; INTRA `INTRA_UC004_PAY_FAIL` i PAY `SIF_UC004_FAIL` amb fase, codi i SQLSTATE quan disponible, sense secrets, SQL complet, correus ni DNI. Els errors de confirmació demanen conciliar el resultat abans de repetir. No hi ha fallback a PRE/PROD ni a un emissor llegat.

Les sis claus són propietat PAY, **no s'importen a INTRA**. La classificació `INTRA_RUNTIME_PAY_ONLY_KEYS_IGNORED` les agrupa sense mostrar valors. Treure-les del runtime privat INTRA si hi són; deixar els valors PAY existents intactes. No copiar claus ni modificar configuració efectiva:
- SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED
- SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED
- SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED
- SIF_PAYMENT_RECONCILE_ROLES
- SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED
- SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED

**Provat localment:** PHP WASM lint 12 fitxers PHP, Node syntax; 20 comprovacions de contracte i SQLite (inclòs esborrany de correu real, cobertura desconeguda i fingerprint alterat); 17 comprovacions agrupades, 77 de frontera de petició, 14 de vista inicial, 3 de JS amb seams i test de runtime aïllat. No són proves HTTP/hosting, MySQL, emissió real, SMTP, PDF ni AEAT. Desplegar PAY i INTRA de la mateixa versió abans de provar V6, revisar la resposta Network / logs dels dos hosts amb la referència si persisteix. **NV físic**, sense canvis de secrets, flags, migracions, permisos o desplegament. No obrir cap porta per superar una fallada.
