# UC-015 / UC-128 · Revocar només el nonce del PACK corregit després de 422

> **Estat: CODIFICAT EN #1006, no a main / NO-GO de publicació.** No es canvia l'estratègia de sessions independents per IDPAG ni l'evidència fiscal congelada. **SUPERADA PARCIALMENT** la descripció del [dossier UC-015/34](34-uc128-pagador-longitud-unicode-2026-10-17.md) segons la qual totes les vies de recuperació de nonce ja eren segures: una correcció fiscal autenticada però invàlida podia deixar actiu el consentiment anterior.

## Defecte i solució propietària

`web/inc/PackBillingConfirmation.php` llegia una entrada de sessió de PACK, comprovava token/abast/CSRF i després feia `CourseBillingConfirmation::normalize`. Si l'entrada tenia un `confirmed.nonce_hash` vàlid d'una confirmació anterior i la nova correcció retornava un 422, el bloc `catch` tancava la sessió sense esborrar el `confirmed` anterior. Aquest nonce antic podia continuar passant `requireConfirmed` després que la persona hagués intentat corregir el destinatari.

**Correcció:** sota lock de sessió i **només després de validar CSRF/scope**, s'esborra `confirmed` en l'entrada de l'IDPAG pertinent:
- Sessió v1 d'una sola entrada: `unset($_SESSION[self::SESSION_KEY]['confirmed'])`.
- Sessions modernes per IDPAG: `unset($_SESSION[self::SESSION_KEY]['entries'][self::scopeSlot($scope)]['confirmed'])`.

Un error posterior tanca la sessió i manté l'antic nonce revocat. Una nova correcció vàlida genera un nonce diferent. Un CSRF forjat, token antic o altre IDPAG no pot revocar dades alienes. **No afecta cap CHARGE ja enregistrat ni es reescriu `SNAPSHOT_JSON`, `BILLING_*` o PDF; un intent SIF ja congelat conserva la seva política de reconciliació.**

| Fitxer | SHA nou | Commit |
| --- | --- | --- |
| `web/inc/PackBillingConfirmation.php` | `ec9f0bc423625f903ef0a4f710206cf521b47183` | `29304c50724c9e4f4f047480ec13c6994a41ed12` |
| `web/tests/uc015_pack_parallel_checkouts_test.php` | `d333ab9dde9b584a1cbde88ac129bfed3ea54ee9` | `a6509f01c5cc649ae2bd905ea1d3e3f223f260d7`, `5a4cc3b47ae45ff6ea578eedc6995fb7fbebac15` |

## Regressions i límits

Test PACK esperat **57 casos**: inicialització paral·lela de dos IDPAG, CSRF forjat no revoca A, error de província/correu amb CSRF autenticat sí que revoca A, B conserva el nonce, A pot reconfirmar amb nonce nou, el nonce antic no reviu, i el mateix contracte al format antic v1. L'última prova de conversió llegat→mapa usa el **nonce vàlid més recent**, no un nonce que ja havia estat revocat: evita una prova negativa trivial.

**PASS revisió estàtica dels blobs GitHub:** la revocació és posterior a `entryMatches/hash_equals` i anterior a la normalització; és específica de `scopeSlot`. La nova suite es conserva amb els tests previs.

**NO EXECUTAT:** `php web/tests/uc015_pack_parallel_checkouts_test.php` sobre aquest HEAD, suite PHP completa, CI remota amb passos acreditats, MySQL/locks, Redsys real, PDF/XML/AEAT/SMTP i hosting. El workflow read-only PACK run `39083189503` va reportar failure amb **zero passos del job**; no atribuir un FAIL de l'algorisme. [Matriu amb propietaris de #945](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc-128-postal-boundary-20261016/documentacio/04-casos-us/UC-128/22-revocacio-nonce-correcio-fiscal-422-2026-10-18.md) i [evidència JSON a #945](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc-128-postal-boundary-20261016/documentacio/05-proves-i-evidencies/UC-128/2026-10-18-revocacio-nonce-correcions-422.json) publicades al front #945.

**Coordinació:** #945 és propietària CURS/GRUP, #1006 PACK; el REGAL consumeix CSRF després de la primera confirmació i no té una segona correcció autenticada amb el mateix challenge. UC-069 s'ha integrat tècnicament per #1125, UC-087 per #1146 al nucli SIF, però UC-128 de PAY encara és DRAFT. Fiscalitat internacional IDOtro continua OFF; #856 no disposa de l'executor multireceptor complet.

**No merge, rebase, desplegament, FTP, DDL, dades reals ni flags.** L'UC-128 global continua NO-GO fins proves i integració autoritzada.

**Reintent de CI (18/10/2026):** sol·licitat un rerun del job read-only PACK run `39083189503` i GitHub l'ha acceptat. El nou job `117545324471` torna a finalitzar `failure` amb **`steps=[]`**. No hi ha cap pas PHP executat, de manera que la suite PACK de 57 casos continua **NO EXECUTADA**. Aquesta evidència no és un FAIL funcional del codi.
