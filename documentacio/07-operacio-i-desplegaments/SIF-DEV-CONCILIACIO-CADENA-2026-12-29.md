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

En hosting sense SSH, un operador autoritzat pot executar aquest script en un cron privat d'una sola execució amb el runtime CLI existent, sortida privada; no exposar PHP al DocumentRoot, no crear un endpoint ni activar un cron d'emissió. L'ordre 36 és el diagnòstic inicial, no una constant: si la prova actual és diferent cal reinvestigar. Codi 0 / CHAIN_AND_QUEUE_VERIFIED_ONLY indica cadena UC035 i vincles de cua verificats amb àncora intacta; no autoritza l'emissió. Codi 1 / RECONCILIATION_REQUIRED, codi 2 / VERIFICATION_UNAVAILABLE o qualsevol advertiment impedeixen donar GO. No verificar un entorn diferent ni inventar acceptació AEAT. El verificador ara comprova també el snapshot local de cues/intents; conciliar separadament custòdia, respostes externes i efectes de negoci amb el propietari de cada operació.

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

## Actualització DEV real (29/12/2026, posterior a la PR #2763)

Meriem confirma l'eliminació expressa de dades de prova. Nova consulta real aportada: `LAST_FISCAL_ORDER=32`, `MAX_ORDER=32`, `RECORD_COUNT=32`. Les files 26–29 són ALTA ACCEPTED; 30–32 són ALTA PENDING. Els prefixos visibles del HASH_FACT_ANT concorden amb els prefixos de HASH_FACT precedents i el del cap amb 32; els hashes estan truncats a la sortida. No s'ha acreditat encara el canvi d'àncora de 36 a 32, ni si 30–32 són originals o noves emissions. **No restaurar automàticament 30–36 ni aplicar l'àncora antiga al DEV actual.** Cal capturar estat actual, atribuir el reancoratge/eliminació, comparar hashes complets internament i distingir els possibles registres eliminats/noves files, reconciliar cua i factures.

Navegació DEV real amb la matrícula del cas original (IDPAG 3000049): cerca 7 compres, 3 àmbits en conciliació; selecció correcta; preu original 70,00 €, descompte 14,00 €, net i pendent 56,00 €. Preparació pendent de cobrament comprovada pel SIF; editor amb dues línies i sense detall redundant; província original buida va requerir introducció manual de Girona al draft. La revisió fiscal retorna esborrany sense número, dues línies, règim EXEMPT E1, IVA 0,00 €, total 56,00 €, link PDF de mostra i pantalla de previsualització de correu amb imports correctes. Retorn a revisió, cap confirmació, factura nova, enviament o cobrament executats. La previsualització fiscal no és emissió ni prova de verificació de cadena. 

La fase 1 s'ha de repetir al nou estat; l'exemple d'ordre 36 ja **no** és una instrucció de restauració. No executar cap restauració sobre la cadena que ara conté ordres 30–32 sense procedència independent. El mode i els flags continuen intactes.

## Ampliació de la verificació de cues (29/12/2026)

[DEC-SIF-DEV-VERIFICACIO-CUES-HASH-2026-12-29-01](../../00-control/01-governanca/DEC-SIF-DEV-VERIFICACIO-CUES-HASH-2026-12-29-01.md). Desplegar només a PAY DEV privat el nou `src/Service/FiscalQueueSnapshotVerifier.php` i el `scripts/verify-dev-fiscal-chain-recovery.php` actualitzat; conserva les dependències de main. No penjar a public ni habilitar rutes. Executar amb el runtime CLI existent, sense activar cap flag, passant l'ordre i hash originals acreditats de l'estat que s'està conciliant. No capturar el hash del darrer registre supervivent per ocultar un salt. El diagnòstic anterior 36 no és l'àncora nova 32; la procedència del canvi ha de quedar atribuïda.

La mateixa transacció READ ONLY llegeix cadena, cues i intents. `queue_audit.status=PASS` i `bindings_verified=true` indiquen vinculació exacta i coherència local. `REVIEW` significa que hi ha estat operacional o evidència terminal que requereix revisió; `FAIL` significa incoherència de vinculació/hash/estat. La sortida agrega estats i codis per ordre, sense PII, i `remote_acceptance_proven=false` evita inferir un enviament. Si supera 20.000 files per taula, atura sense qualificació parcial; no emprar el límit per excloure files. Cap estat de la cua es modifica.

