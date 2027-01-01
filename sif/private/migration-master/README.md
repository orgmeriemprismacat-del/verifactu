# Full mestre de migracions WEB / SIF

Decisió: DEC-MIG-MASTER-PANEL-2027-01-01-01.

El punt únic de seguiment és el mateix `migracio.php`. El controlador de lots,
els manifests segellats, els checkpoints, els permits i els crons existents
segueixen sent l'autoritat. La secció nova es mostra després dels controls
existents i només llegeix metadades privades; no crea registres, no activa cap
flag ni executa cap cron. Cap estat visible és autorització de producció.

## Dos itineraris, una sola cua d'operació

**A. Operativa prioritària:** estructura i identitat d'entorns; dades mestres
necessàries; matrícules/IDPAG i conciliació de les altes posteriors; fase 2 WEB;
cobertura fiscal/econòmica dels fluxos vigents (factura existent, titularitat,
fraccions, assignacions, intents i deutes); imports i packs actius; acceptació
de WEB/PAY/SIF. No s'ha de reemetre factura ni repetir una migració passada.
L'arxiu tancat sense dependències actives pot esperar; els casos amb
dependències històriques no acreditades no es poden habilitar. Si la cobertura
activa depèn dels set plans, s'han de completar i conciliar els plans necessaris;
no es modifica ni es divideix un pla segellat per accelerar A.

**B. Completesa i reconstrucció:** cens general; cadena documental 1→7;
auditoria fiscal; cobraments històrics/assignacions amb prova d'origen; cua
privada i propietaris econòmics; reconstrucció de projeccions WEB/SIF;
custòdia de documents; normalització final PACK; conciliació global.
Les projeccions no són originals ni substitueixen els registres del banc.
credit_balance i els casos sense evidència no es presenten com a resolts.
L'ordre PACK final i l'autorització fiscal/AEAT continuen sent els de les
decisions específiques. B no és permís per deixar incompleta A.

## Posada en servei segura del full

* **No desplegar encara `public/migracio.php` si hi ha un run actiu o un
  resultat incert.** El motor inclou aquest fitxer en el fingerprint VERSION.
  Acabar i conciliar el run amb la versió exacta, aturar-ne el cron, confirmar
  que no hi ha cap altre run pendent de recuperar i revocar el permís segons
  el procediment existent abans de substituir l'entrada pública. No editar
  el checkpoint ni el fingerprint. Un pla que no es pugui recuperar requereix
  el procediment de recuperació VERSION, no aquest desplegament.
* Per FTP, copiar `catalog.php` i `panel.php` a
  `htdocs/private/migration-master/`. Després del punt anterior copiar
  `sif/public/migracio.php` a `htdocs/public/migracio.php`. No substituir
  local.php, manifests, vault, estats, motor ni secrets. Els fitxers nous són
  fora del fingerprint del motor.
* Accedir amb l'autenticació habitual. Es pot veure A i B sense cap
  configuració addicional. Si el mòdul no està instal·lat, l'entrada pública
  conserva la vista antiga.

## Registre local opcional d'evidències

Crear `private/migration-master/runs.local.json` a partir de
`runs.local.example.json`, amb permisos 0600. No pujar-lo a GitHub.
Registrar cadascun dels runs ja fets segons l'entorn i l'etapa exacta:
`enrollment`, `plan1`…`plan7`. Cada valor és un objecte amb `run` (exacte)
i `controller_plan` (SHA-256 complet del pla del controlador, **no** el hash
del document_plan). Un mateix run no es pot assignar a dues etapes.
No deduir correspondències pel nom ni per l'ordre temporal.
Sense prova exacta es mostra PENDENT DE CONTRAST; no es torna a executar res.
Els informes locals dels propietaris es llegeixen només si són privats,
dins el directori permès i compatibles amb l'entorn. FINISHED d'un informe
no acredita aplicació; LOTS FINALITZATS exigeix conciliació.

Per proposar un nou pla documental, `next_documents` pot contenir
`run` (nou, no reutilitzat) i `document_plan` (SHA del pla coordinat al
vault existent). Quan el panell permet veure la proposta, copia només els
camps mostrats dins del return de local.php, descartant qualsevol permit vell.
És una proposta amb permís nul i inventari/previsualització del motor: no
valida els manifests individualment ni aprova el nou run. No iniciar-lo si
l'anterior no està conciliat, hi ha un altre run actiu o no hi ha aprovació.
Es conserva l'ordre de manifests del pla segellat.

Els propietaris especialitzats (WEB fase 2, cobraments, projeccions, PACK i
auditories) tenen la seva ruta CLI/runbook dins cada fila. No es fusiona
la seva execució amb el controlador de lots en aquesta fase: es preserven
les validacions i autoritzacions de cadascun. Prioritzar un únic següent pas,
llegir el seu informe i registrar-ne la conciliació abans de passar al següent.

## Validació

`php sif/private/migration-master/tests/contract.php`: fixtures privades
temporals, sense MySQL, PHP-FPM, xarxa ni dades de producció. La prova verifica
la separació A/B, coincidència exacta de run/pla, absència de GO implícit,
aïllament d'entorns, privacitat i proposta sense permit. L'acceptació real
del panell autenticat PAY queda pendent del desplegament segur.
