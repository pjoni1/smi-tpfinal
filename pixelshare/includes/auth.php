<?php
// includes/auth.php

// Inicia a sessão de forma segura se ainda não estiver ativa
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    // Em produção deveríamos usar session.cookie_secure, mas em localhost desativamos por compatibilidade
    // ini_set('session.cookie_secure', 1);
    session_start();
}

/**
 * Efetua o login seguro regenerando o ID da sessão para evitar Session Fixation.
 */
function secureLogin($userId, $username, $profile) {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
    $_SESSION['profile'] = $profile; // 'administrador', 'simpatizante', 'utilizador'
    
    // Define idioma por defeito se não existir
    if (!isset($_SESSION['lang'])) {
        $_SESSION['lang'] = 'pt';
    }
}

/**
 * Efetua o logout destruindo completamente a sessão.
 */
function secureLogout() {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}

/**
 * Verifica se o utilizador está autenticado.
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Retorna o ID do utilizador autenticado.
 */
function getLoggedInUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Retorna o username do utilizador autenticado.
 */
function getLoggedInUsername() {
    return $_SESSION['username'] ?? '';
}

/**
 * Retorna o perfil/função do utilizador autenticado.
 */
function getLoggedInProfile() {
    return $_SESSION['profile'] ?? 'convidado';
}

/**
 * Exige que o utilizador esteja autenticado.
 */
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: " . getBaseURL() . "login.php");
        exit();
    }
}

/**
 * Exige que o utilizador autenticado tenha um perfil específico.
 * @param array $allowedProfiles Perfis autorizados (ex: ['administrador', 'simpatizante'])
 */
function requireProfile(array $allowedProfiles) {
    requireLogin();
    $currentProfile = getLoggedInProfile();
    if (!in_array($currentProfile, $allowedProfiles)) {
        // Redireciona para o index com erro de permissão ou mostra erro HTTP 403
        http_response_code(403);
        die("Acesso Negado: Não tem permissão para aceder a esta página.");
    }
}

/**
 * Gera e retorna um token CSRF seguro.
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida se o token CSRF fornecido é idêntico ao da sessão.
 */
function verifyCSRFToken($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Retorna as traduções de acordo com a sessão ativa.
 */
function getTranslations() {
    $lang = $_SESSION['lang'] ?? 'pt';
    if ($lang !== 'en') {
        $lang = 'pt';
    }
    
    // Tenta carregar o ficheiro de traduções correspondente
    $langFile = __DIR__ . "/../assets/lang/{$lang}.php";
    if (file_exists($langFile)) {
        return include $langFile;
    }
    
    return [];
}

/**
 * Helper para obter texto traduzido.
 */
function __($key, $default = '') {
    global $translations;
    if (!isset($translations)) {
        $translations = getTranslations();
    }
    return $translations[$key] ?? $default ?: $key;
}
?>
