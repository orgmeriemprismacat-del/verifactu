# UC-054 — Prova real dels errors de configuració del preflight

**Data:** 21/10/2026 · **PR integradora #1147** abans de la prova `64fbca92b8ff4d69976af4d7edb890f4054e4082`, OPEN/DRAFT i sense merge.

## Què s'ha completat a la branca

Al runner preexistent `sif/tests/run-uc054-config-preflight-bootstrap-no-db.php` s'han afegit sis subprocessos de regressió amb `SIF_AEAT_STALE_LOCK_SECONDS` invàlid: `1`, `59`, `0`, cadena amb espais, no numèric i overflow. També s'ha corregit el cas de variable d'intents buida al subprocess per utilitzar espais: en aquest host `proc_open` normalitzava cadena buida a absent; el cas `''` continua essent responsabilitat del runner in-process de configuració. S'esborra del mapa de variables heretades `SIF_AEAT_STALE_LOCK_SECONDS` per evitar contaminació dels altres casos.

**La política es manté:** el CLI ha de rebutjar un llindar inferior a 60 segons *abans de connectar a MySQL*, amb `ready_to_send=false` i error fix `CONFIGURATION_INVALID`; no altera el worker, els locks reals ni els enviaments.

## Proves executades de debò, delimitades

A PHP **8.4.24** s'han reconstruït com a fonts Git byte-exact el CLI `47b4fde37c66663bd4cdf1f575170bb8c1c53cab`, el runner `67e8b3599292c8816450c95d0a36b30609ed8f87`, la política `ce39ba08b85b9a66a7b2ed283a4e52b0c1e62015` i la fixture INI sintètica `dc97ac69a5b35206b506f22d2fbe27e354ed9c53`, contrastats amb `git hash-object`. `php -l` del runner i CLI PASS. **Runner 13/13 PASS, exit 0**, sense connexió externa.

**Limitació:** s'han utilitzat *dobles sintètics* per a `config/sif.php`, el carregador privat i `AeatPreflight`. El resultat comprova el tractament del CLI **exacte** davant aquests valors, però **NO és una execució amb totes les dependències reals del checkout**. També queden ajornats el runner sobre config canònica, MySQL/concurrència, AEAT TEST, HTTP/HMAC/rols/CSRF, SMTP i hosting. No es declara una suite CI verda si Actions falla abans de passos.

El fitxer de proves i el workflow existents continuen sent la font de regressió; **no s'ha creat una segona suite**. [Evidència JSON amb SHA](../../05-proves-i-evidencies/UC-054/2026-10-21-preflight-cli-stale-lock-offline.json).

**Continuen pendents:** ratificació de `PROP-UC054-QUEUE-HEAD-2026-10-18-01`, recuperació activa de locks d'UC-077/#922 i la integració de #1147 amb main. No merge, migracions, DDL, FTP, flags, secrets, SOAP ni deploy. **NO-GO PRE/PROD.**
