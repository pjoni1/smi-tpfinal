<?php
// register.php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/validation.php';

require_once __DIR__ . '/includes/mail.php';

if (isLoggedIn()) {
    header("Location: index.php");
    exit();
}

$errorMsg = '';
$successMsg = '';
$activationLink = '';
$username = '';
$email = '';
$perfil = 'utilizador';

try {
    $pdo = getDBConnection();
    
    // Carrega configurações de segurança e e-mail
    $stmtConfig = $pdo->query("SELECT chave, valor FROM configuracoes");
    $configs = $stmtConfig->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    
    $recaptchaBypass = $configs['recaptcha_bypass'] ?? '1';
    $siteKey = $configs['recaptcha_site_key'] ?? '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
    $secretKey = $configs['recaptcha_secret_key'] ?? '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
} catch (PDOException $e) {
    die("Erro ao ligar à Base de Dados: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $perfil = $_POST['perfil'] ?? 'utilizador';
    
    // Garante que o registo público não cria administradores
    if ($perfil !== 'utilizador' && $perfil !== 'simpatizante') {
        $perfil = 'utilizador';
    }

    // 1. Validações do Lado do Servidor (PHP)
    $errors = [];
    $errors = array_merge($errors, validateField('username', $username));
    $errors = array_merge($errors, validateField('password', $password));
    $errors = array_merge($errors, validateField('email', $email));

    // 2. Validação do reCAPTCHA v2 (caso não esteja em modo Bypass)
    if ($recaptchaBypass === '0') {
        $recaptchaResponse = $_POST['g-recaptcha-response'] ?? '';
        if (empty($recaptchaResponse)) {
            $errors[] = "Por favor, conclua a verificação de segurança reCAPTCHA.";
        } else {
            $verifyUrl = "https://www.google.com/recaptcha/api/siteverify";
            $postData = http_build_query([
                'secret'   => $secretKey,
                'response' => $recaptchaResponse,
                'remoteip' => $_SERVER['REMOTE_ADDR']
            ]);
            
            $opts = [
                'http' => [
                    'method'  => 'POST',
                    'header'  => 'Content-type: application-x-www-form-urlencoded',
                    'content' => $postData
                ]
            ];
            
            $context = stream_context_create($opts);
            $response = @file_get_contents($verifyUrl, false, $context);
            $responseData = $response ? json_decode($response, true) : null;
            
            if (!$responseData || !$responseData['success']) {
                $errors[] = "A verificação do reCAPTCHA falhou. Tente novamente.";
            }
        }
    }

    // 3. Verifica se o username ou email já existem na Base de Dados
    if (empty($errors)) {
        $checkStmt = $pdo->prepare("SELECT id FROM utilizadores WHERE username = ? OR email = ?");
        $checkStmt->execute([$username, $email]);
        if ($checkStmt->fetch()) {
            $errors[] = "O nome de utilizador ou o e-mail já se encontram registados.";
        }
    }

    if (!empty($errors)) {
        $errorMsg = implode('<br>', $errors);
    } else {
        // 4. Insere o utilizador pendente de ativação na base de dados
        try {
            $hashedPass = password_hash($password, PASSWORD_BCRYPT);
            $token = bin2hex(random_bytes(32));
            
            $insertStmt = $pdo->prepare("INSERT INTO utilizadores (username, password, email, perfil, ativo, token_confirmacao) VALUES (?, ?, ?, ?, 0, ?)");
            $insertStmt->execute([$username, $hashedPass, $email, $perfil, $token]);
            
            $activationLink = getBaseURL() . "confirmar_email.php?email=" . urlencode($email) . "&token=" . $token;
            
            // 5. Envia e-mail de ativação usando o helper centralizado
            $mailSubject = 'Confirmação de Registo - PixelShare';
            $mailBody = "Olá {$username},\n\nObrigado por se registar no PixelShare! "
                      . "Para poder aceder ao sistema e usufruir da galeria, ative a sua conta clicando no link abaixo:\n\n"
                      . "{$activationLink}\n\nSe não efetuou este registo, ignore este e-mail.\n\nAté breve!\nPixelShare Team";
            
            $mailErrorDetail = '';
            $mailResult = sendSystemEmail($email, $username, $mailSubject, $mailBody, $mailErrorDetail);
            
            if ($mailResult) {
                $successMsg = "Conta criada com sucesso! Enviámos um e-mail com as instruções de ativação para <strong>" . htmlspecialchars($email) . "</strong>.";
            } else {
                // Requisito Obrigatório: Se o envio de email falhar, mostrar o link na página para testes locais
                $successMsg = "Conta criada com sucesso! <br><div class='alert alert-warning mt-3 border-warning text-dark-50'>"
                            . "<strong>Nota de Teste Local:</strong> O envio de e-mails falhou (erro: " . htmlspecialchars($mailErrorDetail) . "). "
                            . "Utilize o link de confirmação direta abaixo para ativar a sua conta de teste:"
                            . "<p class='mt-2 mb-0'><a href='{$activationLink}' class='fw-bold text-primary text-break'>{$activationLink}</a></p></div>";
            }
            
            // Limpa formulário
            $username = '';
            $email = '';
            $perfil = 'utilizador';
            
        } catch (PDOException $e) {
            $errorMsg = "Erro na gravação do registo: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-7 col-lg-6">
        <div class="card card-custom border-slate-800 shadow-lg">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-white"><?php echo htmlspecialchars(__('register_title', 'Criar Nova Conta')); ?></h3>
                    <p class="text-slate-400 small"><?php echo htmlspecialchars(__('slogan', 'A sua galeria de fotografias online')); ?></p>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <div class="small"><?php echo $errorMsg; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMsg)): ?>
                    <div class="alert alert-success" role="alert">
                        <div><?php echo $successMsg; ?></div>
                    </div>
                    <div class="d-grid mt-4">
                        <a href="login.php" class="btn btn-indigo"><?php echo htmlspecialchars(__('nav_login', 'Iniciar Sessão')); ?></a>
                    </div>
                <?php else: ?>

                    <form action="register.php" method="POST" class="needs-validation" novalidate>
                        <div class="mb-3">
                            <label for="username" class="form-label text-slate-300"><?php echo htmlspecialchars(__('login_username', 'Nome de Utilizador')); ?></label>
                            <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label text-slate-300"><?php echo htmlspecialchars(__('register_email', 'Correio Eletrónico (Email)')); ?></label>
                            <input type="email" class="form-control bg-slate-950 border-slate-800 text-white" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label text-slate-300"><?php echo htmlspecialchars(__('login_password', 'Palavra-passe')); ?></label>
                            <input type="password" class="form-control bg-slate-950 border-slate-800 text-white" id="password" name="password" required>
                        </div>

                        <div class="mb-4">
                            <label for="perfil" class="form-label text-slate-300"><?php echo htmlspecialchars(__('register_profile', 'Perfil de Acesso')); ?></label>
                            <select class="form-select bg-slate-950 border-slate-800 text-white" id="perfil" name="perfil">
                                <option value="utilizador" <?php echo $perfil === 'utilizador' ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(__('profile_user', 'Utilizador')); ?>
                                </option>
                                <option value="simpatizante" <?php echo $perfil === 'simpatizante' ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(__('profile_simpatizante', 'Simpatizante')); ?>
                                </option>
                            </select>
                        </div>

                        <!-- reCAPTCHA v2 (Renders only if recaptcha_bypass is '0') -->
                        <?php if ($recaptchaBypass === '0'): ?>
                            <div class="mb-4 d-flex justify-content-center">
                                <div class="g-recaptcha" data-sitekey="<?php echo htmlspecialchars($siteKey); ?>"></div>
                            </div>
                            <script src="https://www.google.com/recaptcha/api.js" async defer></script>
                        <?php endif; ?>

                        <div class="d-grid mb-3">
                            <button type="submit" class="btn btn-indigo py-2 fw-semibold"><?php echo htmlspecialchars(__('register_btn', 'Efetuar Registo')); ?></button>
                        </div>

                        <div class="text-center mt-3">
                            <a href="login.php" class="text-indigo-400 hover-text-white text-decoration-none small"><?php echo htmlspecialchars(__('register_already_have', 'Já tem conta? Inicie sessão.')); ?></a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Scripts de Validação JS -->
<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
