# UC-069 · Conciliació documental i límits de la integració transversal (17/10/2026)

**Abast:** PR #944 i dependències necessàries; no és una nova decisió fiscal ni un GO global. **No s'ha fet merge/rebase de codi**, desplegament, DDL, activació de flags, ni execució d'HTTP/MySQL/Redsys/AEAT. La implementació continua en candidates, amb entrades UC-004 bloquejades (503).

## Referències comprovades

- `main` de tall: `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`.
- #944 abans de conciliar: `3096ec192375dc13f33e8b5d459edd045cc2c1b0`; registre anterior blob `dd14be95f1b386440bd6357cf0f6399bd257a11f`.
- Registre de `main`: blob `37d3016ad662d1ebbb79e66857ebd37b4c17cfb6`; registre conciliat en #944: blob `27629766a1c90a3003ef8f4c6b48e6b051f50d62`, commit `b9e0b4c7f429814e4e72e3994518884aad02be63`.
- Comparació: #944 tenia 192 commits ahead / 679 behind respecte a `main` al tall. **El registre conciliat no reconcilia la divergència del codi.**
- Fonts candidates contrastades: #852 `e3805dfb6e4a04b744f731121189092eca79df44`; #942 `0fbde4cfdf31fe6bedddab42fbbdfa05bd7f60a1`; #945 `e1ae4a2c26c688cf891107e06f6a886b695bce3c`; #856 `3ef0a31010f9bc19d285635ad229e1838fb07ac0`.

## Què s'ha resolt realment

S'ha recuperat **el registre íntegre de `main`** i s'hi ha inserit una sola vegada el bloc propietari **DEC-UC069-CONFIRM-2026-10-16-01** de #944. Comprovacions de preservació abans de publicar: 2.144 línies de `main` presents, les vuit línies substantives exclusives de la branca preservades i una única capçalera de DEC-UC069. El fitxer rellegit després del commit coincideix byte a byte amb el contingut publicat. Això evita substituir decisions transversals més noves pel registre antic. **Només és conciliació documental a #944**, no decisió integrada a `main`.

La decisió pròpia es conserva: confirmació fiscal en el mateix acte de comanda si és explícita, visible, editable i congelada; un pas separat continua vàlid si no s'acredita equivalència. La confirmació d'operador requereix autorització, dades i procedència, hash i replay idempotent. No es dispensa cap guard.

## Matriu d'interdependència per a la promoció selectiva

| PR | Frontera propietària, sense duplicar codi | Comprovació / bloqueig |
|---|---|---|
| #944 | UI/validator/proxy UC004, acceptació, província/procedència i emissió abans de cobrar | Manté 503; verificar sessió, rol, CSRF, HMAC, persistència i replay reals |
| #852 | `intranet/SifInternalApiClient.php`, transport HMAC signat UC004-V2 | La font consultada porta `billing_country`, `billing_province`, `billing_id_type`, `billing_id_country` i `confirmed_fiscal_snapshot === true`; verificar el conjunt exacte i Unicode amb classes reals |
| #942 | `FiscalRecipientIdentificationBoundary`, AEAT mapper, validació XML/identitat | IDOtro OFF; no inferir tipus de document d'un domicili estranger; proves completes XSD i NIF semàntic pendents |
| #945 | Confirmadors PAY/SIF, formularis CURS/GRUP/REGAL i normalització mínima | `CourseBillingConfirmationPolicy` conserva `id_type/id_country`; el blob de `FiscalRecipientIdentificationBoundary` és **idèntic** al de #942 (`18baaabd999c65a31ad5f10d9cb248bd982a3b3b`) al tall. No promoure dues còpies competidores |
| #856 | Consentiment congelat PACK/GRUP multireceptor | Els guards només reconeixen claus `NIF:` i bloquegen dades plurals no acreditades. Falta productor de consentiment, writer i executor N factures / 1 CHARGE |
| #871 / #885 | Imports exactes UC004 / rutes i compra CURS | Revisar composició amb #944, sense substituir els seus assemblers ni fluxos WEB |
| #928 / #880 / #976 | PDF fiscal; identitat immutable; GRUP/worker | Comprovar compatibilitat amb identificació i CP, immutable/replay i cobertura de factures |
| #962 | Guard monoreceptor del worker | **Ja integrat a main**; no interpretar-ho com executor multireceptor |

Llistes de fitxers verificades: #944 **no** presenta interseccions de codi (excloent documentació/workflows) amb #852, #942, #945, #856, #871, #885, #928, #880 o #976 en les versions revisades; això **no** equival a compatibilitat semàntica ni garanteix una fusió automàtica. Hi ha propietat compartida entre altres fronts, especialment `FiscalRecipientIdentificationBoundary` a #942/#945/#880 i serveis Redsys a #852/#856/#976.

## Decisions NO resoltes / gates

1. **Identificació internacional:** país fiscal ES per defecte i editable (DEC-UC087 acordada parcialment, a #942), però no es pot inventar `IDOtro`, `IDType`, classificació censal o elegibilitat fiscal. `IDOtro` OFF; tipus 07 i validació de NIF semàntic pendents.
2. **CP internacional:** #942, #945 i #928 encara exigeixen CP no-ES al contracte comercial/PDF, tot i que la font AEAT citada al dossier UC087 el presenta com a opcional per domicili estranger. **No canviar només una capa** sense criteri aprovat i paritat formatter/PDF/XML.
3. **Multireceptor:** #961 documenta acord funcional per un sol cobrament real i, si escau, dues factures/dues assignacions per receptors legítims; **és una PR documental DRAFT**, pendent de validació fiscal i del criteri de confirmació per inscripció. #856 no implementa executor. #962 fa fail-closed. No atribuir a participants diferents receptors fiscals automàticament.
4. **Integració de codi:** tornar a comparar contra `main` abans de promocionar paths, conservar guards additius i provar contracte V2 a través de totes les fronteres. No cherry-pick massiu d'una branca endarrerida, ni reinterpretar proves pures com E2E.

## Verificació executada i pendent

**Executat en aquesta revisió:** lectura GitHub de refs i blobs, comparació de registres/llistes de paths, comprovació de presència dels camps als fitxers esmentats, reconstrucció additiva del registre i rellegida byte a byte. **No s'ha executat cap runner PHP/Node ni proves HTTP o de BD en aquest lot**; els PASS històrics de cada PR són d'altres SHA/talls i no es renoven aquí.

**Pendent abans de GO:** contrast nou del HEAD de cada front i `main`, promoció selectiva/reconciliació de classes/contractes, tests reals unitaris i integrats; després validació autoritzada MySQL8 (doble connexió, idempotència, concurrència i rollback), HMAC/CSRF/sessió/HTTP, Redsys, XML/XSD/AEAT, PDF i notificacions, custòdia i entorn. Respectar els gates OFF i les decisions fiscals pendents.
