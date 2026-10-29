# UC-010 — governança de configuració i versió del SIF

> **Actualització de desenvolupament 29/10/2026:** [implementació del canal i frontera de migració](2026-10-29-implementacio-panell-i-frontera-migracio.md). La candidata #873 reutilitza el gestor ja integrat per #814. El pas 15 de #1410 és una transició de trigger pendent de decisió, no un motiu per duplicar el panell. Sense SQL al hosting, flags, activació o desplegament.

**Tall revalidat: 14/10/2026. UC PARCIAL; NO-GO operatiu.**

El [dossier d'auditoria i consolidació del canal](2026-10-14-auditoria-canal-recuperacio.md) fixa l'abast, els SHA, el recorregut real, el contrast de procedència, les correccions i les proves d'aquest lot. No acredita la UC completa ni producció.

## Estat vigent d'aquest tall

`main` revisat: `78e6878c15b86092f80fc294c69df74a97a77d6c`. La PR #814 consta **fusionada** el 13/10/2026, merge `7008736953a67f96e3ed4699f65ad21dc483f954`, head `ffd2332efa8e74f5f5f0a3882fcbed6568e40c63`. El codi reconciliat UC-010/UC-011 ja és a main; no se'n dedueix l'aplicació física de migracions.

El llançador canònic ja existeix a `intranet/`, amb millores respecte de `codi-drive/intranet-actual/`. El gate compartit UC-008 continua desactivat per defecte i només admet DEV. La seva presència no demostra un canal autònom ni TEST/PRE/PROD disponibles.

El lot `audit/uc010-canal-recuperacio-20261014` corregeix la resposta i recuperació de `sif/public/sif/versions/app.js`, adreça el test al canal canònic i incorpora proves pures. És **implementació en branca**, no integrada pel fet d'existir aquest document. Resultat local: **25 proves Node + 12 PHP PASS**, més reproducció/correcció del literal PHP i sintaxi acotada. MySQL, HTTP real, navegador real i hosting: **NO EXECUTAT**.

## Històric i vigència

**SUPERADA PER aquesta revisió**, exclusivament quant a l'estat d'integració de #814, les rutes canòniques del llançador i el lot de recuperació: la presentació anterior que situava el hardening només a #212/#320 i afirmava que el llançador no s'havia consolidat. No se superen les condicions pendents de BD, backup, autorització, fiscalitat o entorn.

El [README històric fins al 13/10](README-historic-fins-2026-10-13.md) conserva **íntegrament el blob anterior** `948a6cc62c0c01f8ec0ac79c3561775eec998a10`, sense reescriptura ni canvi dels enllaços relatius. Els seus estats PR són els dels talls històrics, no l'estat actual.

Es mantenen, sense promoció ni acceptació en bloc:

- [Fitxa funcional i regles UC010-R](uc-010-fitxa-funcional.md), [casos/UML](uc-010-gestionar-configuracio-versio.md), [classes](uc-010-classes-actual-final.md), [seqüències](uc-010-sequencies-actual-final.md) i [activitats](uc-010-activitats-pagines-actual-final.md).
- [Consolidació #320/#474](2026-10-13-consolidacio-migrations-320-474.md) i el seu [manifest de procedència](2026-10-13-consolidacio-migrations-320-474-manifest.json). Les 88 proves que hi consten són antecedent, no reexecució d'aquest lot.
- [Gate i recuperació de migracions](02-gate-migracions-i-recuperacio-2026-10-09.md), [prova PDO històrica](03-evidencia-guard-pdo-aillat-2026-10-10.md) i [preflight de migracions](04-preflight-migracions-readonly-2026-10-10.md).

No s'ha fet merge, desplegament, FTP, migració, enviament de correu ni activació de flags en aquesta auditoria. El tancament funcional exigeix encara evidència d'entorn i validació de les dependències descrites al dossier nou.
