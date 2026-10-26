# UC-076 — evidència pròpia de la candidata #1332 actualitzada

**Codi provat:** `2463ac38d02172d6665c044a431568495c358ba2`, checkout conjunt
net. Base candidata `fff23b69d13cfc0bbbf27d2b228605492c64052f`; main
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`; font #1316
`2ee892600b5adea43c48f55e31f81acf25d29fad`; font #1297
`17016214f71e90b0eaa3a065fe5babfab5690ba0`.

Les evidències anteriors dels propietaris són històriques. Aquest lot executa
les comprovacions al candidat real, sense overlays o shims. Després de les
proves només s'afegeix documentació/evidència i es restitueixen dos IDs UC
aliens del registre al valor de main; el runtime provat queda intacte.

| Estat | Verificació executada |
| --- | --- |
| **PASS 42/42 runners** | 29 suites UC-076/UC-074/UC-075/consumidors compartits, 11 runners AEAT del candidat anterior, contracte Node BIGINT i loopback HMAC UC-075. |
| **PASS 79 comprovacions dins les cinc suites noves del consumidor UC-076** | 38 SQL en memòria, 19 autorització/origen/CSRF, 7 sessió de fitxer, 4 gates i 11 DOM/fetch. Són part dels 42 runners; no s'hi sumen una segona vegada. |
| **PASS 15 escenaris Node AEAT** | JS real amb DOM/HTTP sintètics, incloent ID de cua BIGINT exacte per consulta i reconciliació simulada. No és un navegador o API real. |
| **PASS 40 lints** | PHP/JS modificats o promoguts respecte del candidat anterior. |
| **PASS 182 pins** | Checker UC-009 sense rebaixa de guards: 73 fonts (47 exactes / 26 adaptades històriques) + 109 auxiliars; prova estàtica de 503 i referència PROD OFF. |
| **PASS 3 mètodes estàtics UI** | `AeatIntranetUiContractTest`, només inspecció de fitxers; no s'invoca el test MySQL de `AeatOperationsReadRepository`. |
| **PASS inspector** | 938 PHP declarats, zero absències i zero errors de sintaxi; `production_authorized=false`. |
| **PASS builder existent, només local** | 2.710 fitxers seleccionats, font neta, `readyToActivate=false`, zero dependències runtime absents. Cap fitxer del paquet s'ha pujat/publicat. |
| **PASS preservació** | Totes les entrades del manifest de main i les línies no buides del registre preservades; orig/codi-drive/BD/configuració efectiva intactes. Cap merge commit creat. |

- [Ordres exactes, exits, versions, límits i logs dels 42 runners](results.json).
- [Matriu de procedència individual de 41 paths](../../../04-casos-us/UC-076/2026-10-26-integracio-candidata-fonts.json).
- [Sintaxi](lint.json), [inspector SIF](sif-inspector.json) i [pins/guards UC-009](uc009-provenance.log).
- [Contractes estàtics de la UI](aeat-ui-static.log).
- [Builder](builder.log) i [resum/hash del manifest del paquet local](package-summary.json).
- [Preservació, correcció del registre i invariància del runtime provat](static-consolidation.json).
- [Comprovació de links nous](document-links.json).
- [Recorregut, regla, composició i dependències vigents](../../../04-casos-us/UC-076/06-integracio-candidata-2026-10-26.md).

## Execució i separació de proves

PHP **8.4.27**, Docker
`sha256:8edcd39082e743ffa52e0c44b33d878e7ece2f522f3e839e00e0cd411ac070a6`;
Node **v24.19.0**. PHP s'executa amb `docker run --rm --network none --mount
type=bind,src=<checkout>,dst=/repo,readonly -w /repo verifactu-php:8.4 php <runner>`.
Tots els runners/arguments són a `results.json`; per sintaxi, `php -l` /
`node --check`. Builder: `node sif/scripts/build-pay-dev-overlay.cjs <sortida-local-nova>`.
Els logs es conserven literals, amb els espais finals dels noms de proves
d'ID no canònics; la comprovació de whitespace del diff els exclou.

Els casos SQL usen SQLite en memòria. Ometen `FOR UPDATE` i simulen locks
nominals; no proven locks/COMMIT de MySQL. El loopback del client és un servidor
PHP sintètic dins del contenidor sense xarxa externa: verifica la signatura i
la ruta/payload, sense SIF, AEAT o BD reals. Les sessions temporals es creen
i destrueixen dins del contenidor. Les inspeccions de pins, PHP i UI són
**revisió estàtica executada**, no escenaris fiscals o verificació d'entorn.

**FAIL final:** cap dels runners/comprovacions queda fallant. La comprovació
inicial de preservació del registre va trobar dos IDs UC canviats a `022` en
un commit anterior del front UC-076 (`58a3b04eb`); es restitueixen a `021`, com
a main. La prova abans/després queda registrada. No és una regla nova.

**NO EXECUTAT / AJORNAT:** gate global #1309; MySQL8/migracions i concurrència;
sessió/RBAC/menú/hosting reals; HTTP/HMAC/TLS entre servidors del projecte;
navegador real; certificat/AEAT TEST, PDF/QR/SMTP. GitHub Actions no s'utilitza
com a font d'aquests PASS. No s'ha fet deploy, FTP, enviament, activació o merge.

**Pendents de codi d'altres fronts:** connexió UC-076 a #1333, proposta general
#1296 quan pertoqui i bootstrap compartit PRE/PROD. **Pendents de decisió:**
`PROP-UC054-QUEUE-HEAD-2026-10-18-01`, causes/rols efectius i validació fiscal.
Conservar OFF, allowlists buides i les verificacions ajornades. Ni l'evidència
ni el paquet constitueixen GO o tancament de la UC.
