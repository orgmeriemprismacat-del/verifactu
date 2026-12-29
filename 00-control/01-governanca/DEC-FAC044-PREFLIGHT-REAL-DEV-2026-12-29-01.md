# DEC-FAC044-PREFLIGHT-REAL-DEV-2026-12-29-01

**Data:** 29/12/2026. **Petició de Meriem:** verificar la disponibilitat
real després de #2740, completar l'acreditació i integrar correccions amb main
en mode transitori sense activar flags. Continua vigent la decisió explícita
de conservar l'acreditació real per a operacions econòmiques, no simular-la.

## Evidència observada

- El formulari PAY DEV `/api/dev-course-preflight.php` ja ofereix FAC044
  (desplegament verificat de la funcionalitat de diagnòstic de #2740).
- INTRANET DEV retorna 401 de sessió caducada. No s'ha afirmat que el saldo
  de la matrícula es vegi ni s'han executat escriptures.
- Meriem aporta la resposta real del preflight: `physical_scope=VERIFIED_DEV_PAIR`,
  dues sessions diferents, `runtime_schema=RUNTIME_READY`, bloqueig del segon
  i accés després de l'alliberament del primer (`isolated_lock_probe=true`).
  Això verifica el mecanisme físic de mutex, **no** el comportament dels
  escriptors de negoci. `owner=OWNER_PERMISSIONS_UNSAFE` i
  `qualification=PROOF_DIRECTORY_UNSAFE`; `schema_sha256=null`.
  La disponibilitat continua sense acreditar-se. La resposta declara
  `actual_writer_cases=NOT_TESTED_BY_THIS_DIAGNOSTIC` i
  `receipt_ownership=NOT_TESTED_BY_THIS_DIAGNOSTIC`.
- El preflight anterior carregava el perfil CUR010, malgrat que la ruta
  wallet utilitza FAC044; i `ok=true` només indicava el mutex. Es corregeixen
  les dues discrepàncies.

## Canvis i límits

- Preflight del mateix host/token i perfil FAC044 real, sense canviar
  usuaris, permisos de BD, flags o secrets. `probe_ok` és el resultat de
  la prova aïllada; `ok` i `writer_prerequisites_ready` requereixen també
  el propietari carregat i l'acreditació real QUALIFIED. Cap d'aquests
  camps acredita el titular d'un rebut.
- Diagnòstic de modes octals i lectura/escriptura efectiva de PHP del
  directori i fitxers fixos de custòdia, incloent inventaris i casos. Sense
  contents, rutes absolutes, credencials o dades personals. Es mostren
  només estats i comptadors permesos dels crons privats de titularitat,
  quan existeixen; no es fan servir com a aprovacions.
- La comprovació de l'esquema estricte indica la causa concreta (taula
  absent, motor, clau, índex). Es manté el contracte estricte acordat de
  CUR010 i l'acreditació FAC044; no s'aprova implícitament una excepció
  a l'esquema. El cas d'esquema original s'ha plantejat a Meriem com a
  decisió separada, sense assumir-ne aprovació.
- Lectura acotada dels manifests FAC044 via el lector privat canònic
  amb comprovació d'identitat del fitxer obert, permís, mida i hash
  existent. Es diferencia absència i permisos insegurs; no es
  generen manifestos, proves, certificats ni titularitats.
- Els fitxers de proves anteriors no existien segons Meriem; es requereixen
  casos reals, revisió/custòdia i aprovacions vigents. No es pot convertir
  una dada WEB, un rebut o una reserva en certificació del titular.

**Proves no BD:** contracte preflight nou (13 casos) PASS, envelope CUR010
(15 comprovacions) PASS, 21 casos FAC044 de #2740, 19 de propietari natiu,
164 wallet i fence compartit PASS. Parse i manifest JSON PASS.
**DEV:** verificació física del candidat #2740 parcial; el candidat nou
continua NV fins a FTP. Acreditació real de tots els escriptors, exclusions
i titularitats pendent de proves de l'entorn i dels documents originals.
Sense operacions econòmiques, DDL, flags, usuaris nous, aprovacions o
simulacions. Els conflictes entre escriptors desplegats i SQL extern
no queden acreditats amb el mutex de prova.
