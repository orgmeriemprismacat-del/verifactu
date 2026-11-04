# APP privada — preparada, sense migrar el runtime d'accés
Les classes de `public/` del ZIP s'han d'avaluar, revisar i moure aquí.
`IntranetDevAccess::scope()` avui verifica un manifest de fitxers relatiu a
un public monolític: la migració exigeix un nou contracte versionat i un manifest
privat corresponent. No publicar app/, no bypass del hash.
