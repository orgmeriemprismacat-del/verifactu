# Comptes WEB dedicats en PRE/PROD (mode transitori)

Implementació preparada per la frontera de concurrència de #2241/#2242, **no activada**. No hi ha cap flag nou ni cap canvi de valor. Només s'aplica quan es demana la frontera existent; les dues banderes han de ser 1 i AEAT i QR 0. Si falta una prova, 503 sense fallback a un usuari compartit. Les validacions de negoci, ACL, restriccions d'entorn, locks i confirmacions SIF anteriors es mantenen.

| Perfil | Propietari / punt d'entrada | Escriptura |
|---|---|---|
| LEGACY_SHARED | WEB / INTRA connexió ordinària | SELECT i subconjunt acadèmic opcional, sense INSERT ni allocator; es rebutgen grants amplis |
| ENROLLMENT | WEB curs, pack, grup, afiliat, taller | Alta i receipts/snapshots comercials; mailing, poblacions, ús de promoció; sense UPDATE econòmic de matrícula |
| GIFT_RESERVATION | WEB RegalCurs | INSERT regal; sense FACT_REL/USAT |
| GIFT_REDEMPTION | WEB bescanvi | INSERT matrícula vinculada sota prova existent; cap actualització de pagament/regal |
| SENSITIVE_ENROLLMENT | WEB UC020b | Alta pendent i receipt, valor de pagament inicial zero segons el servei |
| ENROLLMENT_JOURNAL | WEB UC106 | Journal independent |
| WEB_ALLOCATOR / INTRA_ALLOCATOR | WEB / INTRA | Només UPDATE LAST_IDPAG; mateixa seqüència i lock de sessió |
| EQUAL_CHANGE | INTRA canvi mateix preu | Alta destí, baixa acadèmica origen i journal; pagament zero i referència prèvia segons el servei |
| CERTIFICATE | INTRA certificat | UPDATE OBS CERT |
| CANCELLATION / USOC_CHANGE | INTRA baixa / canvi USOC | Projecció acadèmica pròpia, USOC amb la seva projecció de pagament protegida |
| DISCOUNT_DOCUMENTARY | PAY UC116 | Projecció documental i TIPUS_DESC/VALID_DESC/A_PAGAR |
| DISCOUNT_SENSITIVE | PAY UC020b | Projecció i receipt de verificació |
| DISCOUNT_NOVICE | INTRA UC111 | VALIDAT només |

Per als wrappers de WEB i INTRA: `SIF_TRANSITIONAL_<PERFIL>_<PRE|PROD>_USER/PASSWORD` al fitxer privat de cada canal; host/base/port del lector existent. L'allocator utilitza la credencial pròpia, no la de l'alta. UC116, UC020b projecció i UC111 conserven les seves credencials dedicades existents i les acrediten amb el perfil. UC006 conserva `SIF_ENROLLMENT_CANCELLATION_WEB_*`; la variant USOC fa servir CANCELLATION separat. No reutilitzar usuari o secret entre perfils, entorns o lector.

`transitional-dedicated-web-writers.sql.example`: SQL íntegrament comentat, només referència. Inspeccionar els grants de tots els usuaris reals i els rols heretats, triggers i procediments. No aplicar el fitxer ni revocar indiscriminadament els comptes actuals. Auditar amb `php sif/scripts/audit-transitional-db-grants.php web ENROLLMENT` (o perfil de la taula), amb `AUDIT_DB_*` privat, sense secrets al log, URL ni repositori. L'auditor no necessita la frontera activa.

## Pendents de qualificació (NO-GO)
- Les rutes genèriques de `Intranet.php`, els mutadors dinàmics i els comptes antics de WEB/PAY/Intranet encara requereixen inventari complet i prova de revocació; no s'han de passar a un perfil dedicat per evitar el tripwire. La sessió compartida també acredita els grants reals mitjançant LEGACY_SHARED (només lectura + subconjunt acadèmic); no es poden reusar els comptes antics amb permisos amplis sota la frontera. Els circuits només DEV segueixen limitats (per exemple CourseOutcomeWriter i correcció d'identitat); les variants UC006/USOC amb gate de DEV/TEST/PRE no queden obertes a PROD per aquesta feina.
- Les concessions exactes són el contracte del codi revisat, no una acreditació de l'esquema real. Cal revisar els noms de taula/columna i els motors en PRE i PROD, executar l'auditor per credencial, proves de DML negatiu (sobre còpia aïllada), alta/replay/rollback i les carreres creuades. Revisar també qualsevol worker separat de lliurament d'outbox abans d'autoritzar-li UPDATE.
- Sense BD real ni desplegament en aquesta revisió. No qualificar ni activar la frontera, AEAT, QR, SMTP, TPV o crons. 


## DEV (25/12/2026)
Els perfils anteriors també tenen variant DEV (`web_dev`) i credencials `SIF_TRANSITIONAL_<PERFIL>_DEV_USER/PASSWORD`, sota la tríada i AEAT/QR 0. No es qualifiquen per defecte. [Guia DEV](../../../documentacio/07-operacio-i-desplegaments/DEV-TRES-FLAGS-TRANSVERSALS-2026-12-25.md).

### UC047: resum versionat

