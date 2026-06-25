<?php
// administrador/configuracoes.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Perfil: Apenas administrador
requireProfile(['administrador']);

$pdo = getDBConnection();
$translations = getTranslations();
$configFile = __DIR__ . '/../config/db_config.json';

$errorMsg = '';
$successMsg = '';

// Carrega as configurações da tabela
try {
    $stmt = $pdo->query("SELECT chave, valor FROM configuracoes");
    $configs = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    die("Erro ao carregar configurações: " . $e->getMessage());
}

// Carrega as credenciais da BD do JSON local
$dbJson = [];
if (file_exists($configFile)) {
    $dbJson = json_decode(file_get_contents($configFile), true) ?: [];
}

$dbHost = $dbJson['host'] ?? 'localhost';
$dbPort = $dbJson['port'] ?? 3306;
$dbUser = $dbJson['username'] ?? 'smi';
$dbPass = $dbJson['password'] ?? 'segredo';
$dbName = $dbJson['db'] ?? 'pixelshare';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!verifyCSRFToken($csrfToken)) {
        $errorMsg = "Token de segurança CSRF inválido.";
    } else {
        // Recolhe dados de Configurações
        $recaptchaBypass = isset($_POST['recaptcha_bypass']) ? '1' : '0';
        $siteKey = trim($_POST['recaptcha_site_key'] ?? '');
        $secretKey = trim($_POST['recaptcha_secret_key'] ?? '');
        $mapsKey = trim($_POST['google_maps_key'] ?? '');
        
        $smtpHost = trim($_POST['smtp_host'] ?? 'localhost');
        $smtpPort = trim($_POST['smtp_port'] ?? '25');
        $smtpUser = trim($_POST['smtp_user'] ?? '');
        $smtpPass = $_POST['smtp_pass'] ?? '';
        $smtpSecure = $_POST['smtp_secure'] ?? 'none';
        
        // Credenciais da Base de Dados
        $newDbHost = trim($_POST['db_host'] ?? 'localhost');
        $newDbPort = (int)($_POST['db_port'] ?? 3306);
        $newDbUser = trim($_POST['db_username'] ?? 'smi');
        $newDbPass = $_POST['db_password'] ?? '';
        $newDbName = trim($_POST['db_name'] ?? 'pixelshare');
        
        try {
            $pdo->beginTransaction();
            
            // 1. Grava definições na tabela `configuracoes`
            $saveStmt = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
            
            $configPairs = [
                'recaptcha_bypass' => $recaptchaBypass,
                'recaptcha_site_key' => $siteKey,
                'recaptcha_secret_key' => $secretKey,
                'google_maps_key' => $mapsKey,
                'smtp_host' => $smtpHost,
                'smtp_port' => $smtpPort,
                'smtp_user' => $smtpUser,
                'smtp_pass' => $smtpPass,
                'smtp_secure' => $smtpSecure
            ];
            
            foreach ($configPairs as $k => $v) {
                $saveStmt->execute([$k, $v]);
            }
            
            $pdo->commit();
            
            // 2. Escreve alterações no ficheiro JSON de ligação à Base de Dados
            $newDbJson = [
                'host' => $newDbHost,
                'port' => $newDbPort,
                'username' => $newDbUser,
                'password' => $newDbPass,
                'db' => $newDbName
            ];
            file_put_contents($configFile, json_encode($newDbJson, JSON_PRETTY_PRINT));
            
            $successMsg = __('save_success', 'Configurações do sistema guardadas com sucesso.');
            
            // Atualiza dados locais para renderizar novamente o formulário com dados frescos
            $configs = $configPairs;
            $dbHost = $newDbHost;
            $dbPort = $newDbPort;
            $dbUser = $newDbUser;
            $dbPass = $newDbPass;
            $dbName = $newDbName;
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMsg = "Erro ao gravar as configurações: " . $e->getMessage();
        }
    }
}

