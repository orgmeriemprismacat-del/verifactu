# UC020b · Evidència nativa del provider i lliurament canònics

Codi **`9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`**, main incorporat a la candidata **`33f16191f1d8006c94a742e011ddd04162a02a90`**, baseline anterior **`e83617f55d7c16843ea2789dd9538d6fe27e23e5`**. PR [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317). [Dossier funcional/tècnic i límits](../../../04-casos-us/UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md).

- [Procedència, SHA i resultats](provenance-and-results.json): 49 fitxers d’aquesta continuació, blobs abans/després/main, proves assignades i estat; fotografia de les sis PR; preservació dels canvis entrants de main i dels paths protegits.
- [Taula de fitxers, SHA, prova i estat](files.md): els estats es refereixen exclusivament al codi executat en desenvolupament, sense hosting ni desplegament.
- [DOC-46](doc-46.log): `php sif/tests/run-uc020b-offline-suite.php` → **46/46 runners PASS**; serveis reals amb PDO sintètic, provider/CAS/finalitzador/lliurament/fence **117**, inspector **10**.
- [INTEGRATION-16](integration-16.log): `php sif/tests/run-uc020-integration-offline-suite.php` → **16/16 PASS**, preview **66**, saldo compost **67**, propietats **4000**.
- [UC116-12](uc116-12.log), [llista exacta](uc116-12-files.json): **12/12; 359 comprovacions PASS**.
- [EXTRA-7](extra-7.log), [llista exacta](extra-7-files.json): **7/7 PASS**; alta UC116 **26**, compatibilitat denegació **30**, custòdia UC112 **262**, DS_ORDER UC003 **11**, UC130 rutes **25** / fiscal **18** / launch **20**.
- [NODE-27](node-27.log), [fitxer/exit/stdout/stderr](node-27.json): **27/27 runners PASS**, `node <file>` des de l’arrel. Alguns són contractes estàtics/DOM amb dobles i ho identifiquen; no són navegador ni servidor.
- [PHP-LINT](php-lint.log), [110 paths exactes](php-lint-files.json): `php -l <file>` → **110/110 PASS**, inclosos els PHP rebuts del nou main i els d’aquesta continuació.
- [BASELINE-UC112-PARSER](baseline-uc112-parser.log): **fallada esperada de la baseline**, no del candidat. `git show e83617…:sif/tests/run-uc112-specialized-bank-reuse-no-db.php` i `php -l` del fitxer extret; el runner antic tenia un error d’interpolació de PHP. El candidat corregit executa les 262 comprovacions; no s’ha relaxat la custòdia bancària.

Les dues bateries amb llistes JSON s’han executat en processos PHP independents. Per reproduir-les amb PHP disponible, des de l’arrel:

```sh
php -r 'foreach(json_decode(file_get_contents($argv[1]),true) as $f){passthru(escapeshellarg(PHP_BINARY)." ".escapeshellarg($f),$s);if($s)exit($s);}' documentacio/05-proves-i-evidencies/UC-020b/2026-10-26-canonical-backend-and-delivery/uc116-12-files.json
php -r 'foreach(json_decode(file_get_contents($argv[1]),true) as $f){passthru(escapeshellarg(PHP_BINARY)." ".escapeshellarg($f),$s);if($s)exit($s);}' documentacio/05-proves-i-evidencies/UC-020b/2026-10-26-canonical-backend-and-delivery/extra-7-files.json
```

El runner documental desactiva el cURL natiu només en els dos tests que declaren un transport simulat; no fa peticions. Runtime: PHP **8.4.27**, contenidor sense xarxa (`--network none`), `SIF_ENV=test`, Node **24.19.0**. No s’han carregat credencials de negoci. Lifecycle només usa fitxers temporals sintètics; els tests de flags executen gates en processos aïllats i no canvien configuració operativa.

**MANIFEST**, inspecció física de només lectura: **1121/1121** paths `sifFiles` presents, cap duplicat; preservades les **1077** entrades SIF i totes les WEB del main entrant. Guard UC116 **52** dependències. Dels 49 paths protegits del tall inicial, **36** idèntics al main actual i **13** serveis adaptats explícitament; l’evidència els enumera. Tots els canvis entrants de main són idèntics excepte les dues unions documentades de registre/manifest. `original/`, `codi-drive/` i l’ownership UC130 són idèntics a main.

Els primers assajos van revelar fixtures incomplets: columna SOURCE_ID, mutex d’inscripció, SQLSTATE dels statements, UUID_OPERATION i context d’ordres dels dobles bancaris; s’han corregit, sense presentar-los com a bugs productius. Una comprovació nova d’absència de factura va intentar inspeccionar una aprovació sense executar abans el binder; el test es va corregir per seguir el recorregut real. Les execucions finals que hi ha aquí passen sobre les fonts finals del SHA indicat.

**Límits:** native offline amb serveis reals i doubles de BD/transport. No és prova MySQL, concurrència real, HTTP/HMAC/TLS/navegador, lliurament SMTP, Redsys, factura/PDF/QR/AEAT E2E, storage del hosting, purga/restauració real ni inventari de dades antigues. No GitHub Actions, DDL, flags/grants operatius, merge a main, FTP o desplegament.
