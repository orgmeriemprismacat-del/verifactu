# UC-020 · Evidència nativa de l'oferta denegada USOC, sense BD

**Data:** 20/10/2026. **Entorn:** PHP 8.4.24 CLI Linux, `PDO/PDOStatement` sintètics, cap connexió, factura, missatge SMTP, consulta real de client, Redsys ni AEAT.

## Fonts executades i custòdia de SHA

| Font completa | SHA `git hash-object` local = blob GitHub |
| --- | --- |
| `sif/src/Service/UsocSecretaryDenialOffer.php` | `e82eb4c77330805218d1727547414aab7e90f7bf` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Domain/DecimalAmount.php` | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9` |
| `sif/tests/run-uc020a-usoc-denial-offer-pdo-offline.php` | `a2bc322f9865b51864617774379357143fb4cbe6` |

```sh
php -l sif/src/Service/UsocSecretaryDenialOffer.php
php -l sif/src/Exception/SifException.php
php -l sif/src/Domain/DecimalAmount.php
php -l sif/tests/run-uc020a-usoc-denial-offer-pdo-offline.php
php sif/tests/run-uc020a-usoc-denial-offer-pdo-offline.php
```

**Resultat de l'execució:** **64 PASS / 0 FAIL, exit 0**; `php -l` dels quatre fitxers **4/4 PASS**. El runner executa la **classe PHP completa de producció**, sense copiar els seus algorismes de decisió a un stub.

**Cobertura:** quatre SELECT de comprovació d'efectes SIF, resultats buits correctes `SQLSTATE=00000/02000`, efectes reals amb `409`, (preparació/execució/lectura) falsos o `PDOException` com `503`, errors d'identitat, catàleg USOC vàlid, oferta substitutiva ordinària i Alumne PrisMa, línia de tarifa 120.00 → 90.00, recuperació de `store` davant prepare/execute falsos, preservació de `PDOException` del writer i comprovació de 13 paràmetres, lectura de l'oferta persistent i absència real `409`.

**Control del fixture:** el primer test d'absència legítima tenia un doble PDO amb només una de les quatre respostes esperades i produïa un `LogicException` que no verificava la condició desitjada. S'ha corregit el fixture amb les quatre files buides i comprovat explícitament que les quatre consultes s'executen. S'han ampliat després els tests d'escriptura PDO excepcional i d'oferta absent. El resultat final verificat és **64/64 PASS**. Cap fallada del fixture s'atribueix al codi productiu.

**Límits:** no s'ha reproduït un cobrament bancari indegut ni un error MySQL real. No s'ha executat la transacció de `UsocSecretaryLegacyWriter`, el checkout combinat, callback Redsys, E2E WEB/PAY/SIF, facturació PDF/QR/AEAT ni DEV/PRE/PROD. CI requereix logs i passos reals; cap PASS atribuït al runner GitHub mentre no s'executi. L'UC-020 global continua parcial, sense merge, flags, DDL ni deploy.
