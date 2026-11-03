# Actualització no fiscal des dels arxius — evidència C37

**Resultat:** pla privat preparat per a **976 files, 2.790 camps i 18 taules**,
amb proves locals correctes. Les dades DEV encara no s'han actualitzat.
[Decisió C37](../../00-control/01-governanca/EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md),
[procediment d'actualització](../05-bases-de-dades/MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md),
[guia única](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i [agregat publicable](migracions-4bd-2026-10-29/continuation37-source-authoritative-updates-proof.json).

## Criteri aprovat i mecanismes conservats

La responsable ha fixat que prevalen els arxius aportats per als camps de
còpia no fiscal aprovats. La comparació és amb els dumps DEV aportats;
no s'ha consultat el destí viu. Ni la data d'exportació ni ANTIBUG decideixen
l'autoritat. Aquesta decisió supera parcialment la preservació antiga de
divergències, sense obrir escriptures de factures, permisos o registre fiscal.

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| Generadors i lots INSERT de files absents | Pla privat UPDATE separat amb abans/després de les 18 taules aprovades | La prioritat dels originals ja està acordada, però un INSERT no actualitza files existents | Revisar el SHA extern i aplicar només en la finestra autoritzada. |
| Runner no fiscal, perfils i guards | Mateix bucle amb operació UPDATE, transacció per taula i journal privat propi | Conservar UUID, MDL, InnoDB, PK, triggers, FK/UNIQUE i represa | Tercer estat o absent implica revisió i rollback; reprendre amb el mateix pla. |
| Comparadors i dossier privat | Reconstrucció exacta dels cinc snapshots pinats i abans/després | Evitar plans amb valors inventats o acceptacions manuals | Els originals han de ser accessibles a les rutes fixades; si es traslladen, regenerar i revisar el pla fora del paquet pristí. |
| Verificador complet de lots de #1410 | Consolidació selectiva de 2dfad43b, sense segon verificador | La branca propietària havia avançat 15 commits en 7 fitxers | Conservar comprovació de tots els chunks i 14 regressions; només els dos journals coneguts a l'arrel s'exclouen, mai imitadors desconeguts, logs en subcarpetes o enllaços. |
| Verificador SELECT-only de conflictes | Es conserva sense ampliar-ne el significat | Després dels UPDATE ha d'acreditar coincidència efectiva amb els originals | Generar la prova i usar-la als INSERT originals; després verify complet i postflight nou. |
| MigrationRunner i ledger SIF | Sense substitució; 148 SQL canònics preservats | El nou pas és backfill no fiscal, separat del DDL | No editar el ledger ni aplicar SQL autònom per evitar els guards. |
| UC011, configuració i permisos | Exclusions i propietaris conservats | La resposta de prevalença estava acotada a dades no fiscals | Factures 65 absents/31 divergents i permisos/configuració continuen en revisió. |

El runner actualitza només si la fila efectiva coincideix amb l'abans.
Si ja coincideix amb el després, verifica sense reescriure. Preserva PK,
IDPAG i camps intactes del destí, inclosos binaris i timestamps ON UPDATE.
La represa rellegeix les files; no confia només en COMMITTED. Les tres
diferències de configuració queden en revisió global encara que l'àmbit
aprovat quedi verificat; això no és acceptació de tot el conjunt.

## Proves executades

| Prova | Resultat final acreditat | Abast i límit |
| --- | --- | --- |
| Passada Python consolidada | **484/484**, zero fallades/errors/skips; 128 fonts compilades; 59 pins de codi/50 contractes estables | Connexions reals prohibides; inclou productor, contracte, integració i regressions del runner existent. |
| Fonts SIF | **147/147**, 481 pins estables, current90-c37 | Mateixos 148 SQL i classificació 86/4; cap SQL executat per aquesta passada. |
| MySQL 8.0.40 natiu | **10/10**, zero fallades/errors/skips, 1,004s | Dos servidors privats sense xarxa, UUID diferents; només esquemes migration_lab_* amb dades sintètiques. |
| Control estàtic i workflow | **68 fonts correctes**, YAML analitzat localment | No s'afirma GitHub Actions PASS. |
| PHP propietari C35 retingut | **146 casos previs**, 13 pins de suite + 9 del contracte, 14 fitxers/blobs comprovats | Cap nova execució PHP, HMAC o BD en C37. No se sumen als casos nous. |

Les proves MySQL executen SQL, catàlegs i transaccions reals: actualització,
readback, idempotència, rerelectura després d'un canvi, rollback per tercer
estat/absència/FK, triggers i servidor divergent abans del lock. El carregador
de plans usa fixtures sintètics; el cas UUID negatiu adapta només la identitat
esperada del perfil. No és la reconstrucció dels originals reals ni una
qualificació de totes les taules, del SIF complet o del hosting.

La reconstrucció del pla amb els originals aportats s'ha executat i verificat
separadament, offline, sense connexió a BD. Els valors i les PK no es publiquen.
Els dos processos MySQL propis estan aturats i les dades de laboratori conservades.

La passada estable R3 de 470 casos es conserva com a antecedent. La passada
actual inclou també els 14 casos del verificador recuperat de la branca
propietària: 11 originals i tres regressions per als journals C37.
La consolidació dels set canvis propietaris és selectiva i preserva el
contingut previ; no certifica merge automàtic o igualtat d'arbre amb el cap
propietari actual. La candidata continua pendent de revisió, sense merge,
rebase, force-push o canvis a main.

Es conserven els assajos previs: dues passades amb zero fallades de tests es
van rebutjar per pins canviants; el primer postflight no tenia marcador final
i no s'accepta. Una asserció inicial del fixture MySQL sobre el dry-run
esperava erròniament absència de revisió amb files pendents; s'ha corregit.
Una prova MySQL RED posterior va reproduir un defecte del readback de
camps binaris intactes; es va corregir i el cas real passa amb el codi final.
Només les passades finals amb inputs estables qualifiquen el lliurament.
El primer control independent també s'ha conservat com a bloquejat: dues
referències transitives de procedència es van acreditar contra els manifests
antics/nous abans de refinar-ne el guard exacte, sense admetre altres canvis
de contingut. La passada final ha completat la reconstrucció exacta dels
originals en 81,495s, dins una verificació independent total de 94,012s.

## Preparació amb els originals i transport privat

La CLI integral acaba amb **exit0/605,426s**:
789 artefactes/58 directoris,
59 pins de codi i 50 contractes. Inclou 976 UPDATE preparats i els 60 lots
originals per 3.075 absències candidates en 37 destins. Els UPDATE encara
no s'han aplicat; els INSERT originals i els seus identificadors es conserven.

El postflight offline acaba amb **exit2 REVIEW/184,004s**,
40 artefactes/sis directoris. Compara els snapshots antics, on continuen
976 divergències i 3.075 absències; no són exports posteriors a l'aplicació.
La còpia administrativa conserva 65 absències i 31 divergències sense writer.
Recomptes, valors, referències, permisos i exclusions s'han d'acreditar amb
exports coherents nous després d'aplicar.

Tots els artefactes de les dues execucions s'han rehashat independentment.
La CLI propietària de verificació de lots també s'ha executat sobre el paquet
real: 60 lots/3.075 files/37 taules, exit0/0,149s. Comprova integritat dels
chunks INSERT i conserva 979 conflictes inicials, inclosos els tres de
configuració; no comprova el destí viu ni aplica UPDATE. verify-package
comprova tot el paquet pristí i els seus pins, exit0/2,788s. La comprovació
CAS de valors vius pertany al runner, quan s'autoritzi l'aplicació posterior.
ZIP privat verificat complet: 790 fitxers
inclòs el report/59 directoris, paths,
bytes, permisos, CRC i SHA. Extracció real amb inodes nous i verify-package
**exit0/2,422s**, sense connexions
ni modificació dels artefactes. Dumps, plans abans/després, deltes, ZIP i
empremtes de dades continuen fora de Git. La verificació del ZIP no certifica
que un altre servidor disposi dels originals a les rutes fixades al pla.

## Estat i límits

DOCUMENTAT i IMPLEMENTAT en la continuació controlada de #1410/#1441;
PROVAT localment en l'abast anterior. Pendent de revisió i integració,
sense VERIFICACIÓ AL HOSTING ni DESPLEGAMENT. No s'ha executat SQL a
WEB/GESTIO/INTRA/SIF DEV o producció, ni modificat/reemès factures,
cobrat, generat registre/hash fiscal o AEAT, grants/seeds, activació o merge.
SIF>14 continua LAB-ONLY. UC011 de #870 conserva l'importador, el perfil
de factures 126b i les revisions materials; UC090 i INTRA/permisos mantenen
els seus gates. **Preparació i proves locals no equivalen a totes les dades migrades.**
