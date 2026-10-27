# UC-080 — Preparació del circuit extern verificable (27/10/2026)

**Base exacta revisada:** `main@e9ef6ea38dc612a1b32ca40f6874dce5f9c0579c`. `main` ja conté les PR #1362 i #1369 per al circuit intern PDF/HMAC/custòdia/auditoria. Aquest increment no torna a tocar els seus serveis consolidats. **Codi nou només en `feat/uc080-external-access-grants-20261027`; NO MAIN / NO DESPLEGAT.**

## Implementat en codi, sense exposició pública

1. `ExternalDocumentGrantPolicy::authorize()` genera un `invoice_scope.invoices[UUID_FACTURA]=FULL` **només** quan hi ha simultàniament: identitat de servidor `UC102_VERIFIED` actual, subjecte canònic i binding idèntics al grant, tipus `PERSON` o `ENTITY_REPRESENTATIVE`, grant `ACTIVE`, no revocat, sense caducitat UTC, document i factura coincidents i —per a l'empresa— verificació i representació encara vigents. Cap `all=true`, email, IDPAG, rol d'Intranet o inferència de participant.
2. `ExternalDocumentGrantRepository` consulta per **SHA-256 del token opac i ID_DOCUMENT** i només retorna metadades, no el token; exigeix PDO estricte/autocommit, rebutja SQL silenciós i ofereix revocació idempotent `STATUS=REVOKED` amb `UTC_TIMESTAMP(6)`. El token ha de tenir 64 hex minúscules (256 bits).
3. `ExternalDocumentAccessService` exigeix els dos factors (token + identitat verificada), passa l'abast únic al servei canònic `InvoiceDocumentAccessService` i registra denegacions prèvies de grant sense document a `sif_audit_event` sense token, NIF, email ni ID fiscal inventat. El servei SIF existent manté l'auditoria i la verificació de bytes de documents coneguts.
4. `ExternalDocumentGrantIssuer`, intern i **OFF per defecte**, exigeix un operador HMAC amb rol explícit configurat, identitat UC-102/UC-126 actual, titular/receptor del NIF congelat de `factura.BILLING_NIF_CIF`, document `PDF READY/ARCHIVED` i TTL entre 60 i 86400 segons. Fa `INSERT` de hash + `sif_audit_event` en una sola transacció; lliura el bearer **només després de COMMIT**. No existeix cap API pública ni credencial d'issuer activada.
5. Migració nova `2026_10_27_000080_external_fiscal_document_grants.sql`: FKs sobre factura i document, hash únic, evidència d'emissió, binding individual, venciment, revocació i restricció de duplicat per mateixa evidència/document. **No executada en cap entorn.** Inclosa a l'allowlist PAY per a futura promoció selectiva, que no és una autorització de desplegar.

## Regressions escrites i llançament de CI preparat

- `run-uc080-external-document-grant-policy-no-db.php`: positius de persona i representant; negatius d'identitat diferent, validació desactualitzada, grup/empresa aliena, caducitat, revocació, format d'expiració, representació caducada, document/factura aliens, scope global.
- `run-uc080-external-document-grant-repository-no-db.php`: token hash, no plaintext, errors `prepare/execute=false`, PDO silenciós, transacció reversible i revocació.
- `run-uc080-external-grant-issuer-no-db.php`: issuer OFF, rol d'operador, NIF fiscal, TTL, token retornat després de COMMIT, rollback davant error d'INSERT/auditoria/commit.
- `.github/workflows/uc080-document-access.yml`: lint PHP dels nous fitxers, els tres runners i control d'allowlist.

**Aquestes suites encara NO s'han executat sobre un checkout PHP real complet en aquest tall.** No atribuir PASS ni interpretar el workflow com a verificació efectiva; tests i integració de MySQL8 resten pendents. No s'han fet mutacions de dades fiscals.

## Allò que falta per poder declarar DESENVOLUPAMENT COMPLET (UC global)

1. **Contracte aprovat d'identitat:** UC-102/126 han de proporcionar una identitat UC102_VERIFIED verificable per servidor i una prova de representació revocable **a cada sol·licitud**. Sense això un booleà JSON o un username no són font de confiança.
2. **Canals i flux complet:** controlador d'issuer autenticat amb rols autoritzats, emissió amb prova de NIF/receptor, portal d'alumne/empresa amb sessió autenticada i token fora d'URL, CSRF/rate limit, revocació auditada i cap filtració entre receptors. Aquestes rutes encara **no existeixen**; la nova capa és un adaptador sense ús extern activat.
3. **Proves:** execució de les tres suites noves i totes les suites SIF/UC-078/080 conjuntes; proves reals MySQL8 d'atomicitat, carreres de revocació, HMAC interhost, PDF/QR i autorització efectiva amb subjectes reals de prova.
4. **Governança:** `DEC-UC080-GRANTS-EXTERNS-2026-10-27-02` està **PENDENT DE DECISIÓ**. És un prototip conservador i OFF; la petició de completar el cas no aprova automàticament rols/TTL/issuer públic. No es pot passar a `DESENVOLUPAMENT COMPLET` fins a resoldre aquestes dependències.

### Matriu d'estats

| Component | Documentat | Implementat codi | Provat PHP checkout | Verificat DEV/TEST | Desplegat |
|---|---|---|---|---|---|
| UC-080 intern PDF/HMAC/auditoria, ja a main | sí | sí | cobertura històrica acotada | no | no |
| Política + repositori + emissor + adaptador extern | sí (en branca) | sí, preparatori i OFF | NO EXECUTAT | no | no |
| Canal extern amb confiança UC-102/126 i gestió de grants | proposta pendent | NO | no | no | no |

**NO-GO:** cap merge o DDL d'aquest lot, FTP, activació, exposició pública, SMTP, AEAT o dades reals. No duplicar la implementació ja integrada de #1362/#1369 ni l'accés antic que regenerava PDFs.
