# PRE amb paritat funcional DEV, dades pròpies i destinataris originals

**ID:** DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01
**Data:** 17/11/2026
**Estat de decisió:** ACORDADA expressament per la responsable.
**Font:** «de moment fem que pugui funcionar pre com si fos dev enviant els correus on toquen sense bustia pero amb la seva bd».
**Base de desenvolupament:** `main@f494190f12b7027726d143bed3853678520e4786`.

## Contracte

PRE conserva `SIF_ENV=preproduction`: no s'identifica com a DEV. Els fluxos
funcionals desenvolupats poden utilitzar PRE amb els mateixos controls de
negoci, autenticació, consentiment, idempotència i flags particulars.

| Servei | Domini PRE | BD física PRE |
| --- | --- | --- |
| WEB | `web-pre.prisma.cat` | `web_pre` |
| PAY/SIF | `pay-pre.prisma.cat` | `sif_pre` |
| INTRANET | `intranet-pre.prisma.cat` | `intra_pre` |

Els correus PRE es dirigeixen al destinatari que resol cada flux: comprador,
contacte autoritzat, alumne, Secretaria o destinatari intern corresponent.
No hi ha redirecció a `SIF_DEV_SMTP_TEST_RECIPIENT` ni
`WEB_DEV_SMTP_TEST_RECIPIENT` en PRE, ni s'accepta aquesta bústia com a identitat
real del contacte OTP. El perfil original de correu es llegeix de `web_pre.params`
quan el mateix servei DEV el llegeix de `web_dev.params`.

DEV conserva la seva redirecció QA. PRE comprova les seves BDs i genera URLs
del mateix entorn; un secret, DSN o domini DEV/PROD no és un fallback PRE.
Les credencials són privades i independents. El transport bancari i AEAT
segueixen els modes de proves que corresponen a PRE; aquesta decisió no activa
producció ni modifica cap regla fiscal.

Les eines de diagnòstic exclusives DEV, les dades simulades de la UI i els
planificadors retirats no es converteixen en funcionalitat PRE. L'ampliació
d'entorn no elimina validacions de qualificació funcional/fiscal preexistents.

## Vigència i alternatives

**SUPERADA PARCIALMENT PER aquesta decisió**, només respecte de l'exclusió de PRE
i la redirecció de correu en PRE, la política DEV de
[OTP](DEC-PAY-ACCESS-OTP-2026-11-14-01.md),
[avisos de pagament](DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01.md) i
[Secretaria USOC](DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md).
La mateixa ampliació d’elegibilitat PRE afecta els consumidors WEB/PAY/INTRANET
d’UC020b/UC116, UC088/UC091, UC090, UC111 i UC130. Els gates particulars,
cutovers, aprovacions de contingut sensible i qualificacions fiscals continuen
vigents; no s’aproven imports, devolucions, rols ni grants per aquesta decisió.
La inclusió UC090 de [DEC-REL-UC090-CODI-INCLOS-2026-10-30-01](DEC-REL-UC090-CODI-INCLOS-2026-10-30-01.md)
i el checkout selectiu [UC130](DEC-UC130-CHECKOUT-SELECTIU-MAIN-2026-10-26-11.md)
conserven els seus límits operatius. **PENDENT VALIDACIÓ FISCAL** en els casos
especials que ja la requerien.
Els contractes de negoci i els límits PROD es conserven.

Es descarta posar `SIF_ENV=development` al host PRE: barrejaria les destinacions
de BD, URLs, cookies i correu QA. També es descarta copiar credencials DEV o
fer un reemplaçament global de noms d'entorn sense revisar els consumidors.

## Lliurament i verificació

- DOCUMENTAT: aquesta decisió i el registre canònic, en la branca de treball.
- IMPLEMENTAT: candidata PRE; fitxers i SHA final identificats a la PR.
- PROVAT: proves PHP locals de destinataris i aïllament, regressions i integritat del paquet; resultats i límits al runbook.
- VERIFICAT AL HOSTING: pendent; no hi ha connexions privades configurades en
  l'entorn de treball.
- DESPLEGAT: no; els canvis de codi no acrediten configuració o enviament SMTP.

Abans d'utilitzar PRE s'han de contrastar les taules i permisos de les tres BDs,
el runtime PHP i les configuracions privades de cada host. Les proves de correu
han de conservar l'estat d'acceptació SMTP sense repetir inscripcions ni cobraments.
