<?php
// includes/mail.php
require_once __DIR__ . '/../config/db.php';

// Importa ficheiros do PHPMailer para envio de e-mail
require_once __DIR__ . '/../../Lib/phpMailer/src/PHPMailer.php';
require_once __DIR__ . '/../../Lib/phpMailer/src/Exception.php';
require_once __DIR__ . '/../../Lib/phpMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Função centralizada para envio de e-mails no PixelShare
 * Suporta configurações dinâmicas da BD com Fallback automático para o ficheiro XML do 07-Auth
 * 
 * @param string $toEmail E-mail do destinatário
 * @param string $toName Nome do destinatário
 * @param string $subject Assunto da mensagem
 * @param string $body Corpo da mensagem (texto limpo)
 * @param string &$errorDetail Variável de retorno para detalhe de erros
 * @return bool True se enviado com sucesso, False caso contrário
 */
function sendSystemEmail($toEmail, $toName, $subject, $body, &$errorDetail = '') {
    $mail = new PHPMailer(true);
    
    try {
        $pdo = getDBConnection();
        
        // 1. Carrega configurações do PixelShare da tabela `configuracoes`
        $stmtConfig = $pdo->query("SELECT chave, valor FROM configuracoes");
        $configs = $stmtConfig->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        
        // 2. Carrega as definições XML do 07-Auth como Fallback Principal
        $xmlFile = __DIR__ . '/../../Config/.htconfigEmail.xml';
        $xmlConfig = null;
        if (file_exists($xmlFile)) {
            $xmlConfig = @simplexml_load_file($xmlFile);
        }
        
        // Determina as credenciais de envio SMTP
        $smtpHost = $configs['smtp_host'] ?? '';
        $smtpPort = (int)($configs['smtp_port'] ?? 25);
        $smtpUser = $configs['smtp_user'] ?? '';
        $smtpPass = $configs['smtp_pass'] ?? '';
        $smtpSecure = $configs['smtp_secure'] ?? 'none';
        
        $fromEmail = 'no-reply@pixelshare.local';
        $fromName = 'PixelShare CMS';
        
        // Se as configurações da BD do PixelShare estiverem vazias ou com localhost, usa as configurações do XML do 07-Auth
        if (($smtpHost === '' || $smtpHost === 'localhost') && $xmlConfig !== null) {
            $smtpHost = (string)$xmlConfig->Account->Server;
            $smtpPort = (int)$xmlConfig->Account->Port;
            $smtpUser = (string)$xmlConfig->Account->LoginName;
            $smtpPass = (string)$xmlConfig->Account->Password;
            $fromEmail = (string)$xmlConfig->Account->Email;
            $fromName = (string)$xmlConfig->Account->DisplayName;
            
            $sslVal = strtoupper((string)$xmlConfig->Account->SSL);
            if ($sslVal === 'TRUE' || $sslVal === '1') {
                $smtpSecure = ($smtpPort === 465) ? 'ssl' : 'tls';
            } else {
                $smtpSecure = 'none';
            }
        }
        
        // 3. Configura o PHPMailer
        if (!empty($smtpHost) && $smtpHost !== 'localhost') {
            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->Port = $smtpPort;
            
            if (!empty($smtpUser)) {
                $mail->SMTPAuth = true;
                $mail->Username = $smtpUser;
                $mail->Password = $smtpPass;
            }
            
            if ($smtpSecure === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($smtpSecure === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
        } else {
            // Em último caso, tenta usar o sendmail nativo do Docker
            $mail->isSendmail();
        }
        
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->Body = $body;
        
        $mail->send();
        return true;
        
    } catch (Exception $e) {
        // Fallback: tentar usar a função nativa mail() do PHP
        try {
            $mail->isMail();
            $mail->send();
            return true;
        } catch (Exception $e2) {
            $errorDetail = $mail->ErrorInfo ?: $e->getMessage();
            return false;
        }
    }
}
?>
