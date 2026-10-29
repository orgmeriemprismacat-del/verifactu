# UC-111 — finalització del handler de Secretaria i preparació de la revisió de merge

**Data:** 27/10/2026 · **Repositori:** `orgmeriemprismacat-del/verifactu` · **Branca propietària:** `fix/uc111-jasom-enrollment-atomicity-20261017` · **PR:** #1109.

## Què representava el 503?

La ruta `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` començava amb un `http_response_code(503)` i `return` **incondicionals**. Era una quarantena de seguretat, no una prova que el circuit de dues fases hagués passat totes les seves verificacions. Encara que WEB/SIF i el journal ja estiguessin codificats sota el `return`, cap petició real podia arribar-hi.

## Implementació real d'aquest increment

El 503 ara és la resposta **per defecte**, però no una instrucció incondicional que torni inaccessible el circuit després de la qualificació. Un nou helper pur `NoviceSecretaryRuntimeGate` verifica l'entorn i les portes. No obre sessions, connexions o transport.

| Entorn declarat a la intranet (`SIF_ENV`) | Condició necessària per passar el 503 |
| --- | --- |
| `development`, `test`, `preproduction` | `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1` i `SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=1` |
| `production` | Ambdues anteriors i **`SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED=1`** |
| Valor buit, `local`, desconegut o mal escrit | Sempre 503 |

Els tres flags són **OFF per defecte**. La contrapart PAY/SIF manté la seva autorització independent `SIF_NOVICE_SECRETARY_DECISION_ENABLED` i la verificació HMAC. Un operari no ha de posar `CUTOVER_QUALIFIED=1` només perquè aquests tests siguin verds: cal qualificar les dades, rols, índexs, certificats, xarxa i la prova funcional de DEV de manera separada.

Amb les portes apagades, qualsevol GET/POST/PUT acaba en 503 JSON amb `mutation_performed=false` i `notification_queued=false`, sense accedir a la sessió o a WEB/SIF. Amb les portes explícitament habilitades, els mètodes diferents de POST reben 405 abans d'autenticar la sessió. Un POST legítim segueix el recorregut:

1. Sessió recuperada amb `LegacyInvoiceReadContext::open`, origen i edició autoritzats, CSRF, rols.
2. Permisos verificats sobre els **objectes autenticats** `$secretaryUser` i `$secretaryIntranet`; la sessió conserva les representacions serialitzades i **no s'usa com a objecte**.
3. `requestId` canònic consistent INTRA ↔ SIF, memo lligada a actor/inscripció/decisió.
4. WEB JASOM i novell pendents, preclaim SIF durador abans del writer legacy.
5. Writer amb connexió WEB dedicada i `utf8mb4` confirmat, `SELECT ... FOR UPDATE`, CAS i COMMIT controlats.
6. Projecció SIF, confirmació de journal `OUTBOX_QUEUED` i prova `notification_outbox_queued=true` abans de cap resposta 200 i de guardar èxit a memo.
7. Si SIF retorna resultat incert després del commit WEB, el client rep error i el mateix requestId es pot recuperar amb lectura SIF; **sense segon writer WEB ni POST cec a un nou origen**.

Els errors funcionals ara conserven 403, 409 i 422 en el gestor central d'excepcions. Abans un `throw new Exception(...)` amb codi 0 podia substituir un `http_response_code(403)` per 503. Cap missatge exposa SQL, secrets o identitats.

## Cobertura reproduïda

