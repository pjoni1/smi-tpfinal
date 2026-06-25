<?php
// install.php
ini_set('display_errors', 'On');
error_reporting(E_ALL);

$configFile = __DIR__ . '/config/db_config.json';
$existingConfig = [];
if (file_exists($configFile)) {
    $existingConfig = json_decode(file_get_contents($configFile), true) ?: [];
}

$host = $_POST['host'] ?? $existingConfig['host'] ?? 'localhost';
$port = $_POST['port'] ?? $existingConfig['port'] ?? 3306;
$username = $_POST['username'] ?? $existingConfig['username'] ?? 'smi';
$password = $_POST['password'] ?? $existingConfig['password'] ?? 'segredo';
$dbName = $_POST['db'] ?? $existingConfig['db'] ?? 'pixelshare';

$success = false;
$errorMsg = '';
$logs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // 1. Tenta ligar ao servidor MySQL (sem base de dados)
        $dsn = "mysql:host=$host;port=$port;charset=utf8mb4";
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $logs[] = "Ligação ao servidor MySQL estabelecida com sucesso.";

        // 2. Cria a Base de Dados
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $logs[] = "Base de dados `$dbName` criada ou já existente.";

        // 3. Seleciona a BD
        $pdo->exec("USE `$dbName`");

        // 4. Criação das Tabelas
        $tables = [
            "utilizadores" => "CREATE TABLE IF NOT EXISTS utilizadores (
                id INT PRIMARY KEY AUTO_INCREMENT,
                username VARCHAR(50) UNIQUE NOT NULL,
                password VARCHAR(255) NOT NULL,
                email VARCHAR(100) UNIQUE NOT NULL,
                perfil ENUM('administrador','simpatizante','utilizador') NOT NULL,
                ativo BOOLEAN DEFAULT FALSE,
                token_confirmacao VARCHAR(64),
                data_registo DATETIME DEFAULT NOW()
            )",
            
            "fotos" => "CREATE TABLE IF NOT EXISTS fotos (
                id INT PRIMARY KEY AUTO_INCREMENT,
                titulo VARCHAR(200) NOT NULL,
                descricao TEXT,
                ficheiro VARCHAR(255) NOT NULL,
                visibilidade ENUM('publico','privado') DEFAULT 'publico',
                dono_id INT NOT NULL,
                latitude DECIMAL(10,8) NULL,
                longitude DECIMAL(11,8) NULL,
                data_upload DATETIME DEFAULT NOW(),
                FOREIGN KEY (dono_id) REFERENCES utilizadores(id) ON DELETE CASCADE
            )",
            
            "categorias" => "CREATE TABLE IF NOT EXISTS categorias (
                id INT PRIMARY KEY AUTO_INCREMENT,
                nome VARCHAR(100) NOT NULL,
                tipo ENUM('principal','secundaria') DEFAULT 'principal',
                criador_id INT NULL,
                FOREIGN KEY (criador_id) REFERENCES utilizadores(id) ON DELETE SET NULL
            )",
            
            "foto_categorias" => "CREATE TABLE IF NOT EXISTS foto_categorias (
                foto_id INT,
                categoria_id INT,
                PRIMARY KEY(foto_id, categoria_id),
                FOREIGN KEY (foto_id) REFERENCES fotos(id) ON DELETE CASCADE,
                FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE CASCADE
            )",
            
            "tags" => "CREATE TABLE IF NOT EXISTS tags (
                id INT PRIMARY KEY AUTO_INCREMENT,
                foto_id INT NOT NULL,
                tag VARCHAR(100) NOT NULL,
                FOREIGN KEY (foto_id) REFERENCES fotos(id) ON DELETE CASCADE
            )",
            
            "subscricoes" => "CREATE TABLE IF NOT EXISTS subscricoes (
                utilizador_id INT,
                categoria_id INT,
                PRIMARY KEY(utilizador_id, categoria_id),
                FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE,
                FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE CASCADE
            )",
            
            "configuracoes" => "CREATE TABLE IF NOT EXISTS configuracoes (
                chave VARCHAR(100) PRIMARY KEY,
                valor TEXT NULL
            )"
        ];

        foreach ($tables as $name => $sql) {
            $pdo->exec($sql);
            $logs[] = "Tabela `$name` inicializada com sucesso.";
        }

        // 5. Inserir Utilizador Administrador Padrão (admin / admin1234)
        $adminUser = 'admin';
        $adminPass = password_hash('admin1234', PASSWORD_BCRYPT);
        $adminEmail = 'admin@pixelshare.local';
        
        $checkAdmin = $pdo->prepare("SELECT id FROM utilizadores WHERE username = ?");
        $checkAdmin->execute([$adminUser]);
        if (!$checkAdmin->fetch()) {
            $insertAdmin = $pdo->prepare("INSERT INTO utilizadores (username, password, email, perfil, ativo) VALUES (?, ?, ?, 'administrador', 1)");
            $insertAdmin->execute([$adminUser, $adminPass, $adminEmail]);
            $logs[] = "Utilizador Administrador padrão criado ('admin' / 'admin1234').";
        } else {
            $logs[] = "Utilizador Administrador padrão já existe.";
        }

        // 6. Inserir Configurações Iniciais
        $defaultConfig = [
            'recaptcha_bypass' => '1', // Padrão: reCAPTCHA desativado para testes locais rápidos
            'recaptcha_site_key' => '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI', // Chave padrão de desenvolvimento (localhost)
            'recaptcha_secret_key' => '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe', // Chave secreta padrão de desenvolvimento (localhost)
            'google_maps_key' => '', // Configura em branco por omissão
            'smtp_host' => 'localhost',
            'smtp_port' => '25',
            'smtp_user' => '',
            'smtp_pass' => '',
            'smtp_secure' => 'none'
        ];

        $stmtConfig = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
        foreach ($defaultConfig as $key => $val) {
            $stmtConfig->execute([$key, $val]);
        }
        $logs[] = "Configurações padrão inseridas na tabela `configuracoes`.";

        // 7. Inserir Categorias Principais Padrão
        $defaultCats = [
            ['Natureza', 'principal'],
            ['Retrato', 'principal'],
            ['Urbano', 'principal'],
            ['Viagens', 'principal']
        ];
        
        $checkCat = $pdo->prepare("SELECT id FROM categorias WHERE nome = ? AND tipo = 'principal'");
        $insertCat = $pdo->prepare("INSERT INTO categorias (nome, tipo) VALUES (?, ?)");
        
        foreach ($defaultCats as $cat) {
            $checkCat->execute([$cat[0]]);
            if (!$checkCat->fetch()) {
                $insertCat->execute([$cat[0], $cat[1]]);
                $logs[] = "Categoria principal '{$cat[0]}' adicionada.";
            }
        }

        // 8. Criação do diretório de uploads/fotos
        $uploadsDir = __DIR__ . '/uploads/fotos';
        if (!file_exists($uploadsDir)) {
            if (mkdir($uploadsDir, 0777, true)) {
                $logs[] = "Diretório de uploads criado com sucesso: `/uploads/fotos/`";
            } else {
                $logs[] = "AVISO: Falha ao criar diretório `/uploads/fotos/`. Verifique as permissões de escrita.";
            }
        } else {
            $logs[] = "Diretório de uploads `/uploads/fotos/` já existe.";
        }

        // 9. Escrever ficheiro de configuração json do projeto
        $configData = [
            'host' => $host,
            'port' => (int)$port,
            'username' => $username,
            'password' => $password,
            'db' => $dbName
        ];
        
        if (!file_exists(dirname($configFile))) {
            mkdir(dirname($configFile), 0777, true);
        }
        
        file_put_contents($configFile, json_encode($configData, JSON_PRETTY_PRINT));
        $logs[] = "Ficheiro `config/db_config.json` atualizado com sucesso.";

        $success = true;
    } catch (Exception $e) {
        $errorMsg = $e->getMessage();
        $logs[] = "ERRO: " . $errorMsg;
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PixelShare - Instalador do Sistema</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
            color: #f1f5f9;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 15px;
        }
        .card-custom {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
            padding: 30px;
            width: 100%;
            max-width: 650px;
        }
        .form-control, .form-control:focus {
            background: rgba(15, 23, 42, 0.6);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: #f1f5f9;
        }
        .form-control:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.25);
        }
        .btn-gradient {
            background: linear-gradient(90deg, #4f46e5 0%, #7c3aed 100%);
            border: none;
            color: white;
            font-weight: 600;
            padding: 12px;
            transition: all 0.3s ease;
        }
        .btn-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(124, 58, 237, 0.4);
            color: white;
        }
        .log-box {
            background: #090d16;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            font-family: 'Courier New', Courier, monospace;
            font-size: 13px;
            max-height: 250px;
            overflow-y: auto;
            padding: 15px;
            color: #4ade80;
        }
        .badge-step {
            background: #6366f1;
            font-weight: bold;
            padding: 5px 10px;
            border-radius: 20px;
        }
    </style>
