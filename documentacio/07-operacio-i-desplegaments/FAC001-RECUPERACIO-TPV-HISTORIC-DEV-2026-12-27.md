# FAC-001 · Recuperació de cobraments històrics TPV a DEV

Exclusivament PAY-DEV, base sif_dev i font gestio_dev.factures en sessions separades. No canviar flags, ni executar SQL INSERT/UPDATE manualment, ni donar permisos nous al compte SIF. Reutilitzar els tres valors existents de ConnexioGestio de la intranet al runtime privat PAY-DEV (si no hi són): SIF_LEGACY_HISTORY_DB_DSN, SIF_LEGACY_HISTORY_DB_USER, SIF_LEGACY_HISTORY_DB_PASSWORD. Conservar exactament els valors de la connexió funcional GESTIÓ DEV; el DSN ha d'identificar gestio_dev. No copiar a Git ni compartir secrets. Si no es poden reutilitzar aquests valors, aturar i revisar la connexió. El lector GESTIÓ és de només lectura; no es fa cap SQL contra GESTIÓ amb el compte SIF. No hi ha transacció distribuïda: es verifica la font abans i just abans de confirmar el moviment SIF, i la finestra amb altres escriptors DEV aturats és obligatòria.

## FTP i cron només URL (circuit preferent)

Promocionar des de main els fitxers següents sota htdocs de PAY-DEV, respectant rutes (no crear un segon sif):
- sif/public/.htaccess → htdocs/public/.htaccess
- sif/public/maintenance/historical-tpv-recovery.php → htdocs/public/maintenance/historical-tpv-recovery.php
- sif/public/maintenance/historical-tpv-recovery-cron.php → còpia física a htdocs/public/maintenance/historical-tpv-recovery-TOKEN_HEX_64.php (reanomenar per FTP amb el token privat real; no versionar el nom secret)
- sif/src/Service/HistoricalTpvRecoveryPlan.php, HistoricalTpvRecoveryRunner.php, HistoricalTpvRecoveryCron.php, HistoricalTpvRecoveryManifestStore.php → htdocs/src/Service/
- sif/src/Database/ConnectionFactory.php → htdocs/src/Database/ (lector GESTIÓ existent separat, DEV i READ ONLY)
- sif/scripts/recover-historical-tpv-payments.php → htdocs/scripts/ (CLI opcional)

Crear per FTP el directori privat `htdocs/private/historical-tpv-recovery/`, fora del DocumentRoot, amb permisos de lectura/escriptura per PHP i accés FTP de l'operadora. No deixar-lo accessible via web, no usar permisos 0777. No és cap flag ni cal modificar runtime-secrets.

Generar localment un token aleatori de 64 caràcters hexadecimals minúsculs (32 bytes). No reutilitzar cap contrasenya; no compartir-lo ni incloure'l al repositori. Ex. amb un gestor de contrasenyes o la consola local del navegador: `Array.from(crypto.getRandomValues(new Uint8Array(32)),x=>x.toString(16).padStart(2,'0')).join('')`. L'URL del cron és el fitxer PHP físic (sense rewrite ni paràmetres):
`https://pay-dev.prisma.cat/maintenance/historical-tpv-recovery-TOKEN_HEX_64.php`
El token forma part del nom del fitxer, que s'ha de copiar/reanomenar per FTP a partir de la plantilla sense secrets del repositori. L'URL anterior amb /historical-tpv-recovery/TOKEN_HEX_64 es conserva només per compatibilitat. El GET HTTPS i la petició FTP privada són obligatoris; no es permet HEAD ni query. Pot quedar als logs d'accés; protegir-los i retirar el cron un cop acabat. La URL sola no autoritza operacions ni presenta informació. El cron pot programar-se periòdicament durant la finestra autoritzada; no hi ha cap petició pendent per defecte.

### Previsualització

