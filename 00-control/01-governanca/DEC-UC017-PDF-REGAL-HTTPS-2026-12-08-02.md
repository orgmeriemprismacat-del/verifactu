# DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02

**ACORDADA expressament el 08/12/2026 per Meriem:** «fem aixo doncs. apunta aquesta decisio», en acceptar l'alternativa d'un únic endpoint PHP a WEB per recuperar la targeta privada des de PAY mitjançant HTTPS autenticat.

## Decisió i motiu

Substituir la compartició física de directoris entre WEB i PAY per una comunicació HTTPS autenticada, de només lectura, aprofitant el patró HMAC existent. Simplifica la configuració i independitza els dominis dels UID, ACL i open_basedir de Comvive. Afegeix un petit client i endpoint; no pressuposa menys codi que una lectura local.

Substitueix **només l'opció de transport** de [DEC-UC017-PDF-REGAL-WEB-2026-12-08-01](DEC-UC017-PDF-REGAL-WEB-2026-12-08-01.md). Es conserva la #2149 integrada: reserva, PDF anticipat a WEB, codi original, custòdia privada, idempotència, segell, integritat, dissenys, reintents, vigència i guardes SIF. No es canvien el dret de bescanvi ni la política fiscal. El document comercial continua a WEB; factura i registres fiscals continuen a SIF.

## Contracte mínim

- Un únic endpoint PHP de WEB, URL final a concretar segons les rutes del projecte. No és un enllaç públic de descàrrega. Cap accés per simple ID o codi de regal, cap URL permanent del PDF.
- Operació de metadades: abans del pagament, PAY comprova la disponibilitat i obté prova de custòdia (ID, entorn, hash de camps, hash del PDF, mida), sense bytes del PDF, dades personals ni codi. SIF congela la prova al mateix SNAPSHOT_JSON.
- Operació de descàrrega: només el servei SIF/PAY autoritzat pot demanar els bytes originals després d'acreditar el cobrament i les condicions del lliurament o recuperació. La petició signada ha de vincular operació, entorn, ID, prova i autorització de pagament; no confiar en un boolean del navegador. La responsabilitat de verificar el cobrament roman al SIF.
- Reutilitzar el patró de comunicació HMAC existent, amb secret dedicat per propòsit i entorn, timestamp, nonce, protecció contra replay, TLS verificat i orígens fixos. Retorn limitat, sense redireccions, sense logs de PDF, codi, secret o dades personals. Validar integritat i mida al receptor PAY abans d'adjuntar.
- Adaptar els dos consumidors de la lectura física: RedsysGiftPaymentIntentService i PaidGiftCardService (inclosa la recuperació autoritzada que el reutilitza). Conservar els controls de notificació, pagament, identitat, vigència i outbox. No duplicar el PDF de forma persistent, ni regenerar després del pagament, ni crear un altre worker o BD.
- Absència o error abans del pagament: bloquejar l'intent nou; després del cobrament: incidència/reintent de lliurament, no repetir cobrament ni factura. Sense fallback silenciós.
- WEB conserva l'arrel privada física (0700/0600), PAY no necessita accés al filesystem de WEB. Eliminar la dependència operativa de la ruta compartida al nou transport; no retirar configuració antiga sense comprovar intents existents. Conservar els PDFs antics i la prova dels intents marcats, inclosos reintents després de KO; no migració/backfill automàtic.
- No activar flags, desplegar o canviar la política legacy per aquesta decisió documental. No reobrir funcionalitats ajornades d'Intranet o històrics.

## Seguiment

- [#2153](https://github.com/orgmeriemprismacat-del/verifactu/issues/2153): implementació de l'endpoint i client i proves.
- #2028 (custòdia) i #2027 (lliurament): dependència d'acceptació de #2153.
- #2151 (preflight de directori compartit): substituïda, no integrar com a prerequisit. Es conserva l'històric.
- QA DEV/PRE: signatura vàlida/errònia/caducada, entorn erroni, descàrrega abans del pagament denegada, mateix hash en metadades/lliurament/reintent, document absent/corrupte/timeout, absència de publicació de fitxers i circuit antic intacte.

**Estat: DECISIÓ ACORDADA / IMPLEMENTACIÓ HTTPS PENDENT / NO-GO operatiu.** Aquesta decisió no acredita configuració real, proves o desplegament.
