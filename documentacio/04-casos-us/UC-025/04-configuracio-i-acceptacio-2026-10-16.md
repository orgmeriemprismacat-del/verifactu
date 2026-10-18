> **VIGÈNCIA 18/10/2026:** les instruccions de composició amb #927 i la recuperació després d'errors transitoris s'actualitzen a [06-compatibilitat UC-086](06-compatibilitat-uc086-transaccio-unica-2026-10-18.md). **SUPERADA PARCIALMENT** la referència a l'antic HEAD i al conjunt de només quatre fitxers: ara cal incloure també `CommitOutcomeUnknownException.php`. Es conserva el procediment històric i els gates d'entorn.

# UC-025/025a — configuració i acceptació posterior

Cap valor aplicat, flag activat, dada importada o servidor modificat en aquesta feina. El codi es prepara per integrar; main no equival a hosting.

## Integració

1. Reconciliar #916 amb main i amb #927 HEAD ec980dd3f5818b4a9ee541d6adad5e7e6f2b25ab. La candidata #916 conserva la seva base antiga; no s'ha fusionat ni substituït el treball d'auditoria. Revisar separadament qualsevol avanç posterior.
2. No publicar cap arrel de repo ni codi-drive/original. INTRANET necessita les dependències de sessió/Connexio/Usuari/Text, client HMAC i noves peces d'aquest lot; PAY necessita les classes d'auditoria i servei completes.
3. Gates existents d'IDPAG persistent (#887) i schema/FK/permisos es comproven sense executar migracions. El dump històric del 13/10 poblat no és el writer nou ni una prova del nou circuit.

## Configuració efectiva a verificar

| Àmbit | Configuració requerida |
| --- | --- |
| Canal INTRANET | SIF_ENV development/test/preproduction/production; INTRANET_RECONCILIATION_ENABLED=1 només quan s'autoritzi |
| Host INTRANET | INTRANET_RECONCILIATION_EXPECTED_HOST igual al host del mateix entorn: intranet-dev/test/pre.prisma.cat o intranet.prisma.cat |
| Origen navegador | INTRANET_ALLOWED_ORIGINS amb l'origen HTTPS de la intranet; requereix Origin/Referer correcte i X-Requested-With |
| ACL | apartats.URL únic per /alumnes/pagaments/ i /facturacio/comprovar-idpags/; ROLS_VISUALITZAR no buit; ROLS_EDITAR de pagaments per càrrega TPV; sessió i rols vigents |
| Custòdia | INTRANET_TPV_EVIDENCE_ROOT: directori existent privat fora de DocumentRoot i de intranet, permisos restrictius i compte de procés amb lectura/escriptura; filesystem que admeti link atòmic sense overwrite; còpies de seguretat |
| PAY del canal | INTRANET_RECONCILIATION_SIF_ORIGIN amb https://pay-dev/test/pre.prisma.cat o https://pay.prisma.cat del mateix SIF_ENV; no prefix, query, usuari, port ni fragment |
| HMAC | SIF_INTERNAL_API_KEY_ID i SIF_INTERNAL_API_SECRET coherents al canal/SIF, rellotges sincronitzats i anti-replay disponible; cap secret en Git |
| SIF TPV | SIF_PAYMENT_RECONCILE_ROLES explícits; ruta signada /api/payments/reconcile.php coherent amb el consumidor |
| SIF IDPAG | SIF_IDPAG_INSPECTION_ENABLED=1 només amb autorització; SIF_IDPAG_INSPECTION_READ_ROLES explícits; ruta signada fixa /api/payments/idpag-inspection.php |
| SIF DB | connexió fiscal canònica amb dret d'INSERT audit/reconciliation i SELECT fonts; cap dret de mutació fiscal necessari per aquests recorreguts |
| WEB des de PAY | SIF_LEGACY_DB_DSN/USER/PASSWORD apuntant a WEB del mateix entorn; compte SELECT-only; no JOIN entre hosts |
| Extensions/runtime | PHP compatible amb array_is_list/mixed, mbstring, iconv, PDO MySQL i TLS; sqlite i Python/Playwright només per proves locals opcionals |

Els exemples de hosts són una allowlist de codi; cap d'aquests valors acredita la configuració real. Els flags són OFF si no estan definits.

## Proves reproduïbles de desenvolupament

```sh
php sif/tests/run-uc025-contract-no-db.php
php sif/tests/run-uc025-workflow-no-mysql.php
python sif/tests/uc025-http-sqlite-test.py
node intranet/tests/uc025-browser-test.cjs
```

Per a composició amb #927, preparar una còpia verificada del seu HEAD amb els quatre fitxers (TransactionRunner, PaymentActionGateway, PaymentActionEventRepository i reconcile.php), i definir **només al test** UC025_TEST_UC086_SOURCE_ROOT. El runner no els instal·la ni els copia a l'aplicació. UC025_TEST_PHP_ARGS és un array JSON opcional d'arguments PHP per carregar extensions locals. La prova HTTP crea una BD SQLite sintètica temporal i arrenca un servidor local que s'atura en acabar; no és un import MySQL ni una prova d'entorn empresarial.

## Acceptació posterior autoritzada i controlada

- MySQL dedicat sif_test*: executar tests replay existents i la suite pertinent; provar col·lisió amb dues connexions, rollback d'item, lock timeout i commit ambigu. Cap intent econòmic ni reparació automàtica.
- Comprovar que #927 genera REQUESTED/terminal amb una sola causa per petició i que el reús apunta al mateix run. Si manca ledger, no retornar èxit.
- Sessions/ACL reals: 401 sense sessió, 403 rol revocat/CSRF/origen absent, 503 política/config absent; cap dada exposada abans d'autenticació.
- Export bancari sintètic del format real: validar les 13 posicions, encoding, estats i dates. Si la variant no concorda, adaptar el parser i afegir fixture abans d'usar-la; no inferir format pel nom CSV.
- CSV nominal, denegats, fraccions, refund, ordre amb zeros, duplicats de comanda, imports amb cèntim, source mismatch i raw hash/custòdia; reintentar mateixa revisió i iniciar nova després de canvi d'evidència.
- IDPAG compartit legítim PACK/GRUP/fraccions, càrrecs amb comandes diferents i mateixa comanda, font absent, cursor i truncament. No esborrar ni renumerar IDPAG des de l'inspector.
- Navegador/hosting: CSP, scripts/styles del mateix origen, dates/columnes, persistència del review_id davant error, cap HTML injectat, cap dada del test enviada a PROD.
- Banc independent: la liquidació, compte i comissions no es poden certificar amb el callback ni amb MATCHED. Les resolucions econòmiques han d'anar als fluxos propietaris amb aprovacions pròpies.

**Estats independents:** desenvolupat/documentat/provat localment en branca; integrat no, verificat al hosting no, desplegat no. El codi diagnòstic no és autorització de tancament global de la UC.
