# UC-016 — Enllaç de pagament GRUP amb HASH al camí, 09/11/2026

**Estat:** correcció de codi preparada en branca; entorn DEV pendent de prova.
**Abast:** la URL de pagament que s'inclou en el correu després d'una
inscripció GRUP. No altera l'alta, les confirmacions acadèmiques, el
journal UC107, la numeració d'IDPAG, les assignacions, el SIF o Redsys.

## Defecte de main

web/app/DescompteGrup.php construïa l'enllaç del correu amb
PrismaPayUrls::url('/pagaments/') . '#' . $paymentToken.

Els fragments (#TOKEN) no formen part de la petició HTTP. El gateway
PAY i el lector de pagaments consumeixen el token signat en la
URL original /pagaments/HASH. Un GET a /pagaments/#HASH arriba
al servidor sense el token; no permet validar l'IDPAG.

## Reparació

L'enllaç de pagament recupera /pagaments/HASH, compatible amb la ruta
original i amb el lector PAY actual. Es respecta la política existent:
- Cutover gp2 OFF: bearer històric V1 signat amb keyEncriptar.
- Cutover gp2 ON: bearer gp2 amb caducitat explícita i control de
  compatibilitat dels enllaços V1 anteriors.
- La confirmació acadèmica manté el token V1 original, separat del
  token comercial de pagament i del journal.
- El callback, worker, intencions de Redsys, SIF, factures i
  gestió de fraccions no canvien.
- Si SIF_REDSYS_GROUP_CUTOVER_ENABLED i el circuit per receptor estan
  desactivats, la vista no ofereix una targeta que el preflight rebutjaria
  amb HTTP 503; en mostra la indisponibilitat sense crear intents.

## Acceptació pendent

1. node web/tests/uc016_group_payment_invitation_path_contract.cjs.
2. php -l web/app/DescompteGrup.php.
3. Provar a DEV la inscripció GRUP ordinària 3+ participants, amb
   email de prova: l'enllaç ha de seguir /pagaments/HASH (no #HASH).
4. Reobrir aquest enllaç i revisar les dades del GRUP, import total
   i pagaments previs; continuar a confirmació fiscal i Redsys TEST.
5. Verificar callback, CHARGE únic, assignacions entre membres,
   factura adequada i retorn d'estat SIF, sense dobles ordres.
6. Per gp2 ON, comprovar expiració i denegació d'un V1 no autoritzat;
   no activar gp2 només per arreglar la URL.

## Governança

Reparació tècnica dins la regla original de PAY i la DEC-FRAC-2026-10-11-01/05;
no modifica decisions comercials/fiscals. Enllaços revocats o IDPAG reemès:
issue #741. Acceptació del GRUP: issue #1381. Cap autorització de
desplegament, migració, flags o pagaments reals.
