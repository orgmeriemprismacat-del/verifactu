# DEC-QUALITAT-VALIDACIO-LOCAL-SENSE-ACTIONS-2026-12-11-01 — Validació local sense dependència de GitHub Actions

**ACORDADA expressament per Meriem el 11/12/2026:** «deixa de comprobar per actions de github», i autoritza continuar la integració.

- No consultar GitHub Actions ni exigir-ne el resultat com a criteri de validació de les PR VeriFactu. No s'ordena desactivar workflows, modificar les proteccions de branca ni ignorar errors reproduïts localment.
- Prioritzar revisió de codi i dependències, regressions PHP/JS locals, contrast amb main i verificació funcional a l'entorn corresponent. No confondre integració de codi amb QA o desplegament.
- Per a #2167, es pot integrar la candidata amb el panell privat desactivat per defecte, després de revisió i les 42 comprovacions locals disponibles. Pendent validar les transaccions completes, MySQL, HTTP/CSRF/replay, autenticació real i Redsys abans d'activació i desplegament selectiu. No s'autoritza cap canvi de runtime, dades ni PRE/PROD.
- La decisió modifica únicament el criteri de consulta/validació d'Actions; no suprimeix les garanties fiscals, bancàries, d'auditoria o de release ni la separació dels estats.

Traçabilitat: #2167; decisió del panell DEC-SIF-PANELL-RECUPERACIO-PAGAMENTS-2026-12-11-01.
