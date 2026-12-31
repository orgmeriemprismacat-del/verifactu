# DEC-PAY-CURS-RESUM-ABANS-OTP-2026-12-31-01 — Restablir el resum CURS abans de l'OTP

**Data:** 31/12/2026. **ACORDADA expressament per Meriem:** confirma que abans apareixien el curs, el preu, el pendent i l'import editable abans de demanar el codi; després de verificar-lo es podia continuar a confirmació de facturació. Ara només apareix l'OTP, després /pagament/?view= i 1501. No es demana redisseny ni canvi fiscal.

## Criteri i traçabilitat
Restableix el criteri original DEC-PAY-ACCESS-OTP-2026-11-14-01. SUPERADA PARCIALMENT la neutralitat prèvia al grant de DEC-PAY-OTP-CONTINUACIO-MATEIXA-PAGINA-2026-12-31-01 i DEC-PAY-HISTORICAL-OTP-UI-PARITY-2026-12-30-01 únicament per a les invitacions natives CURS ci2 vàlides, autenticades per HMAC. #3057 no alterava la branca que mostrava el panell neutre (#2173, estesa a ci2 a #2214); conserva la navegació inline de #3057 i la correcció del botó de #3054.

- Reutilitzar el controlador, servei de resolució, reader WEB autoritzat, controls de deute, unicitat, revocació, versió de pagador i formulari canònic CURS existent. Un cop comprovada la invitació nativa, cedir el token curt de transport al procés de la petició AJAX ordinària: no s'envia una cookie canònica reutilitzable ni es crea un grant. El renderer emet el seu token curt normal, vinculat a la matrícula i al termini, per demanar i verificar l'OTP; les dades fiscals i el pas següent continuen bloquejats fins al grant validat al servidor. En cas d'error de resolució, mantenir el comportament de denegació/OTP neutre existent; no saltar guardes.
- L'enllaç CBC històric no acredita íntegrament el locator (l'IV no està autentificat). Es manté la resposta neutra abans del grant per a aquest format i no s'amplia l'abast a PACK/GRUP/REGAL/TALLER/USOC. Es descarten un revert complet, una eliminació de l'OTP i una resolució CBC abans del grant.
- No canviar imports, fiscalitat, flags, dades, intencions Redsys, ni el frontend HTML/CSS/JS de pagament existent.

## Evidència i límits
PHP 8.3 WASM: syntax PASS i HistoricalPaymentAccessTest.php 201 assertions PASS, incloent vincle token/matrícula/producte, denegacions, cookie local i absència de grant. Node HistoricalPaymentOtpUiTest.js PASS: encaminament de ci2 al resum, neutralitat històrica, guardes fiscals, tres loaders, flux OTP ordinari i inline, vuit hashes privats. Proves focals locals, no MySQL, SMTP ni Redsys reals. No impacte funcional INTRANET.

DOCUMENTAT / IMPLEMENTAT candidat / PROVAT localment. VERIFICAT / DESPLEGAT DEV: NO. El format de l'enllaç concret que falla i l'excepció 1501 encara no estan confirmats. Demanar línia privada PAY_CHECKOUT_1501 (stage, reason, class, code, source) i només prefix del token, mai el token complet. Comprovar amb l'enllaç original i OTP de QA fins a confirmació de facturació, sense iniciar cobrament. Cap flag ni pagament; no autoritza producció.

**Seguiment 31/12:** Meriem confirma ci2 i aporta el trace exacte 1501 al bootstrap WEB: [DEC-PAY-LECTOR-WEB-1401-1501-2026-12-31-01](DEC-PAY-LECTOR-WEB-1401-1501-2026-12-31-01.md). La fallada del lector s'ha reproduït i corregit separadament; la prova física i el 1401 romanen pendents de verificació.
