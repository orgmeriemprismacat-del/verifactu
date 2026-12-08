# DEC-UC017-PDF-REGAL-WEB-2026-12-08-01

**ACORDADA expressament el 08/12/2026 per Meriem:** «apunta aquesta decisió i aplica», després de confirmar que la targeta es pot generar quan es crea el regal i enviar només després del pagament.

Substitueix parcialment DEC-UC017-PDF-REGAL-POSTPAGAMENT-2026-11-28-01 en ubicació i moment del render. Preserva pagament, factura, dret, codi, vigència, verificació d'integritat, destinatari autoritzat, outbox existent i no exposició pública. La targeta és un document comercial, no fiscal.

## Contracte
- WEB: crear regal i codi original, llegir personalització de la fila persistent (no POST), generar PDF definitiu en confirmar la reserva i conservar-lo fora del DocumentRoot; no retornar-lo ni adjuntar-lo al correu de comanda. No incloure caducitat dependent del cobrament.
- Custòdia: directori privat, identificador intern regal.ID + entorn (no CODI al nom), PDF i metadades SHA-256 publicats conjuntament, sense sobreescriptura de targeta completa. Fitxers 0600 i directori 0700; configuració explícita. No regeneració en replay, no lliurament prepagament.
- SIF: nou intent Redsys verifica la targeta preparada i congela prova (identitat, hash de camps, hash del PDF, mida) dins SNAPSHOT_JSON. En pagament confirmat/dret acreditat, el compositor recupera només els bytes exactes i conserva les guardes existents. No render postpagament per intents marcats, fins i tot si el flag canvia. Els intents antics no marcats i documents SIF existents mantenen el circuit anterior; no migració ni backfill.
- En cas d'absència/corrupció/desajust, bloquejar el nou intent abans de cobrar o deixar el lliurament en incidència després del cobrament; no crear cap codi ni factura nova. La fallada inicial de render és recuperable en replay de la reserva persistent si existeix el marcador privat de preparació amb els mateixos camps i no hi ha segell de publicació. El segell es crea abans de publicar els bytes i no s'elimina; si manca el PDF després del segell o manca evidència de preparació, revisió explícita, mai regeneració. Es requereix conservar tots dos marcadors i no admetre pagament sense document en el circuit nou. El rollback a legacy amb reserves noves no està autoritzat sense conciliació.
- No canviar el circuit legacy amb cutover OFF; no reobrir històrics, permisos Intranet, ni lliurament fiscal separat ajornats.

## Opció tècnica candidata (pendent d'acreditació Comvive)
Arrel física de WEB privada, compartida amb PAY del mateix entorn, amb accés de lectura dels processos autoritzats. No API ni URL pública; si els UID/ACL o open_basedir de Comvive impedeixen accés compartit, implementar transport intern autenticat amb permisos de lectura i hash, no obrir el directori. Aquesta opció és una decisió tècnica de la candidata, no configuració real acreditada.
- SIF_GIFT_WEB_CARD_ENABLED=1 en WEB i PAY només després de QA i coordinació amb cutover; per defecte 0. SIF_GIFT_WEB_CARD_ROOT i SIF_GIFT_WEB_PUBLIC_ROOT són rutes absolutes físiques, no URL. Arrel dedicada i privada per entorn, sense permisos a altres; fitxers 0600 exigeixen identitat de procés compatible.
- No retirar les rutes ni desactivar unilateralment durant intents nous/retirement; conservar lectura dels marcats i conciliar qualsevol rollback abans de generar nous intents.
- No desplegament, migracions, flags reals ni SMTP. Reconciliar #2114 (RegalCurs i manifest) i altres PR abans del merge.
- Proves pendents: PHP, Dompdf, MySQL, hosting i HTTP, permís físic, reserva amb error/replay, prepagament sense exposició, nou intent/KO/OK/replay, canvi de personalització, corrupció, concurrència, mateix hash al correu; regressió d'intents antics sense marcador.

## Continuació: reconciliació #2114 i recuperació del primer render
- Integra el delta de desbordament #2114 sense substituir el canvi de custòdia: regla tipogràfica, previsualització i 422 de reserva nova; no revisió dels estils. Conserva els PDFs ja publicats.
- Marcador de preparació vinculat a regal.ID/entorn/hash dels camps; lock de fitxer i segell immutable prepublicació. Es permet repetir un render inicial fallit només des de la mateixa reserva i amb evidència no segellada. Si la publicació és incerta o s'ha perdut el document, no renderitzar. La durabilitat dels marcadors depèn de l'arrel privada i del filesystem; no netejar els marcadors, no rollback unilateral. Si falla abans de crear el marcador (inclosa la finestra INSERT→marcador), revisió explícita. No acredita encara el cas de fallada física del servidor.
- Regressions preparades per fallada inicial, camps divergents, recuperació i desaparició del PDF després de segell. Proves reals, permisos, compatibilitat de flags i Comvive pendents. No GO.

- Resposta AJAX 503 específica en fallada de custòdia després de reservar: no iniciar altra comanda ni pagar, repetir la mateixa confirmació. La sessió de previsualització no es consumeix en excepció; cal acreditar la conducta real del JS i del token temporal en DEV/PRE. No prometre recuperació passada la caducitat o si cal reconciliació explícita.

## Reconciliació de la #2149 amb main
- Preserva la nova confirmació fiscal del comprador (metadades i fresh ticket), incorpora el desbordament #2114 i el tractament específic AJAX/JS de la preparació fallida sense iniciar una altra reserva.
- La lectura exigeix també el segell de publicació coherent amb el PDF; un reintent després de denegació conserva la prova del document original encara que canviï el flag. Sense activació de flags ni desplegament. QA real de Comvive i flux complet pendent.

## Preflight d'accés físic WEB/PAY (08/12/2026)
- #2149 integrada a main. Per acreditar el hosting sense alterar intents existents, es prepara una prova temporal DEV/PRE amb variables QA separades. Important: una arrel operativa PAY no buida ja condiciona intents nous; no configurar-la per fer només la prova.
- Vegeu [procediment FTP/Comvive](../../sif/scripts/qa/UC017-WEB-PAY-CUSTODY-PREFLIGHT.md). Writer WEB HTTP, reader PAY HTTP i reader del cron PAY CLI: mateix nonce/hash/mida/codi, sense regal real. Pendent execució i verificació del mapping Apache; sense GO ni flags operatius.
