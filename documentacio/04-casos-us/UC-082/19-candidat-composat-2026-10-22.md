# UC-082 — Candidat composat només per a proves (22/10/2026)

**Naturalesa:** branca tècnica de composició, sense PR de fusió, sense actuacions a main, entorns, dades ni flags. Main congelat `0f26c771c20e01863a66637d59e715ebeece1566`. Cap propietari és substituït; tots els blobs s'han importat literalment dels HEADs que segueixen.

| Propietari | HEAD utilitzat | Funció |
| --- | --- | --- |
| #992 | `1079d9a3b499f1d7a7dd43310bcfc7018ef893e2` | coordinació, persistència, APIs, auditoria |
| #1027 | `bb2596bcafef2b54f2b31986db108610f2b93cca` | gate econòmic i decisió comercial |
| #926 | `4a1f8953a99445456ab48c2534a79a7b2c966904` | identitat offline i CLI |
| #918 | `f723e5361ac2b7db1eedcc3e4563f9b3dfe56afd` | lector/comparador i resolutor UC-053 |

## Integritat de la composició
- 117 rutes candidates abans d'afegir aquest dossier i el runner, incloent el registre de decisions refet **additivament** sobre el registre vigent de main, i preservant la DEC-UC082 ratificada.
- Única ruta repetida entre fronts: `sif/tests/run-uc082-recheck-predecessor-pure.php`, idèntic blob; no s'ha duplicat.
- Cap nou motor de pagaments, càlcul econòmic alternatiu, reparació fiscal, DDL o escriptura WEB. `codi-drive` i `original` intactes.
- #976 és propietari del manifest de release PAY i **no** s'ha copiat ni modificat en aquest candidat: la capacitat de desplegar segueix NO-GO.
- El codi de #918 és un HEAD congelat; treball concurrent posterior s'ha de revisar abans de consolidar-lo. Aquest candidat **no declara cap PR integrada en main**.

## Proves
Runner `sif/tests/run-uc082-composed-offline.sh`, que executa `php -l` i suites amb PDO simulats/fixtures de #992, #1027, #926 i #918. S'ha escrit per usar-lo des de la rel del repositori; no crea bases de dades ni activa flags. **NO EXECUTAT en aquest tall**, fins a disposar del checkout de GitHub dins un executor PHP; Actions ha mostrat jobs amb `steps=[]`.

La resta de proves d'entorn explícitament ajornades: MySQL 8/InnoDB, bloquejos en concurrència i múltiples sessions, autorització real HTTP/HMAC/CSRF, PRE, navegadors, Redsys/AEAT/SMTP, paquet PAY estricte i recuperació entre hosts. Els experiments de diagnòstic no acrediten conciliació global. `financially_verified_globally=false`, `can_resolve_economic_sentinel=false`, `uc082_complete=false`.

**Sense merge a main, desplegament, FTP, migracions, flags ni execució sobre dades reals.**
