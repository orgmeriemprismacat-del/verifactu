# Consulta alumne — acreditació de crèdits llegats i rebuts amb diferents IDPAG

28/12/2026 · AL-001, AL-008, AL-025 i FAC-044 · mode transitori.

## Crèdit monetari històric
1. El graf monetari actual ha de ser complet: crèdit creat per UC071 o cancel·lació nativa, consum exacte de lots, arrels CHARGE confirmades, aplicacions i devolucions compatibles amb el saldo original. No es dedueix titular del BILLING_PARTY.
2. En un PAY-DEV ja configurat, el custodi prepara l'abast privat amb el CLI existent (des de l'arrel PAY, amb permisos 0600 per a qualsevol sortida):
   ```bash
   umask 077
   php scripts/process-fac044-course-owners.php --prepare-legacy-credit UUID_CREDIT
   ```
   Retorna UNSIGNED_SCOPE, coverage i coverage_sha256. L'abast vincula el UUID, origen, import original, rebuts originals i el hash canònic de moviments, arestes i bindings natius. No genera crèdit, aprovació, ni signatura.
3. L'autoritat independent comprova els documents originals i el titular econòmic (i consentiment en THIRD_PARTY/ASSIGNMENT). Genera un registre amb aquests camps exactes:
   `schema=HISTORICAL_CREDIT_OWNER_V1`, `uuid_credit`, `coverage_sha256` del draft, `environment=development`, `key_id`, `provider`, `method`, `status=APPROVED`, `owner_type=PERSON|ENTITY`, `owner_ref`, `ownership_basis=DIRECT|THIRD_PARTY|ASSIGNMENT`, `ownership_evidence_ref`, `consent_evidence_ref` (null només si DIRECT), `source_evidence_sha256` SHA-256 dels bytes originals, `verified_by`, `verified_at`, `valid_until` (UTC amb sis decimals), i `signature` base64 de la signatura Ed25519.
   El missatge de signatura és el domini ASCII **FAC044 + NUL + HISTORICAL_CREDIT_OWNER + NUL** seguit del JSON canònic de tots els camps excepte signature (mateixa canonicalització recursiva que RefundRegistrationEvidenceVerifier::canonicalJson; no final de línia). Això no és una signatura UC028. La clau pública ha de ser una ja autoritzada per la política d'evidència d'aquest entorn, provider i method. La clau privada no entra a PAY. No s'ha creat cap clau.
4. Custòdia privada: `private/accounting-owners/UUID_CREDIT.credit.source` (document original, màx. 4 MiB) i `private/accounting-owners/UUID_CREDIT.credit.json` (registre signat, màx. 128 KiB). Fitxers 0600, directori no públic ni modificable per altres principals. Lector revalida bytes, dates, signatura, origen natiu i la totalitat del graf. Retirada del certificat de custòdia o status no APPROVED deixa de donar acreditació. No hi ha ingrés públic ni signatura des de PAY. Cal custòdia i separació de funcions ja establertes.
5. Cada crèdit de la cadena necessita la seva aprovació; canvi de propietari necessita ASSIGNMENT. La lectura no atorga reserva ni trasllat; l'escriptor continua exigint les seves aprovacions natives.

## Rebut comptable multi-expedient

```bash
umask 077
php scripts/process-fac044-course-owners.php --prepare-accounting-cross-idpag ID_INSC UUID_PAYMENT
```

Draft privat UNSIGNED_SCOPE, sense nous flags. Necessita el propietari de runtime i fence transitori existents. Verifica càrrec comptable confirmat i íntegre, sense DS_ORDER, en TRANSFERENCIA o MIGRACIO, membres CURS ordinari/PACK/GRUP acreditats, tots els lots i assignacions per factura i IDPAG real de WEB. Header IDPAG és un dels IDPAG aportats o null (mai substitueix els dels membres); no s'interpreta zero o un IDPAG aliè. Tots els membres i les famílies es bloquegen abans de llegir, es revalida la composició i no es projecta el saldo d'un altre alumne.

Custòdia existent `private/accounting-owners/UUID_PAYMENT.json`: esquema ACCOUNTING_RECEIPT_V3, uuid_payment, coverage_sha256 literal del draft, members objecte per ID_INSC. Cadascun dels seus vuit camps és el mateix que V2: enrollment_id, idpag, status, owner_key, proof_sha256, verified_by, verified_at, valid_until. Els IDPAG són els del membre, no els de capçalera. El custodi només incorpora aprovacions constatades. L'autoritat comptable configurada ha de confirmar que la prova encara és vàlida; els membres absents/revocats/caducats no es consideren aprovats, ni se'ls atribueix un altre propietari. La cobertura és completa encara que l'acreditació individual sigui parcial. No substitueix el productor TPV; els rebuts amb DS_ORDER continuen amb el propietari natiu.

V1 i V2 són retrocompatibles; l'adaptador de lectura marca V3 i crèdits històrics restringits. No es generen drets, cobraments, devolucions ni regularitzacions automàtiques. Rebuts amb partició incompleta, proves absents, USOC d'entitat o drets REGAL queden en REVIEW.

## Validació focal local
- PHP WASM 8.5.13: student-wallet-summary-no-db.php (157 assercions PASS), inclou V1/V2/V3, canvi d'IDPAG, acreditacions parcials, aïllament i rebuig d'evidències alterades; el runtime no té Sodium i comprova el rebuig segur. La prova positiva Ed25519 s'executarà on Sodium estigui disponible.
- PHP WASM: historical-compensation-fiscal-attribution-no-db.php (32 acumulades PASS); fac044-historical-credit-chain-sqlite.php (PASS, cadena, particions, reversions i conservació).
- Node: consulta-alumne-v12-row-wallet.test.cjs (PASS).
- No s'han consultat ni modificat dades reals. MySQL 8, signatura positiva amb Sodium, custòdia real, HTTP/visual DEV i desplegament NV.