Pujar a la carpeta privada un fitxer temporal i reanomenar-lo per FTP a `request.json` només quan estigui complet. No sobreescriure una petició pendent. Exemple (substituir token i data UTC, màxim 24h de futur, ID únic):

```json
{"job_id":"preview-001","token":"TOKEN_HEX_64","action":"PREVIEW","expires_at":"AAAA-MM-DDTHH:MM:SSZ"}
```

El cron consumeix el fitxer (queda preview-001.claimed.json), genera preview-001.jsonl amb recompte, import en cèntims, sha256 i candidats, i una instantània privada manifest-SHA256.json amb els payloads canònics aprovables. HTTP només 204/404/500 sense dades. Consultar el JSONL privat via FTP; ha de tenir resultat ok=true i FINISHED exit_code 0. Si retorna menys de 1.519 pot ser per diferències DEV o controls conservadors. No compartir logs complets.

### Autorització i recuperació

Còpia de seguretat de SIF i GESTIÓ; mantenir altres escriptors DEV aturats durant TOTA la finestra de recuperació. Obtenir preview actual en aquesta finestra. El GET_LOCK evita importadors simultanis, no tots els escriptors. Pujar una nova request.json amb ID únic, hash exactament com a l'informe i caducitat UTC que no superi la finestra:

```json
{"job_id":"apply-001","token":"TOKEN_HEX_64","action":"APPLY","expires_at":"AAAA-MM-DDTHH:MM:SSZ","manifest_sha256":"HASH_SHA256_REAL","maintenance_confirmed":true,"batch":25,"continue_batches":true}
```

Batch 1–100 per invocació; començar amb 25 per límit de temps HTTP. Cada cobrament es confirma en transacció pròpia. Amb continue_batches true, un lot completat genera automàticament la següent request.json amb el hash derivat EXCLUSIVAMENT del manifest aprovat restant, mateix token i mateixa caducitat. No reautoritza files noves. Des de l'optimització, el hash aprovat identifica una instantània privada exacta del manifest. Cada lot llegeix aquesta instantània (hash i canonicalitat verificats) i torna a validar cada fila abans d'escriure; conserva les comprovacions i el recheck GESTIÓ abans de commit. No torna a executar la consulta global per cada lot. Si es reprèn una petició antiga sense instantània, només la primera invocació necessita la consulta global i el hash ha de coincidir exactament; després guarda el restant per al lot següent. Un fitxer corrupte mai no fa fallback. Si falla la persistència, no es crea la petició següent. Una nova fila elegible no queda admesa al manifest aprovat; si un candidat aprovat canvia, s'atura en arribar-hi. Un timeout dur de FPM continua essent possible i exigeix conciliació. Amb false, només un lot; tornar a previsualitzar i autoritzar el següent manualment. No crear un altre request mentre n'hi hagi un pendent. El cron queda inert quan no hi ha request.json. Els informes contenen ID de següent lot si s'ha programat, comptatges i commits confirmats. La continuació es cancel·la si canvia el manifest, expira, hi ha error o no es pot publicar de manera exclusiva. Un fitxer claimed sense FINISHED o sense CONTINUATION_QUEUED quan encara hi ha candidats implica revisar estat abans de continuar. No tornar a pujar una autorització ja consumida.

Per aturar: desactivar el cron, esperar que acabi la invocació activa i retirar request.json si existeix. No interrompre la finestra de manteniment mentre el cron està autoritzat. Després de qualsevol error o timeout, comprovar l'últim ID i obtenir una nova preview, mai reexecutar a cegues.

### Verificació final

Comprovar cobrament, assignació, reserva DS_ORDER, auditoria, import i data originals, HISTORICAL/NO_VERIFACTU preservats, estat econòmic i cap factura nova. Repassar CSV amb l'analitzador. Una previsualització final només informa els candidats elegibles restants. Desactivar cron i retirar request pendent; retirar el PHP físic amb token i custodiar o eliminar de manera segura les instantànies privades després de verificar els resultats; conservar els informes necessaris. No s'assignen els 339 casos problemàtics de la consulta inicial. No s'infereix ni fabrica notificació Redsys. PRE/PROD requereixen decisió, pins d'entorn i manifest propis; aquest script els rebutja. Les proves pures no són evidència d'execució real.

