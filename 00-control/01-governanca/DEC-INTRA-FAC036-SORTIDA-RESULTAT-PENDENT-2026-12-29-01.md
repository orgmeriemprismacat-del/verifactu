# DEC-INTRA-FAC036-SORTIDA-RESULTAT-PENDENT-2026-12-29-01

**Encàrrec de Meriem (29/12/2026):** no quedar atrapat a «Resultat pendent de verificar» després d'un tancament no acreditat. Abast FAC-010/011/036, mode transitori, cap flag activat.

## Diagnòstic i decisió

- La captura mostra «Operació fora de l’àmbit de factura manual DEV». `CLOSE_ISSUE` estava implementat a l'AJAX, journal i PAY (`ManualIndependentIssueClosure`), però absent del transport DEV `SifInternalApiClient::assertScopedRequest`. Admetre exclusivament `CLOSE_ISSUE` amb UUID v4 de la comanda original, sense camps addicionals, al mateix camí HTTPS PAY DEV. Mantenir ACL, CSRF, HMAC, verificació de titularitat/session journal, lock, comprovació d'absència d'evidència i tombstone SIF. No obrir altres accions ni entorns.
- Si el tancament falla o es perd l'ACK, consultar STATUS de la mateixa comanda: si és NOT_ISSUED es torna a mostrar l'acció; si hi ha tancament acreditat o emissió real es recupera el resultat. No marcar tancament local sense prova fiscal i monetària.
- Permetre sortir de resultat desconegut o TPV pendent i tornar a la cerca en **mode de consulta**: conservar comanda, estat de dispatch i journal, mostrar avís i recuperació explícita. No habilitar selecció executable, nova emissió, cobrament o recuperació econòmica mentre es manté aquest intent obert; les cerques i consulta de dades originals són de només lectura. En reprendre, consultar STATUS de la mateixa comanda. Recarregar segueix recuperant el journal.
- No s'alteren l'emissió fiscal, dades, flags, ni l'autoritat SIF. La discrepància de cadena fiscal DEV identificada a la PR #2757 és independent i no queda conciliada amb aquesta correcció.

## Alternatives descartades

Esborrar la sessió, reiniciar l'idempotència, desbloquejar escriptura amb resultat desconegut, saltar les comprovacions PAY o repetir ISSUE. Totes poden provocar un duplicat.

## Evidència

PHP WASM: transport DEV incloent forma exacta, UUID, entorn i proves negatives; journal de sessió i lint PHP PASS. Node: navegació/represa, read-only search, reconsulta després de tancament fallit, startup, cerca, vista final i paritat PASS; sintaxi JS PASS. La prova de cerca s'adapta al resolutor compartit de preus de #2757. No hi ha hagut peticions fiscals ni monetàries DEV; desplegament i tancament real NV.
