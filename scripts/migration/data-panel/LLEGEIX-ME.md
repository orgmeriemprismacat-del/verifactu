# Càrrega de dades DEV — suplement separat de C51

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
> [Abast, rebuts i límits d'EXEC07](../../../00-control/01-governanca/EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03.md#continuacio-nomes-no-sif-2026-11-07).
> Aquesta actualització documental no executa cap migració remota.

Aquest paquet executa els migradors de dades existents des del selector PHP
del panell de Comvive, sense SSH ni instal·lar dependències al servidor.
Corregeix la configuració de la sessió MySQL del migrador Python. Inclou
PyMySQL 1.1.2 i els lots privats C51; **conté dades personals**.

**Estat inicial del paquet (superat pels rebuts indicats a dalt):** preparat
i provat offline; aleshores pendent de prova PHP/MySQL a Comvive.
No és una certificació de migració acabada. No substitueix la càpsula
`runtime-c51.zip` ni el seu perfil. No modifica l'estructura SIF que s'està
treballant a l'altre xat. En aquella preparació inicial no s'havien executat escriptures remotes.

## Què carrega

| Destí | Operació | Files del tall aportat |
|---|---|---:|
| WEB + GESTIO | Actualitzar només camps no fiscals aprovats, comprovant abans/després | 976 |
| `web_dev` | Inserir files absents | 294 |
| `gestio_dev` | Inserir files administratives no fiscals absents | 885 |
| `intra_dev` | Inserir dades base; contrasenyes buides i configuració inert | 1.896 |
| `gestio_dev.factures` | Copiar les factures administratives absents amb identitat original | 65 |

Els 3.075 INSERT són 60 lots en 37 taules. Les 976 actualitzacions afecten
18 taules i 2.790 camps. La còpia de 65 factures a GESTIO no emet factures
ni les importa a SIF. Es preserven les divergències administratives existents.

## Primer pas: preparar des del panell, sense escriure a BD

1. Descomprimeix `dades-dev` al teu ordinador i puja tota la carpeta per FTP
   a una carpeta privada **fora de `/htdocs/public`**. No la posis dins de
   `c51-review-sif` ni substitueixis fitxers del paquet C51.
2. Conserva la carpeta `originals` del paquet complet C51. Calen els cinc
   SQL originals de WEB/GESTIO/INTRA, amb els noms originals. No cal tornar
   a importar-los amb phpMyAdmin ni copiar el dump SIF per aquest suplement.
3. Copia `config-private.example.php` a `config-private.php`. Indica els
   camins absoluts reals a `document_root`, `originals_dir` i `work_dir`.
   `work_dir` ha de ser una carpeta nova, germana del paquet, fora del web.
   Indica el binari Python real; `/usr/bin/python3` és només el valor inicial.
4. Posa permisos **0600** al fitxer de configuració i **0700** a les carpetes
   privades. Deixa `action = prepare` i `allow_writes = false`.
5. Al selector PHP del panell, executa **`dades-dev/executa-dades.php`** una
   vegada. Aquest fitxer és CLI: no s'ha d'obrir amb una URL del navegador.
6. Descarrega per FTP `resultat-ultim.json` i el fitxer que indica dins
   `results/`. Si el resultat és `PREPARED`, els plans han estat reconstruïts
   amb els originals, el codi corregit i els nous hashes.

`prepare` no necessita credencials de BD, no hi connecta i es pot repetir
després d'un èxit. Una preparació interrompuda es bloqueja per revisar-la;
no esborra automàticament cap fitxer.

## Connexions i càrrega

Si no apareix `resultat-ultim.json`, executa **`comprova-dades.php`** des del
mateix selector PHP i descarrega **`diagnosi-dades.json`** de la mateixa
carpeta. Aquest comprovador no executa Python, no connecta a les BD i no
migra dades, independentment de l'acció configurada. Mostra la versió/SAPI
PHP, els bloquejos de configuració i permisos i la disponibilitat dels
fitxers i executables, sense incloure contrasenyes ni valors privats.
La revisió 2 comprova també tots els fitxers del manifest. Si apareix
`PACKAGE_FILE_CHANGED` en preparar, el camp `checks.package_files.observed.mismatches`
del diagnòstic identifica els noms i distingeix absència, manca de lectura,
enllaç simbòlic o hash diferent. No publica continguts ni repara o accepta
automàticament una diferència. `config-private.php` és la configuració editable;
la plantilla `config-private.example.php` forma part del paquet pinat.

El llançador revisat escriu `resultat-ultim.json` a l'inici, mentre executa
Python, en els errors i al final. `STARTED`, `RUNNING` o `INTERRUPTED` **no**
acrediten finalització. Si ni el comprovador genera el seu JSON, cal revisar
el camí escollit al panell, el seu registre d'execució i l'escriptura a la
carpeta: cap script pot generar-hi un fitxer si no arriba a executar-se o
no té permisos d'escriptura. No esborris els journals per resoldre-ho.

Omple les tres connexions WEB, GESTIO i INTRA dins de `config-private.php`.
Les BD de destí són literalment `web_dev`, `gestio_dev` i `intra_dev`.
Per obtenir `SERVER_UUID`, executa `identitat-readonly.sql` a phpMyAdmin,
seleccionant cadascuna de les BD. No publiquis les contrasenyes ni els plans.

Abans de les escriptures, conserva una còpia coherent de les BD DEV i
aturar-ne els processos que puguin modificar aquestes dades evita un tall
incoherent. Les estructures WEB/GESTIO/INTRA requerides han d'estar aplicades:
el migrador comprova taules, claus, InnoDB, triggers i identitat del servidor.
No crea ni adapta taules en aquest suplement.

Executa sempre el mateix `executa-dades.php`, canviant `action` a la
configuració i comprovant el resultat de cada pas:

| Ordre | `action` | Efecte |
|---:|---|---|
| 1 | `prepare` | Reconstrueix plans locals; sense connexió a BD |
| 2 | `check-updates` | Simula les 976 actualitzacions, sense modificar dades |
| 3 | `apply-updates` | Torna a simular, aplica i verifica les actualitzacions |
| 4 | `check-inserts` | Verifica actualitzacions i simula els 3.075 INSERT |
| 5 | `apply-inserts` | Verifica, simula, insereix i comprova les files |
| 6 | `check-admin` | Verifica les fases anteriors i simula les 65 còpies |
| 7 | `apply-admin` | Verifica, simula, copia i comprova les 65 factures administratives |
| 8 | `verify` | Rellegix i comprova les tres operacions completes |

Els passos `apply-*` exigeixen `allow_writes = true`. Només per `apply-admin`,
posa també `factures_writers_quiesced = true` quan els processos que escriuen
a `gestio_dev.factures` estiguin aturats. No activis aquestes opcions per
fer una comprovació. Torna-les a `false` en acabar.

Si apareix `BLOCKED`, no passis al pas següent. Conserva el resultat privat i
els journals de `work_dir`. Si el panell talla el procés, comprova que ha
acabat abans de repetir la mateixa fase; el migrador rellegeix les files
ja aplicades i valida la represa. No esborris els journals ni marquis cap
fase com a completada a mà. No executis alhora aquest suplement i C51.

Els reports conserven `review_required` global. La validació acotada admet
exactament els residus ja descrits per C51: tres divergències de configuració
WEB fora de les actualitzacions i dotze divergències en taules sense INSERT
pendents que es comproven en la fase d'actualitzacions. No es transforma un
REVIEW global en un PASS ni s'accepten divergències noves.

## Què falta després

SIF continua pel seu recorregut canònic UC-011 després de preparar-ne
l'estructura: la previsió del tall és **374 identitats històriques** i
**368 enllaços WEB**, amb sis enllaços diferits. Aquest suplement no genera
pagaments, saldos, cues AEAT, numeració ni registres fiscals.

També queden fora d'aquest suplement la reconciliació d'IDPAG, RBAC i els
postflights globals. Les dades base INTRA no equivalen a permisos aplicats.
Cal fer aquests passos amb el recorregut C51 i conciliar-hi aquests rebuts;
no editar els marcadors del seu panell per saltar fases. La correcció de
sessió del runner necessita incorporació i nova qualificació en qualsevol
càpsula C51 futura: no copiar el fitxer corregit dins de la càpsula congelada.

Una verificació satisfactòria aquí acredita **aquest bloc de dades**. El
tancament global requereix recomptes i relacions de les BD vives, importació
UC-011 i postflights, sense donar per actuals els dumps aportats.

## Traçabilitat

Base revisada: PR #1410, commit `6509716110ed684706b9fb011da078973ea49111`.
Càpsula original: `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, preservada.
Les polítiques de dades continuen sent C37 i C40. El suplement porta un
manifest propi; els plans d'UPDATE i còpia administrativa es reconstrueixen
per incorporar el hash nou del runner. Els valors i l'abast han de coincidir
amb els lots C51 originals o la preparació es bloqueja.
