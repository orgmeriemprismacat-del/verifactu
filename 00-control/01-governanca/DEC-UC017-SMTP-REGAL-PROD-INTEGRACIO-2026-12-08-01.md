# DEC-UC017-SMTP-REGAL-PROD-INTEGRACIO-2026-12-08-01

**ACORDADA expressament el 08/12/2026 per Meriem:** «Validar i integrar #2148», després de la revisió i reconciliació. Abast: validar i fusionar el codi candidat, no activar enviaments ni desplegar.

## Motiu i contracte

Habilitar la capacitat SMTP REGAL OK/resguard/reenviament a PROD només amb autorització privada explícita. Reutilitzar el cron REGAL, el worker UC058, perfil original `gestio.params/autentificacioPagament`, claim/ACK i guardes de privacitat. Alternativa descartada: habilitació genèrica de correus PROD o duplicar el worker. Preservar el drenatge històric acreditat amb cutover OFF i els gates independents KO. El transport revalida entorn, scope del cron i flags comercials abans de SMTP; el reenviament requereix també el flag de recuperació existent. La prova d'origen del drenatge continua al worker. Sense canviar destinataris, ACL Intranet, facturació o regles fiscals.

## Traçabilitat i límits

PR #2148, UC-017/UC058, #1916/#2027/#2035. Preservar #2155 i DEC-UC017-PDF-REGAL-HTTPS-2026-12-08-02; #2061 s'ha integrat concurrentment a main amb la candidata original de #2148; es preserva la seva fase fiscal, els seus gates i el transport. Aquesta PR aporta només el reforç comercial residual i la decisió. Flags d'exemple OFF, secrets HTTPS buits. Cap canvi a configuració real, DDL, FTP ni SMTP. Regressió `sif/tests/run-gift-smtp-scope-no-db.php` ampliada. Estat de proves i integració a la PR; no inferir QA real del merge. NO-GO operatiu fins a acceptació conjunta PHP/MySQL/HTTP/SMTP/hosting.
