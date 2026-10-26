# UC-087/39 · Compleció dels defectes acadèmics WEB/PAY/SIF

> **SUPERADA PARCIALMENT PER [dossier40](40-revisio-i-integracio-main-2026-10-26.md):** revisió final i autorització expressa d’integració. El límit anterior «DRAFT/NO MAIN» es llegeix com a fotografia prèvia; estat/SHA efectiu a PR #1307. Natives, DDL, entorn, activació i desplegament segueixen ajornats.

26/10/2026. Mateixa [PR #1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307). Encàrrec «continua fins a acabar amb la implementació del cas», concretat abans del codi a [EXEC-UC087-COMPLETITUD-2026-10-26-03](../../../00-control/01-governanca/EXEC-UC087-COMPLETITUD-2026-10-26-03.md). S’apliquen les decisions existents: cinc documents acadèmics, cap verificació física ordinària, clau/locks/rebuts UC107 i receptor fiscal separat. IDOtro continua OFF.

Baseline publicat `c91fef506b725860b8b4028f873b96d4307f7851`. Main `46da43261aa29de0360ac4d99bf7830c6a7c5e6a` incorporat només a la branca amb `d0dec28b609b96c6238a5abbb82f17e1244ec92e`. Tall final de codi `0d2bd14f55ce41bb13cef3fee513f8c5d5fd2172`. Proves i autoritzacions de les UCs013/044/074/077/086 integrades al nou main no s’atribueixen a UC087.

## Defectes corregits

| Defecte demostrable | Comportament implementat |
| --- | --- |
| Replay USOC comparava també el participant amb canonicalNif, admetent AB-CD i ABCD com el mateix snapshot | Comparació exacta del número del PARTICIPANT; PAYER conserva la comparació fiscal. Mateix trim d’entrada, clau, INSERT i altres camps immutables |
| Consulta econòmica agrupava mateix DNI amb tipus/país coneguts contradictoris | Refusa l’agregació abans de consultar factures/crèdits. Compara anchor i totes les parelles conegudes, sense particionar identitats; no amplia ACL ni resposta |
| Nou canvi de curs USOC integrat copiava DNI però perdia tipus i emissor | INSERT…SELECT copia els dos valors originals atòmicament. Preflight d’esquema, comparació de destinació/replay i revalidació abans de tancar l’origen. Handoff SIF verifica i congela metadades en nous checkpoints |
| Rebuts UC107 podien acceptar un prefix si el cursor acabava prematurament | Num_rows validat, només files true sense errno, EOF null/errno0 i recompte exacte. Metadata USUARI també exigeix fila i EOF sense error |
| Renderer CURS obria connexió pròpia i fallava sense tancar-la; lectures d’edició no comprovades | Guarda matrícula i edició única amb bind/execute/buffer/fetch/EOF/errno. Excepcions mysqli controlades503; finally tanca recursos propis sense substituir la fallada original |
| Consulta acadèmica PAY rebutjava NIE Z i DNI formatat; acumulava listeners | Mateix validador acadèmic DNI/NIE X/Y/Z i comparació canònica només en selecció NIF/NIE. Altres documents mantenen puntuació/espais i caixa ASCII. Namespace de listeners: un per event, selector actual, valors/formulari intactes |
| GRUP comptava participant abans d’ACK, acceptava HTML200 i conservava estat local d’un grup descartat | Només OK exacte incorpora el participant. Rebuig422 conserva formulari; resultat incert obliga a consultar l’estat existent. Recompte del servidor per continuar i mostrar preus; reinici verificat neteja estat local |
| Reintent de consulta GRUP quedava desconnectat després de removeEvents | Botó de recuperació lligat abans del GET, guard d’una lectura en curs i reintent que no repeteix el POST d’alta |
| GRUP interpolava dades de participant/contacte directament a HTML | Escape de vista UTF-8/quotes/substitució a taules, atributs, dates i procedència. Dades guardades, fingerprints i protocol final d’enviament inalterats |

No s’ha canviat cap checksum, tarifa, preu, descompte, estat acadèmic, identitat Moodle, clau de matrícula o receptor per cobrament. En GRUP les mateixes regles de preu reben el recompte real de la sessió, en comptes de confiar en el recompte del navegador.

## Recuperació GRUP implementada

```mermaid
stateDiagram-v2
    [*] --> Formulari
    Formulari --> Enviant: POST participant + CSRF
    Enviant --> Formulari: rebuig 422
    Enviant --> Consulta: OK o resultat incert
    Consulta --> Recuperacio: lectura fallida o incompleta
    Recuperacio --> Consulta: Actualitza el grup
    Consulta --> GrupConfirmat: recompte autoritatiu vàlid
    GrupConfirmat --> Formulari: afegir un altre participant
    GrupConfirmat --> Resum: mínim vigent i dades vàlides
```

Diagrama del codi implementat, no prova de navegador real. En una fallada incerta es conserva el formulari i la capacitat original; no es repeteix automàticament l’alta ni la matrícula. El reintent consulta el grup de sessió. La confirmació acadèmica final continua separada del pagament i del receptor fiscal.

## Compatibilitat documental

Canvi de curs: esquema sense les dues columnes conserva el recorregut històric; esquema complet copia ambdues. Esquema parcial, classificació parcial o contradicció es rebutgen. `(NULL,NULL)` és història sense classificació, no una classificació inventada. Es valida la forma completa de metadata, SQLSTATE i tancament de cursor abans de la reserva nova. La còpia es revalida sota transacció; cap DDL executat.

Handoff nou: academic_document congela tipus/país. La comparació és estricta camp a camp i admet que MySQL reordeni les claus JSON. Un canvi coordinat de tipus/país als dos registres no substitueix un snapshot ja congelat. Checkpoints antics complets sense aquest camp conserven el seu replay; no es reescriu la història.

Lectura econòmica: només el camí DNI consulta les columnes opcionals; EMAIL_NAME conserva la seva semàntica. Les classificacions es retiren abans de retornar les files. Legacy íntegrament desconegut continua podent agrupar-se amb una sola parella coneguda: no es presenta aquesta compatibilitat com a identitat resolta. Els crèdits sense classificació pròpia i l’eventual separació d’identitats segueixen al front de domini corresponent/#1314.

PAY: la consulta de l’alumne és anterior i independent de la confirmació fiscal. Passaport/document estranger/altre acreditatiu continuen pel selector genèric existent; no es converteixen en NIF per la seva forma. Els dos bundles no alteren els valors enviats, imports, consentiments, CSRF o POST de pagament.

## Commits i fonts

| Commit exacte | Lot |
| --- | --- |
| 0f6c8dc5fad7cf9035e053be5a0b4371430e0827 | Replay USOC amb document exacte del participant |
| fc7b87647a3138cde3076cdf974036e04c455949 | Lectura econòmica sense classificacions conegudes contradictòries |
| 49af9b41b0c30317d8ff30b243175d3468d44a7c | Tipus/país en còpia i handoff de canvi de curs USOC |
| fe262a6aed6ae33f66e29044b9016dd692e89b45 | Rebuts/preflight complets i recursos del renderer |
| fdc01f3b7c193da2baa7aab72982552a695a1598 | Consulta acadèmica PAY i cicle de listeners |
| 0d2bd14f55ce41bb13cef3fee513f8c5d5fd2172 | GRUP: ACK, recompte, recuperació i sortida HTML |

Registres previs: `6d6ebba9189ba542aed11cc5683bf28e5173fb48` i `1ecba03b842b4b087b637ffa34e9d0254b175873`. [Manifest complet](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-manifest.json): **14 fitxers runtime + 17 de proves**, SHA256/blobs, baseline/main i contraparts original/codi-drive quan existeixen. Cap font històrica editada ni helper runtime nou fora del manifest.

## Proves executades i límits

[18 suites V8](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-aggregate-v8.json), [81 fonts exactes estables abans/després i al commit final](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-source-sha256.json). Callbacks/helpers reals amb dobles en memòria; PHP només fonts/models. El HEAD ha avançat per commits durant l’execució, sense cap canvi de bytes.

| Cobertura | Resultat executat |
| --- | --- |
| Les 13 suites anteriors (captura, ACK, replay, schema, col·lisions, PACK/GRUP, manifests) | PASS; manifest10 fonts/3 includes, sense paquet |
| Reads/recursos | 75, incloses 16 mutacions; binding original78 i cicle de rebut37 estructurals |
| PAY document/listeners | 384, amb 12 controls negatius; valors crus i handlers aliens preservats |
| GRUP staging/recuperació | 73, amb 6 controls negatius; una sola alta en la seqüència OK→GET503→reintent→resposta incompleta→reintent vàlid |
| Contracte existent de canal GRUP | PASS de fonts |
| Python replay USOC | 6 tests, 12 casos de model, 3 mutacions |
| Python classificació econòmica | 15 tests |
| Python canvi de curs | 10 tests, 34 predicates i 6 mutants |
| Revisions independents | Browser 22 controls/13 hashes; servidor 11 fonts; canvi de curs 10 controls/5 hashes, sense bloqueig restant |

Evidències de lot: [USOC](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-usoc-replay-source-model.json), [consulta econòmica](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-economic-classification-source-model.json), [canvi de curs](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-usoc-course-change-source-model.json), [lectures](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-reads-v8.json), [PAY](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-pay-lookup-v8.json), [GRUP](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-group-staging-v8.json). El control addicional d’errno en fila true s’identifica com a defensa d’un model de driver malformat; no s’afirma haver reproduït un defecte natiu mysqli.

**Preparat, NO executat:** fixtures PHP amb mètodes reals/dobles, renderitzat, lectures/fallades de driver, 73 comprovacions de lectura econòmica i 8 mètodes d’integració de canvi de curs. Les xifres de fixtures no són PASS. **NO EXECUTAT:** PHP/Node CLI, lints/proves natives, SQL/MySQL/concurrència, DDL, HTTP/navegador, SMTP, Redsys/AEAT/PDF, hosting, builder/paquet, FTP, desplegament o merge a main. CI no s’usa com a prova funcional.

[Preservació de main, fiscalitat i inventari](../../05-proves-i-evidencies/UC-087/2026-10-26-completion-root-preservation-source.json): es conserva el registre complet de main, totes les declaracions del manifest i els fitxers upstream fora dels solapaments revisats. El carregador USOC obsolet continua retirat; el camp administratiu documental conserva 30. Cap canvi de flags/secrets efectius.

## Criteri de tancament d’implementació i pendents separats

Els defectes acadèmics implementables identificats en aquesta passada queden corregits a la branca. La captura dels cinc tipus als cinc circuits, persistència, recuperació, confirmació acadèmica, PAY/CURS i guards SIF formen el recorregut implementat. El nucli fiscal anterior i UC013/044/074/077/086 ja són a main; els deltes d’UC087 encara no. **DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT només fonts-models-JS; NO VERIFICAT EN ENTORN / NO DESPLEGAT.**

**SUPERADA PARCIALMENT PER aquest dossier 39** la comparació USOC pendent del [38](38-tres-pendents-pack-grup-capacitat-sif-2026-10-26.md) i el contracte de còpia acadèmica quan s’aplica al nou adaptador UC013 integrat. La resta de contractes no s’elimina:

- **Decisions pendents:** #1314 OPEN, 0 comentaris, 24/10; identitat de mateix número amb tipus/país diferents. UC106/comptes no representables, col·lisions del username i vinculació Moodle no es redefineixen.
- **Fronts independents:** #1006/#856 de checkout/fiscalitat PACK/GRUP, receptor únic UC088, fraccions/factures prèvies; UC130 de context i consentiment comercial; perfil/edició personal i monòlit Intranet al front propietari, sense reactivar-ne escriptures. UC111/116 manté justificants específics i upload servidor; UC020/117 elegibilitat històrica i altres promocions, fora d’aquestes correccions. REGAL/BESCANVI/AMICS aparcats; TASTET continua UC108.
- **Només execució/verificació autoritzada:** runners natius i lints, concurrència, esquemes/grants/indexos/capacitat real, aplicació i comprovació de les migracions WEB/SIF preparades, sessions/orígens/cookies/303/caché/recuperació reals, SMTP controlat i barrera fiscal abans de Redsys/AEAT. Migració SIF 30 no aplicada: 21–30 es rebutgen sobre esquema 20 abans d’operació nova.
- **Activació fiscal:** IDOtro OFF fins a validació expressa. Cap validesa acadèmica autoritza cobrar sense factura emetible.

Heads propietaris reconsultats sense canvis: #1006 `216f17599a2671ea12de5660270723475bafe95d`, #856 `724f0f3c309756a14766cc084fdffc1be5190ce6`, #1096 `bb888f1ad602427516e4ec8df9f362eab66903e2`, #976 `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`. No s’absorbeixen branques ni es dupliquen protocols fiscals.

**PR preparada per a revisió tècnica del codi, DRAFT. UC087 global parcial / NO-GO d’activació**, condicionada a decisions/fronts/proves pendents. El tancament d’aquest lot no s’equipara a integració, desplegament ni verificació física de documents.
