> **SUPERADA PARCIALMENT PER [2026-10-27-reconciliacio-main159.md](2026-10-27-reconciliacio-main159.md)** la composició vigent i l'atribució de proves al main actual. Es conserva aquest tall com a història; no acredita main159 ni desplegament.

# UC-005 — reconciliació amb el circuit comú integrat, 26/10/2026

**Circuit comú UC074 integrat a main; deltes UC005 implementats i provats localment en les PR propietàries. Sense merge d'aquest lot, desplegament o validació d'entorn.** Aquest tall substitueix les conclusions incompatibles dels talls anteriors; no certifica tota la UC ni els processos d'origen externs.

## Fonts i regla vigent

Main revisat: `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`. Abans de modificar s'han contrastat AGENTS, registre/protocol, decisions fiscals del 10/10 i DEC-SIF-2026-10-12, dossiers UC005/074 i PR relacionades. Fonts de branca fixades:

| Front | SHA anterior a aquest increment | Estat observat |
|---|---|---|
| #880 imports, línies, identificació i data original | b3ad8d3b3ca2a1f13737737a92035287fd67de3a | PR oberta; preservada |
| #1296 productor/context/snapshot UC074 | a00494e5add99ebae0158dedba7fb972e7f64c55 | PR oberta; increment al mateix front |
| #1322 executor/documentació UC005 | 32049638cd624583915a71ccf1d0ff97a13d855c | PR oberta; increment al mateix front |
| #1333 consumidor compartit UC005/076 | 3eb803f4afe9c1358d36ea2b6d21f5762ed3db10 | PR oberta; es conserva tot el delta UC076 i s'hi reconcilia UC074 |
| #1313 productor sense efecte fiscal | 7039d528ede10dc7e7fee99a364fef8d7d8ed7d2 | PR oberta; aportacions seleccionades ja integrades al circuit comú |

El circuit comú, origen d'implementació `534d61271c0cab6cfb70948c55cb67ed169fab20`, ja és a main. Les decisions [DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02](https://github.com/orgmeriemprismacat-del/verifactu/blob/46da43261aa29de0360ac4d99bf7830c6a7c5e6a/00-control/01-governanca/DEC-UC074-IMPLEMENTACIO-CIRCUIT-2026-10-26-02.md) i [DEC-UC074-FUSIO-2026-10-26-03](https://github.com/orgmeriemprismacat-del/verifactu/blob/46da43261aa29de0360ac4d99bf7830c6a7c5e6a/00-control/01-governanca/DEC-UC074-FUSIO-2026-10-26-03.md) acrediten aquesta integració concreta; no autoritzen fusionar les quatre PR d'aquesta auditoria.

**SUPERADA PARCIALMENT PER aquest tall** la lectura dels dossiers previs segons la qual la matriu jurídica automàtica absent impedeix qualsevol recorregut general de rectificació: main ja admet revisió manual explícita amb fets, justificació jurídica i tipus/mode R1/R3/R4 I/S validats al servidor. No s'ha aprovat cap deducció automàtica causa→R. Fonts o polítiques insuficients continuen en REVIEW_REQUIRED. Es conserva l'històric de [l'executor](2026-10-26-executor-rectificacio-complet.md) i [l'auditoria](2026-10-26-auditoria-consolidacio.md); els seus SHA i resultats són talls anteriors.

## Recorregut comprovat

1. `intranet/factura-tractament.php` autoritza la consulta. El bootstrap del circuit comú usa el flag existent `SIF_UC074_WORKFLOW_UI_ENABLED`, ACL actualitzada, CSRF de propòsit i transport fix. No s'ha canviat cap flag efectiu. La pàgina conserva l'entrada UC076, el seu CSRF i CSP `form-action 'self'` del propietari.
2. `invoice-treatment-review.js` conserva consulta, estat, context, família i documents. Emet els esdeveniments canònics de càrrega, neteja i descart. Si el bootstrap UC074 és vàlid, `invoice-fiscal-case.js` governa un únic formulari; si no està disponible, es conserva el consumidor UC005 anterior, inclosa la represa d'una aprovació ja existent amb permís UC005 separat d'aprovar UC074.
3. La ruta comuna `ajax/alumnes/sifCasFiscal.php` → `/api/factures/classify-correction.php`, actions `propose_case`, `confirm_case`, `case_status`, continua sent la de main. No s'ha duplicat ni modificat l'endpoint del front #1313. `FiscalCorrectionCaseSource` obté la factura/registre reals, i `FiscalCorrectionClassifier::proposeRectification` valida el payload i congela els fingerprints sense escriure una aprovació.
4. `FiscalCorrectionCaseRepository` conserva proposta i canvis d'estat a `sif_audit_event` existent. La confirmació humana revalida permís, font, política, payload i cas sota els locks existents. `FiscalCorrectionCaseExecutor` usa l'aprovació canònica, el resolver estricte, preview i confirm UC005.
5. `RectificationCommandService` → `ManualRectificationService` → `InvoiceService` → snapshot, mapper i `RecordFactory`. Factura R, registre, seqüència/cadena, vincle amb l'original, cua fiscal i audit formen el graf transaccional existent. S'usa el job PDF canònic retornat per l'emissor; no es reencolen PDF/XML/QR des del command. Es preserven les línies mixtes i la data d'operació immutable del front #880.
6. Pèrdua de resposta de confirmació: cas incert, controls bloquejats i recuperació del mateix identificador per status. La pàgina impedeix neteja/canvi de circuit i avisa en sortir mentre no s'ha recuperat el resultat; l'entrada UC076 respecta el mateix guard. Un resultat terminal recuperat permet continuar sense reenviar una emissió.

