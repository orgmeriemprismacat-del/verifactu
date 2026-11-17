# DEC-UC020B-KEYENCRIPTAR-LEGACY-PARITAT-2026-11-17-01

**Data:** 2026-11-17  
**Estat:** ACORDADA — la responsable ha indicat expressament que `keyEncriptar` ja és compartida amb la resta de pagaments i ha ordenat corregir la incompatibilitat exclusiva dels correus, sense canviar el mecanisme de tots els pagaments.  
**Àmbit:** PAY/SIF generador de la invitació documental UC020b/UC116; lectura legacy PAY de CURS.  
**Traçabilitat:** [PR #1894](https://github.com/orgmeriemprismacat-del/verifactu/pull/1894), `CoursePaymentContinuationLink::currentKey()`, `::url()`, `LegacyPaymentToken::decode()`.

## Incidència verificable

El 17/11/2026, a `web_dev.params`, la consulta **de només metadades** retorna una sola `keyEncriptar` activa de **6 bytes**, no nula ni buida. El SIF rebutjava claus menors de 8 bytes en generar una invitació per correu, mentre que el lector PAY `LegacyPaymentToken::decode()` només exigeix una clau no buida i aplica HMAC-SHA256 + AES-128-CBC. Per això els avisos `notification_outbox` 55–58 poden quedar `PENDING`, amb `MESSAGE_RENDER / DEPENDENCY_UNAVAILABLE` abans d'intent SMTP. La causalitat exacta amb el registre de worker continua pendent de verificació en PAY-DEV després del desplegament.

## Criteri aprovat i aplicació

1. El generador del format legacy conserva **exactament els bytes** de `keyEncriptar` ja vigent: no es modifica `params.VALOR`, no es fa `trim()` sobre la clau, no se'n calcula un substitut, no se'n deriva una altra ni es canvia el format del token.
2. `CoursePaymentContinuationLink` deixa d'imposar només al productor el límit mínim artificial de vuit bytes; manté el rebuig a clau absent, buida/només espais o excessivament llarga (màxim 512 bytes). Això restaura compatibilitat amb claus de sis bytes ja utilitzades per WEB.
3. No es modifica `LegacyPaymentToken`, la destinació `/pagament/#...`, el TTL de 30 minuts dels tokens UC-014, la validació OTP, els controls d'identitat, la procedència del descompte, la revocació, l'import, el DS_ORDER ni els guards Redsys/SIF. La invitació no és un permís de cobrament.
4. Les notificacions ja persistides 55–58 han de seguir `PENDING` fins a poder-les processar amb el mateix worker idempotent; mai forçar `SENT` ni reemetre sense revisar `notification_delivery_attempt`.
5. El codi d'invitació de correu no ha de requerir els fitxers de token curt específics del llançament directe des de la Intranet (corregit en la mateixa PR, sense modificar l'accés directe).

## Seguretat i deute pendent

La clau legacy de 6 bytes té una fortalesa insuficient per a un esquema nou i no es pot presentar com a clau secreta moderna. Aquesta correcció és **exclusivament de compatibilitat** amb el format existent, no una aprovació de la qualitat criptogràfica de la clau ni una exempció de controls. Cal planificar, en una decisió **separada i encara no aprovada**, la migració versionada a credencials fortes/accés amb codi temporal preservant el lector legacy per als enllaços vigents. No fer una rotació directa de la fila `params` ni obrir un bypass de OTP.

## Alternatives descartades

- **Canviar `keyEncriptar` a MySQL:** invalidaria enllaços legacy ja distribuïts si no es versionen claus i lectors.
- **Mantenir l'exigència unilateral de 8 bytes:** no resol el defecte, perquè el lector actual accepta l'entorn validat i la clau està compartida per tot el sistema.
- **Derivar una clau nova localment a partir de sis bytes sense migració del lector:** introdueix incompatibilitat sense afegir entropia real.

## Lliurament i proves

- **DOCUMENTAT:** aquest registre i PR #1894.
- **IMPLEMENTAT:** branca `fix/uc020b-discount-mail-diagnostic-20261117`.
- **PROVAT:** test de parella AES/HMAC amb clau sintètica de sis bytes executat a PHP 8.4.24; PASS (no prova el servidor). Prova versionada `sif/tests/run-uc020b-legacy-key-length-compatibility-no-db.php` pendent d'executar sobre un checkout complet.
- **VERIFICAT:** comparació de contractes del generador i el lector; MySQL8/HTTP/SMTP PAY-DEV real pendents.
- **DESPLEGAT:** no acreditat; comprovar via JSON worker i `notification_outbox` després del FTP.
