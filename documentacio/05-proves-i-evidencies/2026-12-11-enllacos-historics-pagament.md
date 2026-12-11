# P0 · Compatibilitat d'URL de pagament històriques (#2172)

## Estat i límits

No és una nova ruta de cobrament. CURS i REGAL ja disposen de descodificació
històrica; PACK/GRUP disposa de compatibilitat V1 amb flag, data límit i
allowlist SHA-256 exacta. La llista no es pot reconstruir des de l'IDPAG: el
token antic porta IV aleatori i la MAC no autentica aquest IV. No s'ha de
permetre a una petició del client autoinscriure el seu hash.

Aquest lot prepara la llista a partir d'evidència fiable. No valida emissió,
titularitat, deute, revocació, clau o drets econòmics per si mateix. No activa
flags ni substitueix verificació OTP, guards SIF o el lector actual.
El compilador és CLI privat i no és un endpoint FTP/PAY públic.

## Procediment operatiu

1. Obtenir d'arxius de correu **originals emesos**, no de peticions entrants,
   les URL de pagament PACK/GRUP de producció. Revisar la vigència i emissió,
   excloure les revocades, canvi de pagador/baixes i casos ambigus. Preservar
   l'original exactament; no copiar al repositori ni a Trello.
2. En un fitxer privat, una URL completa per línia, sense HTML ni paràmetres
   de seguiment. No usar cap token de proves o DEV en producció.
3. En una còpia local del repositori amb PHP CLI:
   `php sif/scripts/compile-grouped-legacy-link-inventory.php < urls-verificades.txt > hashes-privats.txt`.
   Protegir ambdós fitxers i evitar el terminal compartit. Si hi ha una línia
   invàlida no es produeix cap allowlist. Revisar-ne el motiu amb l'original;
   no alterar ni inventar tokens.
4. La sortida conté únicament els SHA-256 separats per comes i deduplicats.
   Després de QA i aprovació explícita, el valor es pot copiar a
   GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST del runtime privat corresponent.
   No modificar GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT ni la data límit fins
   que s'acordi. Si el volum excedeix els límits de l'entorn, implementar una
   font privada escalable abans d'activar; no truncar ni ampliar l'accés.
5. Als enllaços no recuperables, Secretaria ha de verificar la titularitat
   i facilitar un enllaç nou canònic; no tornar a inscriure l'alumne ni
   reactivar l'antic TPV. El missatge de suport no ha de demanar token ni DNI.

## Acceptació pendent

- Verificar cobertura d'arxiu, fonts d'emissió i rotacions de clau, incloses
  URL amb + / =, %2B %2F %3D, redirecció WEB→PAY, cookies i 303.
- Provar CURS, PACK, GRUP, REGAL, TALLER i confirmacions separadament.
- Casos amb pagament parcial/total, factures prèvies, canvis/baixes,
  pagadors tercers, deute pendent, callbacks tardans i revocació.
- QA OTP, saldo i idempotència SIF a DEV/PRE; no activar PROD.
- Inventari real absent: no es pot declarar cobertura total ni GO transitori.

## Evidència local 11/12/2026

PHP 8.4.24 CLI: 20/20 assertions PASS. Lints PASS dels dos fitxers nous i tres dependències reals (autoload, PayWebRouter i GroupedPaymentLegacyCompatibility), amb blobs SHA idèntics a la branca. Fixture reduïda del registre de rutes (totes les pàgines reals; altres tipus de ruta buits) i de PayBrowserPrivacy (constant TOKEN_ROUTES real; no execució de cookies). Execució CLI amb línia invàlida: exit 1 i stdout 0 bytes. No és una prova HTTP/Apache, MySQL, OTP, Redsys ni de producció. Dates de les proves són sintètiques, no configuració aprovada.

La UI PACK/GRUP d'accés denegat evita el bucle de tornar a obrir el mateix enllaç: indica verificació i reemissió si escau, sense nova inscripció ni duplicació. S'ha incrementat la versió de l'script en el shell WEB; pendent comprovar el mirall/manifest de PAY i el render real. No s'ha acreditat emissor INTRA general per PACK/GRUP (l'emissor CURS existeix); recuperar els casos no inventariats segueix pendent a #2172.
