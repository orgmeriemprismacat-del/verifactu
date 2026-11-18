# DEC-UC118-GRUP-CONFIRMACIO-PAGAMENT-2026-11-17-01

Data d'aprovació: 17/11/2026. Estat: ACORDADA EXPRESSAMENT. Responsable: responsable del projecte PrisMa.
Font de decisió: petició «fem això ... i que puguin continuar el pagament des de la pàgina de confirmació».
Àmbit: UC-118, UC-016, WEB i PAY; cap canvi de regla fiscal, emissió o Redsys.

## Regla aprovada
1. La confirmació acadèmica del GRUP ha de mostrar el nom real del curs, convocatòria, participants, dates verificades si disponibles i contacte amb correu emmascarat.
2. Després de llegir el journal acadèmic per RETURN_TOKEN exacte, l'usuari pot prémer «Continua amb el pagament». El navegador només porta un selector sense autoritat. El lector emet cookie Secure, HttpOnly, SameSite=Strict, path restringit i caducitat de 15 minuts per un POST mateix origen.
3. El POST revalida journal i membres, recupera la keyEncriptar activa única i genera una invitació de pagament diferent del token gc2. Manté CBC V1 quan el cutover està OFF i gp2 amb TTL configurat quan està ON, i redirigeix per 303 a /pagaments/HASH.
4. El checkout PAY continua requerint les seves verificacions vigents: codi d'accés quan correspongui, import i saldo, dades fiscals, intent i resposta Redsys. Prémer el botó no emet factura ni crea cobraments.
5. El correu original amb l'enllaç de pagament i les instruccions de transferència segueix vigent; els enllaços acadèmics antics i selectors amb cookie existent continuen en lectura.

## Relació amb decisions prèvies
MODIFICA EXPRESSAMENT només la prohibició antiga de navegar del rebut acadèmic al checkout, documentada a CONFIRMACIO-GRUP-GC2-HASH-2026-11-16.md. No converteix gc2 en PAY; el POST verificat crea una credencial PAY separada.
COMPLEMENTA DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01; no altera UC-1764 OTP, UC-088, idempotència ni el SIF.

## Alternatives descartades
- Posar l'enllaç PAY a l'HTML o JSON, o reutilitzar el gc2 com a token de pagament: trenca la separació de credencials.
- Recuperar el formulari Redsys antic a la confirmació: duplica un flux fiscal i de seguretat que ja és a PAY.

## Traçabilitat i GO
Runtime: web/app/inc/GroupEnrollmentConfirmation.php; web/public/ajax/mostrar_confirmacio_inscripcio_grup.php; web/public/pagina_confirmacio_inscripcio_grup.php; web/public/js1619773569/mostrarConfirmacioInscripcioGrup.js; web/public/pagina_continuar_pagament_grup.php; ruta PAY i miralls privats.
Tests: web/tests/uc118_group_payment_continuation_contract_test.cjs, regressions GC2 i ruta PAY, proves PHP -n simulades.
DOCUMENTAT: en aquesta branca. IMPLEMENTAT: en branca. PROVAT: comprovacions estructurals de fonts, runners natius pendents. VERIFICAT al hosting: no. DESPLEGAT: no.
NO-GO FTP/producció fins a PHP lint, proves offline, MySQL/HTTP PAY-DEV, OTP, 303, cookies, expiració, V1/gp2 i comprovació que cap càrrec es crea en fer clic.

## 18/11/2026 · Rectificació de presentació

**SUPERADA PER DEC-UC118-CONFIRMACIO-PARITAT-PACK-2026-11-18-02**, només la visualització acadèmica de la regla número 1. La inscripció encara es comprova al journal; el token acadèmic gc2 mai no es transforma directament en credencial PAY i la navegació via POST validat continua igual. La nova pantalla adopta l'estil de PACK sense taula de dades.
