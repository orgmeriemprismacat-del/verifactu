# UC071 — DEV 9.26: despeses reals i traspàs parcial previst · 29/12/2026

**Abast:** AL-010/AL-011, [DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01](../../../00-control/01-governanca/DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md). Complement de l'[evidència de tarifa restablerta](2026-12-29-uc071-dev-tarifa-restablerta.md), no nova regla ni autorització.

Després de recuperar sessió de forma segura, Consulta alumne a DEV serveix `alumnes-canvi-curs.js?ver=9.26-uc071`, el mateix número de recurs de main `4fbc18c2d85e6efecd11d7e129f51ee429faf2fa`. És evidència del recurs desplegat i del comportament observat, no de la totalitat del backend PHP.

## Proves reals, només previsualització

- Capçalera rgb(72,106,169) #486aa9, fons de creu rgb(240,248,255) #f0f8ff, icones en origen, destí, dades, imports, facturació, efectes i correu; selectors de curs/edició reals. Creu tanca.
- Individual de 40 h sense cobrament: origen 80 €, destí ALBUM abril 2027, tipus 4, tarifa d'alumne 80 € sobre 90 € ordinària, 20 € de despeses, total 100 €, pagat 0 €, pendent PAY 100 €. Continuar habilitat; revisió server conserva desglossament 80+20 i iframe de correu generat. No reapareix l'error de tarifa.
- **Individual de 30 h pagada per TPV:** origen 60 € a pagar i 60 € ja pagats, pendent 0. Destí ALBUM abril 2027, tipus 4, tarifa 80 €, despeses 15 €, total 95 €, traspàs previst 60 €, pendent de curs 20 € i de despeses 15 € (pendent PAY 35 €). Continuar habilitat; revisió server conserva import, desglossament, traspàs previst i factura original a revisar. Iframe de correu generat. Només pla orientatiu de possible rectificació/nova factura, no emissió ni traspàs acreditat.
- Una matrícula individual de 100 h pagada amb una baixa en tràmit mostra «Hi ha una baixa en tràmit. Consulta la gestió de baixes abans de fer el canvi.» i no ofereix Continuar. No s'ha alterat l'expedient ni es pot verificar la seva tarifa de gestió en aquest cas. Tarifes 15/60/100 h sense cas elegible provat.
- Les dues revisions accessibles encara indiquen «Falta configurar el perfil d’escriptura de Canvi de curs a WEB» i el botó de confirmació està desactivat. Moodle: accessos pendents de verificar. No canvis de dades, cobraments, factures, matrícules, drets, expedients o enviaments.

## Estat

V9.26 integrada (#2737) i **asset i previsualització reals verificats** (disseny, tarifa 30/40 h, càlcul impagat i pagat). La regressió EMPTY/reconsulta continua provada localment amb fixtures; no s'ha provocat un VALOR buit en DEV. No es declara prova PHP nova o validació executiva. Es conserva [DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01](../../../00-control/01-governanca/DEC-FAC044-ACREDITACIO-DEV-2026-12-29-01.md), acreditació dels escriptors i custòdia real.

**NO GO per execució completa** fins a qualificar perfil WEB, PAY/SIF/FAC044 i Moodle i fer un cas executiu autoritzat. Aquesta PR és només evidència, sense canvis de codi, flags, ACL, secrets, permisos, dades o desplegament.