Runners **incorporats a #1109**:
- `intranet/tests/uc111-secretary-runtime-gate-pure.php`: **69 PASS** (matriu d'entorns/flags + lectura de getenv).
- `intranet/tests/uc111-secretary-cutover-gated-http-test.php`: **16 PASS** (503 per defecte, production kill switch, 405 GET/PUT, absència de sessió, coherència estàtica del handler).
- `intranet/tests/uc111-secretary-offline-orchestration-test.php`: **18 PASS** (handler real amb dependències d'E/S simulades, bootstrap, 403, CSRF, confirmació SIF i recuperació).
- Cinc `php -n -l` del handler/gate/tres runners: PASS.
- Els fitxers del handler, gate, actor, memo i guard sotmesos a la prova de dos fases són els **blobs exactes versionats**; no còpies reimplementades.

[Registre detallat d'ordres, blobs, primer FAIL i execució PASS](../../05-proves-i-evidencies/UC-111/2026-10-27-secretaria-http-qualificat-offline.txt).

**Perímetre estrictament offline:** el writer, la connexió WEB, el servei de permisos i el client SIF s'han simulat en un directori temporal privat. No s'han provat MySQL 8, dues connexions reals, transaccions/locks, sessió real, TLS/HMAC real, SMTP, custòdia, ni el flux de pagament fins a factura.

## Estat de desenvolupament i bloquejos separats

Els cinc fronts de codi existents (#1018 staging HMAC, #965 custòdia, #1044 portal, #915 Secretaria, #1046 concessió) són ancestres de #1109 i tenen una única ruta canònica. Identitat, snapshots de preu i EXEMPT/E1 s'han mantingut. Aquest increment resol l'últim handler HTTP inassolible i la comprovació incorrecta dels objectes de sessió **en la branca**, sense activar-lo a cap hosting.

**Classificació del subflux Secretaria:** `IMPLEMENTACIÓ PROGRAMADA I PROVADA OFFLINE AMB IO SIMULADA`. No existeix un defecte de codi conegut en les proves acotades executades d'aquest subflux.

**Classificació de la UC-111 sencera:** `CANDIDATA D'IMPLEMENTACIÓ CONSOLIDADA, NO CERTIFICADA AL 100%`. La suite offline consolidada de totes les fonts del nou HEAD no ha estat executada en un checkout complet. Els workflows GitHub de la PR han informat `failure` amb `steps=null` i logs BlobNotFound; no és evidència d'error PHP concret ni un PASS. Tampoc hi ha validació MySQL 8 ni HTTP/HMAC/SMTP DEV. Per això es conserva la PR en revisió (DRAFT) i **no s'afirma MERGE READY final** sense checks obligatoris.

## Checklist de fusió (no de producció)

- [x] Main incorporat dins de la branca: contrastar `ahead/behind` abans de fusionar.
- [x] Fonts dels cinc fronts i dependències canòniques reunides a #1109.
- [x] Decisions fiscals i comercials existents respectades, nou gate condicionat documentat a `DEC-UC111-CUTOVER-CONDICIONAL-2026-10-27-04`.
- [x] Handler accessible sota portes estrictes i per defecte 503; permisos/CSRF/rol/journal/outbox revisats.
- [x] Regressions offline selectives de la porta i del recorregut de dues fases, sense E/S externa.
- [ ] `bash sif/tests/run-uc111-consolidated-offline.sh` íntegre en checkout del nou HEAD i tots els runners PASS sense SKIP inesperats.
- [ ] Revisió de regressions compartides entre WEB, INTRA, SIF, portal i ús real de l'outbox.
- [ ] Checks GitHub o evidència de suite alternativa completa, amb resultat reproduïble i causa de CI documentada.
- [ ] Revisió de fitxers modificats del nou HEAD segons `.github/PULL_REQUEST_TEMPLATE.md`, i autorització de merge segons polítiques del repositori.

La qualificació DEV i el **GO d'activació** són un pas separat: migracions, valors de secrets, schema/índexs/permisos, MySQL de dues sessions, domini TLS/HMAC, enviament SMTP de prova, custòdia i E2E. **Ni el merge eventual a main ni el flag qualificador es poden interpretar com a autorització per activar PROD.**

**Sense canvis de dades reals:** cap DDL, FTP, correu, dret concedit, pagament, document fiscal, webhook ni desplegament executat en aquesta tasca.
