# DEC-UC091-INTEGRACIO-MAIN-2026-10-27-01

**Estat: ACORDADA expressament per la responsable, 27/10/2026.**
**Origen:** encàrrecs consecutius «SI ESTÀ DESENVOLUPADA COMPLETA INTEGRA'L AMB MAIN», «REVISA I MIRA D INTEGRARLA» i «completa la implementacio fins a tenir-lo en l'estat DESENVOLUPAMENT COMPLET».
**Abast:** desenvolupar i integrar el recorregut ordinari UC-091 d'oferta GRUP acceptada a WEB, verificació comercial PAY/SIF sobre saldo bloquejat i intenció Redsys, conservant les decisions vigents UC-016, UC-087, UC-088, UC-107, UC-118 i UC-130.

## Decisió aplicada

Es promocionen els canvis compatibles UC-091/118 i el preflight UC-016 cap a una branca basada en el `main` actual, **sense fusionar el conjunt divergent de #1364 i #1370** i sense perdre els controls del tronc. La via d'integració preferida és PR petita des de `main` amb selecció de blobs revisats i conciliació explícita dels pocs consumidors compartits.

- La lectura d'oferta WEB requereix transacció RR, evidència HMAC i matrícula/edició/preu congelats. No s'admet pressupost aportat pel navegador.
- El productor PAY GRUP manté el wrapper de propietat UC-130, el comandament fiscal separable UC-088, validació de receptors i SIF-locked `paid_before` abans de `DS_ORDER`, savepoint/rollback i reús segur.
- El WEB conserva els controls d'identitat acadèmica UC-087, les reserves UC-107, els confirmadors i l'escapat HTML, afegint el resum acceptat UC-118/091 i l'enregistrament al mateix COMMIT.
- Els manifests compartits es modifiquen només de forma **additiva**, sense eliminar camins d'altres UC. El runtime UC091 es manté OFF per defecte en DEV/TEST i prohibit PRE/PROD.
- No s'introdueix cap nova regla de prioritat `descomptes_grup.CURS/MES`, multireceptor ni autorització fiscal implícita. Ambigüitats fail-closed.

## Alternatives i límits

**Descartat:** merge forçat de #1364 amb centenars de commits divergents, substituir en bloc `web/DescompteGrup.php` o `RedsysGroupPaymentIntentService.php`, i assumir que 214 proves de l'antiga candidata certifiquen la composició nova.

**QA**: mantenir issue de proves d'entorn/checkout complet després de publicar el codi. Diferenciar IMPLEMENTAT, PROVAT, FUSIONAT, VALIDAT i DESPLEGAT. L'ajornament de QA no autoritza habilitar flags, dades reals, migracions executades, SMTP, Redsys o AEAT.

**Traça:** PR #1364 (històrica), PR #1370 (conciliació WEB), PR #1372 (frontera UC-016), nova PR d'integració sobre `main`, i dossier `documentacio/04-casos-us/UC-091/06-integracio-main-2026-10-27.md`.
