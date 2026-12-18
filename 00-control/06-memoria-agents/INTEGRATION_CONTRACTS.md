# Contractes d'integració — guia de revisió, no API nova

Font: snapshot #2199 i tall PR_COORDINATION_2026-12-18.md. Validar signatures i implementació a HEAD abans de consumir. No és aprovació fiscal ni autorització d'activació.

| Productor | Consumidor | Contracte a verificar |
|---|---|---|
| #2179 | #2112/#2181/#2182 | Titularitat acreditada per cobrament/lot; identitat fiscal i pagador no equivalents. Canvi de curs sense consentiment addicional del pagador segons decisió posterior; no extrapolar a altres operacions. |
| #2181 | #2112/#2113/#2182 | Reserva pròpia exacta per lot, import i expedient; exclusió aliena, versió, traçabilitat. No alliberar abans del consum. |
| #2180 | #2181/#2182 | Evidència externa immutable, registre UC028, settlement i replay sense repetir REFUND; baseline anterior a mutació. |
| #2182 | #2112/#2113/#2181 | Writer compartit, conservació residual, procedència CHARGE, idempotència, fence i projector únic. |
| #2112 | FAC044/#2181 | Canvi massiu amb reserva existent, execució acadèmica i recuperació; verificar lockedCourseCancellation()/massCancellationPlan(). |
| #2182 | WEB/PAY/INTRANET | Projecció postcommit, PREPARE/recover/ACK i exclusió transversal dels mutadors. |

## Criteris d'acceptació proposats per a QA
- Mateixa operació repetida no crea nous moviments; mateixa clau amb payload diferent no s'accepta silenciosament.
- Dues operacions simultànies no poden consumir el mateix residual; reserva aliena no disponible.
- Consum de reserva pròpia i moviments corresponents atòmics; rollback preserva reserva i diners.
- Traspàs parcial conserva romanent per lot i ascendència CHARGE; imports en cèntims.
- Fallada després del commit SIF i abans d'ACK WEB es recupera sense repetir CHARGE/REFUND/traspàs.
- Baseline i settlement acreditats; discrepància a revisió, no inventar saldo zero.
- Canvi de curs no bloquejat només per manca de consentiment del pagador; mantenir permisos, titularitat i guardes econòmiques.
- Proves reals PHP 8.5/MySQL8 amb dues connexions i HTTP/ACL diferenciades de WASM, SQLite i mocks. No Actions com a criteri de bloqueig.
- Gates OFF i mode transitori fins a autorització explícita. No migracions, merge ni desplegament.

## Handoff mínim
PR productora i SHA, fitxer i símbol real, entrada/sortida, propietari de transacció i locks, clau idempotent, errors/recovery, consumidor i SHA, prova reproduïble, limitacions. No crear una API nova per fer coincidir aquesta guia.
