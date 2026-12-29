# DEC-FAC044-VERIFICACIO-PERMISOS-DEV-2026-12-29-01 · Verificació real i cobertura d'escriptors

**Data:** 29/12/2026. **Abast demanat per Meriem:** verificar el preflight després del canvi de permisos, completar l'acreditació i integrar amb main en mode transitori, cap flag activat. Es manté explícitament l'acreditació real abans de permetre operacions econòmiques; no simular-la.

## Evidència observada directament a DEV

El preflight FAC044 de PAY DEV executat per Meriem, llegit a la pestanya de resultat, confirma el desplegament de la funcionalitat de diagnòstic de [#2754](https://github.com/orgmeriemprismacat-del/verifactu/pull/2754):

- `owner_directory` 0550 i `projection_owner` 0440, tots dos llegibles, no escrivibles pel runtime, sense symlinks. `directory_passes_private_boundary=true`, `owner=LOADED`. S'han resolt els dos bloquejos anteriors de permisos.
- `physical_scope=VERIFIED_DEV_PAIR`, `runtime_schema=RUNTIME_READY`, `contender_blocked=true`, `contender_after_release=true`, `isolated_lock_probe=true`, `probe_ok=true`.
- `qualification=PROOF_MISSING`, `writer_prerequisites_ready=false`, `ok=false`. Falta el manifest privat, els set inventaris de canal i el NDJSON de casos. No confondre prova aïllada amb operacions reals dels escriptors.
- `strict_schema_status=CUR010_WEB_EDITION_UNIQUE_INDEX`, `schema_sha256=null`. No s'ha aprovat substituir aquesta exigència ni executar DDL. L'adaptació a l'esquema original DEV amb comprovacions reals continua subjecta a decisió explícita.
- Estat del cron de preparació de titularitat: COMPLETED, 28/12/2026 03:38:01 UTC, 15 drafts, 0 review. No hi ha estat del cron d'acreditació ni fitxer de propietari opcional de traspàs. Els drafts no són certificats; el preflight no verifica titularitats concretes ni efectes econòmics.
- La fitxa INTRANET DEV retorna HTTP 401 de sessió caducada. No s'ha confirmat el saldo a la UI després dels permisos. phpMyAdmin requereix autenticació.

## Correctiva de cobertura (codi)

El validador FAC044 anterior comprovava que cada grup de negoci aparegués almenys una vegada, però no que tots els canals aplicables del mateix grup hi apareguessin. Un dossier podia passar amb una única observació PAY i ometre completament INTRANET, o ometre el PAY del circuit WEB. Es requereix ara cobertura de cada parella grup/canal definida pel contracte, amb observació real o exclusió explícitament documentada, a més de les comprovacions anteriors d'entrada individual, revisió, hash, servidor, release, sessions i concurrència. Els grups amb prova obligatòria continuen exigint almenys una contenció vàlida, no només exclusions. No s'introdueix cap entrada desplegada artificial, cap flag, cap DDL, ni s'eliminen gates; no s'aproven manifests ni certificats.

**PROVAT localment:** PHP WASM: 26 comprovacions FAC044, incloses cinc omissions independents amb tots els registres declarats presents, 164 wallet, contracte CUR010, propietari FAC044, fence compartit i preflight tots PASS. Fixtures, no acreditacions reals. **NV:** nou candidat FTP/HTTP/MySQL, proves per escriptor real i fonts independents de titularitat. Un canvi en el codi PAY invalida la digest de release anterior: elaborar evidències contra els fitxers desplegats definitius.

## Següents passos operatius que no es poden inventar

1. Decidir com resoldre l'índex estricte sense modificar les garanties de CUR010.
2. Inventariar i provar o excloure realment cada entrada desplegada, també accés SQL extern, sota el mateix servidor i release. Seguir el contracte privat de [DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01](DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01.md); fitxers de proves no escrivibles per PHP. No usar la prova aïllada com a cas d'escriptor.
3. Revisar els documents reals del proveïdor/Comptabilitat i les aprovacions REQUEST/OWNERSHIP dels 15 drafts. Signar/consumir només parelles vigents en la custòdia ja autoritzada, amb els gates existents. [Runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-DEV-TITULARITAT-OPERATIVA-2026-12-28.md). No deduir titular d'un cobrament o de la matrícula.
4. Revalidar la fitxa amb sessió i ACL reals; absència d'acreditació significa REVIEW, no saldo zero ni saldo lliure.

Cap operació de negoci, aprovació, moviment, canvi d'usuari, permís, secret, flag ni cron executat en aquesta intervenció.

**Complement aprovat 29/12/2026:** [perfil FAC044 amb esquema WEB original](DEC-FAC044-ESQUEMA-WEB-ORIGINAL-2026-12-29-01.md). Queda substituïda l'exigència FAC044 dels índexs estrictes per la nova empremta específica amb verificació exacta de l'abast real; CUR010 estricte segueix intacte. La sessió INTRANET està restaurada, el saldo segueix REVIEW de procedència. No s'ha acreditat cap escriptor ni titular amb el diagnòstic.
