# Registre viu de casos aparcats, descartats i no incorporats a `main`

**Inici:** 14/10/2026 · **Tipus:** control de decisions d'abast i prioritat, no evidència d'implementació.  
**Font d'autoritat:** instruccions explícites de priorització de la responsable, contrastades amb l'estat real de GitHub.  
**Revisió:** quan es decideixi reprendre, descartar o canviar la prioritat d'un cas; no existeix una data de reobertura implícita.

## Objectiu i regles

Aquest és el punt únic de control dels casos que **deixem de desenvolupar per ara** o que **descartem expressament**. Cada cas manté la seva documentació, PR, codi històric, evidències i motiu; no esborrem feina només perquè avui no sigui prioritària.

- **APARCAT — REPRENIBLE:** decisió explícita d'aturar feina nova i no integrar un candidat; la necessitat funcional pot continuar existint. La reactivació exigeix una nova decisió.
- **DESCARTAT — NO PREVIST:** decisió explícita de no fer aquell cas o variant. No inferir-la a partir d'una PR tancada, d'un `NO-GO`, d'una manca de temps o d'una proposta.
- **BLOQUEJAT — SEGURETAT/OPERACIÓ:** no està autoritzat a funcionar o desplegar-se, independentment de si el desenvolupament comercial s'aparca. Cal mantenir les mesures de custòdia, signatura, idempotència i drenatge dels circuits existents.
- **PENDENT DE PRIORITZAR:** estat per a casos que es volen revisar però **encara no** tenen una decisió d'aparcament. No se'ls ha d'aplicar automàticament l'estat APARCAT.

**Dimensions separades obligatòries:** prioritat de negoci, estat del codi (`original/`, `codi-drive/`, branca, `main`), estat de la PR, comprovacions executades, activació/configuració d'entorn, desplegament i risc d'operacions històriques. **Una PR tancada sense merge no significa codi eliminat ni desplegament revertit; un `NO-GO` no és una baixa comercial.**

## Casos amb decisió expressa d'ajornament

| Cas / abast | Decisió i data | Codi candidat i autoritat real | Motiu i efecte | Estat de revisió |
|---|---|---|---|---|
| **UC-014a · Compra i cobrament canònic de TALLER** | **APARCAT — REPRENIBLE**, 14/10/2026. No prioritzar ara ni implementar/activar el nou circuit. | [PR #842](https://github.com/orgmeriemprismacat-del/verifactu/pull/842) (**TANCADA SENSE MERGE** el 14/10/2026; branca `feat/uc014a-taller-canonical-20261014` preservada, codi no incorporat a `main`); [issue #779](https://github.com/orgmeriemprismacat-del/verifactu/issues/779) (**oberta com a backlog APARCAT, sense treball actiu**); [fitxa `uc-014a.md`](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014a.md). | Concentrar feina en el circuit P1 vigent. No incorporar checkout/worker/projecció WEB de la PR #842 a `main`, no activar flags ni modificar servidor o bases de dades. Mantenir custòdia de callbacks V1 preexistents. | Sense data; només reprendre amb prioritat explícita i nova auditoria. |

**No hi ha, en aquest registre inicial, cap UC declarada DESCARTADA definitivament.** Les propostes de prioritat posterior d'altres casos (per exemple, canvis de participants després d'emetre, UC-016a/b) **no** es converteixen en exclusions aprovades ni s'afegeixen aquí sense decisió expressa. Tampoc s'aparca de forma automàtica UC-014b/JORNADA pel fet d'aparcar TALLER: cada variant necessita el seu acord.

## Fitxa de control UC-014a — TALLER

### Decisió, abast i límits

- **Decisió de la responsable (14/10/2026):** TALLER no és prioritat. Revisar més endavant; de moment, **no implementar aquest codi** i guardar el cas en aquest registre de control.
- **Què s'atura:** nous canvis de funcionalitat UC-014a i tota proposta de fusió, activació, migració o publicació del circuit canònic TALLER de #842. No s'aprova cap prova de venda real a partir de l'existència de sandbox o de la safata REVIEW.
- **Què no s'està cancel·lant:** els tallers com a producte comercial o les inscripcions històriques; tampoc la conciliació, seguretat i preservació dels cobraments que poguessin haver-se originat al sistema anterior.
- **No estendre l'ajornament:** CURS, JORNADA (UC-014b), PACK/GRUP, REGAL, USOC, altres canals o tasques P1 mantenen la seva classificació separada. No inferir exclusions.

### Procedència del material preservat

