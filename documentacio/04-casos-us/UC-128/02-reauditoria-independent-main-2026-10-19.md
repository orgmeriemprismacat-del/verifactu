# UC-128 · Reauditoria independent de main i promoció selectiva de governança (19/10/2026)

> **SUPERADA PARCIALMENT LA FOTOGRAFIA INICIAL (20/10/2026):** el text següent descriu la primera promoció literal de dos Python de #945 i **12/12 PASS** d'aquell tall. La candidata #1182 **JA HA ADAPTAT** els dos fitxers amb regles de secció de DEC-UC128 i **16/16 PASS (tall històric, SUPERAT PARCIALMENT per 20/20 PASS exactes el 20/10)**. A més, la branca propietària #945, ara `b015068327b19a1a1f7dab1ed946dbbddf67fcfc`, ha conciliat main i mostra [**55 deltes actuals**](05-reconciliacio-owner-945-main-2026-10-20.md), dels quals cinc PHP i un test WEB incorporen **en branca** el límit AEAT del nom fiscal a 120 Unicode. Les afirmacions inferiors «les classes iguals a #945» i «només governança en #945» queden SUPERADES només quant al nou HEAD, no pel que fa a main, encara inalterat. [Evidència 20/10](../../05-proves-i-evidencies/UC-128/2026-10-20-reconciliacio-55-paths-i-python.json). **Cap merge ni verificació d'entorn.**



> **Estat: PARCIAL / NO-GO funcional i d'entorn.** Auditoria nova sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`. La integració CURS/GRUP/REGAL i el manifest ja existien a main; **no es reimplementen**. Aquest lot només promociona dos fitxers Python de la font #945 **byte a byte**, afegeix CI offline de decisions, actualitza el dossier i conserva totes les fronteres fiscals. **No s'ha fet merge, FTP, desplegament, DDL, migració o activació de flags.**

## Fonts, decisions i vigència

