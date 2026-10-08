# UC-014 — Configuració segura de preproducció a pay-pre.prisma.cat

**Data:** 04/10/2026  
**Entorn:** PREPRODUCTION  
**Host de pagament:** `pay-pre.prisma.cat`  
**DocumentRoot:** `public/`  
**BD SIF:** `sif_pre`

Aquesta fitxa conté només valors no secrets i noms de variables. **No copiar-hi claus, contrasenyes, signatures ni secrets HMAC.**

## 1. URLs canòniques de l'entorn

Com que el DocumentRoot del host apunta a `public/`, el fitxer de repositori:

`sif/public/api/redsys/callback.php`

s'exposa a:

`https://pay-pre.prisma.cat/api/redsys/callback.php`

Configuració no secreta:

```dotenv
SIF_ENV=preproduction

SIF_REDSYS_EXPECTED_PAY_HOST=pay-pre.prisma.cat
SIF_REDSYS_RETURN_BASE_URL=https://pay-pre.prisma.cat
SIF_REDSYS_LEGACY_CALLBACK_URL=https://pay-pre.prisma.cat/doit.php
SIF_REDSYS_CALLBACK_URL=https://pay-pre.prisma.cat/api/redsys/callback.php
UC014_COURSE_CHECKOUT_URL=https://pay-pre.prisma.cat/confirmation/
UC014_COURSE_LINK_TTL_SECONDS=<ttl-link-curs-segons>
SIF_REDSYS_COURSE_INTENT_TTL_SECONDS=1800

# Segur per defecte: buit. Només si cal migrar links v1 antics, posar una data ISO-8601 curta i retirar-la abans de DRAIN.
UC014_LEGACY_LINK_V1_COMPAT_UNTIL=

# Omplir només després de contrastar el TPV de proves real.
SIF_REDSYS_EXPECTED_GATEWAY_HOST=<host-oficial-redsys-preproduccio>

SIF_INTERNAL_API_BASE_URL=https://pay-pre.prisma.cat
SIF_INTERNAL_REDSYS_COURSE_INTENT_SIGNED_PATH=/api/redsys/course-intent.php
SIF_INTERNAL_REDSYS_COURSE_STATUS_SIGNED_PATH=/api/redsys/course-status.php

SIF_REDSYS_COURSE_CUTOVER_ENABLED=0
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

`SIF_REDSYS_COURSE_INTENT_TTL_SECONDS` controla quant temps una intenció CURS sense callback es considera reutilitzable; el preflight només admet 300..86400 segons. Una intenció expirada deixa de bloquejar una nova ordre i un primer callback autoritzat tardà passa a revisió/incidència, no a facturació automàtica.

`UC014_COURSE_LINK_TTL_SECONDS` és no secreta però s'ha de configurar al web que emet i valida els links v2; els links expirats fallen tancat i s'han de regenerar. El valor admès pel codi és de 300 segons a 1 any.

`REDSYS_GATEWAY_URL` ha d'apuntar a l'endpoint HTTPS de **proves/preproducció Redsys** configurat per al comerç. `SIF_REDSYS_EXPECTED_GATEWAY_HOST` ha de contenir exactament el host d'aquest endpoint i el preflight exigeix que coincideixin. No copiar aquí una URL o host si no s'ha contrastat amb la configuració real del TPV.

## 1.1. Variables que també han d'existir al web emissor (`www.prisma.cat`)

Abans de desplegar els canvis de `codi-drive/web-actual`, el runtime del web que genera/valida els enllaços ha de tenir, com a mínim:

```dotenv
SIF_REDSYS_EXPECTED_PAY_HOST=pay-pre.prisma.cat
UC014_COURSE_CHECKOUT_URL=https://pay-pre.prisma.cat/confirmation/
UC014_COURSE_LINK_TTL_SECONDS=<ttl-link-curs-segons>
UC014_COURSE_CHECKOUT_HMAC_SECRET=<mateix-secret-del-pont>
UC014_LEGACY_LINK_V1_COMPAT_UNTIL=<buit-o-data-ISO-temporal>
```

`UC014_COURSE_CHECKOUT_HMAC_SECRET` ha de coincidir exactament entre l'emissor web i el verificador del pont. Si existeixen links v1 ja enviats que encara s'han de respectar, la finestra `UC014_LEGACY_LINK_V1_COMPAT_UNTIL` s'ha de definir **abans** del desplegament; ha de quedar buida abans de DRAIN/CUTOVER. No desplegar el canvi al web si aquestes variables no estan preparades.

## 2. Variables sensibles que han d'existir al secret store/entorn

Només comprovar presència, mai registrar el valor:

```text
REDSYS_MERCHANT_CODE
REDSYS_MERCHANT_KEY
REDSYS_TERMINAL
UC014_COURSE_CHECKOUT_HMAC_SECRET
SIF_REDSYS_MERCHANT_CODE
SIF_REDSYS_MERCHANT_KEY
SIF_INTERNAL_API_KEY_ID
SIF_INTERNAL_API_SECRET
SIF_DB_DSN
SIF_DB_USER
SIF_DB_PASSWORD
SIF_LEGACY_DB_DSN
SIF_LEGACY_DB_USER
SIF_LEGACY_DB_PASSWORD
```

El merchant code/key del pont i del callback SIF han de correspondre al mateix comerç i entorn.

## 3. NORMAL — abans de DRAIN

En NORMAL, el checkout candidat conserva el circuit llegat i **no crea `redsys_payment_intent`**. Les proves d'intenció SIF prèvies al tall es fan amb l'endpoint/scripts de prova, no amb un checkout NORMAL.

Flags:

```dotenv
SIF_REDSYS_COURSE_CUTOVER_ENABLED=0
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

