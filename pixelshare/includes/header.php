<?php
// includes/header.php
require_once __DIR__ . '/auth.php';

// Trata da mudança de idioma instantânea
if (isset($_GET['lang'])) {
    $newLang = $_GET['lang'];
    if (in_array($newLang, ['pt', 'en'])) {
        $_SESSION['lang'] = $newLang;
    }
    
    // Reconstrói a URL sem o parâmetro lang
    $cleanUri = strtok($_SERVER['REQUEST_URI'], '?');
    $params = $_GET;
    unset($params['lang']);
    if (!empty($params)) {
        $cleanUri .= '?' . http_build_query($params);
    }
    header("Location: " . $cleanUri);
    exit();
}

$translations = getTranslations();
$profile = getLoggedInProfile();
$baseURL = getBaseURL();
?>
<!DOCTYPE html>
<html lang="<?php echo $_SESSION['lang'] ?? 'pt'; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(__('app_name', 'PixelShare')); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo $baseURL; ?>assets/css/style.css?v=<?php echo time(); ?>">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-slate-900 border-bottom border-slate-800 sticky-top">
    <div class="container">
        <!-- Logo -->
        <a class="navbar-brand d-flex align-items-center fw-bold" href="<?php echo $baseURL; ?>index.php">
            <i class="bi bi-camera-reels-fill text-indigo-500 me-2 fs-4"></i>
            <span><?php echo htmlspecialchars(__('app_name', 'PixelShare')); ?></span>
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent" aria-controls="navbarContent" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarContent">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo $baseURL; ?>index.php">
                        <i class="bi bi-house-door-fill me-1"></i><?php echo htmlspecialchars(__('nav_home', 'Início')); ?>
                    </a>
                </li>
                
                <!-- Permissões de Utilizador Comum, Simpatizante ou Administrador -->
                <?php if (isLoggedIn()): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $baseURL; ?>utilizador/subscricoes.php">
                            <i class="bi bi-bell-fill me-1"></i><?php echo htmlspecialchars(__('nav_subscriptions', 'Subscrições')); ?>
                        </a>
                    </li>
                <?php endif; ?>

                <!-- Permissões de Simpatizante e Administrador -->
                <?php if ($profile === 'simpatizante' || $profile === 'administrador'): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-cloud-arrow-up-fill me-1"></i><?php echo htmlspecialchars(__('nav_my_photos', 'Minhas Fotos')); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-dark">
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>simpatizante/minhas_fotos.php">
                                    <i class="bi bi-images me-2"></i><?php echo htmlspecialchars(__('nav_my_photos', 'Gerir Galeria')); ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>simpatizante/upload.php">
                                    <i class="bi bi-file-earmark-image me-2"></i><?php echo htmlspecialchars(__('nav_upload', 'Upload Unitário')); ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>simpatizante/upload_lote.php">
                                    <i class="bi bi-file-zip me-2"></i><?php echo htmlspecialchars(__('nav_upload_batch', 'Upload em Lote')); ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>simpatizante/categorias_sec.php">
                                    <i class="bi bi-tags me-2"></i><?php echo htmlspecialchars(__('nav_sec_categories', 'Categorias Secundárias')); ?>
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php endif; ?>

                <!-- Permissões de Administrador -->
                <?php if ($profile === 'administrador'): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle text-indigo-400" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-shield-lock-fill me-1"></i><?php echo htmlspecialchars(__('nav_admin_panel', 'Administração')); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-dark">
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>administrador/painel.php">
                                    <i class="bi bi-speedometer2 me-2"></i><?php echo htmlspecialchars(__('nav_admin_panel', 'Painel Geral')); ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>administrador/utilizadores.php">
                                    <i class="bi bi-people-fill me-2"></i><?php echo htmlspecialchars(__('nav_admin_users', 'Gerir Utilizadores')); ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>administrador/categorias.php">
                                    <i class="bi bi-grid-fill me-2"></i><?php echo htmlspecialchars(__('nav_admin_categories', 'Gerir Categorias')); ?>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?php echo $baseURL; ?>administrador/configuracoes.php">
                                    <i class="bi bi-gear-fill me-2"></i><?php echo htmlspecialchars(__('nav_admin_settings', 'Configurações')); ?>
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>

            <!-- Seletor de Idioma e Perfil -->
            <div class="d-flex align-items-center">
                <!-- Seletor de Idioma -->
                <div class="dropdown me-3">
                    <button class="btn btn-outline-slate btn-sm dropdown-toggle text-white border-slate-700" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-globe me-1"></i><?php echo $_SESSION['lang'] === 'en' ? 'EN' : 'PT'; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
                        <li>
                            <a class="dropdown-item d-flex align-items-center <?php echo ($_SESSION['lang'] ?? 'pt') === 'pt' ? 'active' : ''; ?>" href="?lang=pt">
                                <span class="me-2">🇵🇹</span> <?php echo htmlspecialchars(__('lang_pt', 'Português')); ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center <?php echo ($_SESSION['lang'] ?? 'pt') === 'en' ? 'active' : ''; ?>" href="?lang=en">
                                <span class="me-2">🇬🇧</span> <?php echo htmlspecialchars(__('lang_en', 'Inglês')); ?>
                            </a>
                        </li>
                    </ul>
                </div>

                <!-- Estado da Conta / Login -->
                <?php if (isLoggedIn()): ?>
                    <div class="dropdown">
                        <button class="btn btn-indigo btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle me-1"></i><?php echo htmlspecialchars(getLoggedInUsername()); ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
                            <li><h6 class="dropdown-header text-muted">Perfil: <?php echo ucfirst(htmlspecialchars($profile)); ?></h6></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="<?php echo $baseURL; ?>logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i><?php echo htmlspecialchars(__('nav_logout', 'Terminar Sessão')); ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="<?php echo $baseURL; ?>login.php" class="btn btn-outline-slate text-white btn-sm me-2 border-slate-700">
                        <i class="bi bi-box-arrow-in-right me-1"></i><?php echo htmlspecialchars(__('nav_login', 'Iniciar Sessão')); ?>
                    </a>
                    <a href="<?php echo $baseURL; ?>register.php" class="btn btn-indigo btn-sm">
                        <i class="bi bi-person-plus-fill me-1"></i><?php echo htmlspecialchars(__('nav_register', 'Registar')); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="main-wrapper py-5">
    <div class="container">
