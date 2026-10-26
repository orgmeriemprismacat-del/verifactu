# UC-076 — Evidència final de la implementació per integrar a main

**97/97 runners PASS locals**, incloses 19 comprovacions UC-076 noves. [Resultats i ordres](results.json). Codi local `12bd18817ebd8aa9666166d7a459f5cf5d87c357`, arbre `274c6fc1b2cf8cb7e5feb875ac75a1a88270fe45`; composició exacta de la candidata compartida 2ad35a6 i main bf529eff. El SHA públic s'indica a #1332 i es verifica per igualtat d'arbre.

La primera passada combinada és **94 PASS / 2 FAIL**, preservada a [initial-results.json](initial-results.json): expectativa PDO antiga davant el guard 503 integrat d'UC020; arrencada Docker més lenta que la finestra de dos segons de la fixture HTTP. S'han executat les dues repeticions amb les comprovacions íntegres. El canvi del test comprova també el codi 503; rollback i recuperació es mantenen. Cap canvi al runtime després de la primera passada. No s'oculten errors ni es desactiven tests.

- Inspector existent: **1.031 PHP**, dependències completes i zero errors de sintaxi. Sintaxi dels dos tests modificats també comprovada.
- Procedència canònica: **190 binds / 2.007 fonts**, manifest històric i comprovadors intactes. Manifest additiu: 1.194 SIF / 128 WEB / 685 WEB-runtime; 967 PHP/SQL crítics inclosos.
- Builder existent només local: **2.822 fitxers**, `readyToActivate=false`, sense secrets ni dependències absents. Artefacte fora de Git, no pujat.
- CI observada a 2ad35a6: **40 FAILURE**; tres jobs mostren `steps:null` i sense logs URL. Cap PASS remot ni causa de codi acreditada; no rerun manual. Vegeu [observació](ci-observation.json).
- `git diff --check`: els bytes històrics UC047 ja integrats contenen espais finals; es preserven sense neteja fora d'abast. Increment propi net.

Reproducció: bateria compartida `documentacio/05-proves-i-evidencies/UC-075/2026-10-26-finalitzacio/run-local.py` amb PHP 8.4 + SQLite/DOM/cURL, Node/Playwright/Chromium; després `php sif/tests/run-uc076-common-closure-no-db.php`. El runner HTTP amb arrencada curta es pot executar amb Python i PHP dins el mateix contenidor sense xarxa externa. Les ordres Docker de l'evidència munten només codi/fixtures; no BD de l'aplicació ni secrets.

**Revisió estàtica:** contractes, rutes, procedència i lints. **Execució local:** serveis reals sobre PDO/SQLite sintètic, navegadors i HTTP/HMAC de loopback amb identitat/upstream simulats. **NO EXECUTAT/AJORNAT:** gate global #1309, MySQL/locks/concurrència/durabilitat/migracions, hosting/login/RBAC reals i TLS entre servidors, AEAT TEST/certificat/PDF/QR/SMTP/E2E. No desplegat, FTP, dades reals ni flags activats. Validació fiscal operativa pendent.

[Autorització de fusió](../../../../00-control/01-governanca/DEC-UC076-FUSIO-2026-10-26-02.md) i [dossier canònic](../../../04-casos-us/UC-076/12-tancament-implementacio-main-2026-10-26.md). La presència d'aquesta evidència a main i #1332 fusionada acredita integració, no posada en servei.
