# Reconciliació del catàleg de UC amb decisions i codi integrat

Les **142 UC canòniques tenen fitxa i entrada als dos catàlegs documentals contrastats**, però el catàleg encara no cobreix tot el perímetre WEB, SIF, intranet i portals. Hi ha **dos casos de CSV amb abast documentat sense ID canònic**, **18 famílies candidates** i **10 ampliacions de UC existents** pendents de formalització o revisió. La gestió integral de sol·licituds sobre dades personals continua com a candidat d'abast pendent, separat d'aquestes 18 famílies.

**Tall Git:** `5c9a822f812c1920b8d4e8e03aac16d19d013d76`, integrat a `origin/main` el 12/10/2026. Actualitza el primer tall `9b8501ae4` amb les integracions #743/#756/#762–766 aparegudes durant la revisió. La consulta de PR és una fotografia datada, amb head SHA de cada candidata. **Estat del lliurable: reconciliació estructural documentada i verificada; revisió semàntica per UC parcial.** No és homologació funcional, validació fiscal ni desplegament.

## Resultats verificats

| Comprovació | Resultat |
|---|---|
| Catàleg mestre, matriu UML i snapshot de 142 UC | Mateixos identificadors: 129 numèrics (001–129) i 13 variants; cap salt ni duplicat |
| Fitxes històriques canòniques | 142 presents; presència no implica aprovació ni vigència de cada afirmació |
| Dossiers a `documentacio/04-casos-us/UC-XXX/` | 22 UC amb carpeta exacta; 120 sense carpeta pròpia; UC-015-016 és dossier compartit, no nova UC |
| Decisions i contractes | 354 blocs indexats del registre, governança i documents de decisions/contractes; no són 354 decisions aprovades |
| Traça literal decisió → UC | 24 UC amb mencions en els blocs indexats; 118 sense aquest vincle literal. Hi ha regles transversals i atribucions per dossier que cal concretar semànticament |
| Blocs sense UC literal ni propietari de dossier | 235, incloses governança, antecedents i subapartats; no són 235 decisions perdudes. Cal delimitar abast o justificar transversalitat |
| Superfície documental indexada | 1.099 Markdown; 1.808 fonts de les carpetes oficials inventariades; 6.628 commits accessibles al tall |
| Pantalles | 239 entrades físiques i 192 conceptuals reconciliades amb els IDs existents; cap UC desconeguda a les 239 assignacions. El mapatge històric encara requereix acceptació per acció |
| Fonts dels candidats absents | 47 referències presents: 46 blobs idèntics al 04/10; mètode d'imatges de GAP-17 idèntic amb CRLF normalitzat tot i el canvi de `Intranet.php` |
| PR | 26 obertes consultades amb metadades i llistes completes de fitxers; 23 PR de continuïtat/integració addicionals consultades. Les 19 merged són avantpassades Git del tall |

Els números de fonts i commits descriuen **indexació**, no lectura semàntica exhaustiva ni execució. Totes les fitxes referencien alguna font existent, sovint migracions compartides; això **no acredita implementació específica de les 142 UC**. La matriu diferencia rutes, fitxers de proves, commits, decisions i estats de PR.

## Lliurables i ús

- [Matriu de les 142 UC](matriu-142-uc.md): una fila per identificador, títol mestre, dossier, referències de decisions, fonts, tests referenciats i PR comprovades.
- [Casos i famílies fora del catàleg](casos-fora-cataleg.md): actor, objectiu, raó de cobertura insuficient, fonts actuals i ampliacions sense duplicar casos.
- [Índex de decisions i UC](decisions-i-uc.md): ruta i línia de cada bloc, IDs extrets, menció literal i propietari per ubicació.
- [Inventari complet JSON](reconciliacio.json): referències per UC, hashes de fonts, decisions, propostes d'impacte transversal, evidències de candidats i PR.
- [Pantalles reconciliades](pantalles-reconciliades.json): hash actual/històric i candidatures en carpetes oficials per cada entrada; conserva les 192 correspondències conceptuals amb la seva qualificació original.
- [Validació estructural](validacio.json) i [fotografia actualitzada de PR](pr-current-snapshot.json). Es conserven la [primera consulta](pr-snapshot.json) i la [consulta addicional](pr-additional-snapshot.json) com a antecedents; no governen els recomptes actualitzats.

