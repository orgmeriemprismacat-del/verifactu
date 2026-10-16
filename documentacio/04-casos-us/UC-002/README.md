# UC-002 — Cobrament manual

**Estat global: PARCIAL / NO-GO.** Candidata activa: [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). No equival a codi integrat ni a autorització d'activació.

- [Implementació actual del canal ordinari, cerca i repartiment transaccional](2026-10-16-canal-ordinari-i-repartiment.md): components, regles, proves i bloquejos.
- [Projecció monetària WEB postcommit i recuperació](2026-10-16-projeccio-web-postcommit.md): projector per lots, handoff CURS, configuració i dependències actuals.
- [Reauditoria main, procedència i recuperació del resultat](2026-10-16-main-resultat-i-recuperacio.md).
- [Històric de la candidata: projecció, atribució i integritat](2026-10-15-reauditoria-confirmed-workspace.md).

La pàgina i els tres AJAX de cerca, detall i cobrament mantenen 503 incondicional. Els dos mutadors GET retirats mantenen 410. Cap flag els activa. No reprendre escriptures fiscals d'original/codi-drive.

Ordres de prova local (PHP amb mbstring):

```bash
bash intranet/tests/run-uc002-tombstones.sh
node intranet/tests/uc002-read-integrity-ui.test.cjs
python3 intranet/tests/uc002-http-boundaries.py
php sif/tests/run-uc002-net-capacity-offline.php
php sif/tests/run-uc002-ordered-enrollment-offline.php
php sif/tests/run-uc002-web-projection-offline.php
php sif/tests/run-uc002-web-projection-cli-offline.php
```

Les proves amb PDO simulat i HTTP a loopback no substitueixen MySQL 8, HMAC/sessió reals, SMTP, navegador ni PRE/PROD. La projecció WEB ordinària ja està implementada en candidata, desactivada i pendent d'entorn; no cobreix totes les variants ni dades històriques inconsistents. Continuen pendents notificació manual/modal, origen sense factura, circuits específics i integració. El probe separat de notificació retorna exit 3 KNOWN GAP. Els documents anteriors es conserven amb SUPERADA PER acotada i els seus límits.
