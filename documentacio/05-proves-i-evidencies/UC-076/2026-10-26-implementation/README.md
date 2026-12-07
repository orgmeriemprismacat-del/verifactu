# UC-076 — evidència executable de la implementació

> **Tall anterior a la publicació concurrent UC-075. SUPERADA PER la
> [revalidació final del checkout conjunt](../2026-10-26-reconciled/README.md)**
> quant a fonts reconciliades, hashes i resultats finals. Es conserven aquí les
> proves de la implementació inicial i de la seva composició amb main.

**Codi fixat:** `240f4e18617e131b066f2c53de7eb47715002470` sobre el front propietari
#1316 a `404dfe239e5ec9ad9e8279b8d7bf524839007cde`. Main de contrast:
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.

PHP **8.4.27**, imatge local `verifactu-php:8.4`:
`sha256:8edcd39082e743ffa52e0c44b33d878e7ece2f522f3e839e00e0cd411ac070a6`.
Contenidors `--network none`, codi muntat read-only, només dades sintètiques.
No s'utilitza cap connexió o credencial de negoci.

## Prova nova del recorregut

```bash
php sif/tests/run-uc076-implementation.php
```

[run-uc076-implementation.log](run-uc076-implementation.log): **22 PASS / 0 FAIL**.
[workflow.log](workflow.log) és la mateixa bateria sobre la branca propietària;
el primer log indicat prova la composició amb main. No sumar-los.
[first-run.log](first-run.log) conserva el primer lot de 12 casos; no valida els
deu casos afegits després ni es presenta com a bateria completa.

S'executen els serveis PHP reals de font/mapper, proposta, aprovació, executor,
repositori, control i auditoria. S'usa PDO SQLite `:memory:` amb taules sintètiques,
transaccions, claus úniques i FK executades per SQLite. La fixture elimina
`FOR UPDATE` i tracta GET_LOCK/RELEASE_LOCK com un resultat sintètic: **no prova
locks nominals, aïllament, DDL, triggers o concurrència de MySQL**.

La creació d'aquesta fixture temporal no carrega migracions SIF ni modifica cap
BD existent. No s'executa `TestDatabase::fresh()` o el migrador de l'aplicació.

Cobertura: preview sense efectes; ordre aprovada immutable; quatre modalitats;
rebuig de SUBSANACION_RECHAZADA sobre una ALTA; prohibició de camps AEAT del
canal; permisos/flags; proposta modificada; estat AEAT/cua canviat; font absent,
hash de registre i snapshot alterats; actor/evidència/política/entorn/factura
incorrectes; rollback per SQL de control o auditoria; COMMIT abans/després de
durabilitat; ACK perdut de l'aprovació; replay d'aprovació i execució; resposta
SENT/REJECTED; cadena global amb una altra factura; normalització d'evidència.

Els COMMIT amb fallada s'injecten abans o després del COMMIT real de SQLite.
Les files resultants es consulten per comprovar si la transacció va quedar durable;
**no és una prova de pèrdua d'ACK TCP/MySQL**. El cas nominal comprova que factura
i ALTA original conserven totes les columnes, i valida el XML/XSD/hash del corrector.

## Regressió i composició amb main

[results.json](results.json): **14/14 runners amb exit 0**, executats sobre una
còpia temporal de main amb només els fitxers revisats de #1316/UC-076 superposats.
[composed-files.json](composed-files.json) fixa els **45 paths i SHA-256**.
És una composició de prova local: cap merge, source nova d'aplicació o desplegament.

- `run-uc076-offline.php`: **32/0**, 30 mètodes runtime sense BD i 2 contractes estàtics.
- `run-uc076-implementation.php`: **22/0** SQL SQLite descrits abans.
- 7 runners `run-uc074-*-no-db.php`: **7/7 PASS**, 74 casos segons els runners.
  El default verifier continua retornant 503; el workflow funcional injecta el
  verifier real. El contracte HTTP es prova com a parser/ACL PHP, sense servidor HTTP.
- 5 runners de consumidors compartits UC055/069/078/087: **5/5 PASS**,
  amb els mateixos límits de simulació dels seus logs.

Els logs individuals es conserven al mateix directori. No es modifica la sortida
capturada, inclosos espais finals de dades de prova. No sumar comptadors de
checks, mètodes, casos parametritzats i execucions repetides com si fossin E2E.

[lint.json](lint.json) i [lint.log](lint.log): **17 PHP del delta, 17 PASS**.
[composed-inspector.json](composed-inspector.json): inspector canònic de només
lectura, **931 PHP declarats, 0 absències i 0 errors de sintaxi** a la composició.
L'inspector no executa les funcionalitats d'aquelles 931 fonts.

El manifest conserva main i afegeix 18 fonts runtime revisades. La branca antiga
de #1316 no inclou onze paths nous de main aliens a UC-076: per això l'inspector
s'executa sobre la composició completa amb main, sense fingir que aquests paths
s'hagin promocionat en aquest lot o que la branca sola sigui una release autònoma.

## Procedència, publicació i pendents

[source-manifest.json](source-manifest.json): classificació individual, blobs,
SHA-256, origen i proteccions. Codi de l'auditoria #1325 conservat a la mateixa
candidata #1316; no hi ha un segon executor.

**NO EXECUTAT / ajornat:** suite MySQL destructiva, MySQL8/InnoDB/triggers/grants,
dos processos, transport/COMMIT de xarxa, HMAC/CSRF/HTTP/navegador reals, AEAT TEST,
SMTP, hosting i desplegament. Mermaid revisat com a font, sense render.
Cap merge, FTP, migració ni flag activat. Causes i rols reals requereixen la seva
configuració/validació; la pantalla del cas comú UC-074 correspon al seu front.

La CI remota s'observarà per SHA després de publicar; cap PASS local la converteix
en verda. Les fallades remotes anteriors continuen vinculades als seus HEAD originals.
