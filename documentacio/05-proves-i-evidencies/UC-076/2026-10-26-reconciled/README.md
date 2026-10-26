# UC-076 — evidència final després de conciliar UC-075

**Fonts:** codi `de479894352dc6b3d0e8036d987b1a198352bb9b`, base UC-075
`74c68f2ac2fe41f70fd0d4446c9455f7d9e5469f`, main
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
Aquest és el registre final de proves; l'evidència anterior a `2026-10-26-implementation/`
conserva el tall previ a la publicació concurrent d'UC-075.

[results.json](results.json): **24/24 runners PASS**, sobre el checkout conjunt
real, sense superposar fitxers. PHP 8.4.27 en contenidors `--network none`, repo
read-only; Node 24.19.0 per al contracte de navegador amb DOM/HTTP simulats.

- `sif/tests/run-uc076-implementation.php`: **22/0**, serveis reals i SQLite en memòria.
- `sif/tests/run-uc076-offline.php`: **32/0**, runtime sense BD i dos contractes estàtics.
- Set runners UC-074: **7/7 PASS**.
- Cinc runners fiscals UC-075: **5/5 PASS**.
- Cinc runners de consumidors UC055/069/078/087: **5/5 PASS**.
- Quatre runners PHP d'Intranet UC-075 i un Node VM: **5/5 PASS**.

Cada comanda i el seu resultat són al JSON i als logs d'aquest directori. No
sumar casos, asserts parametritzats, mètodes i runners com si fossin E2E.
Els logs conserven la sortida original, inclosos espais finals de dades de prova.

[inspector.json](inspector.json): **933 PHP declarats, 0 absències, 0 errors de
sintaxi**, inspecció estàtica de l'arbre actual. [lint.json](lint.json) fixa els
**21 PHP del delta propi, 21 PASS**, i [lint.log](lint.log) conserva el seu `php -l`.
[source-manifest.json](source-manifest.json) associa cada font pròpia amb blob/SHA,
base d'UC-075, main i proteccions. No hi ha canvis propis sota `intranet/`.

SQLite executa transaccions, FK i unicitat sobre una fixture temporal. El test
elimina FOR UPDATE i els locks nominals retornen un valor sintètic. La pèrdua
d'ACK es modela abans/després del COMMIT de SQLite, no a la xarxa MySQL.
Els tests UC-075 d'Intranet fan servir transport/dades sintètics i sessions
locals de PHP; no connecten al hosting, AEAT ni cap BD real.

**NO EXECUTAT / ajornat:** MySQL8/InnoDB, triggers/grants/dues sessions i locks
reals, HMAC/HTTP/CSRF/navegador reals, AEAT TEST i hosting. No s'executen migracions
d'aplicació, no s'activen flags i no hi ha merge, FTP o desplegament.
