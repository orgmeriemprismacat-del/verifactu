# UC071 / AL-010 i AL-011 — Canvi de curs 9.24: contrast Moodle i conciliació de main

**Abast:** continuació de la [paritat V9 aprovada](../../../00-control/01-governanca/DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md) i [9.23](2026-12-28-uc071-fraccions-i-represa.md). Main de contrast: 4570f7b8a0449991452e809810dad8274e3cae42 (inclou canvis compartits posteriors de Consulta alumne i CUR010). No s'amplien permisos, no es modifica el circuit acadèmic, fiscal ni econòmic.

## Implementat

- En una matrícula individual activa de curs, l'executor natiu Moodle ja disposa de la lectura dels dos campus DEV i del rol manual d'alumne. El modal reutilitza aquesta mateixa lectura no destructiva, amb una nova verificació de l'àncora WEB exacta abans i després: ID, DNI, any, mes, curs, grup, estat, aula oberta, IDPAG i usuari privat, sense un altre DNI associat a l'usuari. Es verifica que el pla conté tota i només l'aula/curs originals previstos. No es fan baixes, altes, ACK ni es modifica el pla d'execució. Només s'emet VERIFIED / REVIEW / UNAVAILABLE / NOT_APPLICABLE, mai usuari, IDs Moodle o pla. VERIFIED acredita matrícula i rol, no que l'accés estigui actiu o que s'hagi fet la baixa.
- Moodle V9: manté el grup i aula de WEB quan la consulta real no es pot verificar; separa matrícula nativa acreditada de baixa futura pendent. La jornada, compres vinculades, baixes i processos en tràmit no es confonen amb una matrícula ordinària activa. Relectura contextual quan el campus no està disponible. La revisió canònica de servidor continua revalidant els propietaris reals; no s'interpreta el nou indicador com a prova d'autorització.
- Historial de gestions de pagament: estat explícit no disponible quan el lector no es pot utilitzar per manca de cobertura/flag/infraestructura. No es presenta com «Sense gestions» ni es relaxen les comprovacions FULL, ACL d'edició, tall INTRA i identitat del mateix propietari.
- V9.24 conserva CSS i shell, capçalera #486aa9, botons secundaris #f0f8ff, creu, icones, càlcul i revisió 9.23. Només es modifica la referència de l'asset UC071 a la pàgina compartida; la versió de Consulta alumne posterior a la fusió #2701 es conserva.

## Provat localment

- node --check intranet/public/js/alumnes-canvi-curs.js: PASS.
- node intranet/tests/course-change-v9-read-review.cjs: PASS sobre les dependències del main actualitzades (incloses regressions prèvies, quatre estats de presentació Moodle, ordre de lectura i revalidació, historial no disponible i ACL).
- node intranet/tests/course-change-v9-partition.cjs: PASS.
- Afegida prova PHP sense BD course-change-moodle-review-no-db.php (identitat, elegibilitat, conflicte entre DNIs i mapa d'aules). PHP no disponible en aquest workspace: prova/lint PHP NV. Comprovacions Node del contracte de codi i fixtures DOM no acrediten comunicació Moodle.

## Verificació / desplegament

La intranet DEV retorna HTTP 401 (sessió caducada), no s'ha repetit el smoke autenticat. La verificació del nou codi al hosting continua pendent juntament amb la tarifa 40 h INVALID, el perfil dedicat WEB WRITER_PROFILE_MISSING, l'històric i conciliació PAY/SIF. La lectura Moodle també requereix les connexions DEV actual i antiga ja aprovades i configurades; sense elles el modal no afirma cap accés. No s'han modificat credencials, flags ni dades, cap desplegament o migració. Criteri NO GO operatiu fins a provar l'execució i recuperar els resultats reals de WEB/PAY/SIF/FAC044/Moodle/correus.
