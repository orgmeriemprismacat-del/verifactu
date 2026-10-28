# UC-035 · Proves, configuració i verificació posterior · 28/10/2026

> **HISTÒRIC DEL PRIMER LOT — SUPERADA PARCIALMENT PER** [desenvolupament v2](04-desenvolupament-canal-intern-2026-10-28.md), [proves actuals](06-proves-desenvolupament-2026-10-28.md) i [publicació actual](05-publicacio-desenvolupament-2026-10-28.md). Les execucions i SHA següents corresponen al codi v1 publicat, no substitueixen l'evidència v2.

## 1. Resultats executats sobre les fonts candidates

Runtime: **PHP 8.3.6 natiu**, PDO SQLite **3.45.1**, Node **24.22.1** i Python 3. El binari PHP temporal no forma part del canvi. Els hashes Git blob/SHA-256 identifiquen les fonts de cada execució; no s'atribueixen PASS antics a la candidata.

| Suite/ordre des de l'arrel del repositori | PASS | FAIL | Què demostra |
| --- | ---: | ---: | --- |
| `php sif/tests/run-uc035-projector-no-db.php` | 35 | 0 | Projector complet, hashes reals, identitat/vinculació, BIGINT, privacitat |
| `php sif/tests/run-uc035-read-service-sqlite.php` | 78 | 0 | Classes completes de lectura/auditoria/HMAC amb PDO SQLite i fallades injectades |
| `php sif/tests/run-uc035-http-boundary-no-db.php` | 19 | 0 | HTTP real a loopback: gate/INI/mètode/mida/paquet incomplet; sense BD |
| `php intranet/tests/run-uc035-channel-no-db.php` | 61 | 0 | Gate, URL fixa, UUID i CSRF real |
| `php intranet/tests/run-uc035-client-contract-no-db.php` | 16 | 0 | Wrapper real, transport substituït per doble |
| `python3 intranet/tests/test_uc035_channel_http.py --php /ruta/php` | 105 | 0 | Pàgina/bridge/CSRF/client reals amb dobles d'identitat i transport |
| `node intranet/tests/run-uc035-browser-contract-no-db.cjs /tmp/uc035-ui.json` | 39 | 0 | JS real, DOM/fetch simulats; 33 casos + 6 DTO generats pel projector real |

**Total del lot: 353 comprovacions PASS, 0 FAIL en les suites anteriors.** No sumar separadament els 33 casos del Node runner sense fixtures: estan inclosos en els 39. Són comprovacions de diferent abast, no 353 E2E.

Per reproduir el contracte PHP → JavaScript:

```bash
php sif/tests/export-uc035-projector-ui-fixtures.php > /tmp/uc035-ui.json
node intranet/tests/run-uc035-browser-contract-no-db.cjs /tmp/uc035-ui.json
```

Els tests HTTP només obren `127.0.0.1`; la prova PAY usa una configuració sentinella que impedeix obrir BD. La prova Intranet substitueix el bootstrap d'identitat i el transport, no valida usuaris/rols/BD reals. Les fixtures SQLite creen taules sintètiques mínimes en memòria; **no executen migracions de l'aplicació**.

[Manifest de resultats](../../05-proves-i-evidencies/UC-035/2026-10-28-resultats.json), [resultats backend detallats](../../05-proves-i-evidencies/UC-035/2026-10-28-backend.json) i logs versionats sota la mateixa carpeta. La sintaxi i els enllaços locals es revisen separadament; no substitueixen la prova de comportament.

## 2. Fallades reproduïdes i conservades

