# UC-020b — Contracte privat de consentiment vinculat a request_id (18/10/2026)

**Propietat:** PR #973, branca `audit/uc020b-sensitive-invoice-projection-20261016`; **main revisat:** 055e37d75ff5981290f998a5560f0a9eaeb0a670. **Punts de partida:** `31f2947535d7b1be07c73eb0ec202477e09963e8`. **Commits executables nous:** `3b63771d115703cc6933edd17a14be214180d8ba`, `f6773eb93ca25d4b61ddfeff757850b4e6fd23c4`, `4d46d8ec4816d0d06bcf6fb1a4fb16787dd0de3c`. **No integrat a main, sense desplegament.**

## Defecte i justificació

El nou panell de Secretaria pot recuperar correctament `READY_FOR_WEB` pel mateix `request_id` i comprova que les respostes de `prepare` / `acknowledge` provenen del mateix journal (dossier 47). Però el contracte antic de `verify_consent` rebia només `(actor, proposal, proof)`: faltava expressar explícitament l'**ID idempotent de negoci** que ha de lligar el consentiment a una petició concreta. El nonce HMAC de transport és independent i no substitueix aquesta vinculació.

La verificació privada en `SensitiveDiscountProjectionReconfirmation` ara rep `(actor, requestId, freshProposal, opaqueConfirmation)`; la fàbrica SIF propaga els quatre paràmetres al proveïdor privat, sense inferir la petició del POST, d'una cookie, de l'actor, de l'oferta o del nonce de transport. `SensitiveDiscountProjectionJournal::prepare(..., requireExisting=true)` segueix comprovant que la petició existent correspon al cas/actor/oferta i és duradora abans de la verificació; els writers i el payment fence tornen a comprovar estats i locks.

## Fitxers revisats i classificació

| Fitxer canònic | Blob publicat | Estat |
| --- | --- | --- |
| `sif/src/Service/SensitiveDiscountProjectionReconfirmation.php` | `aaa29f49577eee930930393bd69ac404cfaa8fb5` | Adaptat en PR #973; actualització del contracte segur |
| `sif/src/Service/SensitiveDiscountProjectionServiceFactory.php` | `67f14c1ae5ad22b1fc1c6af5155cd92298fa7c9f` | Adaptat; cap nou hook ni permissió |
| `sif/config/uc020b-projection-hooks.example.php` | `92f0ec6d2f5279318ba576d0bc24fbd2ad2dfa1e` | Adaptat; **exemple que sempre retorna false** |
| `sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php` | `bf018140c07206036ee505b0ea1ab4cf3bf16d79` | Regressió: callback tipat comprova l'ID exacte |
| `sif/tests/run-uc020b-projection-route-config-offline.php` | `2a677899962f99496eb2b4500755ec3030ed8347` | Regressions d'estructura/ReflectionFunction |

La comparació original/codi-drive i la resta de fitxers de ruta consten als dossiers 31/45 i a la PR #973. Aquest canvi és exclusivament del contracte intern SIF i no promou codi PHP del llegat, no modifica `original/` ni `codi-drive/`, no duplica UC-116 ni reescriu cap registre fiscal.

## Canvi de compatibilitat i política obligatòria

**BREAKING CHANGE del hook privat:** qualsevol futura implementació de `sif/config/private/uc020b-projection-hooks.php` ha d'acceptar **quatre paràmetres**: `string $actor`, `string $requestId`, `array $proposal`, `string $opaqueProof`. Una implementació anterior que només en rebés tres **no és compatible** i no s'ha d'activar sense adaptar-la i verificar-la. En absència de hook privat, la fàbrica continua retornant 503; no hi ha cap callback permissiu o `true` per defecte.

La futura política de `verify_consent` haurà de lligar de manera independent actor autentificat, expedient/operació, request de negoci, import net, revisió de quota, emissor, audiència, expiració i nonce no reutilitzat. **Aquest canvi no constitueix l'aprovació d'aquests criteris**, ni crea l'emissor, concedeix permisos UC020B_*, aprova una categoria 5–8, n'estableix retenció ni autoritza cap efecte fiscal. La prova opaca no es grava: el servei només en persisteix el SHA-256 quan la verifica i el journal ho confirma.

## Proves: separació estricta

- **PASS executat abans d'aquest canvi sobre els blobs UI/Gate ja publicats:** PHP 8.4.24 CLI 21/21 per al transport/response binding i Node.js 22.16.0 28/28 per a la UI/replay; 2 lints PHP i 2 `node --check` correctes. Aquests PASS corresponen als commits del dossier 47, no als nous serveis SIF.
- **PASS revisió estàtica remota per al nou contracte:** 8/8 invariants dels blobs SIF: crida a consentiment amb quatre arguments, propagació exacta per la fàbrica, exemple de quatre paràmetres i hash del secret sense gravar-lo. El runner offline de ruta s'ha ampliat per comprovar aritat 4 mitjançant `ReflectionFunction`; aquest runner queda versionat però no compta com execució.
- **NO EXECUTAT:** `php sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php` després de la modificació, `php sif/tests/run-uc020b-projection-route-config-offline.php` després de la modificació, la suite agregada de 38 runners, PHP lint de les noves fonts SIF, tota la CI amb passos observables i les proves reals d'entorn.
- **NO EXECUTAT en host:** MySQL real / InnoDB / locks, grants i revocacions, HMAC HTTP/sessió, prova documental privada, pagament Redsys, SMTP, PDF/QR, AEAT, PRE/PROD, migracions i desplegament. Aquestes verificacions continuen expressament ajornades.

## Dependències i estat final d'aquest lot

Amb els dos contractes corregits, el codi ja expressa un recorregut idempotent coherent: `request_id` estable al navegador → HMAC autenticat → autoritat del cas → journal → provider de consentiment lligat al mateix `request_id` → CAS WEB amb rebut → finalització SIF → recuperació sense doble aplicació. **La UC encara NO és completa:** continuen pendents la política i el proveïdor reals de les set closures, la concessió explícita de grants, l'emissor de prova opaca de l'alumne, els criteris de text públic/retenció i la validació fiscal de casos postfactura. Els flags romanen OFF. No hi ha merge, FTP, DDL ni activació.

**SUPERADA PARCIALMENT** la descripció anterior de `verify_consent(actor, proposal, proof)` dels dossiers 44/46: l'API privada exigeix ara `verify_consent(actor, requestId, proposal, proof)`. No queda superada cap alerta històrica de privadesa, fiscalitat, permís o proves finals.
