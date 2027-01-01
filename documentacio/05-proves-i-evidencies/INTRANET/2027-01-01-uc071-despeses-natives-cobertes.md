# UC071 — Rectificació nativa amb despeses de gestió cobertes (01/01/2027)

## Àmbit implementat (PR #3033, encara en revisió)

- Reutilitza el motor privat de preparació V2 i els emissors originals UC074/UC005 / F1. Nou contracte de pla signat `UC071_FISCAL_ISSUE_PLAN_V4` i handoff `UC071_MULTI_FISCAL_HANDOFF_V4`.
- Només primera despesa de gestió (prior = 0), una F1 destí amb una àncora de curs i una línia separada de despeses, import complet cobert pels cobraments acreditats. Les línies de descompte negatives explícites continuen admeses. Una o diverses F1 d'origen independents amb rebuts directes, no compartides, amb correcció íntegra aprovada i mateix titular fiscal.
- Manté el repartiment comercial establert a DEC-INTRA-CANVI-DESPESES-20261220: curs primer, després les despeses. La totalitat de l'excedent queda a origen (FAC044, casos de decisió pendent o devolució); no es genera saldo/moneder. Cada lot reservat té un mapa exacte a la F1 d'origen, també si no hi ha transferència des d'aquell document.
- El candidat privat comprova el repartiment, els documents i els lots, i el pla necessita l'autorització independent. Abans de PREPARED es comprova també el conjunt de documents, la manca de despeses anteriors en les línies originals i les reclamacions fiscals anteriors. No es fabrica cap signatura, evidència de pagament ni classificació fiscal.
- READY i l'esdeveniment UC071 vinculen el total, les dues components comercials, els UUID reals i la línia de despesa emesa amb el seu hash. El propietari del traspàs revalida el document complet sota bloqueig: no amplia el lector genèric FAC044 ni afegeix un cobrament. El lector de cobertura posterior no admet cap nou cobrament sobre la F1 completament coberta. Els contractes V1–V3 i manuals mantenen les seves regles.
- No es modifica el disseny V9.35 ni la plantilla de la Intranet. La reconciliació del fitxer compartit de la fitxa conserva també els canvis de Consulta alumne de main.

## Proves locals

- PHP 8.5 WASM sense BD: regressions de repartiment, primera despesa íntegrament coberta, F1 única o múltiple, descompte explícit, excedent FAC044, àmbit de preparació i cobertura PAY; rebuig de despeses acumulades, insuficients, imports/línies/UUIDs alterats i cobertura duplicada.
- 36/37 suites PHP sense BD passades; una, `course-change-publication-resume-no-db.php`, no es pot completar perquè el runtime WASM no conserva les garanties POSIX de permisos/umask de l'arxiu de bloqueig. Es manté el control estricte, cal executar-la amb PHP natiu.
- 21 suites Node sense BD passades, incloses regressions d'interfície i cablejat. La prova Chromium de la review V9 és sintètica, no connectada a DEV.
- No s'ha executat cap migració, efecte fiscal, cobrament o devolució real, ni activat flags. No s'ha substituït el client de PAY, el motor de devolucions V5 ni IDPAG.

## Pendent abans de declarar el circuit complet

- V4 no admet despeses acumulades o parcialment/totalment pendents amb diverses F1: aquests casos necessiten l'àmbit fiscal i de cobrament de múltiples documents corresponent. No es converteixen en imports cobrats ficticis.
- Factures històriques sense prova immutable de titular, atribució, document i cadena fiscal; grafs múltiples amb lots transferits prèviament no qualificats per al productor directe. Mantenir REVIEW fins a disposar del contracte i les evidències corresponents.
- Proves PHP natiu, MySQL/SIF+WEB DEV, emissor/autoritats independents, PAY, FAC044, Moodle, correus i recuperació després d'interrupció; no es poden certificar amb fixtures. Abans del merge cal completar l'abast i la verificació acordats.
