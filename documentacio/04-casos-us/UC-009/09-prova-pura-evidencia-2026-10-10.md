# UC-009 — Prova PHP pura adversarial de la custòdia AEAT (10/10/2026)

**Abast:** EvidenceVerifier::verify() i EvidenceVerifier::readVerifiedPair() en fitxers privats temporals. No envia SOAP, no obre la BD ni requereix certificat. La validació s'ha fet amb PHP CLI **8.4.24**, aïllat del servidor.

**Versions contrastades del codi executable:** sif/src/Aeat/EvidenceVerifier.php a **main** (blob **ab448cd3fa542480472163ee398d18665381bc09**) i a la **PR #316** (blob **3aa078028acb9212f20ea8e0e84b415e9d680698**). La PR #316 afegeix al resultat de readVerifiedPair() els camps environment, aeat_transport_mode, release_id i endpoint; **no** són el mateix fitxer. Cadascuna s'ha reconstruït de forma byte a byte i verificat el seu git hash-object abans de repetir les proves, sense modificar-les.

**Runner nou de regressió:** sif/tests/run-uc009-evidence-pure.php, SHA del blob de la còpia executada **fc5fe883f36c69a980ac2d90d3b5ce0ce2b1abf3**. No modifica run-uc009-tests.php, per evitar col·lisions amb la PR #313/#324.

## Com executar

    php -l sif/src/Aeat/EvidenceVerifier.php
    php -l sif/tests/run-uc009-evidence-pure.php
    php sif/tests/run-uc009-evidence-pure.php

Requereix només PHP CLI amb biblioteques estàndard, directori temporal amb escriptura i **suport de symlink** (per a dos casos adversarials). Genera un directori aleatori exclusiu amb permisos 0700 a sys_get_temp_dir() i el suprimeix al final. No toca fitxers reals de custòdia.

## Resultats executats localment

- php -l de la classe real: **PASS**.
- php -l del runner: **PASS**.
- **19/19 casos PASS (0 fallades) en main i 19/19 PASS a la candidata #316**: parella verificada, hashes exactes i aeat_acceptance_verified=false, resposta alterada, petició alterada, metadades orfes, parella incompleta, JSON invàlid, tipus HTTP invàlid, fitxer de fallada correcte/invàlid, symlink al fitxer o directori, identificador traversal, hash de resposta discordant i petició sense metadades.
- SHA de les dues versions de la classe i del runner comprovats contra els seus blobs GitHub exactes.

El resultat és **PROVAT/VERIFICAT LOCALMENT PER ALS CASOS PURS**, no pas prova de validesa fiscal o d'una transacció.

## Límits i dependències

La integració amb AeatEvidenceReconciliationService de la PR [#316](https://github.com/orgmeriemprismacat-del/verifactu/pull/316) continua **PENDENT DE MYSQL**. El servei comprova, a més dels fitxers, la taula aeat_submission_attempt ancorada, ENVIRONMENT, ENDPOINT_CODE, RELEASE_ID, endpoint, request hash i la resposta SOAP parsejada. Aquests vincles DB↔bundle **no es proven aquí**; tampoc permisos del panell o relleus entre workers. La PR #316 és apilada sobre la #313 (ledger) i la #324 prepara el preflight API; no s'han fusionat ni desplegat.

La verificació de fitxers no demostra acceptació AEAT: un hash correcte només acredita igualtat de bytes, i el response_http_status a les metadades no substitueix una resposta fiscal semànticament vàlida. La integritat de les metadades del bundle es corrobora amb el ledger a la reconciliació; no es considera prova independent sense aquest contrast.

**Estat:** runner de regressió PHP pur, sense canvis de comportament al SIF. CI HEAD, MySQL 8 i test real AEAT: **NO VERIFICATS**. PROD: **NO-GO**.
