<?php
// config/db.php

function getDBConnection($connectToDb = true) {
    $configFile = __DIR__ . '/db_config.json';
    if (!file_exists($configFile)) {
        // Redireciona para o instalador se o ficheiro de configuração não existir
        if (basename($_SERVER['PHP_SELF']) !== 'install.php') {
            header("Location: " . getBaseURL() . "install.php");
            exit();
        }
        return null;
    }

    $config = json_decode(file_get_contents($configFile), true);
    if (!$config) {
        die("Ficheiro de configuração db_config.json inválido.");
    }

    $host = $config['host'] ?? 'localhost';
    $port = $config['port'] ?? 3306;
    $username = $config['username'] ?? 'smi';
    $password = $config['password'] ?? 'segredo';
    $dbName = $config['db'] ?? 'pixelshare';

    try {
        if ($connectToDb) {
            $dsn = "mysql:host=$host;port=$port;dbname=$dbName;charset=utf8mb4";
        } else {
            $dsn = "mysql:host=$host;port=$port;charset=utf8mb4";
        }
        
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        if (basename($_SERVER['PHP_SELF']) !== 'install.php') {
            header("Location: " . getBaseURL() . "install.php?error=" . urlencode($e->getMessage()));
            exit();
        }
        throw $e;
    }
}

function getBaseURL() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    // Obtém o diretório base do projeto (ex: /examples-smi/pixelshare/)
    $scriptName = $_SERVER['SCRIPT_NAME'];
    $dir = dirname($scriptName);
    
    // Corrige caminhos em ambientes Windows/NetBeans
    $dir = str_replace('\\', '/', $dir);
    if ($dir !== '/') {
        $dir = rtrim($dir, '/') . '/';
    }
    
    // Se estivermos dentro de uma subpasta (como simpatizante/ ou administrador/), volta para a raiz
    if (strpos($dir, '/simpatizante/') !== false) {
        $dir = str_replace('/simpatizante/', '/', $dir);
    } elseif (strpos($dir, '/administrador/') !== false) {
        $dir = str_replace('/administrador/', '/', $dir);
    } elseif (strpos($dir, '/utilizador/') !== false) {
        $dir = str_replace('/utilizador/', '/', $dir);
    } elseif (strpos($dir, '/pages/') !== false) {
        $dir = str_replace('/pages/', '/', $dir);
    }
    
    return $protocol . $host . $dir;
}
?>
