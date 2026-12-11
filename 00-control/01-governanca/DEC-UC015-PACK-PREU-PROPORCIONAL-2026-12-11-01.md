# DEC-UC015-PACK-PREU-PROPORCIONAL-2026-12-11-01 — Preu comercial PACK proporcional

**Estat:** ACORDADA com a regla funcional; implementació candidata, no desplegada.
**Origen:** encàrrec de Meriem del 9/12/2026: A_PAGAR = preu original del curs / suma dels preus originals × preu PACK. Continuació expressa de l'11/12/2026 després del postflight PACK08 (222 packs, 444 inscripcions, 33.170 € abans i després, 0 parcials; evidència comunicada per la responsable, no executada pel desenvolupador).

## Contracte
- Preus autoritatius de preu per ID vigent, no valors del client. PACK té preu fix, no acumula descomptes addicionals; els saldos són un mitjà de pagament, no una reducció comercial.
- Distribuir el total entre components en cèntims: quocient enter inferior de cada quota i cèntims restants per resta fraccionària descendent; empat per PACK_ORDINAL ascendent. Aquest criteri tècnic replica els exemples de normalització; no implica una nova regla fiscal.
- Exemples 90+70 → PACK 120: 67,50+52,50; 90+70+70 → PACK 160: 62,61+48,70+48,69. No canviar l'ordre de components. PACK_TOTAL és el net de la línia, no del pack complet.
- SUPERADA per a noves altes la distribució comercial greedy de PackEnrollmentMoneyAllocator; es conserva l'ordre de cobrament (DEC-FRAC i DEC-FUNDS-OWNER-PACK-GRUP). No convertir els cobraments parcials en repartiments proporcionals.
- No recalcular snapshots, factures, intents ni moviments existents; no tocar historic, GESTIO, les 31 excepcions o la migració final. PAY/SIF llegeix imports congelats; no introduir una segona fórmula al checkout.

## Desenvolupament
WEB app/inc/PackEnrollmentMoneyAllocator.php i mirall privat PAY idèntic, SHA del manifest actualitzat. Mateixa interfície i validacions. Tests de diners i propietats adaptats. No canvia el writer ni el contracte de facturació. Canvis de curs i baixes parcials són seguiment posterior; no s'autoritza cap DDL, canvi de flag, merge ni FTP. La normalització dels 222 packs no es reexecuta.

## Acceptació
Tests PHP purs, revisió de consumidor PackPaymentGate i stager, paritat de mirall; QA de nova alta i reintents WEB/PAY/SIF pendent. No GO productiu fins a evidència real. Referències #1138 #1298 #1300. Els estats documentat, implementat, provat, verificat i desplegat es mantenen separats.

## Evidència de proves 11/12/2026
PHP 8.4.24 CLI amb php -n, classe exacta del blob Git `954af4098d7df94be17094dbd71c331cce22b95f`, SHA256 `c7ce5fe8383933873d8d1667cf73b1d5b8ae1da8b6a011fe521ff8903438e7b6` (paritat WEB/mirall/manifest). Lint PASS. Harness independent: 253/253 simulacions històriques originals (509 línies) coincideixen en tots els imports nets per ordinal; 10.000/10.000 casos aleatoris petits, 2.000/2.000 casos amb producte potencialment superior a 64 bits, 10/10 casos límit inclosos 2.000 components, 9/9 rebutjos de moneda malformada. Total 12.272 PASS / 0 FAIL. Oracle de cèntims amb enters arbitraris de Python, seed 20261211; sense PII al repositori. No equival a executar els dos runners versionats ni la suite completa, HTTP/MySQL/TPV ni a una nova execució de la migració. No s'han consultat Actions.

## 11/12/2026 — Separació i prioritat del mode transitori (acord exprés de Meriem)

- **Ara:** acabar l'alta i pagament PACK amb repartiment proporcional (#2174), independentment dels canvis i baixes. El repartiment intern no altera el preu total ni el cobrament; preservar snapshots, factures i moviments existents. No exigir l'orquestrador complet com a prerequisit.
- **Després de recuperar el canvi i la baixa generals del transitori (#2007, #2008):** reprendre l'adaptació PACK sobre els circuits originals recuperats. Mateixes hores: mantenir preu. Hores diferents: permetre modificar el preu total del pack segons tarifa vigent, recalcular proporcionalment i aplicar la diferència econòmica (pendent o excés) mitjançant el circuit transitori controlat. No eliminar la funcionalitat de recàlcul ni limitar-la a packs impagats com a regla de negoci. Baixa parcial: recuperar o conservar el descompte segons criteri ja acordat. No reescriure cobraments/factures originals, ni crear cobraments ficticis; les correccions fiscals o retorns que pertoquin segueixen procediment manual controlat.
- **Ajornades:** #2175 (preview a reutilitzar després de #2007/#2008) i #2176 (desenvolupament parcial d'executor familiar, preservar per fase completa #2003/#2004 o reutilitzar selectivament si cal). No fusionar aquestes candidates per desbloquejar l'alta PACK; no exigir versionat comercial complet, rectificatives automatitzades o saldo/devolució automàtics ara. No descartar el treball existent.
- Aquesta decisió reordena el desenvolupament, no autoritza merge, DDL, canvi de flags ni desplegament. Les 31 excepcions de migració segueixen en el seu front; no reexecutar PACK08. No consultar Actions.
