# INTRA DEV · Diagnòstic segur de «Actualitzar pendents» (16/11/2026)

## Símptoma i abast

A `/alumnes/validar-descomptes/`, la llista de validacions pendents pot carregar correctament, però un reintent guardat a `sessionStorage` necessita una consulta addicional `action=detail` de `/ajax/alumnes/discountValidationQueue.php`. Si aquesta lectura falla, la UI conserva el reintent original per evitar repetir una decisió d'estat incert.

Aquest missatge **no prova** que el SIF hagi rebutjat una decisió, ni que un correu, cobrament o projecció hagin fallat. Un error d'escriptura USOC/UC020b és un circuit diferent: només es correlaciona amb les evidències reals.

## Traça sense dades personals ni secrets

Després de publicar selectivament el codi **únicament si s'autoritza el desplegament DEV**, repetir una sola consulta de la pantalla en sessió de prova. A les eines del navegador, filtrar per `discountValidationQueue.php` i conservar només:

- mètode POST, estatus HTTP, `action` (pending/detail), `kind` (discounts/novices), `idInsc` i `code` + `ref` de la resposta;
- cap `csrfToken`, `requestId`, DNI, noms, adreces, hashes documentals o cookies.

Buscar al log **privat** d'Apache/PHP:

```text
INTRA_DISCOUNT_QUEUE_FAILURE ref=<16-hex> action=detail kind=discounts status=<409|503> stage=<FASE> reason=<CODI> class=<CLASSE> db_errno=<NUM> db_sqlstate=<ESTAT>
```

Les etapes tenen aquest significat:

| Etapa | Comprovació |
| --- | --- |
| REQUEST / SESSION | transport, bootstrap i sessió real |
| AUTHORIZATION / CSRF / INPUT | permís d'`apartats`, token i dades de petició |
| CAPABILITIES / QUEUE_READER | flags carregats, disponibilitat i recuperació de cua |
| WEB_CONNECT | DSN/host/usuari/base `web_dev` del lector `SIF_LEGACY_DB`; comprovar només existència i permisos, mai registrar contrasenyes |
| WEB_QUERY | lectura preparada de `inscripcions` o `recent_titulat`; correlacionar `reason`, errno i SQLSTATE sense publicar SQL cru |
| RESPONSE | serialització de la resposta |

`DISCOUNT_QUEUE_ENTRY_MISSING` (409) significa que el lector WEB no ha retornat cap inscripció amb aquell ID; `DISCOUNT_QUEUE_ENTRY_AMBIGUOUS` (409) significa que no és única. Totes dues queden com `DISCOUNT_QUEUE_ENTRY_UNAVAILABLE` a la resposta pública i exigeixen conciliació.

Un 503 a `WEB_CONNECT` no s'arregla repetint el navegador: verificar la configuració i connexió a `web_dev`. Un 503 a `WEB_QUERY` exigeix revisar l'esquema, els permisos SELECT i el codi de la consulta segons el SQLSTATE. Sense aquesta traça no hi ha diagnòstic de causa arrel acreditat.

## Conciliació prèvia a qualsevol nou intent

1. Identificar l'`idInsc` de la resposta fallida i verificar **només amb SELECT** si és present a la BD WEB de l'entorn corresponent:

```sql
SET @id_insc := 17; -- substituir 17 per l'ID que mostra la resposta HTTP
SELECT ID, TIPUS_DESC, VALID_DESC, `INSC CURS`
FROM inscripcions
WHERE ID = @id_insc
LIMIT 2;
```

Per a `kind=novices`, consultar també `recent_titulat` per `ID_INSC` sense modificar files.

2. Contrastar amb el journal d'operacions i notificacions SIF de **la mateixa matrícula i el mateix requestId original**. No prendre `VALID_DESC` com a prova suficient d'una operació SIF confirmada.
3. Si hi ha una decisió confirmada, recuperar-ne l'ACK idempotent pel circuit propietari abans de netejar cap reintent. Si és incerta, deixar-la en revisió i conservar-ne la mateixa clau; no enviar una decisió nova.
4. Només després de reparar la causa, tornar a carregar el llistat i verificar que el `detail` resol un registre únic i que no es duplica cap operació.

## Límits i verificació

La PR #1833 afegeix codis públics opacs, estats, `stage` i traça segura; distingeix missing/ambiguous i amplia les proves aïllades. **No** obre connexions al servidor des d'aquest entorn, no comprova dades MySQL reals, no aplica DDL, no accedeix al navegador autenticat i no executa FTP. La causa del cas concret només podrà confirmar-se amb el codi HTTP i el log privat correlacionat. No modificar gates, imports, pagaments, factures, notificacions ni retenció documental per a aquest diagnòstic.
