# UC-025a — Contracte complet de recepció del diagnòstic IDPAG

**Data:** 21/10/2026. **Estat:** implementació pròpia de la PR #916 DRAFT; no fusionada, no desplegada ni activada.

## Fonts i canvi

- Main consultat: `ab6bed85cbab626661c80c9c4a422af69f9535a3`. Branca #916 abans de la correcció: `2b4a0166f26cd846bbbf2e0afbfd90c179a5c842`.
- #927 UC-086 i #976 release són fronts propietaris independents, sense cap fitxer modificat aquí. S'han consultat `AGENTS.md`, el registre i protocol DEC-GOV, DEC-IDPAG i els dossiers UC-025 00–18.
- La vista `/facturacio/comprovar-idpags/` i el POST `/ajax/alumnes/comprovarIdpags.php` acceptaven `HTTP 200`, `ok=true` i `diagnostic_only=true` sense verificar si la resposta contenia realment `candidates` o `snapshot`. Això podia produir un fals missatge de consulta completada al navegador; també existia risc de reexposar camps no esperats si el SIF canviava la projecció.

## Implementació C-025A-INTRANET-RECEIPT

`intranet/IdpagInspectionResponseGuard.php` (nou, només lectura) valida després de rebre resposta signada i **abans** d'enviar JSON al navegador:
- Els flags `ok` i `diagnostic_only` han de ser certs i `creates_payments/creates_invoices` falsos.
- Per `search_idpag_candidates`: llista ordenada i limitada, IDPAG decimal canònic fins BIGINT UNSIGNED, recompte d'inscripcions com a mínim 2, cursor estrictament ascendent i `next_after_idpag` igual a l'últim element quan existeix.
- Per `inspect_idpag`: identitat de resposta igual a la consultada; nou conjunt complet de nou fonts, amb un màxim de 200 registres cadascuna, `findings`, fonts truncades i classificació coherents; `bank_settlement_verified=false` i `sources_atomic_together=false`. No admet camps interns `SNAPSHOT_JSON`, `LAST_ERROR`, `RESULT_JSON`, `RECEIPT_KEY` o payloads crus.
- Una resposta parcial/incoherent genera **502**, sense afirmar que la consulta hagi acabat correctament, ni alterar la BD, el cursor, el SIF o la revisió.

El consumidor `intranet/ajax/alumnes/comprovarIdpags.php` només afegeix `require_once` del validador i la crida després de les comprovacions existents. No duplica el client HMAC, ACL, CSRF, repositoris ni el servei propietari del SIF.

## Proves

- Prova native PHP CLI 8.4.24 `php intranet/tests/uc025a-response-guard-no-db.php`: **21 PASS / 0 FAIL** (4 respostes vàlides, 17 manipulades/rebutjades). `php -l` dels dos fitxers: **PASS**.
- Prova executada sobre fitxers de treball locals amb hash Git comprovable abans de publicació; el contrast dels blobs publicats s'ha de registrar després de crear el commit.
- **NO EXECUTAT** HTTP real, navegador complet, sessions empresarials, MySQL, una resposta del SIF desplegat ni composició amb #927. El nou gate no equival a validació de dades bancàries ni certifica liquidació.

**SUPERADA PARCIALMENT** la suficiència dels tres marcadors HTTP anteriors; es preserven les fitxes 00–18 i la custòdia històrica. Cap merge, DDL, FTP, desplegament o flags autoritzats.
