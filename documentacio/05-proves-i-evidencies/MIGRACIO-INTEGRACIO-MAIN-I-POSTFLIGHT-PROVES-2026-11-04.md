# Proves de la integració i el postflight complet — C39

Abast: [EXEC39](../../00-control/01-governanca/EXEC-MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04-39.md)
i [matriu de mecanismes i pendents](../05-bases-de-dades/MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04.md).
El checkout de qualificació és el candidat consolidat de #1410 amb main
`d8b8375c735c86c8fa261c1c501ea8510f1a1556`, preservant l'ascendència C38
`802b1ec0a22ff5955bce7d61a309f103127f8b72`. No és un desplegament.

## Execucions acreditades

| Àmbit | Resultat i límit |
| --- | --- |
| Suite conjunta final del candidat | 580/580 casos, 0 errors/fallades/skips;40,529 s;133 fonts compilades.59 pins d'implementació i55 contractes estables. |
| Control estàtic i workflow | 77 fitxers Python,36 operacions WEB i148 SQL SIF;YAML local correcte. Nous tests UC118/preservació/postflight/administració incorporats al workflow; GitHub Actions no acreditat. |
| Correccions finals de preservació i àlies | 94/94 casos:35 SIF,14 WEB i45 administratius, sense omissions; modes SQL adversaris, còpies de snapshot i recomptes desconeguts coberts. |
| Composició final del pipeline | 93/93 casos sobre el candidat consolidat, sense errors ni omissions; mateix manifest de quatre destins i baselines explícits. |
| WEB/UC118 i identitat de servidor | 43/43 mètodes únics, 0 errors/fallades/skips; 26,388 s. 18 purs i 25 amb dos MySQL 8.0.40 descartables, sockets privats, xarxa del servidor desactivada. |
| Preservació, primera qualificació | 45/45 regressions: 31 SIF i 14 WEB. Rebuts conservats; les correccions posteriors requereixen el tall final específic. |
| ACL PHP original | 310 comparacions de predicats i 41 tests amb evidència existent i pins revalidats. No es repeteixen ni se sumen com a proves natives noves. |
| Fonts SIF del candidat consolidat | 163/163 comprovacions, 0 errors/fallades/skips, 211,569 s; 397 rutes de font úniques pinades estables. Inventari 148 SQL/90 fonts, classificació86/4 sense canvis. |
| Rebind d'evidències de referències PHP | 12 fragments exactes de context SQL contrastats abans/després; les dues dependències WEB reubicades conserven joins/predicats i el read model temporal és byte-idèntic. No s'ha relaxat el guard de hashes. |

El detall agregat de la qualificació SIF és a
[continuation39-sif-source-binding-verification.json](migracions-4bd-2026-10-29/continuation39-sif-source-binding-verification.json).
Les proves C22–C38 usen dades històriques Git verificades; no executen Python
antic. Sis fragments d'evidència mantenen exactament el text original amb
noves línies i hash de fitxer revisat. L'auditoria de fonts no acredita
normalització UC010 del destí ni aprovació de transicions.

## Defectes reproduïts durant la revisió

1. L'harness privat inicial de MySQL pinava un fitxer inexistent. S'ha
   conservat i corregit només el pin del harness abans d'executar r2; no es
   presenta com una execució anterior correcta del repositori.
2. Els contractes de consumidors del tall anterior han bloquejat el candidat
   després de les reubicacions de main. S'han revisat les consultes reals i
   actualitzat rutes, fragments i hashes; no s'ha acceptat un hash nou sense
   contrastar el significat. Els intents bloquejats es conserven com a tals.
3. La nova explicació d'àlies podia interpretar una literal amb escapes
   segons el mode ordinari encara que el dump declarés
   `NO_BACKSLASH_ESCAPES`. Reproducció sintètica independent i SELECT sobre
   MySQL descartable acrediten la diferència. El camí opcional d'explicació
   ha de qualificar el mode de les tres fonts amb el validador existent;
   la comparació administrativa de 24 literals continua sense modificacions.
