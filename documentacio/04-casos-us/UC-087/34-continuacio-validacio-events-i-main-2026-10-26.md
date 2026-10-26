# UC-087/34 · Continuació: validació, events i recuperació

> **Estat posterior:** [dossier36](36-recuperacio-v2-i-lectures-completes-2026-10-26.md) fixa les correccions de recuperació/lectura i la rectificació de num_rows(). Aquesta fotografia conserva els resultats del seu tall.

> **RECTIFICACIÓ 26/10/2026:** mysqli_stmt admet tant la propietat num_rows com el mètode num_rows(). La qualificació anterior del mètode com a defecte era incorrecta. El canvi de sintaxi no és una correcció funcional; sí que es manté la del doble tancament. El test rectificat accepta ambdues formes i rebutja l'absència de la comprovació de files. [Font oficial i evidència](../../05-proves-i-evidencies/UC-087/2026-10-26-mysqli-api-correction.json). Els 716 del tall anterior són històrics; la suite rectificada passa717.

26/10/2026. Mateixa PR [#1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307), sense implementació paral·lela.

| Referència exacta | SHA |
| --- | --- |
| Baseline d'aquest torn | 575f20227d06c35308c08a8db44a8fa2ef32020f |
| Main reconsultat | c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45 |
| Incorporació de main a la branca UC087 | 0535247e631076138a50cf99b12d5fb47bb18ccc |
| Correccions de codi | b4d94aeed07d63003df6f1106b9bb6a9a27aa933 |

Continuen vigents DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01, DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01 i DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02. Aquest lot aplica les decisions existents; no n'aprova una de nova. L'ajornament exprés de proves natives/d'entorn també continua.

## Defectes corregits

| Defecte reproduït o acreditat per font | Comportament implementat |
| --- | --- |
| JavaScript convertia caràcters Unicode com ſ en S i ı en I; podia acceptar un DNI o país diferent del declarat, mentre PHP utilitza strtoupper | Majúscules només ASCII als cinc validadors i als països emissors; staging GRUP coherent. Minúscules ASCII vàlides es conserven admeses |
| Cada canvi de tipus documental afegia listeners delegats sense retirar els anteriors | Els quatre formularis individuals substitueixen només els listeners del seu namespace. Vuit canvis del cas reproduït passen de vuit validacions a una; a CURS, de vuit consultes de preu a una |
| El lector d'historial passa de num_rows() a la propietat num_rows | **Rectificat:** ambdues formes són API vàlides. És un canvi de sintaxi; no prova un defecte ni canvia l'elegibilitat |
| Un resultat d'historial existent tancava el segon statement dues vegades | Cada statement es tanca una vegada en el seu camí. No s'ha executat mysqli |
| Els errors 422/503 acabaven en un missatge genèric sense indicar recuperació | Missatges locals sobre les dades declarades i conservació de la pestanya. Un 503 no afirma que la matrícula no s'hagi registrat |
| PACK eliminava REQUEST_ID en un 422 i mostrava responseText cru per a errors 4xx | La fallada conserva la capacitat original; 422/503/409 utilitzen missatges fixos i els altres errors mantenen el fallback. Cap reenviament automàtic ni reflexió directa del cos servidor en aquest callback |

Cinc versions de caché actualitzades: quatre carregadors amb pay-8-uc087-document-events i GRUP amb uc087-ascii-group-20261026. Els success paths, el POST cru dels reintents, els fingerprints i les confirmacions existents es conserven.

El canvi de normalització és només de majúscules. **Els separadors i el trim històrics PHP/JS no s'han canviat.** No s'afirma equivalència de bytes per a tots els espais Unicode; cal contrast natiu de la versió PHP/PCRE efectiva. Les proves PHP preparades no inclouen expectatives negatives de whitespace que no s'hagin demostrat.

## Preservació del nou main

Main ha avançat amb les integracions selectives UC130 #1315/#1320 i l'ajornament UC115. S'ha fet un merge normal de main a aquesta branca, sense conflictes i sense escriure a main.

Les [51 comprovacions de font](../../05-proves-i-evidencies/UC-087/2026-10-26-upstream-preservation-static.json) comproven:
- Cinc helpers acadèmics exactament una vegada i totes les entrades noves del manifest conservades.
- El format del pagador UC087 i la comparació canònica de claus JSON de main conviuen a CourseBillingConfirmationPolicy.
- Imports literals fiscals preservats.
- Els vuit renderers/scripts UC115 continuen idèntics a main i sense restaurar l'endpoint orfe.
- Guards UC130 inactius i idèntics a main; cap activació de flag.

Les autoritzacions d'altres UCs per a proves o merges tenen el seu abast propi; no s'han emprat com a permís per executar les proves UC087 ajornades.

## Proves realment executades

[Evidència conjunta amb 48 fonts exactes](../../05-proves-i-evidencies/UC-087/2026-10-26-aggregate-v8.json):

| Execució | Resultat | Límit |
| --- | --- | --- |
| Validadors individuals, funcions JS exactes | 184/184 | V8 aïllat, quatre bundles inclòs TALLER |
| Validador GRUP | 28/28 | V8 aïllat; cinc scripts complets només parsejats |
| Consultes/preus/payload cru/USOC/ack auxiliar | 203/203 | Callbacks i DOM/AJAX en memòria, sense navegador |
| Canvi de tipus i fallades d'enviament | 716/716 | Funcions/callbacks reals amb dobles; guard PHP de font i dues mutacions rebutjades |
| Contracte TALLER | 54/54 | Fonts i JS aïllat |
| Contracte fiscal postmerge | 20/20 | Fonts, no execució PHP/factura |
| Manifest estricte | 9 fonts / 3 includes | Sense construir paquet |
| Preservació upstream | 51/51 | Python textual i hashes |
| Contracte de capacitat SIF | 19/19 | Inspecció textual/exemple, cap SQL |

Deu observacions del baseline de case folding s'han reproduït amb funcions exactes i ara es rebutgen. També s'han reproduït l'acumulació de listeners i la reflexió/eliminació de REQUEST_ID en les fallades de PACK. [Evidència de majúscules](../../05-proves-i-evidencies/UC-087/2026-10-26-ascii-validation-v8.json) · [events, historial i fallades](../../05-proves-i-evidencies/UC-087/2026-10-26-events-history-failures-v8.json).

La infraestructura de la primera passada conjunta interpretava malament un argument booleà de parse-only; s'ha corregit l'adaptador i s'han reexecutat les set suites sobre el tall final. No era una fallada de producte ni s'ha utilitzat com a PASS.

**Preparat, no executat:** runner Node del cicle d'events/fallades i fixture PHP ampliada amb cinc negatives de Unicode. **NO EXECUTAT:** PHP/Node CLI, lints natius, MySQL/concurrència/DDL, navegador/HTTP, SMTP, Redsys/AEAT/PDF, hosting, builder/paquet, FTP o desplegament. La CI remota no s'utilitza com a prova funcional.

## Nou pendent real de capacitat SIF

[Contracte complet de l'owner](35-contracte-document-academic-sif-i-owners-2026-10-26.md) · [19 comprovacions i 15 hashes](../../05-proves-i-evidencies/UC-087/2026-10-26-sif-participant-width-static.json).

Els stagers CURS/USOC/Alumne PrisMa persisteixen el document acadèmic a commercial_operation_party.NIF_CIF, encara VARCHAR(20). El passaport FR ABCDEFGHIJKLMNOPQRSTUVWXY12345 té 30 caràcters i USUARI històric 12345; pot tenir un receptor fiscal independent amb NIF vàlid. Per tant la limitació comercial de 20 no queda resolta pels guards acadèmics o pel bloqueig IDOtro.

Això és **implementació pendent als fronts propietaris**, no una mera prova després del desplegament. No es trunca, substitueix per NULL ni afluixa el límit fiscal per esquivar-la. #1096 (CURS, bb888f1ad602427516e4ec8df9f362eab66903e2) i #976 (USOC, cc78ab8038091a57aabd55bfd0ee62a2570aa3f6) reconsultades OPEN. La nova lectura UC130 tampoc transporta tipus/país acadèmics; queda contracte de l'owner. Cap stager, DDL o política fiscal modificats en aquest lot.

## Què falta realment i estat final

| Estat | Resultat |
| --- | --- |
| Documentat | Sí, amb hashes i contraparts |
| Implementat en branca | Sí: els cinc circuits acadèmics i correccions de 30/33/34 |
| Integrat a main | La UC087 de #1307, no. Les novetats UC130/UC115 ja hi eren i s'han importat |
| Provat | Fonts i JS V8 aïllat; abast delimitat a la taula |
| Verificat en entorn | No |
| Desplegat | No |

**Pendent d'implementar o decidir:** capacitat comercial SIF/owners; identitat Moodle i documents no representables UC106; #1314 per mateix número amb tipus/país diferents; fiscalitat PACK/GRUP #1006/#856; protocol servidor del justificant específic UC111; canvis administratius DNI+tipus+país d'Intranet/UC006; propagació acadèmica UC130. IDOtro continua OFF i PENDENT VALIDACIÓ FISCAL. REGAL/BESCANVI/AMICS romanen aparcats; UC108 conserva estructura pròpia.

**Pendent de proves abans de desplegar:** runners natius preparats i casos MySQL sintètics de rang, transaccions, locks, col·lisions, replays, snapshots i error d'esquema, quan s'autoritzi executar-los.

**Pendent exclusivament després de publicació/migració autoritzada:** layout/grants/indexos efectius, publicació de tots els helpers i caché, cookies/sessions WEB↔PAY, recuperacions reals, SMTP controlat, receptor/pagador diferents, fraccions/factures prèvies i bloqueig abans de Redsys/AEAT. Cap resultat aïllat d'aquest dossier substitueix aquestes verificacions.

PR #1307 **DRAFT, preparada per a revisió tècnica del delta**. No és GO de la UC completa ni autorització de merge a main o desplegament. [Manifest exacte del torn](../../05-proves-i-evidencies/UC-087/2026-10-26-continuation-manifest.json). El commit documental posterior no anticipa el seu propi SHA.
