# DEC-UC112-PRIOR-INTENT-DIAGNOSTIC-2026-12-31-01 — Diagnòstic i recuperació privada d'intents anteriors

31/12/2026. **Objectiu acordat per Meriem** («soluciona aquest problema»): la matrícula no ha de quedar indefinidament bloquejada quan caduqui la sessió; identificar la causa real i poder tramitar un nou intent de manera segura. No s'ha aprovat prescindir de la verificació bancària. Es mantenen DEC-UC112-RENEWAL-2026-10-16-01, DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01 i DEC-SIF-PANELL-RECUPERACIO-PAGAMENTS-2026-12-11-01.

## Evidència i correcció

DEV: dues respostes HTTP 409 a CREATE_SIF_INTENT amb UNRESOLVED_OR_EXPIRED_INTENT convertides incorrectament en un 503 genèric a la pàgina de checkout. La consulta SELECT de la responsable identifica un candidat PENDING vençut sense notificació. La correspondència és operativa, no prova que no s'hagi cobrat. CREATED_AT és DATETIME per defecte MySQL, EXPIRES_AT és UTC explícit. El portal bancari no està disponible. No es versionen identificadors ni evidències privades.

- Separar els motius de l'intent anterior: estat, ordre invàlida, termini nul, calendari invàlid i venciment real; continuar amb el mateix 409 i bloqueig. En el client PAY, classificar només respostes 409 amb missatges exactes de l'API autenticada (incloent el codi genèric antic), no altres errors. Un tipus de resposta no habilita reintents ni una ordre.
- Log privat DEV acotat al conflicte de CREATE_SIF_INTENT, IDPAG canònic després d'HMAC i ACL; no es retorna públicament, ni es registra DS_ORDER, DNI, tokens, PII o payloads. PRE/PROD i altres errors sense IDPAG. Preservar el transport DEV de 30s de la PR #2991 i el mirall/manifest.
- Executor CLI de recuperació existent: carregar primer configuració privada efectiva, restringir DEV/TEST i verificar l'esquema real abans d'executar el servei; actor configurat obligatori. Preview per defecte, APPLY explícit i controls originals. Això permet usar el cron privat quan el panell està desactivat, sempre amb prova bancària autèntica. Cap nova ruta HTTP, flag, excepció de permisos ni mecanisme de retirada.

## Operativa i límits

1. A DEV, buscar l'IDPAG/DS_ORDER exactes a redsys_payment_intent i comprovar les cinc fonts de custòdia, vincle fiscal i ledger de retirada. La manca de notificacions no és prova bancària.
2. Una vegada el banc confirma que l'ordre està irrevocablement tancada i impagada, conservar l'evidència privada. L'executor existent scripts/retire-verified-course-intent.php (CURS/USOC) / scripts/retire-verified-shared-intent.php (PACK/GRUP) accepta via STDIN JSON: ds_order, bank_verified_unpaid i bank_final_closed (només quan realment acreditats), evidence_sha256, bank_reference i verified_at UTC. SIF_RECONCILIATION_ACTOR es configura privadament. Preview sense --apply; només si elegible i autorització expressa, executar amb --apply. No exposar cap script per HTTP ni guardar proves al repositori. No programar execució automàtica de l'APPLY. Si el selector Comvive no admet stdin/arguments, mantenir pendent el desplegament de recuperació fins disposar d'una entrada privada autoritzada.
3. Reobrir el checkout habitual i validar una ordre nova sense cobrar, després de revalidar saldo i cobertura. Si hi ha pagament, evidència contradictòria o estat bancari incert, mantenir revisió i conciliar el resultat real.

**PENDENT:** consulta bancària automàtica real, incloent contracte oficial del banc adquirent, disponibilitat al terminal, autenticació i estat final no cobrable; no deduir-lo de resposta buida, timeout, sessió caducada o falta de callback. No implementar un endpoint de banc conjecturat. L'automatització transversal PACK/GRUP/USOC/REGAL és pendent, no acreditada en aquest tall. Sense impacte funcional INTRANET de gestió.

Validació: PHP WASM 8.4.29, 58 comprovacions noves de motius, UTC, HTTP 409, correlació DEV, ordre de gates CLI i mirall, 25 regressions UC112 CURS/USOC (inclosa custòdia de cinc fonts) PASS. Lint PHP dels fitxers canviats PASS. Proves de BD/MySQL, operació real bancària i FTP pendents. Cap canvi de runtime, migració, flag, factura, cobrament o retirada real. NO GO per al reintent concret fins a prova bancària.