| Element | Localització | Lectura correcta |
|---|---|---|
| Codi nou de TALLER | [PR #842](https://github.com/orgmeriemprismacat-del/verifactu/pull/842), branca `feat/uc014a-taller-canonical-20261014` (HEAD observat abans de l'ajornament: `a0100fc025b7cc66df29a6c4299aabd7d2725078`) | **Candidat no seleccionat per a la integració actual**, no evidència de codi operatiu, verificat, desplegat ni acceptat |
| Dossier tècnic preparat en aquella PR | [Document UC-014a a la branca candidata](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc014a-taller-canonical-20261014/documentacio/04-casos-us/UC-014/17-uc014a-taller-circuit-canonical-2026-10-14.md) | Esborrany tècnic històric de recuperació, **no** contracte de desplegament aprovat |
| Fitxa original de cas d'ús | `documentacio-pendent-validacio/06-fitxes-funcionals/uc-014a.md` | Fitxa històrica no consolidada com a circuit executable |
| Seguretat històrica TALLER V1 | [PR #753](https://github.com/orgmeriemprismacat-del/verifactu/pull/753), [PR #797](https://github.com/orgmeriemprismacat-del/verifactu/pull/797), `documentacio/04-casos-us/UC-014/16-taller-v1-callback-review-only-2026-10-12.md` i `17-rotacio-redsys-taller-i-drenatge-2026-10-12.md` | Proteccions ja fusionades a `main` **només com a codi**; cap dret a reconvertir REVIEW en CHARGE/F1; condicions de desplegament encara vigents |
| Seguiment de la migració pendent | [Issue #779](https://github.com/orgmeriemprismacat-del/verifactu/issues/779) | Referència de backlog aparcada; no és una ordre d'implementar-la avui |

**Precaució operativa que segueix vigent:** el callback legacy V1 signat pot quedar guardat com `REVIEW_REQUIRED`; per custodiar-lo cal el directori privat `SIF_TALLER_LEGACY_REVIEW_DIR` fora del DocumentRoot i permís 0700. Sense custòdia configurada, el receptor pot retornar 503. Les ordres Redsys V1 antigues s'han d'inventariar i conciliar abans de qualsevol tall o canvi de secrets. No esborreu ni desactiveu a cegues aquest mecanisme pel fet d'aparcar el checkout nou. Un registre REVIEW no és un pagament/factura verificat.

### Allò que caldrà revalidar **si** es reprèn

1. **Decisió comercial d'abast i disponibilitat:** tallers amb places limitades o il·limitades, reserva real, tancament d'edicions i duplicats d'inscripció; contrastar el model actual d'edicions i places en WEB.
2. **Inscripció i checkout:** estat real de `ajax/enviarInscripcioTaller.php`, migració GET→POST/CSRF, import de tarifa del servidor, cèntims exactes, sessions i drets d'accés, caducitat/revocació, pagador declarat vs destinatari fiscal.
3. **Liquidació i fiscalitat:** cobraments Redsys V2 signats, intent SIF immutable, un CHARGE per rebut, `payment_allocation`, F1 només per part descoberta, factura prèvia i classificació fiscal (E1 **no** inferit per analogia).
4. **WEB / BD separades:** vincle original `sif.fact_rels: INSCRIPCIO` amb `web.inscripcions.ID`; comprovar l'esquema i dades existents de `web.fact_rels` i `web_sif_resource_link` abans de recuperar cap writer. Una projecció agrupada no acredita accés individual a factures.
5. **Legacy i recuperació:** callbacks V1 tardans, duplicats, signatura, contrapartida bancària, reversions, replays, caiguda després del commit SIF i recuperació de sync WEB sense segona emissió o cobrament.
6. **Notificacions i proves:** outbox postcommit i anti-duplicació, PHP lint/unitats/CI, MySQL 8, Redsys TEST, E2E WEB–PAY–SIF, custòdia PDF/QR/AEAT, release FTP; cap activació PRE/PROD sense resultat real i acceptació.
7. **Reconciliació GitHub:** tornar a comparar la branca #842 amb el `main` vigent, revisar els canvis que puguin haver quedat obsolets o que ara ja siguin resolts per serveis compartits; **no** fusionar la PR antiga sencera sense auditoria.

### Criteris de reobertura

Una represa ha de tenir **(a)** nova prioritat expressa, **(b)** definició del subcas comercial que realment es vol activar, **(c)** inventari de codi/BDD i callbacks V1 pendents, **(d)** PR nova o revalidada amb gate independent i **(e)** proves abans d'un GO. Cap data ni flag s'estableixen ara.

## Plantilla per a futurs casos

Copiar una fila al registre i completar aquests camps abans de tancar-ne PR o reclassificar-los:

| Camp | Cal deixar anotat |
|---|---|
| UC, variant i nom | Codi exacte i subcas; no classificar tota la família si només s'aparca una variant |
| Decisió i data | APARCAT / DESCARTAT / BLOQUEJAT / PENDENT; qui ho ha acordat i quin abast afecta |
| Raó i impacte | Prioritat, dependències, alternatives i qualsevol efecte comercial/fiscal |
| Codi i documentació | `main`/branca/PR/issue/fitxa, vigència, migració `codi-drive` i antecedents preservats |
| Seguretat/operació | Existència de callbacks, dades, treballadors o sessions en trànsit i com se'n garanteix la custòdia |
| Validació/GO | Què està provat de debò vs preparat o revisat estàticament; flags, desplegament i base de dades |
| Condició de represa | Decisió que desbloqueja, criteris d'acceptació, nou baseline, responsable si està assignat |

**Regla de preservació:** tancar una PR d'implementació ara ajornada **sense merge** i referenciar la seva branca/commit; conservar fitxes, UML i històric datat. No fer `cherry-pick`, rename massiu, rollback fiscal, esborrat d'evidències o canvi de dades reals com a conseqüència d'aquesta classificació.
