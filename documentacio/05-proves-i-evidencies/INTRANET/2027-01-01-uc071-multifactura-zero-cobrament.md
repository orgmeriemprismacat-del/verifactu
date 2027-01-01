# UC071 — Diverses F1 d'origen sense cobrament (01/01/2027)

Candidat PR #3033, continuació de `5db4693631f3ad0d3d8887395664046d262f0750` (AL-010/AL-011). **PENDENT VALIDACIÓ FISCAL i DEV. NO GO operatiu.**

## Abast i contracte

- Abans, la preparació de zero diners admetia zero documents o exactament una F1. La nova modalitat `MANUAL_UNPAID_MULTI_REPLACEMENT` conserva la llista ordenada de 2–16 UUID reals dins de l'àmbit preparat signat. Els formats V1 existents es mantenen; la prova final nova és `UC071_UNPAID_FISCAL_RESOLUTION_V2`.
- Admet F1 dedicades, natives INTRANET, emeses abans del cobrament, sense diners, amb el mateix titular fiscal, matrícula/IDPAG i net del curs (descompte real inclòs) que sumen exactament l'obligació original. Cap document compartit, producte aliè, aportació històrica, cobrament invers/pendent, reserva o genealogia de fons. La classificació prèvia no crea ni infereix cap claim UC004 d'origen: si n'hi ha un de real ha de correspondre al document i matrícula; es verifica l'ALTA i els documents reals individualment.
- El lector bloquejat repassa tots els originals i els rectificadors, també abans d'emetre el destí. Cada original exigeix una rectificativa íntegra individual, amb classificació UC074, terminal UC005 i ACK operatiu reals, empremta fiscal original i relació exacta. Les absències són espera; les incoherències són REVIEW. No es pot completar la factura de destí des de l'adaptador UC004 fins que totes les rectificatives estiguin verificades.
- Un únic F1 UC004 del destí cobreix tota la nova obligació, amb IDPAG de destí i claim real, confirmació UC069 existent i, si escau, despeses noves separades. El titular fiscal es manté. No s'admeten despeses prèvies repartides entre múltiples originals en aquest lot. No hi ha cobrament, reassignació, devolució ni nou moviment. PAY reutilitza la prova de cobrament posterior de l'F1 ja emesa, amb curs primer; es vincula el digest del conjunt de rectificatives al segell comercial V2 perquè la represa no els pugui substituir.
- S'ha reforçat també la validació del format V1 de l'esdeveniment impagat quan hi ha despeses i la comprovació de l'IDPAG real de la factura de destí en descobriment/verificació final.
- V9.37: mostra el nombre de factures originals a rectificar una a una i una sola factura de destí; no exposa UUID fiscals, ni reobre l'editor, ni canvia el shell, modal, Template.php, ACL o gates.

## Verificació local

- PHP 8.5 WASM sense BD: 38/39 suites PASS; publicació/resume POSIX no verificable en WASM (mateixa limitació prèvia). Proves noves de preparació, exactitud de total, documents duplicats/compartits/històrics, prova parcial/alterada i segell de represa amb/sense nova despesa.
- Node: 22/22 suites PASS; verificació estàtica de lectura sota lock, rectificatives i UC069/IDPAG. Chromium sintètic DOM PASS (inclosa instrucció múltiple); editor i revisió 1280/390 px sense overflow i amb capçalera/tancament originals.
- MySQL, prova de concurrència física, classificadors/emissors autoritzats, PAY, Moodle, SMTP i validació fiscal DEV pendents; l'emissor UC004 conserva el gate existent. No s'ha emès ni rectificat cap document real.

## Encara pendent

Multifactura amb diners positius i despeses pendents (requereix una prova real UC004 compatible amb totes les rectificatives i el cobrament posterior), despeses acumulades multifactura, conservació fiscal d'igual import quan sigui procedent, originals històrics/no natius o compartits i custòdia complexa. Cap wallet/saldo, consentiment inventat, migració, flag, desplegament o merge a main.
