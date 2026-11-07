# Continuació dels INSERT de DEV — 06/11/2026

> **Estat actualitzat el 07/11/2026:** el suplement no fiscal seleccionat ja
> està aplicat i verificat segons els rebuts de reconciliació del 06/11.
> Les instruccions de càrrega següents es conserven com a procediment;
> **no s'han de repetir en aquesta continuació**. Hi ha 976 actualitzacions
> verificades, 3041 files al lot verificat (no totes són altes noves),
> 34 files INTRA preservades i 65 còpies administratives verificades.
> IDPAG ja està verificat a 2000000.
>
> **Permisos INTRA també aplicats i verificats** amb el snapshot final:
> 54 vincles usuari/rol, 596 permisos d'apartat i 87 READ de funcionalitat,
> zero absències i les altres sis relacions preservades. No repetir els SQL
> de87 o18 ni tornar a demanar el snapshot ja rebut.
> SIF i les projeccions que en depenen esperen l'altre xat.
> [Abast, rebuts i límits d'EXEC07](../../../../00-control/01-governanca/EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03.md#continuacio-nomes-no-sif-2026-11-07).
> Aquesta actualització documental no executa cap migració remota.

Aquest suplement continua el paquet dades-dev existent. Les dues proves de
mailing ja han estat eliminades per la responsable: només s'admet inserir
els originals si els IDs són lliures, o verificar-los si ja coincideixen.
No hi ha cap substitució, UPDATE ni DELETE nou.

## Primer pas: comprovació sense escriure a la BD

1. Puja els quatre fitxers de la carpeta `dades-dev` del ZIP a la carpeta
   `dades-dev` que ja tens al servidor, al costat d'`executa-dades.php`.
   Conserva el paquet original, `config-private.php` i `dades-dev-work`.
   Els fitxers han de quedar amb permisos 600, fora del DocumentRoot.
2. A `config-private.php`, deixa aquestes opcions:

   ```php
   'action' => 'check-inserts',
   'allow_writes' => false,
   'factures_writers_quiesced' => false,
   ```

   Conserva les connexions i rutes existents.
3. Al selector PHP de Comvive, executa **`continua-dades.php`** una sola vegada.
   Evita un cron recurrent o una altra execució de la migració alhora.
4. Consulta **`resultat-reconciliacio.json`**. Mentre indiqui `RUNNING`, encara
   no ha acabat; preparar la revisió pot durar diversos minuts.
5. Quan indiqui `FINISHED` o `BLOCKED`, retorna aquest fitxer i el JSON de
   `results/` indicat al camp `report`.

Aquest pas només llegeix la BD. Crea evidències privades locals i un subconjunt
del lot a `dades-dev-work/reconciled-inserts`, sense alterar el pla anterior.
Verifica de nou les 976 actualitzacions ja aplicades; conserva separadament
32 usuaris i 2 funcionalitats d'INTRA amb la seva configuració actual.
No els compta com a coincidències amb els originals.

El lot derivat té 3.041 files i 59 lots. El recompte anterior era 1.859
coincidents, 1.180 absents i 36 divergents sobre 3.075. Si només han canviat
les dues proves eliminades, el nou resultat serà 1.859 coincidents i 1.182
absents, més les 34 files preservades. Cal confirmar-ho amb la nova lectura.

## Aplicació posterior

Després de revisar el resultat correcte de `check-inserts`, el mateix
llançador admet `apply-inserts` amb `allow_writes => true`. Repeteix la
simulació, aplica amb el runner canònic i verifica. Només insereix absències;
qualsevol fila ocupada amb dades diferents bloqueja el lot. Els lots ja
confirmats es poden reprendre sense duplicar-los. No canviïs aquestes
opcions per al primer pas indicat a dalt.

Si apareix `PRESERVED_INTRA_STATE_CHANGED` o qualsevol altre bloqueig,
conserva els fitxers de resultat i revisa la causa. No esborris el subdirectori
de reconciliació ni el snapshot per forçar una nova captura. Aquest estat
està lligat als originals, al diagnòstic revisat i al servidor concret.

La còpia administrativa de 65 factures continua en una fase separada,
subjecta als seus controls d'escriptors aturats. Aquesta continuació no
certifica SIF ni la migració global.

## Desenvolupament i evidència

Font: PR #1605, apilada sobre #1410. Decisió:
`EXEC-MIGRACIO-SUPLEMENT-CONFLICTES-DEV-2026-11-06-02`.
El paquet congelat i els migradors canònics es reutilitzen sense canvis.
La política privada i les dades reals queden fora de Git.

Construcció local: `python build_release.py POLITICA_PRIVADA DESTI_PRIVAT`.
Proves: `python -m unittest -v test_reconcile_inserts` en aquest directori.
10 proves noves i 75 regressions canòniques passen. Reconstrucció offline
amb els originals pinats: 3.041 files / 59 lots, revisió canònica de 979
conflictes i 18 taules acceptada. No s'ha executat el llançador nou amb
PHP/MySQL al hosting: el primer pas anterior és aquesta validació.
