# EXEC-MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31-30

**Estat:** continuació tècnica de l'encàrrec ACORDAT #1410.
**Font:** instrucció «continua» després del lliurament C29 `92b3700d`, 31/10/2026.
**Abast:** preparació reproduïble, conciliació de dades preexistents i reutilització
de les eines del projecte. No aprova valors, permisos o criteris fiscals nous.

## Buit de procediment i eines existents

El preparador únic ofereix preflight i preparació sobre els snapshots originals
aprovats. Els postflights de còpies, referències i factures administratives, i
l'exportador/analitzador RBAC, existeixen però requereixen crides independents.
Una suma de reports de conjunts d'exports diferents no acredita una conciliació
conjunta. Tampoc acredita frescor o identitat dels servidors.

Completar `prepare_four_db_migration.py` amb un mode offline `postflight` que
orquestri els reconciliadors existents. No crear un altre parser SQL, comparador,
migrador, escriptor de dades, sistema de permisos o executor de migracions.

## Contracte d'entrada

- Dos originals aprovats: `legacy_gestio` i `intranet_original`, contrastats amb
  els pins canònics existents. No substituir aquests originals per exports nous.
- Quatre exports de destí obligatoris: WEB, GESTIO, INTRA i SIF. SIF és necessari
  perquè el mode global inclogui els ponts que el diagnòstic individual permet
  ometre explícitament. No reinterpretar els pins dels destins antics com a nous.
- Manifest privat explícit `PRISMA_CURRENT_TARGET_EXPORTS_V1`, amb el conjunt
  exacte de quatre fitxers i els seus SHA-256, i SHA-256 extern del manifest.
  No descobrir fitxers nous per nom, generar pins de confiança automàtics ni
  deduir frescor d'una empremta. Rebutjar conjunts parcials, paths ambigus,
  enllaços, fitxers compartits i empremtes divergents abans de crear sortides.
- Tornar a comprovar contingut i identitats dels inputs, manifest i codi abans
  de publicar el report i després. Conservar els originals i paquets anteriors.

## Composició i límits

Reutilitzar `reconcile_current_copy_targets.reconcile` per a totes les files
copiables, incloses les preexistents fora dels lots; `reconcile_current_references`
per als candidats acadèmics, ponts WEB/SIF i referències temporals; i
`reconcile_administrative_invoice_history` per als 24 camps de la còpia GESTIO.
Una igualtat literal administrativa no és validació fiscal o documental.

Reutilitzar `export_intra_rbac_snapshot` i `prepare_intra_rbac_backfill.analyze`
en mode estricte, sense executar el generador de grants. Un `ReviewRequired`
produeix un estat fix de revisió, sense exposar missatges amb identificadors.
No activar `allow_partial` ni atribuir significat de permís a partir d'una
coincidència tècnica. Les credencials i la configuració conserven la projecció inert.

L'instant de comparació temporal INTRA és explícit i opcional. Si manca,
aquell àmbit continua `NOT_ASSESSED`; no usar l'hora actual per defecte.
No executar el collector de FK, que connecta a la BD; conservar els requisits
SELECT-only i marcar les FK físiques com a no comprovades.

Reutilitzar el binding de productes i la publicació atòmica del preparador,
amb els noms de marcador postflight separats i els defaults de preparació
conservats. Vincular els outputs declarats de cada productor quan retorna i
revalidar el conjunt complet abans i després del marcador final. Una fallada
fatal deixa les sortides parcials privades sense report final d'èxit.

El report `PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1` és de conciliació en revisió;
no és un paquet de lots aplicable. Retenir els estats de revisió dels productors,
encara que els comptadors d'anomalies siguin zero. Exit 2 per revisió vàlida,
amb report disponible; error fatal amb cap marcador final. `application_allowed`,
`ready_for_cutover`, `historical_reconciliation_complete` i completitud global
continuen false. El conjunt de fitxers no certifica l'estat actual del hosting.

## Dependències i comprovació

Les decisions de còpia i exclusions, `gestio.intranet`, configuració, permisos
INTRA, UC011/#870, UC090, regals, consentiments i història CURS/PACK/GRUP/USOC
conserven propietaris i gates. Mateixos 148 SQL, MigrationRunner, ledger i
plans88/89/90. Aquest mode no selecciona ni executa un runtime UC011 nou.

Qualificar el mode amb casos sintètics i els productors reals, casos de dades
preexistents, manifest incorrecte, ambigüitat RBAC i alteracions dels inputs o
outputs. Executar la CLI sobre els exports privats aportats com a assaig del
snapshot històric, sense presentar-los com a exports frescos o migració aplicada.
Requalificar la preparació existent i les fonts afectades, conservant els rebuts
C29 i les fallades prèvies sense reetiquetar-los.

Cap SQL o connexió a DEV/producció, DROP/TRUNCATE addicional, ledger manual,
grant/seed, factura modificada/reemesa, cobrament, hash fiscal/AEAT, HMAC,
importador propietari, activació, desplegament o merge. Dumps, deltes, dossiers,
IDs, paths privats i empremtes de dades fora de Git. No retirar ni duplicar
el candidat WEB subscriptors existent per resoldre artificialment la revisió.
