# Conciliació final SIF PROD · observador independent

No és un pla de migració nou ni un motor d'aplicació. No crea una factura,
rectificativa, cobrament, evidència fiscal, PDF, seqüència, registre AEAT,
permisos o flags. No canvia la configuració dels lots anteriors. No usa
prodConnections(), production(), migrationUnit(), invoiceJob() ni
verifyCommitted(). No s'han d'introduir les dades de casos reals a GitHub.

## Què contrasta

- La cadena de sis plans documentals coordinats, byte hash de cadascun, els
  manifests ordenats i els seus recomptes per fase, sense solapaments de claus.
  Es poden observar els plans disponibles (prefix de la cadena); un prefix
  mai no compta com a conciliació definitiva. No cal copiar el fingerprint
  index, perquè els manifests i els recomptes del pla ja estan segellats.
- Per operació: clau estable, journal de la base de dades propietària, tipus,
  evidència i hash del cos canònic de la comanda quan el material es pot
  reconstruir amb els valors originals. El hash del lot al journal **no** és
  el SHA del pla coordinat. Contrast dels originals i membres, contingut
  fiscal i línies, relacions originals (també les referències de línia i IDPAG),
  rectificatives, pont WEB, preus, arxiu explícit si el manifest en declara un,
  registre PENDING_ISSUE, pagaments, assignacions, fons i procedència.
- Totes les PK de GESTIO.factures, incloses les absents dels plans. Un
  original no generat no s'assumeix expedit ni es descarta: els no coberts
  queden en revisió, separant generació absent d'emissió o estat desconegut.
  PENDING_ISSUE no és cobertura fiscal. També es llegeixen les factures,
  relacions, registres pendents, ponts WEB i journals de PROD en sentit invers.
- Totes les matrícules GESTIO/WEB, dades mapades, instants TIMESTAMP comuns,
  claims prisma_web_origin, extres i absents. Aquesta és la conciliació del
  perímetre SIF/inscripcions, no una auditoria de les altres 61 taules WEB.
- Numeració per sèrie i exercici: màxim original, màxim SIF, LAST_NUM i
  discrepàncies. Es compten col·lisions originals; una col·lisió explícitament
  resolta entre cobertura i pendent no implica crear un número nou. Els
  exercicis antics sense seqüència es mostren; una seqüència absent és
  incidència per als exercicis actius només quan ja hi ha numeració.
- Registres fiscals històrics indeguts, cua, orfes, ordre, adjacència i
  capçalera de la cadena, cobraments duplicats, excés d'assignació, fons,
  crèdits i activitat Redsys/notificacions. Qualsevol activitat nativa o fora
  dels plans queda en revisió, mai es declara prova ni esborra automàticament.
- Si hi ha registres fiscals natius, la verificació estructural **no**
  certifica la funció hash fiscal/AEAT: queda una incidència explícita que
  exigeix el verificador fiscal canònic. Amb cadena buida és vàlid tant no
  tenir cap capçalera com tenir la capçalera inicial ID=1, ordre 0, hash NULL.

## FTP (només PAY PROD)

Copiar a htdocs/private/migration/lots/ des del prefix sif/ de GitHub:
- final-sif-audit.php
- final-sif-audit-cron.php
- final-sif-audit.local.example.php

Copiar la plantilla com a **final-sif-audit.local.php** amb permisos 0600.
No modificar local.php del panell, produccio/config.php, manifests ni
fitxers d'estat. Les dependències són les del migrador actual:
preparation.php, analysis-db.php, analysis-core.php, initial-source.php,
document-plan.php, pending-issue.php, produccio/jobs.php,
incremental-dev/panell/base.php i mapa.json, i el payload builder SIF.
Comprovar que ja s'han desplegat aquestes dependències al tall coordinat;
no substituir fitxers comuns mentre un altre lot està actiu.

1. Emplenar el SHA del **snapshot documental**, els SHA del camp **plan**
   de les coordinacions FINISHED, en ordre 1–6, i l'identificador run únic.
   El cron llegeix els plans i proves ja traspassats al directori
   private de produccio/config.php (adreces SHA sense extensió).
   No afegir hashes inventats ni substituir el snapshot d'inscripcions.
2. Conservar les credencials i pins de produccio/config.php i del runtime
   SIF. Es fan connexions CLI noves, separades, amb verificació de TLS
   remot, exactes esquemes i identitats, transaccions READ ONLY, sense
   locks MySQL ni permisos nous. CA privada opcional al fitxer de l'audit.
3. Quan acabin els lots i la font/destí estiguin realment estables, executar
   com a cron PHP privat, sense arguments:
   htdocs/private/migration/lots/final-sif-audit-cron.php
   Cada invocació avança una fase en blocs acotats a 250 registres o un
   manifest. El cron es pot repetir cada minut. No hi ha cap crida HTTP
   ni acció automàtica del panell. Si s'executa amb migracions en curs
   l'observació pot trobar pendents o drift; no és la conciliació final.
4. Consultar per FTP:
   htdocs/private/migration-data/final-sif-audit/<run>/report.json
   Els pass-1/issues-*.json i pass-2/issues-*.json contenen els
   identificadors i codis de les incidències per pàgina; els controls
   globals tenen recomptes (no dades personals). El report inclou totals,
   mostres limitades, empremtes i l'índex de fitxers de detall.
5. IN_PROGRESS: deixar continuar. ERROR: parar el cron i revisar el codi,
   fase i manifest actual; cap pàgina fallida se salta. FINISHED: parar
   el cron i examinar el camp assessment. Canvis a hashes, configuració
   material, pins o codi requereixen **un altre run**; no editar checkpoints.

## Interpretació i límits

El cron fa dues passades de lectura, amb empremtes acumulatives dels
registres observats i contrast final dels recomptes. DRIFT_REVIEW significa
que el material difereix entre passades; PARTIAL_PLAN_PREFIX que falta
almenys un pla; REVIEW_REQUIRED que hi ha incidències; RECONCILED_OBSERVATION
que les dues observacions coincideixen, els sis plans consten i no s'han
detectat incidències dins d'aquest perímetre. Les transaccions de diferents
ticks i servidors no són una única fotografia atòmica (GESTIO pot ser
MyISAM). Aturar de veritat els escriptors abans de la passada de tancament
és una condició externa, **no certificada pel cron**. Sempre retorna
go=NO_GO i apply_authorized=false: l'informe no és una autorització de tall,
AEAT, emissió o activació de cap flag. No es revisen arxius PDF no declarats
al pla ni es dedueix que generada=NULL equivalgui a no cobrament. Una
classificació no resolta es conserva com a incidència, no com a exclusió.

La correcció de dades o noves migracions d'incidències requereix decisió
separada, nou pla i autorització existent. No s'ha executat aquest cron
contra PROD durant el desenvolupament.
