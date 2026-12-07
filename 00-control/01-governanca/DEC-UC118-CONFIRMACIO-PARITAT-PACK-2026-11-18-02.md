# DEC-UC118-CONFIRMACIO-PARITAT-PACK-2026-11-18-02

**Data d'aprovació:** 18/11/2026. **Estat:** ACORDADA EXPRESSAMENT. **Responsable:** responsable de PrisMa.
**Font:** «això no està integrat a Prisma ni refà l'estil d'abans. Ja teníem un resultat d'inscripció. No fa falta que surtin les dades aquí. Podria sortir el mateix que en la confirmació de pack?»

## Regla visual
- La confirmació de GRUP reutilitza el mateix full d'estil pagamentGrup.min.css, la composició d-flex flex-column/container/row i els textos de confirmació, targeta i transferència del PACK. Conserva el shell real de header/footer compartit del WEB PrisMa.
- El títol és «Confirmació de la inscripció». El botó «Vull pagar ara» obre el checkout de pagament que ja existeix.
- No es mostra la taula amb curs, any, edició, participants, dates ni correu; tampoc una banda de resultat especial ni el segon botó «Torna a PrisMa». La comprovació de la matrícula continua al servidor.
- PACK pot mostrar formularis fiscals i import dins un checkout autoritzat; el rebut acadèmic GRUP no en mostra cap només per posseir gc2. El botó existent emet una invitació PAY independent després de verificar el journal i manté l'OTP, imports i Redsys del circuit original.

## Decisió que supera parcialment
SUPERADA PARCIALMENT la regla de visualitzar dades acadèmiques de DEC-UC118-GRUP-CONFIRMACIO-PAGAMENT-2026-11-17-01 i la proposta de resum de la secció 17/11 de CONFIRMACIO-GRUP-GC2-HASH-2026-11-16.md. La separació acadèmic/PAY, les URL gc2, el POST segur, no duplicació de cobrament i els controls fiscals continuen vigents.
Alternativa descartada: reutilitzar directament PagamentGrupAutomatic::mostrarPaginaConfirmacio() amb el token acadèmic. El component de pagament té un nivell d'autoritat diferent.

## Implementació, comprovacions i límits
- WEB: public/pagina_confirmacio_inscripcio_grup.php i public/js1619773569/mostrarConfirmacioInscripcioGrup.js; còpies privades PAY exactes i dos SHA-256 al release-manifest.json.
- Proves adaptades: uc087_group_confirmation_browser_pure.cjs, uc118_group_confirmation_hash_contract_test.cjs, uc118_group_payment_continuation_contract_test.cjs, uc118_group_prisma_original_layout_contract.cjs i run-pay-group-confirmation-mirror-no-db.cjs.
- DOCUMENTAT: sí. IMPLEMENTAT: en branca/PR. PROVAT: comprovacions estructurals, sense acreditar execució nativa de PHP/Node ni E2E. VERIFICAT HOSTING: no. DESPLEGAT: no.
- GO per al codi: revisió i fusió amb permisos. El desplegament requereix comprovació visual de PAY-DEV/WEB-DEV, cookies, botó, OTP i reobertura del mateix hash sense una altra inscripció.