- Fonts reconsultades: `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, `00-control/01-governanca/registre-decisions.md@fd9149ae82170c54cc174c7e6f7acbd4b96b0712`, `DEC-UC128-MINIM-2026-10-16-01.md@898e89228101ed05b3019f1452acf93488367a8d`, `DEC-UC087-DADES-FACTURACIO-2026-10-16.md@a3c15d873725dee8656ce8eeb824ed3722e3b075`, dossiers UC-128 i UC-087.
- **Acordat:** confirmar receptor fiscal real abans del snapshot, país ES inicial editable, província fiscal no buida per a domicili ES; participant, pagador declarat i receptor fiscal no s'han d'inferir l'un de l'altre. **La geonormalització automàtica CP–població està AJORNADA**; no s'inventa ni es modifica cap dada postal.
- **No acordat:** política general d'IDOtro/identificació internacional, tipus 07, validació censal, CP no-ES ni factura multireceptor; `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` continua OFF.
- Fonts integrades: #1125 (UC-069, entrades HTTP 503), #1146 (nucli AEAT/UC-087), #1160 (confirmadors CURS/GRUP/REGAL i SIF), #1166 (manifest i dependències WEB), #1168 (dossiers postmerge), #1170/#1172/#1177 (PDF/QR, rectificativa immutable i consulta/descàrrega privada). Les fotografies antigues «#945 / manifest / nucli fiscal encara NO MAIN» estan **SUPERADES PER** aquestes PR només quant al codi efectivament fusionat, **no** quant a proves ni desplegament.
- Fonts obertes i propietàries: #945 (dossier històric, test/registres); #1006 (PACK, sessió, retorn); #856 i #1099 (F-01/multireceptor i integració PACK/GRUP); #1179 (guarda/validator pretransacció d'UC087). No absorbir-les senceres.

## Recorregut real i límits verificats al codi canònic

1. **WEB / PAY — entrada:** el checkout existent prepara oferta, preu, matrícula/IDPAG i prova autoritativa. Els formularis PAY `web/pagina_confirmar_facturacio_automatic.php`, `...grup.php` i `...regal.php` comproven gates de host/origen, token de compra i abast amb lectors propis; els camps POST tipats de fiscalitat/CSRF arriben als confirmadors sense convertir arrays PHP en cadenes. La confirmació no cobra ni emet una factura.
2. **Sessió i consentiment:** `web/inc/{Course,Group,Gift}BillingConfirmation.php` separen pagador declarat i receptor. Per a CURS/GRUP l'ordre de `confirm` és comprovar token, abast, sessió, expiració i CSRF; **revocar l'anterior `confirmed`**; validar les noves dades; crear nonce i instant de confirmació. Un POST fiscal corregible autoritzat falla amb **422 editable sense nonce vigent**; CSRF/abast/entrada mal tipada falla **409** sense consentiment ni pas a pagament. REGAL té CSRF d'un sol ús i el nou `begin` substitueix la sessió. CURS vincula el consentiment a l'oferta UC-019 acceptada quan escau.
3. **Identificació i Unicode:** `web/inc/FiscalRecipientIdentification.php` usa còpies pures locals a `web/inc/uc087/`, perquè el host WEB/PAY és separat del filesystem SIF. Presència Unicode/validesa XML 1.0, camp país i província ES es validen sense geonormalització; `id_type/id_country` no suposen activar IDOtro. Escapar el resum i els valors HTML és necessari també després d'un 422.
4. **PAY → SIF:** el transport signat existent passa `billing`, `payer` i `confirmed_at` a `sif/src/Service/CourseBillingConfirmationPolicy.php`. Aquesta política revalida tipus, longitud, país, província, pagador i temps, i `assertSameFrozen` exigeix coincidència exacta amb `confirmed_billing` i `declared_payer` de la intenció. No modificar snapshots de Redsys ja congelats.
5. **Persistència, documents i avisos:** després de l'acceptació signada, **altres UC** governen intenció/cobrament Redsys, factura/registre SIF, assignacions, `fiscal_queue`, custòdia PDF/QR, consulta i notificacions. Aquesta auditoria identifica les fronteres i dependències, **no acredita** E2E, escriptures MySQL, enviament de correus o comunicació AEAT. Les correccions postemissió requereixen rectificació/subsanació classificada; mai UPDATE de factura emesa.
6. **PACK encara incomplet a main:** `web/inc/PackBillingConfirmation.php@ef5c78eff7da1be465b5b87719a96388425f905a` normalitza `billing` i `payer` **abans** de comprovar la sessió/CSRF. `web/pagina_confirmar_facturacio_pack.php@4d517d68adae86808e430b8ad4b6e66b76f64576` encara respon genèricament 409 sense formulari 422 de recuperació. A #1006 el confirmador diferent té blob `ec9f0bc423625f903ef0a4f710206cf521b47183`. **Defectes atribuïts a #1006 / integració #1099; cap implementació competidora en aquest lot.** Cal provar CSRF forjat, 422 editable, invalidació de nonce antic i aïllament d'IDPAG concurrents abans de promocionar.

## Comparació i classificació de fitxers

| Fitxer/grup | Blobs o comparació al tall | Classificació |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | main = #945 `536cd1d63a32a5682fde8887bd900735866190a7` | **Ja consolidat** |
| `web/inc/GroupBillingConfirmation.php` | main = #945 `d03b3a8dfaad2642d06e6a77abd151a819c6714f` | **Ja consolidat** |
| `web/inc/GiftBillingConfirmation.php` | main = #945 `ad8ad82f03660a01cf124851e2009d7688defe6d` | **Ja consolidat** |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | main = #945 `e648ec6c54c94e5810fbf4bb643f94fb985dd0b9` | **Ja consolidat** |
| `web/inc/FiscalRecipientIdentification.php` i tres `web/inc/uc087/*` | main = #945; tres còpies SIF/WEB són respectivament `9a52221e`, `18baaabd`, `666b776e` | **Ja consolidat**, adaptació WEB separada del SIF |
| Tres `web/pagina_confirmar_facturacio_{automatic,grup,regal}.php` | main = #945; blobs `dd357c03`, `d7d092b5`, `aeb813fd` | **Ja consolidat** |
| `sif/config/pay-domain-deployment.json` i `pay-web-dependencies.json` | promoció selectiva #1166, posterior a #1160 | **Adaptat i consolidat**; paquet real NO VALIDAT |
| `sif/scripts/check-uc128-decision-register.py` | absent main; #945 blob `b74507cde597899067dd5a362aabf263231af883` | **Promogut exactament en aquest lot** |
| `sif/tests/test-uc128-decision-register.py` | absent main; #945 blob `903c54ba98d73322e3a8695debc5fbf2e0b85950` | **Promogut exactament en aquest lot** |
| `web/inc/PackBillingConfirmation.php` i pàgina PACK | main diferent de #1006; pàgina #945 diferent de main/#1006 | **Pendent promoció/adaptació per #1006/#1099**, no copiar versions competidores |
| `sif/src/Service/{Pack,Group}BillingConfirmationPolicy.php` i multireceptor | #856 i #1099 obertes, main no prova N receptors | **Pendent de front propietari i decisió fiscal** |
| `web/inc/PackConfirmationToken.php` | main = `codi-drive/web-actual/inc/PackConfirmationToken.php@bd7b9e85...`; absent `original/web/inc` | **Ja consolidat** d'origen, no reintroduir |
| Pàgines `web/pagina_efectuar_pagament_{automatic,grup_automatic,regal_automatic}.php` | `web/` difereix tant de `codi-drive/web-actual/` com de `original/web/` | **Adaptades/canòniques** pel circuit nou; diferència ≠ defecte, no restaurar llegat |
| Normalització CP–població avançada; fitxa/UML antics | `documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md` i `07-uml-integrat/uc-128-normalitzar-adreca-cp-poblacio-abans-factura.md` | **Pendent decisió/revalidació** posterior; exigència universal **SUPERADA PARCIALMENT PER DEC-UC128-MINIM** |

Els tres pagaments legacy tenen, respectivament, blobs main `361cfe89`, `ca980c04`, `54397e4a`, diferents de `codi-drive/web-actual` (`9b291ea0`, `dc9f6b99`, `22ca0f6a`) i `original/web` (`8f3487a2`, `340b05b7`, `6f7c9e6c`). Aquest resultat **no autoritza** a restaurar callbacks antics o escriptures fiscals legacy. `codi-drive` i `original` es mantenen intactes.

## Canvi executable d'aquest lot i proves

- **Codi promocionat:** els dos fitxers Python procedents de #945, sense canviar el blob, comparen additivament el registre de decisions de la candidata amb el de main: cap línia canònica no pot desaparèixer/reordenar-se; exigeixen una única capçalera DEC-UC128 i les tres decisions 069/087/088. La comanda és una eina de governança, **no una validació legal ni un normalitzador postal**.
- **Nova automatització offline:** `.github/workflows/uc128-decision-preservation-no-db.yml`. Només quan hi ha canvis en la decisió, registre, scripts o workflow, executa els 12 casos sintètics Python i contrasta la proposta amb el `main` més recent en GitHub. No usa PHP, base de dades, claus, xarxa del negoci, pagaments ni flags. Un job d'Actions sense passos executats s'ha de classificar com **NO EXECUTAT**, no com PASS/FAIL funcional.
- **PASS executable local, únicament scripts pures:** Python 3, còpia local del contingut exacte de #945 acreditada per `git hash-object` `b74507cd...` / `903c54ba...`; `python3 sif/tests/test-uc128-decision-register.py` → **12/12 PASS**; `python3 -m py_compile` dels dos scripts → **PASS**. També s'ha llegit el registre `main@fd9149ae...`: una única capçalera DEC128, tres decisions referenciades presents. No atribuir 12 PASS a PHP/checkout.
- **Revisió estàtica:** 3 confirmadors WEB/PAY + SIF i 3 pàgines són blobs idèntics a #945, copies pures WEB = SIF; discrepància PACK identificada. No s'ha construït un paquet ni s'ha executat cap suite PHP/Node del checkout complet.
- **NO EXECUTAT / ajornat expressament:** suites natives WEB/PAY/SIF completes sobre checkout real, HTTP/session navegador, CSP amb navegadors reals, HMAC entre hosts, MySQL8, concurrència/rollback, Redsys, AEAT/XSD, PDF final, SMTP, DEV/PRE/PROD; seguir issue #1150 i gates #1134. Un PASS de política sintètica no equival a E2E.

## Dependències i criteri de tancament

1. **#1006/#1099**: confirmar PACK amb protecció CSRF abans del processament corregible, nonce antic revocat després de 422 autoritzat, comprovació POST tipada, sessions per IDPAG, pagador i circuit retorn; comparar blobs selectivament sobre main nou.
2. **#856/#1099, UC-088**: completar/validar fiscalment multireceptor i un sol CHARGE versus N factures sense inventar l'elegibilitat; mantenir fail-closed.
3. **UC-069/UC-087**: entrades operatives encara 503; IDOtro OFF i decisions internacionals sense aprovar. No fer una falsa activació per completar UC128.
4. **Postpujada autoritzada:** verificar configuració PAY/WEB, manifest físic real, sessió/CSRF/HMAC/nonce, dades i hash fiscal immutable, factura/PDF/QR, retries i comunicacions amb la matriu de proves acordada. La comprovació del `main` no és una comprovació del hosting.
5. **Decisió postal posterior:** si s'aborda CP–població, revisar font geogràfica, discrepàncies i expedients sense alterar snapshots ni convertir el catàleg existent en font fiable per suposició.

**Lliurament:** lot independent de governança + evidència i dossier; cap canvi de runtime PHP/SQL. **UC-128 continua PARCIAL / NO-GO**: els tres circuits comuns estan a main, PACK/multireceptor/entorn pendents. Conservar intactes els dossiers històrics; aquest document **SUPERA PARCIALMENT** les fotografies d'abans de #1160/#1166 i de #1170/#1172/#1177.

## Resultat posterior del primer job de CI (19/10/2026)

El workflow offline d'aquesta PR ha retornat `conclusion=failure` al [run #39212832841](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39212832841), job `decisions-only #117929850711`; la consulta explícita de passos de GitHub ha retornat **`steps=[]` (zero passos executats)**. **Classificació: NO EXECUTAT**, sense afirmar una regressió Python ni un PASS de CI. Els **12/12 PASS locals** són independents i continuen limitats als blobs Python pures. No s'ha fet cap rerun, fusió o activació.
