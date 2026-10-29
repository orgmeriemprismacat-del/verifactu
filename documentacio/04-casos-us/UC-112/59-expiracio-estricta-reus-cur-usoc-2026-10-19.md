# UC-112/59 · Caducitat exacta en reús bancari CURS/USOC — 19/10/2026

**Àmbit:** implementació funcional de la UC-112, candidata selectiva [PR #1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), basada en `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Propietaris originals: CURS #1096 i runtime especialitzat #1098. Aquest canvi no modifica les dues PR propietàries ni `main`, només la candidata conjunta.

## Defecte

Els dos retorns directes `existingIntentResult()` (CURS) i `reuseUsocIntent()` (USOC_ALUMNE) comproven PENDING, identitat, snapshot, notificació i ara les cinc fonts bancàries. Però el bloc d'expiració:

```php
$expiresAt = trim((string) ($intent['EXPIRES_AT'] ?? ''));
if ($expiresAt !== '') {
    // només rebutja caducitat si hi ha data no buida
}
```

convertia en el mateix estat tres dades diferents: SQL `NULL` històric, camp absent i `''` explícit. En els dos últims casos es podia retornar un intent reutilitzable sense límit temporal fiable. El productor genèric de `main` ja discrimina aquests casos, però la via especialitzada no.

## Codi

S'afegeix un únic mètode privat `assertSpecializedReuseExpiry(array $intent)` i es crida als **dos** retorns d'intenció, abans de `idempotency_reused=true`.

- Rebutja camp `EXPIRES_AT` absent: `409`.
- Manté compatibles **només** les files històriques on la columna existeix i té valor SQL `NULL` (no inventa un nou venciment).
- Rebutja cadena buida, espais, tipus no textual, data malformada o caducada: `409`; les dates futures només s'accepten en format canònic `Y-m-d H:i:s` UTC.
- No toca `assertPrePayIntentReusable()` del wrapper PAY, que **continua exigint TTL**, ni amplia permisos de F-01/F-03 ni canvia el guard de cinc fonts, les factures o les assignacions.

S'han afegit al runner de banc `run-uc112-specialized-bank-reuse-no-db.php` **11 exemples** sobre el mètode real mitjançant `ReflectionMethod`, a més de **2 controls** que exigeixen la crida als dos retorns abans de qualsevol resultat de reús. Els exemples cobreixen SQL NULL, futur vàlid, camp absent, buit, espais, caducat, calendari impossible, format ISO no compatible, `bool`, `int` i data amb espai inicial.

## Estat

**IMPLEMENTAT EN CODI DE CANDIDATA, NO INTEGRAT A MAIN.** La lectura selectiva del diff i l'ordre dels guards s'han revisat; ni el runner complet ni MySQL/Redsys/AEAT, el checkout físic, els 12/37 subprocessos o entorns s'han executat en aquest canvi. No interpretar el nou test versionat com un PASS d'execució. Decisions conservades: `DEC-UC112-RENEWAL`, matrícula UC-106, UC-115 PAUSADA. Sense merge, DDL, flags, FTP, operació bancària ni desplegament.