Si phpMyAdmin no accepta una consulta múltiple, executar consultes d'una en una (a l'esquema DEV seleccionat). Primer:

```sql
SELECT c.LAST_FISCAL_ORDER, c.LAST_HASH = r.HASH_FACT AS HEAD_MATCH,
       JSON_VALID(r.PAYLOAD_JSON) AS JSON_OK
FROM fiscal_chain_state c LEFT JOIN factura_registres r
  ON r.FISCAL_ORDER = c.LAST_FISCAL_ORDER
WHERE c.ID = 1;
```

Després:

```sql
SELECT STATUS, COUNT(*) AS TOTAL FROM fiscal_queue GROUP BY STATUS;
```

Són una comprovació inicial, no una verificació criptogràfica completa. L'última evidència real segueix sent la consulta 32/32/32 i preview MICRO 56 €. No s'ha obtingut accés de consulta a phpMyAdmin en aquesta sessió ni executat l'emissió: no GO i cap flag activat. 16 + 36 proves locals PASS, MySQL real NV.


## Via PAY-DEV sense phpMyAdmin (29/12/2026)

[DEC-SIF-DEV-PREFLIGHT-FISCAL-SENSE-PHPMYADMIN-2026-12-29-01](../../00-control/01-governanca/DEC-SIF-DEV-PREFLIGHT-FISCAL-SENSE-PHPMYADMIN-2026-12-29-01.md). Meriem exclou l'accés a phpMyAdmin. El preflight temporal existent [PAY DEV](https://pay-dev.prisma.cat/api/dev-course-preflight.php) ofereix una tercera opció **Cadena fiscal · hashes, cues i intents AEAT**. Només PAY-DEV, token existent introduït privadament i POST; no enviar-lo per chat, URL o Git. No activar UC035_READ_ENABLED ni cap altre flag. No exposar cap fitxer privat al DocumentRoot, mantenir el control temporal existent i retirar l'endpoint en acabar les comprovacions segons el runbook original.

### FTP PAY DEV

Promoció necessària (rutes relatives a `sif/` al repositori i `htdocs/` al hosting):

- `public/api/dev-course-preflight.php` (selector i dispatch existent, amb el mateix token).
- `scripts/preflight-fiscal-chain-dev.php` (script privat).
- `src/Service/DevFiscalChainPreflight.php` (orquestrador de lectura).
- `src/Service/FiscalQueueSnapshotVerifier.php` (de #2768, si no s'havia publicat; ara inclòs al manifest).
- Verificar que `src/Service/FiscalAuditChainVerifier.php`, `src/Service/FiscalAuditReadProjector.php`, `src/Service/AeatTerminalResponseConsistency.php` i les dependències canòniques de main ja són a PAY DEV. El CLI `scripts/verify-dev-fiscal-chain-recovery.php` també consta al manifest, opcional per comprovar l'àncora original acreditada.

Executar el selector amb el token privat existent. El JSON retornat ha d'indicar `environment=development` i `physical_schema=sif_dev`. `CURRENT_SNAPSHOT_VERIFIED_ONLY` + `chain.full_chain_verified=true` + `queues.status=PASS` + dependències natives/control a zero acrediten integritat **actual** de la cadena i cues. `REVIEW`, `FAIL` o `VERIFICATION_UNAVAILABLE` no permeten declarar-les verificades. Conservar redactat l'informe (cap/ordre/hash tècnic i estat) i data; no divulgar el token. `historical_anchor_verified=false`, `issuance_authorized=false` i `remote_acceptance_proven=false` són límits explícits: aquest diagnòstic no recupera registres antics, autoritza emissions ni prova acceptació externa. El cap abans/després es pot comparar sense consultar directament la BD. Quan s'hagi acreditat la procedència i l'estat del DEV actual, la prova d'una factura de test inequívoca ha de passar pel circuit canònic; comprovar resultat, PDF i nova auditoria, sense duplicar cobraments, repetir comanda incerta o enviar a destinatari real no autoritzat.

L'última observació del hosting és l'informe FAC044 anterior i el draft MICRO 56 €. Nou preflight encara no publicat ni executat físicament, no s'ha emès ni enviat. 42+16 PASS locals, 12 contractes estàtics PASS; cap flag activat.
