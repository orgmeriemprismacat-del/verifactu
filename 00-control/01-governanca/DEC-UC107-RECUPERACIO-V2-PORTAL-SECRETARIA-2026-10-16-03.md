# DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03

**Estat:** ACORDADA per la responsable, 16/10/2026. Implementació proposada en branca; NO desplegada.
**Confirmació expressa:** «podrà accedir al nou enllaç des del seu portal o demanant-ho a secretaria».
**Motiu:** els comprovants històrics V1 AES-CBC no autentiquen l'IV; els nous lectors V2 els rebutgen amb seguretat.

## Regla vigent

1. **Portal d'alumne:** després d'una sessió Moodle autenticada i revalidada, el servidor comprova que el compte és propietari de la matrícula original segons inscripcions.USUARI. No n'hi ha prou amb aportar un DNI, un email, una IDPAG o un token V1. Si no es pot acreditar la correspondència del compte, secretaria ha d'atendre el cas.
2. **Secretaria:** sessió autenticada, permís real de consulta i un rol específic configurat. L'operador verifica la identitat, marca l'atestació de verificació i aporta la referència interna d'incidència sense dades personals. El servidor registra la reemissió abans de retornar-li l'enllaç. No es guarda el token en clar.
3. En tots dos casos el sistema emet un nou comprovant AEAD V2 de la mateixa matrícula, amb scope COURSE o TALLER, i el porta al PAY del mateix entorn mitjançant fragment privat. Els cursos completament pagats també poden recuperar el comprovant: no es reutilitza el guard d'import pendent del checkout UC-106.

**No** es crea matrícula, IDPAG, DS_ORDER, intenció Redsys, cobrament, factura, correu automàtic, registre AEAT ni acció fiscal. La regla de duplicats DNI/CURS/ANY/MES i INSC CURS 0/1, incloent els impagats, es manté.

L'accés individual requereix matrícula en estat 0/1, IDPAG positiu i únic en tots els estats, i tipologia CURS/USOC individual o TALLER. PACK, GRUP i REGAL conserven les seves vies i tokens propis: un únic IDPAG legítim de múltiples participants no autoritza un comprovant individual d'aquest servei. No s'accepten V1 antics als lectors V2.

## Contracte de codi i seguretat

- Autoritat comuna: web/inc/Uc107ConfirmationRecovery.php, amb SELECT de matrícula, verificació de titularitat, estat, producte i IDPAG, i Uc107ConfirmationTokenV2::issue() per l'ID original.
- Portal: intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php, vista de pagaments-cursos.php i JS de confirmació. La sessió la valida CampusPaymentSession; el nou enllaç només viatja a PAY al fragment.
- Secretaria: intranet/confirmacio-matricula.php amb LegacyInvoiceReadContext, SifAuthenticatedActor i IntranetMutationCsrf; només POST same-origin de reemissió. L'actor i els rols queden validats de nou al backend.
- Traça de secretaria: migració additiva WEB 2026_10_16_uc107_confirmation_reissue_audit.sql, InnoDB, actor, ID de matrícula, referència i SHA-256 del bearer, sense DNI, correu ni token. Sense taula o INSERT restringit a aquesta taula, la reemissió és denegada.
- Configuració privada: UC107_CONFIRMATION_RECOVERY_ENABLED=1, UC107_CONFIRMATION_RECOVERY_MASTER_KEY i UC107_CONFIRMATION_RECOVERY_STAFF_ROLES. Per a l'AEAD V2 el master ha de coincidir amb la clau actual WEB de params.keyEncriptar que utilitza el lector PAY. No es desa, es genera ni es transmet cap clau a GitHub. Abans del desplegament cal revisar expressament el risc de distribuir la clau històrica entre els processos del campus, intranet i WEB, o substituir aquesta distribució per un emissor privat que la mantingui dins WEB. Fins llavors, flag OFF.
- Es reutilitzen WEB_DB_* i PRISMA_COURSE_ACCESS_CODE_ROOT per als clients autenticats; cap dependència de la BD de DEV apuntarà a PAY/WEB de producció.

## Alternatives descartades i historial

Descartats el fallback a V1 amb IV no autenticat, cercador públic per DNI/IDPAG, reassignar una IDPAG, reproduir un SMTP, reutilitzar només l'enllaç de pagament d'UC106 o emetre tokens de PACK/GRUP sota el scope individual.

Aquesta decisió **SUPERADA PER** el nou criteri l'afirmació anterior de «via de recuperació V1 pendent de decidir» a la DEC-UC107-CONFIRMATION-V2-2026-10-16-02; la decisió de seguretat V2 i la ratificació del predicat duplicat es mantenen. No supera el pendent d'aprovació de configuració, identitats reals, permís de secretaria, ús de clau mestre o proves d'entorn.

Dossier: documentacio/04-casos-us/UC-107/16-recuperacio-confirmacio-portal-secretaria-2026-10-16.md.
Proves de codi preparades, NO EXECUTADES (ajornament acordat UC107-FIN-01..17). Cap merge, despliegament, FTP, DDL aplicat, dades ni flags modificats.
