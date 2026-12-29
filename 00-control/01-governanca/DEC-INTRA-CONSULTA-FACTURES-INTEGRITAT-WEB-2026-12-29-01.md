# Consulta factures · integritat PDF WEB i cancel·lació del visor — 29/12/2026

Àmbit exclusiu Consulta alumne / factures, mode transitori. Es manté la relació original WEB, els canals UC007/UC042 i UC080, ACL i paleta #486aa9 / #f0f8ff de #2710. Cap flag, DDL, operació fiscal o dependència nova.

El render de còpia WEB i el client només lliuren PDF amb capçalera %PDF-, marcador final %%EOF i màxim 20 MiB (mateix límit contextual SIF). Si un altre visor o actualització cancel·la una càrrega, la pantalla n'indica la cancel·lació; la resposta antiga no s'obre. Les icones no disponibles exposen el mateix motiu a title i aria-label. Cache bust JS.

Evidència local: Node (ruta, paleta, visor SIF/WEB, cancel·lació, PDF truncat) PASS; PHP WASM lint pàgina i classe PASS, 15 comprovacions històriques i contracte contextual SIF PASS. DEV real: pantalla ERROR 401 (sessió caducada/no iniciada) observada; casos TEL 2023 i A2026/2952, autoritzacions reals, renderer Dompdf i ús visual no validats. No desplegat; NO GO operatiu fins a retest autenticat.