El segon recorregut UC005 (`sifTractamentFacturaAccio.php` → `rectify.php`) manté proposta específica, aprovació, context aprovat, preview/confirm i recuperació correlacionada de l'event seleccionat. Cap event, import, JSON fiscal o fingerprint executable es tria des del navegador d'aquest consumidor. El circuit comú sí que permet introduir una revisió manual explícita segons la decisió vigent; SIF en valida l'evidència i la política abans de proposar-la.

Errors: import float rebutjat amb 422 abans d'aprovar; font/política canviada o evidència absent rebutja execució amb 409; proposta caducada exigeix revisió nova; resposta tardana d'una altra factura es descarta. El replay fiscal conserva UUID i job PDF. Una fallada d'audit terminal provoca la petició de rollback del graf complet; la fixture de SQL restaura les seves dades, sense acreditar la durabilitat d'un MySQL real.

Documents/AEAT són els consumidors canònics de cua existents. Aquest increment no acredita generació final del PDF, lectura òptica QR o remissió AEAT. Una R no ordena cap devolució bancària. La comunicació UC079 i les accions acadèmiques corresponen al procés d'origen; no s'ha inventat un correu o una baixa implícita.

## Defectes reproduïts i consolidació

| Fitxer / propietari | Regressió de la candidata anterior respecte de main | Adaptació preservada |
|---|---|---|
| `FiscalCorrectionClassifier.php` / #1296 | faltava `proposeRectification`; trencava la proposta i executor comuns | mètode canònic integrat, normalització estricta compartida i productors/context previs preservats |
| `FiscalCorrectionApprovalService.php` / #1296 | perdia `expectedSourceFingerprint` i comparació de classificació independent de l'ordre de claus | revalidació sota lock i replay equivalents, amb snapshot executable i preflight complets |
| `InvoiceQueryService.php` / #1296 | perdia la projecció tipada NO_FISCAL_EFFECT | base de main actual amb normalització/línies/description del propietari |
| `rectify.php` / #1296 | risc d'eliminar arguments/guards nous de main | base de main amb actions propietàries i límit 1 MiB preservats |
| `FiscalCorrectionCaseSource.php` / #1296 | cast del TOTAL natiu a string amagava un float inexacte | conservar tipus original perquè el normalitzador el rebutgi |
| `RectificationCommandService.php` / #1322 | coerció d'array a string en validar evidència malformada | `is_string` estricte, preservant evidència requerida abans de preview i PDF únic |
| pàgina i `invoice-treatment-review.js` / #1333 | perdien bootstrap i hooks del consumidor comú integrat | reconciliats sobre el head UC076 exacte, sense formularis competidors |
| `invoice-fiscal-case.js` / #1333 | navegació possible amb execució encara incerta | contracte `canLeave`, guard de sortida i recuperació conservadora de cas desat |

Classificació: els fitxers de la taula i dos runners UC074 són **adaptats**, al mateix destí canònic i PR propietària. El CSS del consumidor és **ja consolidat** a main i es preserva byte a byte. `InvoiceService`, `TransactionRunner` i les altres dependències verificades són **ja consolidades**; s'han usat les versions actuals, sense recular-les. El formulari específic és **substituït com a controlador actiu només quan el circuit comú està disponible**; es conserva la represa/fallback anterior. Els deltes oberts continuen **pendents d'integració**, no de promoció des de Drive.

El contrast per rutes homòlogues/noms a `codi-drive/` i `original/` no troba aquests components nous de circuit. Les dependències i writers històrics ja estan classificats a l'inventari anterior; no hi ha promoció nova des dels orígens. Diferir d'un origen no es tracta com un defecte. Cap escriptura a `original/`/`codi-drive/`, secret, writer fiscal antic o via retirada restaurats.

## Proves i límits de l'evidència

[Logs, resultats, manifest de fonts executades i deltes](../../05-proves-i-evidencies/UC-005/2026-10-26-main46/README.md).

