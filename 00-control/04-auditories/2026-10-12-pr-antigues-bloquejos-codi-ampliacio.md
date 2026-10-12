# PR antigues: ampliació dels bloquejos de codi — 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «revisa les prs antigues i els bloquejos de codi».
Baseline main 5c9a822f812c1920b8d4e8e03aac16d19d013d76. Inventari: 26 PR obertes retornades pel connector.
Lectura dirigida de camins crítics en 18 candidates, incloses les sis de la passada prèvia; NO és auditoria exhaustiva de tots els fitxers de les 26.
Les vuit restants només tenen metadades/inventari en aquesta passada. Cap tancament per antiguitat ni merge funcional.

## Nous bloquejos confirmats
| ID / PR | Evidència | Impacte abans de fusió | Reparació necessària |
| --- | --- | --- | --- |
| OLD331-A / #331 | Constructor AEAT real accepta HTTPS extern, host PROD amb SIF_ENV=development, path diferent del signat i clau sintètica d'un byte | Una configuració errònia pot preparar peticions signades fora de la frontera d'entorn; no hi ha host/path/key guard suficient | Host exacte segons entorn, path signat exacte, URL sense components indeguts i secret fort |
| OLD474-A / #474 | MigrationRunner no conserva controls de tipus/FK/índexs ni preferència del baseline setembre per reconciliation_run/item | Regressió dels checks de conciliació actuals, com a #320 | Guard UC011 com a delta sobre runner actual, preservant controls de main |
| OLD501-A / #501 | InvoiceService no conté settleSharedConfirmedReceipt i issueCourseInstallmentInvoice; worker bridge actual crida settleSharedConfirmedReceipt | Substitució del servei trencaria el camí compartit PACK/GRUP quan s'activa | Portar el delta fiscal preservant tots els mètodes actuals i integració de PDF |
| OLD645-A / #645 | InvoiceReadRepository no conté latestPdfStatus ni findReconciliationPayments; InvoiceQueryService actual crida latestPdfStatus | Error de mètode absent en consultes actuals si se substitueix el repo | Reconciliar paginació/família fiscal com a delta, conservar mètodes vigents |
| OLD637-A / #637 | Handler reconcilia SIF al replay només amb TIPUS_DESC=4; memòria no conté actor | Denegació amb TIPUS_DESC=0/1 i VALID_DESC=2 pot retornar ALREADY_APPLIED sense conciliar el requestId SIF | Vincle d'actor i reconciliació de requestId prèvia a classificació legacy, coordinada amb #759 |

## Reproduccions executades
PHP 8.3.6 CLI, fonts exactes de GitHub:
- #331: constructor instanciat sense fer request/network. Amb SIF_ENV=development: outside.example/api/aeat/operations.php, pay.prisma.cat/api/aeat/operations.php i pay-dev.prisma.cat/api/wrong.php són acceptades; secret literal sintètic x. Sintaxi client PASS. No s'han enviat credencials ni dades.
- #501/#645: fonts carregades i class_exists comprovat; method_exists retorna ABSENT pels quatre mètodes citats. Consumidors main contrastats separadament. No s'ha executat facturació/consulta real.
- #474/#637: control de flux/contractes estàtic, no PHP HTTP/MySQL ni prova d'explotació.

No confondre una reproducció d'un defecte amb suite PASS o desplegament.

## Consumidors main acreditats
SharedReceiptWorkerBridge::settle crida InvoiceService::settleSharedConfirmedReceipt; RedsysPackInvoiceService i RedsysGroupInvoiceService invoquen SharedReceiptWorkerBridge quan SharedReceiptRuntimePolicy està habilitada.
InvoiceQueryService inclou pdf_status mitjançant InvoiceReadRepository::latestPdfStatus.
Perdre aquests mètodes és regressió de contracte, no dependència hipotètica.
Fonts:
- SharedReceiptWorkerBridge: 5508aafa6fde4a0c60acc7fcf373063046cb0756
- InvoiceQueryService: aff75c383f55279b1cbff0426cb4ba01d0ad1550
- RedsysPackInvoiceService: 6ceea33de36646c969f1a09040db5918dbdc045f
- RedsysGroupInvoiceService: c99c9bb2566a5e757da4b8555b49115fcd3908ed

## Bloquejos anteriors que continuen
- #234: replay sense actor i IN_PROGRESS sense titularitat; reproduïts a la passada anterior. API confirm encara absent, baixa només WAITING_EXTERNAL.
- #320: runner perdria controls TPV; DDL 000011 no atòmic i writers quiesced pendents.
- #759: índex compost pot donar fals already_indexed al preflight; repo és més estricte; replays REQUESTED preexistents pendents de reconciliació.
- #223: marca FISCAL_EXECUTING i lock ja existents; recuperació supervisada/checkpoints i locks amb altres canals pendents.
- #271: helpers GP2 ja main; productors/consumidors, URLs, privadesa, TTL/cutoff i reemissió pendents.
- #390: handler 503 ja main, guard candidat de destinatari existent; manca writer/journal/sender connectats.

Veure [revalidació anterior](2026-10-12-revalidacio-bloquejos-residuals.md). La falta de PHP/CI no és l'únic bloqueig.

