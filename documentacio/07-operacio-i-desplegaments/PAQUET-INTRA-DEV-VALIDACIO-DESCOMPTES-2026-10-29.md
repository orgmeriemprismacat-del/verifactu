# Paquet INTRA-DEV — validació mínima de descomptes

**29/10/2026. Decisió:** DEC-REL-THREE-CHANNEL-DISCOUNTS-2026-10-29-01. **Estat:** preparador candidat, sense desplegament ni activació.

La prova de compra amb descompte que exigeix validació administrativa requereix tres releases independents WEB, SIF i INTRA. La primera Intranet no ha de tenir acabades factures manuals, baixes i canvis de curs, però sí el circuit UC019, UC116 i UC020b. Es reutilitza el codi de main integrat per #1076, #1117 i #1317.

El manifest intranet/config/dev-discount-validation-release.json descriu **35 fonts**, repartides entre USOC de Secretaria (5), revisió documental 5–8 i històrics UC116 (13), preu comercial posterior a validació UC020b (9) i autenticació/connexions comunes (8). No inclou dades, SQL, secrets ni codi d'Intranet que encara s'està desenvolupant. Les 8 dependències WEB/SIF es validen per SHA però no es copien a Intranet.

Al checkout complet i net, amb Git, PHP CLI, Node i Python 3, executar:

    python intranet/scripts/build-discount-validation-dev.py --expect-source-commit=SHA40 --output=RUTA_ABSOLUTA_NOVA

El preparador compara bytes de les fonts amb els blobs Git HEAD, valida cada PHP amb php -l i cada JS amb node --check, construeix un ZIP determinista, comprova cada membre, calcula SHA-256 i publica atòmicament la carpeta amb intra-dev-discounts.zip, sidecar, bundle i evidència. No fa connexions de xarxa ni executa el PHP de l'aplicació.

**Aquest lliurable és un overlay, no una Intranet autònoma.** Exigeix sessió existent i revalidada; intra_dev per a rols/usuari, web_dev per a matrícula i preu, sif_dev per al cas fiscal; concessions per expedient, URLs i HMAC privats, i serveis WEB/PAY de versió compatible. Sense confirmació física del host/DocumentRoot de l'Intranet, no es defineix cap destinació FTP definitiva.

**NO-GO:** falta executar la construcció sobre el checkout real, comprovar les dependències a la Intranet existent, conciliació de migracions propietàries i E2E d'USOC aprovat/denegat, documents 5–8 i projecció de preus/reintents. No confondre tancament de codi amb desplegament. Flags UC019/UC116/UC020b continuen OFF fins a una activació DEV autoritzada. No FTP, DDL, SMTP, Redsys, factures o AEAT en aquesta tasca.

**Altres fronts:** #1409 és propietària de l'empaquetat WEB/PAY (encara conjunt i DRAFT), #1410 de migracions no fiscals i UC011 de l'històric. La separació final de WEB i SIF en dos ZIP és una tasca pendent del seu front i no queda acreditada per aquest overlay.
