# EXEC-MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04-39

**Data:** 04/11/2026. **Estat:** continuació tècnica de l'encàrrec acordat;
les decisions funcionals enumerades com a pendents no estan aprovades.
**Responsable i font:** instruccions de la responsable «consolidem blaques i
tanquem els pendents», «docs soluciona el que queda pendent o pregunta'm si
tinc que resoldra-ho jo» i «CONTINUA». Aquestes instruccions no són resposta
afirmativa a les preguntes funcionals obertes.
**Abast:** preparar i consolidar #1410; cap aplicació a BD reals o merge a main.

## Integració conservadora del codi actual

Completar la consolidació autoritzada per EXEC38 incorporant el tall revisat
de main **a la branca de treball de #1410**. Conservar els dos historials,
els canvis de main i el treball de migració; resoldre el registre mitjançant
la unió de les entrades, sense eliminar ni reaprovar decisions. Contrastar
els caps abans de publicar i rebutjar qualsevol actualització concurrent
que no s'hagi revisat. No actualitzar main, reescriure historials o fer
force-push. La PR continua pendent de revisió i les decisions de branca no
es presenten com a integrades a main.

Les reubicacions de consumidors WEB a main requereixen revisar el contingut
real i actualitzar només les rutes i pins d'evidència del catàleg existent.
No canviar classificacions, regles de camps ni aprovacions amb el pretext
de reparar un pin. Conservar una prova de correspondència entre les rutes.

## Estructura WEB i coordinació amb els runners

El codi actual UC118 necessita ampliar `respGrups.DNI` i afegir
`TIPUS_DOCUMENT` i `PAIS_EMISSOR_DOCUMENT`. Incorporar la migració canònica
`web/database/migrations/2026_11_03_uc118_group_contact_document.sql` al
mateix contracte i runner additiu WEB: una operació addicional atòmica,
posterior a les 35 existents, preservades. El selector avalua només la
consulta de metadades de lectura i l'expressió DDL canònica pinada; no
executa el wrapper per esquivar les seves restriccions d'entorn.

Conservar plans revisats, UUID/BD, locks i confirmació explícita. Un esquema
complet compatible és no-op; un de parcial o desconegut, una dependència FK
sobre DNI o un mode SQL incompatible és REVIEW. No reduir longituds,
eliminar FK o deduir tipus/país dels documents històrics. Els camps nous
històrics queden NULL. El MigrationRunner, el ledger SIF i els seus 148 SQL
continuen sent els existents; aquesta operació WEB no crea un segon ledger.

## Preservació i postflight de dades preexistents

Estendre `sif_dev/audit_baseline58_data.py` i `audit_existing_bridges.py`,
reutilitzant el lector i comparador existents. Comparar la projecció de
columnes originals de les 79 taules SIF i les dues taules WEB de pont que
no poden ser ignorades (`web_sif_resource_link` i `estat`). Reportar files
absents, divergents i addicionals, claus, esquema i comparabilitat.
No escriure dades ni convertir una lectura impossible en zero.

Les dues taules amb normalització canònica UC010 conserven una distinció
explícita: igualtat de la projecció original no acredita l'estat estructural
normalitzat. La comprovació d'aquell estat segueix el procediment propietari.
Comparar un dump amb ell mateix és un assaig offline declarat, mai una prova
d'un export actual, d'una migració aplicada o de frescor al hosting.

El mateix preparador incorpora aquests informes amb GeneratedOutputBinding.
El postflight usa les quatre destinacions pinades pel manifest revisat i
els originals de preservació separats. Si una API anterior no aporta aquests
originals, el resultat és NOT_ASSESSED/REVIEW. La preparació només enumera
els requisits del postflight; no fabrica una verificació del destí futur.
La conciliació administrativa usa el SIF pinat durant preparació i el SIF
del mateix manifest de destins durant postflight.

## Tancament tècnic sense aprovacions materials noves

Aplicar EXEC38 a cada destí pendent només amb evidència individual del dump,
DDL, productor o decisió exacta. Distingir preservació de dades existents,
producció futura i provisió externa. El nombre de destins tècnicament
classificats no acredita població completa, acceptació d'un buit o activació.
`discount_evidence_hold` absent té DDL inactiu i cap autoritat de productor
acreditada: registrar aquesta limitació i mantenir l'activació bloquejada.
No inventar backfill, writer, grant o aprovació de provisió per tancar-la.

En INTRA, només es retiren separadors ACL de longitud zero després de provar
amb la classe PHP original que tots els rols d'actor són cadenes no buides i
que els predicats no canvien. Conservar el literal original i el rol textual
`0`. Una llista d'actors no qualificable manté REVIEW. Aquesta equivalència
de representació no aprova rols inexistents ni semàntiques de permisos.

La conciliació de factures pot explicar els 17 canvis exclusius de número
mitjançant l'àlies històric canònic ja aprovat, relació única i esdeveniments
d'importació concordants. Conservar el recompte brut, la traça pinada i les
divergències restants; no renumerar, reimportar ni sobreescriure factures.
Que un valor actual concordi amb SIF no acredita tots els camps no modelats.

## Decisions que continuen pendents

1. Tractament dels quatre rols absents 10/11/12/72 i de les seves referències:
   recuperar definicions o acceptar quarantena amb el candidat propietari
   `--partial-known-only`. No aplicar cap de les opcions sense resposta.
2. Semàntica `funcionalitats.ROLS` com READ amb identificadors exactes:
   requereix aprovació expressa; no inferir WRITE/APPROVE/ADMIN ni equiparar
   automàticament el LIKE històric amb permisos normalitzats.
3. Còpia administrativa de 65 factures absents només a GESTIO, amb IDs i
   valors originals, separada de SIF: és una proposta pendent, no un writer
   aprovat. EXEC13 i la protecció històrica continuen vigents.

UC011 (#870) manté importador, perfils, revisió material/identitats i propietari
independents. UC090 manté les autoritats de revisió i gates postpagament;
INTRA manté els gates de permisos. Cap d'aquests handoffs equival a autoritzar
importació fiscal, permisos nous o activació. El límit SIF superior a 14
continua LAB-ONLY i la validació fiscal continua pendent on ja ho estava.

## Verificació i límits del lliurament

Executar proves pertinents del codi final consolidat, inclosos MySQL
descartables, PHP original, fixtures adversàries i preparació/postflight
offline dels dumps. Publicar únicament codi, documentació i recomptes
agregats; conservar dades, deltes, plans, claus i paquets fora de Git.
Els resultats efectius i els pins s'han de documentar després d'executar-los,
sense convertir proves heretades o un harness preparat en proves executades.

Cap SQL sobre web_dev, gestio_dev, intra_dev, sif_dev o producció; cap
DROP/TRUNCATE nou, ledger manual, factura modificada/reemesa, cobrament,
registre/hash fiscal, AEAT, seed/grant, SMTP, activació o desplegament.
Distingir DOCUMENTAT, IMPLEMENTAT, PROVAT localment, VERIFICAT AL HOSTING
i DESPLEGAT. Els dos últims no estan acreditats per aquest treball.
