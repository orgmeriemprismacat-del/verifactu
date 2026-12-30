# WEB DEV · recuperació d'intent CURS després d'un SMTP no confirmat

**Evidència:** log 30/12/2026 17:41:16 CET ref `44eb27ada7a7ca09`,
`PRECOMMIT_SMTP_SECRETARIA`, `committed=0`. La còpia curta anterior
ha estat acceptada pel transport. Reintent 18:06:32 CET ref
`f45af1d26f2b8fbd`, `UC107_LOCK_AND_RECEIPT`, línia 103 del rebut.
Aquest segon log evidencia una petició anterior sense coincidència única
de matrícula (no acredita quin IDPAG ni si l'SMTP actual ja funciona).

La protecció UC107 és correcta. La retirada runtime abans dels efectes
(DEC-UC107-REGAL-RECONCILIACIO-DEV-2026-12-30-04) no aplica després del
primer SMTP. El [SQL anterior](../../web/database/diagnostics/UC107_DEV_PAYMENT_LINK_RECONCILE.sql)
és només per a fallades pre-SMTP. No es pot declarar que no s'ha enviat res.
La nova via és una adjudicació humana específica i privada, no un bypass
del mutex ni una nova ruta de recuperació pública.

1. Executar només el primer SELECT de
   [UC107_DEV_PRECOMMIT_SMTP_RECONCILE.sql](../../web/database/diagnostics/UC107_DEV_PRECOMMIT_SMTP_RECONCILE.sql)
   en web_dev. El journal usa UTC; l'hora del rebut depèn de MySQL.
   L'hora sola no identifica un intent. Verificar REQUEST_HASH, ATTEMPT_ID,
   IDPAG i la còpia QA identificada pel mateix IDPAG. No compartir DNI,
   tokens, continguts dels correus ni credencials.
2. En sif_dev executar
   [UC107_DEV_PRECOMMIT_SMTP_PAY_READ_ONLY.sql](../../sif/database/diagnostics/UC107_DEV_PRECOMMIT_SMTP_PAY_READ_ONLY.sql)
   amb aquell IDPAG. Tots els recomptes han de ser zero; revisar també
   qualsevol evidència bancària/legacy i callbacks orfes. Si un recompte
   falla o és desconegut, no autoritzar la retirada.
3. Verificar que exclusivament la bústia QA va rebre els destinataris
   redirect i que no hi ha matrícula activa (inclús per un altre IDPAG).
   Conservar còpia, journal i reserva. Documentar la prova d'operador.
4. Si tots els requisits estan acreditats, omplir localment les variables
   del bloc UPDATE per **un únic intent** (ref original, no la del reintent).
   El SQL comprova clau acadèmica, IDPAG, identitats exactes, absència de
   tokens, matrícula, germans i evidències UC106 competidores. Només modifica
   el rebut UC107 a RECONCILED_ABORTED amb resolució auditada. No modifica
   l'SIF, l'UC106 ni l'assignador i mai reutilitza l'IDPAG.
   `RECONCILED=1`, `RELEASED=1` són l'evidència del tancament.
5. Contrastar el probe SMTP de #2889 sense enviar. Quan estigui acreditat,
   l'anterior clau del navegador retorna CURS_REQUEST_RETIRED. El client
   l'oblida; un nou enviament explícit genera una nova clau i IDPAG.
   No repetir automàticament ni donar per vàlides les notificacions no confirmades.

Si la còpia QA no es pot correlacionar, hi ha altres intents o qualsevol
incertesa, mantenir REVIEW_REQUIRED i revisar individualment.

**Estat:** guió SQL privat, no executat sobre MySQL, cap FTP, cap flag,
cap notificació o matrícula creada i cap manipulació de transaccions
fiscals. La conciliació real requereix les comprovacions i actuació local
indicades. No penjar els SQL a public. No s'altera cap comportament runtime.
