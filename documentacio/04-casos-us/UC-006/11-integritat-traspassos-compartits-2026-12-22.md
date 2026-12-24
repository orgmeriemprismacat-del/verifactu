# #1986 / #2210 — Integritat de l'operació de traspàs compartida (22/12/2026)

Base main a66b53bdfeb088d2e73ae241a12b1d4c3916e1e9. Mode exclusivament transitori; cap saldo, crèdit, moneder, moviment fiscal, canvi de permisos o flag. Decisions aplicables DEC-INTRA-FAC044-FENCE-2026-12-21-04/05, DEC-INTRA-FAC044-V53-2026-12-19-01 i DEC-INTRA-FAC044-ABAST-CANVI-2026-12-19-01. PENDENT VALIDACIÓ FISCAL dels supòsits previs.

## Defectes i correccions

- El namespace de fills FUND|1986|BATCH| no porta el prefix FAC044 de l'ancoratge. La reversió genèrica del fill podia separar una operació atòmica de la reserva i journal originals. El repositori rebutja reversió genèrica de l'ancoratge i tots els fills i rebutja entrades legacy sense pla exacte amb identitat gestionada. No es crea una inversa nova: correspon al propietari original.
- El guard contrasta també correlació, notes i UUID d'operació persistits abans de replay i després de l'escriptor, dins el savepoint. El repositori legacy només contrastava els camps econòmics.
- PREPARE i recovery comproven que qualsevol fill hash té l'ancoratge original amb la mateixa correlació i que la llista inclou tots els fills persistits sota bloqueig. Es bloqueja la projecció parcial, no es modifica IDPAG ni UUID.
- No es modifica l'orquestrador de canvi, baixa o devolució ni s'afegeix una autorització fiscal. Una inversa gestionada no és una reversió parcial legacy.

## Tall d'auditoria i límits

S'han revisat guard, snapshot, commercial evidence, repositori, projector i diferències de #2210. Snapshot concilia CONSUMES actius i arrels CHARGE confirmades; protegeix arrels congelades i detecta excessos, arrels mixtes i atribució no acreditada. Commercial evidence separa owner i consentiment i compara UUID, matrícula, IDPAG i import. El guard aplica el pla exacte, les reserves de FAC044 i savepoints; l'aprovació UC071 es torna a contrastar en replay. El projector conserva IDPAG i separa PREPARE/ACK, afegeix checkpoints held de main. Aquest tall no certifica que tots els productors hagin adoptat aquests contractes.

#2210 continua DRAFT i presenta conflictes amb main. Té dependències de composició privada, acreditació de titularitat / consentiment / autoritat fiscal real, i QA física. No s'ha fusionat. La recuperació no pot substituir la decisió propietària ni repetir diners. El cas multiàmbit continua bloquejat fins aprovació fiscal. No es dona per completada l'auditoria exhaustiva ni el circuit.

## Evidència
Proves noves de namespaces, metadata exacta i fills orfes / correlació alterada. Executades amb PHP WASM sobre classes completes; no MySQL8, HTTP, suite completa ni concurrència física. No efectes reals. NO GO operatiu.
