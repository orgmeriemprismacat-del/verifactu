# DEC-CUR010-FAC044-FI-CIRCUIT-2026-12-28-01 · Continuïtat del propietari FAC044 i finalització CUR-010

- Data: 28/12/2026.
- Estat: ACORDADA / IMPLEMENTADA en codi candidat; contractes locals PROVATS; DEV, PRE, PROD, MySQL/HTTP/Moodle/SMTP i desplegament NV.
- Aprovació: Meriem demana explícitament revisar tots els bloquejos de codi abans d'una altra prova, integrar amb main, mantenir mode transitori i no activar flags.
- Abast: CUR-010, AL-012 i el handoff existent FAC-044; complementa DEC-CUR010-UC006-AUTORITAT-ARREL-2026-12-28-01. SUPERADA PARCIALMENT la composició del handoff ordinari per l'endpoint de projecció privat independent, només per l'arrel HMAC de CUR010. Els fluxos independents de FAC044 no canvien.

## Motiu i resolució

El coordinador HMAC ja posseeix una admissió, actor, cens i leases acreditats, però el fill ordinari després de l'ACK UC006 invocava encara el propietari de projecció FAC044 independent, amb la seva configuració/reconciliació separada. Ara l'INTRA usa dues accions HMAC acotades: `ordinary_fac044_scope` i `ordinary_fac044`. PAY valida el fill ORDINARY en fase COMPLETE i estat X, digest del journal, ACL FAC044, gates de negoci originals, totes les edicions i locks dels membres IDPAG (inclosa cadena C històrica exacta), absència de projeccions/escriptures pendents i bloqueig CURS/WITHDRAWAL de l'actor original. El mateix receptor `CourseCancellationPendingDecision::executeCommittedChild` verifica casos, documents, fons i reserva original i emet ACK dins la mateixa transacció. Relectura del rebut original en reintents, cap retorn nou. Només s'admet la disposició ordinària zero sense factura, no cobrada ja rectificada, reserva completa nativa o reserva històrica completa acreditada; la resta conserva revisió independent. No es passa la configuració privada de retorns ni s'afegeix cap flag o grant.

Altres dos bloquejos: MySQL pot reordenar claus d'objectes JSON del rebut acadèmic especialista; comparació exacta de contingut i tipus i restauració de l'ordre de prova per PACK/GRUP/USOC/REGAL. En recuperació de lot, la baixa d'una matrícula germana pot canviar el booleà privat more; es conserva el digest i el context original d'avís individual suprimit, es verifica la resta de la identitat i no es relaxa la baixa individual.

Diagnòstics FAC044 acotats i origen PAY (nom de fitxer i línia) només a l'actor Developer; cap SQL/dada privada exposats. Els fets independents segueixen governant els passos de baixa, ACK d'edició, aula/tutor i avisos. Un commit incert sense rebut o qualsevol evidència monetària/fiscal real insuficient segueix en revisió, mai en èxit fictici.

Alternatives descartades: activar flags nous, saltar ACL o la prova de diners, crear un expedient duplicat, eliminar els marcadors o reprendre una referència nova. Cap DDL/cron/trigger, ni execució de l'operació a DEV. L'acreditació de concurrència física continua ajornada per instrucció prèvia de Meriem; no hi ha certificació operativa.

## Evidència local
- PHP WASM lint dels fitxers modificats.
- 2 contractes finals (cur010-final-owner-no-db.php i cur010-final-circuit-no-db.php) PASS, incloses proves negatives de família, identitat, JSON, digest, transport i referència.
- 10 suites PHP de regressió CUR010 i cur010-workspace-regression.cjs PASS (sense BD real, HTTP ni operació econòmica).
- Risc residual: verificar amb arrel original al DEV després de transferir PAY i INTRA del mateix main; proves reals de SIF/WEB, Moodle, SMTP i finalització no executades. No repetir com anul·lació nova ni inferir la finalització d'un ACK absent.

## Desplegament
PAY primer: sif/public/api/courses/course-status.php (DocumentRoot public/api/courses), sif/src/Service/{Cur010HmacEconomics,Cur010NativeEconomics,CourseCancellationOrdinaryFac044}.php. INTRA després: intranet/app/{SifInternalApiClient,Cur010CommandDiagnostics,IntranetCancellationCommand,Cur010IntranetEconomicPort,Cur010IntranetBatchOwner,CourseStatusExecutionBridge,CourseCancellationBatchExecutor}.php. Desplegar també les dependències de les PR prèvies no transferides; no copiar secrets ni activar cap flag. 
