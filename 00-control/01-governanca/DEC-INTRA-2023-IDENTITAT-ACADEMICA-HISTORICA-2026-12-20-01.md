# DEC-INTRA-2023-IDENTITAT-ACADEMICA-HISTORICA-2026-12-20-01

**ACORDADA expressament el 20/12/2026** per Meriem: «confirmo aquest criteri i  acaba amb la implementacio». #2023, PR #2206.

## Criteri
Per a matrícules pagades, facturades o amb vincles econòmics històrics, habilitar la correcció de la identitat acadèmica en un circuit separat preservant íntegrament el DNI fiscal original, IDPAG i titularitat i procedència dels diners. No és una rectificació fiscal, fusió d'alumnes ni reassignació de pagaments. Una fitxa general identifica l'última matrícula, no totes les seves inscripcions. Les altres inscripcions es corregeixen individualment. Els documents previs no es reescriuen.

## Implementació candidata
- Historial append-only per ID de matrícula i revisió, ancorat al DNI, correu, tipus de document, país, data d'inscripció i IDPAG històrics; actor, motiu i data. Proposta SQL manual DEV, no executada.
- Cerca antiga i nova; resultat conserva la clau històrica i presenta la correcció en la fitxa i el modal. No es passa el DNI acadèmic als motors econòmics, PAY, Moodle ni altres lectors legacy.
- Certificats acadèmics nous amb el DNI corregit quan consti projecció validada; plantilla original, observacions OBS CERT i revisió verificades abans de descarregar. No alterar certificats ja emesos.
- Dues portes DEV desactivades per defecte: INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED i INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED. La porta de lectura és prerequisit de l'escriptura. Amb lectura habilitada, l'editor directe anterior queda inhabilitat i s'utilitza el circuit separat per a qualsevol matrícula; així no es poden invalidar projeccions amb aquell editor. Mantenir lectura habilitada després del primer registre; per aturar escriptura només deshabilitar escriptura. Cap canvi de configuració en aquesta PR.
- Connexió dedicada INTRA_ACADEMIC_PROJECTION_DEV_DSN/USER/PASSWORD, secret INTRA_ACADEMIC_PROJECTION_AUDIT_KEY mínim 32 bytes. Mateix primari WEB/INTRA, InnoDB MySQL 8.0.22+, SELECT a inscripcions, SELECT/INSERT exclusivament a historial; lector WEB SELECT a historial. Revisar longituds i col·lacions amb esquema real abans de crear. Cap dret d'actualització o supressió, ni sobre SIF/INTRA. Configurar lectura/escriptura de manera coherent en tots els processos i drenar editor directe previ abans de qualsevol futura activació.
- Tiquet HMAC de cinc minuts, bloqueig comú, comprovació d'ancora i revisió, relectura i col·lisió documental; canvi aliè de l'ancora requereix conciliació i bloqueja lectura/edició afectada. Correu compartit no fusiona identitats.
- No s'ha definit la propagació a matrícula nova, Moodle, PAY o missatgeria històrica; expressament fora d'aquesta correcció local. No es modifica el motor econòmic, canvi de curs, baixes, devolucions V5 ni IDPAG. Sense saldos ni moneder.

## Validació pendent
Executar PHP, MySQL amb usuaris mínims, concurrència real entre revisió/certificat/operació WEB, verificació de dades històriques intactes, ACL, certificat PDF de cada format, visual HTML de referència, regressió amb gates apagats. No desplegar ni activar flags, no aplicar SQL, no fer merge. Proves de codi i simulacions locals no equivalen a homologació DEV.

### Actualització 20/12/2026 — compatibilitat de la font legacy i integració
[DEC-INTRA-CONSULTA-2206-INTEGRACIO-2026-12-20-01](DEC-INTRA-CONSULTA-2206-INTEGRACIO-2026-12-20-01.md) supera parcialment el prerequisit InnoDB per a `inscripcions` (no per al journal). Amb MyISAM, LOCK TABLES a WEB DEV per al compte dedicat: només READ de la font i WRITE del journal amb SELECT/INSERT, cap permís DML sobre la font. Si la classificació no existeix, queda NULL; cap ALTER de la font. S'afegeixen readback, CAS d'àncora i empremta de la preview de certificat. Sense execució DDL ni flags. Pendent validar en MySQL real.
