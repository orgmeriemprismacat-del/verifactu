# UC-069 · Fallback central de l'emissor, TEST CLI sense bypass HTTP

**17/10/2026 — CORREGIT EN #852 / NO INTEGRAT / NO-GO.** La PR és `feat/f03-school-assumption-atomic-guard-20261014`, responsable de `sif/src/Service/InvoiceService.php`. Main revisat abans del canvi `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`; ha avançat durant la reauditoria. Les decisions canòniques, el guard i la persistència són de #944; #852 no els duplica.

## Defecte real i correcció

En la branca anterior, `InvoiceService::issueInvoice` feia:

```php
elseif (!in_array(strtolower(trim($environment)), ['test', 'testing'], true)) {
    throw SifException::forbidden('UC069 fiscal confirmation dependency is not installed');
}
```

Quan `uc004_invoice_before_payment=1` i faltava `InvoiceBeforePaymentFiscalConsentGate`, el `SIF_ENV=test` no distingia un runner sintètic del procés HTTP PAY-TEST. Això podia eludir la barrera central *si el desplegament incomplet hagués estat autoritzat*; no consta cap factura real generada així. La #944 ja havia reparat la seva pròpia barrera, sense tocar `InvoiceService`.

**Correcció directament al front propietari #852:** s'ha reemplaçat la condició per `!self::allowsMissingUc004GateForSyntheticCli($environment, PHP_SAPI)`. El mètode privat retorna `true` exclusivament per `SIF_ENV=test/testing` (normalitzat) **i** `PHP_SAPI=cli`. Els SAPIs `cli-server`, `fpm-fcgi`, `cgi-fcgi`, `apache2handler` i `phpdbg` no poden fer servir la compatibilitat. Quan el guard #944 està instal·lat, continua passant per `wrapForIssuer` i comprova versió+auditoria, amb callback dins la transacció; no es retira la verificació.

- **Codi:** commit [`b8fbd50`](https://github.com/orgmeriemprismacat-del/verifactu/commit/b8fbd50aa85f0963bfd52f6bce3eabd3f36c2234), blob `f7c940c5875113ff086f6b328ee080c10d21668e`.
- **Regressions:** runner `sif/tests/run-uc069-central-entry-no-db.php` ampliat amb 12 vectors del predicat real via Reflection; commit [`83690c9`](https://github.com/orgmeriemprismacat-del/verifactu/commit/83690c96c81f9442be85083c8ee0b0e8d8e7d762), blob anterior `3204645d88f95a4451c9f5d87c249a4dcd9531f1`. El workflow existent `.github/workflows/uc069-shared-client-and-entry-no-db.yml` ja inclou el runner.

## Proves executades i límits

**EXECUTAT local PHP 8.4.24 -n:** reproducció aïllada del cos exacte del **mètode pur** `allowsMissingUc004GateForSyntheticCli` amb `ReflectionMethod`: **12/12 PASS**, 1 PHP lint PASS. Aquesta prova no carrega la classe `InvoiceService` completa ni la BD; el fitxer GitHub s'ha rellegit i la presència del mateix cos s'ha comprovant estàticament.

**NO EXECUTAT:** runner complet `run-uc069-central-entry-no-db.php` sobre un checkout complet, guard combinat #944/#852 en HTTP real, MySQL, TLS/HMAC, callback, PDF/QR/AEAT/SMTP, Redsys, test de dues sessions, hosting o activació de cap flag. El codi del runner ampliat està publicat però no es converteix en PASS per existir. GitHub Actions no aporta un PASS acreditat a aquest HEAD.

## Fronts i estat

- **#944:** guard central `InvoiceBeforePaymentFiscalConsentGate`, evidència `billing_profile_history` + `sif_audit_event`, rutes UC004 i release HTTP **OFF**; no fer-ne una còpia aquí.
- **#852:** client signat UC004-V2 i l'entrada central `InvoiceService`, sense rebase ni merge. La correcció del fallback afecta només el cas de dependència absent.
- **#942/#945:** NIF/IDOtro / captadors, gate internacional OFF; **#871:** assembler monetari; **#856:** multireceptor; **#885:** checkout CURS. Queden per integrar i provar dins de les seves pròpies candidatures.

La descripció «#852 deixa passar PAY-TEST HTTP si falta el guard» queda **SUPERADA PARCIALMENT** pel commit indicat, **només a aquesta branca**. No es declara UC-069 global acabada o desplegada, i no es fa merge, FTP, DDL, proves financeres reals ni activació.
