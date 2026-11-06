# EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03

Data: 06/11/2026. Responsable: Meriem. Front de dades: PR #1605.
Decisions anteriors: EXEC-MIGRACIO-SUPLEMENT-DADES-DEV-2026-11-06-01 i
EXEC-MIGRACIO-SUPLEMENT-CONFLICTES-DEV-2026-11-06-02.

## Acord i límit de coordinació

**ACORDADA la restricció de no solapament.** Font literal de la responsable:
«i aixo que queda fora a on es fara?» i «i okay mentre tinguis present
l'altre xat i no ens trepitjgem».

La separació anterior es conserva: aquest front carrega i verifica les
dades WEB/GESTIO/INTRA; el xat «Executar migracions database» porta
l'estructura SIF i el recorregut C51. La PR #1606 conté correccions de
preflight d'aquell front. Aquest document no assigna ni dóna per implementat
en #1606 tot el treball C51 pendent.

Pauta operativa d'aquest front per complir la petició: donar per tancada
la càrrega del suplement i deixar la continuació d'IDPAG, RBAC, UC-011 i
postflight al recorregut C51, concentrant-ne l'execució al xat
«Executar migracions database». No obrir aquí un segon paquet ni writer.
És una organització tècnica proposada per l'agent; no una nova autorització
d'escriptura ni evidència que l'altre xat ja hagi rebut o executat la feina.

## Repartiment i condicions de continuació

| Treball | Punt de continuació |
| --- | --- |
| 976 actualitzacions, lot de 3.041 files, 34 INTRA preservades i 65 còpies administratives | Suplement #1605 tancat operativament; conservar rebuts i journals |
| Estructura SIF, preflight i correccions USOC/dashboard | Front C51 de l'altre xat; #1606 segons el seu abast |
| Reconciliació IDPAG i permisos INTRA/RBAC | Continuació C51 amb els executors canònics existents |
| Històric SIF i enllaços UC-011 | Continuació C51 quan l'estructura estigui verificada; mateix importador propietari |
| Recompte, relacions entre les quatre BD i postflight | Tancament únic C51 després de conciliar totes les fases |

Els controls de l'importador, els permisos i els escriptors aturats
continuen vigents. No executar suplement i C51 alhora, no importar dumps
en bloc, no repetir aplicacions ja acreditades ni editar els marcadors del
panell per saltar fases. C51 ha de conciliar els rebuts reals; aquest
document no substitueix els seus guards ni converteix un REVIEW global en PASS.

Els xats no disposen d'una sincronització automàtica contínua. Abans d'un
canvi, consultar les decisions, les PR obertes i els darrers rebuts.
La recepció d'aquest traspàs a l'altre xat no s'ha observat. No s'han enviat
missatges ni s'ha modificat el seu codi, la seva branca o el seu paquet.

## Resultat de Comvive aportat per la responsable

PHP CLI 8.4.27, llançador revisió 4. Tots els estats següents són FINISHED,
exit_code 0 i SELECTED_PHASE_VERIFIED_WITH_PRESERVATION.
Hores Europe/Madrid del 06/11/2026.

| Acció | Finalització | Informe referenciat |
| --- | --- | --- |
| check-inserts | 18:50:48 | 20261106-174301-696ecb1bb3.json |
| apply-inserts | 19:29:21 | 20261106-181901-cc2ea79957.json |
| check-admin | 19:47:00 | 20261106-184101-18a08b5613.json |
| apply-admin | 20:00:13 | 20261106-185301-b97e66bd54.json |
| verify | 20:18:59 | 20261106-191301-874c96074a.json |

Informes detallats llegits: check-inserts i check-admin.
El primer confirma 1.859 coincidències, 1.182 absències, 0 divergències,
34 INTRA preservades i 976 actualitzacions verificades.
El segon confirma 3.041 coincidències, 0 absències/divergències,
mailing original recuperat als dos IDs, 34 INTRA preservades,
976 actualitzacions verificades i 65 còpies administratives pendents.

apply-admin i verify estan acreditats pels seus resums d'execució
satisfactòria. El contracte del llançador només retorna èxit quan verifica
les 65 còpies completes i totes les fases; no s'han llegit aquí els seus
informes detallats referenciats. No atribuir-los camps no observats ni
donar per conegut el recompte d'INSERT efectiu d'una execució concreta.

Empremtes SHA-256 dels fitxers aportats, sense publicar-ne dades personals:
- check-inserts detall: 285b427d72010c9e7e92aa54cae8f95316b7aacab02b9c3d37a79503a26afe4d
- check-admin detall: b85e71ad8802f2350911df02d5c62002d675f590ad24508154fa66e62bd58096
- resum apply-admin: fce9aa5de4add1bf09e6101430a5a953d901e8a73a5ab39bbbcb694cf6d07a18
- resum verify: 11742d253527d534b1229e3b15f2bb378a2b9eda7a16d8672537bbbc942bdf57

## Estat i alternatives

SUPERADES PER aquesta evidència només les mencions anteriors del suplement
que deixaven pendent la primera validació del nou adaptador a Comvive.
No se substitueixen decisions fiscals, fonts congelades ni límits de dades.

DOCUMENTAT i IMPLEMENTAT en #1605; PROVAT localment; DESPLEGAT i VERIFICAT
per la responsable al hosting dins l'abast del suplement i els rebuts
descrits. La instrucció final és mantenir allow_writes=false,
factures_writers_quiesced=false i action=verify; no s'ha inspeccionat
la configuració efectiva posterior de la responsable.

Alternativa rebutjada: iniciar IDPAG/RBAC/UC-011 en paral·lel des d'aquest
xat, que duplicaria la coordinació i podria competir pel destí.
La continuació C51 ha de verificar els seus requisits, no inferir-los
de l'èxit del suplement.

global_migration_complete continua false. Cap importació SIF, postflight
global, merge a main, nova emissió o enviament AEAT acreditats aquí.
L'agent no ha executat SQL remot.

Refs consultades: #1605 a 10511a65c332c369dc130be323d73a5c72602415;
#1606 a 12650671ce3136d8cfaf05db744e4af77a704627. La lectura actual de
#1410 ha fallat per transport; no se'n pressuposa un nou estat.
Aquest document és en branca i no és encara una decisió integrada a main.
