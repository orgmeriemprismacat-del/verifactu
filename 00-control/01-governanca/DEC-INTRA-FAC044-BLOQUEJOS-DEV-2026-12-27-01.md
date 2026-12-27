# DEC-INTRA-FAC044-BLOQUEJOS-DEV-2026-12-27-01

Data: 27/12/2026. **ACORDADA per Meriem:** revisar i corregir els bloquejos de codi de Gestió de devolucions per poder fer proves a DEV, integrar a main, mantenir mode transitori, cap flag activat, cap simulació.

## Motiu, abast i alternatives

- La revisió de FAC-044/UC028 sobre #2423 i #2425 detecta el manifest PAY incomplet i una contradicció del paquet FTP: inclou SQL de bootstrap/seed que l'allowlist de codi prohibeix, alhora que deixa fora migracions i dependències de producció. Es completa l'inventari amb les fonts canòniques, s'admeten els cinc noms històrics exactes de migracions i es mantenen bootstrap/seed separats com a operacions de BD; no es relaxa la prohibició de SQL arbitrari, secrets o fitxers privats. L'emissor de justificants independent no es distribueix al PAY.
- La migració històrica UC116 000117 bloqueja la creació de l'esquema MySQL 8 amb una FK duplicada. El runner aplica una compatibilitat de DDL limitada al nom i SHA publicats, preservant els bytes històrics, el ledger, una sola ALTER atòmica, la FK i l'índex únic. El preflight accepta tots dos noms només si la relació origen/destí coincideix exactament. Es descarten reescriure el fitxer aplicat, desactivar FK, esborrar ledger o separar l'ALTER en DDL parcial. Aquesta compatibilitat és del runner: un import manual del SQL històric sense adaptar-lo no queda corregit automàticament.
- FAC-044 deixa d'oferir l'opció de conservació simulada. Quan no hi ha el propietari de protecció econòmica acreditat i habilitat, es mostra l'estat real de la reserva; no s'envia cap ordre. Quan està disponible es manté el seu circuit natiu i la confirmació. No es canvien els criteris de titularitat, imports, rectificatives, ACL, CSRF, HMAC, gates ni flags.
- El bloqueig de sintaxi del shell DEV detectat durant la revisió es resol al main concurrent mitjançant #2426; es revalida aquell codi, no es duplica el pedaç.

Cap criteri fiscal nou. GO exclusivament integració de codi; QA, DEV, PRE, PROD, migració física i activació no verificats ni autoritzats per aquesta decisió.

[Evidència i límits](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-fac044-bloquejos-dev.md).
