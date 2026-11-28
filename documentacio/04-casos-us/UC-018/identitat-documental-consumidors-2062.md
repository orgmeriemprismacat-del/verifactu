# UC-017/018 · UC-087 · consumidors de document (#2062)

Candidata DRAFT, NO-GO operatiu. #2077 integrada. No modifica clau acadèmica, mutex UC107, ni política AEAT/IDOtro, ni migració històrica ajornada ni #2081.

## Contracte candidat
- Número UC087 normalitzat (trim/majúscules; espais, punts, guions i barra significatius per documents estrangers); tipus i país emissor separats del domicili.
- Les noves reclamacions GIFT de document estranger proposen digest versionat de la declaració exacta (prefix person:id: i SHA256 de UC087-GIFT-V2|tipus|país|número). DNI/NIE conserven la clau anterior. No és una migració global de persona ni una autorització de dues matrícules: #1314 continua pendent. Cal revisar els consumidors intercanal abans de fusionar.
- Operacions existents: comprovar el dret, la mateixa matrícula i l'única operació/partícip sota lock; conservar la clau antiga quan s'acredita la identitat exacta. Històrics NULL/NULL poden recuperar operació ja acreditada, no originar un claim nou. Document estranger tipat amb clau antiga i sense snapshot de classificació: revisió manual, sense reescriptura ni substitució de titular. Snapshot nou conserva tipus, país i digest, no duplica el número en JSON.
- Recuperació de confirmació per Secretaria: evidència documental exacta versionada, separada de la clau del titular existent, només per les credencials/rol autoritzats i els mateixos controls de consum; UI demana tipus i emissor, històric sense inventar dades.
- Historial acadèmic/AP: coincidència de número literal normalitzat i classificació, dades NULL/NULL només sense cap classificació coneguda incompatible; no inferir dades ni modificar fila. Sol·licitud no tipada no accedeix automàticament a files tipades. Manté la data d'avaluació i exclusió de matrícula d'AP. Aquesta compatibilitat de NULL és conservació de la regla legacy, no prova d'identitat física; #1314 és decisió superior.
- WEB/PAY idèntics i hashes actualitzats. Contracte de recuperació privat canviat de nom per evitar acceptació accidental de la versió antiga. Desplegar Intranet i PAY de manera coordinada quan s'autoritzi.

## Acceptació pendent
Executar runner PHP pur/estàtic, suites natives i prova real MySQL8 de consultes/locks/replays, preflight columnes UC087, EXPLAIN i rendiment; cas amb mateixa cadena i tipus/país diferents, separadors, NULL, 3/30, recuperació i canvi de dades sota lock. Inventari exhaustiu de callers no acreditat: cerca de codi GitHub retorna zero incloent fitxers coneguts. No executar DDL, FTP, CI, SMTP, Redsys, AEAT o activar flags. No marcar #2062 resolta fins revisió i acceptació.