El perfil `invoice_summary` de `TransitionalWebGrantBoundary` conserva SELECT i UPDATE dels camps legacy ja autoritzats. Per al journal WEB versionat necessita també INSERT per columna a `sif_legacy_summary_history` i `sif_legacy_summary_state`, i UPDATE només de VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY, UPDATED_AT a `sif_legacy_summary_state`. No UPDATE ni DELETE de la història, ni DML a `FACT_REL`/`USAT`. Vegeu `transitional-pre-prod.sql.example` (DEV/PRE/PROD, exemples comentats). DDL i permisos efectius a verificar a la migració; cap instrucció d'execució automàtica.

### UC071 canvi de curs (només DEV)

S'apliquen dos perfils lògics quan la tríada DEV i AEAT/QR=0 estan verificats. No s'autoritza cap variant PRE/PROD. El perfil INTRA reutilitza el compte WEB existent segons [DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01.md); la frontera de l'aplicació continua exigida.

| Perfil | Propietari | Escriptura |
|---|---|---|
| COURSE_CHANGE_INTRA | Secretaria, preparació i confirmació, alta destí amb PAGAMENT inicial zero, Moodle i avisos impagats | INSERT request/diari/matrícula filtrada; UPDATE checkpoints propis, tancament acadèmic; registre d'avisos. L'allocator segueix separat. |
| COURSE_CHANGE_SIF | SIF UC071 i avisos pagats | UPDATE marker/checkpoints, tancament i fraccionat, registre d'avisos; sense INSERT matrícula ni UPDATE econòmic de matrícula. |

El perfil INTRA usa el bundle existent INTRA_LEGACY_WEB_DB_*; sense secrets nous. Qualifica cada PDO/mysqli amb identitat i schema reals, sessió estricta i EXPLAIN de 15 DML exactes. El catàleg SQL de grants queda com a referència de privilegis més estrets; l'allowlist d'aplicació no equival a una frontera física de privilegis del compte reutilitzat. El perfil SIF conserva SIF_UC071_WEB_WRITE_DSN/USER/PASSWORD i SHOW GRANTS, amb el mateix DSN WEB DEV i credencials independents del lector. Les dues vies no poden actualitzar PAGAMENT, A_PAGAR, IDPAG ni FACTURA_RELACIONADA. El PAGAMENT inicial zero en un INSERT no és una projecció de cobrament; la projecció posterior continua amb el seu compte i lease #1986. No hi ha ni saldo ni moneder.

La plantilla comentada no és una concessió real; el perfil INTRA ha d'acreditar els permisos existents per al catàleg natiu, sense crear compte, i el perfil SIF conserva la seva qualificació. No s'han activat flags, permisos ni migracions.

### 28/12/2026 — propietat INTRA d'avisos i condicions (DEV)

[Decisió i tall coordinat](../../../00-control/01-governanca/DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01.md). Els dos perfils UC071 conserven la sessió WEB i només tenen l'excepció explicitada a `intra_dev.intra_course_change_notice_2007`; els grants d'escriptura de l'origen WEB ja no són vàlids. SELECT per taula i mateix conjunt de columnes d'INSERT/UPDATE. Es manté FOR UPDATE al terminal, el mateix MySQL/InnoDB i el claim CAS durable. No accés ampli a INTRA.

El propietari `COURSE_TERMS` PAY DEV reutilitza el compte `SIF_LEGACY_DB_*` i verifica el servidor físic amb la sessió de lectura `SIF_LEGACY_INTRANET_DB_*`. No cal un compte ni secrets nous. El perfil SQL `COURSE_TERMS` queda com a referència de privilegis mínims, no requisit d'independència ni acreditació de grants exactes del compte existent. Només cal concedir els permisos de taula/columna que faltin a l'usuari WEB existent; no ampliar a tota INTRA. Una única transacció WEB/INTRA, comprovació de DML amb EXPLAIN, SQL fix i llista de sentències d'escriptura al propietari; fonts privades de prova continuen sent codi servidor de confiança. Gate original, coherència de frontera, AEAT/QR OFF, tall amb font WEB arxivada i PRE/PROD denegats. No s'activa cap flag ni s'executen grants amb aquesta PR.


### 30/12/2026 · excepció WEB DEV confirmada

[DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01](../../../00-control/01-governanca/DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01.md) permet reutilitzar el bundle WEB canònic només als cinc perfils lògics ENROLLMENT, ENROLLMENT_JOURNAL, WEB_ALLOCATOR, GIFT_RESERVATION i GIFT_REDEMPTION al layout WEB DEV. No equival a aïllament físic; SQL acotat i qualificació de sessió/EXPLAIN, compte dedicat diferent conserva frontera original, absència en altres entorns continua bloquejada. Sense canvis de grants ni flags. PAY i INTRA no adopten aquesta excepció.

## 30/12/2026 · CERTIFICATE INTRA DEV

[DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01](../../../00-control/01-governanca/DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01.md): només CERTIFICATE d'INTRA DEV adopta el bundle `INTRA_LEGACY_WEB_DB_*` existent. No requereix `SIF_TRANSITIONAL_CERTIFICATE_DEV_USER/PASSWORD`; no crea comptes ni grants, no permet fallback. Compte físic pot tenir permisos més amplis: la sessió privada restringeix la mutació a les dues variants CAS originals de `inscripcions.OBS CERT`, verifica schema, principal, estat de sessió i EXPLAIN natiu sense escriptura. PRE/PROD i altres propietaris continuen amb el contracte vigent. Preflight privat i acceptació real pendents.
