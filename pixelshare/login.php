<?php
// login.php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/validation.php';

if (isLoggedIn()) {
    header("Location: index.php");
    exit();
}

$errorMsg = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Validação básica do lado do servidor
    $userErrors = validateField('username', $username);
    $passErrors = validateField('password', $password);
    
    $allErrors = array_merge($userErrors, $passErrors);
    
    if (!empty($allErrors)) {
        $errorMsg = implode('<br>', $allErrors);
    } else {
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT * FROM utilizadores WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                if (!$user['ativo']) {
                    $errorMsg = "A sua conta ainda não foi ativada. Verifique o seu e-mail para ativar.";
                } else {
                    // Login seguro com regeneração de ID de sessão
                    secureLogin($user['id'], $user['username'], $user['perfil']);
                    
                    // Redireciona de acordo com o perfil
                    if ($user['perfil'] === 'administrador') {
                        header("Location: administrador/painel.php");
                    } elseif ($user['perfil'] === 'simpatizante') {
                        header("Location: simpatizante/minhas_fotos.php");
                    } else {
                        header("Location: index.php");
                    }
                    exit();
                }
            } else {
                $errorMsg = "Nome de utilizador ou palavra-passe incorretos.";
            }
        } catch (PDOException $e) {
            $errorMsg = "Erro na base de dados: " . $e->getMessage();
        }
    }
}

// Inclui o cabeçalho do layout
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card card-custom border-slate-800 shadow-lg">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-white"><?php echo htmlspecialchars(__('login_title', 'Iniciar Sessão')); ?></h3>
                    <p class="text-slate-400 small"><?php echo htmlspecialchars(__('slogan', 'A sua galeria de fotografias online')); ?></p>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <div class="small"><?php echo $errorMsg; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="POST" class="needs-validation" novalidate>
                    <div class="mb-3">
                        <label for="username" class="form-label text-slate-300"><?php echo htmlspecialchars(__('login_username', 'Nome de Utilizador')); ?></label>
                        <div class="input-group">
                            <span class="input-group-text bg-slate-950 border-slate-800 text-slate-400"><i class="bi bi-person"></i></span>
                            <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label text-slate-300"><?php echo htmlspecialchars(__('login_password', 'Palavra-passe')); ?></label>
                        <div class="input-group">
                            <span class="input-group-text bg-slate-950 border-slate-800 text-slate-400"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control bg-slate-950 border-slate-800 text-white" id="password" name="password" required>
                        </div>
                    </div>

                    <div class="d-grid mb-3">
                        <button type="submit" class="btn btn-indigo py-2 fw-semibold"><?php echo htmlspecialchars(__('login_btn', 'Entrar')); ?></button>
                    </div>

                    <div class="text-center mt-3">
                        <a href="register.php" class="text-indigo-400 hover-text-white text-decoration-none small"><?php echo htmlspecialchars(__('login_no_account', 'Não tem conta? Registe-se aqui.')); ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Scripts de Validação JS -->
<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
