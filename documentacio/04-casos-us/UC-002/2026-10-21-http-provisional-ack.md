# UC-002 — HTTP 2xx provisional no confirma un CHARGE

**Data:** 21/10/2026. **PR propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), sense PR competidora. **Baselines:** `main@829ac867d93b27bafeba83ed4f626545774589dc`, `#903@51a514e4ba7016a6753ce1301cdd4c6d1ce9da22` abans d'aquest increment. `AGENTS.md`, registre/protocol, DEC-FRAC i dossiers de la UC consultats. No es proposa ni s'aprova cap criteri fiscal nou.

## Defecte de contracte reproduït

`intranet/SifPaymentCommandResult.php::execute()` tractava **qualsevol** `_http_status` int entre 200 i 299 com a potencial confirmació definitiva, sempre que `ok=true` i l'UUID/idempotència fossin tipats. HTTP `202 Accepted` és acceptació de processament, no prova de `CHARGE/CONFIRMED`; `204 No Content`, `206 Partial Content` i altres 2xx provisionals tampoc han de desbloquejar el formulari ni rotar el `command_id` amb una resposta que afirma haver creat un rebut. L'API SIF vigent de registre respon normalment 200 i el wrapper exigeix UUID. No es crea una altra font de confirmació.

## Canvi i prova

- La normalització admet només HTTP `200` o `201` **amb l'ACK complet** (UUID_PAYMENT vàlid, `idempotency_reused` bool, `ok=true` i qualsevol veredicte addicional coherent).
- Qualsevol altre 2xx passa a `PAYMENT_RESULT_UNCONFIRMED` amb `mutation_performed=null`, `recovery_required=true`, sense `refresh` ni reintent de la comanda. Les respostes 4xx/5xx segueixen essent incertes després del dispatch; el `503` predipatch explícit continua gestionat al controlador/JS existent.
- `intranet/tests/uc002-command-result-test.php` afegeix 4 negatives (202/204/206/299) i 1 positiva (201); manté la resta de proves d'ACK, error/recuperació i refresh. El runner `run-uc002-tombstones.sh` ja invoca aquest test, no cal duplicar-lo.

**Blobs exactes:**
- `intranet/SifPaymentCommandResult.php@b1ac99b3ed14dac8c75455c7347d2388f75c9fa9`
- `intranet/tests/uc002-command-result-test.php@e7c302172717cffc65f296a90b8a5f80aab696ec`

## RED / GREEN real, sense connexions

PHP 8.4.24 CLI, layout `intranet/` i `intranet/tests/`, bytes de tots dos fitxers materialitzats iguals als blobs de GitHub. `php -l`: **2 PASS**. Amb blob antic del normalitzador `54d959a3bb1ff54f6a490bae39dfb83ec01a3bae` i test nou, **RED**: el primer cas nou de HTTP 202 falla, exit 255 (el test aborta al primer error; no extrapolar el nombre de fallades). Amb blob nou **GREEN**: `php intranet/tests/uc002-command-result-test.php` = **36 PASS / 0 FAIL, exit 0**.

[Evidència](../../05-proves-i-evidencies/UC-002/2026-10-21-http-provisional-ack-native.log).

**NO EXECUTAT:** runner UC-002 complet, MySQL8/InnoDB, HTTP signat real, CSRF/sessió/rols, navegador/DOM, SMTP, AEAT i DEV/PRE/PROD. Aquesta prova no demostra ni simula un `CHARGE` real ni que el servidor retorni efectivament un 202. No inferir Actions/CI verdes.

## Procedència i dependències

El canvi és una adaptació selectiva del wrapper propi de #903; no hi ha escriptura en `original/` ni `codi-drive/`. **SUPERADA PARCIALMENT** la interpretació permissiva dels 2xx provisionals; els criteris i evidències anteriors sobre els bits d'ACK contradictoris es conserven. Els punts 503/410 continuen intactes. #929 (emissor fiscal F1 manual i prova bancària), #1167/#1130 (modal/notes), #969 (notificació CURS), #946 (journal/projecció), #1016/#1180/#1185 (inspectors) i UC-088 (receptor únic per CHARGE) segueixen fronts separats.

**Estat:** IMPLEMENTAT/PROVAT localment en branca en aquest increment; UC-002 global **PARCIAL/NO-GO**. Cap merge, SQL/DDL, FTP, secret, flag, SMTP, factura, cobrament o desplegament.