Executar:

```bash
php sif/scripts/preflight-redsys-course.php
php sif/scripts/preflight-redsys-callback-queue.php
```

El primer preflight ha de retornar:

```json
{
  "ok": true,
  "environment": "preproduction",
  "cutover_phase": "NORMAL"
}
```

No continuar si qualsevol check és fals.

## 4. DRAIN

Canviar només:

```dotenv
SIF_REDSYS_COURSE_CUTOVER_ENABLED=1
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

Reexecutar el preflight. Ha de mostrar:

```json
{
  "ok": true,
  "environment": "preproduction",
  "cutover_phase": "DRAIN"
}
```

Durant aquesta fase:

- un checkout nou ha de respondre 503;
- la combinació inversa `cutover=0/drain=1` és **INVALID** i també ha de fallar en runtime abans de dependències;
- el bloqueig ha d'ocórrer abans de crear cap nova intenció;
- callbacks Redsys legacy que ja estaven en vol poden continuar;
- revisar logs i `DS_ORDER` pendents fins confirmar que no queda cap sessió TPV llegada oberta.

## 5. CUTOVER CONFIRMAT

Només després del drenatge:

```dotenv
SIF_REDSYS_COURSE_CUTOVER_ENABLED=1
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1
```

El preflight ha de mostrar:

```json
{
  "ok": true,
  "environment": "preproduction",
  "cutover_phase": "CUTOVER_CONFIRMED"
}
```

A partir d'aquí:

- el checkout candidat utilitza `SIF_REDSYS_CALLBACK_URL`;
- els callbacks/checkouts llegats retirats han de respondre 410;
- els retorns OK/KO continuen sent només una vista read-only de l'estat SIF.

## 6. Prova Redsys real

Amb una operació de proves:

1. iniciar el checkout al host de preproducció;
2. completar el TPV de proves;
3. conservar `DS_ORDER`;
4. comprovar callback → notificació → cua;
5. executar worker;
6. verificar `UUID_FACTURA`, `UUID_PAYMENT`, `payment_allocation`, `EXTERNAL_ALLOCATION`, sync llegada i outbox;
7. reexecutar callback/worker i comprovar idempotència;
8. omplir [la plantilla d'evidència](uc-014-plantilla-evidencia-preproduccio.md) sense dades personals ni secrets.

Verificació CLI:

```bash
php sif/scripts/verify-redsys-course-preproduction.php <DS_ORDER>
php sif/scripts/verify-redsys-course-preproduction.php <DS_ORDER> --execute
php sif/scripts/verify-redsys-course-preproduction.php <DS_ORDER> --execute --sync-legacy
```

## 7. Rollback

Abans de retirar físicament l'autoritat fiscal llegada, el rollback controlat és:

```dotenv
SIF_REDSYS_COURSE_CUTOVER_ENABLED=0
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

Reexecutar els preflights després del canvi. No utilitzar aquest rollback un cop el callback fiscal llegat s'hagi retirat definitivament.

## 8. GO / NO-GO

**GO preproducció** només si:

- les variables del web emissor i del pont s'han configurat **abans** de desplegar el codi que les exigeix;

- preflight curs = verd;
- preflight cua = verd;
- URLs/host corresponen a `pay-pre.prisma.cat`, inclòs `UC014_COURSE_CHECKOUT_URL`;
- `UC014_COURSE_LINK_TTL_SECONDS` està definida i la política de caducitat del link està acceptada;
- `SIF_REDSYS_COURSE_INTENT_TTL_SECONDS` és vàlida i la política d'expiració/reintent de la intenció està acceptada;
- el formulari emet un `checkout_token` curt vinculat a `IDPAG + ID_INSC` i el checkout el valida abans de BD;
- `UC014_LEGACY_LINK_V1_COMPAT_UNTIL` és buit/inactiu abans de DRAIN/CUTOVER;
- Redsys gateway correspon a proves i el seu host coincideix amb `SIF_REDSYS_EXPECTED_GATEWAY_HOST`;
- secrets presents i no exposats, inclòs `UC014_COURSE_CHECKOUT_HMAC_SECRET`;
- DRAIN verificat;
- callback SIF accessible;
- prova real conserva traça completa i idempotent.

**NO-GO productiu** mentre no s'hagin resolt la rotació/configuració definitiva de secrets, el drenatge/cutover productiu i la decisió/transport UC-058.
