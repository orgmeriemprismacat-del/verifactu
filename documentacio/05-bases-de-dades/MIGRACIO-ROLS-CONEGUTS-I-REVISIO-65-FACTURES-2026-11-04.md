# C40 — permisos coneguts i revisió de les 65 factures

[Decisió i aclariment expressos](../../00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md).
Continua la preparació de #1410 sobre C39 `b1f26f6`, sense aplicació a BD
reals. `gestio.factures` és la font original: s'ha implementat la preparació
de 65 còpies administratives absents i 64 candidats canònics per al migrador
històric SIF. Una rectificativa conserva els camps fiscals no determinats en
revisió. No cal una segona base de dades per acreditar aquesta font.
La confirmació posterior d'anul·lació íntegra i el contrast amb la baixa
consten al [suplement factual de la rectificativa](MIGRACIO-RECTIFICATIVA-HISTORICA-REVISIO-2026-11-04.md).
Aquest suplement no modifica els inputs ni els resultats del tall C40.

## Permisos: preparació aprovada i abast real

El builder existent prepara **737 relacions candidates**:54 d'usuari/rol,
596 permisos d'apartat i87 associacions READ de funcionalitat. Quatre
referències als rols absents10/11/12/72 queden en quarantena privada, amb
literal i procedència conservats; no s'inventa cap definició de rol.

La responsable aclareix que les funcionalitats apareixen al `main` i enllacen
a l'apartat. READ representa aquesta navegació, amb IDs exactes:1 no és10.
No converteix les accions internes en consultes de només lectura; les
facultats d'edició d'apartat continuen separades. No es preparen permisos
WRITE/APPROVE/ADMIN de funcionalitat a partir d'aquest camp.

El codi legacy continua llegint `ROLS`; el seu filtre de menú amb LIKE no
s'ha substituït en aquesta migració. Les taules normalitzades de permisos
de funció/apartat encara no són consumides per l'autoritzador runtime.
La preparació no acredita que s'hagi desplegat una transició de permisos o
que la quarantena hagi revocat accessos en el codi legacy actual.

S'ha ampliat el mateix builder amb `--permission-scope user-and-apartat`
per poder preparar els dos dominis sense aprovar funcions. Es conserva
`all` per defecte i el gate `--approve-function-read`; després de l'aclariment
expressat també s'ha preparat privadament l'abast complet737. El report
resol només el significat READ aprovat i manté visibles les quatre referències
en quarantena. Els650 candidats anteriors es conserven com a antecedent.

El SQL es genera amb ROLLBACK, sense connexió. La seva projecció de dades
prové dels originals pinats i dels lots preparats, **no d'un export actual
postcòpia**. L'INTRA del dump aportat encara és buit. Abans d'aplicar cal
copiar el legacy, exportar el destí poblat, revisar el SHA canònic fresc i
regenerar amb la mateixa eina i els mateixos gates.

## Què s'ha revisat de les factures

S'han seleccionat exactament les65 absències administratives del material
original ja preparat, conservant els24 camps i les seves claus. El
reconciliador propietari UC011 confirma65/65 absents de SIF als snapshots,
també després de comprovar coincidències alternatives de número. Aquest
resultat no acredita la situació actual del hosting.

| Observació verificada | Resultat | Límit |
| --- | --- | --- |
| Tipus i signe |64 A positives i1 R negativa, emissor Asso/2026 | El signe d'una R no prova per si sol el motiu fiscal |
| Identitat i numeració |65 IDs/números únics; cap número ocupat o vincle d'origen SIF observat | Cal revalidar sobre exports actuals abans d'importar |
| Dates i imports |Formats, any/numeració i precisió coherents als65 registres | No és validació material de línies/impostos o prova de cobrament |
| Receptor i conceptes |Camps originals de nom/NIF/adreça/concepte presents | Presència no equival a verificació fiscal del contingut |
| Rectificativa |Una A candidata única ja HISTORICAL/NO_VERIFACTU a SIF; import absolut i 10 camps coincidents | Al tall C40, original, mode i motiu pendents. Confirmació i revisió posteriors al suplement; el tipus R1–R5 encara requereix validació fiscal |
| Descripció llarga |Una A té un segon concepte de185 caràcters;8 concatenacions superarien180 | Resoltes amb CONCEPTE1→CONCEPTE i CONCEPTE2→DETALL TEXT, sense truncar o alterar esquema |
| Relacions d'origen |No hi ha relacions `facts_rels` aportades per aquests casos | Es conserva l'absència; no s'inventen links d'inscripció/IDPAG. L'origen es revisa separadament amb el registre i renderer originals |

El PHP original comprova `generada` per marcar una còpia del PDF i l'actualitza
en descarregar-lo.64 valors NULL no demostren que siguin esborranys o
factures no emeses. L'únic marcador informat correspon a una A. E_FACT és
l'indicador electrònic, no la prova d'emissió abans de cobrament o de
pagament. Les dates de pagament són documentals i no creen CHARGE.

La primera comprovació de65 inputs del LegacyPayloadAdapter humà bloquejava
perquè no contenien una revisió humana documentada. **SUPERADA aquesta
interpretació com a bloqueig global o petició d'una altra font**: la
responsable confirma que `gestio.factures` és el registre original. No s'han
forçat els flags ni s'ha inventat un revisor HUMÀ. S'han construït candidats
canònics d'arxiu amb el builder històric existent, actor PROCESS i procedència
pinada del registre i el renderer, separats d'aquella via humana.

