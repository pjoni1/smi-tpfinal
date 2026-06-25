<?php
// includes/validation.php

/**
 * Retorna as regras de validação padronizadas do sistema.
 */
function getValidationRules() {
    return [
        'username' => [
            'required' => true,
            'minLength' => 3,
            'maxLength' => 50,
            'pattern' => '^[a-zA-Z0-9_]+$'
        ],
        'password' => [
            'required' => true,
            'minLength' => 8
        ],
        'email' => [
            'required' => true,
            'format' => 'email'
        ],
        'titulo' => [
            'required' => true,
            'maxLength' => 200
        ]
    ];
}

/**
 * Valida um valor específico baseado nas regras pré-definidas.
 * Retorna um array com mensagens de erro ou vazio se for válido.
 */
function validateField($fieldName, $value) {
    $rules = getValidationRules();
    $errors = [];
    
    if (!isset($rules[$fieldName])) {
        return $errors;
    }
    
    $fieldRules = $rules[$fieldName];
    $val = trim($value);
    
    // Validação de Obrigatório (Required)
    if (!empty($fieldRules['required']) && $val === '') {
        $errors[] = "O campo '{$fieldName}' é obrigatório.";
        return $errors; // Não precisa fazer outras validações se estiver vazio
    }
    
    // Se o campo for opcional e estiver vazio, é válido
    if ($val === '') {
        return $errors;
    }
    
    // Validação de Comprimento Mínimo (Min Length)
    if (isset($fieldRules['minLength']) && mb_strlen($val) < $fieldRules['minLength']) {
        $errors[] = "O campo '{$fieldName}' deve ter pelo menos {$fieldRules['minLength']} caracteres.";
    }
    
    // Validação de Comprimento Máximo (Max Length)
    if (isset($fieldRules['maxLength']) && mb_strlen($val) > $fieldRules['maxLength']) {
        $errors[] = "O campo '{$fieldName}' não pode exceder {$fieldRules['maxLength']} caracteres.";
    }
    
    // Validação de Expressão Regular (Pattern)
    if (isset($fieldRules['pattern'])) {
        $regex = '/' . $fieldRules['pattern'] . '/';
        if (!preg_match($regex, $val)) {
            $errors[] = "O formato do campo '{$fieldName}' é inválido. Apenas letras, números e underscores são permitidos.";
        }
    }
    
    // Validação de Formato Específico (ex: e-mail)
    if (isset($fieldRules['format'])) {
        if ($fieldRules['format'] === 'email') {
            if (!filter_var($val, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "O endereço de e-mail fornecido é inválido.";
            }
        }
    }
    
    return $errors;
}
?>