Les propostes d'impacte transversal de fraccionament, PDF/QR, PACK/GRUP i privacitat PAY són **mapatges per revisar**, no noves decisions aprovades. Una menció a una UC tampoc substitueix el contrast de la regla amb el consumidor real.

## Casos que falten a la numeració

**FOR-01 · Preparar CSV d'alumnes per a Moodle.** La pàgina confirmada és `/cursos/inici-cursos/generar-fitxer-pujada-alumnes/`. Prepara CSV per a persones ja inscrites i actualitza l'estat origen; no és un importador nou d'inscripcions a PrisMa. Relació UC-113/129, amb fitxa i activitats històriques pròpies.

**FOR-02 · Preparar CSV massiu d'aules obertes.** La pàgina confirmada és `/cursos/fi-cursos/pujar-aules-obertes/`. Cobreix PERENNE, CSV, modal i errors. La càrrega posterior al campus queda fora de l'abast acordat. Relació UC-124/129; és diferent de FOR-01 i de la petició individual d'accés GAP-15.

No assignem UC-130/131 sense reconciliar i aprovar la numeració. Els dos casos queden incorporats al registre de completitud amb els IDs de seguiment ja existents. Les 18 famílies no es converteixen automàticament en 18 UC independents: cal separar objectiu propi de variants i components compartits.

## Treball integrat i estats desfasats

| Àmbit | Fet contrastat al tall | Pendent que s'ha de conservar |
|---|---|---|
| Fraccionament UC-014/020/023 i consumers | #622 i #631 CLOSED/UNMERGED; #655 MERGED i commit avantpassat del tall | Revalidació de les variants i gates fiscals/entorn; els textos antics «#655 oberta» són històrics |
| Rebuts UC-002 | #657 MERGED; persistència/savepoints integrats | #543 continua oberta per deltes propis; integrar un lot no absorbeix tota la candidata antiga |
| Fons UC-006/023, PACK/GRUP | #670, #711, #742, #754 i #757 MERGED; `settleSharedConfirmedReceipt`, els dos guards d'ordre i l'adaptador manual són fonts presents | Proves ajornades segons instrucció existent, flags inactius, famílies transformades i receptor/pagador per reconciliar |
| Privacitat PAY | #700 MERGED; restricció d'analítica i transport documentats a main; helpers GP2 incorporats per #763 | No resol consentiment de galetes WEB GAP-18; #271 manté productors/consumidors, TTL i cutover pendents |
| UC-008 | #758 MERGED com a overlay desactivat | Sessió/ACL/CSRF i E2E d'activació continuen pendents |
| UC-010 | #760 MERGED per guards de preparació de només lectura | #320 oberta per la resta; MySQL físic/DDL/activació no acreditats per aquest merge |
| PDF/QR i emissió | `InvoiceService::withPdfJob` persisteix `ensurePending`; #748 MERGED inclou procediment i eina | #696 oberta per proves de recuperació; llegir QR del PDF final, custòdia i hosting per verificar |
| Revocació i deute després de baixa | Regla registrada a main; #747 oberta amb política, primitive i adaptadors candidats | Nou cobrament de deute residual, assumpció per escola, reemissió i callbacks tardans no resolts íntegrament |
| Confirmació de facturació abans de Redsys | Regla DEC-PAY-BILLING-CONFIRM documentada; #743 i #756 MERGED per CURS i GRUP | Proves fiscals/worker/hosting i gates d'activació separats; TALLER #753 és hardening, no confirmació completa; REGAL #761/#767 candidats oberts; PACK i altres variants per contrastar |
| UC-016a/b | #764 MERGED per pont canònic pur, imports exactes i coherència UC-074 | #234 oberta per gateway/execució, actor de replay i ownership del pas; no atribuir absència del pont |
| UC-111 | #762 MERGED per handler secretaria incondicionalment 503 | #390 oberta per writer/journal/preclaim/sender; desactivació no equival a transport SMTP operatiu |

