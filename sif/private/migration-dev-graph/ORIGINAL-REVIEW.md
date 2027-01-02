# Contrast paral·lel dels originals retinguts (PROD)

Cohort exacta: 56.422 components `GRAPH_ORIGINAL_CHANGED` del PREVIEW acabat `prod-historical-bulk-20270102-03`, segellat `2dfa7bc79bd14aafdcc3d805f473c3c0dbc508f06fcc63799eeba6aa8b42806a`. No inclou els 53.338 READY ni la resta de motius de retenció. No reexporta DEV ni refà el PREVIEW.

## Desplegament mentre l'APPLY principal està en curs

A PAY PROD, publicar els fitxers `private/migration-dev-graph/original-review.php`, `private/migration-dev-graph/original-review-cron.php` i `private/migration-master/panel.php`. No substituir `cron.php`, `bootstrap.php`, `graph.php`, `target.php`, `transport.php`, `schema-compat.php`, `panel-apply-cron.php`, `panel-authorization.php` ni els locals o rebuts del run. Conservar les autoritzacions i checkpoints originals. No cal cap configuració nova ni cap flag.

Programar un cron independent de PHP CLI cada minut per a `htdocs/private/migration-dev-graph/original-review-cron.php` (mateix PHP CLI de PAY que el cron mestre). No encarregar-lo a la cua mestra: només consulta GESTIO en una transacció READ ONLY, sense connexió WEB/SIF, sense demanar locks d'escriptors. L'únic lock és el del seu directori privat. El límit de feina és 512 components per tick i pressupost orientatiu de 6 s, més inicialització/lectures i el final del bloc. Si afecta la càrrega, pausar només aquest cron. No tocar el cron principal.

El panell mostra els recomptes i el progrés. Després dels primers ticks, consultar `htdocs/private/migration-original-review-data/prod-historical-bulk-20270102-03/report.json`; hi ha una mostra exacta privada per patró. En acabar, pausar el cron auxiliar. La lectura és rolling; no certifica que GESTIO no hagi canviat després.

## Interpretació i següents passos

- `ORIGINAL_EXACT_NOW`: l'original és idèntic en aquesta observació. Candidat a contrast posterior independent, no es declara READY.
- `AMOUNT_REPRESENTATION_ONLY`: els imports tenen exactament els mateixos cèntims i la resta de camps coincideixen. Sense arrodonir, canviar signe o equiparar NULL a zero. Candidat a un PREVIEW residual que acrediti la identitat i totes les relacions.
- `PAYMENT_METADATA_ONLY`: només divergeixen `num_comanda` i/o `data_pagament`. No autoritza cap trasllat; contrastar l'origen del cobrament.
- `FISCAL_OR_IDENTITY_DIFFERENCE`: divergència en un altre camp, combinació de camps o import real. No sobreescriure o modificar l'original.
- `ORIGINAL_INVALID_OR_MISSING`: manca la fila, és ambigua, invàlida o no acredita identitat/data històrica.

El detall de cada component queda en pàgines privades amb SHA. Una família amb diferents originals rep la ruta més restrictiva. Cap fila ni registre fiscal es modifica, cap incidència es declara resolta automàticament i no es prepara cap autorització APPLY. Les rutes serveixen per construir lots residuals després d'observar la divergència real. El segon contrast no depèn de l'estat `UNCERTAIN` del mestre però no el resol: cal conservar i revisar per separat el rebut/checkpoint de l'APPLY principal.

## Si el mestre mostra UNCERTAIN sense informe

El mateix `panel.php` mostra una observació dels fitxers d'APPLY: les tres versions esperades, directori privat, autorització, checkpoint i rebut. No modifica la cua. L'absència de rebut no prova l'absència de commits; si falta l'informe es necessita també el checkpoint i el diagnòstic de l'arrencada CLI. No reautoritzar, reexportar o substituir un fitxer vinculat per intentar esborrar el bloqueig.
