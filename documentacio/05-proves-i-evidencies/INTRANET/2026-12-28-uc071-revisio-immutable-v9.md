# UC071 — Revisió V9 vinculada a l'esborrany (9.21)

**28/12/2026** · AL-010 / AL-011 · DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01

## Implementat

- Comparativa origen/destí amb tarifa original i justificació del preu ajustat; dades del canvi agrupades, desglossament d'import que romandria a l'origen, efectes i correus amb iconografia V9.
- Conservar estat dels desplegables factures, Moodle, Tutoria, PAY i correus durant l'edició i en tornar de revisió. El correu és una previsualització de les plantilles del servidor: no s'envia ni s'emet l'enllaç PAY. Només s'aprofita si coincideix exactament amb l'esborrany vigent.
- Canvis d'esborrany i «Recuperar càlcul» invaliden lectures pendents; revalidació del tractament, ajust, import, desglossament i repartiment de la resposta respecte del mateix esborrany després de refrescar l'origen i el destí. Una resposta antiga o incoherent no pot obrir la pantalla de confirmació.
- La previsió de rectificativa d'una factura única requereix document directament vinculat i exclusiu, amb línies i cobraments conciliats. Una factura només relacionada requereix revisió SIF. No es modifica l'autoritat fiscal.
- CSS encapsulat a UC071; actualització explícita dels recursos JS/CSS de la pàgina compartida només per Canvi de curs. Es conserven shell, paleta #486aa9 / #f0f8ff i resta de circuits. Cap canvi de regla fiscal, flags, ACL, propietaris, executor, esquema o dades reals.

## Proves locals executades

- `node --check intranet/public/js/alumnes-canvi-curs.js` PASS.
- `node intranet/tests/course-change-v9-read-review.cjs` PASS: 28 particions, controlador (invalidació de lectura, restauració de càlcul, estat dels desplegables, resposta econòmica inconsistent), confirmació única en fixture, jornades, FAC044, tarifa, PDF i contractes de lectura. Factura relacionada/exclusiva: sense previsió de rectificació sense vincle directe.
- `node intranet/tests/course-change-v9-partition.cjs` PASS: 85 particions, 108 despeses successives, 7 ajustos, 3 previsions fiscals, 91 cobertures, 21+264 previsions de treball fiscal, reserva vinculada i devolució parcial.
- `node sif/tests/course-change-notice-release-no-db.cjs` PASS: 17 fitxers canònics i protecció de no sobreescriptura.
- Són proves locals/fixtures, sense connexions ni enviaments. PHP no està disponible en aquest executor; no s'ha verificat execució PHP ni render visual de 9.21.

## Verificació real DEV i bloquejos

En sessió autenticada de la intranet DEV, amb recàrrega, s'ha observat JS **9.17-uc071** i CSS **20261228-v9-context**; capçalera computada #145680; creu desplaçada; icona d'origen absent; text antic de mode transitori i avís antic de formes de pagament encara visibles. Aquesta observació no és una prova de 9.20/9.21. En evidència 9.17 anterior constava WRITER_PROFILE_MISSING al perfil dedicat de WEB. El nou codi no relaxa els controls.

**NO GO per tancar UC071 operativament** fins a verificar la revisió desplegada, revalidar el perfil dedicat i permisos WEB, tarifes de gestió, mètodes/atribució SIF i PAY, Moodle, historial, FAC044 i correus, i acreditar efectes del circuit autoritzats en DEV. No s'ha realitzat cap desplegament, migració, flag, confirmació real ni mutació d'una matrícula.

## Smoke DEV real 9.21 posterior a la fusió

**28/12/2026.** PR #2650 integrada a main. Recàrrega d'una sessió autenticada DEV: JS `9.21-uc071`, CSS `20261228-v9-review`. La revisió substitueix, només per les comprovacions següents, l'observació anterior de 9.17. No es publiquen dades d'identitat, matriculació ni adreces electròniques.

| Comprovació real | Resultat |
|---|---|
| Capçalera i creu | PASS: fons computat #486aa9, botó #f0f8ff, creu a 24 px del marge dret. |
| Icones i textos | PASS: icones SVG origen/historial, no apareix la banda antiga ni l'avís genèric de formes de pagament; Moodle distingeix grup WEB d'accés no comprovat. |
| Catàleg | PASS: selector any 2027, mesos gener–agost, cursos d'abril i dades de durada/dates. |
| Matrícula individual impagada, curs més econòmic | PASS: 80 → 60 €, pagat 0 €, pendent 60 €, sense despeses. |
| Correu | PASS: esborrany real al servidor, recipient i assumpte presents, iframe previsualitzat; Continuar habilitat. Sense enviament. |
| Revisió | PASS: comparativa amb tarifes origen/destí, efectes i botó Tornar a editar. |
| Matrícula individual pagada | PASS lectura: TPV acreditat, 180 € WEB i cobrament SIF de 180 €. |
| Devolució parcial | PASS previsualització: destí 60 €, excés 120 €, proposta de retorn 40 €, 140 € de traspàs previst dels quals 80 € d'excés vinculat al destí. Sense executar ni reservar diners. |
| Factura | PARCIAL: document SIF trobat i cobrament visible, però línies vinculades 200 € vs total document 180 €; no acreditada atribució íntegra i PDF no disponible. No es genera cap rectificativa ni nova factura. |
| Despeses de gestió 40 h | BLOQUEJAT: valor de tarifa invàlid a Intranet; Continuar desactivat. |
| Històric | PARCIAL: diari sense registres; relació anterior no verificada i historial de gestions de pagament no disponible. |
| Confirmació | BLOQUEJAT en ambdós casos: falta configurar el perfil d'escriptura de Canvi de curs a WEB (WRITER_PROFILE_MISSING); botó de confirmació desactivat. |

**NO GO operatiu**: queda pendent configurar/verificar el perfil WEB, corregir la tarifa de gestió vigent, acreditar tota l'atribució SIF (incloent descompte, línies i PDF), contrastar historial i accessos efectius Moodle/PAY, verificar altres casos (baixa individual X sense expedient, fraccions, jornades, devolució FAC044 i correus a tutoria) i provar l'execució autoritzada de principi a fi. Cap confirmació, cobrament, traspàs, devolució, canvi acadèmic, enviament, configuració ni desplegament fet durant el smoke. L'evidència procedeix de la UI DEV, no de fixtures.
