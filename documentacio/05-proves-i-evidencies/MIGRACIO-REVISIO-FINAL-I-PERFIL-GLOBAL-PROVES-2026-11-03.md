# Revisió final, perfil global i paquet privat — evidència C36

**Abast:** preparació i qualificació local amb dades sintètiques. Cap aplicació
a DEV o producció. [EXEC36](../../00-control/01-governanca/EXEC-MIGRACIO-PERFIL-GLOBAL-I-EXCLUSIO-REVISADA-2026-11-03-36.md),
[guia única](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i [agregat publicable](migracions-4bd-2026-10-29/continuation36-final-readiness-corrections-proof.json).

## Correccions dins els mecanismes existents

El perfil global del runner no fiscal observava l'UUID però ignorava el
servidor esperat. El reproductor fa dry-run en A i apply en B amb la mateixa
configuració que espera A: abans acceptava un INSERT simulat. Ara hosting
exigeix PRISMA_MIGRATION_DB_SERVER_UUID i bloqueja el destí divergent abans
de locks o escriptures. Les nou regressions noves són simulades.

La correcció conserva la precedència dels perfils per esquema, la
normalització d'UUID i l'excepció de socket amb mapa explícit de laboratori.
No canvia el manifest ni el format del journal. La represa rellegeix i
verifica les files; no fa un skip cec dels lots registrats.

La classificació de gestio_dev.intranet reflecteix ara EXEC04 al component
GESTIO existent. Aquesta intranet retirada és diferent d'intranet_prisma i
intra_dev. Només canvia la disposició d'aquest destí: 132 coneguts i 169 en
revisió, amb 32 polítiques en lloc de 31. Les 95 taules d'origen, 903 camps,
301 destins, files, rutes de còpia i flags de buit es conserven. La taula
retirada es preserva si existeix; no se'n crea una, no es copia, no es buida
ni s'aprova un estat buit. Les altres 169 revisions continuen obertes.

| Existent | Construït aquí | Justificació | Acció posterior |
| --- | --- | --- | --- |
| Runner de lots no fiscals | UUID global obligatori i rebuig abans del lock | Impedir apply en un altre servidor amb el mateix esquema | Configurar la identitat esperada; conservar manifest i journal de represa. |
| Política GESTIO i EXEC04 | Exclusió exacta de gestio_dev.intranet al component existent | El catàleg encara enviava a revisió una exclusió ja acordada | Preservar la taula retirada sense còpia/backfill; no extrapolar als 169 altres destins. |
| Fases INTRA i confirmacions IDPAG existents | Guia precisa de 17+10 candidates i diagnòstic parcial sense SQL | Evitar que opcional o parcial s'interpreti com a abast aprovat | Revisar l'abast i aplicar només plans qualificats, amb UUID i prova de files. |
| Quatre executors DDL existents | Qualificació real amb dos MySQL locals i test portable | La vinculació a dos servidors només tenia proves simulades | Conservar el test i els seus inputs; no extrapolar a tot l'esquema o hosting. |
| Preparador, MigrationRunner i transport privat | Paquet regenerat amb 57 pins de codi/49 contractes i ZIP verificat | Vincular el lliurament als guards i polítiques finals | Verificar l'empremta externa i el commit real; mateix ledger i 148 SQL. |

## Proves actuals i evidències retingudes

| Comprovació | Resultat acreditat | Límit |
| --- | --- | --- |
| Passada consolidada Python | 437/437 PASS; zero errors, fallades o skips; 118 fonts compilades en aquesta passada | Connexions reals prohibides; inclou les nou regressions globals i la de política. |
| Qualificació focal del perfil global | 67/67 PASS, nou mètodes nous | Reproductor simulat: abans 1 INSERT; després 0, sense lock. No es suma als 437 com a casos addicionals. |
| Fonts SIF | 139/139 PASS; 478 pins estables; perfil current90-c36 | Mateixos 148 SQL i classificació 86/4; cap SQL executat per aquesta passada. |
| MySQL privat inicial | 4/4 PASS en 0,984 s | Dos servidors reals 8.0.40 amb UUID diferents i xarxa desactivada; només migration_lab_* sintètics. |
| Test MySQL promogut al repositori | 4/4 PASS amb els bytes exactes, una compilació addicional | Repetició dels mateixos quatre casos, no vuit proves úniques; 119 fonts compilades diferents en conjunt. |
| PHP propietari C35 | 146 casos retinguts, 13+9 pins comprovats i 14 fitxers immutables | Cap nova execució PHP en C36; només es conserva l'evidència del conjunt exacte. |
| Estàtic i workflow |PASS, 59 fonts revisades i YAML parsejat | No s'afirma un resultat de GitHub Actions. |

Els quatre casos MySQL qualifiquen els executors DDL, no el nou encaminament
global dels lots. Comproven CREATE additiu amb preservació de mailing,
conversió estat MyISAM→InnoDB amb preservació de files i metadades, ADD del
CHECK singleton sense canviar el comptador, i highwater monòton preservant
inscripcions i LAST_INSERT_ID. Cada cas rebutja el servidor diferent amb només
la consulta d'identitat abans del rebuig, i comprova apply/replay al mateix
servidor. Catàlegs i respostes SQL no són mocks. No és una qualificació
nova de totes les FK, del conjunt de la migració o del hosting.

[Test MySQL portable versionat](../../scripts/migration/4bd-2026-10-29/test_mysql_server_identity.py).
El runtime MySQL oficial prové de l'OCI en cache verificat; no s'ha canviat el
daemon Docker ni s'ha fet chroot. Les consultes són només de laboratoris
privats amb dades sintètiques: cap DROP/TRUNCATE, grant, dada real o circuit
fiscal. Les limitacions i errors previs del harness es conserven separats.

Els 146 casos PHP es van executar a C35 sobre el checkout propietari exacte.
C36 comprova els 13 pins de suite, els nou del contracte i els 14 fitxers del
checkout i els seus blobs; no els presenta com una passada nova. El contracte
afcda/nou fonts i el perfil de factures 126b/32 pins continuen separats.
No s'invoca PHP, HMAC o BD per fer aquesta retenció.

## Precisió de la guia i de les revisions

INTRA té 17 taules a la fase bàsica i deu candidates UC130 opcionals.
include-optional no aprova aquestes deu candidates. El recompte de 27 exigeix
totes les taules presents; una absència no és zero. El diagnòstic RBAC amb
partial-known-only i report no emet SQL: serveix per mostrar les anomalies
abans de la revisió estricta, no per aprovar permisos.

La compatibilitat de la confirmació genèrica IDPAG en ADD_SINGLETON_CHECK
continua disponible, sense relaxar l'acció del pla, l'UUID, la quiescència
o la prova de files.

Les 590 referències de població continuen comprovades. Dos pins del fitxer
runner s'actualitzen mantenint literalment les línies 21–31 revisades.
Les 170 anotacions són històriques: ara resten 169 revisions de població i una
exclusió retirada ja resolta. No s'aprova cap altra política o estat buit.

## Paquet regenerat i transport

La preparació integral acaba amb exit0 en 498,732 s:
787 artefactes/57 directoris i 60 lots per 3.075 absències candidates en 37
destinacions. El postflight dels exports històrics aportats acaba amb exit2
de revisió vàlida en 188,786 s,40 artefactes/sis directoris.
Els 827 artefactes es rehashen independentment; 57 pins de codi i 49 contractes
es conserven abans/després i concorden amb el codi final.

Els lots i els quatre CSV d'identitat conserven els bytes C30. Vuit fitxers
del handoff UC011 mantenen els bytes C35; només el report actualitza la
procedència del codi existent. No s'executa el consumidor dins la preparació.

verify-package passa al directori original en 2,619 s
i després del canvi de nom al mateix filesystem en 2,572 s;
la ubicació queda restaurada. El ZIP privat conté 788 fitxers/58 directoris,
incloent report i arrel, amb noms, bytes, modes, CRC i SHA comprovats.
L'extracció real en un directori TMPFS privat nou conserva tots els bytes i
permisos i té tots els inodes nous. El verificador retorna exit0 en
3,084 s sobre els 787 artefactes/57 directoris.
És transport local d'artefactes, sense validació entre servidors del hosting.

El sidecar definitiu s'ancora separadament al commit real i als seus 106 pins.
No es posa dins del paquet pristí. ZIP, dumps, deltes, rutes privades,
empremtes de dades i contingut personal continuen fora de Git.

## Límits conservats

Els recomptes de còpia continuen 497.727 origen, 494.652 destí, 493.676 coincidents,
3.075 absents i 976 divergents. En factures administratives continuen 64.472
origen, 64.407 destí, 64.376 coincidents, 65 absents i 31 divergents.
No són exports frescos ni autoritzen un writer administratiu sota EXEC13.

Continuen nou revisions ACL, conciliació material UC011, FK físiques
desconegudes i referències temporals sense instant explícit no avaluades.
UC090 i INTRA/permisos mantenen propietari i gates. SIF>14 segueix LAB-ONLY.
Mateixos MigrationRunner, ledger i 148 SQL; no hi ha un GO global DEV ni totes
les dades migrades. Cap SQL a DEV/producció, factura modificada/reemesa,
cobrament, grant/seed, registre/hash fiscal, AEAT, activació, desplegament o merge.
