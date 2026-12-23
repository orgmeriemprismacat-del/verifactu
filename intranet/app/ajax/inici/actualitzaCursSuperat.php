<?php
// Escriptura bloquejada fins a validació funcional i autorització.
http_response_code(503);
exit("Operació pendent de validació.");
