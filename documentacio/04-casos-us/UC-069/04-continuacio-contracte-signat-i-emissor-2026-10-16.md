# UC-069 — Continuació executiva: proxy, HMAC i emissor central

**Main:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Pare #944:** `4dfbfd507fd0c6f677f90fe08dfa7440c27d1886`. **Delta compartit publicat a #852:** `44cb3587f1f4a549317f51611f82d0e535c4e0fe`, sobre `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506`.

**Estat:** el tram de codi d'acceptació de l'operador UC004, transport signat i postcondició d'emissió està connectat en les dues candidates coordinades. No està integrat a main, activat ni verificat en entorn. **UC-069 global PARCIAL / NO-GO.** No equival a haver implementat totes les variants i dependències fiscals de la UC.

## Defectes resolts sense implementacions competidores

**SUPERADA PARCIALMENT** la manca de transport signat i de guard de l'emissor central descrita al dossier 03 i a les notes anteriors. Els fitxers compartits s'han corregit **a la PR propietària #852**, conservant la resta exacta del seu HEAD; no se n'han afegit segones versions a #944.

| Propietari | Canvi executable |
| --- | --- |
| #944 · `SifUc004IssueCommand` i proxy `sifFacturaAbansPagar.php` | Revaliden el JSON tipat, construeixen el context fiscal a partir del consentiment real i criden el client compatible. Client antic → 503 abans de signar; no confiar en arguments extra que PHP pot ignorar |
| #852 · `SifInternalApiClient` | Preview/confirm accepten context fiscal opcional; confirm exigeix true estricte. Província i consentiment entren al cos abans del hash/HMAC; cap camp extra pot substituir IDs, acció o fingerprint |
| #944 · `InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer` | Callback embolcallat: després del writer, exigeix perfil i auditoria íntegres per l'UUID/hash abans del commit. Callback buit no és acceptació |
| #852 · `InvoiceService::issueInvoice` | Aplica el gate també als callers directes de payload UC004, abans de tocar dependències. Sense gate instal·lat/compatible en entorn real → 403. Altres famílies mantenen el contracte; excepció només TEST sintètic |

La resta del recorregut del dossier 03 es conserva: preparació autoritativa, rol ACL real, fingerprint, persistència versionada, reús sense duplicats i cua documental separada del resultat fiscal. El wrapper central es propaga pels callbacks existents d'alta, replay i recuperació de duplicat. El wrapper de l'adaptador es manté com a defensa; repetir la comprovació no afegeix perfils ni auditoria.

**Cap activació implícita:** pàgina, proxy i documents continuen retornant 503. El nou codi sota el bloqueig no es presenta com a ruta accessible a l'usuari. #852 sola tampoc autoritza UC004: sense el gate/recorder de #944 falla tancada fora de TEST.

## Prova conjunta reproduïble i límits

La prova conjunta local usa codi real del proxy/dispatcher/validador de #944, el client real de #852 i l'autenticador/ACL/validador reals del SIF. El transport HTTPS s'intercepta **en memòria**; el claim de nonce i PDO són dobles. No hi ha servidor HTTP, TLS, sessió ni BD real.

| Suite | Resultat executat |
| --- | --- |
| Sis runners SIF anteriors, amb tres casos nous del wrapper central | **69 PASS** |
| Validador INTRANET | **67 PASS** |
| Client antic sense capacitat del contracte | **1 PASS**, rebutjat amb 503 |
| Signador de #852 aïllat | **18 PASS** |
| Signador #852 + dispatcher #944 | **21 PASS**, inclou els 18 anteriors |
| Receptor real SIF sobre el JSON produït pel client | **8 PASS**: autenticació, ACL, consentiment/província/IDs, manipulació i dades autèntiques però invàlides |
| Entrada central d'UC004 | **6 PASS**, reexecutats amb i sense gate de #944; Reflection abans de dependències, no emissió real |
| JavaScript | **12 casos executius amb dobles PASS**, separats de **12 comprovacions estàtiques PASS** |
| Lint PHP local conjunt | **42 PASS** |

No sumar les reexecucions com si fossin escenaris E2E independents. [Evidència, comandes i hashes](../../05-proves-i-evidencies/UC-069/2026-10-16-contracte-signat-i-emissor.json).

Per reproduir entre dues carpetes candidates, amb PHP i mbstring:

```sh
UC069_COMMAND_ROOT=/ruta/candidata944/intranet php -n /ruta/candidata852/intranet/tests/test-uc069-signed-context.php
UC069_SIGNER_RUNNER=/ruta/candidata852/intranet/tests/test-uc069-signed-context.php php /ruta/candidata944/sif/tests/run-uc069-signed-chain-no-db.php
UC069_GATE_ROOT=/ruta/candidata944/sif/src php /ruta/candidata852/sif/tests/run-uc069-central-entry-no-db.php
```

Les variables d'aquest exemple apunten a fonts locals de prova, no a un servei ni a credencials. El runner conjunt retorna **exit 2 / NO EXECUTAT** si falta el signador propietari; #944 sola no acredita la prova conjunta. El workflow #852 cobreix el seu client/entrada, el de #944 cobreix els seus runners independents. CI remota no acreditada en aquesta sessió.

## Què queda per completar el cas global

- **Consolidació:** les dues PR continuen obertes i sense merge. Integrar el conjunt coherent després de revisar els altres deltes de #852 i el registre de decisions; no substituir el servei compartit per un snapshot antic.
- **Imports UC004:** #871 continua sent propietària de l'assembler i la precisió. No s'ha duplicat aquell front ni certificat dades reals.
- **Receptors i variants:** #942/#945 continuen amb identificació i dades mínimes; el lector UC004 encara fixa ES i no captura id_type/id_country. L'acceptació d'operador provada aquí no acredita entitats estrangeres. WEB/PAY #885 i multireceptor #856 mantenen els seus límits. Les seves implementacions en branca no es donen per integrades.
- **Configuració i entorn posteriors:** esquema físic/índexs, locks/rollback MySQL8, unicitat SQL de nonce, dos operadors, sessió-CSRF-HMAC HTTP real, dades fiscals autoritatives, mapes d'entorn, jobs/recuperació PDF, Redsys, XML/AEAT, SMTP i hosting **NO EXECUTATS**. Es respecta l'ajornament de les proves d'entorn.

No queden pendent de programar el transport consentiment/província ni el guard central UC004 d'aquest lot; queden **implementats en les candidates**, subjectes a integració i les verificacions indicades. La UC global no es tanca mentre quedin dependències de codi o variants sense verificar. Cap merge, desplegament, FTP, migració, flag o dades reals.
