# GRUP V1 — Validació executable de la frontera de revisió

**Data:** 14/10/2026. **Base:** `78e6878c15b86092f80fc294c69df74a97a77d6c`.
**Abast:** correcció de la consulta existent de #857, dependent de la custòdia #854; seguiment #847. No s'afegeix un altre preview ni un executor de cobraments.

## Resultat verificat

S'han reconstruït localment set fonts del repositori i comprovat els seus Git blob SHA abans d'executar-les. PHP **8.4.24**, CLI i OpenSSL reals, amb claus sintètiques; no és un clon complet ni una instal·lació del hosting.

La prova original `run-group-v1-sif-preview-pure.php` passa **abans i després** del canvi. La primera bateria addicional de 14 comprovacions va donar **4 PASS / 10 FAIL** sobre el codi base. Després de corregir-lo i ampliar els controls de configuració, la bateria dóna **24 PASS / 0 FAIL**. Inclou dobles PDO (no MySQL) i un control estàtic de l'ordre de crides a l'endpoint. Cinc fitxers PHP tenen `php -l` correcte; el runner té `bash -n` correcte.

[Evidència d'execució](../05-proves-i-evidencies/2026-10-14-group-v1-review-validation.log) · [manifest de fonts](../05-proves-i-evidencies/2026-10-14-group-v1-review-sources.json).

## Correccions aplicades

| Frontera | Abans | Ara |
| --- | --- | --- |
| Identitat de BD | ENV/host DEV no comprovaven el destí físic abans de l'autenticació | DSN únic `dbname=sif_dev` abans de connectar; `SELECT DATABASE()` ha de retornar `sif_dev` abans del nonce HMAC i de la consulta |
| Vinculació operativa | `IDPAG` es llegia però no es comparava entre intenció/notificació/pagament | Incoherència explícita `SIF_ORDER_BINDING_CONFLICT`; absència `SIF_ORDER_BINDING_INCOMPLETE`. Mai s'utilitza GET |
| Assignacions sense factura | `INNER JOIN factura` podia amagar files òrfenes | `LEFT JOIN` les conserva i les classifica com a conflicte |
| Recompte amb límit | La tercera fila retornada per `LIMIT 3` provocava excepció genèrica | `CONFLICT` i indicació de truncament/recomptes mínims; no afirmar inventari complet |
| Errors PDO | Alguns retorns `false` de controls/execute/commit no es comprovaven | Refús explícit, rollback si correspon, mai èxit després de fallada |

Les proves de retorns PDO `false` són comprovacions defensives en mode simulat; no s'afirma que `ConnectionFactory`, que configura excepcions, hagi fallat així al hosting. L'escenari d'assignació òrfena modela el comportament del JOIN; SQL/MySQL real continua pendent.

## Coordinació amb la PR #839

S'ha consultat #839, **OPEN/DRAFT**, head `4ceea0efa037399eeabf02729420502fedf8e857`. Ja treballa journal, signatures, secció crítica i worker. No es duplica ni es fusiona aquest lot des d'aquesta tasca. El seu `GroupV1SifReadOnlyPreviewService` conserva el mateix blob base `77636f0b1348507364a5c1be02bf05eb2632e656`, de manera que aquesta correcció és un delta independent a reconciliar en incorporar nou main.

## Vigència i acceptació

**SUPERADA PER aquest document:** l'estat «proves PHP no executades» de la continuació #857, únicament per l'abast local descrit. El contingut i les limitacions dels dossiers anteriors es conserven.

**A — Codi, funcionalitat o decisió pendents:** resolució econòmica auditada de REVIEW, contracte d'evidència independent de l'adquirent, atribució fiscal/inscripcions, i integració verificada de #839 quan correspongui. Aquesta prova de lectura no substitueix cap d'aquests circuits.

**B — Entorn/dades/proves posteriors:** MySQL 8 i permisos SELECT de negoci, nonce d'autenticació, HTTP/HMAC real, concurrència entre connexions, FTP, evidència bancària, rotació de claus i E2E Redsys. Cap importació, cap flag activat ni desplegament.

`WEB.fact_rels` continua tractada com a **migrada**; no es toca ni es torna a crear. No s'aprova cap exclusió comercial PACK/GRUP, ni s'infereix propietat fiscal a partir d'un IDPAG coincident. Totes les respostes conserven `REVIEW_REQUIRED`, `ready_for_write=false`, `may_create_payment=false` i `may_create_invoice=false`.

Execució reproduïble: `bash sif/tests/run-group-v1-review-validation.sh`.