## CLI (alternativa, no necessària al hosting de Meriem)

`php /RUTA_REAL/htdocs/scripts/recover-historical-tpv-payments.php --list`
`php /RUTA_REAL/htdocs/scripts/recover-historical-tpv-payments.php --apply=HASH_SHA256_REAL --maintenance-confirmed --batch=100`

Mateixos controls i propietari; en CLI cal nova previsualització per a cada lot.



## Segona fase: factures rectificades (28/12/2026)

La primera fase ha acabat segons la verificació aportada per Meriem (1.519 / 130.148,52 EUR / 0 pendents). **SUPERADA PARCIALMENT** la frase dels 339 casos: els 4 repetits continuen exclosos; dels 335 rectificats, només són aptes els originals acreditats i d'una relació directa negativa inequívoca. No pressuposem que la rectificativa equivalgui a devolució TPV. El report privat llista les files acceptades i, per a les fonts TPV candidates que no superen els controls, REVIEW_ONLY i motiu genèric; no és un inventari de tot l'històric.

Actualitzar per FTP els serveis HistoricalTpvRecoveryPlan, Runner, Cron, ManifestStore i public/maintenance/historical-tpv-recovery.php. El fitxer PHP físic copiat de la plantilla no canvia. Mateixa carpeta privada i URL de fase anterior, token secret nou si s'havia retirat, no reutilitzar autoritzacions consumides. Manteniment i còpia de seguretat obligatoris abans de preview/apply. Exemple de request.json (hora UTC, ID únic i token substituïts):

```json
{"job_id":"preview-rect-001","token":"TOKEN_HEX_64","action":"PREVIEW_RECTIFIED","expires_at":"AAAA-MM-DDTHH:MM:SSZ"}
```

Llegir l'informe preview-rect-001.jsonl (ok=true, FINISHED exit_code 0, scope RECTIFIED_ORIGINAL_CHARGE_ONLY), comprovar recompte, import, rectificatives i REVIEW_ONLY. Només si acceptat, pujar nou request:

```json
{"job_id":"apply-rect-001","token":"TOKEN_HEX_64","action":"APPLY_RECTIFIED","expires_at":"AAAA-MM-DDTHH:MM:SSZ","manifest_sha256":"HASH_SHA256_REAL","maintenance_confirmed":true,"batch":25,"continue_batches":true}
```

Fitxers manifest-rectified-HASH.json independents; els lots continuen amb el mateix action i caducitat, només suffix aprovat. Quan l'últim informe té remaining_in_manifest=0 i FINISHED exit_code 0, verificar l'original i rectificativa existents, CHARGE MIGRATION, assignació original, cap REFUND fabricat, cap nova factura. Si hi ha error o cas exclòs, no forçar SQL; revisar separadament. La CLI original conserva només la fase ordinària; aquesta fase s'autoritza mitjançant el cron privat HTTPS. Retirar token/cron després de l'operació.

### Incidències FAC-001 DEV

Actualitzar els fitxers INTRA afectats. La bústia ha de ser una sola adreça interna vàlida, no 1, a **intranet/private/config/runtime-secrets.ini** (fitxer efectiu, no PAY). SIF_NOTIFICATION_SMTP_ENABLED conserva l'estat actual; cap canvi de flag. Si encara falla, obtenir el nou codi de diagnòstic i referència, sense compartir credencials. SMTP_QA_RECIPIENT_MISSING: clau absent/buida; SMTP_QA_RECIPIENT_INVALID: domini o format no admès. SMTP_PROFILE/TRANSPORT/LIBRARY/POLICY/UNCERTAIN mantenen els controls. Prova real pendent.
