# DEC-INTRA-RUNTIME-ALLOWLIST-2026-12-25-01 — Reconciliació de l'allowlist del runtime INTRA

**ACORDADA expressament per Meriem el 25/12/2026:** «doncs revisa tots els paràmetres de la intranet i afegeix els que faltin a la llista de claus autoritzades. Integra-ho amb el main, mantenint el mode transitori i sense activar cap flag. i diga'm què hauria d'afgir en el runtime-secrets».

Motiu: permetre configurar els consumidors existents sense repetir el bloqueig de #2244 ni ignorar els flags/URLs/rols legítims. **249 noms exactes nous**; es descarta permetre prefixos sense límit, importar secrets aliens, activar valors o simular qualificació. Se supera parcialment només la llista anterior de DEC-INTRA-RUNTIME-EXTRA-KEYS-2026-12-25-01, no les seves regles d'aïllament, diagnòstic ni validació. Les claus d'arrencada de procés, laboratori, codi executable i bootstrap propietari UC130 conserven la frontera; les credencials genèriques PAY i Moodle portal no s'importen. Complementa DEC-SIF-ESCRIPTORS-DEDICATS-2026-12-25-01 i DEC-ENV-CODI-UNIC-MAIN-MULTIENTORN-2026-11-18-01.

[Inventari amb consumidors, exclusions i procediment](../../intranet/docs/runtime-allowlist-audit-2026-12-25.md) · [fragment privat inert](../../intranet/config/runtime-reconciled.private.example.ini). ACC-001 runtime transversal, sense canvi funcional de les UC, ni nova regla fiscal. No es canvien valors reals, flags, ACL, BD, permisos o proveïdors. Verificar abans de desplegar que claus abans ignorades no contenien valors activadors i no renovar automàticament pins PRE/PROD.

DOCUMENTAT/IMPLEMENTAT en candidata; revisió estàtica, test PHP preparat, PHP/hosting/HTTP/BD NV. No autoritza activació ni desplegament.