| Moment | Resultat | Evidència i estat final |
| --- | --- | --- |
| Primer servei/claim | 65 PASS / 1 FAIL | INSERT ignorat al journal; corregit i cobert al 78/78 |
| Intent orfe abans del LEFT JOIN | 74 PASS / 1 FAIL | Warning absent; corregit i cobert al 78/78 |
| Auditoria alterada + secret blanc/padding | 75 PASS / 3 FAIL | Reproducció amb fonts invariants; corregit i cobert al 78/78 |
| Paquet sense autoload o JsonResponse | HTTP 500 buit en reproducció independent | Corregit; dos casos nous inclosos al 19/19 |
| Panell compartit UC009 | 0 PASS / 2 FAIL | **Pendent al front propietari**, no s'ha canviat aquell JS |

La suite existent del panell compartit, `run-uc009-prepared-browser-contract-no-db.cjs`, passa **15/15** sobre main. La sonda UC035 demostra que aquest PASS no inclou els dos casos de resposta tardana:

```bash
node intranet/tests/probe-uc035-shared-panel-races.cjs
```

Retorna exit 1 mentre el defecte persisteixi. És una prova deliberada de defecte conegut i no s'integra com un fals PASS de la candidata.

## 3. Cobertura de fallades i recuperació

Les suites de servei executen HMAC i repositoris canònics, no còpies simplificades del servei. Cobreixen tampering de cos/signatura/path/mètode/actor/rols/key/timestamp, antireplay 409, recuperació amb nou requestId, rols buits o denegats, UUID/camps invàlids, factura absent, límits de volum, SELECT/prepare/fetch fallits, PDO silenciós, BEGIN/COMMIT falsos o excepcions, ACK perdut després de commit, auditoria/claim ignorats o alterats i absència de mutació fiscal.

El projector prova factura intercalada amb una altra, hashes locals/Huella, anteriors globals, cap incorrecte, JSON corrupte i no finit, identificadors >2^53, ALTA/ANULACIO/SUBSANACIO, cues amb payload divergent, intents orfes/incoherents, SENT amb rebuig, resposta absent/contradictòria i dades privades de grup excloses.

La UI prova peticions simultànies resoltes fora d'ordre, tancament, errors, timeout, UUID retornat diferent, DTO incomplet, números amb pèrdua de precisió i valors maliciosos escapats. Les anomalies legítimes del projector es mostren amb FAIL. **No hi ha execució de navegador real ni verificació visual de hosting.**

## 4. Revisió estàtica i absència d'execució

| Comprovació | Estat |
| --- | --- |
| Main, decisions, dossiers, PR i comparació codi-drive/original | Revisió estàtica executada amb SHA fixats |
| Closure runtime SIF i columnes de DDL requerides | Revisió estàtica PASS; fonts existents, no schema del hosting inspeccionat |
| ACK MySQL `ROW_COUNT()` immediat després de claim | Revisió estàtica; no SQL intermedi a les crides PDO de consulta d'estat |
| Transacció REPEATABLE READ, PDO MySQL i concurrència MySQL | **NO EXECUTAT** |
| Recórrer HTTP → client HMAC real → PAY → MySQL en un únic E2E | **NO EXECUTAT** |
| Sessió corporativa, menú/apartats i rols efectius | **NO EXECUTAT** |
| Suite global UC009 amb reinicialització de taules | **NO EXECUTAT en aquest lot**, no modificar el runner de #979 |
| CI del commit de codi publicat `33586683f87909274945c70abdd9b36b75d4806b` | **26 checks FAIL reportats**; mostra de 3 jobs sense passos i log SIF 404. Execució funcional no acreditada; [detall de publicació](03-publicacio-i-ci-2026-10-28.md) |
| Hosting, FTP, AEAT, certificats, SMTP, migracions reals i flags | **NO EXECUTAT / NO AUTORITZAT** |

No s'extrapolen proves MySQL històriques de #1340 al nou lector.

## 5. Configuració preparada, no aplicada

[Plantilla inerta](../../../intranet/config/uc035-fiscal-audit.env.example). Cap fitxer operatiu s'ha editat.

