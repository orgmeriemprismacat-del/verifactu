# Consulta alumne · revisió incremental de paritat V12

Base `718a2c95d108c17d45646797c2721392d2ef0a40` (#2351). Contrast de l'original i les cinc maquetes lliurades (Consulta alumne, Info, Canvi, Baixa, Pagador), conservant les fronteres actuals.

- AL-001: recupera la comparació natural sense distingir majúscules de l'original per noms, cognoms i documents, amb desempat estable per DNI, sense tocar la lectura binària ni el criteri de registre històric.
- AL-005: les accions de notes comparteixen bloqueig durant escriptura i refresc. Una resposta incerta no habilita de nou un INSERT/UPDATE; cal una reconsulta explícita de l'històric, sense reenviar. Una lectura fallida conserva l'estat i el text anterior amb avís i opció de reconsulta. La resposta de notes verifica l'operació de lectura actual, no només el DNI. El text és només un esborrany local; el desament continua al propietari GESTIÓ amb ACL i CSRF existents. No es modifica l'escriptor ni s'introdueix deduplicació durable al servidor.
- La reconsulta confirma que s'ha revisat la llista, no l'execució de l'operació incerta. No s'infereix ni es fabrica cap nota.

Proves: 17 suites Node del snapshot, inclosa seguretat i regressió de concurrència; PHP WASM parse i contracte de llistat. No hi ha prova visual de Chromium ni HTTP autenticat, bases reals, escriptors externs o desplegament. Sense activació de flags ni canvi de configuració; la paritat completa no es declara acreditada.