**Discrepància concreta de contracte/codi:** `SharedReceiptVerifiedOwnerResolver::resolve` encara exigeix `PROVIDER_VERIFIED/ACCOUNTING_APPROVED`, `VERIFIED_BY` i `VERIFIED_AT`. La decisió actual rebutja afegir un aprovador nou per cada cobrament i exigeix l'origen real segons canal. Cal reconciliar el resolver; no inventar evidència ni retirar guards com a part d'aquest inventari. Font: [decisions UC-006](../../../documentacio/04-casos-us/UC-006/2026-10-12-decisions-conversa-pendent-revisio-documental.md) i [codi del resolver](../../../sif/src/Service/SharedReceiptVerifiedOwnerResolver.php).

**Precisió d'ordre encara divergent:** el procediment transversal conserva el paràgraf «no assumir ID_INSC numèric», mentre les decisions UC-006 i el codi d'ordre integrat concreten ID_INSC ascendent. Cal actualitzar-ne la vigència i el vincle de substitució en la revisió documental; no mantenir simultàniament els dos criteris com a contracte final.

**Bloquejos residuals de codi, diferenciats dels de validació:** la [revalidació integrada per #766](../../04-auditories/2026-10-12-revalidacio-bloquejos-residuals.md) registra discrepàncies d'actor i claim de pas a #234, guards/runner incomplets a #320 i discrepància preflight/índex compost a #759. També exigeix recuperació supervisada a #223 i wiring real a #271/#390. Són pendents concrets; no es resolen únicament executant proves ni es poden convertir en «manca de codi» dels lots ja incorporats. L'evidència PHP del document font és anterior i acotada; no s'ha reexecutat en aquesta reconciliació.

## Nomenclatura i omissions possibles

- UC-086 i UC-108 tenen títols diferents al snapshot del 04/10. La nova matriu usa el títol del catàleg mestre i conserva el títol antic al JSON; no es modifica l'arxiu històric.
- `UC-15N` apareix al seguiment històric d'UC-122, però no té entrada canònica. Aclarir/corregir la referència abans de convertir-la en variant.
- `UC-712` titula un procediment E2E i una eina; no figura al catàleg mestre. Reconciliar l'etiqueta amb els casos de proves/documents, sense sumar-la silenciosament a les 142 UC.
- `UC014I`, `UC017G` i `UC04A` són marcadors signats o àlies de diagrama; el parser no els converteix en casos nous. UC-130 només s'esmenta com a número no assignat.
- El registre de sol·licituds de drets personals continua pendent de delimitar; no queda demostrat íntegrament per UC-120/116/125.

## Completesa funcional encara pendent

La reconciliació de 185 targetes mare és un antecedent de títols, no una transcripció de tots els requisits i 36 elements de checklist. Els exports originals dels taulers i el JSONL complet del xat original no s'han localitzat en el repositori. Tampoc s'ha consultat el Trello viu ni verificat el runtime productiu dels menús, rutes, crons i Moodle. **No es pot afirmar «no falta cap funcionalitat»** amb aquestes fonts; sí que podem afirmar que cap dels 142 IDs declarats manca als catàlegs contrastats.

En cada UC: concretar decisions aplicables i superades; tancar el mapa pàgina/apartat/acció/variant; vincular consumidor real, dades, UML i prova; classificar cada font com a ORIGINAL, ACTUAL PRODUCCIÓ, DESENVOLUPAT o FINAL. Les validacions de negoci ajornades continuen pendents, no PASS. No canviar la numeració ni promocionar codi amb aquest inventari.

Prioritat de reconciliació: UC-001/002/003/004/005/006/012/013/014/015/016/020/023 i variants compartides, després documents/accessos/comunicacions i els casos acadèmics/portals. El detall funcional es reprèn al xat de cada UC segons el protocol existent.

## Reproducció

Des de l'arrel del repositori, amb Node i Git:

```text
node scripts/audit/reconcile-uc-catalog.cjs 5c9a822f812c1920b8d4e8e03aac16d19d013d76
```

Cal disposar dels objectes del tall, del snapshot del 04/10 i dels heads de les PR examinades. El generador comprova que les fonts de treball tenen el mateix blob que el tall abans de publicar resultats. Els snapshots GitHub són entrades datades, no es refresquen silenciosament. `node --check` i aquesta execució comproven el generador/inventari; no executen PHP/MySQL/E2E, no modifiquen dades, no activen flags i no despleguen.
