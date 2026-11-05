# EXEC-MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30-24

**Estat:** continuació tècnica de l'encàrrec ACORDAT de #1410.
**Font:** «continua» després de `0695418`, 30/10/2026. La preparació de codi,
scripts i comprovacions està autoritzada; no hi ha una aprovació funcional,
fiscal, de permisos o d'aplicació real nova.

Es mantenen [DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01](DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01.md)
i [la consolidació després de l'auditoria](EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08.md).
Main contrastat: `f5a6c36573026dafb2991957c5b0c7aef90c75f9`; aquesta continuació
no l'adopta ni resol conflictes per sobreescriptura.

## Problemes i implementació autoritzada

1. **INTRA ja té la separació original.** `entitats` i `entitats_resp` són
   dues taules de la font i l'ETL existent conserva ID, ID_RESP, DATAI i DATAF.
   No falta un altre migrador de responsables. Falta contrastar la referència
   temporal que usa el lector UC023: grup existent i màxim una versió activa.
   Completar els diagnòstics existents amb una data DATETIME literal explícita,
   sense hora actual implícita ni atribució de zona horària desconeguda.
   Finestres invàlides donen resultat no qualificat, no una falsa absència.
   Separar solapament estricte i contacte de límits inclusius. No modificar dates,
   responsables, rols o FK; ID_RESP no és una clau única de versions.
2. **El postflight INTRA confonia candidats amb files d'origen.** Els tres
   RBAC nous no existeixen a l'original; 49/577/81 són candidats d'un tall de
   revisió, no recomptes d'origen ni permisos aprovats. Corregir l'etiquetatge
   del SELECT existent. Les sis taules noves no tenen un recompte original;
   tampoc no s'exigeix que la història operativa preexistent sigui buida.
   Reutilitzar l'únic builder de permisos i completar els diagnòstics de tokens
   repetits sense generar grants.
3. **El reconciliador històric UC011 té un altre contracte d'entrada.** Els
   quatre CSV d'identitat/material/lineage existents no equivalen als cinc CSV
   `UC011-HISTORY-EXPORTS-V1` que consumeix el reconciliador propietari d'història
   econòmica. Preparar aquests cinc exports privats i el manifest exacte,
   reutilitzant els lectors de dumps, validador DDL/INSERT, Decimal i private_io.
   Vincular el descriptor al contracte propietari auditat a
   `a44e77e602fb504f48c7b53840cecdf40a099a18`, encara en #870 oberta.
   No executar, copiar o substituir el reconciliador, classificador o writer;
   no generar claus HMAC ni aprovar admissibilitat econòmica. Conservar literals,
   NULL/buit/zero i multiplicitats en evidència privada; no afirmar equivalència
   de collations o normalitzacions SQL no acreditades.
4. **Inventari del backfill de regals.** Contrastar el servei i CLI existents
   d'UC018 abans de dir que `regal` només té una còpia directa. Registrar el
   seu contracte condicional i els gates existents, sense invocar-lo, crear
   drets per USAT/FACT_REL o duplicar el servei. La còpia original no canvia.
   La presència del servei no acredita autorització històrica: també crea
   operacions PAID/BILLABLE, snapshots de preu/impost EXEMPT/0, drets ACTIVE
   amb data actual i events, i pot actualitzar una operació
   READY_FOR_PAYMENT/INTENT_CREATED/INVOICED a PAID.
   Aquests efectes requereixen revisió material i d'autoritat UC017/UC018;
   no s'accepten com una còpia neutra ni com una execució aprovada aquí.
5. **Precisió UC125.** Distingir el DDL SIF de consentiment ja existent del
   contracte WEB `subscriptors` no acreditat. Una manca del model WEB no és
   absència d'estructura de tota UC125; cap taula es crea per inferència.

## Alternatives i fronteres

Es rebutgen un segon ETL de taules ja separades, la fabricació d'història
temporal/comercial, un segon builder RBAC, l'equivalència de CSV només pel nom,
la síntesi de cobraments o la còpia d'una implementació propietària oberta.
El perfil UC011 seleccionat `126b54e3` i els seus 32 pins continuen intactes;
el descriptor nou documenta una dependència separada, no una adopció del HEAD.
La candidata #1432 i els seus predicats no s'integren per aquesta continuació.

Els 148 SQL SIF, plans 88/89/90, ledger, fonts originals i talls de prova es
conserven. Les actualitzacions de bindings documentals s'han de declarar amb
SHA/anchor i abast tancats; no ampliar automàticament autoritat d'una font.

Cap SQL a web_dev/gestio_dev/intra_dev/sif_dev o producció. Cap DROP/TRUNCATE,
ledger manual, grant, seed, factura modificada/reemesa, cobrament, nou hash
fiscal/AEAT, SMTP, activació, desplegament o merge. Només assaigs locals
autoritzats en esquemes migration_lab_* verificats. Dumps, exports, deltes,
IDs i empremtes de dades fora del repositori; manifest complet només després
de comprovar entrada, sortida i codi abans/després, sense sobreescriptura.

**Lliurament:** DOCUMENTAT; implementació i proves segons els fitxers i rebuts
finals. No és una migració executada a DEV, resolució de divergències,
validació funcional al hosting o certificació de tota la migració.
