<?php
// api/pesquisa.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = getDBConnection();
$userId = getLoggedInUserId();

$q = trim($_GET['q'] ?? '');
$catId = isset($_GET['cat_id']) && $_GET['cat_id'] !== '' ? (int)$_GET['cat_id'] : null;

try {
    $sql = "
        SELECT DISTINCT f.*, u.username,
        (SELECT GROUP_CONCAT(t.tag SEPARATOR ', ') FROM tags t WHERE t.foto_id = f.id) AS tags_list
        FROM fotos f
        JOIN utilizadores u ON f.dono_id = u.id
        LEFT JOIN foto_categorias fc ON f.id = fc.foto_id
        LEFT JOIN tags tg ON f.id = tg.foto_id
    ";
    
    // Filtro de Visibilidade: Públicas ou pertencentes ao utilizador autenticado
    $whereClauses = [];
    $params = [];
    
    if (isLoggedIn()) {
        $whereClauses[] = "(f.visibilidade = 'publico' OR f.dono_id = ?)";
        $params[] = $userId;
    } else {
        $whereClauses[] = "f.visibilidade = 'publico'";
    }
    
    // Filtro de Categoria
    if ($catId !== null) {
        $whereClauses[] = "fc.categoria_id = ?";
        $params[] = $catId;
    }
    
    // Termo de Pesquisa (Título, Descrição ou Tag)
    if ($q !== '') {
        $whereClauses[] = "(f.titulo LIKE ? OR f.descricao LIKE ? OR tg.tag LIKE ?)";
        $searchTerm = "%{$q}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(" AND ", $whereClauses);
    }
    
    $sql .= " ORDER BY f.data_upload DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll() ?: [];
    
    $photos = [];
    foreach ($results as $row) {
        $photos[] = [
            'id' => (int)$row['id'],
            'titulo' => htmlspecialchars($row['titulo']),
            'descricao' => htmlspecialchars($row['descricao'] ?? ''),
            'ficheiro' => htmlspecialchars($row['ficheiro']),
            'visibilidade' => htmlspecialchars($row['visibilidade']),
            'username' => htmlspecialchars($row['username']),
            'latitude' => $row['latitude'] !== null ? (float)$row['latitude'] : null,
            'longitude' => $row['longitude'] !== null ? (float)$row['longitude'] : null,
            'data_upload' => date('d-m-Y', strtotime($row['data_upload'])),
            'tags' => htmlspecialchars($row['tags_list'] ?? '')
        ];
    }
    
    echo json_encode(['success' => true, 'photos' => $photos], JSON_UNESCAPED_UNICODE);
    exit();
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit();
}
?>
