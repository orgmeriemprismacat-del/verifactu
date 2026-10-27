# UC-118 + UC-091 — consolidació selectiva WEB/SIF (27/10/2026)

**ESTAT: DESENVOLUPAMENT CANDIDAT EN BRANCA; NO-GO per declarar DESENVOLUPAMENT COMPLET, fusionar amb main o desplegar.**

## Procedència immutable
- WEB UC-118/UC-087 i consentiment academic GET→POST: `fix/uc118-academic-get-post-freeze-20261027@c6ab674b99577671a8a128b840156e0864dc4f14` (PR #1365, després de #1328).
- SIF UC-091: `integration/uc091-sif-hardening-uc118-20261027@fcc69c7e0185f66875a79bfdc8b77d8a61212a62` (PR #1364, treball de la branca germana).
- Referència main consultada en el tall: `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. No s'ha fet cherry-pick indiscriminat sobre main ni s'han alterat les branques mare.

## Integració de codi real
- Es transfereixen **14 blobs exactes** de la germana UC-091: lector SIF, enriquidor, verificador fiscal, cinc proves, script gate i evidències/documents.
- `sif/config/pay-domain-deployment.json` és una **unió revisada**, no una còpia del manifest antic de la germana: **1.047 sifFiles / 137 webFiles / 698 webRuntimeFiles**, 0 duplicats. Es retenen explícitament els quatre helpers WEB nous (detalls acadèmics, clau de confirmació, credencials SMTP i codificador V1).
- `scripts/uc118-uc091-native-gate.cjs`: es conserva el gate WEB complet del HEAD UC-118 i s'hi afegeix `scripts/uc091-sif-native-gate.cjs`. Es corregeix el recompte PASS separat de les incidències de manifest; errors SIF fan fallar el gate conjunt.
- Es preserven la seqüència pre-IDPAG, el resum acadèmic autoritatiu, l'HMAC i el journal immutable; no s'ha canviat cap regla fiscal, tarifa, import ni política de cobrament.

## Verificació real d'aquest tall
- **Comparació estructural de manifests i contractes de gate** en V8: metadades coincidents, unió dels tres inventaris i presència de subgate + comptador PASS.
- **14 identificadors blob** contrastats per `fetch_file` abans de construir l'arbre d'integració.
- **NO** s'ha executat el gate complet PHP/Node en un checkout del nou HEAD ni MySQL8, HTTP/CSRF, SMTP o E2E. Els PASS de les PR pare continuen vinculats a aquells SHA i NO es fan passar per proves de la combinació.

## Bloquejos de tancament
1. Reconciliar selectivament la divergència amb `main` i les branques UC-016/UC-091 actives, comprovant que no es perden noves proteccions.
2. Executar `node scripts/uc118-uc091-native-gate.cjs`, `php -l web/DescompteGrup.php`, totes les proves natives i regressions; conservar sortida i SHA.
3. MySQL8 de dues connexions: snapshot RR, modificació concurrent de CURS/MES/ID_PREU i dates; diagnòstic real de precedència general/específica de `descomptes_grup.CURS/MES`, sense inventar-la.
4. Aplicar en entorn autoritzat la migració i permisos de UC091 i configurar `UC091_GROUP_QUOTE_HMAC_SECRET`; preflight fail-closed.
5. HTTP real GET→POST/CSRF, doble clic/recovery després de timeout, talls pre/post COMMIT, idempotència i SMTP. El volum síncron 6+4×N requereix prova/política d'outbox.
6. Verificar SIF/UC-016 amb saldo sota locks, `paid_before` i relacions GRUP/INSCRIPCIO; Redsys, qualificació fiscal i acceptació en WEB-DEV→PAY-DEV→SIF.

No s'ha aplicat DDL, enviat SMTP, realitzat cap cobrament, activat flags ni desplegat; no es declara fusió a `main`.
