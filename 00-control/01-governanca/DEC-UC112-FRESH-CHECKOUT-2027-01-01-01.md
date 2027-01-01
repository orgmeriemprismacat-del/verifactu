# DEC-UC112-FRESH-CHECKOUT-2027-01-01-01 — Nova comanda immediata per cada nova confirmació

**ACORDADA expressament per Meriem, 01/01/2027:** «corregeix els cinc circuits perquè cada nou intent generi una nova comanda sense esperar que caduqui l'anterior i es detectin els cobraments duplicats. integra-ho amb el main, sense activar cap flag ni efectuar cap cobrament ni consulta bancaria.»

## Problema i decisió

Redsys ha rebut una segona presentació de la mateixa comanda de la matrícula 184712 i ha mostrat «Número de pedido repetido». La reserva local de 30 minuts no és una garantia de reutilització del número al TPV. Es descarta esperar el TTL, eliminar físicament la fila o certificar impagament sense evidència.

DEV i PROD: una nova confirmació de pagament que arriba pel creador canònic signat PAYMENT_CHANNEL pot substituir un PENDING encara vigent. El marcador intern fresh_checkout no surt del JSON del navegador ni dels actors genèrics. L'autenticació HMAC i el claim durable de request_id continuen rebutjant la retransmissió signada idèntica. Una petició tècnica interna sense marcador conserva el replay preexistent; per UC088, una clau request_key ja existent conserva el replay i una clau nova permet renovació. Una petició nova amb un nou request_id no és el mateix replay signat. PRE manté la política anterior.

Sota els locks/transactions i amb la mateixa validació econòmica, fiscal i OTP existent, preservar DS_ORDER, UUID, snapshot, import i termini antics amb estat SUPERSEDED, desvincular el punter de l'owner i crear una ordre nova. Rollback si falla la nova creació. Inclou CURS, AP aprovat, USOC alumne/directe, PACK (inclosa fracció), GRUP, REGAL i la ruta de clau UC088. PACK genera ara la nova comanda al servidor SIF i PAY ha d'utilitzar la comanda canònica de la resposta. Els controls locals de recepció signada, notificacions, CHARGE, receipt claim i cua continuen impedint ignorar un cobrament o una incidència per resoldre. No es canvien saldos, descomptes, permisos ni flags.

## Duplicats i límits

La substitució local no anul·la l'ordre al banc. Si s'autoritzen dues comandes solapades, el callback existent conserva la notificació i la traça; crea incidència HIGH REDSYS_DUPLICATE_CHARGE i posa en REVIEW l'autorització solapada no consolidada. No hi ha segona assignació automàtica ni devolució automàtica; una autorització tardana d'un SUPERSEDED requereix revisió. No es pot garantir que el banc no carregui dues targetes abans de rebre els callbacks. No hi ha consulta bancària, cron bancari ni mutació administrativa de dades. Els controls de saldo no impedeixen un primer intent simplement perquè s'hagi visitat el TPV.

**SUPERADA PARCIALMENT** DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01: només la condició de venciment/reutilització per a una nova confirmació. Continuen vigents la custòdia, les fronteres d'altres operacions administratives i la detecció de duplicats.

## Estat

DOCUMENTAT i IMPLEMENTAT: quatre punts d'entrada PAY signats, serveis CURS/AP/USOC/PACK/GRUP/REGAL, variant UC088 i nucli de substitució. PROVAT: PHP 8.3 WASM, sintaxi i 196 comprovacions offline (PDO doble, actiu amb i sense nova confirmació, custòdies, límits d'entorn, wiring i detector). VERIFICACIÓ HTTP, MySQL real, concurrència de notificacions i FTP pendents. No es declara retirada de la comanda real ni prova Redsys. No hi ha impacte funcional en pantalles o ACL INTRANET; es reutilitza la infraestructura d'incidències. Cap canvi fiscal.
