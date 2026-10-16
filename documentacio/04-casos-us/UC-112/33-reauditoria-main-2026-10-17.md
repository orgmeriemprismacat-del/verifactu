# UC-112/33 · Revalidació de main després del merge PAY-DEV GRUP

**Tall:** 17/10/2026, main `62939a416fcce1029a1275879a18b01fcc55bc5b`. Repositori `orgmeriemprismacat-del/verifactu`. **UC-112 PARCIAL**; aquest registre **SUPERADA PER** les afirmacions de dossiers 27/32 que descriuen com a absents del manifest PAY les vuit peces de recuperació.

## Canvi acreditat i codi pendent

El `sif/config/pay-domain-deployment.json` de main, blob `ae24f6b95d7f18f3984fab3423a0aab5cda584a2`, conté **888 entrades sifFiles** i ja declara els vuit fitxers d'UC-112: els quatre serveis Verified*, les dues CLI, l'helper privat i la migració additiva. Aquest és un **PASS de declaració de paquet**, no prova que s'hagi construït el paquet, aplicat la migració o habilitat les CLI.

Els blobs canònics següents encara no incorporen els deltes de les PR propietàries:

| Peça | Blob main exacte | Branca propietària |
| --- | --- | --- |
| `RedsysGroupPaymentIntentService.php` | `23f019d41060a96517bb6ef98cc5192047c6617b` | #976: opt-in de retirada duradora, data UTC estricta, DS_ORDER literal |
| `RedsysPackPaymentIntentService.php` | `fd3acea2b09ab81a5836b5e419685b688381cb32` | #856: exclusió per PACK/IDPAG/FOR UPDATE, reús estricte |
| `VerifiedIntentRetirementService.php` | `6e2ca59e8f9e8cc1ae9a2f76de3ae591a954f988` | #976: relectura de cinc termes congelats i verificació de custòdia abans de replay |
| `RedsysPaymentIntentService.php` | `4c6af7971804e6a61b8742a035d6cc7db5e5b02a` | #852: reús amb SQL NULL històric distingit de data explícita invàlida |

## Contrastos i límits

- La comparació literal de blocs dels blobs de main verifica que cap dels tres hooks GRUP/PACK/relectura immutable consta encara en main. Les PR propietàries no són automàticament integrades per contenir el codi.
- El contracte de nova ordre requereix verificació bancària de tancament definitiu sense cobrament (DEC-UC112-RENEWAL-2026-10-16-01); no es creen factures, cobrament, inscripció ni nous drets acadèmics per aquest tràmit.
- La matrícula de DEC-UC106 continua persistent i la reserva universal UC-115 continua pausada. No proposar expiració acadèmica implícita.
- La fiscalitat multireceptor i l'assumpció escolar tenen fronts separats, sense GO de producció.
- `codi-drive/` i `original/` continuen referències immutables i no s'han tocat.

## Verificació executada en aquest tall

**PASS — comparació estàtica directa de fonts GitHub**: manifest JSON i vuit rutes declarades (9 comprovacions); identificació dels quatre blobs main i dels canvis absents. Els quatre gaps de runtime són **FAIL de contracte estàtic a main**, no evidència de cobrament incorrecte en producció. No s'ha executat cap runner PHP o prova MySQL d'aquest nou tall.

**NO EXECUTAT, ajornat a la fase de proves:** execució dels 34 + 29 casos PHP dels HEAD propietaris exactes, MySQL doble sessió/locks/rollback, banc extern, CLI --apply, Redsys signat, HMAC/HTTP, worker/factura/assignació, SMTP, PDF/QR, AEAT, construcció efectiva del paquet i DEV/PRE/PROD. Els runs CI sense passos/logs no es compten com a proves superades.

**Pendent principal de desenvolupament:** reconciliar les correccions UC-112 amb main de forma selectiva, sense substituir les millores recents de #1041 ni fusionar en bloc #976/#856/#852; documentar-ne proves del SHA resultant. **Cap merge, migració, deploy, FTP o flag s'ha fet amb aquest tall.**
