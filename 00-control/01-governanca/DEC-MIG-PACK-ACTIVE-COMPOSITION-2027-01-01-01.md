# DEC-MIG-PACK-ACTIVE-COMPOSITION-2027-01-01-01 — Composició i recàlcul operatiu

**Acordada per Meriem el 01/01/2027**, petició expressa de resoldre incidències dels PACK, adaptar el migrador, integrar-lo al mateix panell i main, sense modificar dades ni activar flags.

> **SUPERADA PARCIALMENT PER [DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01](DEC-MIG-PACK-ACTIVE-ONLY-2027-01-01-01.md)**: des d'aquesta nova decisió, la ruta A no accepta cap C/X ni cap pack amb conjunt no publicat exactament; la normalització històrica en bloc es difereix. Es conserva el text original com a traçabilitat.

## Motiu i abast

El PREVIEW operatiu `prod-pack-operatiu-20270101-01` ha acabat amb 264 famílies observades, 0 candidates; 204 `PACK_COMPOSITION_NOT_UNIQUE`, 12 `HISTORICAL_CATALOG_DRIFT`, 4 `INCOMPLETE_PACK`, 3 `MIXED_OR_DUPLICATED_COHORT`, 41 `REVIEW_HISTORICAL_MEMBERS`. L'alta WEB (`web/public/ajax/enviarInscripcioPack.php`) usa la composició publicada amb els predicats de packs, curs i informacio, mentre que el lector antic comptava també les edicions no publicades. La comparació de tarifes abans exigia identitat de totes les metadades. Això explica bloquejos plausibles, no acredita la causa individual de les 264 famílies.

## Decisió i límits

- A (OPERATIONAL_UNPAID): cohort activa 0/1/M, exacta, un únic titular, tipus P, sense D; no reprice dels membres C/X. Només s'admet història C/X protegida, mateix titular, sense pagament, factura, despesa, fracció o snapshot; preu arxivat positiu només amb marcador de pack coincident explícit. La cohort activa ha d'acreditar independentment composició i total originals. Empremta completa dels C/X a GESTIO i WEB, preservats en PREPARE/APPLY/RECONCILE; cap moviment ni canvi de preu d'aquests membres. Això revisa l'exclusió indiscriminada anterior únicament per A i sota aquestes condicions. B conserva la conciliació de set plans i revisió de cohorts mixtes històriques.
- Composició única: intersecció de totes les edicions inscrites i conjunt exacte de files del catàleg o conjunt exacte publicat segons el checkout, sense duplicats de les edicions requerides. El marcador original, si existeix, determina el pack. No es permeten subconjunts, ambigüitats o components incomplets. La visibilitat actual no serveix de tarifa històrica: cada data d'inscripció requereix tarifa individual i de pack única, import original coincident en GESTIO i WEB, suma preexistent exacta; es conserven les dues empremtes completes. Les diferències no econòmiques de metadades ja no invaliden A. Les tarifes d'avui mai no substitueixen les originals.
- Snapshot checkout complet i coherent: ALREADY_NORMALIZED si la distribució, els imports i els tokens coincideixen; si no, revisió sense reescriptura. Sense prova de preu, titularitat, imports o composició es manté la revisió.
- Candidat operatiu: repartiment proporcional en cèntims del total original entre les línies actives; PAGAMENT zero i invariable. Sense evidència de despesa, factura, moviments, fons, pagament, intents ni notificacions; contrast directe també per IDPAG i prova canònica de propietari. PREPARE rellegeix i segella només casos acreditats; no inventa registres. APPLY conserva els permits, còpia i aturada d'escriptors exigits. Zero READY bloqueja APPLY. RECONCILE manté l'evidència original; cap GO automàtic.
- Panell: resum agregat de candidats, motius, tècnica de composició, protecció històrica, progrés i SHA exacte del report. No conté PII ni accions de BD. Nou run PREVIEW per versió de prova; no es reutilitza el run antic ni es repeteixen plans o migracions aplicades.

## Alternatives descartades

Recalcular amb el catàleg actual sense provar preu original, ignorar components mancants, assignar a C/X, reparar imports per quadrar, fabricar moviments o aplicar tots els casos sense preflight. Les excepcions no acreditades continuen visibles.

## Evidència i estat

IMPLEMENTAT i PROVAT contractualment PHP 8.3 WASM, amb casos sintètics de composició, import, estats, snapshot, pagament directe i controls del panell/coordinador; no és prova MySQL real ni de hosting. Pendent FTP i nou PREVIEW operatiu PROD. No es modifica el checkout WEB, la intranet ni cap UC de cobrament; migrador privat i panell únicament. Cap DML, DDL, canvi de flag, permís, cobrament o emissions executats. PENDENT VALIDACIÓ FISCAL per qualsevol reconciliació amb dependències econòmiques; NO GO.
