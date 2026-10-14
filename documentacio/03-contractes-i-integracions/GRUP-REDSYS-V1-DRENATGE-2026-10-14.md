# GRUP — drenatge segur de callbacks històrics Redsys V1 (P1)

**Data:** 14/10/2026. **Codi:** correcció de la issue [#847](https://github.com/orgmeriemprismacat-del/verifactu/issues/847).
**Regles preservades:** DEC-FRAC-2026-10-11-01..06, DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01, DEC-REDSYS-2026-10-12-01 i separació WEB–PAY–SIF. **No és una aprovació comercial/fiscal nova ni un GO PRE/PROD.**

## Per què el callback antic NO pot liquidar automàticament

L'antic `web/realitzaPagamentGrupAutomatic.php` llegia `idPag`, `dni`, `import`, `tipusInsc` i `order` de la URL. Aquests GET **no formen part de la signatura de la notificació Redsys**. La ruta anterior calculava una signatura però no la comparava abans de correus, INSERT a `factures` i UPDATE `inscripcions`. També contenia una clau literal al codi. La verificació criptogràfica, tota sola, no acredita la vinculació entre l'ordre bancària i les inscripcions; un secret històric publicat al Git no pot considerar-se prova bancària definitiva.

**Abast implementat del nou receptor:**
- Només accepta POST `HMAC_SHA256_V1`. Comprova MAC amb comparació constant, comerç, terminal, moneda EUR, tipus de transacció, ordre, import i codi de resposta **signats**.
- Enclava cada notificació vàlida en un directori PRIVAT, append-only, a partir de l'ordre i hash de la càrrega; un replay idèntic no duplica l'evidència. Respostes d'autorització i denegació es conserven diferenciades. Dos payloads diferents del mateix ordre també es conserven per revisar contradiccions.
- Preserva les dades signades i la signatura per a una comprovació futura. Només guarda `GET.idPag` com a reclam no fiable; NO guarda DNI, nom o import de la URL. Els fitxers (potencialment amb dades de pagament) són privats mode 0600, en directori 0700 fora del DocumentRoot. No exposar-los ni per HTTP ni en logs/correus.
- **Cap** crida a SMTP, INSERT/UPDATE de negoci, nova F1, CHARGE, assignació, dret o cua AEAT al receptor. `200 OK` significa únicament **evidència signada en custòdia / REVIEW_REQUIRED**. Error de verificació `403`; credencial absent o custòdia no persistent `503` per permetre reintent del proveïdor.
- Amb `SIF_REDSYS_GROUP_CUTOVER_ENABLED=0`, WEB no pot iniciar noves ordres legacy de GRUP: respon `503` abans de mostrar el formulari bancari. Amb cutover activat i validat, les **noves** ordres GRUP utilitzen el callback SIF, però les notificacions **antigues** continuen arribant a aquest receptor de review; es retira el `410` que les descartava.
- PACK manté circuit i receptor propis. No es modifica l'operativa fiscal o el model de fraccionament, ni es reobre la decisió superada de factura única.

## Preparació d'entorn (fora de Git)

1. Verificar el host de PAY del mateix entorn, versions PHP/OpenSSL i la ruta exacta que Redsys conserva per als `DS_ORDER` antics. Comprovar que no hi hagi regles .htaccess que desvien aquesta ruta a SIF nou.
2. Crear directori privat **fora del DocumentRoot** amb propietari PHP, mode **0700**, còpies de seguretat xifrades i control d'accés/auditoria. Configurar `SIF_GROUP_LEGACY_REVIEW_DIR` amb la ruta absoluta.
3. Configurar en l'entorn PHP privat `SIF_GROUP_LEGACY_REDSYS_KEY`, `SIF_GROUP_LEGACY_REDSYS_MERCHANT_CODE` i `SIF_GROUP_LEGACY_REDSYS_TERMINAL` del **comerç històric que va emetre les ordres V1**, sense suposar que són les credencials del nou SIF. Cap valor real al repositori, PHP públic, URL, missatge o screenshot.
4. La clau de l'antic PHP ha existit literalment al Git. Tractar-la com a **compromesa**: coordinar amb l'adquirent/Redsys la rotació i la conciliació bancària dels cobraments antics, sense perdre la capacitat de revisar evidència V1. No convertir una notificació amb MAC antiga en prova d'ingrés liquidat.
5. **Abans de desplegar**, proveir la ruta de custòdia i verificar compatibilitat dels secrets; si no, una notificació rebrà `503`, que protegeix de confirmar falsament el cobrament però requereix operació immediata. Verificar que noves compres GRUP no es presenten com a pagables pel canal V1.

## Conciliació administrativa necessària, encara NO implementada automàticament

Per cada fitxer `GRUP_REDSYS_V1_REVIEW/1`: verificar la signatura del payload custodiat, l'ordre i import amb les dades **del banc/adquirent**, extracte i el llibre autoritatiu SIF. Inventariar inscripcions WEB i `FACTURA_RELACIONADA` només com a context, mai com a font fiscal definitiva. Comprovar moviments anteriors, reversals, baixa, canvi, deute, F1 emesa, fraccions i pagadors reals. Si l'ordre ja té CHARGE i factura correctes, registrar el replay sense cobrar ni emetre de nou. Si no hi ha prova suficient de la vinculació o l'ingrés, mantenir REVIEW i exigir aprovació de conciliació. **No marcar PAGAMENT, F1, dret ni saldo com a satisfet pel simple OK del callback.**

**Persistència futura pendent:** és necessària una importació/reconciliació autoritzada de l'inbox al ledger SIF (idempotència DS_ORDER, locks, prova bancària, atomització, projector WEB i traça d'actor). Aquest lliurament **no** inventa una intenció fiscal retroactiva ni valida històric amb `GET.idPag`; per tant, #847 **no s'ha de donar per completada a nivell de liquidació**.

## Proves i condicions d'acceptació

Proves pures incloses:
`php web/tests/p1_group_v1_review_test.php` i `node web/tests/p1_group_v1_wiring_test.cjs`.
També: `php -l web/realitzaPagamentGrupAutomatic.php`, `php -l web/inc/GroupLegacyCallbackVerifier.php`, `php -l web/inc/GroupLegacyReviewInbox.php`. Provar MAC vàlida/alterada, comerç/terminal, V2 rebutjada, GET falsificat, denied, replay, dues càrregues signades distintes d'un mateix ordre, privadesa i fallada de custòdia. Proves **MySQL8, Redsys TEST, HTTP real, FTP, monitoring, dues connexions i recuperació després de fallada** continuen com a gates independents.

**NO-GO PRE/PROD:** fins a completar i verificar credencials/rotació, infraestructura de review privada, prova de reintents del proveïdor, conciliació bancària de V1 existent, prova que el checkout SIF real està preparat i un procediment autoritzat per resolver els rebuts en REVIEW. No posar flags ON per esquivar un bloqueig.
