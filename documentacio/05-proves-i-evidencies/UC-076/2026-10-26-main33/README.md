# UC-076 — evidència final de #1332 sobre main amb AEAT integrada

**Codi provat:** `89a4acf4d6cbc41786a8dc1c2eb5c5c08cee4fcd`.
**Main pare:** `33f16191f1d8006c94a742e011ddd04162a02a90`, inclou #1297
`147145f699cfdd7422bbfc366459c9a261995c40`.
**Font UC-074/075/076:** #1316 `2ee892600b5adea43c48f55e31f81acf25d29fad`.

El checkout era net, amb main com a ancestre, sense overlays o shims. Es
preserven les millores AEAT de main. Els PASS anteriors a l'avanç de main
pertanyen al seu SHA i es conserven al tall històric; no s'utilitzen per
certificar aquest codi. Els commits posteriors només afegeixen documentació/evidència.

| Resultat | Abast executat |
| --- | --- |
| **PASS 44/44 runners** | 29 suites UC-076/UC-074/UC-075/consumidors compartits; 11 runners AEAT existents; contracte Node BIGINT i HMAC loopback; dues regressions noves de main de capçal JSON exacte i error tècnic de lectura → retry limitat. |
| **PASS 79 comprovacions del consumidor UC-076** | 38 SQL en memòria, 19 autorització/CSRF/origen, 7 sessions de fitxer, 4 gates i 11 DOM/fetch. Incloses als 44 runners, no sumades de nou. |
| **PASS 80 lints** | PHP/JS modificats o promoguts respecte de main pare. |
| **PASS 190 pins** | 73 fonts + 117 auxiliars UC-009; mateixos guards de main, amb identitat del main revisat i pins adaptats explícits. |
| **PASS 3 mètodes estàtics UI** | `AeatIntranetUiContractTest`, inspecció de fitxers, sense `TestDatabase`. |
| **PASS inspector** | 939 PHP declarats, zero absències/errors, `production_authorized=false`. |
| **PASS builder local** | 2.711 fitxers de codi, font neta, zero runtime declarat absent, `readyToActivate=false`. Cap publicació/FTP del paquet. |
| **PASS preservació** | Totes les entrades del manifest i línies no buides del registre de main. Original/codi-drive/BD i configuració preexistent idèntics a main nou; cap merge commit propi. Config UC-074 nova amb defaults OFF/llistes buides. |

- [Ordres, exits, versions, logs i límits dels runners](results.json).
- [Matriu de 87 paths i resolucions de composició](../../../04-casos-us/UC-076/2026-10-26-integracio-candidata-fonts.json).
- [Lints](lint.json), [inspector](sif-inspector.json), [pins/guards](uc009-provenance.log) i [contracte estàtic UI](aeat-ui-static.log).
- [Builder](builder.log), [resum/hash del paquet](package-summary.json), [preservació i invariància del codi provat](static-consolidation.json).
- [Defaults OFF de la configuració UC-074 promoguda](configuration-defaults.json).
- [Reconsulta final de #1333/#1296 i dependència UC-076](external-front-review.json).
- [GitHub Actions després de publicar: FAIL sense passos executats als jobs inspeccionats](ci-observation.json).
- [Enllaços nous revalidats](document-links.json).
- [Regla, recorregut, fonts, recuperació i pendents vigents](../../../04-casos-us/UC-076/07-reconciliacio-main-33f-2026-10-26.md).

## Reproducció i límits

PHP 8.4.27, Docker
`sha256:8edcd39082e743ffa52e0c44b33d878e7ece2f522f3e839e00e0cd411ac070a6`;
Node v24.19.0. Cada runner PHP s'executa amb repositori read-only i
`--network none`: `docker run --rm --network none --mount
type=bind,src=<checkout>,dst=/repo,readonly -w /repo verifactu-php:8.4 php <runner>`.
Els arguments complets són a `results.json`; el builder és l'existent
`node sif/scripts/build-pay-dev-overlay.cjs <sortida-local-nova>`.

SQLite en memòria prova transaccions/FK/unicitat locals, però omet `FOR UPDATE`
i simula locks nominals. La signatura HMAC s'executa contra servidor PHP
loopback sintètic, sense SIF/AEAT/BD del projecte. DOM/fetch són dobles, no un
navegador. Les proves de sessió creen/destrueixen fitxers temporals dins del
contenidor. Lints, pins i contractes de fitxers són revisió estàtica executada.
Els logs són literals; conserven espais finals de noms de casos d'ID invàlids.
El diff de codi/documentació es revisa excloent els logs crus.

**Proves locals finals:** zero runners/checks fallant. S'ha corregit la deriva de dos IDs
UC aliens introduïda per `58a3b04eb`, restituïts al valor `021` de main; la
comprovació de preservació n'acredita el resultat. No canvia cap regla funcional.

**CI separat:** al commit publicat `6a61c5c06`, Actions informa 36 runs FAILURE.
S'han inspeccionat els jobs UC-009 audit/offline, UC-054 read-only i SIF:
tots quatre retornen `steps=[]`, sense URL de logs; una consulta de logs falla.
No s'hi ha executat ni reproduït cap error de codi. La causa no és exposada;
no s'inventa un diagnòstic ni es modifica codi/workflows per fer verd el status.
Els 44 runners locals continuen PASS al seu SHA i no són un PASS de CI.

**Regla actual:** la confirmació UC-054 integrada a main supera el bloqueig
antic atribuït a la proposta d'alertes. Tres intents totals per defecte;
resultat remot incert → REVIEW/UNCERTAIN, sense autoreenviament. No es canvien
llindars, capçal o reobertures. No hi ha nova autorització de merge/desplegament.

**NO EXECUTAT / AJORNAT:** gate global #1309, MySQL8/migracions/concurrència,
hosting/sessió/RBAC reals, HMAC/TLS entre servidors del projecte, navegador,
certificat/AEAT TEST, PDF/QR/SMTP. GitHub Actions no és font d'aquests PASS.

**Pendents de codi:** derivació UC-076 a la pantalla comuna #1333 i canal
compartit PRE/PROD, sense duplicar-ne els propietaris. **Pendents de configuració
i validació:** causes/rols efectius, política/versionat i validació fiscal del
tractament. Els flags/allowlists efectius són intactes i la referència AEAT
PROD continua OFF. La candidata no és UC-076 integrada a main ni UC tancada.
