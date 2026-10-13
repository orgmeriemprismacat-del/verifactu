# UC-006 — integració incremental de components purs (13/10/2026)

Origen: PR #790, head `b7dd0b2202d0d79875d892d71189006de82da11f`. Aquest lot incorpora únicament dues classes pures i els seus tests: normalització de la decisió administrativa i projecció de deute de **només lectura**.

- Cap endpoint, flag, migració, worker, emissió F1, CHARGE o revocació d'enllaços activats.
- `GroupSchoolDebtReadModel::project()` retorna explícitament `can_commit_takeover=false`, `can_start_redsys=false` i `read_only=true`.
- A `GroupSchoolAdministrativeDecisionTest` s'ha separat la prova de tokens executables del guard de Redsys, perquè pertany al tram de runtime encara no integrat de #790. No s'ha convertit en un PASS ni suprimit el bloqueig de la font.
- Proves locals de la PR font són evidència històrica; aquesta extracció precisa verificació independent. Runner optatiu `php sif/tests/run-uc006-readonly-pure.php`.
- Resta a #790: guard de pagament, commit transaccional escolar, actor/ACL/CSRF, cross-DB, catàleg d'escoles, PAY, conciliació, DDL, E2E i decisió fiscal. NO-GO per activació i desplegament.

No substitueix el dossier funcional o la documentació pendent de la PR original. Preservació de blobs exactes per les dues classes i test del read model; test de decisió adaptat només per retirar l'assertion sobre el runtime no migrat.