## Candidates amb lectura dirigida però sense defecte addicional acreditat
| PR | Abast llegit | Límit de conclusió |
| --- | --- | --- |
| #393 | Guard de saldo i invariant de replay de reclamacions | Imports/família fiscal/replay complet i shared services requereixen contrast més ampli; no es declara error nou |
| #475 | Handler de canvi amb locks/UUID de recuperació | No s'executa legacy/SIF ni es declara circuit complet |
| #541 | FiscalQueueProcessor | SHA diferent no prova regressió per si sol; no es substitueix el worker en bloc |
| #543 | AJAX de pagament i PaymentService | Endpoint requereix dependències de sessió/client; no s'acredita overlay complet, ni regressió només pel SHA |
| #608 | Coordinador de baixa USOC | Ja hi ha checkpoints duradors i interrupció; no afirmar que falten. Reconciliació integral/dues connexions/fiscalitat pendents |
| #609 | Bootstrap sync SIF→INTRA | DEV/DB/host/path/actor protegits al bootstrap llegit; no s'acrediten runtime, destinatari o sistema complet |
| #703 | Client documental | Redirects cURL/streams explícitament desactivats; no repetir aquella troballa. Dependències, permisos i PDF/QR reals pendents |

## Inventari de continuació (no certificació de totes les fonts)
| PR | Cap comprovat | Profunditat d'aquesta passada |
| --- | --- | --- |
| #223 | 749c1789aad748f538d1272572474075b14bb489 | Lectura dirigida / continuació prèvia |
| #234 | 1ca494262ccbde03eaeecc080ea84a8ed029a4c6 | Lectura dirigida / continuació prèvia |
| #271 | 9844c88b40909f9b4ae64872cf2a97f93e8a5461 | Lectura dirigida / continuació prèvia |
| #320 | 4fe00f3d81189c988c98003b0e4e0337d3e6744f | Lectura dirigida / continuació prèvia |
| #331 | 54ba3da57081a81c7f50831fe17299bb34a7af71 | Lectura dirigida / continuació prèvia |
| #390 | ed88cd6f8c296cfd79bcb0a7556479506cc09f17 | Lectura dirigida / continuació prèvia |
| #393 | 1a30673c76bed3bdcb316fbb3a8d2e83ea020695 | Lectura dirigida / continuació prèvia |
| #474 | 3a3dcd508f02f952a2ca92052f58cf0362314500 | Lectura dirigida / continuació prèvia |
| #475 | 572eb2fb363bcf72d7aed80b8d0fe279916b9319 | Lectura dirigida / continuació prèvia |
| #501 | a2cca79b49782d47d288df00a09081ec6f7e8eca | Lectura dirigida / continuació prèvia |
| #541 | ab2ad45567ae7fb5b407155b282ed5d5934d7547 | Lectura dirigida / continuació prèvia |
| #543 | dbb82b4307e5077e259b3ad7c987e88fb8c19556 | Lectura dirigida / continuació prèvia |
| #558 | 8d3989812bf41195af9913e30418d298c3df63b7 | Només inventari; no auditada a fons aquí |
| #597 | 459d7654124badbf4ca60e5d6627fca5b9541dff | Només inventari; no auditada a fons aquí |
| #608 | ded58f3bbcb0baf24f9054ad119d509637118b18 | Lectura dirigida / continuació prèvia |
| #609 | a032f942cc0b4ec0b25f30654967387f014fe0d5 | Lectura dirigida / continuació prèvia |
| #637 | fb4f63a33bf366e28db1dfd66dce0200f130d930 | Lectura dirigida / continuació prèvia |
| #645 | b20934ea8c7383fbf99fda603e14356587f110ce | Lectura dirigida / continuació prèvia |
| #696 | f32445b29fe78e9ed00c9f27840f0f6dab68f647 | Només inventari; no auditada a fons aquí |
| #697 | 521b6e9063f7e713372f1d67a69bc5d64f44e378 | Només inventari; no auditada a fons aquí |
| #703 | 7bf4e096dcd8e99e8df2b5f28ef51a629ed5efd1 | Lectura dirigida / continuació prèvia |
| #747 | d03f7e7e2bbaf7e701e17764b5eb2c9f0a0d58aa | Només inventari; no auditada a fons aquí |
| #753 | d2b6639e27238b7ae4e2a65aed380af8c664f601 | Només inventari; no auditada a fons aquí |
| #759 | 2a0e9457f851786cfd0c17afe8ec7e48b330f24e | Lectura dirigida / continuació prèvia |
| #761 | 8d7d87eb469b85c5cbd5eaa6c51baa09522d128c | Només inventari; no auditada a fons aquí |
| #767 | 8bc7794626f934158b5348af373a58e3371803b0 | Només inventari; no auditada a fons aquí |

Les PR #558/#597/#696/#697/#747/#753/#761/#767 només inventariades aquí. No s'interromp el seu treball corrent ni se'n dedueix redundància. Les dues REGAL (#761/#767) requereixen contrast de contingut/ascendència separat abans de qualsevol tancament.

## Procedència
Manifest [JSON](2026-10-12-pr-antigues-bloquejos-codi-ampliacio.json) amb els heads i blobs llegits.
Cap regla fiscal canviada o revalidada jurídicament. Cap SMTP, AEAT, Redsys, BD, FTPS ni hosting executats.
Cinc PR anotades (#331/#474/#501/#637/#645); bloquejos encara no corregits.
