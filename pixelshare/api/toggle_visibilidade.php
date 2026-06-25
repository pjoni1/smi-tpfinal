<?php
// api/toggle_visibilidade.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Perfil: Apenas simpatizante e administrador
if (!isLoggedIn() || (getLoggedInProfile() !== 'simpatizante' && getLoggedInProfile() !== 'administrador')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Não autorizado.']);
    exit();
}

$photoId = isset($_POST['foto_id']) ? (int)$_POST['foto_id'] : 0;
$newVis = $_POST['visibilidade'] ?? '';
$csrfToken = $_POST['csrf_token'] ?? '';

if (!verifyCSRFToken($csrfToken)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Token CSRF inválido.']);
    exit();
}

if ($photoId <= 0 || ($newVis !== 'publico' && $newVis !== 'privado')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Parâmetros inválidos.']);
    exit();
}

try {
    $pdo = getDBConnection();
    
    // Verifica se a foto existe e se pertence ao utilizador logado (ou se este é administrador)
    $stmt = $pdo->prepare("SELECT dono_id FROM fotos WHERE id = ?");
    $stmt->execute([$photoId]);
    $photo = $stmt->fetch();
    
    if (!$photo) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Fotografia não encontrada.']);
        exit();
    }
    
    $donoId = (int)$photo['dono_id'];
    $currentUserId = getLoggedInUserId();
    
    if (getLoggedInProfile() !== 'administrador' && $donoId !== $currentUserId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Não tem permissão para alterar a visibilidade desta fotografia.']);
        exit();
    }
    
    // Efetua a atualização
    $update = $pdo->prepare("UPDATE fotos SET visibilidade = ? WHERE id = ?");
    $update->execute([$newVis, $photoId]);
    
    echo json_encode(['success' => true]);
    exit();
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erro na BD: ' . $e->getMessage()]);
    exit();
}
?>
