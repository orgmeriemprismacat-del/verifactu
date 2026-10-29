# UC-001 · Retirada efectiva dels mètodes fiscals antics
**Continuació dels dossiers [40](40-reauditoria-main-2026-10-16.md) i [41](41-lector-documents-historics-2026-10-16.md).**
Main revisat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; pare d'aquest increment a #999: `f3f1714b3242bfad3b7384727fcafd40ba447e31`.
Estat: **IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT / NO DESPLEGAT**. Cap merge.

## Defecte i correcció
Els dos AJAX canònics d'editar/anul·lar ja són 410. Això no retirava els mètodes públics d'`Intranet.php` ni de la classe `IntranetProva.php`, carregada per la primera. Una crida PHP directa encara intentava obrir connexions i executar els cossos antics. No s'ha observat ni acreditat una entrada HTTP canònica activa que esquivi els tombstones: és una defensa pendent dins de les classes, no una afirmació d'explotació ni de mutació real.

| Mètode (a les dues classes) | Cos antic constatat | Resposta directa nova |
|---|---|---|
| `generarFacturaElectronica_Alumnes` | Últim ordre + 1, INSERT factura i actualitzacions d'inscripcions | RuntimeException 410 / LEGACY_INVOICE_MUTATION_RETIRED |
| `guardarDadesFactura_Factures` | UPDATE directe de dades fiscals | Mateix 410 |
| `anularFactura` | Numeració i rectificativa antigues, ajustos en connexions diferents | Mateix 410 |
| `generaFactura` | Renderització reconstruïda; també UPDATE del marcador generada | RuntimeException 410 / LEGACY_INVOICE_RENDERER_RETIRED |

Els vuit punts fallen abans de llegir arguments, accedir a l'usuari o obrir connexions. Cap flag els reobre. La primera instrucció de cada cos és el bloqueig; no s'hi ha afegit consulta SIF, autorització alternativa ni un writer nou. Els cossos antics es conserven inaccessibles per minimitzar el delta del monòlit i mantenir procedència; cap caller pot arribar-hi després de l'excepció.

S'aplica la retirada existent d'UC-001 i la instrucció de no restaurar escriptures fiscals ni generar històrics. No s'aprova cap regla fiscal nova. Llegits AGENTS, registre/protocol vigents, README i dossiers d'UC-001. Els circuits dedicats i la resta de mètodes de les classes no es declaren retirats, complets ni auditats en bloc.

## Recorregut i recuperació
- Consulta actual → context/autorització → lectors UC-007; la candidata #939 substitueix els modals antics per presentació de dades llegides.
- Històric custodiat → pàgina i proxy del dossier 41 → clients signats → comprovació central de permisos/hash → bytes existents.
- Crida residual a qualsevol dels vuit mètodes → excepció 410, sense sortida HTML i sense efecte de negoci. El caller ha de tractar l'acció com a retirada, no repetir-la com a emissió nova.
- Cap PDF custodiat → incidència de dades explícita; no usar `generaFactura` com a fallback.
- Emissió vàlida → endpoint SIF autoritzat i idempotent; si falla una projecció WEB/document/notificació posterior, recuperar pel mateix UUID/clau i mecanisme durable. Aquest canvi no crea un segon circuit.

Les consultes antigues `modalConsultaFactura_resultatCerca`, `modalConsultaFactura_Factures` i `modalPrevisualitzaFactura_Factures` que deleguin al renderer ara reben també el 410. No són una alternativa de lectura després del cutover: el nou lector conserva la informació custodiada. Cal comprovar-ho en la prova d'entorn coordinada; no desplegar aquest lot aïlladament.

## Procedència i propietat
| Font | Blob revisat | Classificació dins de l'abast |
|---|---|---|
| main `intranet/Intranet.php` | 5fbd833c4e04922101ceb49d6df71c00b67d8d7d | Adaptat a main; vuit retirades comptades entre les dues classes, en aquesta branca |
| main `intranet/IntranetProva.php` | cf9ad88cc5782de2c6abea7b77accf8df1651518 | Dependència carregada; quatre mètodes substituïts per bloqueig |
| main `intranet/LegacyConnexioWeb.php` | d5a49a608c97309aa89b36c9129a0d2355f90b25 | Ja consolidat; llegit, sense modificació |
| codi-drive `intranet-actual/Intranet.php` | 1c264f683a9030c3e9954e0dd69dd6b42aeeef17 | Referència comparada; aquests quatre cossos coincideixen amb main després de l'adaptació del nom del connector |
| original `intranet/Intranet.php` | 80ad7ade3df319607e3ce2bcf5a12d9326b4db13 | Referència històrica consultada; renderer anterior més curt, no restaurat |

