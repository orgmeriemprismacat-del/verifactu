# UC-069 — Promoció selectiva del client HMAC V2 (17/10/2026)

**Candidata sobre main@317227afd4fd13697b0b879838a5ec6f98861fbf.** No activa cap pantalla, flag, migració o worker ni declara UC-069 completada.

## Reconciliació executable

Es promociona únicament la porció **UC004-V2 de `intranet/SifInternalApiClient.php`**, derivada exactament del propietari #852, HEAD `e3805dfb6e4a04b744f731121189092eca79df44`, blob `8e863a0e994e26f450b4b3fc2f802f4a83686143`.

- Font actual de main anterior al canvi: blob `fbca76559595e4649167b1caaa06c81fd45c4cb5`.
- Resultat de la projecció específica: blob `abca0a669daa2ba9f1c7c645135f26cd7ed5e360`.
- **Garantia de no competència:** el contingut resultant és byte a byte igual a la versió del propietari #852 **descomptant exclusivament el mètode `manageGroupSchoolPayer()`** de F-03, que resta a la branca #852. Tots els altres mètodes compartits es preserven.
- Test `intranet/tests/test-uc069-signed-context.php` importat exactament de #852, blob `2ec20d090339fb5b742b0d727c67c69d38e09b31`.

El client preveu `UC004-V1` només per previsualització sense camps V2; per confirmació exigeix `UC004-V2`, país fiscal declarat i `confirmed_fiscal_snapshot === true` literal. El context normalitzat entra al cos JSON HMAC, amb control de província Unicode sense `mbstring`, país/tipus documental explícits, i validació prèvia a transportar. Mai convertir un `true` textual o numèric en consentiment. La informació d'identitat bancària és independent.

## Bloquejos necessaris abans del merge operatiu

El **`main` actual del receptor `InvoiceBeforePaymentHttpInputValidator` encara accepta només `UC004-V1`**. Les entrades INTRANET UC-004 estan a 503, per això aquesta candidata no habilita el flux. La recepció V2, província/procedència, snapshot, actor, auditoria i replay són responsabilitat #944. Integrar el client sense el receptor i activar la UI seria una regressió: prohibit retirar 503 abans de la integració i les proves.

#942/#945 continuen propietàries dels camps `id_type/id_country` fiscals en els confirmadors PAY/SIF; #856 multireceptor continua sense executor. El guard pur #942 s'ha promogut per #1063 a main, però IDOtro segueix OFF i no hi ha autorització fiscal nova.

## Proves i estat

El test propi del signador és executable localment sense cURL ni xarxa:
```bash
php -n intranet/tests/test-uc069-signed-context.php
```
Workflow nou `.github/workflows/uc069-v2-signed-client.yml`: PHP 8.2/8.4 lint + test sense network.

**NO EXECUTATS en aquest tall:** runners en checkout local de la candidata, CI amb passos acreditats, MySQL, HTTP/HMAC real contra SIF, permisos/sessió/CSRF, Redsys, PDF/XML/AEAT, correu, entorns. La verificació executada s'ha limitat a SHA i correspondència exacta de codi; els PASS històrics de #852 no equivalen a un test nou.

**Estat:** client HMAC V2 implementat en candidata, no promocionat a main fins tenir una ruta receptora coherent o integrar-ho amb els guards V2 de #944. No hi ha GO, flags ni deploy.
