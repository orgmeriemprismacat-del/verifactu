# DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03 — membres i preus en una sola confirmació

**Data:** 24/10/2026. **Origen i aprovació expressa:** la responsable de PrisMa confirma «Recomanació sobre la pregunta 8: fem el que recomanes». La recomanació formulada és confirmar **conjuntament la composició del grup i els preus** després de mostrar una previsualització dels canvis. **Estat:** ACORDADA FUNCIONALMENT; documentada només a PR #1301 (OPEN/DRAFT, no main), sense implementació del coordinador ni desplegament. UC-130 continua numeració proposada pendent d'alta formal.

## Regla aprovada (D130-11)

1. Les incorporacions/retirades de participants i els seus efectes sobre tarifes per curs i pactes per matrícula formen **una proposta comercial única** en esborrany, amb identificador i versió.
2. Cada canvi d'esborrany genera automàticament el **preview complet abans/després** de membres, preus i totals en cèntims. Recalcular manualment refresca la mateixa proposta. Una proposta no modifica la composició efectiva ni els preus vigents.
3. Secretaria o Gestió, després de revisar la proposta completa i els motius d'excepcions, executa **una confirmació expressa** de tots els canvis admissibles. No s'ofereix un botó independent per aplicar la composició i un altre per aplicar imports sense coherent relació.
4. En el domini transaccional comercial propietari, la confirmació és **tot o res**: amb sessió/rol/CSRF, clau idempotent i hash de proposta, lock i versions, revalidació d'inscripcions, places, unicitat activa, tarifes per cada curs, preus pactats, estat SIF i imports exactes. Un error deixa **tant membres efectius com preus efectius anteriors intactes**; retorn 409/422/503/REVIEW tipificat i nou preview.
5. Després de confirmar, guardar la nova **versió coherent de membres i de preus**, actor, data, motiu, fonts/versions i traça de l'intent. El mateix requestId amb el mateix payload retorna el resultat anterior; si el payload canvia, conflicte. Un timeout després del commit requereix consultar journal abans de repetir.
6. Un grup PAGAT és **de consulta**, amb accions de modificació deshabilitades i mutacions bloquejades al servidor. Pagaments parcials/incerts resten preventivament bloquejats fins a decisió específica. No alterar IDPAG, DS_ORDER, factures, CHARGE o payment_allocation històrics; un receptor fiscal per pagament.

## Límit d'atomicitat, especialment amb noves matrícules UC-107

**Tot-o-res significa la transacció de la composició COMERCIAL i els seus preus dins de la BD/servei comercial que els governa**, un cop el model real i el límit transaccional s'hagin definit. **No** es promet una transacció distribuïda entre INTRANET, WEB, PAY/SIF i UC-107. Una nova matrícula acadèmica requereix la seva pròpia alta validada UC-107; fins a la confirmació comercial no es considera adscrita efectivament al grup ni s'inicia un cobrament UC-130. Si UC-107 ja ha persistit la matrícula quan falla la confirmació comercial, conservar la matrícula amb estat/traça adequats per reprendre o revisar l'adscripció, sense anul·lar-la silenciosament ni simular rollback interservei. Codex ha d'explicitar el tractament d'aquests intents, amb reconcilació i cap factura/cobrament per la mera proposta.

## Alternatives descartades i antecedents

- **Descartat:** confirmar participants primer i preus després amb un interval en què el grup efectiu no concordi amb els seus preus.
- **Descartat:** recalcular i aplicar automàticament una tarifa en afegir membres, o substituir pactes sense acceptació.
- **Pendent fora d'aquesta decisió:** model físic, permisos tècnics reals, congelació exacta amb intents bancaris, pagaments parcials, fiscalitat postcobrament (**PENDENT VALIDACIÓ FISCAL**) i execució de migracions.
- **COMPLEMENTA** DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01 (preview automàtic i pacte preservat) i DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (rols, trams, bloquejos). **SUPERADA PER aquesta decisió** la qualificació «D130-11 pendent/recomanada, no aprovada» dels dossiers i encàrrecs del mateix 24/10; els antecedents romanen documentats.

**Traçabilitat:** UC-130 fitxes 01/03/04/05/06/07/08, UML FINAL de confirmació i activitats, PR #1301 i issue #1299. Implementació de preview PHP a PR #1310 (DRAFT, no main), PAY/SIF PR #976/#1099 i WEB UC-118 PR #1287 (totes independents). No autoritza merge, desplegament, FTP, migració, DDL, flags ni operacions fiscals reals.
