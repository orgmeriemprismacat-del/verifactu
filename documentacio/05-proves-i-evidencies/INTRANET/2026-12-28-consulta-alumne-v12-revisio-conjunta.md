# Consulta alumne V12 — revisió conjunta de pantalla principal i canals de lectura (28/12/2026)

Abast: pantalla principal, accessos de lectura contextual i dependències directes. Seguiment dels acords DEC-INTRA-CONSULTA-ALUMNE-V12-ROW-WALLET-2026-12-28-01 i DEC-INTRA-CONSULTA-ALUMNE-DEV-READ-DB-2026-12-28-01. No s'autoritzen noves operacions, canvi de rols, ampliació de l'excepció de compte compartit, flags, migracions, emissió fiscal ni canvis de dades. Els propietaris de baixes, canvis, pagador i traspassos conserven els seus controls.

## Auditoria de paritat

| Element verificat en codi / maqueta | Resultat i límit |
| --- | --- |
| Shell, cercador i cerca avançada | Shell comú i menú accessible; NIF, email, cognoms, telèfon; cerca avançada incorpora nom. Estat de cerca després del formulari. |
| Fitxa i inscripcions | Grup i vista conjunta, plegats, observacions, tipus i estats textuals. Els SVG V12 amplis de #2532 i botons de 43 px es mantenen; no validar mida efectiva fins veure el CSS i JS servits. |
| Targeta inferior | UC042 global inferior eliminat a #2532; consulta econòmica contextual preservada. UC111 prom. docent novell independent. |
| Expedients per fila | Nou: estat i imports atribuïts pendents de retornar, decidir o autoritzar, colors diferents i accés contextual. Els expedients compartits no mostren import individual. L'autorització pendent no és saldo. |
| Disponibilitat individual | Nou: l'ACL signada de Consulta alumne i Gestió de devolucions es comprova en les dues rutes de la BD INTRA. FAC044_READ signat continua obligatori, no és un rol numèric. No es llegeixen llistes de rols SIF paral·leles en aquesta acció. Els imports provenen del mateix propietari de saldo/fence i reserves. Zero acreditat no genera distintiu; REVIEW no es converteix en zero. REGAL és dret, no diners. |
| Incidències de disponibilitat | Nou: motius acotats OWNER_DISABLED, FENCE_DISABLED i EVIDENCE_UNRECONCILED; una fallada global acreditada atura les consultes encara en cua, una incidència individual no; mantenir cancel·lació i protecció de resposta tardana. 403 del wallet es conserva (no es transforma en 503). Errors de configuració o connexió mantenen error HTTP i log segur. |
| Factures i historial de matrícula | Nou: acció HMAC explícita student_consultation_documents amb ACL actual de Consulta alumne i Factura, projecció només de documents de la matrícula. Historial econòmic usa student_consultation_summary. Conserva els contractes anteriors d'altres clients i UC007/UC080. |
| Deute i diners en altres inscripcions de V12 | **Pendent de font individual acreditada transversal**: no inferir que el color vermell, la suma WEB A_PAGAR/PAGAMENT, una factura compartida o una reserva siguin deute actual de matrícula. Els diners disponibles es mostren a la inscripció titular; no oferir un traspàs sobre un destí no acreditat. |
| Informació/Canvi/Baixa/Pagador/Gestió de diners/Certificat | Accions contextuals i contractes existents revisats amb les suites; no revalidació funcional de tots els propietaris en aquest abast. |

## Què pot continuar bloquejant DEV (sense activar res)

