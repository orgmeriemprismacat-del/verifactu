# UC-116 — Revalidació parcial de custòdia de justificants (16/10/2026)

> **Tall immutable:** `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. **Estat:** AUDITORIA ESTÀTICA PARCIAL · NO-GO FUNCIONAL. Aquest document no és acceptació ni substitueix la fitxa funcional històrica. Sense merge, desplegament, migració o flags.

## Abast i decisions
- `AGENTS.md@c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`, registre i protocol de decisions consultats.
- Fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md@e4eb68a90be247b28f7b685fa12cc44a227b6c1d`: revisió manual de secretaria, pendent de descompte no cobrat, inscripció conservada en denegació i nova oferta, retenció de tres mesos després de resolució manual; distribució concreta de permisos Gestió/Facturació pendent de ratificació. Preservar antecedents i no donar les decisions com implementació.
- UC-020 connecta estats de descompte i preu; UC-014 connecta alta/cobrament, però aquesta auditoria no avala modificar-ne el runtime. Prova de recent titulació és un altre UC.
- La PR documental #47 és **fusionada**, no una branca pendent; no aporta servei executable.

## Fitxers observats directament a main (SHA de blob)
| Ruta | SHA de blob | Classificació |
|---|---|---|
| `web/ajax/enviarImatgeCarnetInscripcio.php` | `b1c2be26bb29287150cf044099267afdf32cf630` | **pendent d'adaptació**; no promoure còpia legacy |
| `web/ajax/enviarInscripcio.php` | `e07c92e348e414e16296e76194e1a8450722facd` | **adaptat parcialment** (POST), custòdia no demostrada |
| `web/js1619773569/mostrarInscripcions.min.js` | `62beec20edb7009eecb86b5b1288e2287a032c94` | **pendent de determinar** el contracte d'upload/recuperació actual |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `453bae55207bd2e7ab85b289fb27131342102afc` | **substituït/bloquejat**: resposta 503/UNAVAILABLE abans del llegat |
| `sif/src/Aeat/EvidenceStore.php` | `7bf6e3f70a68ffdea92ee4d9e361ffba33047707` | **ja consolidat per AEAT, no reutilitzable automàticament** per dades personals |
| `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql` | `4a7c29a2e92c7869835d567dcbd971a07abfca8b` | **model SQL definit**, aplicació i consumidores pendents de determinar |

Comparació amb `codi-drive/` i `original/`: la fitxa documenta la procedència i la traça de l'alta, pujada i revisió; **no s'ha fet diff complet byte a byte en aquest tall**. No equiparar divergència amb regressió; no promocionar en bloc.

## Recorregut verificat parcialment i risc
1. El formulari WEB i JS identifiquen `#carnet` segons variant a la traça històrica, però no s'ha completat la revalidació de totes les branques del JS actual.
2. `web/ajax/enviarInscripcio.php` és ara POST-only; la separació entre alta i upload encara requereix una prova E2E actual.
3. **Defecte directament reproduïble per lectura de codi**: `web/ajax/enviarImatgeCarnetInscripcio.php` pren curs/edició/any/documentació directament del POST, deriva un nom nominal de fitxer i la seva extensió des del nom rebut, crida `move_uploaded_file` cap a `carnets/`, respon `0` en fallada, i prepara HTML amb URL directa `https://www.prisma.cat/ajax/carnets/...`. No es veu en aquest fitxer validació de sessió, autoria d'inscripció, vinculació `ID_INSC`, MIME real, mida màxima, hash, directori privat o permís de lectura. No afirmar que el servidor publicat contingui aquest SHA sense prova de desplegament.
4. El wrapper de decisió intranet actual retorna **503** abans d'executar el codi llegat; no presentar el GET mutador històric com a ruta executable avui en aquesta còpia. Cal revalidar el render i l'accés al document independentment.
5. `discount_evidence` és estructura prevista; `Aeat/EvidenceStore` desa intents AEAT, no justificants. Cap dels dos acredita el servei complet de custòdia, recuperació o supressió de la UC-116.

## Errors i recuperació requerits
- Upload absent, de tipus no permès, massa gran, repetit o fallit: cap aprovació ni cobrament; error explícit, reintent idempotent i conciliació entre bytes/metadades sense perdre inscripció.
- Nom/identificador manipulat o actor no autoritzat: denegació en backend i cap URL nominal ni byte exposat.
- Lectura sense permís, fitxer perdut/hash diferent: bloqueig, registre mínim d'incidència i recuperació controlada.
- Revisió manual: actor, permís, estat, versió i prova vigent; comunicació separada d'aprovació i de moviment fiscal.
- Conservació: `DELETE_AFTER` tres mesos després de resolució manual, amb supressió real i evidència; retenció fiscal separada.

## Incidència prioritària de dades
La traça històrica identifica possibles còpies de documents personals a `codi-drive/web-actual/ajax/carnets/`. **No obrir ni copiar fitxers**; comprovar de manera restringida existència, accessos i contenció. Cap reescriptura destructiva d'historial Git sense aprovació i procediment.

## Dependències i criteri de promoció
- Aprovar/revalidar matriu de permisos per rol/persona i especificació concreta del document per categoria.
- Implementar, amb integració coordinada WEB–SIF–INTRANET, storage privat i metadades `discount_validation`/`discount_evidence`, endpoint autenticat de pujada i lectura, decisió manual i retenció; no substituir via antiga sense transició acordada.
- Revisar PR que toquin aquests fitxers just abans de començar el canvi executable: la cerca de PR obertes per `UC116`, `discount evidence` i `enviarImatgeCarnetInscripcio` no ha localitzat una PR amb aquests termes, cosa que **no demostra absència de fronts solapats**.
- No crear implementacions competidores ni barrejar documents sensibles amb AEAT, correus o PDFs fiscals.

## Verificacions
| Nivell | Resultat |
|---|---|
| Lectura estàtica de fitxers enumerats | PASS: lectura completada i SHA fixats |
| Contracte de custòdia segura (code review) | FAIL: handler de pujada sense garanties observables |
| Endpoint intranet de decisió (code review) | PASS: barrera 503 observable; funcionalitat NO DISPONIBLE |
| Diff complet original / codi-drive / canònic | NO EXECUTAT |
| PHP lint, unit, MySQL, navegador, HTTP, SMTP, reintents | NO EXECUTAT |
| Storage privat real, control de rols, retenció, preproducció | NO EXECUTAT |

**Conclusió:** documentació d'auditoria parcial en branca; no declarar la UC-116 completa. No s'han fet canvis runtime en aquesta PR.
