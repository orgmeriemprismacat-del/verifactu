# UC-080 · Regressió HTTP signada composta, sense BD real (27/10/2026)

**Estat:** [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) OPEN/DRAFT, codi i proves **només en branca**, sense merge ni desplegament. Baseline `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`.

## Objectiu

Les proves anteriors separaven l'autenticació HMAC real (34/34, PDO fake) del controlador HTTP d'auditoria (87/87, autenticador simulat). Ara es comprova el **recorregut conjunt** per HTTP de loopback, preservant les classes reals del canal signat fins al punt en què es necessita una BD o document fiscal.

**Nou runner:** `sif/tests/run-uc080-signed-denial-http-no-db.php@76cc3eb182a268f7161803b3db56df5c51006025`, exactament el mateix blob Git executat amb PHP 8.4.24. El servidor escolta **exclusivament 127.0.0.1** en un port efímer, amb dades i clau de prova sintètiques. No es connecta a xarxa externa ni a MySQL.

## Fonts reals exercitades

| Component | Font exacta | Observació |
| --- | --- | --- |
| `POST /api/documents/download.php` | `1ae94a0698c8d1cfe714922bdb13e73b270d8cd0` | Endpoint PHP copiat byte-idènticament al fixture local |
| `InternalApiAuthenticator` | `23b43d847d8781e746d6571bc7c6f7dc31424ada` | **Real**, signatura SHA-256/HMAC, temps, actors i rols |
| `InternalApiRequestRepository` | `aa0e7fa5eb06cf5733ffa373081449f532b6b586` | **Real**, claim, retorn fals/409 i durabilitat; PDO simulat |
| `InternalInvoiceScopeResolver` | `9b684ed9da47c893265ac65fc1ebaf107f480f27` | **Real**, rol FULL i denegació de rols absents |
| `DocumentDownloadId` | `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` | **Real**, ID canònic 1–2147483647 |
| `SifAuditEventRepository` | `413ec87fa534d139ed7a7ad024f9032e510c7ba2` | **Real**, camps d'auditoria i correlació |
| `PrivateDocumentStore` | `903738a2ce356cc0ea37dddfd47c9f257a855202` | **Real** en la construcció del servei |
| `ConnectionFactory`, PDO/Statement i `InvoiceDocumentAccessService` final | Dobles explícits | **Simulats**, només INSERTs sintètics de claim/auditoria i denegació de document |

La simulació de PDO usa un fitxer temporal per mantenir `REQUEST_ID` ja reclamats entre peticions PHP consecutives i un segon registre temporal per a l'auditoria. Cap dels dos fitxers és una BD o un worker real. La política externa de format PDF/identitat de document és propietat de [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) i no s'ha copiat.

## Resultats executats

`php sif/tests/run-uc080-signed-denial-http-no-db.php` — **91/91 PASS, exit code 0**. S'han verificat:

- GET 405 i POST massa gran 413, abans d'activar PDO/HMAC.
- Signatura amb clau incorrecta, timestamp vençut i fallada de claim: denegació segura sense confiar en actor o request-id no autenticats.
- JSON malformat, `document_id` no canònic i document inexistent **després** de superar HMAC i claim: `sif_audit_event` usa la identitat real autenticada i el `request_id` signat.
- Rol no autoritzat: `InternalInvoiceScopeResolver` real falla abans de llegir bytes i registra una denegació transversal.
- Document ja conegut però rebutjat pel servei final: no es duplica `sif_audit_event` amb la traça per-document.
- Falla l'auditoria o existeix transacció reversible: resposta 503 genèrica, sense secrets ni registre que es presenti falsament com a confirmat.
- **Replay HTTP exacte:** una primera petició amb HMAC correcte arriba a document inexistent (404) i reclama un ID sintètic; la mateixa segona petició és rebutjada amb **409**, sense registrar un segon claim.

Les cinc regressions prèvies també s'han reexecutat sobre fonts locals amb SHA Git exactes: **17/17 + 19/19 + 15/15 + 34/34 + 87/87**, i la nova prova composta **91/91**. **Total: 263 comprovacions locals PASS / 0 FAIL en sis runners separats**, no pas un sol E2E MySQL. `php -l` dels 25 PHP del subconjunt reconstruït: PASS (inclou un lector de factures amb mètodes acotats, no el checkout complet). [Evidència JSON exacta](../../05-proves-i-evidencies/UC-080/2026-10-27-signed-http-hmac-composed-no-db.json).

### Correcció de qualitat de la regressió anterior

El runner `run-uc080-unresolved-attempt-http-no-db.php` és ara el blob `d3d4b1db863a7ddb514441001dcf58628bb19a3d`: una inserció sintètica dins una transacció implícita no apareix al registre de **files confirmades**. Es preserva el **87/87 PASS**, però amb una expectativa de durabilitat correcta.

## Límits i dependències abans d'acceptació

**NO EXECUTAT en aquest HEAD:** MySQL 8 real, locks/concurrència de clients, permisos de la BD, transaccions reals, HMAC HTTP contra el hosting, autoritzacions individuals d'alumnes/empreses, PDF/QR real i navegador. GitHub Actions continua sotmès a possibles jobs `steps=[]`; aquests no acrediten execució PHP. Crash físic #696 **AJORNAT EXPRESSAMENT**.

La decisió [DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01](../../../00-control/01-governanca/DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md) regeix la traça sense UUID fiscal. Els drets d'alumne i empresa ja estan diferenciats a les fonts històriques, però el portal extern requereix identitat/representació verificades i política per objecte abans de l'activació. Aquest canvi **no habilita portals ni amplia permisos**. Cap merge, FTP, migració, DDL, flag, SMTP o AEAT.

**DOCUMENTAT:** sí en branca; **IMPLEMENTAT:** codi UC-080 preexistent a #1363, sense nova API de producció en aquest lot; **PROVAT:** 263 controls locals sintètics; **VERIFICAT HOSTING:** no; **DESPLEGAT:** no. La UC-080 no es declara acabada.

## Compatibilitat addicional comprovada amb el front UC-078 (sense merge)

A la continuació s'ha llegit la PR propietària [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) al HEAD `d41ad866322e40b9d7fab9b84ded91bcd5953b18`, política `ResolvedDocumentAuthorizationPolicy.php@e621acd99ff446c56468b4180df55cc8ecbebcd7`. Aquest blob s'ha sobreposat **temporalment** a una còpia local de les fonts exactes de UC-080 per comprovar la integració de política, sense tocar GitHub ni cap branca:

- `run-uc080-document-access-no-db.php`: **17/17 PASS** amb la política d'UC-078.
- Smoke PHP local de 8 casos: PDF autoritzat per factura pròpia, XML i QR no autoritzats, document d'una altra factura, UUID amb majúscules/minúscules equivalents, clau d'abast duplicada/ambigua, MINIMAL i global FULL segons contracte: **8/8 PASS**.
- Finalitzada la prova, restaurat i comprovat el SHA de la política de `main` `6a98804ccda22444475253631369e042809510ea`.

**Aquests 25 controls addicionals no s'inclouen dins dels 263 PASS dels sis runners de UC-080** i no són un checkout/CI combinat. La #1362 continua **DRAFT** i requereix revalidació del HEAD abans d'una fusió autoritzada. No s'ha promocionat ni copiat aquesta política a #1363.