</head>
<body>

<div class="card-custom">
    <div class="text-center mb-4">
        <h2 class="fw-bold mb-2">PixelShare <span class="badge bg-indigo fs-6">Setup</span></h2>
        <p class="text-muted">Instalador da Base de Dados e Configuração do Sistema</p>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success d-flex align-items-center" role="alert">
            <div>
                <h4 class="alert-heading fw-bold">Instalação Concluída com Sucesso!</h4>
                <p class="mb-0">A base de dados foi estruturada e o ficheiro de configuração foi gerado perfeitamente.</p>
            </div>
        </div>

        <div class="mb-4">
            <h6 class="fw-bold text-indigo mb-2">Log de Instalação:</h6>
            <div class="log-box">
                <?php foreach ($logs as $log): ?>
                    <div>[✓] <?php echo htmlspecialchars($log); ?></div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="alert alert-warning mb-4" role="alert">
            <h6 class="fw-bold">Utilizador Administrador Inicial:</h6>
            <ul class="mb-0">
                <li><strong>Username:</strong> <code>admin</code></li>
                <li><strong>Password:</strong> <code>admin1234</code></li>
            </ul>
        </div>

        <div class="d-grid gap-2">
            <a href="index.php" class="btn btn-gradient">Aceder à Galeria (Index)</a>
            <a href="login.php" class="btn btn-outline-light">Ir para o Login</a>
        </div>

    <?php else: ?>

        <?php if (!empty($errorMsg)): ?>
            <div class="alert alert-danger" role="alert">
                <h6 class="fw-bold">Erro durante a instalação:</h6>
                <p class="mb-0 small"><?php echo htmlspecialchars($errorMsg); ?></p>
            </div>
        <?php endif; ?>

        <form method="POST" action="install.php" class="needs-validation" novalidate>
            <div class="row g-3">
                <div class="col-md-8">
                    <label for="host" class="form-label">Servidor MySQL (Host)</label>
                    <input type="text" class="form-control" id="host" name="host" value="<?php echo htmlspecialchars($host); ?>" required>
                </div>
                <div class="col-md-4">
                    <label for="port" class="form-label">Porta</label>
                    <input type="number" class="form-control" id="port" name="port" value="<?php echo htmlspecialchars($port); ?>" required>
                </div>
                
                <div class="col-md-6">
                    <label for="username" class="form-label">Utilizador da BD</label>
                    <input type="text" class="form-control" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
                </div>
                <div class="col-md-6">
                    <label for="password" class="form-label">Senha da BD</label>
                    <input type="password" class="form-control" id="password" name="password" value="<?php echo htmlspecialchars($password); ?>">
                </div>

                <div class="col-12 mb-3">
                    <label for="db" class="form-label">Nome da Base de Dados</label>
                    <input type="text" class="form-control" id="db" name="db" value="<?php echo htmlspecialchars($dbName); ?>" required>
                    <div class="form-text text-muted">Se a base de dados não existir, ela será criada automaticamente.</div>
                </div>
            </div>

            <?php if (!empty($logs)): ?>
                <div class="mb-3">
                    <h6 class="fw-bold text-danger mb-2">Histórico de Falha/Log:</h6>
                    <div class="log-box text-danger">
                        <?php foreach ($logs as $log): ?>
                            <div>[x] <?php echo htmlspecialchars($log); ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="d-grid mt-4">
                <button type="submit" class="btn btn-gradient">Instalar e Configurar Sistema</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
