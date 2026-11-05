# Plans vinculats al servidor i transport privat — evidència C34

**Abast:** preparació de la migració, sense aplicació real. Aquesta evidència
correspon a la repetició R2 posterior a la correcció del postflight global.
[Decisió EXEC34](../../00-control/01-governanca/EXEC-MIGRACIO-PLANS-ESTRUCTURALS-VINCULATS-SERVIDOR-2026-11-01-34.md),
[procediment únic](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
i [agregat publicable](migracions-4bd-2026-10-29/continuation34-server-bound-plans-private-transport-proof.json).

## Dos defectes reproduïts i corregits

Els quatre executors de plans estructurals o IDPAG admetien plans amb el mateix
esquema i metadades en un servidor diferent. Dos endpoints simulats amb UUID
diferents produïen plans iguals i permetien entrar en un CREATE simulat al
destí equivocat. La protecció del finalitzador WEB i els perfils del runner de
lots no cobrien automàticament aquests usos autònoms.

Ara reutilitzen un lector compartit a `additive_schema_runner.py`: observa
`DATABASE()` i `@@server_uuid`, exigeix format estricte i normalitza l'UUID.
Cada pla conserva `schema` i inclou `target_identity`. L'aplicació compara
aquesta identitat abans del lock i revalida el pla complet després del lock.
Els plans antics, incomplets o no canònics es rebutgen: cal regenerar-los i
revisar que l'UUID correspon al servidor esperat. No n'hi ha prou amb el nom
de la BD.

El segon defecte era al postflight additiu: un objecte comprovat anteriorment
podia canviar mentre s'aplicava un altre objecte i el retorn final no rebutjava
el nou REVIEW o PENDING. Dos casos simulats ho reprodueixen; després de validar
la identitat final, el guard global exigeix cap REVIEW i tots els objectes
ALREADY_PRESENT. En els dos rebuigs també es comprova RELEASE_LOCK. No es
pressuposa rollback del DDL ja efectuat: cal revisar el nou estat.

| Executor existent | Format actual | Construït aquí | Justificació | Acció posterior |
| --- | --- | --- | --- | --- |
| `additive_schema_runner.py`, WEB/INTRA | `PRISMA_ADDITIVE_SCHEMA_PLAN_V2` | Identitat compartida i postflight global | Evitar servidor equivocat i èxit amb objectes finals divergents o absents | Pla nou; revisar UUID i tots els objectes. |
| `prepare_gestio_estat_engine.py` | `PRISMA_GESTIO_ESTAT_ENGINE_PLAN_V2` | Reutilització de la identitat compartida | La prova de files i engine no identifica el servidor | Pla nou; conservar prova de files i quiescència. |
| `prepare_idpag_sequence_schema.py` | `PRISMA_IDPAG_SINGLETON_SCHEMA_PLAN_V3` | Identitat al pla existent | L'estructura singleton pot coincidir en dos servidors | Pla nou; conservar guards d'estructura i quiescència. |
| `reconcile_idpag_highwater.py` | `PRISMA_IDPAG_HIGHWATER_PLAN_V2` | Identitat al reconciliador existent | Un màxim correcte en una altra BD no autoritza escriure-hi | Pla nou; conservar monotonia, dades existents i quiescència. |
| `prepare_four_db_migration.py --mode verify-package` i binding existent | Format del paquet conservat | Transport privat verificat i ancoratge extern separat | Fer el paquet complet comprovable després del trasllat | Checkout revisat, originals privats i sidecar vinculat al commit; verificar de nou. |

No es crea un altre runner, ledger, migrador fiscal ni font SQL. Es conserven
MigrationRunner, registre de migracions, seeds, guards i els 148 SQL SIF.
L'ETL, els reconciliadors, els contractes UC011 i el binding del paquet continuen
amb els seus àmbits. Cap marca manual al ledger, substitució del consumidor
UC011, nova política de població o canvi de propietari.

## Proves executades

| Comprovació | Resultat acreditat | Límit |
| --- | --- | --- |
| Passada consolidada R2 | 426/426 PASS; 115 fonts compilades; zero errors, fallades o skips | Connexions i xarxa bloquejades; inclou els 36 mètodes d'identitat/postflight. |
| Identitat i postflight additiu | 36 mètodes, inclosos els dos casos tardans | Endpoints i catàlegs simulats; mateix servidor/replay, servidor diferent, UUID invàlid i plans antics. |
| Fonts SIF R2 | 123/123 PASS; 472 pins estables; perfil `current90-c34` | Passada separada de fonts; no és execució SQL ni validació funcional SIF. |
| Estàtic i workflow | PASS; 55 fonts Python; YAML parsejat | Cap resultat de GitHub Actions atribuït. |
| Dos MySQL reals amb UUID diferents | **NO EXECUTADA** | Unshare/chroot i accés directe a la imatge denegats; VFS pressionaria el disc compartit. Cap servidor nou. |

La primera passada del harness SIF cercava erròniament un rebut històric C33-r2
inexistent i es va aturar abans d'executar proves: zero tests, cap PASS. Es va
corregir la ruta al rebut original i es va repetir amb els 123 resultats anteriors.
Els resultats MySQL de continuacions anteriors conserven inputs i abast propis;
no es presenten com validació real nova d'aquesta correcció.
La passada focal de 60 proves també és PASS; en comparteix 48 amb la consolidada
i no se suma com si fossin 60 proves addicionals.

## Preparació, postflight i transport real d'artefactes

La CLI integral R2 ha acabat amb exit0 en 388.211s: 787 artefactes,
57 directoris i 60 lots per 3.075 absències candidates en 37 destinacions.
El postflight sobre els exports històrics aportats ha acabat amb exit2 de
revisió vàlida en 148.281s: 40 artefactes i sis directoris. Els 827
artefactes s'han rehashat independentment, amb els mateixos 57 pins de runtime
i 47 de contractes del codi actual. Els inputs i paquets R1 queden arxivats;
no es reetiqueten com preparació R2.

La CLI `verify-package` ha retornat exit0 sobre el paquet R2 tant a la ubicació
original (1,919s) com després de reanomenar-ne el directori al mateix filesystem
(1,943s); s'ha
restaurat la ubicació. Aquest canvi de nom no acredita una transferència entre
servidors. Les dues comprovacions no han creat fitxers ni obert connexions.
Es conserven els bytes dels lots, vuit artefactes de dades UC011 i quatre CSV
d'identitat; el report propietari només actualitza la procedència del codi.
No s'ha reexecutat el consumidor UC011.

S'ha construït i verificat el ZIP privat: rutes, bytes, permisos, CRC i SHA,
report extern i font conservada intacta. Conté els artefactes i el report;
no inclou els dumps originals ni el checkout. Conté dades personals i continua
fora de Git. Aquesta evidència només acredita la construcció del transport:
el sidecar amb el commit definitiu es finalitza separadament. No es publica
cap ruta privada, hash de dump/report/ZIP ni contingut personal.

També s'ha extret realment tot el ZIP en un directori TMPFS privat: 788 fitxers
i 58 directoris comptant el report i l'arrel, tots amb inodes nous, permisos
de directori 0700 i fitxer 0600. S'han verificat rutes, bytes, modes, CRC i SHA.
La CLI actual `verify-package` sobre aquesta extracció retorna exit0 en 1,906s:
787 artefactes/57 directoris, 60 lots/3.075 candidats/37 destinacions i ancoratge
extern del report vàlid. Font R2 i extracció continuen intactes després de la
comprovació. És una còpia local real de transport ZIP, sense transferència
entre servidors, connexió a BD o aplicació de dades.

## Estat de les dades i dependències

La classificació cobreix 95 taules d'origen i 903 camps, amb 301 taules de destí
previstes; cobertura i població completa són comprovacions diferents.
El postflight de còpia observa 497.727 files d'origen, 494.652 de destí,
493.676 coincidents, 3.075 absents i 976 divergents. Les factures administratives
conserven 64.472 d'origen, 64.407 de destí, 64.376 coincidents, 65 absents i
31 divergents. Són recomptes dels exports aportats, no exports actuals del hosting.
No s'omplen absències administratives ni se sobreescriuen divergències per aquest canvi.

Continuen les nou revisions ACL i les 170 revisions de població de destí.
Les 590 referències de codi s'han preservat; a IDPAG només s'ha renovat el pin
del fitxer després de verificar que l'extracte revisat és idèntic. Això no
autoritza les polítiques pendents: es conserven 131 conegudes i 170 en revisió.
Les FK físiques continuen desconegudes, no zero; la comprovació temporal INTRA
sense `as-of` continua no avaluada. `gestio.intranet` continua exclosa del circuit.

UC011 manté propietari, contractes i integració posterior; UC090 i INTRA/permisos
conserven dependències i decisions. SIF per sobre del prefix 14 continua LAB-ONLY.
La integritat del paquet no acredita dades conciliades, aplicació DEV o hosting.
No s'ha executat SQL a DEV/producció, cobraments, modificació/reemissió de factures,
registres o hashes fiscals, grants/seeds, activacions, desplegaments ni merges.
