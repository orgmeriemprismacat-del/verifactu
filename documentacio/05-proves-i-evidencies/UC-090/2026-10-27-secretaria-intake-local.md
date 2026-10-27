# UC-090 · Evidència local de sol·licitud Secretaria (27/10/2026)

**Resultat verificat:** PHP 8.4.24 CLI, PDO simulat i fonts de producció exactes de GitHub: **31 PASS / 0 FAIL** al runner SIF; **12 PASS / 0 FAIL** al test pur de client HMAC Intranet. **43 comprovacions positives en total**, més **8/8 PHP lints** i sintaxi JavaScript comprovada amb `node --check`.

Ordres locals:

```bash
php sif/tests/Unit/LateDiscountPostpaymentRequestServiceFakePdoTest.php
# 31 PASS / 0 FAIL
php intranet/tests/Uc090InternalRequestClientPureTest.php
# 12 PASS / 0 FAIL
php -l <cada nou fitxer PHP>
node --check intranet/js/uc090-sollicitud-descompte.js
```

`git hash-object` del runtime local confirma tots aquests blobs de GitHub al final de la prova:

| Ruta | SHA-1 de blob Git | Bytes |
|---|---|---:|
| `sif/src/Service/LateDiscountPostpaymentRequestService.php` | `1a2afeb311828835e06fa7e02331fe9da951bc16` | 13737 |
| `sif/tests/Unit/LateDiscountPostpaymentRequestServiceFakePdoTest.php` | `b669c3b15d8fc94d6f3c96d06ed4aa6750dc6743` | 8503 |
| `sif/public/api/late-discount/request.php` | `8b057e505a82ba526df3bb8b387c7e070ff74637` | 3981 |
| `sif/database/migrations/2026_10_27_000093_uc090_postpayment_request.sql` | `4870503b36e14ed368e931ef0e146539c88e6ff8` | 1713 |
| `intranet/UC090SecretaryRequestAccess.php` | `829affd3f64510e074f7599f5a6ac0434fd42277` | 2291 |
| `intranet/SifInternalLateDiscountRequestClient.php` | `5358423ec14d1e323f7cfb89378953c15a4de4ff` | 4720 |
| `intranet/ajax/uc090-descompte-tarda.php` | `3f243be77d3884a4cb9d319579cae6d883071d95` | 3336 |
| `intranet/uc090-sollicitud-descompte.php` | `8f82847411ef54a6d561e3772bad4582b42b776b` | 3045 |
| `intranet/js/uc090-sollicitud-descompte.js` | `7fbadf55a13f031be5735e5eb99d7edcf274d74a` | 3290 |
| `intranet/tests/Uc090InternalRequestClientPureTest.php` | `4ec89cfac72419d973d6bdfa39ccaaaa767f91a9` | 2482 |

Dependències canòniques **no modificades** executades a la prova local:

| Ruta | Blob exactament contrastat |
|---|---|
| `sif/src/Domain/DecimalAmount.php` | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9` |
| `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` | `dffc0783e25a5ee4993df2a598a2cb2f2e89639c` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |

## Casos observats

- Idempotència real del servei amb petició/fingerprint immutable i reintent del mateix actor; SOURCE_REF únic, recuperació `status`, denúncia de snapshot manipulat i de sol·licituds duplicades.
- CHARGE realment CONFIRMED, origen de factura/línia/inscripció, locks de matrícula abans de CHARGE, totals de cèntims, moneda, absència de moviment vàlid, retorn/moneda no reconeguts i límits.
- Negatius: actor/rol incorrecte, matrícula aliena, imports sobreconfirmats o amb tres decimals, zero permisos, fallida d'INSERT, peticions i codis malformats.
- Client HMAC: composició de signatura i body exactes, actor autenticat, rols normalitzats, UUIDv4, bloqueig production i accions de tipus REFUND prohibides.

## Límits indispensables

**No executat:** MySQL 8 real, FK/migració, bloquejos físics amb dos processos, hosting, sessions/cookie/ACL en Intranet, HTTP/HMAC/CSRF real entre WEB-DEV/INTRANET-DEV i PAY-DEV, Redsys, AEAT, execució fiscal o econòmica, SMTP ni FTP. Els PHP dels endpoints s'han lintat, però no s'han invocat en FPM/Apache.

La taula SIF és nova i la migració encara **no està aplicada**. El flag DEV està desactivat per defecte. Cap d'aquests 43 PASS certifica la concessió comercial, el pagador legítim o una devolució/saldo. La UC-090 global continua **PENDENT / DRAFT / NO-GO**.

[Dossier funcional i d'integració](../../04-casos-us/UC-090/14-intake-secretaria-postcobrament-2026-10-27.md).