Els fitxers complets de main s'han carregat per provar-los. Eliminant només els dotze rengles afegits a cada classe, el SHA Git torna a ser exactament el de main. Es preserven tots els altres bytes, incloent-hi escapament i millores actuals. No es copia el monòlit de codi-drive ni s'edita original.

**SUPERADA PER aquesta revisió**, exclusivament per als quatre mètodes i les seves dependències directes, la classificació pendent del monòlit dels dossiers 40/41. La semàntica de les altres desenes de milers de línies continua fora de cobertura; no és necessària una reimplementació de tota la intranet per acreditar aquest bloqueig.

Consultades les llistes de paths #939, #973 i #903 i la cerca de PR obertes per Intranet.php/IntranetProva: cap d'aquests dos monòlits ocupat als deltes comprovats. No s'han tocat fitxers propietat de #879/#936/#876/#939. Aquestes PR continuen sense integrar-se a main; #939 conserva head `ce7bb8e2028b85f27db951ac861b01e0de29b347`. L'overlay local passa regressions, però no és una branca reconciliada.

## Proves reproduïdes
[Evidències, hashes i logs](../../05-proves-i-evidencies/uc001-retired-methods-20261016/results.json).

| Prova | Resultat |
|---|---|
| Mateix test amb les tres fonts exactes de main, sense configuració de BD | **0 PASS / 80 FAIL**, exit 1. Captura l'intent d'accedir a dependències abans d'un 410; no demostra 80 escriptures realitzades. |
| Classes completes corregides, amb constructor real i instàncies sense constructor, flags 0/1, arguments ordinaris/invàlids, vista/descàrrega | **80 PASS / 0 FAIL**. Excepció 410 exacta, cap sortida, warnings tractats com a error. No s'ha extret ni simulat el cos dels mètodes. |
| `bash intranet/tests/run-uc001-retired-methods.sh` | **PASS**: quatre lints, els 80 casos i sis contractes CLI dels dos AJAX 410. Aquests sis no són HTTP de servidor. |
| Runner de frontera d'intranet | **PASS**, 349 comprovacions + 9 casos CLI; cobertura repetida, no sumada com a nova. |
| Lector històric PHP / DOM / loopback HTTP signat | **60 / 17 / 26 PASS**, respectivament; sessió i SIF simulats. |
| Nucli UC-001 amb mbstring nativa local | **66 PASS / 0 FAIL**. |
| Runner conjunt #939 + dependències main + lot propi | **PASS**, exit 0; no acredita integració a Git ni entorn real. |
| Integritat de bytes originals, sintaxi bash i workflow | **PASS**. |

Runtime PHP 8.3.6 / Node 24.19.0; còpies selectives de fonts, no checkout complet. El baseline es reconstrueix només en un directori temporal a partir dels bytes canònics verificats per SHA; es retira en acabar. Els flags són variables de subprocessos CLI de prova, no activacions d'un entorn.

El workflow de #999 inclou el runner nou; cal consultar el run del nou HEAD. Les fallades remotes anteriors sense passos no acreditaven execució d'asserts.

**NO EXECUTAT:** MySQL 8 i concurrència real, sessió/rol del hosting, navegador complet, custòdia amb dades reals, PDF/QR/XML real, SMTP, Redsys, AEAT i E2E. Es manté ajornada la prova de crash PDF #696. Cap BD, dada fiscal, migració, hosting, flag o secret modificat.

## Pendents de tancament
1. Reconciliar i revisar la candidata #939 sobre main i incorporar els lots complementaris amb autorització de merge; no competir amb els seus fitxers.
2. Decisions/dades fiscals per caller i cobertura comercial inequívoca: no imposar una factura per IDPAG ni E1 universal.
3. Preparar l'entorn DEV/TEST amb configuració pròpia, sessió/rols, dades sintètiques i custòdia verificable; executar les proves que aquí consten NO EXECUTAT abans de qualsevol GO.
4. Confirmar que cap consumidor desplegat encara depèn dels mètodes retirats i comprovar errors/reintents, permisos i documents amb les rutes substitutives.

UC-001 continua **PARCIAL / NO-GO d'entorn**. Aquesta correcció resol codi pendent concret; un informe o una bateria local passada no tanquen les dependències externes.
