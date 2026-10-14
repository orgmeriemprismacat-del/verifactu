# UC-108 · Tastet gratuït — dossier d'auditoria vigent

> **Revalidació del 14/10/2026, main `78e6878c15b86092f80fc294c69df74a97a77d6c`:** [consolidació de confirmació, recorregut real, procedència i pendents](17-consolidacio-confirmacio-i-recorregut-2026-10-14.md), [resultats i blobs provats](18-resultats-consolidacio-2026-10-14.json).
>
> **SUPERADA PER la fitxa 17, només per a l'estat executable i les rutes revalidades:** la lectura dels documents 00–05 que situava tot el handler desenvolupat a `codi-drive`, el token v2 pendent i els JS sense consumidors canònics. A main hi ha confirmació POST amb token, plantilles consumidores i una alta que retorna 503; el catàleg actual és de només lectura. Això no acredita un circuit d'alta ni desplegament.
>
> La fitxa 17 registra una correcció de seguretat candidata, amb impacte explícit sobre un format legacy manipulable; no aprova caducitats ni activa cap flag. **UC-108 continua NO-GO.** Les entrades datades següents es conserven com a cronologia, no com a certificació del HEAD actual.

**Estat funcional: NO-GO.** Documentació i helpers parcials validats; cap evidència de desplegament de la UC.

## Documents de consulta i evidència

1. 00-auditoria-i-fitxa-2026-10-09.md — fitxa completa, actors, quatre estats, comparació ORIGINAL/PRODUCCIÓ/DESENVOLUPAT/FINAL i B01–B10.
2. 01-uml-actual-final-reconciliats.md — classes, seqüències, activitats, dependències, complements de les PR #291/#310 i frontera backend.
3. 02-matriu-tracabilitat-i-acceptacio.md — acció per pàgina, fitxer, mètode, dades, prova i gate.
4. 03-validacio-contracte-post-2026-10-09.md — Uc108Validation i 20 proves unitàries (PR #291 integrada).
5. 04-transport-frontend-post-i-token-2026-10-09.md — correccions JS B02/B06, same-origin i 10 comprovacions estàtiques (PR #310 integrada).
6. 05-frontera-backend-post-2026-10-09.md — parser POST pur, 21 assercions, impediments del handler real i futures portes d'integració.

**Control global:** 00-control/04-auditories/uc-108-reconciliacio-2026-10-09.md.

## Referència de codi

- ORIGINAL: original/web/, no es modifica.
- DESENVOLUPAT HISTÒRIC: codi-drive/web-actual/, no assumir desplegament.
- NOU CANAL: web/Uc108Validation.php i web/Uc108SubmissionBoundary.php, sense connexió actual amb el handler; web/js1619773569/ conté scripts candidats, no referenciats per les plantilles desplegades.
- Proves: web/tests/uc108_validation_test.php, web/tests/uc108_submission_boundary_test.php, web/tests/uc108_frontend_contract_test.js. Runners independents per backend i frontend.
- FINAL: per implementar POST correcte, transaccions i idempotència MySQL, outbox, token v2 i confirmació, política de mailing/baixes UC-125, validació Moodle/secretaria.

**Criteri d'ús del dossier:** els diagrames ACTUAL descriuen codi estàtic del repositori i no són evidència de producció. Cap UC completada fins a proves HTTP/BD/SMTP/Moodle i gates CI/seguretat; cap desplegament automàtic.


7. 06-frontera-transaccional-i-proves-2026-10-09.md — frontera TX i bloqueig opac persona+tastet, 22 checks amb fake DB i gates per integrar MySQL real.

**Mòdul nou:** web/Uc108AtomicEnrollment.php i tests/uc108_atomic_enrollment_test.php. Runner canònic backend ampliat (validació 20 + parser 21 + frontera TX 22 = 63 assercions previstes; el conjunt s'ha de verificar en checkout/CI). No hi ha cap endpoint mutador connectat ni test de dues connexions MySQL.


8. 07-contracte-ruta-real-post-2026-10-09.md — correcció de regressió en el parser POST: el JS envia `/tastets/{slug}`, no `/inscripcions/tastets/{slug}`; 24/24 proves PHP i 11/11 checks JS.


9. 08-inventari-esquema-legacy-readonly-2026-10-09.md — eina CLI read-only de metadades MySQL, 13/13 tests, sense connexió real executada. Necessita usuari MySQL de només lectura, procedència i evidència per continuar el SQL adapter. 


10. `09-read-model-consultes-i-idempotencia-2026-10-09.md` — tres consultes SQL legacy de lectura, model de decisions conservador per INSC_CURS, 34 proves en PHP 8.4 amb fake DB. `CANDIDATE_UNVERIFIED` no autoritza cap alta.


11. `10-revalidacio-transaccional-doble-lectura-2026-10-09.md` — coordina preflight i reconsulta de ruta/curs/duplicat sota GET_LOCK i transacció. 32/32 proves amb frontera transaccional real i doble de lectura; mai autoritza INSERT ni acredita MySQL.


12. Prova de composició de classes reals `web/tests/uc108_composed_read_transaction_test.php`: 17/17 proves PHP; simula només MySQL. Complement de la fitxa 10; no acredita DDL ni concurrència real.


13. `11-classificacio-outcome-commit-rollback-release-2026-10-10.md` — errors observables de COMMIT/ROLLBACK/RELEASE_LOCK diferenciats, per impedir reintents cecs quan hi hagi mutacions. 16 proves noves + 22 regressions = 38/38 en PHP 8.4 local, amb BD simulada, sense producció.


14. `12-sessio-mysql-estricta-i-prova-dos-clients-2026-10-10.md` — adaptador `Uc108StrictReadSession` amb GET_LOCK/RELEASE_LOCK verificats, 48/48 proves fake MySQL, probe CLI opcional de dues sessions encara sense executar en MySQL real. NO-GO.


15. `13-prova-integrada-cinc-classes-2026-10-10.md` — integra cinc classes reals amb només MySQL simulada, prova de flux complet de lectura GET_LOCK/TX/RELEASE (**25/25** local, PHP 8.4). Sense INSERT ni go-live; MySQL real pendent.


16. `14-corregir-fals-positiu-prova-get-lock-2026-10-10.md` — distingeix contenció `GET_LOCK=0` d'errors/NULL al probe de dues sessions; 25/25 comprovacions locals. MySQL real encara no executat.


17. `15-prova-lectura-real-controlada-sense-alta-2026-10-10.md` — CLI opt-in de lectura MySQL amb document sintètic i cinc classes reals; `php -l` i bloquejos ACK/mysqli verificats localment. No s'ha connectat a MySQL real ni autoritza INSERT.


18. `16-indexos-uniques-global-vs-estat-nullabilitat-2026-10-10.md` — correcció de l'auditoria d'índexs: `UNIQUE(CURS,DNI,INSC_CURS)` no assegura unicitat global, i `CURS`/`DNI` nullables tampoc. Suite ampliada a 26 casos locals amb metadades sintètiques. No és una verificació de DDL real.