$csrfToken = generateCSRFToken();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-gear-fill text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('admin_config_title', 'Configurações de Sistema')); ?></h3>
        <p class="text-slate-400 small">Gira as credenciais da base de dados, credenciais do PHPMailer, reCAPTCHA e chaves das APIs.</p>
    </div>
</div>

<?php if (!empty($errorMsg)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <div class="small"><?php echo $errorMsg; ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (!empty($successMsg)): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <div class="small"><?php echo $successMsg; ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<form action="configuracoes.php" method="POST" class="needs-validation" novalidate>
    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

    <div class="row g-4">
        <!-- Coluna da Esquerda: Base de Dados & E-mail -->
        <div class="col-lg-6">
            <!-- Bloco 1: Base de Dados -->
            <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4 mb-4">
                <h5 class="fw-bold text-white mb-3 border-bottom border-slate-800 pb-2"><i class="bi bi-database text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('admin_config_db', 'Ligação à Base de Dados')); ?></h5>
                
                <div class="row g-3">
                    <div class="col-sm-8">
                        <label for="db_host" class="form-label text-slate-400 small">Servidor MySQL (Host)</label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="db_host" name="db_host" value="<?php echo htmlspecialchars($dbHost); ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label for="db_port" class="form-label text-slate-400 small">Porta</label>
                        <input type="number" class="form-control bg-slate-950 border-slate-800 text-white" id="db_port" name="db_port" value="<?php echo htmlspecialchars($dbPort); ?>" required>
                    </div>
                    <div class="col-sm-6">
                        <label for="db_username" class="form-label text-slate-400 small">Utilizador da BD</label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="db_username" name="db_username" value="<?php echo htmlspecialchars($dbUser); ?>" required>
                    </div>
                    <div class="col-sm-6">
                        <label for="db_password" class="form-label text-slate-400 small">Senha da BD</label>
                        <input type="password" class="form-control bg-slate-950 border-slate-800 text-white" id="db_password" name="db_password" value="<?php echo htmlspecialchars($dbPass); ?>">
                    </div>
                    <div class="col-12">
                        <label for="db_name" class="form-label text-slate-400 small">Nome da Base de Dados</label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="db_name" name="db_name" value="<?php echo htmlspecialchars($dbName); ?>" required>
                        <div class="form-text text-danger fs-9"><i class="bi bi-exclamation-triangle me-1"></i>A alteração incorreta destes valores causará a perda de ligação.</div>
                    </div>
                </div>
            </div>

            <!-- Bloco 2: Servidor de E-mail (PHPMailer) -->
            <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4">
                <h5 class="fw-bold text-white mb-3 border-bottom border-slate-800 pb-2"><i class="bi bi-envelope-at text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('admin_config_email', 'Configurações de E-mail')); ?></h5>
                
                <div class="row g-3">
                    <div class="col-sm-8">
                        <label for="smtp_host" class="form-label text-slate-400 small">Host SMTP</label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="smtp_host" name="smtp_host" value="<?php echo htmlspecialchars($configs['smtp_host'] ?? 'localhost'); ?>">
                    </div>
                    <div class="col-sm-4">
                        <label for="smtp_port" class="form-label text-slate-400 small">Porta SMTP</label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="smtp_port" name="smtp_port" value="<?php echo htmlspecialchars($configs['smtp_port'] ?? '25'); ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="smtp_user" class="form-label text-slate-400 small">Utilizador SMTP</label>
                        <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="smtp_user" name="smtp_user" value="<?php echo htmlspecialchars($configs['smtp_user'] ?? ''); ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="smtp_pass" class="form-label text-slate-400 small">Senha SMTP</label>
                        <input type="password" class="form-control bg-slate-950 border-slate-800 text-white" id="smtp_pass" name="smtp_pass" value="<?php echo htmlspecialchars($configs['smtp_pass'] ?? ''); ?>">
                    </div>
                    <div class="col-12">
                        <label for="smtp_secure" class="form-label text-slate-400 small">Ligação Segura (SSL/TLS)</label>
                        <select class="form-select bg-slate-950 border-slate-800 text-white" id="smtp_secure" name="smtp_secure">
                            <option value="none" <?php echo ($configs['smtp_secure'] ?? 'none') === 'none' ? 'selected' : ''; ?>>Nenhuma (Lote/Sendmail Local)</option>
                            <option value="ssl" <?php echo ($configs['smtp_secure'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL (Porta 465 recomendada)</option>
                            <option value="tls" <?php echo ($configs['smtp_secure'] ?? '') === 'tls' ? 'selected' : ''; ?>>TLS (Porta 587 recomendada)</option>
                        </select>
                        <div class="form-text text-slate-500 small">Utilize 'localhost' para usar o wrapper sendmail embutido no Docker local.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Coluna da Direita: reCAPTCHA & APIs adicionais -->
        <div class="col-lg-6">
            <!-- Bloco 3: Segurança e Captcha -->
            <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4 mb-4">
                <h5 class="fw-bold text-white mb-3 border-bottom border-slate-800 pb-2"><i class="bi bi-shield-check text-indigo-500 me-2"></i>Segurança & Captcha</h5>
                
                <div class="mb-4">
                    <div class="form-check form-switch p-3 border border-slate-800 bg-slate-950 rounded">
                        <input class="form-check-input text-indigo-500 float-end" type="checkbox" role="switch" id="recaptcha_bypass" name="recaptcha_bypass" <?php echo ($configs['recaptcha_bypass'] ?? '1') === '1' ? 'checked' : ''; ?>>
                        <label class="form-check-label text-white fw-semibold" for="recaptcha_bypass">Ignorar reCAPTCHA nos Testes Locais</label>
                        <div class="form-text text-slate-400 small">Se ativado, a verificação Google reCAPTCHA v2 será ignorada no formulário de registo para facilitar o desenvolvimento local.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="recaptcha_site_key" class="form-label text-slate-400 small">Google reCAPTCHA v2 Site Key</label>
                    <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="recaptcha_site_key" name="recaptcha_site_key" value="<?php echo htmlspecialchars($configs['recaptcha_site_key'] ?? ''); ?>">
                </div>

                <div class="mb-3">
                    <label for="recaptcha_secret_key" class="form-label text-slate-400 small">Google reCAPTCHA v2 Secret Key</label>
                    <input type="password" class="form-control bg-slate-950 border-slate-800 text-white" id="recaptcha_secret_key" name="recaptcha_secret_key" value="<?php echo htmlspecialchars($configs['recaptcha_secret_key'] ?? ''); ?>">
                </div>
            </div>

            <!-- Bloco 4: APIs de Integração (Google Maps) -->
            <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4">
                <h5 class="fw-bold text-white mb-3 border-bottom border-slate-800 pb-2"><i class="bi bi-google text-indigo-500 me-2"></i>Chaves das APIs de Terceiros</h5>
                
                <div class="mb-3">
                    <label for="google_maps_key" class="form-label text-slate-400 small">Google Maps Javascript API Key</label>
                    <input type="text" class="form-control bg-slate-950 border-slate-800 text-white" id="google_maps_key" name="google_maps_key" value="<?php echo htmlspecialchars($configs['google_maps_key'] ?? ''); ?>">
                    <div class="form-text text-slate-500 small">Se mantiver esta chave em branco, o sistema mudará automaticamente para o mapa interativo gratuito **OpenStreetMap/Leaflet** nas páginas de detalhe de foto!</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Submissão Geral -->
    <div class="row mt-4">
        <div class="col-12 text-end">
            <button type="submit" class="btn btn-indigo py-2 px-4 fw-semibold"><i class="bi bi-save-fill me-2"></i><?php echo htmlspecialchars(__('admin_config_save', 'Guardar Configurações')); ?></button>
        </div>
    </div>
</form>

<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