Les64 A han passat pel `HistoricalInvoicePayloadBuilder` propietari real amb
PHP8.4.24/mbstring: F1, HISTORICAL, NO_VERIFACTU i cobrament UNKNOWN. Es
conserven imports, dates, números, receptor i detall complet. El renderer
original imprimia **una sola línia i import**, amb els dos conceptes dins la
mateixa cel·la; no s'han fabricat dues línies econòmiques. Es preserva EXEMPT
amb IVA0 declarat per l'original, sense inventar causa AEAT E1: queda NULL.
Aquesta preservació no certifica una elegibilitat fiscal nova.

La descripció llarga no era un bloqueig real: SIF ja té `CONCEPTE` i
`DETALL TEXT`. El PDF és opcional segons el contracte propietari; no cal
una exigència universal de PDF o prova bancària per importar història sense
crear cobraments. Les conclusions inicials i els seus rebuts es conserven,
amb aquesta correcció explícita i la nova qualificació de64 candidats.

## Implementació i invocació de preparació

El mateix comparador `reconcile_administrative_invoice_history.py` incorpora
`prepare_missing_copy`/`load_missing_copy_bundle`. El mateix
`nonfiscal_batch_runner.py` executa el perfil administratiu explícit, sense
obrir l'exclusió genèrica de factures. Només `gestio_dev.factures`,24 camps
originals i PK `id`; manifest amb SHA extern, reconstrucció des dels originals,
control de col·lisions per emissor/número/ordre, UUID/BD, MDL, InnoDB,
FK/UNIQUE, triggers, transacció, journal i represa. Només absents: una clau
idèntica apareguda és no-op, una de diferent provoca REVIEW/rollback. Les31
factures divergents existents queden fora dels lots; cap UPDATE o connexió SIF.

El mateix `prepare_uc011_material_handoff.py` incorpora el mode opt-in
`source-archive-candidates`: lliga el manifest de material existent i el
report administratiu amb SHA externs, selecciona les absències i exporta
64 JSON canònics plans compatibles amb `--payload-file` dels scripts UC011,
dos JSONL auditables i una R en revisió. L'importador, preflights, ledger i
represa continuen sent els de #870; no hi ha un segon writer fiscal.

El preparador unificat els compon amb **`--prepare-invoice-migration`**,
només per `preflight/prepare` i `scope=all`, amb el checkout/ref propietari
revisats. Els defaults antics i els lots no fiscals es conserven. Els dos
subpaquets es vinculen al report final amb GeneratedOutputBinding; la
preparació no invoca PHP propietari, importadors o BD.

Sortides noves: `administrative_missing_copy` i
`invoice_source_archive_candidates`. Els JSON de factura han d'arribar
intactes a la CLI propietària; el JSONL és un dossier i no s'ha de passar
com si fos un únic payload. La prova real de64 casos s'ha fet amb la classe
pura: no s'ha executat la CLI de preview, perquè el checkout reduït no
contenia la configuració runtime, i no se n'ha fabricat cap d'oculta.

## Circuit que s'ha de completar per als casos qualificats

1. Fixar checkout, originals i exports inicials pinats. Executar el preflight
   i prepare amb l'opció de factures; revisar els reports i els manifests.
2. Preparar els plans físics actuals i gates d'aplicació. El perfil
   administratiu necessita escriptors pausats, preflight i el seu SHA extern;
   la preparació dels65 raw no depèn d'inventar el motiu fiscal de la R.
3. Fer dry-run, aplicar només quan s'autoritzi i verificar la còpia
   administrativa amb el mateix motor i perfil; no canviar les31 existents.
4. Qualificar els preflights de l'importador històric UC011 sobre el destí
   fresc i lliurar els64 JSON al mateix `process-historical-invoice-migration.php`.
   Conservar l'original legacy, origen/UUID, línia/detall, estat HISTORICAL i
   NO_VERIFACTU; cap CHARGE, hash fiscal, registre AEAT o PDF original inventat.
5. Per a l'única R, incorporar la confirmació de l'original i de l'anul·lació
   íntegra documentada al suplement factual. Conservar el motiu original de
   baixa amb el pla no fiscal existent. Validar la classificació R1–R5 i
   la representació per diferències amb UC011 abans de generar un payload
   importable. La còpia administrativa conserva els camps originals; no
   completar camps fiscals amb un valor suposat ni executar una devolució.
6. Reconciliar tots dos destins i les relacions per ID original/UUID, amb
   exports frescos. Les absències observades als dumps no acrediten absències
   actuals al hosting; els guards han de detectar canvis posteriors.

La carpeta Drive facilitada per la responsable conté els sis dumps i els
dossiers de revisió anteriors, sense material individual addicional. S'hi
ha lliurat un dossier C40 v2 privat amb CSV dels65 registres,64 JSON plans
canònics,64 sortides tècniques del builder real i el cas R/original candidata
amb els pendents concrets. El dossier inicial v1 es conserva com a antecedent. URL, IDs, números, receptors i fitxers amb dades no es publiquen a
GitHub. Només l'[agregat de revisió](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation40-missing65-review.json)
forma part del repositori.

## Estat de lliurament

Permisos: code/SQL de preparació i proves locals; zero grants aplicats.
Factures: perfil administratiu implementat i candidats de64 A qualificats
tècnicament amb el builder; una R amb camps pendents. L'execució real,
els preflights d'entorn i l'aplicació propietària no estan acreditats.
Cap SQL real, importació, ledger manual, factura reemesa/modificada,
cobrament, AEAT, hash fiscal nou, desplegament, activació o merge a main.
