# UC-111 #1109 — exempció confirmada i factory amb regla real

La responsable respon **«Està exempt d’IVA com a formació»** a la pregunta
sobre el tractament actual JASOM. Es registra
[DEC-UC111-IVA-FORMACIO-2026-10-26-03](../../../00-control/01-governanca/DEC-UC111-IVA-FORMACIO-2026-10-26-03.md)
i s'implementa la dada aprovada, sense una altra pregunta sobre el mateix criteri.

## Canvi efectiu

`Uc111JasomFiscalPolicy` ja conté la regla exacta
`UC111_JASOM_TRAINING_EXEMPT_E1_V1`, amb referència a la decisió, curs JASOM,
EXEMPT/0.00 i causa E1. Reutilitza el mapatge i el tractament de formació del
stager/constructor de factura existents i DEC-FRAC-2026-10-11-06. La confirmació
de la responsable acredita l'aplicabilitat a JASOM; el builder, per si sol, no
hauria acreditat aquesta dada. Exempció i operació subjecta al 0% no es confonen.

`Uc111JasomApprovedSourceFactory::isAvailable()` ara és true. La factory crea el
lector de context sense llegir BD; només la resolució consulta la persona
tipada i l'oferta original. Les noves matrícules congelen la regla junt amb els
imports del calculador servidor, amb els mateixos controls de procedència.
Un snapshot antic amb regla NULL continua denegat, sense backfill ni tarifes
actuals inferides. Regles alterades, versions no aprovades i camps addicionals
es rebutgen. La política no és configurable des del navegador o flags.

S'ha retirat el doble d'autoritat fiscal del runner de factory. El test usa
ara la classe i la regla versionada reals. També s'ha estès la composició HMAC
per passar pel calculador, snapshot, lectors de persona/preu, factory,
coordinador, client #1018 i CAS d'ACK reals. SQL/cURL i els testimonis de sessió
i acadèmics d'aquesta composició continuen simulats; aquests últims tenen els
seus runners independents contra les classes reals. No és HTTP/MySQL/E2E real.

## Proves efectivament executades

[Sortides completes, ordres i 46 blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-26-approved-exemption-offline.txt).
Main reconsultat i incorporat: `9755203d58a6b87092844288e8d2b1c0d07a75b4`.
Fonts amb muntatges només lectura, contenidor sense xarxa:

- PHP 8.4.24 `-n`: **46 lints i 21 runners WEB UC111**, tots exit 0.
- Política fiscal real: **21 PASS**; factory amb regla aprovada real:
  **13 PASS**; font de persona tipada: **77 PASS**; preu/outbox/lector: **94 PASS**.
- Composició HMAC #1018: **59 PASS**, incloent cadena completa amb regla real,
  tres relectures i canvi tardà del preu que impedeix ACK sense un segon POST.
- Regressions PHP del pricing: 33 + 19 + 10 + 21 PASS; selection UC020b 51 PASS,
  admission 20 casos sense fallades; validador acadèmic UC087 exit 0.
- Node 39 + 27 PASS estructurals; PHP 8.4.27 SIF pur journal 10/10 i recipient
  13/13. No sumar comprovacions compartides com a cobertura independent.

## Límit de dependències, sense nous dubtes de negoci del proveïdor

**SUPERADA PER aquesta confirmació/implementació** la manca d'IVA/exempció i el
registre buit dels dossiers anteriors. Identitat, imports originals, procedència
i política fiscal ja componen el proveïdor; #1173 no té ara una dada de negoci
pendent per aquesta via. Els dossiers anteriors conserven els seus blobs i
resultats històrics. Les regles comercials del saldo continuen aprovades i intactes.

Queda pendent la integració propietària #1018, encara OPEN/DRAFT, sense copiar-ne
el client al canal canònic. La CLI continua fallant abans de BD perquè falta
aquesta dependència canònica. Les migracions UC111/UC087 estan **preparades,
NO executades**; cap gate de pricing/dispatch/transport s'ha activat. Les files
històriques sense l'evidència original no es qualifiquen automàticament.

Secretaria/journal #915, custòdia #965/#1044 i grants #1046 conserven els seus
fronts. MySQL/InnoDB/Performance Schema/permisos/dues sessions, transport
HTTP/TLS/HMAC, resultats incerts i recorregut complet requereixen la seva
qualificació real posterior. L'aprovació funcional no acredita un dictamen
tributari extern: **PENDENT VALIDACIÓ FISCAL quan pertoqui** per a l'entorn.

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT:** sí, fins al límit de les
dependències. **VERIFICAT AL HOSTING / DESPLEGAT:** no. Cap merge a main, DDL,
flag operatiu, correu, Redsys, factura ni altra operació fiscal real.
