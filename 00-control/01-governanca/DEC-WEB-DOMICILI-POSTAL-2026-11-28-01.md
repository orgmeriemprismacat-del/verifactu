# DEC-WEB-DOMICILI-POSTAL-2026-11-28-01 — Domicili i codi postal WEB

**ACORDADA en l'abast tècnic**: el 28/11/2026 la responsable confirma que les BDs són com s'han descrit, demana preparar validació i DDL, i indica «FES» després de presentar els límits 50/150, país de domicili independent i wiring complet. Seguiment #2063, PR #2074. No s'autoritza executar DDL, FTP ni modificar la política fiscal.

- CURS, REGALA i BESCANVIA: CP textual fins a 50 i població Unicode fins a 150; país de domicili ISO alpha-2 seleccionat inicialment ES, editable, separat de l'emissor documental i del destinatari fiscal.
- Històrics: país nullable, cap backfill per inferència; nous INSERT amb país declarat. Reintents sense país només recuperen les files/rebuts originals, no poden donar d'alta un registre. 
- Catàleg espanyol separat (CP 5 textual, bind ss); no inserir domicilis estrangers; no forçar Unicode fora de capacitat del catàleg legacy.
- Contracte inicial de format: ES 5 dígits; patrons PT/FR/DE/IT/BE/CH/AD/US/CA/GB; fallback alfanumèric general; AE/HK/MO permeten CP buit. Ampliació exhaustiva de regles internacionals, inclosos altres països sense CP, PENDENT; no s'interpreta com una comprovació d'existència postal ni aprovació fiscal no-ES.
- Mantenir DEC-UI-FORM-AUTOCOMPLETE-OFF i UC-128 fiscal. Confirmació fiscal i país fiscal no s'amplien. 
- DDL WEB candidat, aplicació manual DEV/PRE i després PROD segons desplegament; no executar des de GitHub. Vegeu [dossier](../../documentacio/04-casos-us/UC-017/2026-11-28-validacio-postal-candidata.md).

**Estat**: documentat i implementat en candidata #2074; QA PHP/Node/MySQL/HTTP i GitHub Actions ajornades, desplegament i verificació fiscal internacionals pendents.
