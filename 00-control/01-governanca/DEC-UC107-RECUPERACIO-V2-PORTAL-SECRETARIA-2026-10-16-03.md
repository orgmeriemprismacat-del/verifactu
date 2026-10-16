# DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03

**Estat de decisió:** ACORDADA per la responsable, 16/10/2026. **Estat de codi:** INTEGRAT a `main` per [PR #1034](https://github.com/orgmeriemprismacat-del/verifactu/pull/1034), merge `fe615c8e48d8fb01352ee9b7fc538d5fca6fec58` (tree exacte verificat). **Estat operatiu:** NO desplegat, DDL i flags NO activats, proves finals pendents.
**Confirmació expressa:** «podrà accedir al nou enllaç des del seu portal o demanant-ho a secretaria».
**Motiu:** els comprovants històrics V1 AES-CBC no autentiquen l'IV; els nous lectors V2 els rebutgen amb seguretat.

## Regla vigent

1. **Portal d'alumne:** després d'una sessió Moodle autenticada i revalidada, el servidor comprova que el compte és propietari de la matrícula original segons inscripcions.USUARI. No n'hi ha prou amb aportar un DNI, un email, una IDPAG o un token V1. Si no es pot acreditar la correspondència del compte, secretaria ha d'atendre el cas.
2. **Secretaria:** sessió autenticada, permís real de consulta i un rol específic configurat. L'operador verifica la identitat, marca l'atestació de verificació i aporta la referència interna d'incidència sense dades personals. El servidor registra la reemissió abans de retornar-li l'enllaç. No es guarda el token en clar.
3. En tots dos casos el sistema emet un nou comprovant AEAD V2 de la mateixa matrícula, amb scope COURSE o TALLER, i el porta al PAY del mateix entorn mitjançant fragment privat. Els cursos completament pagats també poden recuperar el comprovant: no es reutilitza el guard d'import pendent del checkout UC-106.

**No** es crea matrícula, IDPAG, DS_ORDER, intenció Redsys, cobrament, factura, correu automàtic, registre AEAT ni acció fiscal. La regla de duplicats DNI/CURS/ANY/MES i INSC CURS 0/1, incloent els impagats, es manté.

L'accés individual requereix matrícula en estat 0/1, IDPAG positiu i únic en tots els estats, i tipologia CURS/USOC individual o TALLER. PACK, GRUP i REGAL conserven les seves vies i tokens propis: un únic IDPAG legítim de múltiples participants no autoritza un comprovant individual d'aquest servei. No s'accepten V1 antics als lectors V2.

## Contracte de codi i seguretat · candidat actual

- **Autoritat exclusiva WEB:** web/inc/Uc107ConfirmationRecovery.php consulta WEB.inscripcions amb identitat acadèmica exacta i emet Uc107ConfirmationTokenV2::issue amb la clau vigent WEB.params.keyEncriptar. Aquesta clau no s'exporta ni al campus ni a la intranet.
- **Broker signat:** web/ajax/uc107ConfirmationRecoveryInternal.php només accepta POST HTTPS del vhost WEB del mateix entorn, JSON acotat, timestamp ±90 segons, nonce de 128 bits i HMAC-SHA256 vinculat a mètode, ruta, canal i body. Uc107RecoverySignedProtocol separa credencials de portal i secretaria i denega secrets iguals. Uc107RecoveryPrivateClient connecta amb TLS verificat i sense redirects. Les peticions repetides queden bloquejades per UNIQUE REQUEST_HASH de la taula WEB d'auditoria.
- **Portal:** intranet-alumne/meus-cursos.php, pagaments-cursos.php i ajax/cursos/obtenirUrlConfirmacio.php. CampusPaymentSession::open + confirm_sesskey per POST, sense dades civils del navegador; HMAC només de portal. El comprovant és accessible encara que estigui pagat. USUARI de WEB s'ha de correspondre literalment amb username de Moodle; no s'inventa mapatge a partir de DNI.
- **Secretaria:** intranet/confirmacio-matricula.php, LegacyInvoiceReadContext, SifAuthenticatedActor i IntranetMutationCsrf; rol extra configurat, POST HTTPS same-origin, comprovació de la identitat pel personal i referència de cas. HMAC secretaria separat. WEB revalida el rol i la matrícula abans de lliurar un token.
- **Auditoria per ambdós canals:** migració WEB 2026_10_16_uc107_confirmation_reissue_audit.sql, InnoDB, REQUEST_HASH únic, canal, actor (pseudònim per portal), ID original, referència i SHA-256 del bearer. Sense el bearer, clau, DNI o email. La transacció confirma aquesta auditoria abans del retorn de l'URL. DDL preparada, NO executada.
- **Configuració privada i fallada tancada:** UC107_CONFIRMATION_RECOVERY_ENABLED=1 només després del cutover autoritzat; UC107_RECOVERY_PORTAL_HMAC_SECRET i UC107_RECOVERY_SECRETARY_HMAC_SECRET diferents i d'almenys 32 bytes; UC107_CONFIRMATION_RECOVERY_STAFF_ROLES explícit. La clau V2 continua exclusivament a WEB.params.keyEncriptar. WEB_DB_* només al servidor WEB emissor per a aquest circuit; els dos clients necessiten el client HMAC privat i les seves sessions vigents.
- **Dependències d'entorn:** mateix SIF_ENV i origen WEB/PAY, PHP cURL/HTTPS, permisos staff i Moodle, taula i grants preparats, manifest de runtime de WEB i canal. Cap secret, flag, DDL ni servidor s'ha modificat en aquest desenvolupament.

**SUPERADA PER la versió signada** la primera proposta de distribuir la clau mestra V2 als servidors Moodle/Intranet; no és una decisió funcional diferent ni activa V1.

## Alternatives descartades i historial

Descartats el fallback a V1 amb IV no autenticat, cercador públic per DNI/IDPAG, reassignar una IDPAG, reproduir un SMTP, reutilitzar només l'enllaç de pagament d'UC106 o emetre tokens de PACK/GRUP sota el scope individual.

Aquesta decisió **SUPERADA PER** el nou criteri l'afirmació anterior de «via de recuperació V1 pendent de decidir» a la DEC-UC107-CONFIRMATION-V2-2026-10-16-02; la decisió de seguretat V2 i la ratificació del predicat duplicat es mantenen. No supera el pendent d'aprovació de configuració, identitats reals, permís de secretaria, ús de clau mestre o proves d'entorn.

Dossier: documentacio/04-casos-us/UC-107/16-recuperacio-confirmacio-portal-secretaria-2026-10-16.md.
Proves de codi preparades, NO EXECUTADES (ajornament acordat UC107-FIN-01..17). Cap merge, despliegament, FTP, DDL aplicat, dades ni flags modificats.

## Nota tècnica candidata del 17/10/2026 — sense nova decisió funcional ni merge

La regla acordada de recuperació des del portal autentificat o per Secretaria
és vigent. Tanmateix, la interpretació tècnica anterior segons la qual
`Moodle.username` ha de coincidir literalment amb
`WEB.inscripcions.USUARI` falla per a comptes legítims: el writer legacy
desa a `USUARI` els dígits del document; no és l'ID Moodle.

La proposta a `fix/uc107-portal-verified-binding-20261017`, amb traça a
`documentacio/04-casos-us/UC-107/18-vinculacio-moodle-emissor-2026-10-17.md`,
reconcilia UC-107 amb el contracte **ja versionat a main** d'UC-106:
vinculació individual `VERIFIED` per matrícula/origen i ID Moodle estable,
snapshot WEB, referència d'evidència i verificació humana. El principal
procedeix de sessió Moodle, es protegeix pel HMAC privat de PORTAL i es
revalida dins de la **mateixa transacció WEB** de reemissió (InnoDB/lock).
El username queda només com a context; mai permet establir titularitat.
Secretaria roman funcional per a qui no tingui vinculació acreditada.

**SUPERADA PARCIALMENT PER aquesta adaptació QUAN S'INTEGRI:**
l'exigència antiga de coincidència de cadenes Moodle.username–WEB.USUARI.
No es revoca ni substitueix el requisit d'identitat acreditada, els permisos,
la custòdia de clau V2, la prohibició de V1, els gates de dades/DDL ni la
verificació final. Fins que no es fusioni, aquesta nota és proposta
documentada, no modificació executable de main ni GO d'entorn.
