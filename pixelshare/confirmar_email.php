<?php
// confirmar_email.php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$translations = getTranslations();

$email = trim($_GET['email'] ?? '');
$token = trim($_GET['token'] ?? '');

$success = false;
$msg = __('activate_failed', 'O link de ativação é inválido ou expirou.');

if ($email !== '' && $token !== '') {
    try {
        $pdo = getDBConnection();
        
        // Verifica se existe o utilizador inativo correspondente
        $stmt = $pdo->prepare("SELECT id FROM utilizadores WHERE email = ? AND token_confirmacao = ? AND ativo = 0");
        $stmt->execute([$email, $token]);
        $user = $stmt->fetch();
        
        if ($user) {
            // Ativa o utilizador e remove o token de confirmação
            $update = $pdo->prepare("UPDATE utilizadores SET ativo = 1, token_confirmacao = NULL WHERE id = ?");
            $update->execute([$user['id']]);
            
            $success = true;
            $msg = __('activate_success', 'A sua conta foi ativada com sucesso! Agora já pode iniciar sessão.');
        }
    } catch (PDOException $e) {
        $msg = "Erro ao processar ativação: " . $e->getMessage();
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card card-custom border-slate-800 text-center shadow-lg">
            <div class="card-body p-4 p-md-5">
                <div class="mb-4">
                    <?php if ($success): ?>
                        <div class="display-1 text-success mb-3"><i class="bi bi-patch-check-fill"></i></div>
                        <h3 class="fw-bold text-white"><?php echo htmlspecialchars(__('activate_title', 'Conta Ativada')); ?></h3>
                    <?php else: ?>
                        <div class="display-1 text-danger mb-3"><i class="bi bi-x-circle-fill"></i></div>
                        <h3 class="fw-bold text-white"><?php echo htmlspecialchars(__('activate_title', 'Falha na Ativação')); ?></h3>
                    <?php endif; ?>
                </div>

                <div class="alert <?php echo $success ? 'alert-success' : 'alert-danger'; ?> mb-4" role="alert">
                    <p class="mb-0 small"><?php echo $msg; ?></p>
                </div>

                <div class="d-grid mt-4">
                    <?php if ($success): ?>
                        <a href="login.php" class="btn btn-indigo py-2 fw-semibold"><?php echo htmlspecialchars(__('nav_login', 'Iniciar Sessão')); ?></a>
                    <?php else: ?>
                        <a href="index.php" class="btn btn-outline-slate text-white py-2"><?php echo htmlspecialchars(__('back', 'Voltar')); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
