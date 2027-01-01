# UC-112 · Automatització d'intents vençuts (31/12/2026)

[Decisió](../../../00-control/01-governanca/DEC-UC112-AUTOMATED-RECOVERY-2026-12-31-01.md) · [Issue #2995](https://github.com/orgmeriemprismacat-del/verifactu/issues/2995).

**Abast implementat:** orquestració de recuperació automàtica sota prova bancària autèntica per CURS, USOC_ALUMNE, PACK, GRUP i REGAL. **Pendent extern i NO GO operatiu:** no s'ha acreditat un servei bancari per al terminal amb contracte que garanteixi impagament, tancament definitiu i impossibilitat de cobrament posterior. El manual públic d'administració descriu consulta d'operacions via portal, no aquesta garantia. La responsable no disposa del contracte; no s'inventa cap API de Redsys.

## Operativa candidata per PAY-DEV

`htdocs/scripts/comvive-redsys-expired-intent-recovery.php`: cron Comvive PHP sense paràmetres (no URL). Implementat a `sif/scripts/`. Carrega configuració privada, valida `SIF_ENV=development`, `sif_dev`, comerç de `config/sif.php` i `SIF_RECONCILIATION_ACTOR` (actor real de conciliació); audit `AUTO_EXPIRED:<actor>` / `REGAL_EXTERNAL:AUTO_EXPIRED:<actor>`. No usa la sessió ni el flag del panell. Si no hi ha el directori privat, informa `WAITING_PRIVATE_INBOX` i recomptes. No crear un cron actiu ni configurar APPLY en aquest lot. `sif/config/uc112-expired-recovery.ini.example` és només guia, no config runtime.

`SIF_REDSYS_EXPIRED_RECOVERY_MODE` absent o `PREFLIGHT` és lectura i previsualització amb rollback, més publicació de peticions privades. APPLY és una autorització explícita futura subjecta als controls de la decisió; no posar-lo ara. `SIF_REDSYS_EXPIRED_RECOVERY_HMAC_KEY` és clau de 32 bytes aleatoris codificats en 64 hex minúscules, **independent** de la clau del comerç Redsys, compartida exclusivament amb el productor autoritzat de conciliació. Mai guardar secrets, comandes o evidències reals a Git. El cron manté tots els gates REGAL; si són off, informa `gated` i no retira.

Directori privat fix: `htdocs/private/redsys-expired-recovery/`, fora de `htdocs/public/`, owner del procés i productor autoritzat, permisos restringits (0700/0600), mai enllaços simbòlics. `requests.json` es reemplaça atòmicament, no és prova. `verified-orders.json` i `evidence/<sha256>.bin` es produeixen **només** pel reconciliador bancari autoritzat; conservar la prova immutable i no substituir fitxers per altres continguts. Bloqueig `cron.lock` entre execucions locals, més locks de BD dels propietaris. No registrar identificadors a stdout. Si falta el productor, es mantenen pendents; no es fa cap crida bancària per defecte.

## Contracte intern de productor (no protocol Redsys)

1. Llegir `requests.json`: versió 1, environment development, merchant_code, generated_at UTC, next_cursor, orders (màxim 20). Cada ordre conté uuid_intent, ds_order, source_type, amount (decimal string), currency, terminal (literal), expires_at. Cicle keyset que no queda ancorat en les ordres antigues sense prova; generació de la següent tanda a cada execució. La llista exclou callback/custòdia/pagament/cua/claim/vincle fiscal/retirada/revocació. Un recompte local no és una prova d'impagament; els terminis malformats exigeixen revisió. No s'exporten dades del pagador ni snapshots fiscals.
2. El productor consulta només el servei bancari autenticat del comerç/terminal **original** segons contracte oficial, assegurant continuïtat d'identitat del comerç (no emmagatzemada per intent en el model actual). Si el banc no confirma finalitat, no incloure l'ordre. No utilitzar HTTP KO, absència d'operació, timeout, «no trobada», un pagament pendent, una denegació no final o un export comptable buit com a prova. Els casos cobrats/contradictoris van a conciliació del cobrament existent. No efectuar operacions de pagament, anul·lacions, devolucions o preautoritzacions per consultar.
3. Conservar la resposta/evidència bancària privada (màxim 2 MiB per objecte) com `evidence/<sha256>.bin`. La prova ha d'acreditar finalitat i no cobrabilitat, no només un document de l'operador autodeclarant l'estat. El productor conserva l'original autenticat, referència i verificació UTC; la clau del productor no és prova bancària per si mateixa.
4. Payload JSON versió 1: `version` (int 1), `environment` (`development`), `merchant_code` (string de 8 o 9 dígits ASCII literals (vegeu seguiment 01/01/2027, sense completar zeros ni convertir a número)), `generated_at` (UTC `Y-m-d H:i:s`), `orders` (llista ≤20). Per cada ordre: `ds_order`, `uuid_intent`, `source_type`, `terminal`, `currency` (`EUR`), `amount` (decimal exacte, string), `verified_at` UTC (posterior o igual al termini, anterior o igual a generated_at, màxim 24h d'antiguitat), `bank_reference` real, `evidence_sha256`, `outcome` (`FINAL_UNPAID`), `bank_final_closed`, `bank_verified_unpaid`, `bank_non_payable` (tres booleans `true`, només si estan acreditats). No signar res si no es compleix. El productor incorpora una sola certificació per DS_ORDER/UUID, sense variants de case. Autenticar els bytes exactes i publicar JSON exterior amb `payload_b64` (base64 estàndard canònic) i `hmac_sha256` (hex minúscula, HMAC-SHA256 sobre el prefix ASCII `PRISMA-SIF-REDSYS-EXPIRED-V1` seguit de LF i els bytes del payload, clau hex decodificada). Publicació temporal + rename; màxim 256 KiB. No s'exposa un endpoint per rebre el fitxer. Si no hi ha prova, no generar una falsa certificació.
5. SIF verifica el manifest complet abans d'executar cap propietari. Compara digest del fitxer real, signatura HMAC, temps, comerç i identitat exacta per cada ordre. Revalida sota els locks dels propietaris, incloent revocació i totes les fonts de custòdia; conserva auditoria original. Si l'ordre ja no és PENDING no la modifica. Si hi ha conflicte, revisió; si hi ha commit/BD incert, atura el lot i torna a llegir en proper run. El procés no genera ordre nova, ni CHARGE ni F1 ni notificació.

La connexió real del productor és un component extern pendent de contracte. No hi ha credencials, URL, adaptador simulat ni resultats inventats. Amb un contracte vàlid cal implementar i revisar el productor de només lectura, documentar mapeig d'estats finals a `FINAL_UNPAID`, identitat d'adquirent/comerç/terminal, gestió de secrets i custòdia. No activar APPLY abans de validació de banc i autorització explícita.

## Propietaris i gates

| Origen | Propietari real reutilitzat | Restricció |
| --- | --- | --- |
| CURS / USOC_ALUMNE | VerifiedCourseIntentRetirementService | mateix saldo, matrícula, locks, cobertura i condicions UC112; variants no admeses a revisió |
| PACK / GRUP | VerifiedSharedIntentRetirementService | conserva fraccions/assignacions/factura, propietari UC088 segons cobertura |
| REGAL | SignedDeniedGiftIntentRetirement::retireAutomatically | mateix executor de verificació externa i gates REGAL; actor de cron privat, no panell, sense crear regal/nou pagament |

## Proves i deploy

- PHP WASM 8.4.29: 76 comprovacions nou runner en SAPI CLI (58 en SAPI wasm), incloent dades sintètiques de prova, HMAC, custòdia real de fitxer al FS temporal, cinc propietaris, mode preview, entorn/actor, no prova i lectura; 37+26 regressions de retirades canòniques (PDO test double), 58 de diagnòstic UC014 i 25 de caducitat CURS/USOC. No són execucions reals d'economia ni MySQL. La fixture compartida anterior fallava 12 casuístiques per la nova lectura UC004; s'ha actualitzat la fixture ordinària i d'ajustament sense alterar comportament productiu de la cobertura.
- Workflow offline PHP 8.2/8.4 afegit; execució CI i evidències separades del resultat local.
- Fitxers FTP només (no desplegats): `src/Service/ExpiredRedsysRecovery{Proof,Inbox,Policy,Job}.php`, `src/Service/Verified{Intent,CourseIntent,SharedIntent}RetirementService.php`, `src/Service/SignedDeniedGiftIntentRetirement.php`, `scripts/comvive-redsys-expired-intent-recovery.php`. `config/uc112-expired-recovery.ini.example` només documentació, no copiar com a config activa. Carpeta privada i productor no s'han creat al hosting. Confirmar físicament les taules canòniques i engines, escaneig UTC, permisos, lock entre runs, signatura i digest, atomicitat/rollback, callback tardà i nova ordre en DEV amb prova bancària genuïna i sense cobrar abans de GO. No hi ha nova migració.


## Seguiment 01/01/2027 — PROD transitori

[DEC-UC112-RECOVERY-PROD-2027-01-01-01](../../../00-control/01-governanca/DEC-UC112-RECOVERY-PROD-2027-01-01-01.md) supera només l'exclusió tècnica de PROD. El cron segueix privat, sense arguments: `htdocs/scripts/comvive-redsys-expired-intent-recovery.php`. Carrega els secrets propis de PROD i exigeix `SIF_ENV=production`, esquema físic `factures`, pausa AEAT/QR a runtime i configuració, actor de conciliació existent. La descoberta no requereix activar un flag. En producció el manifest i el cursor han de declarar `environment: production` dins del payload; les proves DEV o PRE no són vàlides. No traslladar claus, manifests ni evidències de DEV. La identitat de comerç/terminal original continua exigida al productor (font bancària encara pendent).

**FTP a PAY PROD**, conservar rutes relatives: `src/Service/ExpiredRedsysRecovery{Policy,Proof,Inbox,Job}.php`, `src/Service/VerifiedIntentRetirementService.php`, `src/Service/SignedDeniedGiftIntentRetirement.php`, `scripts/comvive-redsys-expired-intent-recovery.php`. Confirmar que el mode està absent o PREFLIGHT abans d'executar manualment un diagnòstic. No programar APPLY ni activar flags; no copiar la plantilla d'INI. Sense directori privat, el cron retorna WAITING_PRIVATE_INBOX i recomptes per font; amb directori però sense manifest, WAITING_BANK_EVIDENCE. Només s'avalua una prova de font qualificada; si la font no està habilitada, gated. El cron no genera cap ordre de pagament. Si apareix un intent específic caducat, cal acreditació bancària definitiva abans de retirar-lo. No s'ha executat el cron al hosting ni s'ha modificat cap ordre.

## Informe privat del cron (01/01/2027)

Només cal tornar a pujar `sif/scripts/comvive-redsys-expired-intent-recovery.php` a `htdocs/scripts/comvive-redsys-expired-intent-recovery.php`. Executar el mateix cron privat sense arguments amb mode absent o PREFLIGHT. Consultar per FTP:

- `htdocs/private/logs/redsys-expired-intent-recovery-last.json` (darrera publicació completada, tant OK com error capturat).
- `htdocs/private/logs/redsys-expired-intent-recovery-YYYYMMDD-HHMMSS-<sufix>.json` (arxiu individual UTC, no se sobreescriu; cap purga automàtica).

L'informe conserva estat, etapa, entorn/ mode validats quan disponibles, comptadors agregats, codi d'error segur, hores UTC i exit_code. No conté comandes, dades personals, secrets, proves o missatges SQL originals. El directori private ha d'existir i ser canònic; logs es crea si falta (0700), fitxers 0600 i publicació atòmica. No es crea `private/redsys-expired-recovery/`. Si no es pot desar l'informe, el cron retorna RECOVERY_PRIVATE_REPORT_WRITE_FAILED a stderr (exit 1); revisar permisos i ruta. Si el procés no arriba a executar PHP o és terminat externament, no hi ha garantia de nou informe; comprovar sempre el timestamp. En cap cas l'informe acredita impagament ni autoritza APPLY. 51 comprovacions locals amb fixtures CLI, cap BD real.


## Format del comerç (01/01/2027)

[DEC-UC112-RECOVERY-MERCHANT-FORMAT-2027-01-01-01](../../../00-control/01-governanca/DEC-UC112-RECOVERY-MERCHANT-FORMAT-2027-01-01-01.md). Si el FUC configurat i usat pel comerç té vuit dígits, el cron privat l'admet sense modificar la configuració. Es conserva el literal en `requests.json`, i el manifest HMAC ha de contenir exactament aquest mateix literal de tipus string, sense normalització. Un FUC de 8 dígits i un de 9 amb zero inicial no són intercanviables al contracte intern. La font bancària ha de verificar la identitat original; no deduir-la del format. Davant una discrepància del cursor o del manifest, no sobreescriure ni retirar automàticament: revisar el scope amb la font autoritzada.

**FTP PAY PROD:** actualitzar conjuntament aquests tres fitxers, primer Proof, després Inbox i Job (del directori `sif/src/Service/` al directori `htdocs/src/Service/`). No canviar l'INI, el cron programat ni els flags; executar el mateix cron privat en PREFLIGHT i revisar `htdocs/private/logs/redsys-expired-intent-recovery-last.json`. Si la resta de condicions són correctes, supera RECOVERY_MERCHANT_UNAVAILABLE; la manca de prova bancària encara pot causar WAITING_PRIVATE_INBOX o WAITING_BANK_EVIDENCE. No implica retirada ni cobrament. Proves offline: 183 + 37 + 26 + 51 PASS, no hosting ni banc.


## Recuperació sense bloqueig indefinit — 01/01/2027

[DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01](../../../00-control/01-governanca/DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01.md). El cron PROD funciona però una petició sense prova roman sense retirada. La [consulta de contrast](../../../sif/database/diagnostics/2027_01_01_uc112_order_custody_readonly.sql) ajuda a correlacionar l'ordre amb IDPAG, owner i evidències. Executar a factures com a lectura, substituint la comanda de mostra. `EXPIRED_NO_LOCAL_EVIDENCE_BANK_NOT_PROVEN` no és una autorització de cancel·lació. No fer UPDATE/DELETE. Un timeout de la creació no acredita no-exposició; cal protocol durador anterior a la publicació en tots els emissors i productor de consulta bancària autenticada per a les ordres exposades. Aquests dos treballs romanen pendents; no anunciar automatització completada ni retirada de l'ordre real. La consulta és independent del cron i de flags; 61 proves sintètiques SQLite, MySQL pendent.


## Nucli de lliurament en dues fases (01/01/2027)

[Seguiment decisió](../../../00-control/01-governanca/DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01.md#seguiment-01012027--nucli-de-custòdia-de-lliurament). Nucli nou `sif/src/Service/RedsysDeferredLaunchCustody.php`, DDL candidat i fixture 115 proves. Encara no connectat als emissors ni els owners. La inserció diferida ha de ser nova i protegida per locks, retorna una capacitat opaca; cap payload o ordre cobrable pot sortir abans de transició EXPOSED confirmada. La retirada només la pot realitzar l'owner canònic amb marca local i canvi de l'intent en la mateixa transacció; revalidació en renovació. Cap adopció retroactiva. No pujar/aplicar com a solució completa. El cron anterior i el productor bancari segueixen intactes; els intents exposats o històrics necessiten prova externa.


## Barrera compatible i productor privat (01/01/2027)

Vegeu [decisió i límits](../../../00-control/01-governanca/DEC-UC112-RECOVERY-NONEXPOSURE-2027-01-01-01.md). Els cinc orígens passen per la barrera de lliurament de la resposta SIF; els històrics sense journal continuen el protocol antic, els RESERVED/RETIRED_UNEXPOSED mai no es publiquen per aquesta ruta. 63 proves de contracte. Productor privat del sobre existent (42 proves), només amb adaptador bancari de confiança, sense endpoint, publicació o adaptador real instal·lat. No és encara renovació automàtica de custòdia; falta el protocol complet de WEB/PAY, els locks de renovació i el contracte del terminal. No executar el DDL candidat ni afirmar resolució PROD; sense flags ni cobrament.


## Nova regla de checkout local (01/01/2027)

[DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01](../../../00-control/01-governanca/DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01.md) reemplaça la consulta bancària com a requisit del reintent. DEV/PROD: els PENDING vençuts amb owner canònic i sense evidència local de cobrament passen a SUPERSEDED, nou DS_ORDER; la prova de negativa final signada que ja existeix també permet la substitució. No fer DELETE ni omplir la taula de retirada verificada amb evidència local. Les autoritzacions tardanes es conserven en REVIEW; un segon ordre autoritzat que solapa la mateixa obligació obre incidència HIGH. No cal cron per aquest circuit. 99 comprovacions offline; SQL real/HTTP/FTP no verificats.
