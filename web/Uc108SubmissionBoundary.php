<?php
/**
 * Frontera pura P-TAS-03. No és un endpoint ni fa cap escriptura.
 * El servei que la consumeixi ha de consultar el tastet a BD per slug,
 * comparar el codi declarat i aplicar idempotència abans de persistir.
 */
final class Uc108SubmissionBoundary {
    public static function parse(string $method, array $post): array {
        if ($method !== 'POST') {
            return ['valid' => false, 'errors' => ['METHOD_NOT_ALLOWED']];
        }

        $errors = Uc108Validation::validarContractePost($post);
        foreach (['comentaris', 'codiCurs'] as $field) {
            if (isset($post[$field]) && !is_string($post[$field])) {
                $errors[] = 'INVALID_' . strtoupper($field);
            }
        }

        $route = isset($post['url']) && is_string($post['url']) ? trim($post['url']) : '';
        $matches = [];
        if ($route !== '' && preg_match('~\A/inscripcions/tastets/([a-z0-9][a-z0-9-]{0,98})/?\z~D', $route, $matches) !== 1) {
            $errors[] = 'INVALID_ROUTE';
        }

        if ($errors !== []) {
            return ['valid' => false, 'errors' => array_values(array_unique($errors))];
        }

        $documentType = trim($post['tipus_doc']);
        $document = trim($post['dni']);
        if ($documentType === 'NIF/NIE') {
            $document = Uc108Validation::normalitzarNifNie($document);
        }
        $slug = $matches[1];

        return [
            'valid' => true,
            'errors' => [],
            'command' => [
                'slug' => $slug,
                'tastetRoute' => '/tastets/' . $slug,
                'claimedCourseCode' => isset($post['codiCurs']) ? trim($post['codiCurs']) : '',
                'nom' => trim($post['nom']),
                'cognoms' => trim($post['cog']),
                'documentType' => $documentType,
                'document' => $document,
                'email' => trim($post['email']),
                'poblacio' => trim($post['poblacio']),
                'conegut' => trim($post['conegut']),
                'comentaris' => isset($post['comentaris']) ? trim($post['comentaris']) : '',
            ],
        ];
    }
}

