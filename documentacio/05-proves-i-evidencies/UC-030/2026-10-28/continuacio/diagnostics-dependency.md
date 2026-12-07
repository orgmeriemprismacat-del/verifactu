# Lectures UC054/077 i proposta de continuació UC030

Data: 28/10/2026. Revisió estàtica, no prova d'entorn ni execució d'un nou release.
Main immutable: `ebc252d5fbe687741405b14262c1feddb821b272`.

## Conclusió

Modificar #924 no és una dependència d'execució obligatòria del worker canònic.
`run-aeat-worker.php` valida configuració AEAT, esquema i àmbit fiscal i crida
`SerialWorker` directament; no usa el resultat del CLI preflight de cua.
La implementació UC030 pot exposar al seu endpoint nou el capçal físic, l'efectiu,
el receipt, les limitacions i HOLD, amb autorització i identitat exactes.
No ha de presentar aquest resultat com a disponibilitat global d'enviament.

La coherència general del diagnòstic és una dependència real de #924 i #922:
després de reconèixer un terminal revisat, el vell `head` continua sent físic i
l'alerta `AEAT_DEAD_LETTER_HEAD_BLOCKED` no descriu necessàriament el capçal
efectiu nou. Els comptadors DEAD_LETTER i els incidents històrics continuen
sent correctes. El llindar global pot continuar produint NO-GO per la seva
pròpia política; no cal ni es pot silenciar-lo per obtenir un PASS.

Es pot completar el nou recorregut additiu UC030 i el seu consumidor propi sense
reescriure els fitxers dels propietaris. No es pot anunciar com a completada
l'alineació de totes les lectures i preflights UC054/077. Si aquesta alineació
s'inclou en la condició de tancament concreta, cal composició amb els owners.

## Evidència fixada a main

| Fitxer | Línies | Observació | Propietari obert |
| --- | --- | --- | --- |
| `sif/src/Repository/FiscalQueueMetricsRepository.php` | 54–61, 88–103 | `head` = primer `STATUS <> 'SENT'`; no coneix receipt. | #924 |
| `sif/src/Service/AeatQueueOperationalAlerts.php` | 109–117 | DEAD_LETTER agregat o capçal produeix alerta; comentari afirma que el worker no el pot superar. | #924 |
| `sif/public/api/aeat/operations.php` | 127–159 | `queue_operationally_ready` depèn d'absència d'alertes; exposa `queue_head`. | #924 |
| `sif/scripts/preflight-aeat-worker.php` | 67–71, 91–97 | snapshot, alertes, `ready_to_send = ready && alerts === []`. | #924 |
| `sif/src/Repository/AeatOperationsReadRepository.php` | 10–15, 23–26 | summary passa les mètriques/projecta el mateix `head`; no afegeix estat efectiu. | #922 |
| `sif/scripts/run-aeat-worker.php` | 104–142 | valida AeatPreflight/esquema/àmbit i crida SerialWorker; sense mètriques/alertes UC054. | Cap dels 198 fronts al tall |
| `sif/src/Aeat/SerialWorker.php` | 61–99 | capçal físic, estat, HOLD i termini abans de processNext al baseline. | Cap dels 198 fronts al tall |

Blob `preflight-aeat-worker.php`: `47b4fde37c66663bd4cdf1f575170bb8c1c53cab`.
Blob `run-aeat-worker.php`: `41d14f8f6e33252d33e3625b0ba7ddfae94131e3`.
Blob `AeatOperationsReadRepository.php`: `f0fcbd59acc6be7048fe088743f34258ff257491`.
La resta de blobs consta a [ownership.json](ownership.json).

PR924: OPEN/DRAFT, `c034f93a19641e6efd4a215a75f6943739363d84`.
PR922: OPEN/DRAFT, `417c1d6b629f6e2a31476c9eacef4d209e885023`.
Port selectiu històric #924 ja integrat via UC077; no s'afirma que tota la PR
continui absent de main.

## Prova a deixar al propietari

Preparar terminal REJECTED/DEAD_LETTER, successor ANULACIO RECHAZO_PREVIO aprovat
i receipt verificat. La lectura nova distingeix el capçal físic i l'efectiu;
la lectura antiga encara indica el predecessor. Repetir amb receipt absent,
malformat, HOLD, REVIEW i una fila PENDING intermèdia. La futura alineació ha
de preservar els comptadors/incidents, les alertes agregades explícites i la
denegació per incertesa; no pot marcar la factura o cua com SENT.

Cap fitxer dels fronts propietaris s'ha modificat. La candidata UC030 implementa el seu propi recorregut i observació; l'alineació transversal queda registrada com a DEP-UC030-03.
