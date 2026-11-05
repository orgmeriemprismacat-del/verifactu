# Rectificativa històrica: contrast de la inscripció i classificació pendent

**Estat: revisió documental només lectura, 04/11/2026.** Complement factual del
tall C40. No crea una regla fiscal, una aprovació d'importació ni un nou
migrador. Els identificadors, números de factura, notes originals i rebuts que
contenen dades personals es conserven privadament, fora de Git.

## Aclariment rebut i abast

La responsable ha confirmat que la rectificativa pendent anul·la íntegrament la
factura original indicada, després d'una queixa per telèfon i correu, i que es
retornarien els diners. També ha indicat que el motiu es pot contrastar amb la
inscripció relacionada. Aquesta confirmació aporta el vincle i el motiu de
negoci; no acredita que la devolució bancària ja s'hagi executat ni tria per si
sola una categoria jurídica R1–R5.

S'ha contrastat el cas amb els dumps originals i DEV ja fixats, sense consultar
BD reals ni executar el PHP original. No es demana un segon llibre de factures
o un PDF per defecte: GESTIO original continua sent la font d'arxiu autoritzada.

## Cadena documental comprovada

| Pas | Resultat del snapshot | Abast de l'evidència |
|---|---|---|
| Factura original → SIF | Una factura, un enllaç `HISTORIC_WEB_FACTURES/HISTORIC_LINK` i una línia amb el UUID corresponent | Identitat històrica original, sense inventar un origen d'inscripció |
| SIF → WEB | Un bridge `web_dev.fact_rels` amb el mateix UUID; l'agrupació coincideix amb `factura_relacionada` original | Correspondència documental WEB/SIF |
| Agrupació explícita original → inscripció | Una sola inscripció a l'original i una al snapshot WEB, amb el mateix ID | Context documental del lector original, no una nova relació fiscal |
| Motiu de baixa | L'original conserva data i motiu de baixa amb referències a queixa, telèfon, correu i retorn de diners; al snapshot WEB el motiu és buit | Corrobora el motiu de negoci comunicat; no prova una transacció bancària |

No s'han trobat referències tipades `SOURCE_TYPE=INSCRIPCIO/ENROLLMENT` per a
aquesta factura. La relació documental per `FACTURA_RELACIONADA` és explícita
en el model i el codi originals: no s'ha deduït per nom, NIF, correu, curs o
import. Tampoc s'ha convertit aquesta agrupació en `SOURCE_ID` d'inscripció,
entitlement, cobrament o relació fiscal nova.

