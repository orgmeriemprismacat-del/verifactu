# UC-023 — Correcció del circuit operatiu real: banc, Analitzador TPV i Passar pagaments

**Data:** 23/10/2026. **Font:** aclariment explícit de la responsable del projecte. **Estat:** procediment operatiu actual CONFIRMAT; integració tècnica SIF d'aquest procediment **PENDENT**. Aquesta nota revalida l'abast de la PR #1228; no concedeix permisos nous ni autoritza activació.

## Procediment actual de PrisMa

1. **Transferència o cobrament manual:** una persona autoritzada consulta directament l'entitat bancària i comprova l'ingrés. La constatació humana és l'origen de verificació real; un camp emplenat al formulari no és, per si mateix, prova que l'ingrés existeixi.
2. **Analitzador TPV:** la intranet analitza el fitxer del TPV per trobar cobraments no processats, duplicats o discrepàncies. És un procés de diagnòstic/conciliació, no un emissor automàtic de factures ni un segon CHARGE.
3. **Passar pagaments:** la intranet és el circuit operatiu actual per registrar transferències comprovades i passar registres de cobrament que no s'han processat. El seu escriptor llegat no és per això un escriptor SIF vàlid ni es pot restaurar per a Veri*Factu.

**SUPERADA PER aquest aclariment operatiu:** la premissa que el projecte necessita seleccionar un nou banc, proveïdor d'open banking o ERP *abans de poder implementar el flux funcional*. El banc ja es consulta directament. El que falta és deixar **traça durable de la comprovació real** i connectar la comanda amb el SIF, sense transcriure com a prova bancària una declaració lliure de l'usuari.

## Evidència i criteris de seguretat proposats per a l'adaptació SIF

- Vincular exactament la transacció de banc consultada (entitat, referència original, data, import en cèntims i identificador estable del moviment, si n'hi ha) a la matrícula/IDPAG, amb actor autenticat, rol d'autorització, data/hora de comprovació i justificació.
- Custodiar, quan estigui disponible i sigui necessari, un justificatiu o extracte original en emmagatzematge privat; conservar hash SHA-256 i identificador d'evidència, evitant exposar IBAN i altres dades innecessàries en logs o a la resposta HTTP. El justificatiu **no s'ha de fabricar** quan no existeix.
- L'evidència d'una **revisió humana del banc** no és una **signatura criptogràfica emesa pel banc**. La PR #1228 proporciona un importador de signatures **Ed25519 externes** per a una font automàtica/segregada, però aquest camí NO implementa per si sol el circuit actual de comprovació humana. No exigir-lo com a única opció sense una decisió d'arquitectura i permisos enregistrada.
- Un futur registre intern de revisió hauria de tenir identitat de l'actor servidor (no dictada pel navegador), prova de consulta, camp d'estat explícit i append-only, relectura bloquejant per `RECEIPT_REFERENCE`, verificació d'identitat/receptor/cobertura i idempotència; el SIF no ha d'acceptar una marca `paid=true` sense aquesta evidència.
- **Transferència:** si no hi ha F1 prèvia, usar la primera F1+CHARGE+assignació+lot en una sola transacció; si hi ha F1, aplicar únicament el cobrament sobre factura existent. Mai emetre F1 nova per un cobrament ja facturat.
- **TPV:** els pagaments absents del llegat no són automàticament absents del SIF. Comprovar `DS_ORDER`, intenció, notificació signada, job, `payment_transaction`, `payment_allocation` i factura abans de recuperar res. Si el cobrament és al SIF però manca projecció WEB, recuperar **només la projecció**. No tornar a liquidar el cobrament com a MANUAL.
- Un resultat ambigu (COMMIT, callback tardà, discrepància de banc o import, fila duplicada, devolució o receptor diferent) → REVIEW/RECONCILE, mai replay cec, F1 duplicada ni confirmació fictícia.

## Recorregut de codi i titularitats revisats

| Peça | Estat verificat | Límit |
|---|---|---|
| `codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php` | Font històrica de la pantalla TPV | Referència; no promoure en bloc |
| #916 (UC-025/025a) | Parser, custòdia/diagnòstic i pantalla TPV implementats en PR draft | No és escriptor fiscal ni prova de liquidació |
| `intranet/ajax/alumnes/efectuarPagament.php` en main | **503 incondicional abans de codi funcional** | Passar pagaments SIF no actiu |
| #903 / #1218 (UC-002) | Consumidor i projecció en branques | No fusionats; mantenir 503 i GET 410 fins a acceptació |
| #929 + #1228 (UC-023) | Primera F1 manual, CHARGE i evidència signada en branques | Falta **adaptador de la comprovació humana bancària** i integració sense segon writer |
| #1022 / #1145 | Diagnòstic de només lectura, en branques | No equival a un cobrament |
| #1139 (UC-052) | Decisió explícita anterior | **No** implementar Passar pagaments dins UC-052 ni reencuar INCIDENT per aquesta via |

### Separació de fronts

La propietat de l'adaptació global de **Passar pagaments** a SIF està **pendent de delimitar**; l'issue #1139 prohibeix donar-la per assumida per UC-052 o per una altra UC sense acord. Aquest document NO transfereix el propietari a #929 o #903: enllaça els contractes i preserva el bloqueig de mutacions.

**Completitud verificada:** procediment real i fronteres del codi identificats; **NO executat** PHP/MySQL/FTP/desplegament/proves d'entorn. Flags desactivats, 503/410 preservats. Cap canvi a original/, codi-drive/, main, dades o permisos.
