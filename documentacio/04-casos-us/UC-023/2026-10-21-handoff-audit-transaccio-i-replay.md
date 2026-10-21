# UC-023 — Revalidació del handoff i de la recuperació fiscal (21/10/2026)

**Resultat:** defectes de codi propis de la PR #929 corregits i regressions publicades. **No declarar F1 MANUAL operativa, ni UC global completada.** Sense merge, desplegament, FTP, flags, DDL, migracions ni dades reals.

## Font i abast fixats

- Repositori `orgmeriemprismacat-del/verifactu`; `main@e97d239b3d015990aad70b7411b7ee55629d55ae` en aquesta revalidació.
- Branca propietària `audit/uc023-id-insc-exact-20261015`, PR [#929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929), HEAD abans del document `b33fbc440788261cf7885bcf35b085194016a147` (OPEN/DRAFT, no merge). La comparació amb main indica 123 commits ahead / 170 behind: cal reconciliar abans de qualsevol integració, encara que els fitxers exactament tocats per #929 no col·lideixen en el contrast de canvis disponible.
- Consultats `AGENTS.md`, registre i protocol de decisions, DEC-FRAC-2026-10-11-01..06, README SIF, contracte de la #929 i els fronts #903 (consumidor), #1083/#1067 (fiscal compartit), #1145 (diagnòstic) i #1022 (SQL). DEC-INT-FRAC-2026-10-11-01 segueix **PROPOSADA / PENDENT VALIDACIÓ FISCAL**.
- El codi UC-112 integrat a main reforça comprovacions de Redsys i el registre de banc contra **factures ja existents**; `BankReceiptPaymentService` requereix invoice allocations i `INVOICE_PAYMENT`. **No és** una font independent atestada de primera fracció MANUAL sense F1. No el connectar a aquesta emissió ni inventar DS_ORDER.

## Defectes reproduïts/corregits a la mateixa branca

1. **Sobreposició de resultat no fiable.** Abans, `ManualFirstFractionAtomicHandoff` retornava `$issued + ['atomic_fiscal_postcondition'=>..., 'audit_evidence_verified'=>true]`. En PHP, `+` conserva la clau de l'esquerra. Un callback podia retornar `audit_evidence_verified=false` o `atomic_fiscal_postcondition='FORGED'` tot i que el comprovador hagués passat. Ara el handoff **sobreescriu** aquests dos camps només amb el resultat de la comprovació precommit. Reproducció PHP 8.4.24 amb `php -r`: PASS — el patró antic conserva els valors falsos i l'assignació explícita els corregeix.
2. **COMMIT ocult durant auditoria o postcondició.** L'anterior seqüència comprovava el SAVEPOINT després del callback fiscal, però no després del registre d'auditoria i les postcondicions. Ara reancora un SAVEPOINT original després del callback, i el verifica i allibera **després** de les comprovacions, abans d'intentar COMMIT. Això detecta un COMMIT+BEGIN encara que `PDO::inTransaction()` retorni true.
3. **Excepció després d'un COMMIT ocult.** Si l'auditoria o la postcondició feien COMMIT+BEGIN i després llançaven un error, el catch anterior podia retornar l'excepció original (potencialment 409) com si els diners no s'haguessin assentat. Ara, mentre existeix un SAVEPOINT de propietat, el catch en comprova la supervivència; si no és recuperable, fa rollback best-effort de l'eventual nova transacció i retorna **503/RECONCILE**, mai una instrucció de nou cobrament. Un rollback reeixit de la nova transacció no prova que el COMMIT anterior no existeixi.

**SUPERADA PER aquesta revisió (en branca):** la validació anterior del contracte que només seguia la transacció fins al callback i deixava al callback l'autoritat sobre els camps de resultat. No s'ha tocat `InvoiceService`, `InvoiceRepository`, Redsys, el writer de fons o la #903.

## Fitxers i evidència

- `sif/src/Service/ManualFirstFractionAtomicHandoff.php`: control de SAVEPOINT i resultat únic de la verificació.
- `sif/tests/run-uc023-first-manual-atomic-handoff-no-db.php`: regressions de callback amb estats forjats, auditoria COMMIT+BEGIN, postcondició COMMIT+BEGIN i les dues variants **COMMIT+BEGIN+THROW**.
- `sif/tests/run-uc023-first-manual-atomic-offline.sh`: inventari de **197 casos esperats** (100 postcondició + 16 integritat de registre + 31 auditoria + 35 handoff + 15 DB).

**PASS executat aquí:** microreproducció PHP real de la precedència d'arrays; **8/8 comprovacions estàtiques** dels fitxers GitHub publicats, incloent camps sobreescrits, ordre dels SAVEPOINT i presència de les noves regressions. **NO EXECUTAT en aquest tall:** runner PHP complet de 197 casos, PHP lint dels fitxers sencers, tests MySQL8, 2 sessions, HTTP/HMAC, banc, emissió fiscal, cadena/AEAT/PDF/QR, WEB, correus, PRE/PROD. Els PASS anotats als dossiers previs pertanyen a SHAs previs i no s'hereten automàticament.

Ordre de verificació sobre checkout complet quan hi hagi un runner fiable:

```bash
bash -n sif/tests/run-uc023-first-manual-atomic-offline.sh
bash sif/tests/run-uc023-first-manual-atomic-offline.sh
php sif/tests/run-uc023-first-manual-source-factory-no-db.php
php sif/tests/run-uc023-first-manual-evidence-gate-no-db.php
```

El runner principal és només offline i no autoritza esborrar els 503 ni els flags de protecció. En un entorn sintètic aïllat MySQL 8 cal provar concurrència, ordre dels locks, fallada de callback i COMMIT ambigu, i acreditar que la font i l'emissor fiscal canònic real són compatibles amb el mateix PDO.

### Estat CI després de publicar el canvi

El workflow `UC-023 first manual F1 atomic offline` del HEAD `fabee8f15ece4c132f36949dd12a4923f69994a4` consta com **failure** (run `39574643413`). El job `atomic-no-db` (`119137011860`) retorna `steps=null`, i la descàrrega del log ha retornat `404 BlobNotFound`. **No hi ha evidència d'un test PHP executat ni d'una asserció concreta fallida**; classificar-ho com **CI FAIL / proves remotes NO ACREDITADES**, no com a regressió PHP reproduïda. La revalidació semàntica local de la precedència d'arrays és independent d'aquest estat.

## Bloquejos legítims de finalització

- Font bancària/comptable independent aprovable, immutable, signada i provisionada, amb esquema, permisos, custòdia, rotació i reconciliació amb moviments reals: **absent**.
- Mètode de l'emissor fiscal canònic MANUAL que treballi dins de la mateixa transacció del handoff, emeti F1+ALTA+CHARGE+assignacions+lot+coverage+claim, sense inventar Redsys ni duplicar un writer: **absent, propietat del front fiscal #1083/#1067**.
- Connexió amb #903, verificació conjunta contra el validador fiscal actual de main, E2E i variants del lifecycle #702: **pendent**.

**Codi propi de robustesa d'aquest lot: publicat en #929. UC-023 global: PARCIAL / NO-GO.** Cap merge, importació de BD, desplegament o activació autoritzada ni executada.
