# DEC-UC004-RECTIFICACIO-MEMBRES-2026-12-25-01 — Rectificatives agrupades UC004

## Acord i abast

Petició expressa de Meriem: implementar rectificatives parcials i per substitució, connectar baixes i devolucions, integrar main sense activar flags ni sortir del mode transitori. Continuació de #2322/#2328. Codi candidat, NO GO operatiu.

- Contracte UC074/UC005: `correction.grouped_uc004_members` és una llista de {id_insc, final_amount} amb decimals exactes, referència única i import fiscal coherent. Matrícules no seleccionades conserven l'import. S'aprova i es confirma el mateix contracte amb el fingerprint existent. Prova completa abans/després al registre ALTA de la R i a l'auditoria de confirmació; relació i emissió atòmiques. No s'afegeixen línies fiscals individuals.
- I: import negatiu igual a la reducció dels membres. E1 exempt, una sola línia, no permet augmentar cobertura. Revisions successives parteixen dels imports restants, no de la capçalera original. L'original conserva ISSUED fins a reducció completa.
- S: import final corregit de tota la factura, no delta; només sobre original sense altres rectificatives i amb import final positiu (límit existent del builder). Tanca fiscalment l'original. Les rectificatives totals llegades sense àmbit es mantenen llegibles però la baixa automatitzada exigeix prova d'aprovació individual.
- La baixa llegeix l'import individual congelat, l'import fiscal restant, els lots reals i només les rectificatives que redueixen aquella matrícula. El productor transitori exigeix la relació, efecte exacte i aprovació UC074/confirmació UC005; no crea ni confirma cap retorn automàtic. UC028 valida el vincle de cancel·lació i l'origen agrupat, sense tractar l'import de tota la factura com a import del membre.
- Cobrament positiu després de rectificativa encara en bloqueig segur: la projecció WEB, estat de cobrament, successora S i terminal de cobrament necessiten reconciliació abans d'autoritzar noves entrades; no es reutilitza el total antic. Sense canvis de flags, DDL, secrets ni dades de negoci.

## Validació i pendents

30 assercions pures PHP WASM (19 existents i 11 noves) i lint; no acrediten SQL ni transaccions MySQL. Mantenir pendent QA DEV amb dues sessions, aprovació real UC074/UC005, cobrament, PDF, baixa pagada i no pagada, UC028/FAC044 i devolució real. Pendent selector de membres a la UI, productor automàtic d'aprovació des de Baixes, successora S/cobrament dels membres restants, múltiples rectificatives per a una mateixa baixa i especialistes PACK/GRUP/USOC. No declarar tancament funcional ni activar gates.

**Actualització 2026-12-26:** la proposta directa des de Baixes i el cas S després d'I confirmades es desenvolupen a [DEC-UC004-RECTIFICACIO-BAIXES-S-2026-12-26-01](DEC-UC004-RECTIFICACIO-BAIXES-S-2026-12-26-01.md). Els bloquejos de l'apartat corresponent se substitueixen per aquesta decisió acotada; l'acceptació fiscal i operativa i els gates continuen pendents.
