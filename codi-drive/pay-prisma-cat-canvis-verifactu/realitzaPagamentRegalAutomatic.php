<?php

http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

exit('Callback legacy de regal retirat de pay.prisma.cat. Utilitza el callback SIF.');