| Peça | Condició posterior |
| --- | --- |
| `SIF_ENV` | Usar `development` o fixtures `test`; PRE/PROD/local bloquejats. `dev` passa algun gate però el validador compartit de credencials el rebutja: no és un valor de desplegament admès |
| `SIF_UC035_READ_ENABLED` | Default OFF. Només `1` l'habilitaria, després d'autorització expressa separada en ambdós processos |
| `SIF_INTERNAL_FISCAL_AUDIT_URL` | Intranet → `https://pay-dev.prisma.cat/api/fiscal-records/query.php`; fixed signed path, no URL del navegador |
| `SIF_INTERNAL_API_KEY_ID/SECRET` | Configuració privada existent; secret ≥32 bytes després de trim, coherent entre canals; no valors reals al repositori |
| `SIF_AEAT_READ_ROLES` | Allowlist explícita coherent a Intranet/PAY; buit denega. No concedeix grant/rol automàticament |
| Menú/sessió | Grant canònic de `/sif-registres-aeat.php`; validar sessió/refresc de permisos sobre el context real |
| Origin HTTPS | El servidor ha de reflectir correctament HTTPS; no es confien headers Forwarded aportats lliurement |
| Credencials BD | Separades per sistema/entorn segons SifDatabaseCredentialBoundary; no reutilitzar password fiscal a WEB/INTRA |
| Permisos BD de lectura | SELECT de fonts fiscals; INSERT+SELECT dels journals de seguretat/accés. No cal UPDATE fiscal ni DDL |
| Paquet PAY | Consolidar els cinc paths del delta al manifest propietari i verificar l'arbre complet abans d'instal·lar |

PAY carrega el seu loader privat existent abans del gate; Intranet rep configuració del procés/servidor segons el seu desplegament existent. No es promocionen INI privats o credencials legacy a directoris públics.

## 6. Dades i proves posteriors, en l'ordre ja autoritzat

La responsable ha ajornat l'accés d'entorn fins a completar compra i pujar ella el codi. Es conserva aquesta seqüència de [UC077/08](../UC-077/08-procedencia-candidata-i-validacio-ajornada-2026-10-26.md). **No es demana accés ara ni s'activa res per executar proves.**

Quan el front i l'entorn siguin autoritzats:

1. Consolidar manifest i descoberta; verificar tots els fitxers/DocumentRoot PAY pla, configuració privada, sessió, menú, Origin/TLS i privilegis mínims.
2. Inspeccionar schema/índexs/engines de les set taules i journaling en MySQL. Confirmar snapshot REPEATABLE READ i ROW_COUNT amb el mode PDO efectiu.
3. Preparar fixtures independents de dades reals: una factura amb alta/anul·lació/subsanació intercalades amb altra factura, una històrica, una rectificativa amb UUID diferent, factura de grup sense exposició de participants, resposta absent, acceptada, amb errors i rebutjada, REVIEW/UNCERTAIN/DEAD_LETTER.
4. Provar actor autoritzat, sense sessió, rol insuficient, menú absent/duplicat i intent d'accés d'alumne/tutor; cap elevació de permisos per UUID.
5. Provar cadena trencada, vinculació corrupta, lector amb esquema absent, error d'auditoria i commit/ACK perdut, simultaneïtat amb escriptura fiscal i recuperació només per nova lectura.
6. Verificar UI real i dues carreres de resposta al panell propietari; reconfirmar que el nou lector no emet SQL fiscal, SOAP, SMTP, PDF/QR ni ordres de retry.
7. Registrar el SHA desplegat, configuració efectiva sanejada i evidència. El resultat d'aquestes proves serà posterior, no una reetiqueta dels PASS locals.

La cerca ampla, exportació i verificació global exhaustiva són pendents de desenvolupament/contracte separats; l'entorn no els implementarà. Un criteri fiscal nou eventual continua **PENDENT VALIDACIÓ FISCAL**, sense bloquejar la consulta tècnica ja preparada ni inventar aprovacions.
