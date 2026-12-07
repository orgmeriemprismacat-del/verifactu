# UC-017 · Retorn KO compartit amb OK

Seguiment #2017 / #1916; continuació de l'adaptació de compra, #2018 ja integrada. Base consultada b29e0f2cbc1f6aecdc1016b0e25c09ee1865803d.

URLOK i URLKO conserven el mateix selector opac generat per PayGiftReturnContext. La pantalla KO reutilitza el mateix panell i polling de consulta GET del retorn OK, sense inferir resultat bancari de l'URL. La neteja del router i del navegador preserva només un selector vàlid; es manté l'autorització per sessió i el client HMAC existent. No s'afegeix cap formulari, nou DS_ORDER, cobrament o correu al retorn. Sense política fiscal nova. DEC-UC017-UC018-REPRESA-2026-11-23-01; DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01 continua limitada a CURS.

La recuperació d'una denegació definitiva queda a #2038, i el correu KO a #2035; no habilitats aquí. El KO pot mostrar CONFIRMED si el callback vàlid arriba després; REJECTED/REVIEW recomanen contacte, no repetir pagament.

Verificacions executades durant la preparació: quatre parelles originals WEB/PAY idèntiques, quatre SHA-256 originals coincidents, tres miralls nous i SHA-256 recalculats, substitucions úniques i controls estructurals de selector, pantalla sense formulari i regex. Test Node de contracte ampliat, pendent executar al checkout complet. PHP lint, proves navegador, cookies reals Redsys, MySQL8 i E2E DEV/PRE pendents. No merge, flags, DDL, FTP ni desplegament.

Consolidació #2041 / #2045 (2026-11-28): els vuit diffs de producció/manifest són idèntics. #2041 conserva el dossier i el test més complet (OK/KO, absència de formularis i hashes); incorpora l'assert de #2045 que comprova la redirecció a la ruta original. Comparació de patches i comprovació estàtica de la nova expressió regular satisfactòries. Sense proves Node completes, PHP lint ni E2E; es manté NO-GO operatiu.
