# DEC-INTRA-SPECIALIST-NOTICES-USOC-FAC044-2026-12-26

Data: 26/12/2026. Acord exprés de Meriem: acabar la implementació de les baixes individuals vinculades a UC004, mode transitori, cap flag activat.

- PACK, GRUP i USOC afiliat: l'executor individual congela el context de comunicació WEB, conserva l'opció de suprimir el correu de l'alumne i encola notificacions idempotents per Resguard, Inscripcions, alumne i tutoria quan pertoca, en la mateixa transacció SIF que els expedients i l'ACK. El consumidor QA valida el journal complet, el hash, l'estat WEB i els destinataris. Text neutre sense imports ni promeses de retorn.
- USOC finançat: UC013 deriva les decisions d'entitat explícitament ajornades a un expedient FAC044 de revisió independent quan els gates existents del propietari estan habilitats, amb preflight abans d'efectes, compte/factura/assignacions revalidats, sense lots ni projecció WEB d'alumne. No es confon amb custòdia de rebuts no assignats.
- L'expedient de quota entitat és consultable però encara no té terminal propi d'autorització i registre de retorn des de FAC044. No s'habilita la baixa genèrica finançada: cal completar el terminal de decisió/rectificació i conciliació de l'entitat abans de substituir UC013. Preparacions antigues de l'executor sense context de comunicació requereixen conciliació.
- DDL del journal individual pendent de provisionar; no es toca runtime-secrets, SMTP, AEAT, QR, permisos ni cap entorn. QA MySQL, HTTP, Moodle i SMTP reals NV, NO GO fins migració i acceptació.

Traçabilitat: AL-012, AL-022, FAC-044; UC004, UC006, UC013, UC028.
