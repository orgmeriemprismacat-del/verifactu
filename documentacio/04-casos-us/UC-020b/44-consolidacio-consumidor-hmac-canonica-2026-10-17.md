# UC-020b — Consolidació del consumidor HMAC canònic (17/10/2026)

**Repositori:** orgmeriemprismacat-del/verifactu · PR #973 · **no fusionada ni desplegada**.

## Contrast real de la implementació de branca

Un altre front ha publicat, durant aquest mateix tall, una implementació executable específica del consumidor UC-020b sobre la mateixa PR. S'ha inspeccionat i se n'ha preservat la propietat; cap segona implementació HTTP ha quedat activa en paral·lel.

- Endpoint de PAY: `sif/public/api/discount-sensitive/projection.php` — blob `f6f34fd22d4a687cbe60080246a578e7943abe13`. POST amb cos JSON acotat, entorn DEV i flag explícit, autenticació HMAC abans d'obrir WEB, identitat signada, errors públics neutres. No concedeix cobrament.
- Aplicació: `SensitiveDiscountProjectionApplication.php` — blob `51b15db0e37a63e80dac20044c26494bc8cc30c4`. Accions inspect, prepare, acknowledge, complete, reconcile i reconcile-notification. No pren preu, actor, rols ni decisió del cos HTTP; el preflight reconstrueix una proposta des de SIF i WEB, i les etapes d'escriptura tornen a validar dades i permisos.
- Autorització per expedient: `SensitiveDiscountProjectionCaseAuthority.php` — blob `5364c6dc16b2e753373be9607e7435506e36a167`. Reutilitza el registre de grants UC-116, però exigeix codis d'acció específics UC020B, rol explícit i concessió no caducada ni revocada. No converteix els grants de lectura UC-116 en permisos de preu.
- Fàbrica: `SensitiveDiscountProjectionServiceFactory.php` — blob `c22a3fb2b2c8d040733e6b8de7e9da1742e3cf73`. Les claus, el resolver d'oferta, la verificació de consentiment i el payment fence provenen d'un proveïdor privat de política comercial. En absència de configuració aprovada falla tancat.
- Configuració: `sif/config/uc020b-projection.php` — blob `9653042b1f5cf5af5288b0050119bff225cbc6a3`. No habilita producció ni inventa rols o descomptes.

**Els dos components alternatius creats en paral·lel en aquest tall**, `SensitiveDiscountProjectionRequestBoundary` i `SensitiveDiscountProjectionSignedActionRouter`, **s'han suprimit expressament**, juntament amb els dos runners associats. Eren redundants respecte del circuit ja versionat; no s'han suprimit ni reescrit els serveis canònics d'UC-116 o del pagament.

## Proves versionades i límits

La suite `sif/tests/run-uc020b-offline-suite.php` està reconciliada a **37 runners únics**, blob `ba2b31b393a2d44aed2d451704ff7c5e65b2dc9f`. El workflow offline `.github/workflows/uc020b-offline-no-db.yml` — blob `0c2ed47cb1077056fe584ec05d59c76b961e2fed` — exigeix exactament 37, i els tests canònics de ruta, configuració i permisos romanen inclosos.

**Comprovació efectuada en aquest tall:** lectura dels blobs reals de GitHub, comparació del contracte HMAC/autoritat/aplicació i verificació del nombre de runners. **NO s'han executat** els 37 runners, GitHub Actions amb passos acreditats ni cap servei HTTP, MySQL, SMTP, Redsys o AEAT. Per tant, **no es declara PASS de runtime** d'aquesta composició.

## Què falta sense inventar polítiques

La implementació de l'endpoint existeix; **l'activació continua NO-GO** fins a disposar del proveïdor privat d'oferta/consentiment/pagament aprovat, les concessions efectives per cas, el motor InnoDB WEB real, la retenció i les decisions fiscals documentades. No es cridarà al worker UC116_DOC per a una matrícula provisional INSCRIPCIO sense IDPAG. Les verificacions reals de DEV/PRE continuen ajornades.

**Estat separat:** implementació del consumidor i la composició **EN BRANCA**; integració a main no acreditada; verificació d'entorn no; desplegament no. Sense merge, FTP, DDL ni flags.