El codi original conserva `buscarFactura`, que llegeix
`inscripcions.FACTURA_RELACIONADA` per ID, i consultes que uneixen aquest camp
amb `factures.factura_relacionada`:
[`original/intranet/Intranet.php`, línies 113, 357 i 385, referència immutable
revisada](https://github.com/orgmeriemprismacat-del/verifactu/blob/b1f26f630d5b2bd07c189bf09fa98b54512c8f62/original/intranet/Intranet.php#L357).
S'ha llegit aquest contracte; no s'ha executat l'aplicació antiga ni s'han
aplicat filtres d'altes actives per ocultar una inscripció de baixa.

## Les dades de baixa ja tenen procediment de migració

El pla privat existent d'actualitzacions no fiscals conté una única operació
per a la mateixa PK de la inscripció. Inclou `DATA_BAIXA`, `MOTIU_BAIXA` i
`QUI_BAIXA`; els deu valors de canvi preparats s'han contrastat amb el registre
original complet i coincideixen. No cal crear un altre migrador de baixes.

El procediment és el de prevalença de la font original C37:

- [`prepare_private_authoritative_updates.py`](../../scripts/migration/4bd-2026-10-29/prepare_private_authoritative_updates.py)
  reconstrueix les diferències i prepara les imatges anterior i posterior.
- [`source_authoritative_updates.py`](../../scripts/migration/4bd-2026-10-29/source_authoritative_updates.py)
  limita taules i camps, protegeix PK/IDPAG i verifica font, codi i pla.
- [`nonfiscal_batch_runner.py`](../../scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py),
  `source_update_row`, comprova la imatge anterior i rellegeix el resultat.

El pla anterior s'ha utilitzat com a evidència del tractament ja existent.
L'aplicació posterior ha d'utilitzar la preparació regenerada amb els pins del
tall vigent i els seus guards; aquest contrast no autoritza executar un pla
antic contra codi o dades canviats. No s'ha actualitzat WEB en aquesta revisió.

## Imports i rectificacions prèvies

El total de la factura original a SIF coincideix amb l'import de la font
original. La suma de l'original i la rectificativa és zero. S'han recorregut
les 145 files de `factura_rectificacio` del snapshot i no s'hi ha trobat cap
relació prèvia que rectifiqui aquest original.

Això permet proposar **DIFERENCIES** com a representació fidel del delta
històric d'anul·lació íntegra confirmada. **SUBSTITUCIO** expressaria el valor
final corregit, que seria zero; no és una interpretació equivalent de l'import
facial negatiu que cal conservar. La proposta es basa en el significat de
negoci confirmat, la identitat original i l'aritmètica, no només en el signe.

La semàntica ja consta al
[`contracte-rectificatives-negoci-mapper-2026-10-10.md`](../06-compliment-aeat/contracte-rectificatives-negoci-mapper-2026-10-10.md),
§2, punts 4–5, i a
[`RectificationFiscalEffectCalculator.php`](../../sif/src/Service/RectificationFiscalEffectCalculator.php),
línies 31–45. El contrast del snapshot no substitueix la relectura del destí
actual abans d'importar.

## Pendent concret de classificació fiscal

**R1 és una proposta plausible, pendent de classificació fiscal justificada.**
La
[`matriu-tipus-factura-f1-f2-f3-r1-r5-2026-10-10.md`](../06-compliment-aeat/matriu-tipus-factura-f1-f2-f3-r1-r5-2026-10-10.md),
files R1 i criteris de tancament, indica estudiar R1 per reduccions o
devolucions que encaixin en l'article 80 i deixa pendent la política versionada
causa jurídica → tipus. El
[`FiscalCorrectionClassifier.php`](../../sif/src/Service/FiscalCorrectionClassifier.php),
`assertClassificationSpecificPolicy`, tracta explícitament la correcció de
receptor R4; no conté una regla general que converteixi aquesta queixa i
anul·lació en R1. Acceptar tècnicament un valor R1 no acredita aquesta regla.

La migració pot completar la matriu de camps, conservar el motiu original,
lligar la confirmació real de la responsable i preparar la revisió de mode i
parent. La classificació jurídica del cas o una regla aplicable correspon al
propietari fiscal UC-074/UC-005 amb la validació pertinent. No falta per defecte
un altre llibre o document: falta fixar explícitament aquest criteri fiscal.

## Integració posterior amb UC-011

La ruta revisada de la PR #870 ja admet entrada canònica `PROCESS`. El
`HistoricalInvoicePayloadBuilder` exigeix un tipus R explícit;
`HistoricalRectificationEvidence::prepare` normalitza original, mode, motiu i
referència real de revisió. No cal inventar el revisor `HUMAN` que exigeix una
altra ruta de l'adapter legacy. La referència aprovada haurà de quedar estable
per conservar el contracte material i la idempotència.

El `HistoricalInvoiceRectificationLinkRepository` existent torna a comprovar
UUID, número, emissor, estat històric, canal i origen únic dins la transacció.
Són eines de la branca propietària revisada
[`126b54e3`](https://github.com/orgmeriemprismacat-del/verifactu/tree/126b54e3f1051af3ef550e44be46d2d2eb60da3c/sif/src),
amb integració independent; no s'han copiat ni substituït aquí.

Quan el criteri fiscal estigui fixat, es podrà preparar l'entrada d'aquesta R
amb les eines existents i verificar-la sense BD. Un PASS del builder només
validarà forma i imports; l'aplicació DEV posterior continuarà sotmesa als
preflights de cobertura, ledger, identitat, parent i represa del propietari.

El tall C40 conserva les 64 A preparades i la R en revisió; aquest suplement
acredita que el vincle i el motiu de negoci ja han estat aclarits, sense
reescriure els artefactes històrics. S'han executat **0 imports, 0 SQL sobre
DEV, 0 devolucions, 0 modificacions de factures originals, 0 registres AEAT i
0 hashes fiscals nous**. El ledger no s'ha modificat.
