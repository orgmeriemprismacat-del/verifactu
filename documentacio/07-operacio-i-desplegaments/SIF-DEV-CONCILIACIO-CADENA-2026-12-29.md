# SIF DEV · conciliació d'una cadena amb predecessor absent (29/12/2026)

Abast exclusiu: `sif_dev`, mode transitori existent. Decisió [DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01](../../00-control/01-governanca/DEC-SIF-DEV-CONCILIACIO-CADENA-2026-12-29-01.md).

## Evidència inicial i límit

Consulta facilitada per Meriem: `LAST_FISCAL_ORDER=36`, `FOUND_ORDER=NULL`, `MAX_ORDER=29`; el registre que hauria de precedir qualsevol nova emissió no és disponible. El cap és una àncora de la cadena interna, no el número visible de factura. No demostra l'absència d'altres salts ni identifica les factures o l'estat AEAT de 30–36. El diagnòstic no modifica cap taula.

## 1. Capturar la prova actual (phpMyAdmin)

Seleccionar `sif_dev`; executar complet el fitxer [2026_12_29_dev_fiscal_chain_reconciliation_readonly.sql](../../sif/database/diagnostics/2026_12_29_dev_fiscal_chain_reconciliation_readonly.sql) en una sessió MySQL 8. Aturar-se si TARGET no és DEV_ONLY. Consultar els resultats (cap/àncora, intervals absents, metadades i enllaços, còpies de cua, dependències). Guardar privadament l'ordre i l'hash originals, hora i entorn. No enganxar PAYLOAD_JSON, XML, NIF, correus, secrets o evidències personals al xat.

El fitxer detecta possibles fonts, no valida el hash canònic ni l'acceptació AEAT. Cap còpia de cua equival per si sola a la fila original: hi falten ID del registre, dates, estats, XML/resposta i controls vinculats. No confondre factures històriques sense ALTA nativa amb factures natives perdudes.

## 2. Recuperar únicament l'origen acreditat

- Coordinar una finestra de manteniment DEV amb responsable i propietaris d'emissió/cobrament/worker. No canviar flags ni tocar PRE/PROD. Aturar operacions concorrents abans de qualsevol còpia/restauració; si no es pot garantir la finestra, no escriure.
- Exportar còpia completa del DEV actual i custòdia privada relacionada i guardar verificació d'integritat i reversibilitat. Conservar les cues, intents, numeració, factures i moviments existents; no netejar intents ni reserves.
- Identificar la còpia original **anterior a la incidència** (o evidència immutable equivalent, completa i aprovada) i inspeccionar-la aïlladament, mai importar el dump sencer al DEV viu. Comparar físicament tots els registres superposats, àncora, UUID i num_visible, hash intern, Huella AEAT, predecessor, ID, PAYLOAD_JSON, XML, ESTAT_AEAT, responses, dates, controls, intents, documents, cues, efectes econòmics i projeccions. Preservar la traçabilitat de l'origen i distingir prova d'enviament d'acceptació.
- Validar la recuperació en una còpia aïllada de l'estat actual: inserir exclusivament les files originals que falten amb els seus valors, IDs i dependències originals, després de demostrar que no col·lideixen ni alteren files vigents. No substituir ni reescriure files ja existents. No crear un ALTA, document, pagament, intent ni resposta AEAT nous per reproduir un efecte antic. No desactivar foreign keys. No modificar fiscal_chain_state ni fiscal_sequence per ocultar el buit. Si s'identifiquen altres estats inconsistents, cal una conciliació específica amb prova, no continuar.
- Només un operador autoritzat, amb còpia completa original i comparació aprovada, pot aplicar la restauració exacta al DEV viu en transacció, sota locks de l'owner fiscal i finestra sense escriptors. Revalidar l'àncora capturada i totes les precondicions sota lock. Si algun criteri no coincideix o la verificació falla, ROLLBACK; no generar un intent nou. No es proporciona INSERT/UPDATE genèric: encara no existeix evidència de les files concretes ni de les seves dependències.
- Si no hi ha còpia, evidència completa o prova que resolgui el buit, mantenir el bloqueig. Una eventual cadena de proves nova i aïllada requeriria una decisió específica i custòdia de l'històric, no és una conciliació del cap actual.

## 3. Verificació posterior

Repetir l'SQL de lectura; cap amb registre i hash exactes, absència de salts i dependències conciliades. En la mateixa finestra, amb SIF_ENV i configuració DEV existents, executar el verificador privat amb l'ordre i el hash **abans** de restaurar, no prendre el darrer registre supervivent com a àncora:

```sh
php sif/scripts/verify-dev-fiscal-chain-recovery.php 36 HASH_ORIGINAL_DE_64_HEX
```

En hosting sense SSH, un operador autoritzat pot executar aquest script en un cron privat d'una sola execució amb el runtime CLI existent, sortida privada; no exposar PHP al DocumentRoot, no crear un endpoint ni activar un cron d'emissió. L'ordre 36 és el diagnòstic inicial, no una constant: si la prova actual és diferent cal reinvestigar. Codi 0 / CHAIN_VERIFIED_ONLY indica únicament cadena UC035 verificada i àncora intacta; no autoritza l'emissió. Codi 1 / RECONCILIATION_REQUIRED, codi 2 / VERIFICATION_UNAVAILABLE o qualsevol advertiment impedeixen donar GO. No verificar un entorn diferent ni inventar acceptació AEAT. Conciliar separadament totes les cues/estats/respostes i vincles, amb el propietari de cada operació.

## 4. Acceptació real després de restaurar

| Comprovació | Criteri |
|---|---|
| Intent anterior incert | Consultar la comanda original al SIF; factura i reserva si existeixen es recuperen; tancament només quan SIF certifica absència d'efectes. No duplicar. |
| Cerca i previsualització | Cas de prova conegut, CURS amb descompte documental acreditat, alumne i empresa, original de preu acreditat, descompte negatiu i IVA exempt segons circuit comú, total coherent. |
| Emissió | Amb una operació DEV de prova explícitament autoritzada i inequívoca, F1 canònica, següent ordre i hash intern/Huella correctes, una fila de registre i una cua correlacionada, sense duplicar factura ni CHARGE; reconsulta de la mateixa comanda. |
| Resultat i PDF | Recuperació de factura real, PDF custodiat, visor i dades fiscals concordants. |
| Cobrament i correu | Contrastar modes i guards vigents, assignacions originals i cua/estat de correu QA; no inventar rebuts, enviar a clients reals ni activar cap flag. |
| Postflight | Repetir auditoria global amb nova àncora esperada i verificar efectes exactes de la prova; registrar refs i resultats no personals. |

Cerca PROVA observada després de refrescar sessió (0 compres, 1 àmbit pendent de conciliació). Cap emissió real executada. Tests locals 36 PASS UC035 i 1 regressió predecessor PASS amb PHP WASM/SQLite, no dades reals. Verificació SQL MySQL, recuperació i circuit real pendents d'accés i còpia original.
