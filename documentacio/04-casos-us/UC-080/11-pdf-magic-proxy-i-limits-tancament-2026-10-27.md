# UC-080 · Guard final de bytes PDF al proxy Intranet (27/10/2026)

**Àmbit:** canal intern de descàrrega, PR #1363, base de referència `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. **NO MAIN / NO DESPLEGAT.**

## Defecte i correcció

El proxy `intranet/ajax/alumnes/sifDocument.php` comprovava `HTTP 200`, el `Content-Type: application/pdf`, `X-SIF-Document-Type=PDF` i l'ID retornat, però no verificava cap signatura dels **bytes**. Un PAY sintètic o mal configurat podia retornar XML/PNG amb capçaleres aparentment PDF. No és una vulnerabilitat explotada demostrada: el SIF canònic ja verifica `%PDF-` i hash abans d'auditar `ALLOWED`.

**Codi publicat a la branca** (`intranet/ajax/alumnes/sifDocument.php@92e3b38b57c9db8f62f93b0f42b804b5894e63c6`): abans de sortir HTTP 200, rebutjar amb **502 sense bytes** qualsevol cos que no comenci exactament amb `%PDF-`. Preserva URL signada, HMAC, límit 20 MiB, autorització UC-078 en PAY, `no-store` i nom del fitxer PDF. **No és un segon sistema de concessió de permisos**; protegeix exclusivament el consumidor.

**Regressions versionades**: `intranet/tests/run-uc080-pdf-proxy-http-no-db.php@cb341ced51beb3aecfab20ff26354bf211a53ec6` incorpora dos casos: XML i PNG amb totes les metadades falsament PDF i ID coincident. Cadascun exigeix 502 i absència dels bytes amunt. S'afegeixen quatre assertions al runner preexistent. **El runner complet versionat no s'ha executat en aquest tall**: no se li atribueixen 42/42 PASS.

## Evidència real d'aquest tall

- **PASS** `php -l` del fitxer proxy exacte, reconstruït localment i contrastat per `git hash-object = 92e3b38b57c9db8f62f93b0f42b804b5894e63c6`, PHP 8.4.24.
- **3/3 PASS HTTP loopback** sobre aquest mateix fitxer byte-idèntic, servit per PHP integrat: document `1` amb `%PDF-` → HTTP **200** i bytes originals; documents `18` XML i `19` PNG amb headers PDF/ID correctes → HTTP **502** sense els bytes. Auth i PAY simulats, cap MySQL.
- Prova prèvia de la PR (en un altre tall i una altra revisió) de 38/38 assertions del proxy: **històrica, no reexecutada amb el canvi**. Evitar sumar les dues evidències com si fossin una execució global.

## Límit exacte de desenvolupament

| Subflux | Estat |
| --- | --- |
| Servei intern SIF HMAC + anti-replay, auditories, PDF custodiat i Intranet PDF-only | **IMPLEMENTAT EN PR #1363**, novetat del proxy provada per HTTP sintètic |
| Política autoritativa PDF i document–factura | **EN PR #1362, DRAFT**; no en main i sense gate conjunt al HEAD actual |
| Identitat/representació i grants externs de receptors fiscals, empreses i alumnes | **NO IMPLEMENTATS**: requereixen contracte i integració amb UC-102/126 i portal propietari, no es poden substituir per email/IDPAG/UUID |
| Validació MySQL8, ACL de persones reals, PHP complet del repo, DEV/TEST, fitxers/QR reals | **PENDENT**; no convertir els tests amb PDO simulat en E2E |

**Conclusió:** el subflux intern és candidat de codi, però **UC-080 global encara NO és `DESENVOLUPAMENT COMPLET`** per manca del canal extern d'identitat/grants i d'integració de dependència #1362. Cap merge, desplegament, FTP, migració/DDL, canvi de flag, SMTP ni AEAT. El crash físic #696 continua ajornat.