**PASS — 18 suites locals, 0 FAIL finals. No sumar els seus casos com a tests únics.**

| Tipus | Runner / comprovació | Resultat |
|---|---|---|
| Serveis + SQL modelat | proposta comuna / executor comú / lector tipat / aprovació real i snapshot | 37 / 39 / 26 / 13 PASS |
| Serveis + SQL modelat | estat durable comú / productor destinatari / snapshot executable / context aprovat | 48 / 22 / 26 / 38 PASS |
| Serveis i emissor reals + SQL en memòria | confirm UC005 R1/R3/R4 I/S, mixt, replay, drift, error terminal | 183 PASS |
| Navegador real, HTTP sintètic | comú amb asset UC005 / lectura / UC005 DOM / UC005 Chromium | 16 grups / 40 / 27 / 20 PASS |
| HTTP PHP/HMAC real en loopback, sessió i SIF de fixture | circuit comú / UC005 / lectura | 76 / 64 / 65 PASS |
| Contractes PHP locals | orquestrador UC005 / consumidor comú | 35 / 62 PASS |
| Revisió estàtica | 9 PHP lint, 3 JS syntax i diff-check | PASS |

Contraproves sobre candidates prèvies: proposta comuna 31 PASS/5 FAIL, executor 35/4, lector tipat 23/3; navegador comú falla perquè la proposta resta desactivada. No s'atribueix la fixture incompleta d'aprovació de main a un defecte de runtime: s'ha completat amb data/adreça/AEAT sintètics coherents per passar el preflight més estricte, i s'han mantingut les comprovacions de privacitat, immutabilitat i hashes. S'hi afegeixen font revisada divergent i replay amb ordre de claus equivalent.

78 PHP runtime SIF carregats: 72 coincideixen byte a byte amb main46; 6 són els deltes explícits dels propietaris #880/#1296/#1322. Es fixen també fixtures i runners. La composició local és selectiva, **no és un merge complet ni un paquet de release**. Les PR poden continuar mostrant conflictes amb main; cal reconciliar la integració autoritzada preservant aquests blobs i els canvis d'altres fronts.

**NO EXECUTAT / AJORNAT:** MySQL real, concurrència/locks/constraints/durabilitat/crash; HTTP SIF amb BD real, hosting/login/ACL/sessió i HMAC/TLS entre servidors; PDF final/QR, AEAT, SMTP i banc. No s'ha executat `TestDatabase::fresh` perquè migra/trunca. CI remota s'acredita separadament després de publicar; els PASS anteriors són locals.

## Què resta per declarar implementada i validada la variant

El codi de les sortides suportades té recorregut executor i consumidor implementats en els fronts publicats; aquest lliurament resol compatibilitat real amb el main nou. Falta integrar les PR propietàries amb autorització expressa i resoldre els conflictes de composició finals. No es crea un front paral·lel ni es dona per integrat aquest codi.

Les causes/fonts sense productor autoritatiu continuen en revisió. La classificació automàtica general, nova factura UC004 i actuacions dels processos d'origen no s'han certificat com a part d'UC005. L'evidència manual autoritzada ja permet el recorregut R suportat; cap nou assessorament fiscal s'ha substituït amb heurístiques.

Després de publicar/pujar el codi per la responsable: comprovar configuració d'entorn i URL/HMAC fixes, política/versionat, rols/scopes/ACL/pins i esquema existent; usar factures i classificacions sintètiques coherents, amb línies mixtes si escau; executar els tests d'entorn ajornats. Previews anteriors poden requerir regeneració; cap backfill fiscal, nova referència per esquivar idempotència, activació, migració o desplegament autoritzats en aquest lot.

## Verificació final — preservar aprovacions anteriors amb el comú actiu

S'afegeix una selecció explícita del consumidor de rectificacions ja aprovades, també quan el bootstrap comú és vàlid. La pantalla substitueix el formulari actiu i permet tornar al circuit comú, sense crear un cas nou ni transmetre identificadors fiscals des del navegador. La selecció, neteja i navegació es bloquegen davant d'un resultat incert de qualsevol dels dos consumidors. Es preserva la recuperació per status. Chromium exerceix context → load_approved amb el comú habilitat i comprova que no s'envia propose_case ni una emissió; després torna al formulari comú. 16 grups PASS, lectura40/UC00520/HTTP76/lectura65 PASS en la nova passada; la resta de suites no afectades conserva el resultat anterior.

La verificació de la primera publicació (commits e5992523ef683db85e42c3a3536e7f810aca0bca / c2d025fcf390ccf6e401536eb2d1de238fc95fbf / 7c96e7460e8267158170ada2f8068584c00403a9) acredita60/60 blobs coincidents, preservada a published-verification.json. Aquest addendum actualitza les fonts de canal i les seves evidències; els commits contenidors finals fixen els blobs nous.
