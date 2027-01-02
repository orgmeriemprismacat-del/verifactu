# Traspàs residual PROD: originals amb els mateixos cèntims (02/01/2027)

Lot separat `prod-historical-amount-residual-20270102-01`, exclusivament els
56.422 components GRAPH_ORIGINAL_CHANGED del PREVIEW principal segellat
`prod-historical-bulk-20270102-03`. No repetir els components READY d'aquell
pla. Reutilitza el manifest DEV i fitxers gzip ja presents a PROD. No restaura
una BD ni crea factures, rebuts o registres fiscals nous.

**No desplegueu durant l'APPLY principal:** preserveu fitxers, configuració,
pins, informes, permisos i checkpoints. Després del FINISHED principal, pugeu
els cinc PHP amount-* (cinc PHP en total:
tres entrypoints, engine i política), i els quatre PHP modificats de
migration-master (tasks, workflow, catalog, panel). Transferència binària;
fitxers privats. No canviar graph.local.php ni activar cap cron nou.
El cron mestre executa només un propietari per torn.

1. `PREPARAR dev-graph-amount-preview prod-historical-amount-residual-20270102-01`.
2. Revisar l'informe FINISHED i el nombre de READY. Només compara cèntims
   exactes representats com a decimal; no arrodoneix. Import igual i la resta
   dels camps exactes és una condició necessària, no garantia de READY.
   El motor comprova també documents, matrícula, identitat, relacions,
   esquema i col·lisions. Reté tota diferència real.
3. Formulari APPLY residual: confirmar una còpia recuperable **actual**, amb
   les dues referències i els escriptors aturats.
   `APLICAR dev-graph-amount-apply prod-historical-amount-residual-20270102-01`.
   No hereta l'autorització del lot principal.
4. `PREPARAR dev-graph-amount-verify prod-historical-amount-residual-20270102-01`.
   Verifica exclusivament la mateixa cohort READY. No equival a tall GO.
 
Els fitxers privats es creen a `migration-amount-residual-data/{run}/`.
Els grafs originals no es reescriuen: únicament es normalitza la comparació
de l'evidència en memòria. El contrast independent GESTIO pot acabar mentre
continua l'APPLY principal. El residual comparteix el lock de l'APPLY
principal i exigeix el rebut terminal segellat. La preparació no escriu BD.
Els 8 components amb diferències observats en el report parcial no es
consideren resolts. Revalidar altres holds i preparar lots disjunts amb
proves pròpies abans de la reconstrucció general.
