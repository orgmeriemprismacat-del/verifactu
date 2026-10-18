# UC-020 — regressió del bloqueig de pagaments revocats davant PDO silenciós

**Data:** 2026-10-19. **Objectiu:** provar el guard SIF real de revocació d'enllaços sense cridar serveis externs. **Versió de `main` comparada:** `2e896a69ed75921cf65d157b1264f8590341eec5`.

| Fitxer | SHA GitHub i SHA local exactes |
| --- | --- |
| `sif/src/Service/PaymentLinkSourceBlockGuard.php` abans | `ad2013d2689d95cec096c344c92e0f44f1679487` |
| `sif/src/Service/PaymentLinkSourceBlockGuard.php` adaptat | `e6295a2667be4dca99925dabf576bdf9460e90f5` |
| `sif/tests/run-uc020-payment-source-block-pdo-offline.php` | `919fe59bd68c18afef3ef3ddaa764ffc0453c0a1` |
| `sif/src/Exception/SifException.php` (sense canvi) | `666b776e462322f5112b52908a178e9a026cc979` |

**Comandes reals de l'execució local:**
```sh
php -l sif/src/Service/PaymentLinkSourceBlockGuard.php
php -l sif/tests/run-uc020-payment-source-block-pdo-offline.php
php sif/tests/run-uc020-payment-source-block-pdo-offline.php
```

**Entorn:** PHP 8.4.24 CLI, sense connexió a BD ni xarxa, credencials, SMTP, Redsys o AEAT. Els dobles de `PDO/PDOStatement` forcen `prepare/execute/fetchColumn/errorCode` a retornar `false` o llançar `PDOException`.

| Font exacta | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| Original de `main` | 9 | 10 | 1 |
| Fix candidat | **19** | **0** | 0 |

**19 escenaris:** 3 IDs invàlids, flag OFF sense consulta de revocació, bloqueig anterior d'un pagador escolar, no-revocació vàlida SQLSTATE `00000/02000`, 2 variants d'enllaç revocat, 6 variants d'error PDO inclòs `errorCode()` que llança excepció, 4 estats indeterminats inclòs `null` i buit. S'han verificat els bindings (`SOURCE_ID`, `IDPAG`) i el filtre `CURS/USOC_ALUMNE`.

**Delimitació important:** el test declara deliberadament una classe substitutiva `GroupSchoolPayerTakeoverGuard` que verifica que es crida i que el rebuig atura la ruta. **NO executa la classe real ni la seva política**, que és una dependència compartida amb altres UC. No declara E2E o MySQL ni GO.

**Resultat:** codi provat offline, encara en PR DRAFT sense merge. Els reintents i el bloqueig de transaccions reals queden pendents d'entorn, alhora que #1060 conserva el servei propietari del checkout.
