# UC-117 — Motiu obligatori de RELEASE explícit GIFT

**17/10/2026. Codi implementat en PR #1092 DRAFT, no fusionat ni desplegat.**

El cicle `release()` de `CommercialEntitlementRepository` ja exigia transacció i event append-only, però acceptava un `reasonCode` buit o superior a la longitud del camp `commercial_entitlement_event.REASON_CODE` (`VARCHAR(80)`). Aquest error podia generar una traça inútil o un rebuig tardà de MySQL.

Ara es normalitza `trim/strtoupper` i es rebutja de manera explícita qualsevol motiu buit o amb longitud superior a **80 bytes**, amb `SifException::validation`, **abans** de consultar un replay `ACTIVE/EXPIRED` o d'actualitzar una reserva. El motiu de fins a 80 bytes vàlid passa per les comprovacions de causa/reason originals i per l'esdeveniment nou sense alterar les regles comercials. No es deriva un `RELEASE` automàtic d'un Redsys KO, timeout o caducitat de matrícula UC106.

**Evidència exacta:** `sif/src/Repository/CommercialEntitlementRepository.php` blob `1deeb4f6515f8a33443f79f66750e085686b5b4a`. Test de regressió incorporat a `sif/tests/run-uc117-gift-replay-wiring-no-db.php` blob `519ebf80169ff4bcf38f0a486168b9fe7ea06495`: motiu buit, només espais i 81 caràcters, amb cap nou SQL write. Contracte CJS complementari `sif/tests/uc117_gift_replay_wiring_contract.cjs` blob `910a13b7fe0c8dd14afcf7e8fede279422d5a613`.

**Verificació real en aquest tall:** lectura dels tres blobs GitHub i **5/5 condicions estàtiques correctes** (normalització abans de replay/UPDATE, longitud, denegació, ús del reason en la prova i en l'event). **NO EXECUTAT** el runner PHP complet del checkout, MySQL/InnoDB, dues sessions, CI funcional ni cap entorn. Cap prova estàtica s'ha presentat com un test de BD.

**Bloquejos globals:** #1052 UNIQUE/MEETING i #978 temporal/ACUM continuen fronts propietaris separats; la fitxa UC117 deixa pendents polítiques transversals de cancel·lació, restitució, transferibilitat i venciment. Per tant **UC117 PARCIAL / NO-GO**, sense merge a main, FTP, DDL, migracions, flags ni dades reals.