- UC111 i lectura econòmica: ACL de BD INTRA, credencials WEB/INTRA existents, esquema, sessió només lectura i el transport HMAC; no suprimir la separació acordada de credencials fora dels propietaris explícitament autoritzats. Si torna un 502, cal el log PAY correlacionat amb **reason** i errno, no només el log INTRA.
- Lectura de diners: les portes de lectura existents INTRA_PENDING_REFUNDS_DEV, SIF_PENDING_REFUNDS_DEV, SIF_UC042_ECONOMIC_UI_ENABLED i SIF_STUDENT_ECONOMIC_READ_ENABLED han d'estar configurades per aquesta ruta. La disponibilitat nativa actual requereix també SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV, la barrera transversal coherent (SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV, SIF_REDSYS_COURSE_CUTOVER_ENABLED, SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED i entorn fiscal transitori), contractes privats autoritzats, conciliació de rebuts, lots, titularitats, reserves i protecció completes. **No activar el fence ni el cutover per veure un import a la pantalla.** Si estan deshabilitats o no acreditats, no hi ha import transferible verificat. No activar res amb aquesta entrega; la separació d'un futur lector autònom requereix una prova equivalent de consistència, no un fallback WEB.
- L'accés a DEV disponible per a l'auditoria es va quedar amb una pantalla prèvia i en recarregar va retornar HTTP 401. No es proclama verificació visual d'aquesta candidata ni disponibilitat real de diners ni promoció. Les proves físiques requereixen tornar a autenticar l'usuari de QA.

## Paquet coordinat / control d'acceptació

INTRA (relatiu a intranet/): app/pages/alumnes-mostrar-alumne.php, public/js/alumnes-mostrar-alumne.js, public/css/alumnes-mostrar-alumne.css, app/SifInternalApiClient.php, app/IntranetEnrollmentEconomicHistory.php, app/IntranetEnrollmentWalletReader.php, app/PendingRefundInbox.php.

PAY (relatiu a sif/): public/api/students/economics.php, public/api/payments/pending-refunds.php, src/Service/StudentConsultationSectionAcl.php, src/Service/StudentWalletSummary.php. Es pressuposen les dependències del main anterior (ConnectionFactory i lector de consulta DEV ja integrats); no tornar a desplegar una barreja de revisions.

1. Abans del següent desplegament, verificar tots els fitxers del mateix commit de main en ambdós canals, sense copiar secrets ni modificar flags. Confirmar que els dos assets de Consulta alumne tenen el sufix **outline-row-wallet-acl-20261228**; recàrrega sense memòria cau només després de comprovar la versió servida.
2. Amb sessió QA, només lectura: cerca sense resultats, amb una i amb diverses coincidències; cerca normal/avançada; fitxa autoritzada, notes, grups i vista conjunta, contrast de mida real d'icones i colors amb V12; provar amb amplada reduïda.
3. Promoció docent novell: resposta carregada/absència real d'informació o error amb referència, mai import fictici. Per un expedient individual i un compartit, confirmar els imports atribuïts i els badges correctes. Per disponibilitat: matrícula amb saldo acreditat, una amb zero, una amb reserva, una amb motiu REVIEW i una REGAL si hi ha casos disponibles sense crear dades.
4. Consulta factures de la matrícula: via contextual amb resposta seleccionada; verificar permís de Consulta + Factura, denegació quan manca un, PDF autoritzat i error contextual si no està disponible. No enviar correu ni generar documents.
5. Conservar les evidències reals (HTTP, refs, captures sense dades personals, verificació de l'asset). No declarar complet fins que passen les proves reals; si falta un cas positiu acreditat, registrar-lo com a NV.

## Proves locals

22 scripts Node de Consulta alumne executats amb els fitxers locals de regressió, 20 amb contracte/proves funcionals o estàtiques, 2 fixtures visuals omeses (no Chromium/jQuery disponibles); la fixture incoming també informa que el navegador no s'ha demanat. La suite de seguretat de DEV, revisada amb les dues versions d'asset, 95 PASS. PHP WASM: lint de PHP modificats, ACL de lectures amb dobles PDO i grants separats (inclòs rol zero), transport d'accions signades, projecció Wallet 52 assercions. No MySQL real, no Apache/Comvive, no execució de mutacions. Estat: codi candidat integrable, verificació HTTP i visual real NV.
