# Consulta alumne: contrast dels cinc HTML lliurats el 25/12/2026

Base inspeccionada `d8d231277e83ea12bbd47333f23f38180e6faeff`; integració sobre `721c764b85bf6c879d3f12d77bdc0f1e12974bb7`. L'original es conserva immutable. S'han llegit els cinc fitxers HTML lliurats per Meriem; es trasllada la presentació, no el seu motor fictici, dades de prova, URL demo, imports o decisions fiscals.

| Referència lliurada | SHA-256 | Contrast |
|---|---|---|
| Consulta-alumne-DEV-v3 (1)(1).html | ae8a6bd4981a37841fe7deca1c65d7002b93c71bffe129680144cf4554cd75ba | Panell màxim 1160 px, fons gris blavós, encapçalament blau, camps amb etiqueta i contorn, botons i plegats, comptadors, tipus i sis accions de cada fila. Selects natius construïts amb opcions de resposta autoritzada; no opcions inventades, conserva cerca POST i ordenació. |
| Info-alumne-dev-v3.html | c26ea10d2db52f7b230697e2f5b23ce21f271e7bfbdcf7539b0210d9cadaa8ce | Mateix cos que Consulta alumne (canvia títol); modal 960 px, capçalera blau, pestanyes, identificació/contacte/adreça/perfil; inscripció/certificat/seguiment/baixa; Pagament per imports WEB, dades, fraccionament, observacions/reclamació. S'han mogut els nodes existents preservant IDs i propietat dels editors. Titularitat de fons no inferida. |
| Canvi-de-curs-v9(3).html | c09f873189bdd4e5ad632c9ad4a2deeb858123906777811122acb10cb562df2a | Targetes apilades blau/verd d'origen/destí, selectors, cinc columnes responsives, comparativa i documents. S'aplica al coordinador vigent; no es copia càlcul/correus simulats de la maqueta. |
| Baixa-de-curs-v4(3).html | 889ebad87d49358d3b088dd4762307fd291013f03ee163df8e4bd0943f6fac87 | Modal 980 px, mètriques i opcions de tractament econòmic, motius, blocs de revisió i comunicat. Es manté el coordinador real, autorització i gates. |
| Consulta-alumne-Pagador-v2(4).html | 393a92241f83393025117dea597178efe2c6bb8aabd0da17d3610fd009acf134 | Resum del pagador, doble columna formulari/impacte, etiqueta i camp natiu, pestanyes i accions. Es preserva emplaçament dins modal, previsualització server, revocació/OTP i correu de l'entorn. |

## Accions i Gestió de diners
Els controls originals es reorganitzen sense substituir els receptors: informació, canvi, baixa, factura, certificat, diners. Certificat passa d'icona mouse-only a botó natiu, amb mateix ID, classe de ruta i estat deshabilitat. Les notes de certificat dels registres es mostren al títol sense reinterpretar-les.
La UI de Gestió de diners mostra expedients reals amb sis mètriques **per expedient**, sense sumar ni confondre reserves/autoritzacions amb retorns efectius. Accés contextual al propietari FAC044; altres matrícules de l'alumne es poden consultar una a una pel seu ID exacta, amb advertiment explícit: no són acreditació de mateix titular dels diners ni de disponibilitat. No existeix una nova bossa de diners. Si no hi ha lector o permís, no es presenta un zero fictici.

## Límits i dependències
#2208 i #2210 continuen obertes a la data de revisió: no fusió en bloc ni cap simulació de traspàs lliure, ús de fons d'altra matrícula, correcció externa de DNI/correu, historial/banc, identitat, multifactura o cobertura fiscal sense l'autoritat que correspongui. Les opcions de conservar/retornar/traspassar una reserva es resolen només al circuit FAC044 quan aquest les ofereix. Els flags/ACL vigents, endpoints, secrets, correus i BD no canvien. Cap activació ni desplegament.

## Evidència
10 suites Node de Consulta alumne PASS, inclòs test natiu de selectors amb valors de resposta, selecció inicial, deduplicació, neteja i idempotència de decoració. Contrastos estàtics de presentació i rutes, fixtures de cursa i absència de disponibilitat inventada. node --check PASS. Chromium real no executat (falta executable del navegador), PHP/MySQL/HTTP/Dompdf/visual DEV NV. La fidelitat visual exacta es valida després del desplegament autenticat, no a partir del codi. NO GO operatiu per als circuits no qualificats.