4. Dos fitxers byte-idèntics amb paths diferents també són el mateix snapshot.
   L'indicador d'autocomparació ha de dependre del contingut pinat, separat
   de la identitat del path; cap dels dos acredita frescor al hosting.
5. Si la forma de l'esquema impedeix comparar files, els recomptes derivats
   són desconeguts: NULL, taules no comparades i bandera d'incompletesa,
   en lloc d'un zero susceptible de confondre's amb absència de divergències.

Els rebuts, logs, reproduccions i fonts amb dades són privats, fora de Git.
Els resultats del tall final han de completar aquesta evidència després de
l'execució; un harness preparat no és una prova executada.

L'harness conjunt r1 va executar545 casos correctes i va fallar en carregar
la suite SIF per manca del seu directori a `sys.path`. El log i rebut FAIL
es conserven. R2 corregeix només la ruta del harness privat i executa els
580 casos reals amb pins estables; no s'ha modificat el codi per ocultar
aquest error d'orquestració. Les suites focalitzades se solapen amb la
suite conjunta i **no se sumen** per inflar-ne el total.

## Paquet final executat i restaurat

Preparació integral real de la CLI: **exit0/613,096s**,790 artefactes i58
directoris; postflight: **exit2 REVIEW/487,539s**,42 artefactes i6 directoris.
59 pins d'implementació,55 contractes i256 evidències de classificació
estables; cap connexió permesa. El marcador final distingeix REVIEW
vàlida d'una fallada fatal sense report qualificat.

El postflight reproduït observa497.727 files d'origen copiables i494.652 de
destí:493.676 coincidents,3.075 absents,976 divergents i0 només destí.
Les factures administratives conserven64.472/64.407 files,65 absents i31
divergents bruts, amb17 àlies explicats i14 altres casos. SIF compara
749.050 files en79 taules i WEB118.484 en dos ponts, explícitament contra
el mateix snapshot. Zero diferències en aquest assaig, no prova de dades
migrades; dues normalitzacions UC010 en REVIEW. FK físiques NULL, instant
temporal no aportat i RBAC del dump de destí buit: no s'atorga GO.

Els verificadors existents de chunks i de paquet complet retornen exit0:
60lots/3.075 files/37destins i790 artefactes/58directoris respectivament.
El verificador conserva el comptador del manifest original:19 taules amb
conflictes/979 files; això no revoca l’autoritat C37 de les18 taules del pla
UPDATE.976 files disposen d’aquest pla i tres tenen disposició de
preservació de configuració DEV. El manifest no es retoca manualment per posar-lo a zero.

ZIP privat de34.207.109 bytes,791 fitxers i59 directoris incloent l'arrel.
Extracció real a una carpeta nova: bytes, modes i continguts íntegres,
inodes diferents. El mateix `verify-package` retorna exit0/2,176s sobre
la còpia restaurada; assaig complet11,507s. L'arxiu, els hashes externs de
dades i els sidecars de lliurament es conserven fora de Git.

La verificació independent final ha comprovat tots els790+42 artefactes,
els dos marcadors externs, conjunts, modes i hashes, amb59/55 pins estables.
El pla UPDATE sencer és byte-idèntic a C38:976 files/2.790 camps/18 taules;
els60 lots INSERT també es conserven. Cinc CSV d'història d'alumne amb
284.036 files i648 artefactes de material UC011 són idèntics. Només16 JSON
de metadades requereixen rebinds justificats; les17 anotacions d'àlies
conserven PK, literals, multiplicitat i ordre dels casos administratius.
El catàleg final301/201 queda vinculat a256 evidències, sense cap aprovació
material nova. Les revisions i el rebut independent detallats es conserven
privadament; no s'ha executat un importador propietari o una reconstrucció
repetida de dades que ja són byte-idèntiques.

## Límits invariables

Cap SQL sobre BD reals, nou ledger, writer/importador fiscal, canvi de factura
històrica, hash fiscal, cobrament, AEAT, grant, seed, SMTP, activació,
desplegament o merge a main. Un postflight dels dumps aportats és un assaig
offline declarat. No acredita exports frescos, FK visibles al servidor,
normalització estructural aplicada o funcionalitat al hosting.
