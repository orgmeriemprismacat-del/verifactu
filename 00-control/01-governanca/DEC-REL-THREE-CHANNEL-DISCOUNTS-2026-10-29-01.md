# DEC-REL-THREE-CHANNEL-DISCOUNTS-2026-10-29-01

**Data:** 29/10/2026. **Estat:** ACORDADA. **Aprova:** responsable de PrisMa, en la conversa de continuació del paquet de desplegament.

**Problema:** la prova de compra WEB → SIF requereix validació manual de descomptes a Intranet; ajornar tota l'Intranet impediria completar aquest recorregut.

**Regla:** preparar tres paquets de codi DEV separats (WEB, SIF, Intranet). Primer abast d'Intranet: UC019 USOC, UC116 justificants 5–8 i UC020b aplicació de preu posterior. El paquet Intranet pot ser un overlay sobre una sessió autenticada existent; no ha d'incloure la resta de la gestió. Cada lliurable ha de publicar inventaris SHA i compatibilitat de versions. El SIF segueix sent l'única autoritat fiscal.

**Alternativa descartada:** esperar tota l'Intranet per poder provar els descomptes o copiar-ne pantalles dins WEB o SIF, perdent la separació de permisos.

**Traça:** documentacio/07-operacio-i-desplegaments/PAQUET-INTRA-DEV-VALIDACIO-DESCOMPTES-2026-10-29.md i intranet/config/dev-discount-validation-release.json. PR de packaging pròpia, #1409 del paquet WEB/PAY. No es canvien regles de negoci ni fiscals.

**Estats independents:** documentat i preparador implementat en candidata; tests reals del checkout, entorn i desplegament pendents. No autoritzades migracions, FTP, dades, flags, pagaments, factures, SMTP ni AEAT. DocumentRoot Intranet per confirmar; grant i HMAC per configurar de forma privada.

**Precisió de desplegament, 29/10:** el paquet d'Intranet ha de contenir els fitxers **realment transferibles** del mòdul de validació (no sols un inventari), amb directori FTPS relatiu, hashes i comprovador independent. S'ha d'instal·lar sobre Intranet amb login ja existent; no és un cutover de tota l'aplicació ni habilita flags automàticament.
