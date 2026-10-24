# UC-049 · Metadades fiscals validades abans de la lectura privada (24/10/2026)

> **ESTAT:** codi només a la PR #1188 DRAFT, sense merge, activació de flag, DDL, FTP, SMTP ni desplegament. Enduriment tècnic; cap canvi de destinatari, plantilla o autorització funcional.

## Incidència i correcció

L'entrada de `Uc049InvoiceMailInspectionService::inspect()` comprovava actor, document, factura i evidència immutable ALTA abans de llegir el PDF, però deixava per al `Uc049InvoiceEmailPreflight::inspect()` —després de `PrivateDocumentStore::readVerified()`— algunes validacions de metadades, concretament `ESTAT_FACTURA=ISSUED`, el número segur per a assumpte, la validesa del `BILLING_EMAIL` i la coincidència del correu sol·licitat. Això permetia una lectura privada innecessària (sense cap enviament SMTP) abans de rebutjar, per exemple, una factura `DRAFT` o un destinatari diferent.

Ara, després de `InvoiceDocumentSnapshotRepository::loadFrozen()` i de les relacions, però **abans** de `readVerified()`, l'inspector:
1. Rebutja una factura que no estigui `ISSUED` (409).
2. Rebutja número visible no apte per a l'assumpte (409).
3. Rebutja email fiscal buit, invàlid o fora de la longitud admesa (409).
4. Rebutja un correu sol·licitat diferent del `BILLING_EMAIL` congelat (403).
5. Rebutja el `HASH_FITXER` que no tingui forma SHA-256 (409).

La validació posterior de `Uc049InvoiceEmailPreflight` continua intacta i es repeteix sobre els bytes verificats: **no hi ha autorització nova** de receptor, ni outbox ni `send_allowed=true`. Aquesta comprovació de correu és una restricció de consistència, no una prova del dret del titular de la bústia a rebre una factura.

## Regresions escrites

- `sif/tests/run-uc049-invoice-mail-preflight-pure.php`: tres casos de fallada anticipada amb el PDF local retirat expressament. La factura `DRAFT` i el hash malformat han de retornar 409 i el destinatari espuri 403, **abans** d'intentar obrir custòdia. La fixture restaura el PDF després, i les altres proves preexistents continuen disponibles.
- `sif/tests/Contract/uc049-invoice-mail-boundary-no-db.cjs`: dos nous controls que revisen ordre i presència de regressions sobre els fitxers exactes.

## Evidència i límits del tall

- `main` de partida: `175bb506144a2b13223f310a83e5a79e8eb4536f`.
- Commits consecutius de #1188: `7724f3ed165cf2795d64b8e95ca76543f8cc6dd3` (servei), `8366194019ab3abe9a421e2dfb79c2e12d70516a` (PHP regressió) i `5525c501e0c7ba65bf6e53f9babae1f9261058eb` (contracte).
- **EXECUTAT:** contracte `.cjs` amb el codi exacte de cinc fitxers de la branca en un motor V8 i adaptadors `node:fs`/`node:path` només de lectura; **23 PASS / 0 FAIL / exit 0**. No confondre aquesta execució amb `node` natiu.
- **NO EXECUTAT:** suite PHP nativa del checkout complet, HTTP, HMAC/ACL d'entorn, MySQL, PDF final/QR, SMTP, prova E2E, GitHub Actions funcional i manifest/hosting. Les tres regressions PHP estan **escrites, no acreditades com a PASS**.

## Dependències que aquest canvi no resol

- #1017: el compositor de GRUP no ha d'afegir `UUID_FACTURA` al tram comú d'adjunts.
- #976: la composició PACK no pot atribuir a un alumne el dret de rebre PDF fiscal d'una empresa o d'un receptor diferent.
- #969/#1020 i altres fronts UC-058: motor d'outbox/SMTP, intents, conciliació i proves sense duplicació.
- Comanda d'enviament manual, comprovació de destinatari fiscal autoritzat, plantilla/versionat i connexió efectiva de la UC-049 al productor/consumidor: pendents de consolidació dins dels seus perímetres.
- Manifest PAY i revisió del paquet d'instal·lació: propietat transversal; no tocat.

**Resultat:** defensa anticipada addicional IMPLEMENTADA EN BRANCA i prova estructural superada; **UC-049 continua PARCIAL / NO-GO d'enviament**.
