# DEC-UC004-COBRAMENT-RECTIFICACIO-2026-12-25-01 — Cobertura individual després d'emetre una factura agrupada

**ACORDADA expressament per Meriem, 25/12/2026:** revisar i corregir cobrament i rectificació de factures UC004 agrupades, integrar a main, mode transitori i flags intactes. Seguiment de DEC-UC004-LINIA-AGRUPADA-2026-12-25-01 (#2322) i DEC-FRAC-2026-10-11-05. No canvia el criteri fiscal, no autoritza devolucions, emissió, desplegament ni activació.

## Implementació acotada

- La línia fiscal original i els claims/relacions UC004 no canvien. La capacitat individual congelada es reconcilia per UUID_PAYMENT i moviment, ancoratge, membre i moneda. Les sortides de devolució s'imputen a ID_INSC_ORIGEN; els cobraments/compensacions a ID_INSC_DESTI. Exigir suma exacta, rebut confirmat, cap lot orfe, cap membre sobreimputat. Les reversions i les atribucions històriques ambigües continuen en revisió.
- CURS: abans del TPV i en worker, cobertura i pagat individual (no capçalera), IDPAG i receptor fiscal original, sense nova factura per la part coberta. No s'activa cap terminal ni es resol revocació d'enllaços, USOC, ni el nou TPV per número de factura. Respectar la decisió de correu/PAY independent i els gates.
- UC002/terminal manual vinculat: el cobrament des d'una matrícula concreta conserva l'àmbit confirmat i el seu IDPAG; no derivar FIFO entre altres participants. Rebut d'àmbit factura sense IDPAG individual conserva l'ordre autoritzat. Verificació independent del saldo WEB i SIF, claims i altres cobertures. Reconciliació post-attribució, protecció de replays, projecció del REFUND_EXIT amb origen i àncora compartida.
- UC006/UC028: només devolució a membre origen provat; verificar lots del cobrament original fins i tot si original està rectificada, i reconciliar sortides ja persistides dins la transacció. Els guards de propietat, autorització, reserva, conciliació i disponibilitat real es mantenen. El resum de baixa no atribueix tot el pagament de la factura agrupada a una sola matrícula; exposa la capacitat individual sense declarar-la cobertura exclusiva.
- Rectificació UC005/UC074: únicament és inequívoca la rectificativa total negativa per diferències, una línia, classificació E1 preservada. Validar en preview i abans del commit de l'emissor existent, rebutjar segona correcció amb clau diferent; el replay manté la clau original i el vincle fiscal. No es confon document rectificatiu amb retorn monetari. La relació de rectificació existent permet rastrejar els membres originals; no reescriure l'ALTA.
- **PENDENT DE RESOLDRE:** rectificació parcial d'un participant (requereix contracte explícit i signat d'àmbits/imports, traçabilitat del document parcial i capacitat fiscal neta de la resta sense marcar-la anul·lada), substitució, baixes especialistes que exigeixen document exclusiu, recuperació postcommit i TPV per factura amb propietat de pagador/USOC. No inferir el membre per coincidència d'un import ni emetre una rectificativa genèrica que bloquegi tots els altres. Aquests supòsits es retenen en revisió/bloqueig; aquest tall NO tanca els circuits de rectificació complets.
- Alternatives descartades: duplicar línies fiscals, repartir un pagament individual entre tercers, atribuir per capçalera o import coincident, activar flags/gates per eludir controls. Sense DDL, secrets, configuració ni enviaments.

## Evidència i estat

IMPLEMENTAT parcialment: canvis en serveis existents del manifest PAY i test nou. PHP WASM: 17 proves agrupació existents i 19 proves de cicle noves PASS; lint dels 19 fitxers PHP PASS. Proves de funcions pures, no acrediten SQL, MySQL/InnoDB, HTTP, TPV, AEAT, PDF o funcionalitat real; no declarats verificats/desplegats. PENDENT VALIDACIÓ FISCAL i QA DEV de concurrència entre dos membres, cobrament individual i factura, lots d'origen/retorns, rectificativa sencera i reintents, projecció WEB i terminal manual. No GO de release.


## Seguiment posterior
[DEC-UC004-RECTIFICACIO-MEMBRES-2026-12-25-01](DEC-UC004-RECTIFICACIO-MEMBRES-2026-12-25-01.md): contracte I/S explícit i consum de prova a baixes/UC028; projecció de cobrament posterior i selector UI encara pendents. No GO.
