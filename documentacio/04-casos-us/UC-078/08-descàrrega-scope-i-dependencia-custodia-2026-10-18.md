> **SUPERADA PER la correcció propietària de #876 del 18/10/2026**: el defecte de symlink intern es manté com a **FAIL del blob anterior** `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5`, però ja hi ha correcció de codi **a la PR #876**, blob `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`, commit `fd87ccac6ea57346b81f6ca998f2e8f6d6a3b204`, amb runner `5d9ecb438f737c8de15e3b2fc844456950f0a6f0` i **17/17 PASS** reals en PHP 8.4.24. Baseline **11 PASS/6 FAIL**. [Evidència a la PR propietària](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc007-read-boundary-consolidation-20261014/documentacio/05-proves-i-evidencies/uc007-read-boundary-20261014/2026-10-18-private-document-symlink.json). **AQUESTA SUPERACIÓ ÉS DE CODI EN BRANCA**, no una integració a `main`, ni Go de descàrrega HTTP o hosting. #928 no copia `PrivateDocumentStore` i continua dependent de la promoció coordinada de #876, #921 i #923.

# UC-078 — Frontera de descàrrega i dependència de lectura privada (18/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu`. **Main del tall:** `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. **PR pròpia:** [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928), DRAFT, encara sense integrar. Aquest document continua els dossiers 01–07; conserva la traça i els SUPERADA PER anteriors. **No implica prova d'entorn ni desplegament.**

## Contracte i recorregut

1. **DEC-DOC-PDF**: la factura SIF persisteix el treball documental PDF dins la transacció fiscal; els errors documentals postcommit mai no reemeten una altra factura.
2. **DEC-DOC-RETRY**: la recuperació reutilitza exactament els bytes immutables de custòdia i comprova SHA-256/estructura; #696 (crash real) continua expressament ajornat.
3. **DEC-DOC**: el QR de compliment es valida rasteritzant/descodificant el PDF final custodiat; els tests de PNG o HTML no ho substitueixen.
4. **DEC-UC078-FORMATS-2026-10-16-01** (a #928, no encara a main): document lliurable = PDF amb QR incorporat; XML per als registres AEAT en el seu transport propi, sense factura XML de destinatari ni PNG QR independent.
5. **Descàrrega**: `POST /api/documents/download.php` autentica via HMAC, resol el rol intern, aplica `ResolvedDocumentAuthorizationPolicy` (FULL sobre factura, mai MINIMAL), consulta metadades i exigeix SHA del fitxer privat, auditant accés. El codi estricte de document_id continua a #923.
6. **Comunicació**: `NotificationMailComposer::readyInvoicePdf` consumeix un PDF READY i el seu hash; no s'ha creat cap enviador competidor a UC078.

## Codi incorporat a #928 en aquesta continuació

| Fitxer | Estat |
| --- | --- |
| `sif/tests/run-uc078-download-scope-no-db.php` | NOU, 15 escenaris amb la classe real `ResolvedDocumentAuthorizationPolicy` (sense DB ni HTTP) |
| `sif/tests/run-uc078-internal-role-download-no-db.php` | NOU, 8 escenaris amb `InternalInvoiceScopeResolver` + política real: permisos FULL/MINIMAL, escalada de scope falsificada, rols/actor/config invàlids |
| `.github/workflows/uc078-pdf-custody.yml` | ADAPTAT additivament: lint + execució dels dos runners; preserva tots els tests UC087 i els altres runners UC078 |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` / `InternalInvoiceScopeResolver.php` | JA A MAIN, blobs exactes; no modificats |
| `PrivateDocumentStore.php` | PENDENT DE CORRECCIÓ a #876; **no** duplicat |
| `DocumentRepository.php` / `DocumentJobRepository.php` | PENDENT D'INTEGRACIÓ a #921; no modificats |
| `DocumentDownloadId.php` i endpoint | PENDENT D'INTEGRACIÓ a #923; no modificats |
| Generadors de `codi-drive` i `original` | SUBSTITUÏTS per a nova emissió SIF, només fonts històriques immutables |

## Evidència real (separada de proves estàtiques)

[Resultats i SHA exactes](../../05-proves-i-evidencies/UC-078/2026-10-18-download-scope-and-store-symlink.json):

- PHP **8.4.24 CLI Linux**. `DocumentAuthorizationPolicyInterface.php@0078207355e5c70f2a0c8a4f76830e59721c670a`, `ResolvedDocumentAuthorizationPolicy.php@6a98804ccda22444475253631369e042809510ea`, `InternalInvoiceScopeResolver.php@9b684ed9da47c893265ac65fc1ebaf107f480f27` i excepció SIF verificats amb `git hash-object`.
- Runner `run-uc078-download-scope-no-db.php@8f21ed8743584e2675fb9b2aba53ffd5b684dbb0`: **15 PASS / 0 FAIL** i lint PASS. Verifica scope absent, no-array, UUID explícit, FULL/MINIMAL, factura aliena, global estricte i precedència de l'objecte.
- Runner `run-uc078-internal-role-download-no-db.php@9d40800cfa31185bd376f0f26ed51bc293e76cb9`: **8 PASS / 0 FAIL** i lint PASS. Verifica que rols autenticats resolen scope, que un scope FULL aportat externament no escala un rol MINIMAL i que un actor/rol no autoritzat falla tancat.
- **Total de la sessió: 23 PASS reals, no 23 proves HTTP.** Els PASS anteriors de custòdia i worker pertanyen a talls/SHA diferents i no es reutilitzen.

## Nou bloqueig real del front #876, reproduït

`PrivateDocumentStore::readVerified` de la PR #876, **blob** `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5`, accepta un symlink intern `alias.pdf -> real.pdf` quan els bytes i el SHA coincideixen; lectura normal PASS, control que exigeix 403 FAIL (exit 1). Prova amb la classe **exacta** i fitxers sintètics temporals, sense BD/HTTP.

A diferència del `PrivateDocumentWriter`, que rebutja els àlies, el reader comprova només la destinació canonicalitzada amb `realpath` dins de la mateixa arrel. **No s'ha demostrat bypass d'ACL ni accés a bytes de hash diferent**; el defecte és la manca de política física coherent de custòdia.

Notificat al front propietari: [comentari #6242684178 a PR #876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876#issuecomment-6242684178). **Pendent** que el propietari afegeixi el rebuig de symlink target/ancestres i passi el control negatiu. No crear implementació competidora.

## Punts que encara no es poden declarar PASS

- Integració de les PR **#876/#921/#923** i codi propi #928 a main amb autorització, i prova funcional conjunta sobre el SHA final.
- Suite PHP/MySQL real de job PDF, locks, lease, retry/error, registre READY i auditoria/autorització després de fusionar.
- HTTP amb HMAC, permisos/revocació d'objecte, client de descàrrega des dels canals i adjunts SMTP; això no es comprova amb el runner pur.
- PDF final desat: lectura òptica independent, hash, mida QR 30–40 mm, rectificatives i multipàgina; permisos de l'arrel privada fora de tots els aliases HTTP.
- Proves de crash #696 ajornades fins a TEST exclusiu, sense cap ús de DEV/PRE/PROD operatives.

**Estat:** codi i proves pròpies ampliades a la candidata. UC global **PARCIAL / NO-GO**. Sense merge, desplegament, FTP, SQL/DDL, flags ni secrets.
