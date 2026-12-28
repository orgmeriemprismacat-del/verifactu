# UC071 · Smoke real de Canvi de curs a INTRANET DEV (28/12/2026)

**Resultat: PARCIAL — NO GO per execució.** Prova de lectura i previsualització des de la intranet DEV autenticada, no una prova local ni una simulació. Shell comú i fitxa carregats; recurs servit `/js/alumnes-canvi-curs.js?ver=9.16-uc071`, CSS `/css/alumnes-canvi-curs.css?ver=20261228-v9-context`. La versió correspon a la P.R. #2597 integrada. Això acredita els recursos observats, no totes les dependències del hosting. No es registren DNI, correus, tokens, identificadors d'inscripció ni dades personals aquí.

## Resultats observats
| Escenari real de prova | Resultat de lectura / revisió (no efecte) |
| --- | --- |
| Individual CNV març 2027, 80 € a pagar, 0 € pagats, destí GEST abril 2027 | Tarifa alumne 60 €; 0 € despeses; pendent 60 €. Continuar obre la comparativa de revisió. |
| Individual TUT gener 2027, 60 € pagats, destí GEST abril 2027 | Mateix import 60 €; traspàs previst 60 €; pendent 0 €. |
| Mateix origen TUT, destí TEA abril 2027 | Destí 180 €, traspàs previst 60 €, pendent 120 €. |
| Individual TEA gener 2027, 180 € pagats, destí GEST abril 2027 | Excés 120 €. Proposta parcial 50 €: traspàs previst 130 € (70 € excés vinculat al destí), 50 € a l'origen. Revisió oberta, NO devolució efectuada. |
| Tipus «Despeses de gestió» en TUT → TEA | «Despeses pendents de verificació» i Continuar desactivat. |
| Selector | 2027 → abril → llista de cursos reals, consulta de dates i durada, tarifes i canvi dinàmic. |
| Històric / detall | Desplegables accessibles, contingut real no acreditat. |
| Revisió / tornar a editar | PASS en cas impagat i cas de proposta parcial: taula origen/destí, efectes, botons persistents; impressió visual de les dues pantalles a navegador. |
| Correu | FAIL: previsualització separada i dins de la revisió: «No s’ha pogut preparar el correu. Revisa les dades del curs i els destinataris.» |
| SIF | FAIL en les matrícules revisades: formes de pagament no contrastades, cobraments directes no consultables en impagada, informació documental no acreditada. No es pot inferir absència de factures. |
| Confirmació | BLOQUEJADA: «No es pot verificar la connexió autoritzada o el diari del canvi. Consulta el suport abans de repetir-ho.» El botó «Confirma el canvi · Pendent de validació» està desactivat. |

## Disseny
Verificats visualment capçalera blava, fitxa origen blavosa/destí verda, selecció, imports i taula de comparació, botons de retorn i continuació. Revisió parcial respecte de Canvi-de-curs-v9, no certificació pixel a pixel ni en tots els formats/estats; p. ex. el títol del modal es manté «Canvi de curs» amb títol interior «Revisió del canvi», mentre que V9 situa «Revisió del canvi» al marc.

## Diagnòstic i acció següent (sense tocar propietaris ni flags)
- Missatge de confirmació correspon a `WRITER_OR_JOURNAL_UNAVAILABLE` d'`IntranetCourseChangeCommand::projection()`; no al text `CONFIRMATION_DISABLED`. `connect()` exigeix la connexió WEB DEV del perfil COURSE_CHANGE_INTRA, schema web_dev, quatre taules InnoDB (inscripcions, intra_course_change_2007, intra_course_change_request_2007, intra_course_cancellation_2008) i mode SQL estricte. Consultar diagnòstic/log del hosting per identificar quin requisit falla; no assumeix que falti cap taula per concret. No activar res.
- SIF: `IntranetCourseChangeEconomicEvidence::read/direct` i propietari de termes/atribució: comprovar resposta real de la integració UC042 i perfil de lectura autoritzat; conservar refusos d'autorització i no confondre dades WEB amb acreditació fiscal.
- Despeses: `IntranetTransitionalCourseChangePricing::fee` llegeix HORES WEB i paràmetre vigent de `params` d'INTRANET segons hores. Contrastar unicitat, dates, import i connexió al hosting. La causa exacta no s'ha verificat.
- Històric: el panell marca «Històric incomplet o sense vinculació verificada». Contrastar relacions originals sense convertir absència d'evidència en zero canvis.
- Correu: `IntranetCourseChangePreview::make` retorna el missatge genèric quan falla la lectura/plantilla/preparació; cal diagnòstic real de connexió WEB, fonts privades i Template.php. No s'ha verificat enviament SMTP.
- No verificats: operació definitiva, traspàs, comptabilització, devolució V5/FAC044, rectificatives, enllaç PAY real, Moodle real, represa, PDFs, jornades d'origen i fraccions. Només s'ha mostrat la projecció d'efectes, no una alta o baixa efectiva. No s'ha confirmat cap canvi ni enviat correu ni modificat cap dada de matrícula, flag, migració o desplegament.

AL-010 i AL-011 romanen PARCIAL fins a solucionar i repetir les proves reals a DEV.
