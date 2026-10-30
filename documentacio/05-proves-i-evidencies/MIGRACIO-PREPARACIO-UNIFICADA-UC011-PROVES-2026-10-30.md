# Migració — proves de la preparació unificada UC011 (C26)

**PASS limitat a la preparació offline i a les comprovacions locals descrites.**
La CLI general incorpora el productor existent dels cinc CSV UC011. El paquet
real s'ha preparat sense connexions a BD; les revisions d’identitat i de dades
continuen pendents. La migració global no es declara completa.

| Comprovació executada | Resultat i abast |
| --- | --- |
| Proves Python de composició | 29 PASS, inclosos 10 mètodes nous |
| Proves del productor existent, sense modificar-lo | 28 PASS; no sumar-les a les mateixes proves de C25 |
| Sintaxi i diff | 4 fitxers compilats; diff check amb exit 0 |
| Revisió independent del codi congelat | Sense troballes bloquejants; revisió estàtica, sense repetir les proves |
| CLI versionada general, sis fonts originals | Exit 0 en 516.62 s; 56 pins runtime, 39 de contracte, 83 evidències (81 del repositori i 2 del propietari), 15 referències PHP, 148 SQL i 32 del perfil propietari estables |
| Vincle del handoff nou | Nou fitxers idèntics byte a byte als de C25, amb reports i binding concordants; els quatre CSV anteriors també es conserven idèntics |
| Proves SIF de fonts | 59 PASS incloses compatibilitats històriques, 447 pins estables, perfil actual current90-c26; cap SQL ni connexió, sense reexecutar proves natives |

Els cinc CSV contenen 118.703 inscripcions, 63.977 factures, 77.244 relacions,
12.056 pagaments i 12.056 assignacions: 284.036 files. El JSONL lossless
conserva 284.182 files, incloses les 146 relacions excloses de la projecció CSV.
Pagaments i assignacions són projeccions de files existents; no creen moviments.
El transport d’aquests inputs queda preparat amb manifest i zero bloquejos.
Les cinc observacions Unicode i una diferència de trim continuen registrades.

La prova pura propietària de **C25** es reutilitza perquè els **nou artefactes**
acabats de generar són idèntics als que va llegir. No s’ha reexecutat PHP
propietari a C26. Aquella prova va acceptar el manifest i els cinc bindings
amb el prefix exacte del lector, i va comprovar 118.703 IDs únics i 42.099
grups contigus amb la classe SourcePreflight exacta i mètodes CSV purs extrets.
Les 81 files d’identitat no qualificades pel format del lector es preserven
i són no fatals; els grups no equivalen a persones validades. Els quatre
casos negatius corresponen a SourcePreflight. No es va executar el CLI
propietari complet, HMAC, reconstructor ni BD.

Els lots no fiscals conserven 3.075 files, 60 lots i 37 destinacions, amb
els mateixos bytes de C12, C19–C25. No inclouen taules de factures
administratives ni SIF. Els quatre CSV d’identitat i el paquet material anteriors
continuen tenint el seu contracte; els cinc nous no els substitueixen.

| Revisió que continua oberta | Qualificació |
| --- | --- |
| 81 files d’identitat no qualificades pel format del lector | Cap normalització, fusió d’identitats o validació documental inferida |
| 976 files divergents de còpia, 2.790 camps | Les 411 equivalències enter/text ja s’havien classificat separadament; no resolen aquestes divergències |
| 3 configuracions | Fora del recompte anterior; conserven revisió pròpia |
| 65 factures administratives absents i 31 divergents | La comparació amb claus enteres conserva les 65 absències; les 31 tenen diferències de valor o tipus i no s’han sobreescrit |
| WEB subscriptors | DDL canònic del model nou pendent |
| Staging opcional GESTIO | DDL existent; taula absent del destí inicial; origen buit sense PK declarada i unicitat dels seus IDs no acreditada |
| Cobertura històrica SIF | Migració canònica existent amb DML i gates propietaris; taula absent del dump inicial |

La classificació cobreix 95 taules i 903 columnes, sense mappings absents ni
codis bloquejants, amb aquests tres avisos de model. L’assaig administratiu
no ha trobat falses absències causades per la representació de les claus
en els exports examinats. Això no estableix quin valor divergent és autoritatiu.

La lectura de referències ha observat main sense canvis respecte de C25
i #870 a `4cc91072`, un snapshot acotat en el temps. Els nou fitxers del contracte
de transport continuen iguals a a44e77e. El canvi posterior propietari
de comparacions fiscals literals queda fora d’aquests nou fitxers i requereix
la seva revisió d’integració. No s’ha adoptat aquell HEAD: el builder
seleccionat continua a 126b54e amb el perfil de 32 pins.

Una REVIEW vàlida del fill pot conviure amb un paquet general preparat;
el transport pendent i la manca de manifest continuen visibles quan pertoqui.
Els errors d’integritat, procedència o contracte impedeixen el report final
d’èxit. El scope INTRA no prepara aquesta història GESTIO/SIF. Els originals
examinats no acrediten la frescor d’un export actual ni la identitat del hosting.

Cap SQL a BD real, edició manual del ledger, importació, grant, activació,
desplegament o merge. No s’han modificat o reemès factures ni generat
cobraments, hashes fiscals o registres AEAT. La preparació no accepta
materialment o fiscalment la història i tots els gates d’aplicació i
invocació propietària continuen false.

Traça pública: [resultat estructurat](migracions-4bd-2026-10-29/continuation-unified-uc011-preparation-c26.json),
[guia d’aplicació](../05-bases-de-dades/MIGRACIO-PREPARACIO-UNIFICADA-I-HANDOFF-UC011-2026-10-30.md),
[EXEC26](../../00-control/01-governanca/EXEC-MIGRACIO-PREPARACIO-UC011-UNIFICADA-2026-10-30-26.md),
[prova C25 reutilitzada](MIGRACIO-TRANSPORT-IDENTITAT-UC011-PROVES-2026-10-30.md)
i [binding SIF de fonts](migracions-4bd-2026-10-29/continuation26-sif-source-binding-verification.json).
La primera execució va acabar amb exit 0, però el postcheck va rebutjar
la identitat binària del pla per l’ordre de claus en dos objectes JSON. Tots els valors
semàntics eren iguals, sense diferències de files de negoci. Es conserva
l’intent fallit; el resultat final correspon a una nova execució completa
després d’ordenar les fonts de manera determinista i afegir la regressió.
Les evidències privades conserven els receipts i la comparació de bytes;
aquest document no publica dades personals, IDs, literals ni hashes de dades.
