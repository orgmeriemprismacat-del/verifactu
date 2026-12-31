# DEC-MIG-WEB-PROD-PHASE2-2027-01-01-01

**Aprovació i abast:** 01/01/2027, Meriem, «prepara el segon pla de migració de
WEB PROD amb els camps nous i les projeccions històriques pendents. integra-ho
amb el main, sense activar cap flag ni modificar el migrador SIF que estic
executant». Aprovada la preparació, no l'aplicació ni nous criteris fiscals.

**Motiu:** primer pla WEB informa 118.986 matrícules, IDs i claims; IDPAG màxim i
seqüència 184749. Les quatre columnes noves es van deixar diferides expressament.
Mentre el pla documental SIF continua, separar una observació sense escriptures.
Reutilitzar la fotografia inicial WEB renovada i les regles aprovades de
DEC-MIG-PROD-INSC-FIRST-2026-12-31-01 i DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14.
No substituir cap decisió; no ampliar el permís del motor actual.

**Alternatives descartades:** copiar en bloc WEB DEV; fer un UPDATE general,
inferir domicili/USOC a partir d'un document; recrear notificacions, quotes o
UUID de DEV; reobrir el pla actiu. Aquestes vies poden consolidar proves
incorrectes o generar col·lisions amb el SIF en execució.

**Implementació:** lector private CLI PAY DEV, transaccions de només lectura,
config i estat aïllats de tot lot versionat. Candidats per pàgina de 500,
contrast de valor original i propietat; projeccions inventariades, amb cinc
famílies revisades per clau natural i titularitat. Candidats segellats NO_GO,
sense permís. Cap prova documental comercial/fiscal nova s'assumeix.
No s'aplica ni es genera cap registre. Els camps no acreditables i les
projeccions amb prova pendent requereixen revisió. No canvis de funcionalitat
INTRANET.

**Traçabilitat:** [runbook i ubicacions FTP](../../sif/private/migration/tools/WEB-PROD-SECOND-PLAN.md).
Proves locals PHP 8.3 WASM: contracte de camps, ownership, discrepàncies,
projeccions i regressions del motor existent. Verificació real de MySQL,
execució al hosting, segell d'aplicació i executor independent encara pendents.
